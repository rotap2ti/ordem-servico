<?php
/**
 * Comando /start.
 *
 * @package OrdemServico
 */

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use OrdemServico\Telegram\Support;

defined( 'ABSPATH' ) || exit;

class StartCommand extends UserCommand {

	protected $name         = 'start';
	protected $description  = 'Iniciar o bot';
	protected $usage        = '/start';
	protected $version      = '1.0.0';
	protected $private_only = true;

	public function execute(): ServerResponse {
		$denied = Support::guard( $this );
		if ( $denied ) {
			return $denied;
		}
		return $this->replyToChat(
			"👋 <b>Olá! Sou o bot de Ordens de Serviço.</b>\n\nCrie, consulte e receba o PDF das suas ordens de serviço diretamente por aqui.\n\n" . Support::help_text(),
			array(
				'parse_mode'               => 'HTML',
				'disable_web_page_preview' => true,
			)
		);
	}
}
