<?php
/**
 * Formulário de cadastro/edição de OS (sem preço por serviço).
 *
 * @package OrdemServico
 *
 * @var object|null        $order Ordem existente (edição) ou null.
 * @var array<string,mixed> $old   Dados devolvidos após erro de validação.
 */

use OrdemServico\Admin;
use OrdemServico\Orders;

defined( 'ABSPATH' ) || exit;

$is_edit = ! empty( $order );

$cliente  = $old['cliente_nome'] ?? ( $is_edit ? $order->cliente_nome : '' );
$servicos = $old['servicos'] ?? ( $is_edit ? $order->servicos : array() );
$valor    = $old['valor_total'] ?? ( $is_edit ? Orders::money_input( $order->valor_total ) : '' );
$status_atual = $old['status'] ?? ( $is_edit ? $order->status : 'aberta' );

if ( empty( $servicos ) ) {
	$servicos = array( '' );
}
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="os-form" id="os-order-form">
	<input type="hidden" name="action" value="os_save_order">
	<input type="hidden" name="id" value="<?php echo esc_attr( $is_edit ? (string) $order->id : '0' ); ?>">
	<?php wp_nonce_field( 'os_save_order' ); ?>

	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="os-cliente"><?php esc_html_e( 'Nome completo do cliente', 'ordem-servico' ); ?></label></th>
			<td><input type="text" id="os-cliente" name="cliente_nome" class="regular-text" maxlength="<?php echo esc_attr( (string) Orders::MAX_CLIENT_LEN ); ?>" value="<?php echo esc_attr( $cliente ); ?>" required></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Serviços a executar', 'ordem-servico' ); ?></th>
			<td>
				<div id="os-services" data-max="<?php echo esc_attr( (string) Orders::MAX_SERVICES ); ?>">
					<?php foreach ( $servicos as $descricao ) : ?>
						<div class="os-service-row">
							<textarea name="servicos[]" rows="2" maxlength="<?php echo esc_attr( (string) Orders::MAX_SERVICE_LEN ); ?>" placeholder="<?php esc_attr_e( 'Descreva o serviço', 'ordem-servico' ); ?>"><?php echo esc_textarea( (string) $descricao ); ?></textarea>
							<button type="button" class="button os-remove-service"><?php esc_html_e( 'Remover', 'ordem-servico' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button" id="os-add-service">+ <?php esc_html_e( 'Adicionar serviço', 'ordem-servico' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'Cada serviço possui apenas uma descrição. O valor é informado somente no total da ordem.', 'ordem-servico' ); ?></p>
				<template id="os-service-template">
					<div class="os-service-row">
						<textarea name="servicos[]" rows="2" maxlength="<?php echo esc_attr( (string) Orders::MAX_SERVICE_LEN ); ?>" placeholder="<?php esc_attr_e( 'Descreva o serviço', 'ordem-servico' ); ?>"></textarea>
						<button type="button" class="button os-remove-service"><?php esc_html_e( 'Remover', 'ordem-servico' ); ?></button>
					</div>
				</template>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="os-valor"><?php esc_html_e( 'Valor total (R$)', 'ordem-servico' ); ?></label></th>
			<td>
				<input type="text" id="os-valor" name="valor_total" class="regular-text" inputmode="decimal" placeholder="0,00" value="<?php echo esc_attr( $valor ); ?>" required>
				<p class="description"><?php esc_html_e( 'Exemplos: 150, 150,00 ou 1.500,00.', 'ordem-servico' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="os-status"><?php esc_html_e( 'Status', 'ordem-servico' ); ?></label></th>
			<td>
				<select id="os-status" name="status">
					<?php foreach ( Orders::statuses() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $status_atual, $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
	</table>

	<p class="submit">
		<button type="submit" class="button button-primary"><?php echo $is_edit ? esc_html__( 'Salvar alterações', 'ordem-servico' ) : esc_html__( 'Salvar ordem de serviço', 'ordem-servico' ); ?></button>
		<a href="<?php echo esc_url( Admin::page_url( 'os-ordens' ) ); ?>" class="button"><?php esc_html_e( 'Cancelar', 'ordem-servico' ); ?></a>
	</p>
</form>
