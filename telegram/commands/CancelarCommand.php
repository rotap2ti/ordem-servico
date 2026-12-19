<?php
/**
 * Comando /cancelar: cancela a operação em andamento.
 *
 * @package OrdemServico
 */

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Conversation;
use OrdemServico\Telegram\Support;

defined( 'ABSPATH' ) || exit;

class CancelarCommand extends UserCommand {

	protected $name         = 'cancelar';
	protected $description  = 'Cancelar a operação em andamento';
	protected $usage        = '/cancelar';
	protected $version      = '1.0.0';
	protected $private_only = true;
	protected $need_mysql   = true;

	public function execute(): ServerResponse {
		$denied = Support::guard( $this );
		if ( $denied ) {
			return $denied;
		}

		$message      = $this->getMessage();
		$conversation = new Conversation( (int) $message->getFrom()->getId(), (int) $message->getChat()->getId() );
		$chat_id      = (int) $message->getChat()->getId();

		if ( $conversation->exists() ) {
			$conversation->cancel();
			return Support::send( $chat_id, '❌ Operação cancelada.' );
		}
		return Support::send( $chat_id, 'Nenhuma operação em andamento.' );
	}
}
