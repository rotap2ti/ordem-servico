<?php
/**
 * Tela: Integração Telegram.
 *
 * @package OrdemServico
 *
 * @var array<string,mixed> $settings    Configurações.
 * @var bool                $vendor_ok   Biblioteca Longman disponível.
 * @var bool                $has_token   Token salvo.
 * @var string              $masked      Token mascarado.
 * @var string              $bot         Usuário do bot.
 * @var string              $webhook_url URL do webhook.
 * @var bool                $is_https    URL em HTTPS.
 * @var string[]            $log_lines   Últimas linhas do registro.
 */

use OrdemServico\Admin;

defined( 'ABSPATH' ) || exit;

$users_text = implode( "\n", array_map( 'strval', (array) $settings['telegram_usuarios'] ) );
?>
<div class="wrap os-admin">
	<h1><?php esc_html_e( 'Integração Telegram', 'ordem-servico' ); ?></h1>
	<?php Admin::render( 'partials/flash' ); ?>

	<?php if ( ! $vendor_ok ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'A biblioteca longman/telegram-bot não foi encontrada em vendor/. Execute "composer install" na pasta do plugin.', 'ordem-servico' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
		<input type="hidden" name="action" value="os_save_telegram">
		<?php wp_nonce_field( 'os_save_telegram' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Integração', 'ordem-servico' ); ?></th>
				<td>
					<label><input type="checkbox" name="telegram_ativo" value="1" <?php checked( 1, (int) $settings['telegram_ativo'] ); ?>> <?php esc_html_e( 'Ativar o bot do Telegram', 'ordem-servico' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="os-tg-token"><?php esc_html_e( 'Token do bot', 'ordem-servico' ); ?></label></th>
				<td>
					<input type="password" id="os-tg-token" name="telegram_token" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_token ? esc_attr( $masked ) : '123456789:AAAA…'; ?>">
					<?php if ( $has_token ) : ?>
						<p class="description">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: usuário do bot */
									__( 'Token salvo (criptografado). Bot: @%s. Deixe em branco para mantê-lo.', 'ordem-servico' ),
									'' !== $bot ? $bot : '?'
								)
							);
							?>
						</p>
						<label><input type="checkbox" name="telegram_limpar_token" value="1"> <?php esc_html_e( 'Remover o token salvo', 'ordem-servico' ); ?></label>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Crie o bot com o @BotFather e cole aqui o token. Ele é validado no Telegram antes de ser salvo.', 'ordem-servico' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="os-tg-users"><?php esc_html_e( 'IDs autorizados', 'ordem-servico' ); ?></label></th>
				<td>
					<textarea id="os-tg-users" name="telegram_usuarios" rows="4" class="regular-text" placeholder="123456789"><?php echo esc_textarea( $users_text ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Um ID numérico do Telegram por linha (ou separados por vírgula). Somente estes usuários, em conversa privada, podem usar o bot. Quem não estiver na lista recebe o próprio ID ao falar com o bot, para que você possa autorizá-lo.', 'ordem-servico' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Salvar', 'ordem-servico' ) ); ?>
	</form>

	<hr>
	<h2><?php esc_html_e( 'Webhook', 'ordem-servico' ); ?></h2>
	<p><?php esc_html_e( 'URL que o Telegram chamará (protegida por um segredo gerado automaticamente):', 'ordem-servico' ); ?></p>
	<p><code><?php echo esc_html( $webhook_url ); ?></code></p>
	<?php if ( ! $is_https ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'O Telegram só aceita webhooks em HTTPS. Configure o certificado SSL do site antes de registrar o webhook.', 'ordem-servico' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="os-inline-form">
		<input type="hidden" name="action" value="os_telegram_webhook">
		<?php wp_nonce_field( 'os_telegram_webhook' ); ?>
		<button type="submit" name="do" value="set" class="button button-primary" <?php disabled( ! $has_token || ! $vendor_ok ); ?>><?php esc_html_e( 'Configurar webhook', 'ordem-servico' ); ?></button>
		<button type="submit" name="do" value="info" class="button" <?php disabled( ! $has_token || ! $vendor_ok ); ?>><?php esc_html_e( 'Verificar status', 'ordem-servico' ); ?></button>
		<button type="submit" name="do" value="delete" class="button" <?php disabled( ! $has_token || ! $vendor_ok ); ?>><?php esc_html_e( 'Remover webhook', 'ordem-servico' ); ?></button>
	</form>

	<hr>
	<h2><?php esc_html_e( 'Como descobrir o seu ID do Telegram', 'ordem-servico' ); ?></h2>
	<p><?php esc_html_e( 'Envie qualquer mensagem ao bot: se o seu ID ainda não estiver autorizado, o bot responderá com ele. Cadastre o número acima e salve.', 'ordem-servico' ); ?></p>

	<h2><?php esc_html_e( 'Registro de eventos recentes', 'ordem-servico' ); ?></h2>
	<?php if ( empty( $log_lines ) ) : ?>
		<p class="description"><?php esc_html_e( 'Nenhum evento registrado neste mês.', 'ordem-servico' ); ?></p>
	<?php else : ?>
		<pre class="os-log"><?php echo esc_html( implode( "\n", $log_lines ) ); ?></pre>
	<?php endif; ?>
</div>
