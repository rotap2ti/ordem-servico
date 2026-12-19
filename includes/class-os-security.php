<?php
/**
 * Utilitários de segurança, validação e sanitização.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Security {

	/** Capacidades próprias do plugin. */
	public const CAP_MANAGE   = 'os_manage_orders';
	public const CAP_DELETE   = 'os_delete_orders';
	public const CAP_SETTINGS = 'os_manage_settings';

	/**
	 * Lista de capacidades concedidas ao administrador.
	 *
	 * @return string[]
	 */
	public static function capabilities(): array {
		return array( self::CAP_MANAGE, self::CAP_DELETE, self::CAP_SETTINGS );
	}

	/** Concede as capacidades ao papel administrador. */
	public static function grant_capabilities(): void {
		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( self::capabilities() as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/** Remove as capacidades de todos os papéis (desinstalação). */
	public static function revoke_capabilities(): void {
		$roles = wp_roles();
		foreach ( $roles->role_objects as $role ) {
			foreach ( self::capabilities() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * Interrompe a requisição se o usuário não tiver a capacidade.
	 */
	public static function require_cap( string $cap ): void {
		if ( ! current_user_can( $cap ) ) {
			wp_die(
				esc_html__( 'Você não tem permissão para executar esta ação.', 'ordem-servico' ),
				esc_html__( 'Acesso negado', 'ordem-servico' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Gera um token público criptograficamente seguro (192 bits, 48 caracteres hexadecimais).
	 */
	public static function generate_token(): string {
		return bin2hex( random_bytes( 24 ) );
	}

	/** Valida o formato de um token público. */
	public static function is_valid_token( $token ): bool {
		return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{32,64}$/', $token );
	}

	/**
	 * Converte um valor monetário no formato brasileiro (ou numérico simples) para decimal.
	 *
	 * Aceita: 150 | 150,00 | 1.500,00 | R$ 1.500,50 | 150.5 | 1500.
	 *
	 * @param mixed $input Valor informado.
	 * @return string|null Valor com duas casas decimais (ex.: "1500.00") ou null se inválido.
	 */
	public static function parse_money( $input ): ?string {
		if ( is_int( $input ) || is_float( $input ) ) {
			$input = number_format( (float) $input, 2, '.', '' );
		}
		if ( ! is_string( $input ) ) {
			return null;
		}

		$value = trim( str_ireplace( array( 'R$', "\xC2\xA0" ), '', $input ) );
		$value = preg_replace( '/\s+/', '', $value );

		if ( '' === $value || ! preg_match( '/^[0-9.,]+$/', $value ) ) {
			return null;
		}

		if ( false !== strpos( $value, ',' ) ) {
			// Vírgula é o separador decimal; pontos são separadores de milhar.
			if ( substr_count( $value, ',' ) > 1 ) {
				return null;
			}
			list( $int, $dec ) = explode( ',', $value, 2 );
			if ( ! preg_match( '/^\d{1,3}(\.\d{3})*$|^\d+$/', $int ) || ! preg_match( '/^\d{1,2}$/', $dec ) ) {
				return null;
			}
			$int = str_replace( '.', '', $int );
			$dec = str_pad( $dec, 2, '0' );
		} elseif ( preg_match( '/^\d{1,3}(\.\d{3})+$/', $value ) ) {
			// Somente pontos de milhar (ex.: 1.500 ou 1.500.000).
			$int = str_replace( '.', '', $value );
			$dec = '00';
		} elseif ( preg_match( '/^(\d+)\.(\d{1,2})$/', $value, $m ) ) {
			$int = $m[1];
			$dec = str_pad( $m[2], 2, '0' );
		} elseif ( preg_match( '/^\d+$/', $value ) ) {
			$int = $value;
			$dec = '00';
		} else {
			return null;
		}

		$int = ltrim( $int, '0' );
		if ( '' === $int ) {
			$int = '0';
		}
		if ( strlen( $int ) > 10 ) {
			return null;
		}

		return $int . '.' . $dec;
	}

	/**
	 * Sanitiza o nome do cliente.
	 */
	public static function sanitize_client_name( $name ): string {
		$name = is_string( $name ) ? $name : '';
		$name = sanitize_text_field( $name );
		return trim( preg_replace( '/\s+/u', ' ', $name ) );
	}

	/**
	 * Sanitiza a descrição de um serviço (preserva quebras de linha).
	 */
	public static function sanitize_service( $text ): string {
		$text = is_string( $text ) ? $text : '';
		$text = sanitize_textarea_field( $text );
		return trim( $text );
	}

	/**
	 * Criptografa um segredo para armazenamento (libsodium, chave derivada dos salts do WordPress).
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return 'p1:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$key   = self::key();
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = sodium_crypto_secretbox( $plain, $nonce, $key );
		return 'v1:' . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Descriptografa um segredo armazenado. Retorna string vazia em caso de falha.
	 */
	public static function decrypt( string $stored ): string {
		if ( '' === $stored ) {
			return '';
		}
		if ( 0 === strpos( $stored, 'p1:' ) ) {
			$plain = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			return false === $plain ? '' : $plain;
		}
		if ( 0 !== strpos( $stored, 'v1:' ) || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( $box, $nonce, self::key() );
		return false === $plain ? '' : $plain;
	}

	private static function key(): string {
		return hash( 'sha256', wp_salt( 'secure_auth' ) . '|ordem-servico', true );
	}

	/**
	 * IP remoto da requisição (somente REMOTE_ADDR, sem confiar em cabeçalhos encaminhados).
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/**
	 * Limitador simples por transient.
	 *
	 * @param string $bucket Identificador do contador.
	 * @param int    $limit  Máximo de ocorrências na janela.
	 * @param int    $window Janela em segundos.
	 * @return bool True se ainda está dentro do limite (e registra a ocorrência).
	 */
	public static function throttle_hit( string $bucket, int $limit, int $window ): bool {
		$key   = 'os_thr_' . md5( $bucket );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/** Informa se o limite do bucket já foi atingido (sem registrar ocorrência). */
	public static function throttle_blocked( string $bucket, int $limit ): bool {
		return (int) get_transient( 'os_thr_' . md5( $bucket ) ) >= $limit;
	}
}
