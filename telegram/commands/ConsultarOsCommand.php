<?php
/**
 * Comando /consultar_os: consulta uma OS pelo número.
 *
 * @package OrdemServico
 */

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Conversation;
use OrdemServico\Orders;
use OrdemServico\Telegram\Support;

defined( 'ABSPATH' ) || exit;

class ConsultarOsCommand extends UserCommand {

	protected $name         = 'consultar_os';
	protected $description  = 'Consultar uma ordem de serviço pelo número';
	protected $usage        = '/consultar_os <número>';
	protected $version      = '1.0.0';
	protected $private_only = true;
	protected $need_mysql   = true;

	public function execute(): ServerResponse {
		$denied = Support::guard( $this );
		if ( $denied ) {
			return $denied;
		}

		$message = $this->getMessage();
		$user_id = (int) $message->getFrom()->getId();
		$chat_id = (int) $message->getChat()->getId();
		$is_cmd  = 'command' === $message->getType();
		$arg     = trim( (string) ( $is_cmd ? $message->getText( true ) : $message->getText() ) );

		if ( $is_cmd && '' === $arg ) {
			$conversation        = new Conversation( $user_id, $chat_id, 'consultar_os' );
			$conversation->notes = array( 'state' => 'numero' );
			$conversation->update();
			return Support::send( $chat_id, 'Informe o número da ordem de serviço (ex.: 123):' );
		}

		$numero = null;
		if ( preg_match( '/^#?0*(\d{1,12})$/', $arg, $m ) ) {
			$numero = (int) $m[1];
		}

		if ( null === $numero || $numero < 1 ) {
			return Support::send( $chat_id, '⚠️ Número inválido. Informe apenas o número da OS (ex.: 123) ou use /cancelar.' );
		}

		// A consulta encerra a conversa de espera, se existir.
		$conversation = new Conversation( $user_id, $chat_id );
		if ( $conversation->exists() && 'consultar_os' === $conversation->getCommand() ) {
			$conversation->stop();
		}

		$order = Orders::get_by_numero( $numero );
		if ( ! $order ) {
			return Support::send( $chat_id, '❌ Ordem de serviço Nº ' . Orders::format_numero( $numero ) . ' não encontrada.' );
		}

		return Support::send_safe( $chat_id, Support::order_text( $order ), Support::order_keyboard( $order ) );
	}
}
