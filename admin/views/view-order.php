<?php
/**
 * Tela: Visualizar Ordem de Serviço (detalhes, PDF e link público).
 *
 * @package OrdemServico
 *
 * @var object $order Ordem de serviço.
 */

use OrdemServico\Admin;
use OrdemServico\Orders;
use OrdemServico\Pdf;
use OrdemServico\Public_Pages;
use OrdemServico\Security;

defined( 'ABSPATH' ) || exit;

$share      = Public_Pages::share_links( $order );
$active     = 1 === (int) $order->link_ativo;
$pdf_valid  = null !== Pdf::valid_path( $order );
$can_delete = current_user_can( Security::CAP_DELETE );
?>
<div class="wrap os-admin">
	<h1 class="wp-heading-inline">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: número da OS */
				__( 'Ordem de Serviço Nº %s', 'ordem-servico' ),
				Orders::format_numero( $order->numero_os )
			)
		);
		?>
	</h1>
	<a href="<?php echo esc_url( Admin::page_url( 'os-ordens' ) ); ?>" class="page-title-action"><?php esc_html_e( '← Voltar à lista', 'ordem-servico' ); ?></a>
	<hr class="wp-header-end">

	<?php Admin::render( 'partials/flash' ); ?>

	<div class="os-grid">
		<div class="os-card">
			<h2><?php esc_html_e( 'Dados da ordem', 'ordem-servico' ); ?></h2>
			<table class="os-details">
				<tr><th><?php esc_html_e( 'Cliente', 'ordem-servico' ); ?></th><td><?php echo esc_html( $order->cliente_nome ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Status', 'ordem-servico' ); ?></th><td><span class="os-badge os-badge-<?php echo esc_attr( $order->status ); ?>"><?php echo esc_html( Orders::status_label( $order->status ) ); ?></span></td></tr>
				<tr><th><?php esc_html_e( 'Data de criação', 'ordem-servico' ); ?></th><td><?php echo esc_html( Orders::local_datetime( $order->created_at ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Última alteração', 'ordem-servico' ); ?></th><td><?php echo esc_html( Orders::local_datetime( $order->updated_at ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Origem', 'ordem-servico' ); ?></th><td><?php echo 'telegram' === $order->origem ? esc_html__( 'Telegram', 'ordem-servico' ) : esc_html__( 'Painel', 'ordem-servico' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Valor total', 'ordem-servico' ); ?></th><td><strong><?php echo esc_html( Orders::format_money( $order->valor_total ) ); ?></strong></td></tr>
			</table>

			<h3><?php esc_html_e( 'Serviços', 'ordem-servico' ); ?></h3>
			<ol class="os-services-list">
				<?php foreach ( $order->servicos as $descricao ) : ?>
					<li><?php echo nl2br( esc_html( $descricao ) ); ?></li>
				<?php endforeach; ?>
			</ol>

			<p>
				<a class="button button-primary" href="
				<?php
				echo esc_url(
					Admin::page_url(
						'os-ordens',
						array(
							'action' => 'edit',
							'id' => $order->id,
						)
					)
				);
				?>
				"><?php esc_html_e( 'Editar', 'ordem-servico' ); ?></a>
				<?php if ( $can_delete ) : ?>
					<a class="button os-delete" href="<?php echo esc_url( Admin::action_url( 'os_delete_order', $order->id ) ); ?>" data-os-confirm="delete"><?php esc_html_e( 'Excluir', 'ordem-servico' ); ?></a>
				<?php endif; ?>
			</p>
		</div>

		<div class="os-card">
			<h2><?php esc_html_e( 'Documento PDF', 'ordem-servico' ); ?></h2>
			<p>
				<?php if ( $pdf_valid ) : ?>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: data e hora */
							__( 'PDF gerado em %s.', 'ordem-servico' ),
							Orders::local_datetime( $order->pdf_gerado_em )
						)
					);
					?>
				<?php else : ?>
					<?php esc_html_e( 'Nenhum PDF atual. Ele será gerado ao abrir o documento.', 'ordem-servico' ); ?>
				<?php endif; ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( Admin::action_url( 'os_pdf', $order->id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Abrir PDF', 'ordem-servico' ); ?></a>
				<a class="button" href="<?php echo esc_url( Admin::action_url( 'os_pdf', $order->id, array( 'download' => 1 ) ) ); ?>"><?php esc_html_e( 'Baixar PDF', 'ordem-servico' ); ?></a>
				<a class="button" href="<?php echo esc_url( Admin::action_url( 'os_regen_pdf', $order->id ) ); ?>"><?php esc_html_e( 'Regenerar PDF', 'ordem-servico' ); ?></a>
			</p>
			<p class="description"><?php esc_html_e( 'O PDF é reaproveitado enquanto a ordem não for alterada. Use "Regenerar" após mudar logotipo ou dados da empresa nas configurações.', 'ordem-servico' ); ?></p>

			<h2><?php esc_html_e( 'Link público', 'ordem-servico' ); ?></h2>
			<?php if ( $active ) : ?>
				<p><input type="text" class="large-text os-link-field" readonly value="<?php echo esc_url( $share['url'] ); ?>" onclick="this.select();"></p>
				<p>
					<button type="button" class="button" data-os-copy="<?php echo esc_url( $share['url'] ); ?>"><?php esc_html_e( 'Copiar link', 'ordem-servico' ); ?></button>
					<a class="button" href="<?php echo esc_url( $share['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Abrir página pública', 'ordem-servico' ); ?></a>
				</p>
				<p class="os-share-row">
					<a class="button" href="<?php echo esc_url( $share['whatsapp'] ); ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
					<a class="button" href="<?php echo esc_url( $share['telegram'] ); ?>" target="_blank" rel="noopener noreferrer">Telegram</a>
					<a class="button" href="<?php echo esc_url( $share['facebook'] ); ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
					<button type="button" class="button" data-os-native data-os-url="<?php echo esc_url( $share['url'] ); ?>" data-os-title="<?php echo esc_attr( $share['text'] ); ?>" hidden><?php esc_html_e( 'Compartilhar…', 'ordem-servico' ); ?></button>
				</p>
			<?php else : ?>
				<p><em><?php esc_html_e( 'O link público está revogado: a página e o PDF públicos não estão acessíveis.', 'ordem-servico' ); ?></em></p>
			<?php endif; ?>
			<p>
				<a class="button" href="<?php echo esc_url( Admin::action_url( 'os_renew_link', $order->id ) ); ?>" data-os-confirm="renew"><?php esc_html_e( 'Renovar link', 'ordem-servico' ); ?></a>
				<a class="button" href="<?php echo esc_url( Admin::action_url( 'os_toggle_link', $order->id ) ); ?>" <?php echo $active ? 'data-os-confirm="revoke"' : ''; ?>><?php echo $active ? esc_html__( 'Revogar link', 'ordem-servico' ) : esc_html__( 'Reativar link', 'ordem-servico' ); ?></a>
			</p>
			<p class="description"><?php esc_html_e( 'Renovar gera um novo endereço e invalida o anterior. Revogar desativa o acesso público sem excluir a ordem.', 'ordem-servico' ); ?></p>
		</div>
	</div>
</div>
