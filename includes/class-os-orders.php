<?php
/**
 * Regras de negócio e acesso a dados das Ordens de Serviço.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Orders {

	public const MAX_SERVICES    = 50;
	public const MAX_SERVICE_LEN = 1000;
	public const MAX_CLIENT_LEN  = 150;

	/**
	 * Status disponíveis.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'aberta'       => __( 'Aberta', 'ordem-servico' ),
			'em_andamento' => __( 'Em andamento', 'ordem-servico' ),
			'concluida'    => __( 'Concluída', 'ordem-servico' ),
			'cancelada'    => __( 'Cancelada', 'ordem-servico' ),
		);
	}

	public static function status_label( string $status ): string {
		$all = self::statuses();
		return $all[ $status ] ?? $status;
	}

	public static function format_numero( $numero ): string {
		return sprintf( '%06d', (int) $numero );
	}

	/** Formata valor monetário no padrão brasileiro (R$ 1.500,00). */
	public static function format_money( $value ): string {
		return 'R$ ' . number_format( (float) $value, 2, ',', '.' );
	}

	/** Valor no formato de campo de formulário (1.500,00). */
	public static function money_input( $value ): string {
		return number_format( (float) $value, 2, ',', '.' );
	}

	/** Converte data/hora UTC do banco para o fuso do site. */
	public static function local_datetime( ?string $utc, string $format = 'd/m/Y H:i' ): string {
		if ( empty( $utc ) || '0000-00-00 00:00:00' === $utc ) {
			return '';
		}
		return (string) get_date_from_gmt( $utc, $format );
	}

	/**
	 * Valida e normaliza os dados de entrada de uma OS.
	 *
	 * @param array<string,mixed> $input Dados brutos (já com wp_unslash).
	 * @return array{data:array<string,mixed>,errors:string[]}
	 */
	public static function validate( array $input ): array {
		$errors = array();

		$cliente = Security::sanitize_client_name( $input['cliente_nome'] ?? '' );
		$len     = mb_strlen( $cliente );
		if ( $len < 3 ) {
			$errors[] = __( 'Informe o nome completo do cliente (mínimo de 3 caracteres).', 'ordem-servico' );
		} elseif ( $len > self::MAX_CLIENT_LEN ) {
			$errors[] = sprintf(
				/* translators: %d: limite de caracteres */
				__( 'O nome do cliente deve ter no máximo %d caracteres.', 'ordem-servico' ),
				self::MAX_CLIENT_LEN
			);
		}

		$servicos = array();
		$raw      = isset( $input['servicos'] ) && is_array( $input['servicos'] ) ? $input['servicos'] : array();
		foreach ( $raw as $item ) {
			$text = Security::sanitize_service( is_string( $item ) ? $item : '' );
			if ( '' !== $text ) {
				$servicos[] = $text;
			}
		}
		if ( empty( $servicos ) ) {
			$errors[] = __( 'Informe ao menos um serviço.', 'ordem-servico' );
		} elseif ( count( $servicos ) > self::MAX_SERVICES ) {
			$errors[] = sprintf(
				/* translators: %d: quantidade máxima de serviços */
				__( 'Uma ordem de serviço pode ter no máximo %d serviços.', 'ordem-servico' ),
				self::MAX_SERVICES
			);
		} else {
			foreach ( $servicos as $text ) {
				if ( mb_strlen( $text ) > self::MAX_SERVICE_LEN ) {
					$errors[] = sprintf(
						/* translators: %d: limite de caracteres */
						__( 'Cada serviço deve ter no máximo %d caracteres.', 'ordem-servico' ),
						self::MAX_SERVICE_LEN
					);
					break;
				}
			}
		}

		$valor = Security::parse_money( $input['valor_total'] ?? '' );
		if ( null === $valor || (float) $valor <= 0 ) {
			$errors[] = __( 'Informe um valor total válido e maior que zero (ex.: 150, 150,00 ou 1.500,00).', 'ordem-servico' );
			$valor    = null;
		}

		$status = isset( $input['status'] ) && is_string( $input['status'] ) ? sanitize_key( $input['status'] ) : 'aberta';
		if ( ! array_key_exists( $status, self::statuses() ) ) {
			$status = 'aberta';
		}

		return array(
			'data'   => array(
				'cliente_nome' => $cliente,
				'servicos'     => $servicos,
				'valor_total'  => $valor,
				'status'       => $status,
			),
			'errors' => $errors,
		);
	}

	/**
	 * Cria uma ordem de serviço.
	 *
	 * @param array<string,mixed> $input Dados da OS.
	 * @param array<string,mixed> $meta  origem, telegram_user_id, request_key (idempotência).
	 * @return array{order:object,duplicated:bool}|WP_Error
	 */
	public static function create( array $input, array $meta = array() ) {
		global $wpdb;

		$v = self::validate( $input );
		if ( ! empty( $v['errors'] ) ) {
			return new WP_Error( 'os_invalid', implode( ' ', $v['errors'] ), array( 'errors' => $v['errors'] ) );
		}
		$data = $v['data'];

		$origem = ( isset( $meta['origem'] ) && 'telegram' === $meta['origem'] ) ? 'telegram' : 'admin';
		$key    = ( isset( $meta['request_key'] ) && is_string( $meta['request_key'] ) && '' !== $meta['request_key'] )
			? substr( preg_replace( '/[^A-Za-z0-9_\-:]/', '', $meta['request_key'] ), 0, 64 )
			: null;

		if ( null !== $key ) {
			$existing = self::get_by_request_key( $key );
			if ( $existing ) {
				return array(
					'order'      => $existing,
					'duplicated' => true,
				);
			}
		}

		$now    = gmdate( 'Y-m-d H:i:s' );
		$orders = Database::orders_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'START TRANSACTION' );
		$previous = $wpdb->suppress_errors( true );
		$inserted = $wpdb->insert(
			$orders,
			array(
				'numero_os'        => null,
				'cliente_nome'     => $data['cliente_nome'],
				'valor_total'      => $data['valor_total'],
				'status'           => $data['status'],
				'token_publico'    => Security::generate_token(),
				'link_ativo'       => 1,
				'origem'           => $origem,
				'telegram_user_id' => isset( $meta['telegram_user_id'] ) ? (int) $meta['telegram_user_id'] : null,
				'request_key'      => $key,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' )
		);
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $previous );

		if ( ! $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			if ( null !== $key && false !== stripos( $error, 'Duplicate entry' ) ) {
				$existing = self::get_by_request_key( $key );
				if ( $existing ) {
					return array(
						'order'      => $existing,
						'duplicated' => true,
					);
				}
			}
			Logger::error( 'Falha ao inserir ordem de serviço.', array( 'erro' => $error ) );
			return new WP_Error( 'os_db', __( 'Não foi possível salvar a ordem de serviço.', 'ordem-servico' ) );
		}

		$id = (int) $wpdb->insert_id;
		if ( false === $wpdb->update( $orders, array( 'numero_os' => $id ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			Logger::error( 'Falha ao definir o número da OS.', array( 'erro' => $wpdb->last_error ) );
			return new WP_Error( 'os_db', __( 'Não foi possível salvar a ordem de serviço.', 'ordem-servico' ) );
		}

		if ( ! self::insert_services( $id, $data['servicos'], $now ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'os_db', __( 'Não foi possível salvar os serviços da ordem.', 'ordem-servico' ) );
		}
		$wpdb->query( 'COMMIT' );
		// phpcs:enable

		$order = self::get( $id );
		if ( ! $order ) {
			return new WP_Error( 'os_db', __( 'Ordem de serviço criada, mas não foi possível carregá-la.', 'ordem-servico' ) );
		}

		return array(
			'order'      => $order,
			'duplicated' => false,
		);
	}

	/**
	 * Atualiza uma OS (cliente, serviços, valor e status).
	 *
	 * @param array<string,mixed> $input Dados da OS.
	 * @return true|WP_Error
	 */
	public static function update( int $id, array $input ) {
		global $wpdb;

		$current = self::get( $id );
		if ( ! $current ) {
			return new WP_Error( 'os_not_found', __( 'Ordem de serviço não encontrada.', 'ordem-servico' ) );
		}

		$v = self::validate( $input );
		if ( ! empty( $v['errors'] ) ) {
			return new WP_Error( 'os_invalid', implode( ' ', $v['errors'] ), array( 'errors' => $v['errors'] ) );
		}
		$data = $v['data'];
		$now  = gmdate( 'Y-m-d H:i:s' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->update(
			Database::orders_table(),
			array(
				'cliente_nome' => $data['cliente_nome'],
				'valor_total'  => $data['valor_total'],
				'status'       => $data['status'],
				'updated_at'   => $now,
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( $ok && $current->servicos !== $data['servicos'] ) {
			$ok = false !== $wpdb->delete( Database::services_table(), array( 'ordem_id' => $id ), array( '%d' ) )
				&& self::insert_services( $id, $data['servicos'], $now );
		}

		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			Logger::error(
				'Falha ao atualizar ordem de serviço.',
				array(
					'id' => $id,
					'erro' => $wpdb->last_error,
				)
			);
			return new WP_Error( 'os_db', __( 'Não foi possível atualizar a ordem de serviço.', 'ordem-servico' ) );
		}
		$wpdb->query( 'COMMIT' );
		// phpcs:enable

		return true;
	}

	/**
	 * Exclui uma OS, seus serviços e o PDF.
	 *
	 * @return true|WP_Error
	 */
	public static function delete( int $id ) {
		global $wpdb;

		$order = self::get( $id );
		if ( ! $order ) {
			return new WP_Error( 'os_not_found', __( 'Ordem de serviço não encontrada.', 'ordem-servico' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->delete( Database::services_table(), array( 'ordem_id' => $id ), array( '%d' ) )
			&& false !== $wpdb->delete( Database::orders_table(), array( 'id' => $id ), array( '%d' ) );
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			Logger::error(
				'Falha ao excluir ordem de serviço.',
				array(
					'id' => $id,
					'erro' => $wpdb->last_error,
				)
			);
			return new WP_Error( 'os_db', __( 'Não foi possível excluir a ordem de serviço.', 'ordem-servico' ) );
		}
		$wpdb->query( 'COMMIT' );
		// phpcs:enable

		if ( '' !== (string) $order->pdf_path ) {
			Storage::delete_file( (string) $order->pdf_path );
		}
		return true;
	}

	/**
	 * @param string[] $servicos Descrições já sanitizadas.
	 */
	private static function insert_services( int $order_id, array $servicos, string $now ): bool {
		global $wpdb;
		$position = 0;
		foreach ( $servicos as $text ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ok = $wpdb->insert(
				Database::services_table(),
				array(
					'ordem_id'       => $order_id,
					'descricao'      => $text,
					'ordem_exibicao' => $position++,
					'created_at'     => $now,
				),
				array( '%d', '%s', '%d', '%s' )
			);
			if ( ! $ok ) {
				Logger::error(
					'Falha ao inserir serviço.',
					array(
						'ordem_id' => $order_id,
						'erro' => $wpdb->last_error,
					)
				);
				return false;
			}
		}
		return true;
	}

	/* --------------------------------------------------------------------
	 * Consultas
	 * ------------------------------------------------------------------ */

	public static function get( int $id ): ?object {
		global $wpdb;
		$table = Database::orders_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return $row ? self::hydrate( $row ) : null;
	}

	public static function get_by_numero( int $numero ): ?object {
		global $wpdb;
		$table = Database::orders_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE numero_os = %d", $numero ) );
		return $row ? self::hydrate( $row ) : null;
	}

	public static function get_by_token( string $token ): ?object {
		global $wpdb;
		if ( ! Security::is_valid_token( $token ) ) {
			return null;
		}
		$table = Database::orders_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token_publico = %s", $token ) );
		return $row ? self::hydrate( $row ) : null;
	}

	private static function get_by_request_key( string $key ): ?object {
		global $wpdb;
		$table = Database::orders_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE request_key = %s", $key ) );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Pesquisa paginada.
	 *
	 * @param array<string,mixed> $args q, status, page, per_page.
	 * @return array{items:object[],total:int,pages:int,page:int}
	 */
	public static function search( array $args = array() ): array {
		global $wpdb;

		$q        = isset( $args['q'] ) ? trim( (string) $args['q'] ) : '';
		$status   = isset( $args['status'] ) ? (string) $args['status'] : '';
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
		$table    = Database::orders_table();

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( $q ) . '%';
			$number = ltrim( $q, '#' );
			if ( '' !== $number && ctype_digit( $number ) ) {
				$where[]  = '(cliente_nome LIKE %s OR numero_os = %d)';
				$params[] = $like;
				$params[] = (int) $number;
			} else {
				$where[]  = 'cliente_nome LIKE %s';
				$params[] = $like;
			}
		}
		if ( '' !== $status && array_key_exists( $status, self::statuses() ) ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}

		$sql_where = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}";
		$total     = (int) $wpdb->get_var( empty( $params ) ? $count_sql : $wpdb->prepare( $count_sql, $params ) );

		$offset = ( $page - 1 ) * $per_page;
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = self::hydrate( $row, false );
		}

		return array(
			'items' => $items,
			'total' => $total,
			'pages' => (int) max( 1, ceil( $total / $per_page ) ),
			'page'  => $page,
		);
	}

	/**
	 * Ordens mais recentes.
	 *
	 * @return object[]
	 */
	public static function recent( int $limit = 10 ): array {
		$result = self::search(
			array(
				'page'     => 1,
				'per_page' => $limit,
			)
		);
		return $result['items'];
	}

	/**
	 * Normaliza tipos e anexa os serviços.
	 */
	private static function hydrate( object $row, bool $with_services = true ): object {
		$row->id               = (int) $row->id;
		$row->numero_os        = (int) $row->numero_os;
		$row->link_ativo       = (int) $row->link_ativo;
		$row->telegram_user_id = null === $row->telegram_user_id ? null : (int) $row->telegram_user_id;
		$row->servicos         = $with_services ? self::services( $row->id ) : array();
		return $row;
	}

	/**
	 * Descrições dos serviços de uma OS, em ordem de exibição.
	 *
	 * @return string[]
	 */
	public static function services( int $order_id ): array {
		global $wpdb;
		$table = Database::services_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT descricao FROM {$table} WHERE ordem_id = %d ORDER BY ordem_exibicao ASC, id ASC", $order_id ) );
		return array_map( 'strval', (array) $rows );
	}

	/* --------------------------------------------------------------------
	 * Link público e PDF
	 * ------------------------------------------------------------------ */

	/**
	 * Gera um novo token público (invalida o anterior) e reativa o link.
	 *
	 * @return string|WP_Error
	 */
	public static function renew_token( int $id ) {
		global $wpdb;
		$token = Security::generate_token();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->update(
			Database::orders_table(),
			array(
				'token_publico' => $token,
				'link_ativo'    => 1,
			),
			array( 'id' => $id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
		if ( false === $ok ) {
			Logger::error(
				'Falha ao renovar token público.',
				array(
					'id' => $id,
					'erro' => $wpdb->last_error,
				)
			);
			return new WP_Error( 'os_db', __( 'Não foi possível renovar o link público.', 'ordem-servico' ) );
		}
		return $token;
	}

	public static function set_link_active( int $id, bool $active ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->update( Database::orders_table(), array( 'link_ativo' => $active ? 1 : 0 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
	}

	public static function set_pdf( int $id, string $relative, string $hash ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->update(
			Database::orders_table(),
			array(
				'pdf_path'      => $relative,
				'pdf_hash'      => $hash,
				'pdf_gerado_em' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Hash do conteúdo que aparece no PDF. Alterações de configuração (logotipo, rodapé, etc.)
	 * não entram no hash: o PDF só é refeito se a OS mudar ou por solicitação explícita.
	 */
	public static function content_hash( object $order ): string {
		$payload = wp_json_encode(
			array(
				(int) $order->numero_os,
				(string) $order->cliente_nome,
				number_format( (float) $order->valor_total, 2, '.', '' ),
				(string) $order->created_at,
				array_values( $order->servicos ),
			),
			JSON_UNESCAPED_UNICODE
		);
		return hash( 'sha256', (string) $payload );
	}
}
