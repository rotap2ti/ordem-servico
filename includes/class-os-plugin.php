<?php
/**
 * Orquestração do plugin.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;
	private static bool $vendor_loaded = false;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Diretório vendor/ (com barra final). */
	public static function vendor_dir(): string {
		return (string) apply_filters( 'os_vendor_dir', OS_PLUGIN_DIR . 'vendor/' );
	}

	/**
	 * Carrega o autoload do Composer já existente em vendor/ (Dompdf e Longman Telegram Bot).
	 */
	public static function load_vendor(): bool {
		if ( self::$vendor_loaded ) {
			return true;
		}
		$autoload = self::vendor_dir() . 'autoload.php';
		if ( ! is_readable( $autoload ) ) {
			return false;
		}
		require_once $autoload;
		self::$vendor_loaded = true;
		return true;
	}

	public function run(): void {
		load_plugin_textdomain( 'ordem-servico', false, dirname( OS_PLUGIN_BASENAME ) . '/languages' );

		Database::maybe_upgrade();

		Public_Pages::init();
		Telegram_Service::init();

		add_action( 'init', array( $this, 'maybe_flush_rewrite' ), 99 );
		add_action( 'os_daily_cleanup', array( $this, 'cleanup' ) );

		if ( ! wp_next_scheduled( 'os_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'os_daily_cleanup' );
		}

		if ( is_admin() ) {
			require_once OS_PLUGIN_DIR . 'admin/class-os-admin.php';
			Admin::init();
		}
	}

	/** Regrava as regras de reescrita quando necessário (ativação/atualização). */
	public function maybe_flush_rewrite(): void {
		if ( get_option( 'os_flush_rewrite' ) ) {
			flush_rewrite_rules( false );
			delete_option( 'os_flush_rewrite' );
		}
	}

	/** Limpeza diária de arquivos órfãos, temporários e logs antigos. */
	public function cleanup(): void {
		Storage::cleanup();
		Logger::prune();
	}
}
