<?php
/**
 * Integração com o bot do Telegram (biblioteca longman/telegram-bot instalada em vendor/).
 *
 * @package OrdemServico
 */

namespace OrdemServico;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Telegram_Service {

	private static ?\Longman\TelegramBot\Telegram $telegram = null;

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			'ordem-servico/v1',
			'/telegram',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_webhook' ),
				'permission_callback' => array( self::class, 'check_secret' ),
			)
		);
	}

	public static function webhook_url(): string {
		return rest_url( 'ordem-servico/v1/telegram' );
	}

	/**
	 * Autoriza somente chamadas do Telegram (cabeçalho com o segredo configurado no webhook).
	 *
	 * @return true|WP_Error
	 */
	public static function check_secret( WP_REST_Request $request ) {
		if ( ! Settings::telegram_enabled() || ! Settings::has_telegram_token() ) {
			return new WP_Error( 'os_tg_disabled', 'Not found', array( 'status' => 404 ) );
		}
		$header = (string) $request->get_header( 'x_telegram_bot_api_secret_token' );
		if ( '' === $header || ! hash_equals( Settings::webhook_secret(), $header ) ) {
			if ( Security::throttle_hit( 'tg_forbidden_' . Security::client_ip(), 5, HOUR_IN_SECONDS ) ) {
				Logger::warning( 'Chamada ao webhook do Telegram sem segredo válido.', array( 'ip' => Security::client_ip() ) );
			}
			return new WP_Error( 'os_tg_forbidden', 'Forbidden', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Processa uma atualização enviada pelo Telegram.
	 */
	public static function handle_webhook( WP_REST_Request $request ): WP_REST_Response {
		try {
			$telegram = self::boot();
			$telegram->setCustomInput( (string) $request->get_body() );
			$telegram->handle();
		} catch ( \Throwable $e ) {
			Logger::error(
				'Erro no webhook do Telegram.',
				array(
					'erro'    => $e->getMessage(),
					'arquivo' => basename( $e->getFile() ) . ':' . $e->getLine(),
				)
			);
		}
		// Sempre 200: evita reentregas em cascata do Telegram para erros internos já registrados.
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/* --------------------------------------------------------------------
	 * Autorização
	 * ------------------------------------------------------------------ */

	public static function is_authorized( int $user_id ): bool {
		return $user_id > 0 && in_array( $user_id, Settings::telegram_user_ids(), true );
	}

	/**
	 * Filtro executado antes de qualquer processamento: somente usuários autorizados, em chat privado.
	 *
	 * @param \Longman\TelegramBot\Entities\Update $update   Atualização recebida.
	 * @param \Longman\TelegramBot\Telegram        $telegram Instância do bot.
	 * @param string                               $reason   Motivo da recusa (por referência).
	 */
	public static function filter_update( $update, $telegram, &$reason ): bool {
		$user  = null;
		$chat  = null;
		$query = $update->getCallbackQuery();

		$message = $update->getMessage();
		if ( $message ) {
			$user = $message->getFrom();
			$chat = $message->getChat();
		} elseif ( $query ) {
			$user  = $query->getFrom();
			$inner = $query->getMessage();
			$chat  = $inner ? $inner->getChat() : null;
		}

		if ( ! $user || ! $chat ) {
			$reason = 'Tipo de atualização não suportado.';
			return false;
		}
		if ( ! $chat->isPrivateChat() ) {
			$reason = 'Somente conversas privadas são aceitas.';
			return false;
		}

		$user_id = (int) $user->getId();
		if ( ! self::is_authorized( $user_id ) ) {
			$reason = 'Usuário não autorizado.';
			self::deny( $user_id, (int) $chat->getId(), null !== $query );
			return false;
		}
		return true;
	}

	private static function deny( int $user_id, int $chat_id, bool $is_callback ): void {
		if ( Security::throttle_hit( 'tg_deny_log_' . $user_id, 5, HOUR_IN_SECONDS ) ) {
			Logger::warning( 'Tentativa de acesso não autorizado ao bot.', array( 'telegram_user_id' => $user_id ) );
		}
		if ( $is_callback || ! Security::throttle_hit( 'tg_deny_msg_' . $user_id, 1, 10 * MINUTE_IN_SECONDS ) ) {
			return;
		}
		try {
			\Longman\TelegramBot\Request::sendMessage(
				array(
					'chat_id'    => $chat_id,
					'parse_mode' => 'HTML',
					'text'       => "⛔ <b>Acesso não autorizado.</b>\n\nPeça ao administrador do sistema para autorizar o seu ID do Telegram:\n<code>" . $user_id . '</code>',
				)
			);
		} catch ( \Throwable $e ) {
			Logger::error( 'Falha ao responder usuário não autorizado.', array( 'erro' => $e->getMessage() ) );
		}
	}

	/* --------------------------------------------------------------------
	 * Inicialização da biblioteca
	 * ------------------------------------------------------------------ */

	/**
	 * Cria (uma vez por requisição) a instância configurada do bot.
	 *
	 * @throws \RuntimeException Se dependências, banco ou token não estiverem disponíveis.
	 */
	public static function boot(): \Longman\TelegramBot\Telegram {
		if ( null !== self::$telegram ) {
			return self::$telegram;
		}

		self::require_library();

		$token = Settings::telegram_token();
		if ( '' === $token ) {
			throw new \RuntimeException( 'Token do bot não configurado.' );
		}

		$tables = Database::ensure_telegram_tables();
		if ( is_wp_error( $tables ) ) {
			throw new \RuntimeException( $tables->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Mensagem interna, capturada e registrada em log.
		}

		require_once OS_PLUGIN_DIR . 'telegram/Support.php';
		require_once OS_PLUGIN_DIR . 'telegram/PsrLogger.php';
		require_once OS_PLUGIN_DIR . 'telegram/conversations/NewOrderConversation.php';
		require_once OS_PLUGIN_DIR . 'telegram/callbacks/OrderCallback.php';

		self::apply_http_client();

		$username = Settings::bot_username();
		$telegram = new \Longman\TelegramBot\Telegram( $token, $username );

		if ( '' === $username ) {
			$me = \Longman\TelegramBot\Request::getMe();
			if ( $me->isOk() && $me->getResult() ) {
				$username = (string) $me->getResult()->getUsername();
				update_option( Settings::OPT_USERNAME, $username, false );
				$telegram = new \Longman\TelegramBot\Telegram( $token, $username );
			}
			if ( '' === $username ) {
				throw new \RuntimeException( 'Não foi possível identificar o usuário do bot (getMe).' );
			}
		}

		$telegram->enableMySql( self::db_credentials(), Database::telegram_prefix() );
		$telegram->addCommandsPath( OS_PLUGIN_DIR . 'telegram/commands' );
		$telegram->setUpdateFilter( array( self::class, 'filter_update' ) );

		\Longman\TelegramBot\TelegramLog::initialize( new \OrdemServico\Telegram\PsrLogger(), null );
		\Longman\TelegramBot\Commands\SystemCommands\CallbackqueryCommand::addCallbackHandler(
			array( \OrdemServico\Telegram\OrderCallback::class, 'handle' )
		);

		self::$telegram = $telegram;
		return $telegram;
	}

	/**
	 * @throws \RuntimeException Se a biblioteca não estiver instalada.
	 */
	private static function require_library(): void {
		if ( ! Plugin::load_vendor() || ! class_exists( '\\Longman\\TelegramBot\\Telegram' ) ) {
			throw new \RuntimeException( 'Biblioteca longman/telegram-bot não encontrada em vendor/.' );
		}
	}

	/** Cliente HTTP com tempos limite adequados a hospedagem compartilhada. */
	private static function apply_http_client(): void {
		$client = new \GuzzleHttp\Client(
			array(
				'base_uri'        => 'https://api.telegram.org',
				'timeout'         => 25,
				'connect_timeout' => 10,
			)
		);
		/**
		 * Permite substituir o cliente HTTP (proxy, testes).
		 *
		 * @param \GuzzleHttp\ClientInterface $client Cliente padrão.
		 */
		$client = apply_filters( 'os_telegram_http_client', $client );
		\Longman\TelegramBot\Request::setClient( $client );
	}

	/**
	 * Credenciais do banco no formato esperado pela biblioteca (reaproveita DB_HOST do WordPress).
	 *
	 * @return array<string,mixed>
	 */
	private static function db_credentials(): array {
		global $wpdb;

		$host   = (string) DB_HOST;
		$port   = null;
		$socket = null;
		if ( method_exists( $wpdb, 'parse_db_host' ) ) {
			$parsed = $wpdb->parse_db_host( DB_HOST );
			if ( is_array( $parsed ) ) {
				$host   = (string) $parsed[0];
				$port   = $parsed[1] ? (int) $parsed[1] : null;
				$socket = $parsed[2] ?: null;
			}
		}

		$credentials = array(
			'host'     => $host,
			'database' => DB_NAME,
			'user'     => DB_USER,
			'password' => DB_PASSWORD,
		);
		if ( $port ) {
			$credentials['port'] = $port;
		}
		if ( $socket ) {
			$credentials['unix_socket'] = $socket;
		}
		return $credentials;
	}

	/* --------------------------------------------------------------------
	 * Operações administrativas
	 * ------------------------------------------------------------------ */

	/**
	 * Valida um token consultando getMe.
	 *
	 * @return array{id:int,username:string,name:string}|WP_Error
	 */
	public static function get_me( string $token ) {
		try {
			self::require_library();
			self::apply_http_client();
			new \Longman\TelegramBot\Telegram( $token );
			$response = \Longman\TelegramBot\Request::getMe();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'os_tg_error', Logger::redact( $e->getMessage() ) );
		}
		if ( ! $response->isOk() || ! $response->getResult() ) {
			return new WP_Error( 'os_tg_invalid_token', __( 'O Telegram recusou o token informado.', 'ordem-servico' ) );
		}
		$user = $response->getResult();
		return array(
			'id'       => (int) $user->getId(),
			'username' => (string) $user->getUsername(),
			'name'     => (string) $user->getFirstName(),
		);
	}

	/**
	 * Configura o webhook (com segredo), o menu de comandos e salva o usuário do bot.
	 *
	 * @return true|WP_Error
	 */
	public static function set_webhook() {
		$token = Settings::telegram_token();
		if ( '' === $token ) {
			return new WP_Error( 'os_tg_no_token', __( 'Salve primeiro o token do bot.', 'ordem-servico' ) );
		}

		$me = self::get_me( $token );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		update_option( Settings::OPT_USERNAME, $me['username'], false );

		$tables = Database::ensure_telegram_tables();
		if ( is_wp_error( $tables ) ) {
			return $tables;
		}

		try {
			$telegram = new \Longman\TelegramBot\Telegram( $token, $me['username'] );
			$telegram->setWebhook(
				self::webhook_url(),
				array(
					'secret_token'    => Settings::webhook_secret( true ),
					'allowed_updates' => array( 'message', 'callback_query' ),
					'max_connections' => 1,
				)
			);

			\Longman\TelegramBot\Request::setMyCommands(
				array(
					'commands' => array(
						array(
							'command' => 'nova_os',
							'description' => 'Criar nova ordem de serviço',
						),
						array(
							'command' => 'listar_os',
							'description' => 'Listar ordens recentes',
						),
						array(
							'command' => 'consultar_os',
							'description' => 'Consultar uma OS pelo número',
						),
						array(
							'command' => 'cancelar',
							'description' => 'Cancelar a operação atual',
						),
						array(
							'command' => 'ajuda',
							'description' => 'Ver os comandos disponíveis',
						),
					),
				)
			);
		} catch ( \Throwable $e ) {
			Logger::error( 'Falha ao configurar o webhook do Telegram.', array( 'erro' => $e->getMessage() ) );
			return new WP_Error( 'os_tg_webhook', Logger::redact( $e->getMessage() ) );
		}

		Logger::info( 'Webhook do Telegram configurado.', array( 'bot' => $me['username'] ) );
		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function delete_webhook() {
		$token = Settings::telegram_token();
		if ( '' === $token ) {
			return new WP_Error( 'os_tg_no_token', __( 'Nenhum token configurado.', 'ordem-servico' ) );
		}
		try {
			self::require_library();
			self::apply_http_client();
			$telegram = new \Longman\TelegramBot\Telegram( $token, Settings::bot_username() );
			$telegram->deleteWebhook();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'os_tg_webhook', Logger::redact( $e->getMessage() ) );
		}
		Logger::info( 'Webhook do Telegram removido.' );
		return true;
	}

	/**
	 * Situação do webhook segundo o Telegram.
	 *
	 * @return array{url:string,pending:int,last_error:string,last_error_date:int}|WP_Error
	 */
	public static function webhook_info() {
		$token = Settings::telegram_token();
		if ( '' === $token ) {
			return new WP_Error( 'os_tg_no_token', __( 'Nenhum token configurado.', 'ordem-servico' ) );
		}
		try {
			self::require_library();
			self::apply_http_client();
			new \Longman\TelegramBot\Telegram( $token, Settings::bot_username() );
			$response = \Longman\TelegramBot\Request::getWebhookInfo();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'os_tg_error', Logger::redact( $e->getMessage() ) );
		}
		if ( ! $response->isOk() || ! $response->getResult() ) {
			return new WP_Error( 'os_tg_error', __( 'Não foi possível consultar o webhook.', 'ordem-servico' ) );
		}
		$info = $response->getResult();
		return array(
			'url'             => (string) $info->getUrl(),
			'pending'         => (int) $info->getPendingUpdateCount(),
			'last_error'      => (string) $info->getLastErrorMessage(),
			'last_error_date' => (int) $info->getLastErrorDate(),
		);
	}
}
