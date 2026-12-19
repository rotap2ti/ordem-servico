<?php
/**
 * Adaptador PSR-3: encaminha os registros relevantes da biblioteca Longman ao log do plugin.
 *
 * @package OrdemServico
 */

namespace OrdemServico\Telegram;

use OrdemServico\Logger;
use Psr\Log\AbstractLogger;

defined( 'ABSPATH' ) || exit;

final class PsrLogger extends AbstractLogger {

	/**
	 * @param mixed              $level   Nível PSR-3.
	 * @param string|\Stringable $message Mensagem.
	 * @param array              $context Contexto.
	 */
	public function log( $level, $message, array $context = array() ): void {
		$level = (string) $level;
		if ( in_array( $level, array( 'debug', 'info', 'notice' ), true ) ) {
			return; // Evita registrar conteúdo de mensagens dos usuários.
		}
		$text = mb_substr( (string) $message, 0, 500 );
		if ( 'warning' === $level ) {
			Logger::warning( 'Telegram: ' . $text );
			return;
		}
		Logger::error( 'Telegram: ' . $text );
	}
}
