<?php
/**
 * Listagem de ordens de serviço.
 *
 * @package OrdemServico
 *
 * @var array  $result Resultado paginado (items, total, pages, page).
 * @var string $q      Termo pesquisado.
 * @var string $status Filtro de status.
 */

use OrdemServico\Admin;
use OrdemServico\Orders;
use OrdemServico\Public_Pages;
use OrdemServico\Security;

defined( 'ABSPATH' ) || exit;

$can_delete = current_user_can( Security::CAP_DELETE );
?>
<div class="wrap os-admin">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Ordens de Serviço', 'ordem-servico' ); ?></h1>
	<a href="<?php echo esc_url( Admin::page_url( 'os-nova' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Nova Ordem de Serviço', 'ordem-servico' ); ?></a>
	<hr class="wp-header-end">

	<?php Admin::render( 'partials/flash' ); ?>

	<form method="get" class="os-search">
		<input type="hidden" name="page" value="os-ordens">
		<label class="screen-reader-text" for="os-search-input"><?php esc_html_e( 'Pesquisar', 'ordem-servico' ); ?></label>
		<input type="search" id="os-search-input" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Nome do cliente ou nº da OS', 'ordem-servico' ); ?>">
		<select name="status" aria-label="<?php esc_attr_e( 'Filtrar por status', 'ordem-servico' ); ?>">
			<option value=""><?php esc_html_e( 'Todos os status', 'ordem-servico' ); ?></option>
			<?php foreach ( Orders::statuses() as $slug => $label ) : ?>
				<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $status, $slug ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Pesquisar', 'ordem-servico' ); ?></button>
		<?php if ( '' !== $q || '' !== $status ) : ?>
			<a href="<?php echo esc_url( Admin::page_url( 'os-ordens' ) ); ?>"><?php esc_html_e( 'Limpar filtros', 'ordem-servico' ); ?></a>
		<?php endif; ?>
	</form>

	<p class="os-count">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %d: total de ordens */
				_n( '%d ordem de serviço', '%d ordens de serviço', $result['total'], 'ordem-servico' ),
				$result['total']
			)
		);
		?>
	</p>

	<div class="os-table-wrap">
	<table class="wp-list-table widefat striped os-table">
		<thead>
			<tr>
				<th scope="col" class="column-numero"><?php esc_html_e( 'Nº', 'ordem-servico' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Cliente', 'ordem-servico' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Data de criação', 'ordem-servico' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Valor total', 'ordem-servico' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'ordem-servico' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ações', 'ordem-servico' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $result['items'] ) ) : ?>
			<tr><td colspan="6"><?php esc_html_e( 'Nenhuma ordem de serviço encontrada.', 'ordem-servico' ); ?></td></tr>
		<?php endif; ?>

		<?php
		foreach ( $result['items'] as $os_item ) :
			$share  = Public_Pages::share_links( $os_item );
			$active = 1 === (int) $os_item->link_ativo;
			?>
			<tr>
				<td><strong><a href="
				<?php
				echo esc_url(
					Admin::page_url(
						'os-ordens',
						array(
							'action' => 'view',
							'id' => $os_item->id,
						)
					)
				);
				?>
										"><?php echo esc_html( Orders::format_numero( $os_item->numero_os ) ); ?></a></strong></td>
				<td><?php echo esc_html( $os_item->cliente_nome ); ?></td>
				<td><?php echo esc_html( Orders::local_datetime( $os_item->created_at ) ); ?></td>
				<td><?php echo esc_html( Orders::format_money( $os_item->valor_total ) ); ?></td>
				<td><span class="os-badge os-badge-<?php echo esc_attr( $os_item->status ); ?>"><?php echo esc_html( Orders::status_label( $os_item->status ) ); ?></span></td>
				<td class="os-actions">
					<a href="
					<?php
					echo esc_url(
						Admin::page_url(
							'os-ordens',
							array(
								'action' => 'view',
								'id' => $os_item->id,
							)
						)
					);
					?>
								"><?php esc_html_e( 'Visualizar', 'ordem-servico' ); ?></a> |
					<a href="
					<?php
					echo esc_url(
						Admin::page_url(
							'os-ordens',
							array(
								'action' => 'edit',
								'id' => $os_item->id,
							)
						)
					);
					?>
								"><?php esc_html_e( 'Editar', 'ordem-servico' ); ?></a> |
					<a href="<?php echo esc_url( Admin::action_url( 'os_pdf', $os_item->id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Gerar PDF', 'ordem-servico' ); ?></a> |
					<?php if ( $active ) : ?>
						<span class="os-share">
							<button type="button" class="button-link os-share-toggle" aria-expanded="false"><?php esc_html_e( 'Compartilhar', 'ordem-servico' ); ?> ▾</button>
							<span class="os-share-menu" hidden>
								<a href="<?php echo esc_url( $share['whatsapp'] ); ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
								<a href="<?php echo esc_url( $share['telegram'] ); ?>" target="_blank" rel="noopener noreferrer">Telegram</a>
								<a href="<?php echo esc_url( $share['facebook'] ); ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
								<button type="button" class="button-link" data-os-native data-os-url="<?php echo esc_url( $share['url'] ); ?>" data-os-title="<?php echo esc_attr( $share['text'] ); ?>" hidden><?php esc_html_e( 'Compartilhar…', 'ordem-servico' ); ?></button>
								<button type="button" class="button-link" data-os-copy="<?php echo esc_url( $share['url'] ); ?>"><?php esc_html_e( 'Copiar link', 'ordem-servico' ); ?></button>
							</span>
						</span> |
						<button type="button" class="button-link" data-os-copy="<?php echo esc_url( $share['url'] ); ?>"><?php esc_html_e( 'Copiar link público', 'ordem-servico' ); ?></button>
					<?php else : ?>
						<span class="description"><?php esc_html_e( 'Link revogado', 'ordem-servico' ); ?></span>
					<?php endif; ?>
					<?php if ( $can_delete ) : ?>
						|
						<a href="<?php echo esc_url( Admin::action_url( 'os_delete_order', $os_item->id ) ); ?>" class="os-delete" data-os-confirm="delete"><?php esc_html_e( 'Excluir', 'ordem-servico' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>

	<?php if ( $result['pages'] > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $result['page'],
						'total'     => $result['pages'],
						'prev_text' => '‹',
						'next_text' => '›',
					)
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>
