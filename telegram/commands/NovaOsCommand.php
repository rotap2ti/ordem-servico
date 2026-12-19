<?php
/**
 * Comando /nova_os: inicia e conduz a conversa de criação de OS.
 *
 * @package OrdemServico
 */

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use OrdemServico\Telegram\NewOrderConversation;
use OrdemServico\Telegram\Support;

defined( 'ABSPATH' ) || exit;

class NovaOsCommand extends UserCommand {

	protected $name         = 'nova_os';
	protected $description  = 'Criar nova ordem de serviço';
	protected $usage        = '/nova_os';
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

		// Mensagem do tipo "comando" (/nova_os) inicia uma nova conversa;
		// qualquer outra mensagem chega aqui como continuação da conversa ativa.
		if ( 'command' === $message->getType() ) {
			return NewOrderConversation::start( $user_id, $chat_id );
		}
		return NewOrderConversation::handle_message( $user_id, $chat_id, trim( (string) $message->getText() ) );
	}
}
