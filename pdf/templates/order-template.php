<?php
/**
 * Template do PDF da Ordem de Serviço (renderizado pelo Dompdf).
 *
 * Variáveis: $numero, $data_emissao, $cliente, $servicos, $valor, $empresa, $obs_padrao, $rodape, $logo.
 * Observação: não há preços individuais por serviço; somente o valor total.
 *
 * @package OrdemServico
 */

defined( 'ABSPATH' ) || exit;

$empresa_nome = '' !== $empresa['nome'] ? $empresa['nome'] : get_bloginfo( 'name' );
$contatos     = array_filter( array( $empresa['telefone'], $empresa['email'] ) );
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title><?php echo esc_html( 'Ordem de Serviço ' . $numero ); ?></title>
<style>
	@page { margin: 28px 34px 60px 34px; }
	body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1d2327; line-height: 1.45; }
	table { border-collapse: collapse; width: 100%; }
	.header td { vertical-align: middle; padding: 0 0 10px 0; }
	.header { border-bottom: 3px solid #1f4e79; }
	.logo img { max-height: 58px; max-width: 170px; }
	.empresa-nome { font-size: 15px; font-weight: bold; color: #1f4e79; }
	.empresa-info { font-size: 9px; color: #50575e; }
	.right { text-align: right; }
	.title { text-align: center; margin: 20px 0 4px 0; font-size: 20px; letter-spacing: 2px; font-weight: bold; color: #1f4e79; }
	.subtitle { text-align: center; font-size: 11px; color: #50575e; margin-bottom: 18px; }
	.meta { margin-bottom: 14px; }
	.meta td { padding: 7px 10px; border: 1px solid #c3c4c7; }
	.meta .label { background: #f0f3f6; font-size: 9px; text-transform: uppercase; color: #50575e; width: 22%; font-weight: bold; }
	.section { font-size: 11px; font-weight: bold; text-transform: uppercase; color: #fff; background: #1f4e79; padding: 6px 10px; margin: 16px 0 0 0; }
	.services td { border: 1px solid #c3c4c7; border-top: 0; padding: 8px 10px; vertical-align: top; }
	.services .num { width: 28px; text-align: center; background: #f0f3f6; font-weight: bold; color: #1f4e79; }
	.total { margin-top: 18px; }
	.total td { padding: 12px 14px; }
	.total .label { background: #1f4e79; color: #fff; font-size: 12px; font-weight: bold; text-transform: uppercase; width: 55%; }
	.total .value { background: #eef4fa; border: 2px solid #1f4e79; font-size: 20px; font-weight: bold; text-align: right; color: #1f4e79; }
	.obs-box { border: 1px solid #c3c4c7; border-top: 0; padding: 8px 10px; min-height: 90px; }
	.obs-line { border-bottom: 1px solid #dcdcde; height: 20px; }
	.sign { margin-top: 46px; }
	.sign td { width: 50%; text-align: center; padding: 0 22px; font-size: 10px; color: #50575e; }
	.sign .line { border-top: 1px solid #1d2327; padding-top: 4px; }
	.footer { position: fixed; bottom: -36px; left: 0; right: 0; text-align: center; font-size: 8.5px; color: #787c82; border-top: 1px solid #dcdcde; padding-top: 5px; }
	.pre { white-space: pre-wrap; }
</style>
</head>
<body>

<?php if ( '' !== $rodape ) : ?>
	<div class="footer pre"><?php echo esc_html( $rodape ); ?></div>
<?php endif; ?>

<table class="header">
	<tr>
		<?php if ( '' !== $logo ) : ?>
			<td class="logo" style="width: 180px;"><img src="<?php echo esc_attr( $logo ); ?>" alt=""></td>
		<?php endif; ?>
		<td>
			<div class="empresa-nome"><?php echo esc_html( $empresa_nome ); ?></div>
			<?php if ( ! empty( $contatos ) ) : ?>
				<div class="empresa-info"><?php echo esc_html( implode( '  |  ', $contatos ) ); ?></div>
			<?php endif; ?>
			<?php if ( '' !== $empresa['endereco'] ) : ?>
				<div class="empresa-info pre"><?php echo esc_html( $empresa['endereco'] ); ?></div>
			<?php endif; ?>
		</td>
		<td class="right" style="width: 130px;">
			<div class="empresa-info">Nº</div>
			<div class="empresa-nome"><?php echo esc_html( $numero ); ?></div>
		</td>
	</tr>
</table>

<div class="title">ORDEM DE SERVIÇO</div>
<div class="subtitle">Nº <?php echo esc_html( $numero ); ?></div>

<table class="meta">
	<tr>
		<td class="label">Cliente</td>
		<td><strong><?php echo esc_html( $cliente ); ?></strong></td>
	</tr>
	<tr>
		<td class="label">Data de emissão</td>
		<td><?php echo esc_html( $data_emissao ); ?></td>
	</tr>
</table>

<div class="section">Serviços a serem executados</div>
<table class="services">
	<?php foreach ( $servicos as $i => $descricao ) : ?>
		<tr>
			<td class="num"><?php echo esc_html( (string) ( $i + 1 ) ); ?></td>
			<td class="pre"><?php echo esc_html( $descricao ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>

<table class="total">
	<tr>
		<td class="label">Valor total</td>
		<td class="value"><?php echo esc_html( $valor ); ?></td>
	</tr>
</table>

<div class="section">Observações</div>
<div class="obs-box">
	<?php if ( '' !== $obs_padrao ) : ?>
		<div class="pre"><?php echo esc_html( $obs_padrao ); ?></div>
	<?php else : ?>
		<div class="obs-line"></div>
		<div class="obs-line"></div>
		<div class="obs-line"></div>
	<?php endif; ?>
</div>

<table class="sign">
	<tr>
		<td><div class="line">Assinatura do prestador</div></td>
		<td><div class="line">Assinatura do cliente</div></td>
	</tr>
</table>

</body>
</html>
