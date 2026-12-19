<?php
/**
 * Mensagens (flash) da tela administrativa.
 *
 * @package OrdemServico
 */

defined( 'ABSPATH' ) || exit;

foreach ( \OrdemServico\Admin::take_flash() as $os_flash ) :
	?>
	<div class="notice notice-<?php echo esc_attr( $os_flash['type'] ); ?> is-dismissible">
		<p><?php echo esc_html( $os_flash['message'] ); ?></p>
	</div>
	<?php
endforeach;
