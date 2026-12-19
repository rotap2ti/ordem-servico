<?php
/**
 * Tela: Editar Ordem de Serviço.
 *
 * @package OrdemServico
 *
 * @var object              $order Ordem de serviço.
 * @var array<string,mixed> $old   Dados devolvidos após erro de validação.
 */

use OrdemServico\Admin;
use OrdemServico\Orders;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap os-admin">
	<h1>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: número da OS */
				__( 'Editar Ordem de Serviço Nº %s', 'ordem-servico' ),
				Orders::format_numero( $order->numero_os )
			)
		);
		?>
	</h1>
	<?php Admin::render( 'partials/flash' ); ?>
	<?php
	Admin::render(
		'partials/order-form',
		array(
			'order' => $order,
			'old' => $old,
		)
	);
	?>
</div>
