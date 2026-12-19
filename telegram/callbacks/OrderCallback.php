<?php
/**
 * Tratamento dos botões inline (callback queries) do bot.
 *
 * @package OrdemServico
 */

namespace OrdemServico\Telegram;

use Longman\TelegramBot\Entities\CallbackQuery;
use Longman\TelegramBot\Entities\ServerResponse;
use OrdemServico\Logger;
use OrdemServico\Orders;
use OrdemServico\Telegram_Service;

defined( 'ABSPATH' ) || exit;

final class OrderCallback {

	/**
	 * @return ServerResponse|null Resposta ao callback, ou null se os dados não forem deste plugin.
	 */
	public static function handle( CallbackQuery $query ): ?ServerResponse {
		$data = $query->getData();
		if ( ! is_string( $data ) || 0 !== strpos( $data, 'os:' ) ) {
			return null;
		}

		$user    = $query->getFrom();
		$message = $query->getMessage();
		if ( ! $user || ! $message ) {
			return $query->answer();
		}

		$user_id    = (int) $user->getId();
		$chat_id    = (int) $message->getChat()->getId();
		$message_id = (int) $message->getMessageId();

		// Revalida a autorização e o tipo de chat a cada botão pressionado.
		if ( ! Telegram_Service::is_authorized( $user_id ) || ! $message->getChat()->isPrivateChat() ) {
			Logger::warning( 'Botão recusado: usuário não autorizado.', array( 'telegram_user_id' => $user_id ) );
			return $query->answer(
				array(
					'text'       => 'Acesso não autorizado.',
					'show_alert' => true,
				)
			);
		}

		try {
			$parts  = explode( ':', $data );
			$action = $parts[1] ?? '';

			if ( 'pdf' === $action ) {
				$order = isset( $parts[2] ) && ctype_digit( $parts[2] ) ? Orders::get( (int) $parts[2] ) : null;
				if ( ! $order ) {
					return $query->answer(
						array(
							'text'       => 'Ordem de serviço não encontrada.',
							'show_alert' => true,
						)
					);
				}
				$sent = Support::send_pdf( $chat_id, $order );
				return $query->answer( array( 'text' => $sent ? 'PDF enviado.' : 'PDF indisponível no momento.' ) );
			}

			if ( in_array( $action, array( 'add', 'fin', 'ok', 'cancel' ), true ) ) {
				return $query->answer( array( 'text' => NewOrderConversation::handle_callback( $action, $user_id, $chat_id, $message_id ) ) );
			}
		} catch ( \Throwable $e ) {
			Logger::error(
				'Erro ao tratar botão do Telegram.',
				array(
					'erro' => $e->getMessage(),
					'arquivo' => basename( $e->getFile() ) . ':' . $e->getLine(),
				)
			);
			return $query->answer(
				array(
					'text'       => 'Ocorreu um erro. Tente novamente.',
					'show_alert' => true,
				)
			);
		}

		return $query->answer();
	}
}
