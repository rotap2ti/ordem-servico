<?php
/**
 * Página pública da OS (somente leitura) e entrega do PDF por token.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Public_Pages {

	private const FAIL_LIMIT  = 20;
	private const FAIL_WINDOW = 600;

	public static function init(): void {
		add_action( 'init', array( self::class, 'register_rewrite' ) );
		add_filter( 'query_vars', array( self::class, 'query_vars' ) );
		add_action( 'template_redirect', array( self::class, 'maybe_render' ), 1 );
	}

	public static function register_rewrite(): void {
		add_rewrite_rule( '^ordem-servico/([a-f0-9]{32,64})/pdf/?$', 'index.php?os_token=$matches[1]&os_pdf=1', 'top' );
		add_rewrite_rule( '^ordem-servico/([a-f0-9]{32,64})/?$', 'index.php?os_token=$matches[1]', 'top' );
	}

	/**
	 * @param string[] $vars Variáveis de consulta.
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = 'os_token';
		$vars[] = 'os_pdf';
		return $vars;
	}

	/** URL pública da OS. */
	public static function url( string $token ): string {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/ordem-servico/' . $token . '/' );
		}
		return add_query_arg( 'os_token', $token, home_url( '/' ) );
	}

	/** URL pública do PDF da OS. */
	public static function pdf_url( string $token, bool $download = false ): string {
		if ( get_option( 'permalink_structure' ) ) {
			$url = home_url( '/ordem-servico/' . $token . '/pdf/' );
		} else {
			$url = add_query_arg(
				array(
					'os_token' => $token,
					'os_pdf'   => 1,
				),
				home_url( '/' )
			);
		}
		return $download ? add_query_arg( 'download', '1', $url ) : $url;
	}

	/**
	 * Links de compartilhamento para a URL pública.
	 *
	 * @return array{url:string,text:string,whatsapp:string,telegram:string,facebook:string}
	 */
	public static function share_links( object $order ): array {
		$url  = self::url( (string) $order->token_publico );
		$text = sprintf(
			/* translators: %s: número da OS */
			__( 'Ordem de Serviço Nº %s', 'ordem-servico' ),
			Orders::format_numero( $order->numero_os )
		);
		return array(
			'url'      => $url,
			'text'     => $text,
			'whatsapp' => 'https://wa.me/?text=' . rawurlencode( $text . ' ' . $url ),
			'telegram' => 'https://t.me/share/url?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $text ),
			'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url ),
		);
	}

	/**
	 * Atende /ordem-servico/{token}/ e /ordem-servico/{token}/pdf/.
	 */
	public static function maybe_render(): void {
		$token = get_query_var( 'os_token' );
		if ( ! is_string( $token ) || '' === $token ) {
			return;
		}

		self::send_headers();

		$bucket = 'pub_fail_' . Security::client_ip();
		if ( Security::throttle_blocked( $bucket, self::FAIL_LIMIT ) ) {
			status_header( 429 );
			header( 'Retry-After: ' . self::FAIL_WINDOW );
			self::render_unavailable( __( 'Muitas tentativas. Tente novamente mais tarde.', 'ordem-servico' ) );
			exit;
		}

		$order = Security::is_valid_token( $token ) ? Orders::get_by_token( $token ) : null;
		if ( ! $order || 1 !== (int) $order->link_ativo ) {
			Security::throttle_hit( $bucket, self::FAIL_LIMIT, self::FAIL_WINDOW );
			status_header( 404 );
			self::render_unavailable( __( 'Este link não está disponível ou foi revogado.', 'ordem-servico' ) );
			exit;
		}

		if ( get_query_var( 'os_pdf' ) ) {
			self::serve_pdf( $order );
			exit;
		}

		self::render_order( $order );
		exit;
	}

	private static function send_headers(): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self' data: https:; style-src 'self'; script-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'" );
	}

	private static function serve_pdf( object $order ): void {
		$result = Pdf::ensure( $order );
		if ( is_wp_error( $result ) ) {
			Logger::warning(
				'PDF indisponível no link público.',
				array(
					'ordem_id' => $order->id,
					'codigo' => $result->get_error_code(),
				)
			);
			status_header( 503 );
			header( 'Retry-After: 60' );
			self::render_unavailable( __( 'O documento PDF está temporariamente indisponível. Tente novamente em instantes.', 'ordem-servico' ) );
			return;
		}
		$download = isset( $_GET['download'] ) && '1' === $_GET['download']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		Pdf::stream( $result['path'], Pdf::download_name( $order ), $download );
	}

	private static function render_order( object $order ): void {
		$settings = Settings::all();
		$logo_url = '';
		if ( (int) $settings['logo_id'] > 0 ) {
			$logo_url = (string) wp_get_attachment_image_url( (int) $settings['logo_id'], 'medium' );
		}

		$view = array(
			'order'        => $order,
			'numero'       => Orders::format_numero( $order->numero_os ),
			'data_emissao' => Orders::local_datetime( $order->created_at, 'd/m/Y' ),
			'valor'        => Orders::format_money( $order->valor_total ),
			'empresa'      => array(
				'nome'     => '' !== (string) $settings['empresa_nome'] ? (string) $settings['empresa_nome'] : get_bloginfo( 'name' ),
				'telefone' => (string) $settings['telefone'],
				'email'    => (string) $settings['email'],
				'endereco' => (string) $settings['endereco'],
				'rodape'   => (string) $settings['rodape_pdf'],
			),
			'logo_url'     => $logo_url,
			'share'        => self::share_links( $order ),
			'pdf_view'     => self::pdf_url( (string) $order->token_publico ),
			'pdf_download' => self::pdf_url( (string) $order->token_publico, true ),
			'css_url'      => OS_PLUGIN_URL . 'public/assets/css/public.css?ver=' . rawurlencode( OS_VERSION ),
			'js_url'       => OS_PLUGIN_URL . 'public/assets/js/public.js?ver=' . rawurlencode( OS_VERSION ),
		);

		header( 'Content-Type: text/html; charset=utf-8' );
		( static function ( array $view ): void {
			extract( $view, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include OS_PLUGIN_DIR . 'public/templates/order-public.php';
		} )( $view );
	}

	private static function render_unavailable( string $message ): void {
		header( 'Content-Type: text/html; charset=utf-8' );
		$css = OS_PLUGIN_URL . 'public/assets/css/public.css?ver=' . rawurlencode( OS_VERSION );
		?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title><?php echo esc_html__( 'Ordem de Serviço', 'ordem-servico' ); ?></title>
<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Página independente com CSP estrita. ?>
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
</head>
<body class="os-public">
<main class="os-wrap">
	<section class="os-card os-center">
		<h1><?php echo esc_html__( 'Ordem de Serviço', 'ordem-servico' ); ?></h1>
		<p><?php echo esc_html( $message ); ?></p>
	</section>
</main>
</body>
</html>
		<?php
	}
}
