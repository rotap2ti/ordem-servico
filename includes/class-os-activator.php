<?php
/**
 * Ativação e desativação do plugin.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Activator {

	/**
	 * @param bool $network_wide Ativação em toda a rede (multisite).
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}
		self::activate_site();
	}

	private static function activate_site(): void {
		Database::install();
		update_option( Database::OPT_DB_VERSION, OS_DB_VERSION, false );

		Security::grant_capabilities();
		Storage::ensure_dir();

		if ( Plugin::load_vendor() ) {
			Database::ensure_telegram_tables();
		}

		if ( ! wp_next_scheduled( 'os_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'os_daily_cleanup' );
		}

		Public_Pages::register_rewrite();
		flush_rewrite_rules( false );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'os_daily_cleanup' );
		flush_rewrite_rules( false );
	}
}
