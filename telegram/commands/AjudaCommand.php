<?php
/**
 * Comando /ajuda.
 *
 * @package OrdemServico
 */

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use OrdemServico\Telegram\Support;

defined( 'ABSPATH' ) || exit;

class AjudaCommand extends UserCommand {

	protected $name         = 'ajuda';
	protected $description  = 'Mostrar os comandos disponíveis';
	protected $usage        = '/ajuda';
	protected $version      = '1.0.0';
	protected $private_only = true;

	public function execute(): ServerResponse {
		$denied = Support::guard( $this );
		if ( $denied ) {
			return $denied;
		}
		return $this->replyToChat( Support::help_text(), array( 'parse_mode' => 'HTML' ) );
	}
}
