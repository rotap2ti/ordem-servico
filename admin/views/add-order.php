<?php
/**
 * Tela: Nova Ordem de Serviço.
 *
 * @package OrdemServico
 *
 * @var array<string,mixed> $old Dados devolvidos após erro de validação.
 */

use OrdemServico\Admin;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap os-admin">
	<h1><?php esc_html_e( 'Nova Ordem de Serviço', 'ordem-servico' ); ?></h1>
	<?php Admin::render( 'partials/flash' ); ?>
	<?php
	Admin::render(
		'partials/order-form',
		array(
			'order' => null,
			'old' => $old,
		)
	);
	?>
</div>
