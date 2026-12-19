<?php
/**
 * Conversa guiada de criação de OS (estado persistido pela classe Conversation do Longman).
 *
 * Etapas: cliente → serviço(s) → menu (adicionar/finalizar) → valor → confirmação.
 *
 * @package OrdemServico
 */

namespace OrdemServico\Telegram;

use Longman\TelegramBot\Conversation;
use Longman\TelegramBot\Entities\InlineKeyboard;
use Longman\TelegramBot\Entities\ServerResponse;
use OrdemServico\Logger;
use OrdemServico\Orders;
use OrdemServico\Public_Pages;
use OrdemServico\Security;

defined( 'ABSPATH' ) || exit;

final class NewOrderConversation {

	public const COMMAND = 'nova_os';

	/** Inicia (ou reinicia) a conversa de criação de OS. */
	public static function start( int $user_id, int $chat_id ): ServerResponse {
		$previous = new Conversation( $user_id, $chat_id );
		if ( $previous->exists() ) {
			$previous->cancel();
		}

		$conversation        = new Conversation( $user_id, $chat_id, self::COMMAND );
		$conversation->notes = array(
			'state'    => 'cliente',
			'draft'    => wp_generate_uuid4(),
			'cliente'  => '',
			'servicos' => array(),
			'valor'    => null,
		);
		$conversation->update();

		return Support::send(
			$chat_id,
			"📝 <b>Nova Ordem de Serviço</b>\n\nInforme o nome completo do cliente:\n\n<i>Para desistir a qualquer momento, envie /cancelar.</i>"
		);
	}

	/**
	 * Processa uma mensagem de texto durante a conversa.
	 */
	public static function handle_message( int $user_id, int $chat_id, string $text ): ServerResponse {
		$conversation = new Conversation( $user_id, $chat_id );
		if ( ! $conversation->exists() || self::COMMAND !== $conversation->getCommand() ) {
			return Support::send( $chat_id, 'Nenhuma criação de OS em andamento. Use /nova_os para começar.' );
		}

		$notes = is_array( $conversation->notes ) ? $conversation->notes : array();
		$state = (string) ( $notes['state'] ?? '' );

		switch ( $state ) {
			case 'cliente':
				$name = Security::sanitize_client_name( $text );
				$len  = mb_strlen( $name );
				if ( $len < 3 || $len > Orders::MAX_CLIENT_LEN ) {
					return Support::send( $chat_id, '⚠️ Nome inválido. Informe o nome completo do cliente (de 3 a ' . Orders::MAX_CLIENT_LEN . ' caracteres):' );
				}
				$notes['cliente'] = $name;
				$notes['state']   = 'servico';
				self::save( $conversation, $notes );
				return Support::send( $chat_id, 'Descreva o primeiro serviço a ser executado:' );

			case 'servico':
				$servico = Security::sanitize_service( $text );
				if ( '' === $servico || mb_strlen( $servico ) > Orders::MAX_SERVICE_LEN ) {
					return Support::send( $chat_id, '⚠️ Descrição inválida. Envie um texto de até ' . Orders::MAX_SERVICE_LEN . ' caracteres descrevendo o serviço:' );
				}
				$notes['servicos'][] = $servico;
				$notes['state']      = 'menu';
				self::save( $conversation, $notes );
				return self::send_menu( $chat_id, $notes );

			case 'menu':
				return self::send_menu( $chat_id, $notes, 'Use os botões abaixo para continuar.' );

			case 'valor':
				$valor = Security::parse_money( $text );
				if ( null === $valor || (float) $valor <= 0 ) {
					return Support::send( $chat_id, "⚠️ Valor inválido. Exemplos aceitos: <code>150</code>, <code>150,00</code> ou <code>1.500,00</code>.\n\nInforme o valor total da Ordem de Serviço:" );
				}
				$notes['valor'] = $valor;
				$notes['state'] = 'confirmar';
				self::save( $conversation, $notes );
				return self::send_summary( $chat_id, $notes );

			case 'confirmar':
				return self::send_summary( $chat_id, $notes, 'Use os botões abaixo para confirmar ou cancelar.' );
		}

		$conversation->cancel();
		return Support::send( $chat_id, 'Sessão inválida. Use /nova_os para começar novamente.' );
	}

	/**
	 * Processa um botão inline. Retorna o texto curto exibido ao usuário (toast).
	 */
	public static function handle_callback( string $action, int $user_id, int $chat_id, int $message_id ): string {
		$conversation = new Conversation( $user_id, $chat_id );
		if ( ! $conversation->exists() || self::COMMAND !== $conversation->getCommand() ) {
			Support::clear_keyboard( $chat_id, $message_id );
			return 'Esta solicitação não está mais ativa. Use /nova_os.';
		}

		$notes = is_array( $conversation->notes ) ? $conversation->notes : array();
		$state = (string) ( $notes['state'] ?? '' );

		if ( 'cancel' === $action ) {
			Support::clear_keyboard( $chat_id, $message_id );
			$conversation->cancel();
			Support::send( $chat_id, '❌ Ordem de serviço cancelada.' );
			return 'Cancelada';
		}

		if ( 'add' === $action && 'menu' === $state ) {
			Support::clear_keyboard( $chat_id, $message_id );
			$notes['state'] = 'servico';
			self::save( $conversation, $notes );
			Support::send( $chat_id, 'Descreva o próximo serviço a ser executado:' );
			return 'Adicionar serviço';
		}

		if ( 'fin' === $action && 'menu' === $state ) {
			Support::clear_keyboard( $chat_id, $message_id );
			$notes['state'] = 'valor';
			self::save( $conversation, $notes );
			Support::send( $chat_id, 'Informe o valor total da Ordem de Serviço:' );
			return 'Serviços finalizados';
		}

		if ( 'ok' === $action && 'confirmar' === $state ) {
			return self::finalize( $conversation, $notes, $user_id, $chat_id, $message_id );
		}

		return 'Ação indisponível nesta etapa.';
	}

