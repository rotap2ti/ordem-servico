<?php
/**
 * Registro de eventos do plugin (sem dados sensíveis).
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Logger {

	private const MAX_BYTES = 2097152; // 2 MB por arquivo mensal.

	public static function error( string $message, array $context = array() ): void {
		self::write( 'ERROR', $message, $context );
	}

	public static function warning( string $message, array $context = array() ): void {
		self::write( 'WARNING', $message, $context );
	}

	public static function info( string $message, array $context = array() ): void {
		self::write( 'INFO', $message, $context );
	}

	/**
	 * Remove tokens do Telegram e segredos de uma mensagem.
	 */
	public static function redact( string $text ): string {
		$text   = preg_replace( '/bot\d{6,}:[A-Za-z0-9_\-]+/i', 'bot[token-oculto]', $text );
		$text   = preg_replace( '/\b\d{6,}:[A-Za-z0-9_\-]{30,}\b/', '[token-oculto]', (string) $text );
		$secret = (string) get_option( 'os_telegram_webhook_secret', '' );
		if ( '' !== $secret ) {
			$text = str_replace( $secret, '[segredo-oculto]', (string) $text );
		}
		return (string) $text;
	}

	private static function write( string $level, string $message, array $context ): void {
		$dir = Storage::logs_dir( true );
		if ( null === $dir ) {
			return;
		}

		$line = '[' . gmdate( 'Y-m-d H:i:s' ) . ' UTC] [' . $level . '] ' . $message;
		if ( ! empty( $context ) ) {
			$json = wp_json_encode( $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( is_string( $json ) ) {
				$line .= ' ' . $json;
			}
		}
		$line = self::redact( str_replace( array( "\r", "\n" ), ' ', $line ) ) . PHP_EOL;

		$file = $dir . '/' . self::file_name();
		if ( is_file( $file ) && filesize( $file ) > self::MAX_BYTES ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@file_put_contents( $file, $line, FILE_APPEND | LOCK_EX );
	}

	private static function file_name(): string {
		return 'os-' . self::log_key() . '-' . gmdate( 'Ym' ) . '.log';
	}

	/** Parte aleatória do nome do arquivo de log (impede adivinhação do caminho). */
	private static function log_key(): string {
		$key = get_option( 'os_log_key', '' );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{16}$/', $key ) ) {
			$key = bin2hex( random_bytes( 8 ) );
			update_option( 'os_log_key', $key, false );
		}
		return $key;
	}

	/**
	 * Últimas linhas do log do mês corrente (para a tela administrativa).
	 *
	 * @return string[]
	 */
	public static function tail( int $lines = 40 ): array {
		$dir = Storage::logs_dir( false );
		if ( null === $dir ) {
			return array();
		}
		$file = $dir . '/' . self::file_name();
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return array();
		}
		$size = (int) filesize( $file );
		$fh   = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return array();
		}
		$read = min( $size, 32768 );
		if ( $read > 0 ) {
			fseek( $fh, -$read, SEEK_END );
		}
		$chunk = $read > 0 ? (string) fread( $fh, $read ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$all = preg_split( '/\R/', trim( $chunk ) );
		$all = is_array( $all ) ? array_values( array_filter( $all, 'strlen' ) ) : array();
		return array_slice( $all, -$lines );
	}

	/** Remove logs com mais de 90 dias. */
	public static function prune(): void {
		$dir = Storage::logs_dir( false );
		if ( null === $dir ) {
			return;
		}
		foreach ( (array) glob( $dir . '/os-*.log' ) as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < time() - 90 * DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}
}
