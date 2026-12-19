<?php
/**
 * Página pública da Ordem de Serviço (somente leitura, sem preços por serviço).
 *
 * @package OrdemServico
 *
 * @var object $order
 * @var string $numero
 * @var string $data_emissao
 * @var string $valor
 * @var array  $empresa
 * @var string $logo_url
 * @var array  $share
 * @var string $pdf_view
 * @var string $pdf_download
 * @var string $css_url
 * @var string $js_url
 */

defined( 'ABSPATH' ) || exit;

$og_title = sprintf( 'Ordem de Serviço Nº %s', $numero );
$og_desc  = sprintf( 'Ordem de Serviço Nº %s emitida em %s por %s.', $numero, $data_emissao, $empresa['nome'] );
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title><?php echo esc_html( $og_title . ' — ' . $empresa['nome'] ); ?></title>
<meta property="og:type" content="website">
<meta property="og:locale" content="pt_BR">
<meta property="og:site_name" content="<?php echo esc_attr( $empresa['nome'] ); ?>">
<meta property="og:title" content="<?php echo esc_attr( $og_title ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $og_desc ); ?>">
<meta property="og:url" content="<?php echo esc_url( $share['url'] ); ?>">
<?php if ( '' !== $logo_url ) : ?>
<meta property="og:image" content="<?php echo esc_url( $logo_url ); ?>">
<?php endif; ?>
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="<?php echo esc_attr( $og_title ); ?>">
<meta name="twitter:description" content="<?php echo esc_attr( $og_desc ); ?>">
<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Página independente (sem wp_head), com CSP estrita. ?>
<link rel="stylesheet" href="<?php echo esc_url( $css_url ); ?>">
</head>
<body class="os-public">
<main class="os-wrap">

	<header class="os-brand">
		<?php if ( '' !== $logo_url ) : ?>
			<img class="os-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $empresa['nome'] ); ?>">
		<?php endif; ?>
		<div class="os-brand-name"><?php echo esc_html( $empresa['nome'] ); ?></div>
	</header>

	<article class="os-card">
		<p class="os-kicker">ORDEM DE SERVIÇO</p>
		<h1>Nº <?php echo esc_html( $numero ); ?></h1>

		<dl class="os-meta">
			<div>
				<dt>Cliente</dt>
				<dd><?php echo esc_html( $order->cliente_nome ); ?></dd>
			</div>
			<div>
				<dt>Data de emissão</dt>
				<dd><?php echo esc_html( $data_emissao ); ?></dd>
			</div>
		</dl>

		<h2>Serviços a serem executados</h2>
		<ol class="os-services">
			<?php foreach ( $order->servicos as $descricao ) : ?>
				<li><?php echo nl2br( esc_html( $descricao ) ); ?></li>
			<?php endforeach; ?>
		</ol>

		<div class="os-total">
			<span>Valor total</span>
			<strong><?php echo esc_html( $valor ); ?></strong>
		</div>

		<div class="os-actions">
			<a class="os-btn os-btn-primary" href="<?php echo esc_url( $pdf_view ); ?>" target="_blank" rel="noopener noreferrer">Visualizar PDF</a>
			<a class="os-btn" href="<?php echo esc_url( $pdf_download ); ?>">Baixar PDF</a>
		</div>
	</article>

	<section class="os-card os-share" data-os-url="<?php echo esc_url( $share['url'] ); ?>" data-os-title="<?php echo esc_attr( $share['text'] ); ?>">
		<h2>Compartilhar</h2>
		<div class="os-share-buttons">
			<a class="os-btn os-wa" href="<?php echo esc_url( $share['whatsapp'] ); ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
			<a class="os-btn os-tg" href="<?php echo esc_url( $share['telegram'] ); ?>" target="_blank" rel="noopener noreferrer">Telegram</a>
			<a class="os-btn os-fb" href="<?php echo esc_url( $share['facebook'] ); ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
			<button type="button" class="os-btn" data-os-native hidden>Compartilhar…</button>
			<button type="button" class="os-btn" data-os-copy>Copiar link</button>
		</div>
		<p class="os-copied" data-os-copied hidden>Link copiado!</p>
	</section>

	<footer class="os-footer">
		<?php
		$linhas = array_filter( array( $empresa['telefone'], $empresa['email'] ) );
		if ( ! empty( $linhas ) ) :
			?>
			<p><?php echo esc_html( implode( '  •  ', $linhas ) ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $empresa['endereco'] ) : ?>
			<p><?php echo nl2br( esc_html( $empresa['endereco'] ) ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $empresa['rodape'] ) : ?>
			<p><?php echo nl2br( esc_html( $empresa['rodape'] ) ); ?></p>
		<?php endif; ?>
	</footer>

</main>
<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Página independente (sem wp_footer), com CSP estrita. ?>
<script src="<?php echo esc_url( $js_url ); ?>" defer></script>
</body>
</html>
