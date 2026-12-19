<?php
/**
 * Geração controlada de PDFs com Dompdf (biblioteca instalada em vendor/).
 *
 * @package OrdemServico
 */

namespace OrdemServico;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Pdf {

	/**
	 * Garante um PDF válido para a OS.
	 *
	 * Reutiliza o arquivo existente quando o conteúdo não mudou. Só gera um novo PDF se
	 * não houver arquivo válido, se os dados da OS mudaram ou se $force for verdadeiro.
	 *
	 * @param object|int $order Objeto da OS (com serviços) ou ID.
	 * @param bool       $force Regeneração explícita (solicitação administrativa).
	 * @return array{path:string,relative:string,generated:bool}|WP_Error
	 */
	public static function ensure( $order, bool $force = false ) {
		$order = is_object( $order ) ? $order : Orders::get( (int) $order );
		if ( ! $order ) {
			return new WP_Error( 'os_not_found', __( 'Ordem de serviço não encontrada.', 'ordem-servico' ) );
		}

		$hash = Orders::content_hash( $order );
		if ( ! $force ) {
			$valid = self::valid_path( $order, $hash );
			if ( null !== $valid ) {
				return array(
					'path'      => $valid,
					'relative'  => (string) $order->pdf_path,
					'generated' => false,
				);
			}
			if ( get_transient( 'os_pdf_fail_' . $order->id ) ) {
				return new WP_Error( 'os_pdf_cooldown', __( 'A geração do PDF falhou há pouco tempo. Tente novamente em instantes.', 'ordem-servico' ) );
			}
		}

		if ( ! Plugin::load_vendor() || ! class_exists( '\\Dompdf\\Dompdf' ) ) {
			Logger::error( 'Biblioteca Dompdf não encontrada em vendor/.' );
			return new WP_Error( 'os_pdf_dependency', __( 'A biblioteca Dompdf não foi encontrada em vendor/.', 'ordem-servico' ) );
		}

		if ( ! self::acquire_lock( $order->id ) ) {
			return new WP_Error( 'os_pdf_busy', __( 'Já existe uma geração de PDF em andamento para esta ordem. Tente novamente em instantes.', 'ordem-servico' ) );
		}

		try {
			// Relê a OS: outro processo pode ter gerado o PDF enquanto aguardávamos o bloqueio.
			$fresh = Orders::get( $order->id );
			if ( ! $fresh ) {
				return new WP_Error( 'os_not_found', __( 'Ordem de serviço não encontrada.', 'ordem-servico' ) );
			}
			$hash = Orders::content_hash( $fresh );
			if ( ! $force ) {
				$valid = self::valid_path( $fresh, $hash );
				if ( null !== $valid ) {
					return array(
						'path'      => $valid,
						'relative'  => (string) $fresh->pdf_path,
						'generated' => false,
					);
				}
			}
			return self::generate( $fresh, $hash );
		} finally {
			self::release_lock( $order->id );
		}
	}

	/**
	 * Caminho absoluto do PDF atual se existir, for válido e corresponder ao conteúdo.
	 */
	public static function valid_path( object $order, ?string $hash = null ): ?string {
		if ( '' === (string) $order->pdf_path ) {
			return null;
		}
		$hash = $hash ?? Orders::content_hash( $order );
		if ( ! hash_equals( (string) $order->pdf_hash, $hash ) ) {
			return null;
		}
		$abs = Storage::resolve( (string) $order->pdf_path );
		if ( null === $abs || 'pdf' !== strtolower( pathinfo( $abs, PATHINFO_EXTENSION ) ) || filesize( $abs ) < 100 ) {
			return null;
		}
		return $abs;
	}

	/**
	 * @return array{path:string,relative:string,generated:bool}|WP_Error
	 */
	private static function generate( object $order, string $hash ) {
		$dir = Storage::ensure_dir();
		if ( null === $dir ) {
			return self::fail( $order->id, 'os_pdf_storage', __( 'A pasta de armazenamento dos PDFs está indisponível ou sem permissão de escrita.', 'ordem-servico' ) );
		}

		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		try {
			$html = self::render_html( $order );

			$dompdf = new \Dompdf\Dompdf( self::dompdf_options( $dir ) );
			$dompdf->loadHtml( $html, 'UTF-8' );
			$dompdf->setPaper( 'A4', 'portrait' );
			$dompdf->render();
			$output = $dompdf->output();
		} catch ( \Throwable $e ) {
			Logger::error(
				'Falha na geração do PDF.',
				array(
					'ordem_id' => $order->id,
					'erro' => $e->getMessage(),
				)
			);
			return self::fail( $order->id, 'os_pdf_render', __( 'Não foi possível gerar o PDF.', 'ordem-servico' ) );
		}

		if ( ! is_string( $output ) || 0 !== strncmp( $output, '%PDF-', 5 ) ) {
			Logger::error( 'O Dompdf retornou um conteúdo inválido.', array( 'ordem_id' => $order->id ) );
			return self::fail( $order->id, 'os_pdf_invalid', __( 'Não foi possível gerar o PDF.', 'ordem-servico' ) );
		}

		$filename = sprintf( 'os-%06d-%s.pdf', $order->numero_os, bin2hex( random_bytes( 8 ) ) );
		$final    = $dir . '/' . $filename;
		$temp     = $dir . '/.tmp-' . bin2hex( random_bytes( 6 ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $temp, $output, LOCK_EX ) || ! @rename( $temp, $final ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $temp );
			Logger::error( 'Falha ao gravar o PDF no disco.', array( 'ordem_id' => $order->id ) );
			return self::fail( $order->id, 'os_pdf_write', __( 'Não foi possível gravar o PDF no disco.', 'ordem-servico' ) );
		}

		$relative = Storage::relative( $final );
		$old      = (string) $order->pdf_path;

		if ( ! Orders::set_pdf( $order->id, $relative, $hash ) ) {
			wp_delete_file( $final );
			return self::fail( $order->id, 'os_pdf_db', __( 'Não foi possível registrar o PDF no banco de dados.', 'ordem-servico' ) );
		}
		if ( '' !== $old && $old !== $relative ) {
			Storage::delete_file( $old );
		}
		delete_transient( 'os_pdf_fail_' . $order->id );

		return array(
			'path'      => $final,
			'relative'  => $relative,
			'generated' => true,
		);
	}

