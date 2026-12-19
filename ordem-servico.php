<?php
/**
 * Plugin Name:       Ordem de Serviço
 * Description:       Criação, gerenciamento, compartilhamento e emissão (PDF) de Ordens de Serviço, pelo painel do WordPress ou por um bot do Telegram.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Rota Paralela
 * Author URI:        https://rotaparalela.com.br
 * Plugin URI:        https://github.com/rotap2ti/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ordem-servico
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'OS_VERSION', '1.0.0' );
define( 'OS_DB_VERSION', '1.0.0' );
define( 'OS_MIN_PHP', '8.1' );
define( 'OS_PLUGIN_FILE', __FILE__ );
define( 'OS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

if ( version_compare( PHP_VERSION, OS_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: versão mínima do PHP, 2: versão atual do PHP */
					__( 'O plugin Ordem de Serviço requer PHP %1$s ou superior. Versão atual: %2$s.', 'ordem-servico' ),
					OS_MIN_PHP,
					PHP_VERSION
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once OS_PLUGIN_DIR . 'includes/class-os-security.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-logger.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-settings.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-storage.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-database.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-orders.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-pdf.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-public.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-telegram.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-activator.php';
require_once OS_PLUGIN_DIR . 'includes/class-os-plugin.php';

register_activation_hook( __FILE__, array( 'OrdemServico\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'OrdemServico\\Activator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		OrdemServico\Plugin::instance()->run();
	}
);
