<?php
/**
 * Funções de apoio compartilhadas pelos comandos, conversas e callbacks do Telegram.
 *
 * @package OrdemServico
 */

namespace OrdemServico\Telegram;

use Longman\TelegramBot\Commands\Command;
use Longman\TelegramBot\Entities\InlineKeyboard;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;
use OrdemServico\Logger;
use OrdemServico\Orders;
use OrdemServico\Pdf;
use OrdemServico\Public_Pages;
use OrdemServico\Telegram_Service;

defined( 'ABSPATH' ) || exit;

final class Support {

	public static function esc( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	public static function truncate( string $text, int $max ): string {
		return mb_strlen( $text ) > $max ? mb_substr( $text, 0, $max - 1 ) . '…' : $text;
	}

	/**
	 * Revalida a autorização do usuário dentro do comando (defesa em profundidade).
	 *
	 * @return ServerResponse|null Resposta de recusa, ou null se autorizado.
	 */
	public static function guard( Command $command ): ?ServerResponse {
		$message = $command->getMessage();
		$user    = $message ? $message->getFrom() : null;
		if ( $user && Telegram_Service::is_authorized( (int) $user->getId() ) && $message->getChat()->isPrivateChat() ) {
			return null;
		}
		Logger::warning( 'Comando recusado: usuário não autorizado.', array( 'telegram_user_id' => $user ? (int) $user->getId() : 0 ) );
		return Request::emptyResponse();
	}

	/** Remove os botões de uma mensagem já respondida (ignora falhas). */
	public static function clear_keyboard( int $chat_id, int $message_id ): void {
		try {
			Request::editMessageReplyMarkup(
				array(
					'chat_id'      => $chat_id,
					'message_id'   => $message_id,
					'reply_markup' => array( 'inline_keyboard' => array() ),
				)
			);
		} catch ( \Throwable $e ) {
			Logger::warning( 'Não foi possível remover os botões da mensagem.', array( 'erro' => $e->getMessage() ) );
		}
	}

	public static function send( int $chat_id, string $html, ?InlineKeyboard $keyboard = null ): ServerResponse {
		$data = array(
			'chat_id'                  => $chat_id,
			'text'                     => $html,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);
		if ( $keyboard ) {
			$data['reply_markup'] = $keyboard;
		}
		return Request::sendMessage( $data );
	}

	/**
	 * Envia uma mensagem com teclado; se o Telegram recusar (ex.: URL inválida em botão),
	 * reenvia sem o teclado para não perder a informação.
	 */
	public static function send_safe( int $chat_id, string $html, ?InlineKeyboard $keyboard = null ): ServerResponse {
		$response = self::send( $chat_id, $html, $keyboard );
		if ( null !== $keyboard && ! $response->isOk() ) {
			Logger::warning( 'Mensagem com botões recusada; reenviando sem botões.', array( 'erro' => (string) $response->getDescription() ) );
			return self::send( $chat_id, $html );
		}
		return $response;
	}

	/**
	 * Texto de resumo da OS (HTML do Telegram).
	 */
	public static function order_text( object $order ): string {
		$lines   = array();
		$lines[] = '📄 <b>Ordem de Serviço Nº ' . Orders::format_numero( $order->numero_os ) . '</b>';
		$lines[] = '👤 Cliente: ' . self::esc( $order->cliente_nome );
		$lines[] = '🗓 Emissão: ' . Orders::local_datetime( $order->created_at, 'd/m/Y H:i' );
		$lines[] = '📌 Status: ' . self::esc( Orders::status_label( $order->status ) );
		$lines[] = '';
		$lines[] = '🛠 <b>Serviços:</b>';
		foreach ( $order->servicos as $i => $servico ) {
			$lines[] = ( $i + 1 ) . '. ' . self::esc( self::truncate( $servico, 200 ) );
		}
		$lines[] = '';
		$lines[] = '💰 Valor total: <b>' . Orders::format_money( $order->valor_total ) . '</b>';

		return self::truncate( implode( "\n", $lines ), 3900 );
	}

	/**
	 * Teclado com o link público (se ativo) e o botão para receber o PDF.
	 */
	public static function order_keyboard( object $order ): InlineKeyboard {
		$rows = array();
		if ( 1 === (int) $order->link_ativo ) {
			$rows[] = array(
				array(
					'text' => '🔗 Abrir link público',
					'url'  => Public_Pages::url( (string) $order->token_publico ),
				),
			);
		}
		$rows[] = array(
			array(
				'text'          => '📄 Receber PDF',
				'callback_data' => 'os:pdf:' . (int) $order->id,
			),
		);
		return new InlineKeyboard( ...$rows );
	}

	/**
	 * Envia o PDF da OS como documento.
	 *
	 * @return bool True se enviado.
	 */
	public static function send_pdf( int $chat_id, object $order ): bool {
		$pdf = Pdf::ensure( $order );
		if ( is_wp_error( $pdf ) ) {
			Logger::error(
				'Falha ao preparar o PDF para o Telegram.',
				array(
					'ordem_id' => $order->id,
					'codigo' => $pdf->get_error_code(),
				)
			);
			return false;
		}
		$response = Request::sendDocument(
			array(
				'chat_id'    => $chat_id,
				'document'   => $pdf['path'],
				'caption'    => 'Ordem de Serviço Nº ' . Orders::format_numero( $order->numero_os ),
				'parse_mode' => 'HTML',
			)
		);
		if ( ! $response->isOk() ) {
			Logger::error(
				'Falha no envio do PDF pelo Telegram.',
				array(
					'ordem_id' => $order->id,
					'erro' => (string) $response->getDescription(),
				)
			);
			return false;
		}
		return true;
	}

	public static function help_text(): string {
		return "📋 <b>Comandos disponíveis</b>\n\n"
			. "/nova_os — criar uma nova ordem de serviço\n"
			. "/listar_os — listar as ordens recentes\n"
			. "/consultar_os — consultar uma OS pelo número (ex.: /consultar_os 123)\n"
			. "/cancelar — cancelar a operação em andamento\n"
			. '/ajuda — mostrar esta mensagem';
	}
}