	private static function fail( int $order_id, string $code, string $message ): WP_Error {
		set_transient( 'os_pdf_fail_' . $order_id, 1, 30 );
		return new WP_Error( $code, $message );
	}

	private static function dompdf_options( string $dir ): \Dompdf\Options {
		$cache = Storage::cache_dir( true ) ?? $dir;
		$tmp   = Storage::tmp_dir( true ) ?? $dir;

		$options = new \Dompdf\Options();
		$options->setChroot( array( $dir, OS_PLUGIN_DIR ) );
		$options->setTempDir( $tmp );
		$options->setFontCache( $cache );
		$options->setDefaultFont( 'DejaVu Sans' );
		$options->setIsRemoteEnabled( false );
		$options->setIsPhpEnabled( false );
		$options->setIsJavascriptEnabled( false );
		$options->setIsFontSubsettingEnabled( true );
		return $options;
	}

	/**
	 * Monta o HTML do documento a partir do template.
	 */
	private static function render_html( object $order ): string {
		$settings = Settings::all();

		$context = array(
			'numero'       => Orders::format_numero( $order->numero_os ),
			'data_emissao' => Orders::local_datetime( $order->created_at, 'd/m/Y' ),
			'cliente'      => (string) $order->cliente_nome,
			'servicos'     => $order->servicos,
			'valor'        => Orders::format_money( $order->valor_total ),
			'empresa'      => array(
				'nome'     => (string) $settings['empresa_nome'],
				'telefone' => (string) $settings['telefone'],
				'email'    => (string) $settings['email'],
				'endereco' => (string) $settings['endereco'],
			),
			'obs_padrao'   => (string) $settings['obs_padrao'],
			'rodape'       => (string) $settings['rodape_pdf'],
			'logo'         => self::logo_data_uri( (int) $settings['logo_id'] ),
		);

		$template = OS_PLUGIN_DIR . 'pdf/templates/order-template.php';

		return (string) ( static function () use ( $context, $template ): string {
			ob_start();
			extract( $context, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include $template;
			return (string) ob_get_clean();
		} )();
	}

	/**
	 * Logotipo incorporado como data URI (evita acesso remoto do Dompdf).
	 */
	private static function logo_data_uri( int $attachment_id ): string {
		if ( $attachment_id <= 0 ) {
			return '';
		}
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return '';
		}

		// Prefere o tamanho intermediário (menor) quando existir.
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['sizes']['medium']['file'] ) ) {
			$candidate = trailingslashit( dirname( $file ) ) . $meta['sizes']['medium']['file'];
			if ( is_readable( $candidate ) ) {
				$file = $candidate;
			}
		}

		$info = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/gif' ), true ) ) {
			return '';
		}
		if ( filesize( $file ) > 1572864 ) {
			Logger::warning( 'Logotipo muito grande para o PDF (máx. 1,5 MB); ignorado.' );
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = file_get_contents( $file );
		if ( false === $data ) {
			return '';
		}
		return 'data:' . $info['mime'] . ';base64,' . base64_encode( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/* --------------------------------------------------------------------
	 * Controle de concorrência
	 * ------------------------------------------------------------------ */

	private static function lock_name( int $order_id ): string {
		global $wpdb;
		return 'ospdf_' . substr( md5( $wpdb->prefix . '|' . DB_NAME . '|' . $order_id ), 0, 24 );
	}

	private static function acquire_lock( int $order_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name( $order_id ), 15 ) );
		if ( '1' === (string) $result ) {
			return true;
		}
		if ( null !== $result ) {
			return false; // O bloqueio existe e não foi obtido no tempo limite.
		}

		// Alternativa quando GET_LOCK não é suportado: bloqueio atômico por opção.
		$key = 'os_pdf_lock_' . $order_id;
		if ( add_option( $key, time(), '', 'no' ) ) {
			return true;
		}
		if ( (int) get_option( $key, 0 ) < time() - 120 ) {
			update_option( $key, time(), false );
			return true;
		}
		return false;
	}

	private static function release_lock( int $order_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $order_id ) ) );
		delete_option( 'os_pdf_lock_' . $order_id );
	}

	/* --------------------------------------------------------------------
	 * Entrega do arquivo
	 * ------------------------------------------------------------------ */

	/**
	 * Envia o PDF ao navegador e encerra a requisição.
	 *
	 * @param string $absolute    Caminho absoluto já validado.
	 * @param string $download_as Nome sugerido do arquivo.
	 * @param bool   $attachment  True para forçar download; false para exibir no navegador.
	 */
	public static function stream( string $absolute, string $download_as, bool $attachment ): void {
		$size = (int) filesize( $absolute );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( $attachment ? 'attachment' : 'inline' ) . '; filename="' . sanitize_file_name( $download_as ) . '"' );
		header( 'Content-Length: ' . $size );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		readfile( $absolute ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/** Nome amigável do arquivo para download. */
	public static function download_name( object $order ): string {
		return 'ordem-de-servico-' . Orders::format_numero( $order->numero_os ) . '.pdf';
	}
}
