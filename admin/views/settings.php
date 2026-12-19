<?php
/**
 * Tela: Configurações (empresa, PDF e armazenamento).
 *
 * @package OrdemServico
 *
 * @var array<string,mixed> $settings Configurações atuais.
 */

use OrdemServico\Admin;
use OrdemServico\Storage;

defined( 'ABSPATH' ) || exit;

$logo_id  = (int) $settings['logo_id'];
$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
$dir      = Storage::dir();
?>
<div class="wrap os-admin">
	<h1><?php esc_html_e( 'Configurações', 'ordem-servico' ); ?></h1>
	<?php Admin::render( 'partials/flash' ); ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="os_save_settings">
		<?php wp_nonce_field( 'os_save_settings' ); ?>

		<h2 class="title"><?php esc_html_e( 'Dados da empresa / prestador (exibidos no PDF e na página pública)', 'ordem-servico' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="os-empresa"><?php esc_html_e( 'Nome da empresa ou prestador', 'ordem-servico' ); ?></label></th>
				<td><input type="text" id="os-empresa" name="empresa_nome" class="regular-text" maxlength="120" value="<?php echo esc_attr( (string) $settings['empresa_nome'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Logotipo', 'ordem-servico' ); ?></th>
				<td>
					<input type="hidden" id="os-logo-id" name="logo_id" value="<?php echo esc_attr( (string) $logo_id ); ?>">
					<div id="os-logo-preview" class="os-logo-preview">
						<?php if ( $logo_url ) : ?>
							<img src="<?php echo esc_url( $logo_url ); ?>" alt="">
						<?php endif; ?>
					</div>
					<p>
						<button type="button" class="button" id="os-logo-select"><?php esc_html_e( 'Selecionar logotipo', 'ordem-servico' ); ?></button>
						<button type="button" class="button" id="os-logo-remove" <?php echo $logo_id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remover', 'ordem-servico' ); ?></button>
					</p>
					<p class="description"><?php esc_html_e( 'Formatos aceitos no PDF: JPG, PNG ou GIF (até 1,5 MB).', 'ordem-servico' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="os-telefone"><?php esc_html_e( 'Telefone', 'ordem-servico' ); ?></label></th>
				<td><input type="text" id="os-telefone" name="telefone" class="regular-text" maxlength="30" value="<?php echo esc_attr( (string) $settings['telefone'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="os-email"><?php esc_html_e( 'E-mail', 'ordem-servico' ); ?></label></th>
				<td><input type="email" id="os-email" name="email" class="regular-text" value="<?php echo esc_attr( (string) $settings['email'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="os-endereco"><?php esc_html_e( 'Endereço', 'ordem-servico' ); ?></label></th>
				<td><textarea id="os-endereco" name="endereco" rows="3" class="large-text" maxlength="300"><?php echo esc_textarea( (string) $settings['endereco'] ); ?></textarea></td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Documento PDF', 'ordem-servico' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="os-obs"><?php esc_html_e( 'Texto de observações padrão', 'ordem-servico' ); ?></label></th>
				<td>
					<textarea id="os-obs" name="obs_padrao" rows="4" class="large-text" maxlength="1000"><?php echo esc_textarea( (string) $settings['obs_padrao'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Se vazio, o PDF traz linhas em branco para anotações manuscritas.', 'ordem-servico' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="os-rodape"><?php esc_html_e( 'Rodapé do PDF', 'ordem-servico' ); ?></label></th>
				<td><textarea id="os-rodape" name="rodape_pdf" rows="2" class="large-text" maxlength="300"><?php echo esc_textarea( (string) $settings['rodape_pdf'] ); ?></textarea></td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Armazenamento', 'ordem-servico' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="os-subdir"><?php esc_html_e( 'Pasta dos PDFs em uploads', 'ordem-servico' ); ?></label></th>
				<td>
					<input type="text" id="os-subdir" name="pdf_subdir" class="regular-text" maxlength="40" pattern="[A-Za-z0-9_\-]+" value="<?php echo esc_attr( (string) $settings['pdf_subdir'] ); ?>">
					<p class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: caminho */
								__( 'Pasta atual: %s', 'ordem-servico' ),
								null !== $dir ? 'wp-content/uploads/' . Storage::subdir() : __( 'indisponível', 'ordem-servico' )
							)
						);
						?>
						— <?php esc_html_e( 'Somente letras, números, hífen e sublinhado. PDFs já gerados continuam acessíveis na pasta anterior; os novos usarão a nova pasta. A pasta é protegida contra acesso direto e execução de scripts.', 'ordem-servico' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Desinstalação', 'ordem-servico' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="remover_dados" value="1" <?php checked( 1, (int) $settings['remover_dados'] ); ?>>
						<?php esc_html_e( 'Remover todos os dados (ordens, tabelas, PDFs e configurações) ao excluir o plugin', 'ordem-servico' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Por segurança, os dados são preservados por padrão.', 'ordem-servico' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Salvar configurações', 'ordem-servico' ) ); ?>
	</form>
</div>
