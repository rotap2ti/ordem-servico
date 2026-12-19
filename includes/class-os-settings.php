<?php
/**
 * Configurações do plugin (API de Opções do WordPress).
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION       = 'os_settings';
	public const OPT_TOKEN    = 'os_telegram_token';
	public const OPT_USERNAME = 'os_telegram_bot_username';
	public const OPT_SECRET   = 'os_telegram_webhook_secret';

	/**
	 * Valores padrão.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'empresa_nome'      => (string) get_bloginfo( 'name' ),
			'logo_id'           => 0,
			'telefone'          => '',
			'email'             => '',
			'endereco'          => '',
			'obs_padrao'        => '',
			'rodape_pdf'        => '',
			'pdf_subdir'        => 'ordens-servico',
			'remover_dados'     => 0,
			'telegram_ativo'    => 0,
			'telegram_usuarios' => array(),
		);
	}

	/**
	 * Todas as configurações (com padrões aplicados).
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param mixed $default Valor padrão.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Sanitiza e valida os campos gerais (empresa, PDF, armazenamento).
	 *
	 * @param array<string,mixed> $raw Dados já com wp_unslash().
	 * @return array{clean:array<string,mixed>,errors:string[]}
	 */
	public static function sanitize_general( array $raw ): array {
		$errors = array();
		$clean  = array();

		$clean['empresa_nome'] = mb_substr( sanitize_text_field( (string) ( $raw['empresa_nome'] ?? '' ) ), 0, 120 );

		$logo_id = absint( $raw['logo_id'] ?? 0 );
		if ( $logo_id > 0 ) {
			$mime = get_post_mime_type( $logo_id );
			if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif' ), true ) ) {
				$errors[] = __( 'O logotipo deve ser uma imagem JPG, PNG ou GIF da biblioteca de mídia.', 'ordem-servico' );
				$logo_id  = 0;
			}
		}
		$clean['logo_id'] = $logo_id;

		$telefone          = preg_replace( '/[^0-9()+\-\s.]/', '', (string) ( $raw['telefone'] ?? '' ) );
		$clean['telefone'] = mb_substr( trim( (string) $telefone ), 0, 30 );

		$email = sanitize_email( (string) ( $raw['email'] ?? '' ) );
		if ( '' !== $email && ! is_email( $email ) ) {
			$errors[] = __( 'O e-mail informado é inválido.', 'ordem-servico' );
			$email    = '';
		}
		$clean['email'] = $email;

		$clean['endereco']   = mb_substr( sanitize_textarea_field( (string) ( $raw['endereco'] ?? '' ) ), 0, 300 );
		$clean['obs_padrao'] = mb_substr( sanitize_textarea_field( (string) ( $raw['obs_padrao'] ?? '' ) ), 0, 1000 );
		$clean['rodape_pdf'] = mb_substr( sanitize_textarea_field( (string) ( $raw['rodape_pdf'] ?? '' ) ), 0, 300 );

		$subdir = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $raw['pdf_subdir'] ?? '' ) );
		$subdir = mb_substr( (string) $subdir, 0, 40 );
		if ( '' === $subdir ) {
			$subdir = 'ordens-servico';
		} elseif ( ! preg_match( '/[A-Za-z]/', $subdir ) ) {
			$errors[] = __( 'O nome da pasta dos PDFs deve conter ao menos uma letra. O valor anterior foi mantido.', 'ordem-servico' );
			$subdir   = (string) self::get( 'pdf_subdir', 'ordens-servico' );
		}
		$clean['pdf_subdir'] = $subdir;

		$clean['remover_dados'] = empty( $raw['remover_dados'] ) ? 0 : 1;

		return array(
			'clean'  => $clean,
			'errors' => $errors,
		);
	}

	/**
	 * Mescla e grava campos na opção principal.
	 *
	 * @param array<string,mixed> $values Valores já sanitizados.
	 */
	public static function save( array $values ): void {
		$current = self::all();
		$merged  = array_merge( $current, array_intersect_key( $values, self::defaults() ) );
		update_option( self::OPTION, $merged, false );
	}

	/* --------------------------------------------------------------------
	 * Telegram
	 * ------------------------------------------------------------------ */

	public static function telegram_enabled(): bool {
		return (bool) self::get( 'telegram_ativo', 0 );
	}

	/**
	 * IDs de usuários autorizados.
	 *
	 * @return int[]
	 */
	public static function telegram_user_ids(): array {
		$ids = self::get( 'telegram_usuarios', array() );
		if ( ! is_array( $ids ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( $id ) => $id > 0 ) ) );
	}

	/**
	 * Interpreta a lista de IDs digitada (separados por vírgula, espaço ou quebra de linha).
	 *
	 * @return array{ids:int[],invalid:string[]}
	 */
	public static function parse_user_ids( string $raw ): array {
		$parts   = preg_split( '/[\s,;]+/', trim( $raw ), -1, PREG_SPLIT_NO_EMPTY );
		$ids     = array();
		$invalid = array();
		foreach ( (array) $parts as $part ) {
			if ( preg_match( '/^\d{3,15}$/', $part ) ) {
				$ids[] = (int) $part;
			} else {
				$invalid[] = mb_substr( sanitize_text_field( $part ), 0, 20 );
			}
		}
		return array(
			'ids'     => array_slice( array_values( array_unique( $ids ) ), 0, 50 ),
			'invalid' => $invalid,
		);
	}

	public static function is_valid_token_format( string $token ): bool {
		return 1 === preg_match( '/^\d{6,12}:[A-Za-z0-9_\-]{30,60}$/', $token );
	}

	/** Token do bot em texto puro (uso interno; nunca exibir ou registrar). */
	public static function telegram_token(): string {
		$stored = get_option( self::OPT_TOKEN, '' );
		return is_string( $stored ) ? Security::decrypt( $stored ) : '';
	}

	public static function has_telegram_token(): bool {
		return '' !== self::telegram_token();
	}

	public static function save_telegram_token( string $token ): void {
		update_option( self::OPT_TOKEN, Security::encrypt( $token ), false );
	}

	public static function delete_telegram_token(): void {
		delete_option( self::OPT_TOKEN );
	}

	/** Versão mascarada do token para exibição (somente o ID do bot). */
	public static function masked_token(): string {
		$token = self::telegram_token();
		if ( '' === $token ) {
			return '';
		}
		$parts = explode( ':', $token, 2 );
		return $parts[0] . ':••••••••••••••••';
	}

	public static function bot_username(): string {
		$name = get_option( self::OPT_USERNAME, '' );
		return is_string( $name ) ? $name : '';
	}

	/**
	 * Segredo enviado pelo Telegram no cabeçalho X-Telegram-Bot-Api-Secret-Token.
	 */
	public static function webhook_secret( bool $regenerate = false ): string {
		$secret = get_option( self::OPT_SECRET, '' );
		if ( $regenerate || ! is_string( $secret ) || ! preg_match( '/^[a-f0-9]{48}$/', $secret ) ) {
			$secret = bin2hex( random_bytes( 24 ) );
			update_option( self::OPT_SECRET, $secret, false );
		}
		return $secret;
	}
}
