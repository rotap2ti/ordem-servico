<?php
/**
 * Desinstalação: remove dados somente se a opção "Remover todos os dados" estiver ativada.
 *
 * @package OrdemServico
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

define( 'OS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OS_PLUGIN_FILE', __FILE__ );
define( 'OS_VERSION', '1.0.0' );
define( 'OS_DB_VERSION', '1.0.0' );

require_once OS_PLUGIN_DIR . 'includes/class-os-security.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-logger.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-settings.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-storage.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-database.php';

/**
 * Remove os dados de um site.
 */
function os_uninstall_site(): void {
	wp_clear_scheduled_hook( 'os_daily_cleanup' );

	$settings = get_option( 'os_settings', array() );
	$remove   = is_array( $settings ) && ! empty( $settings['remover_dados'] );

	if ( ! $remove ) {
		return; // Preserva ordens, tabelas, PDFs e configurações.
	}

	OrdemServico\Storage::remove_all();
	OrdemServico\Database::drop_all();
	OrdemServico\Security::revoke_capabilities();

	$options = array(
		'os_settings',
		'os_db_version',
		'os_tg_schema_hash',
		'os_telegram_token',
		'os_telegram_bot_username',
		'os_telegram_webhook_secret',
		'os_log_key',
		'os_flush_rewrite',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	flush_rewrite_rules( false );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $site_id ) {
		switch_to_blog( (int) $site_id );
		os_uninstall_site();
		restore_current_blog();
	}
} else {
	os_uninstall_site();
}
