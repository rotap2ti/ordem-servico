<?php
/**
 * Comando /listar_os.
 *
 * @package OrdemServico
 */

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use OrdemServico\Orders;
use OrdemServico\Telegram\Support;

defined( 'ABSPATH' ) || exit;

class ListarOsCommand extends UserCommand {

	protected $name         = 'listar_os';
	protected $description  = 'Listar as ordens de serviço recentes';
	protected $usage        = '/listar_os';
	protected $version      = '1.0.0';
	protected $private_only = true;

	public function execute(): ServerResponse {
		$denied = Support::guard( $this );
		if ( $denied ) {
			return $denied;
		}

		$chat_id = (int) $this->getMessage()->getChat()->getId();
		$orders  = Orders::recent( 10 );

		if ( empty( $orders ) ) {
			return Support::send( $chat_id, 'Nenhuma ordem de serviço cadastrada ainda. Use /nova_os para criar a primeira.' );
		}

		$lines = array( '📋 <b>Ordens de serviço recentes</b>', '' );
		foreach ( $orders as $order ) {
			$lines[] = '<b>Nº ' . Orders::format_numero( $order->numero_os ) . '</b> · ' . Support::esc( Support::truncate( $order->cliente_nome, 60 ) )
				. "\n    " . Orders::format_money( $order->valor_total )
				. ' · ' . Support::esc( Orders::status_label( $order->status ) )
				. ' · ' . Orders::local_datetime( $order->created_at, 'd/m/Y' );
		}
		$lines[] = '';
		$lines[] = 'Para ver os detalhes: /consultar_os NÚMERO';

		return Support::send( $chat_id, implode( "\n", $lines ) );
	}
}
