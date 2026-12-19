<?php
/**
 * Painel administrativo: menus, ações e telas.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Admin {

	/** @var string[] Sufixos de hook das telas do plugin. */
	private static array $hooks = array();

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'ensure_caps' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );

		$actions = array(
			'os_save_order',
			'os_delete_order',
			'os_pdf',
			'os_regen_pdf',
			'os_renew_link',
			'os_toggle_link',
			'os_save_settings',
			'os_save_telegram',
			'os_telegram_webhook',
		);
		foreach ( $actions as $action ) {
			add_action( 'admin_post_' . $action, array( self::class, 'handle_' . substr( $action, 3 ) ) );
		}
	}

	/** Garante que administradores possuam as capacidades (ex.: plugin ativado em rede). */
	public static function ensure_caps(): void {
		if ( current_user_can( 'manage_options' ) && ! current_user_can( Security::CAP_MANAGE ) ) {
			Security::grant_capabilities();
		}
	}

	/* --------------------------------------------------------------------
	 * Menus e assets
	 * ------------------------------------------------------------------ */

	public static function menu(): void {
		$hook = add_menu_page(
			__( 'Ordens de Serviço', 'ordem-servico' ),
			__( 'Ordens de Serviço', 'ordem-servico' ),
			Security::CAP_MANAGE,
			'os-ordens',
			array( self::class, 'page_orders' ),
			'dashicons-clipboard',
			26
		);
		self::$hooks[] = $hook;

		self::$hooks[] = add_submenu_page( 'os-ordens', __( 'Todas as Ordens de Serviço', 'ordem-servico' ), __( 'Todas as Ordens de Serviço', 'ordem-servico' ), Security::CAP_MANAGE, 'os-ordens', array( self::class, 'page_orders' ) );
		self::$hooks[] = add_submenu_page( 'os-ordens', __( 'Nova Ordem de Serviço', 'ordem-servico' ), __( 'Nova Ordem de Serviço', 'ordem-servico' ), Security::CAP_MANAGE, 'os-nova', array( self::class, 'page_new' ) );
		self::$hooks[] = add_submenu_page( 'os-ordens', __( 'Configurações', 'ordem-servico' ), __( 'Configurações', 'ordem-servico' ), Security::CAP_SETTINGS, 'os-config', array( self::class, 'page_settings' ) );
		self::$hooks[] = add_submenu_page( 'os-ordens', __( 'Integração Telegram', 'ordem-servico' ), __( 'Integração Telegram', 'ordem-servico' ), Security::CAP_SETTINGS, 'os-telegram', array( self::class, 'page_telegram' ) );
	}

	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'os-admin', OS_PLUGIN_URL . 'admin/assets/css/admin.css', array(), OS_VERSION );
		wp_enqueue_script( 'os-admin', OS_PLUGIN_URL . 'admin/assets/js/admin.js', array(), OS_VERSION, true );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'os-config' === $page ) {
			wp_enqueue_media();
		}

		wp_localize_script(
			'os-admin',
			'OSAdmin',
			array(
				'i18n' => array(
					'copied'        => __( 'Link copiado!', 'ordem-servico' ),
					'copyFail'      => __( 'Não foi possível copiar. Copie manualmente:', 'ordem-servico' ),
					'remove'        => __( 'Remover', 'ordem-servico' ),
					'confirmDelete' => __( 'Excluir esta ordem de serviço permanentemente? Esta ação não pode ser desfeita.', 'ordem-servico' ),
					'confirmRenew'  => __( 'Gerar um novo link? O link atual deixará de funcionar.', 'ordem-servico' ),
					'confirmRevoke' => __( 'Revogar o link público? Quem o possui não conseguirá mais acessar a OS.', 'ordem-servico' ),
					'chooseLogo'    => __( 'Selecionar logotipo', 'ordem-servico' ),
					'useLogo'       => __( 'Usar este logotipo', 'ordem-servico' ),
					'maxServices'   => (int) Orders::MAX_SERVICES,
				),
			)
		);
	}

	/* --------------------------------------------------------------------
	 * Utilitários
	 * ------------------------------------------------------------------ */

	public static function page_url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/** URL de uma ação (admin-post) protegida por nonce. */
	public static function action_url( string $action, int $id, array $extra = array() ): string {
		$url = add_query_arg(
			array_merge(
				array(
					'action' => $action,
					'id'     => $id,
				),
				$extra
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, $action . '_' . $id );
	}

	/**
	 * Registra uma mensagem exibida na próxima tela do plugin.
	 */
	public static function flash( string $type, string $message ): void {
		$key   = 'os_flash_' . get_current_user_id();
		$items = get_transient( $key );
		$items = is_array( $items ) ? $items : array();

		$items[] = array(
			'type'    => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info',
			'message' => $message,
		);
		set_transient( $key, $items, 300 );
	}

	/** @return array<int,array{type:string,message:string}> */
	public static function take_flash(): array {
		$key   = 'os_flash_' . get_current_user_id();
		$items = get_transient( $key );
		delete_transient( $key );
		return is_array( $items ) ? $items : array();
	}

	/** Guarda dados do formulário para repreencher após erro de validação. */
	private static function remember_input( array $input ): void {
		set_transient( 'os_old_' . get_current_user_id(), $input, 300 );
	}

	/** @return array<string,mixed> */
	public static function take_old_input(): array {
		$key = 'os_old_' . get_current_user_id();
		$old = get_transient( $key );
		delete_transient( $key );
		return is_array( $old ) ? $old : array();
	}

	private static function redirect( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Renderiza uma view isolando o escopo de variáveis.
	 *
	 * @param array<string,mixed> $vars Variáveis disponíveis na view.
	 */
	public static function render( string $view, array $vars = array() ): void {
		$view = preg_replace( '/[^a-z0-9\-\/]/', '', $view );
		$file = OS_PLUGIN_DIR . 'admin/views/' . $view . '.php';
		if ( ! is_file( $file ) ) {
			return;
		}
		( static function ( string $__file, array $__vars ): void {
			extract( $__vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include $__file;
		} )( $file, $vars );
	}

	/* --------------------------------------------------------------------
	 * Telas
	 * ------------------------------------------------------------------ */

	public static function page_orders(): void {
		Security::require_cap( Security::CAP_MANAGE );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable

		if ( in_array( $action, array( 'view', 'edit' ), true ) ) {
			$order = $id ? Orders::get( $id ) : null;
			if ( ! $order ) {
				self::flash( 'error', __( 'Ordem de serviço não encontrada.', 'ordem-servico' ) );
				self::render( 'list-orders', self::list_vars() );
				return;
			}
			if ( 'edit' === $action ) {
				self::render(
					'edit-order',
					array(
						'order' => $order,
						'old'   => self::take_old_input(),
					)
				);
				return;
			}
			self::render( 'view-order', array( 'order' => $order ) );
			return;
		}

		self::render( 'list-orders', self::list_vars() );
	}

	/** @return array<string,mixed> */
	private static function list_vars(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$q      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$result = Orders::search(
			array(
				'q'        => $q,
				'status'   => $status,
				'page'     => $paged,
				'per_page' => 20,
			)
		);

		return array(
			'result' => $result,
			'q'      => $q,
			'status' => $status,
		);
	}

	public static function page_new(): void {
		Security::require_cap( Security::CAP_MANAGE );
		self::render( 'add-order', array( 'old' => self::take_old_input() ) );
	}

	public static function page_settings(): void {
		Security::require_cap( Security::CAP_SETTINGS );
		self::render( 'settings', array( 'settings' => Settings::all() ) );
	}

	public static function page_telegram(): void {
		Security::require_cap( Security::CAP_SETTINGS );

		$vendor_ok = Plugin::load_vendor() && class_exists( '\\Longman\\TelegramBot\\Telegram' );
		self::render(
			'telegram',
			array(
				'settings'    => Settings::all(),
				'vendor_ok'   => $vendor_ok,
				'has_token'   => Settings::has_telegram_token(),
				'masked'      => Settings::masked_token(),
				'bot'         => Settings::bot_username(),
				'webhook_url' => Telegram_Service::webhook_url(),
				'is_https'    => 0 === strpos( Telegram_Service::webhook_url(), 'https://' ),
				'log_lines'   => Logger::tail( 40 ),
			)
		);
	}

	/* --------------------------------------------------------------------
	 * Ações (admin-post)
	 * ------------------------------------------------------------------ */

	public static function handle_save_order(): void {
		Security::require_cap( Security::CAP_MANAGE );
		check_admin_referer( 'os_save_order' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$input = array(
			'cliente_nome' => isset( $_POST['cliente_nome'] ) ? wp_unslash( $_POST['cliente_nome'] ) : '',
			'servicos'     => isset( $_POST['servicos'] ) && is_array( $_POST['servicos'] ) ? wp_unslash( $_POST['servicos'] ) : array(),
			'valor_total'  => isset( $_POST['valor_total'] ) ? wp_unslash( $_POST['valor_total'] ) : '',
			'status'       => isset( $_POST['status'] ) ? wp_unslash( $_POST['status'] ) : 'aberta',
		);
		// phpcs:enable

		$back = $id ? self::page_url(
			'os-ordens',
			array(
				'action' => 'edit',
				'id' => $id,
			)
		) : self::page_url( 'os-nova' );

		if ( $id ) {
			$result = Orders::update( $id, $input );
			$order  = Orders::get( $id );
		} else {
			$created = Orders::create( $input, array( 'origem' => 'admin' ) );
			$result  = is_wp_error( $created ) ? $created : true;
			$order   = is_wp_error( $created ) ? null : $created['order'];
		}

		if ( is_wp_error( $result ) ) {
			$errors = $result->get_error_data();
			$errors = ( is_array( $errors ) && ! empty( $errors['errors'] ) ) ? $errors['errors'] : array( $result->get_error_message() );
			foreach ( $errors as $message ) {
				self::flash( 'error', (string) $message );
			}
			self::remember_input(
				array(
					'cliente_nome' => Security::sanitize_client_name( $input['cliente_nome'] ),
					'servicos'     => array_map( array( Security::class, 'sanitize_service' ), array_filter( (array) $input['servicos'], 'is_string' ) ),
					'valor_total'  => is_string( $input['valor_total'] ) ? sanitize_text_field( $input['valor_total'] ) : '',
					'status'       => is_string( $input['status'] ) ? sanitize_key( $input['status'] ) : 'aberta',
				)
			);
			self::redirect( $back );
		}

		// Gera o PDF (reaproveita o existente se o conteúdo não mudou).
		$pdf = Pdf::ensure( $order );
		self::flash( 'success', $id ? __( 'Ordem de serviço atualizada.', 'ordem-servico' ) : __( 'Ordem de serviço criada.', 'ordem-servico' ) );
		if ( is_wp_error( $pdf ) ) {
			self::flash( 'warning', sprintf( /* translators: %s: motivo */ __( 'O PDF não pôde ser gerado: %s', 'ordem-servico' ), $pdf->get_error_message() ) );
		}

		self::redirect(
			self::page_url(
				'os-ordens',
				array(
					'action' => 'view',
					'id' => $order->id,
				)
			)
		);
	}

	public static function handle_delete_order(): void {
		Security::require_cap( Security::CAP_DELETE );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'os_delete_order_' . $id );

		$result = Orders::delete( $id );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} else {
			self::flash( 'success', __( 'Ordem de serviço excluída.', 'ordem-servico' ) );
		}
		self::redirect( self::page_url( 'os-ordens' ) );
	}

	/** Exibe (ou baixa) o PDF; gera somente se não houver PDF válido. */
	public static function handle_pdf(): void {
		Security::require_cap( Security::CAP_MANAGE );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'os_pdf_' . $id );

		$order = Orders::get( $id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Ordem de serviço não encontrada.', 'ordem-servico' ), '', array( 'response' => 404 ) );
		}
		$pdf = Pdf::ensure( $order );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ), '', array( 'response' => 500 ) );
		}
		$download = isset( $_GET['download'] ) && '1' === $_GET['download']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		Pdf::stream( $pdf['path'], Pdf::download_name( $order ), $download );
	}

	public static function handle_regen_pdf(): void {
		Security::require_cap( Security::CAP_MANAGE );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'os_regen_pdf_' . $id );

		$pdf = Pdf::ensure( $id, true );
		if ( is_wp_error( $pdf ) ) {
			self::flash( 'error', $pdf->get_error_message() );
		} else {
			self::flash( 'success', __( 'PDF regenerado.', 'ordem-servico' ) );
		}
		self::redirect(
			self::page_url(
				'os-ordens',
				array(
					'action' => 'view',
					'id' => $id,
				)
			)
		);
	}

	public static function handle_renew_link(): void {
		Security::require_cap( Security::CAP_MANAGE );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'os_renew_link_' . $id );

		if ( ! Orders::get( $id ) ) {
			self::flash( 'error', __( 'Ordem de serviço não encontrada.', 'ordem-servico' ) );
			self::redirect( self::page_url( 'os-ordens' ) );
		}
		$token = Orders::renew_token( $id );
		if ( is_wp_error( $token ) ) {
			self::flash( 'error', $token->get_error_message() );
		} else {
			self::flash( 'success', __( 'Novo link público gerado. O link anterior deixou de funcionar.', 'ordem-servico' ) );
		}
		self::redirect(
			self::page_url(
				'os-ordens',
				array(
					'action' => 'view',
					'id' => $id,
				)
			)
		);
	}

	public static function handle_toggle_link(): void {
		Security::require_cap( Security::CAP_MANAGE );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'os_toggle_link_' . $id );

		$order = Orders::get( $id );
		if ( ! $order ) {
			self::flash( 'error', __( 'Ordem de serviço não encontrada.', 'ordem-servico' ) );
			self::redirect( self::page_url( 'os-ordens' ) );
		}
		$activate = 1 !== (int) $order->link_ativo;
		if ( Orders::set_link_active( $id, $activate ) ) {
			self::flash( 'success', $activate ? __( 'Link público reativado.', 'ordem-servico' ) : __( 'Link público revogado.', 'ordem-servico' ) );
		} else {
			self::flash( 'error', __( 'Não foi possível alterar o link público.', 'ordem-servico' ) );
		}
		self::redirect(
			self::page_url(
				'os-ordens',
				array(
					'action' => 'view',
					'id' => $id,
				)
			)
		);
	}

	public static function handle_save_settings(): void {
		Security::require_cap( Security::CAP_SETTINGS );
		check_admin_referer( 'os_save_settings' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw    = wp_unslash( $_POST );
		$result = Settings::sanitize_general( is_array( $raw ) ? $raw : array() );
		Settings::save( $result['clean'] );

		if ( null === Storage::ensure_dir() ) {
			self::flash( 'error', __( 'Não foi possível criar a pasta de armazenamento dos PDFs. Verifique as permissões de wp-content/uploads.', 'ordem-servico' ) );
		}
		foreach ( $result['errors'] as $message ) {
			self::flash( 'warning', $message );
		}
		self::flash( 'success', __( 'Configurações salvas.', 'ordem-servico' ) );
		self::redirect( self::page_url( 'os-config' ) );
	}

	public static function handle_save_telegram(): void {
		Security::require_cap( Security::CAP_SETTINGS );
		check_admin_referer( 'os_save_telegram' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$enabled = empty( $_POST['telegram_ativo'] ) ? 0 : 1;
		$users   = isset( $_POST['telegram_usuarios'] ) ? sanitize_textarea_field( wp_unslash( $_POST['telegram_usuarios'] ) ) : '';
		$token   = isset( $_POST['telegram_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['telegram_token'] ) ) ) : '';
		$clear   = ! empty( $_POST['telegram_limpar_token'] );
		// phpcs:enable

		$parsed = Settings::parse_user_ids( $users );
		if ( ! empty( $parsed['invalid'] ) ) {
			self::flash(
				'warning',
				sprintf(
					/* translators: %s: valores ignorados */
					__( 'IDs ignorados por não serem numéricos válidos: %s', 'ordem-servico' ),
					implode( ', ', array_map( 'esc_html', $parsed['invalid'] ) )
				)
			);
		}

		if ( $clear ) {
			Settings::delete_telegram_token();
			delete_option( Settings::OPT_USERNAME );
			self::flash( 'success', __( 'Token removido.', 'ordem-servico' ) );
		} elseif ( '' !== $token ) {
			if ( ! Settings::is_valid_token_format( $token ) ) {
				self::flash( 'error', __( 'O token informado não tem o formato esperado (123456789:AA...).', 'ordem-servico' ) );
			} else {
				$me = Telegram_Service::get_me( $token );
				if ( is_wp_error( $me ) ) {
					self::flash( 'error', sprintf( /* translators: %s: erro */ __( 'Token não salvo: %s', 'ordem-servico' ), $me->get_error_message() ) );
				} else {
					Settings::save_telegram_token( $token );
					update_option( Settings::OPT_USERNAME, $me['username'], false );
					self::flash( 'success', sprintf( /* translators: %s: usuário do bot */ __( 'Token validado e salvo. Bot: @%s', 'ordem-servico' ), $me['username'] ) );
				}
			}
		}

		if ( $enabled && ! Settings::has_telegram_token() ) {
			self::flash( 'warning', __( 'A integração só funcionará depois de salvar um token válido.', 'ordem-servico' ) );
		}

		Settings::save(
			array(
				'telegram_ativo'    => $enabled,
				'telegram_usuarios' => $parsed['ids'],
			)
		);
		self::flash( 'success', __( 'Configurações do Telegram salvas.', 'ordem-servico' ) );
		self::redirect( self::page_url( 'os-telegram' ) );
	}

	public static function handle_telegram_webhook(): void {
		Security::require_cap( Security::CAP_SETTINGS );
		check_admin_referer( 'os_telegram_webhook' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

		if ( 'set' === $do ) {
			$result = Telegram_Service::set_webhook();
			if ( is_wp_error( $result ) ) {
				self::flash( 'error', $result->get_error_message() );
			} else {
				self::flash( 'success', __( 'Webhook configurado e menu de comandos atualizado no Telegram.', 'ordem-servico' ) );
			}
		} elseif ( 'delete' === $do ) {
			$result = Telegram_Service::delete_webhook();
			if ( is_wp_error( $result ) ) {
				self::flash( 'error', $result->get_error_message() );
			} else {
				self::flash( 'success', __( 'Webhook removido.', 'ordem-servico' ) );
			}
		} elseif ( 'info' === $do ) {
			$info = Telegram_Service::webhook_info();
			if ( is_wp_error( $info ) ) {
				self::flash( 'error', $info->get_error_message() );
			} else {
				$msg = '' === $info['url']
					? __( 'Nenhum webhook configurado no Telegram.', 'ordem-servico' )
					: sprintf(
						/* translators: 1: URL, 2: atualizações pendentes */
						__( 'Webhook ativo: %1$s — atualizações pendentes: %2$d.', 'ordem-servico' ),
						$info['url'],
						$info['pending']
					);
				self::flash( 'info', $msg );
				if ( '' !== $info['last_error'] ) {
					self::flash(
						'warning',
						sprintf(
							/* translators: 1: data, 2: mensagem */
							__( 'Último erro de entrega (%1$s): %2$s', 'ordem-servico' ),
							$info['last_error_date'] ? wp_date( 'd/m/Y H:i', $info['last_error_date'] ) : '-',
							$info['last_error']
						)
					);
				}
			}
		}
		self::redirect( self::page_url( 'os-telegram' ) );
	}
}