	/**
	 * Cria a OS, gera o PDF e envia link e documento. Idempotente pela chave do rascunho.
	 */
	private static function finalize( Conversation $conversation, array $notes, int $user_id, int $chat_id, int $message_id ): string {
		$result = Orders::create(
			array(
				'cliente_nome' => (string) ( $notes['cliente'] ?? '' ),
				'servicos'     => (array) ( $notes['servicos'] ?? array() ),
				'valor_total'  => (string) ( $notes['valor'] ?? '' ),
				'status'       => 'aberta',
			),
			array(
				'origem'           => 'telegram',
				'telegram_user_id' => $user_id,
				'request_key'      => 'tg-' . (string) ( $notes['draft'] ?? '' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			Logger::error(
				'Erro ao criar OS pelo Telegram.',
				array(
					'telegram_user_id' => $user_id,
					'erro' => $result->get_error_message(),
				)
			);
			Support::send( $chat_id, '⚠️ Não foi possível salvar a ordem de serviço agora. Tente confirmar novamente em instantes ou use /cancelar.' );
			return 'Erro ao salvar';
		}

		$order = $result['order'];
		Support::clear_keyboard( $chat_id, $message_id );
		$conversation->stop();

		$numero = Orders::format_numero( $order->numero_os );
		if ( $result['duplicated'] ) {
			Support::send( $chat_id, 'ℹ️ Esta solicitação já havia sido processada: Ordem de Serviço Nº <b>' . $numero . '</b>.' );
			return 'Já processada';
		}

		Logger::info(
			'OS criada pelo Telegram.',
			array(
				'ordem_id' => $order->id,
				'telegram_user_id' => $user_id,
			)
		);

		$url      = Public_Pages::url( (string) $order->token_publico );
		$keyboard = new InlineKeyboard(
			array(
				array(
					'text' => '🔗 Abrir link público',
					'url'  => $url,
				),
			)
		);
		Support::send_safe(
			$chat_id,
			'✅ <b>Ordem de Serviço Nº ' . $numero . " criada com sucesso!</b>\n\n🔗 Link público:\n" . Support::esc( $url ),
			$keyboard
		);

		if ( ! Support::send_pdf( $chat_id, $order ) ) {
			Support::send( $chat_id, '⚠️ A OS foi salva, mas o PDF não pôde ser enviado agora. Use /consultar_os ' . (int) $order->numero_os . ' para tentar novamente.' );
		}
		return 'OS criada';
	}

	/**
	 * @param array<string,mixed> $notes Dados da conversa.
	 */
	private static function save( Conversation $conversation, array $notes ): void {
		$conversation->notes = $notes;
		$conversation->update();
	}

	/**
	 * @param array<string,mixed> $notes Dados da conversa.
	 */
	private static function send_menu( int $chat_id, array $notes, string $prefix = '' ): ServerResponse {
		$count    = count( (array) ( $notes['servicos'] ?? array() ) );
		$keyboard = new InlineKeyboard(
			array(
				array(
					'text'          => '➕ Adicionar outro serviço',
					'callback_data' => 'os:add',
				),
			),
			array(
				array(
					'text'          => '✔️ Finalizar serviços',
					'callback_data' => 'os:fin',
				),
			),
			array(
				array(
					'text'          => '❌ Cancelar',
					'callback_data' => 'os:cancel',
				),
			)
		);
		$text     = ( '' !== $prefix ? $prefix . "\n\n" : '' ) . '✅ Serviço registrado (' . $count . ' no total). O que deseja fazer?';
		return Support::send( $chat_id, $text, $keyboard );
	}

	/**
	 * @param array<string,mixed> $notes Dados da conversa.
	 */
	private static function send_summary( int $chat_id, array $notes, string $prefix = '' ): ServerResponse {
		$lines   = array();
		$lines[] = '📋 <b>Resumo da Ordem de Serviço</b>';
		$lines[] = '';
		$lines[] = '👤 Cliente: ' . Support::esc( (string) ( $notes['cliente'] ?? '' ) );
		$lines[] = '🛠 <b>Serviços:</b>';
		foreach ( (array) ( $notes['servicos'] ?? array() ) as $i => $servico ) {
			$lines[] = ( $i + 1 ) . '. ' . Support::esc( Support::truncate( (string) $servico, 200 ) );
		}
		$lines[] = '';
		$lines[] = '💰 Valor total: <b>' . Orders::format_money( (string) ( $notes['valor'] ?? '0' ) ) . '</b>';
		$lines[] = '';
		$lines[] = 'Confirma a criação da ordem de serviço?';

		$text     = ( '' !== $prefix ? $prefix . "\n\n" : '' ) . Support::truncate( implode( "\n", $lines ), 3800 );
		$keyboard = new InlineKeyboard(
			array(
				array(
					'text'          => '✅ Confirmar OS',
					'callback_data' => 'os:ok',
				),
				array(
					'text'          => '❌ Cancelar',
					'callback_data' => 'os:cancel',
				),
			)
		);
		return Support::send( $chat_id, $text, $keyboard );
	}
}
