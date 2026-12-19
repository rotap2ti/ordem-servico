<?php
/**
 * Tabelas do plugin (dbDelta) e tabelas internas da biblioteca Longman.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Database {

	public const OPT_DB_VERSION = 'os_db_version';
	public const OPT_TG_SCHEMA  = 'os_tg_schema_hash';

	public static function orders_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'os_ordens';
	}

	public static function services_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'os_servicos';
	}

	/** Prefixo das tabelas internas do Longman Telegram Bot (estado das conversas, etc.). */
	public static function telegram_prefix(): string {
		global $wpdb;
		return $wpdb->prefix . 'os_tg_';
	}

	/**
	 * Cria ou atualiza as tabelas do plugin.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$orders   = self::orders_table();
		$services = self::services_table();

		$sql_orders = "CREATE TABLE {$orders} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  numero_os bigint(20) unsigned DEFAULT NULL,
  cliente_nome varchar(191) NOT NULL DEFAULT '',
  valor_total decimal(12,2) NOT NULL DEFAULT 0.00,
  status varchar(20) NOT NULL DEFAULT 'aberta',
  token_publico varchar(64) NOT NULL DEFAULT '',
  link_ativo tinyint(1) NOT NULL DEFAULT 1,
  pdf_path varchar(255) NOT NULL DEFAULT '',
  pdf_hash char(64) NOT NULL DEFAULT '',
  pdf_gerado_em datetime DEFAULT NULL,
  origem varchar(20) NOT NULL DEFAULT 'admin',
  telegram_user_id bigint(20) DEFAULT NULL,
  request_key varchar(64) DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY numero_os (numero_os),
  UNIQUE KEY token_publico (token_publico),
  UNIQUE KEY request_key (request_key),
  KEY cliente_nome (cliente_nome),
  KEY status (status),
  KEY created_at (created_at)
) {$charset};";

		$sql_services = "CREATE TABLE {$services} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ordem_id bigint(20) unsigned NOT NULL,
  descricao text NOT NULL,
  ordem_exibicao smallint(5) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY ordem_id (ordem_id,ordem_exibicao)
) {$charset};";

		dbDelta( $sql_orders );
		dbDelta( $sql_services );
	}

	/**
	 * Executa a rotina de instalação/atualização quando a versão do banco muda.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::OPT_DB_VERSION ) === OS_DB_VERSION ) {
			return;
		}
		self::install();
		update_option( self::OPT_DB_VERSION, OS_DB_VERSION, false );
		update_option( 'os_flush_rewrite', 1, false );
	}

	/**
	 * Garante a existência das tabelas internas do Longman (prefixadas) a partir do
	 * structure.sql da biblioteca instalada em vendor/.
	 *
	 * @return true|WP_Error
	 */
	public static function ensure_telegram_tables() {
		global $wpdb;

		$file = Plugin::vendor_dir() . 'longman/telegram-bot/structure.sql';
		if ( ! is_readable( $file ) ) {
			return new WP_Error( 'os_tg_schema_missing', __( 'Arquivo structure.sql da biblioteca Longman não encontrado em vendor/.', 'ordem-servico' ) );
		}

		$raw  = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$hash = md5( $raw . '|' . self::telegram_prefix() );
		if ( get_option( self::OPT_TG_SCHEMA ) === $hash ) {
			return true;
		}

		$prefix = self::telegram_prefix();
		$sql    = preg_replace_callback(
			'/(CREATE TABLE IF NOT EXISTS|REFERENCES)(\s+)`(\w+)`/',
			static fn( array $m ): string => $m[1] . $m[2] . '`' . $prefix . $m[3] . '`',
			$raw
		);
		if ( ! is_string( $sql ) ) {
			return new WP_Error( 'os_tg_schema_parse', __( 'Falha ao preparar o esquema das tabelas do Telegram.', 'ordem-servico' ) );
		}

		$statements = preg_split( '/;\s*(?:\r?\n|$)/', $sql );
		foreach ( (array) $statements as $statement ) {
			$statement = trim( (string) $statement );
			if ( '' === $statement ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( false === $wpdb->query( $statement ) ) {
				Logger::error( 'Falha ao criar tabela do Telegram.', array( 'erro' => $wpdb->last_error ) );
				return new WP_Error( 'os_tg_schema_query', __( 'Falha ao criar as tabelas internas do Telegram. Consulte o registro de eventos.', 'ordem-servico' ) );
			}
		}

		update_option( self::OPT_TG_SCHEMA, $hash, false );
		return true;
	}

	/**
	 * Nomes (com prefixo) das tabelas internas do Longman existentes no banco.
	 *
	 * @return string[]
	 */
	public static function telegram_tables(): array {
		global $wpdb;
		$like = $wpdb->esc_like( self::telegram_prefix() ) . '%';
		return (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Remove todas as tabelas do plugin (somente na desinstalação com remoção de dados). */
	public static function drop_all(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
		foreach ( self::telegram_tables() as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' );
		}
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::services_table() ) . '`' );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::orders_table() ) . '`' );
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
		// phpcs:enable
	}
}
