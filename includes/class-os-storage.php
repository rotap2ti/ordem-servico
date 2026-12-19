<?php
/**
 * Armazenamento de arquivos (PDFs, cache e logs) em wp-content/uploads.
 *
 * @package OrdemServico
 */

namespace OrdemServico;

defined( 'ABSPATH' ) || exit;

final class Storage {

	/** Diretório base de uploads (sem barra final). */
	public static function base_dir(): ?string {
		$upload = wp_upload_dir( null, false );
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return null;
		}
		return untrailingslashit( wp_normalize_path( $upload['basedir'] ) );
	}

	/** Nome da subpasta dos PDFs. */
	public static function subdir(): string {
		$name = (string) Settings::get( 'pdf_subdir', 'ordens-servico' );
		$name = preg_replace( '/[^A-Za-z0-9_-]/', '', $name );
		return '' === $name ? 'ordens-servico' : $name;
	}

	/** Caminho absoluto da pasta dos PDFs (sem garantir existência). */
	public static function dir(): ?string {
		$base = self::base_dir();
		return null === $base ? null : $base . '/' . self::subdir();
	}

	/**
	 * Cria a pasta dos PDFs e aplica as proteções.
	 */
	public static function ensure_dir(): ?string {
		$dir = self::dir();
		if ( null === $dir ) {
			return null;
		}
		if ( ! wp_mkdir_p( $dir ) || ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			Logger::error( 'Pasta de armazenamento indisponível ou sem permissão de escrita.', array( 'pasta' => self::subdir() ) );
			return null;
		}
		self::protect( $dir );
		return $dir;
	}

	public static function logs_dir( bool $create ): ?string {
		return self::child_dir( '_logs', $create );
	}

	public static function cache_dir( bool $create ): ?string {
		return self::child_dir( '_cache', $create );
	}

	public static function tmp_dir( bool $create ): ?string {
		return self::child_dir( '_tmp', $create );
	}

	private static function child_dir( string $name, bool $create ): ?string {
		$dir = self::dir();
		if ( null === $dir ) {
			return null;
		}
		$child = $dir . '/' . $name;
		if ( is_dir( $child ) && wp_is_writable( $child ) ) {
			return $child;
		}
		if ( ! $create ) {
			return is_dir( $child ) ? $child : null;
		}
		if ( null === self::ensure_dir() || ! wp_mkdir_p( $child ) ) {
			return null;
		}
		self::write_index( $child );
		return $child;
	}

	/**
	 * Bloqueia acesso direto via web e a execução de scripts na pasta.
	 */
	private static function protect( string $dir ): void {
		$htaccess = $dir . '/.htaccess';
		if ( ! is_file( $htaccess ) ) {
			$rules  = "# Ordem de Serviço: bloqueia acesso direto e execução de scripts.\n";
			$rules .= "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
			$rules .= "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $htaccess, $rules );
		}
		self::write_index( $dir );
	}

	private static function write_index( string $dir ): void {
		$index = $dir . '/index.php';
		if ( ! is_file( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/** Caminho relativo ao diretório de uploads. */
	public static function relative( string $absolute ): string {
		$base = (string) self::base_dir();
		$abs  = wp_normalize_path( $absolute );
		return ltrim( substr( $abs, strlen( $base ) ), '/' );
	}

	/**
	 * Converte um caminho relativo (armazenado no banco) em absoluto, garantindo que
	 * o arquivo exista e esteja dentro de wp-content/uploads.
	 */
	public static function resolve( string $relative ): ?string {
		$base = self::base_dir();
		if ( null === $base || '' === $relative ) {
			return null;
		}
		if ( false !== strpos( $relative, '..' ) || false !== strpos( $relative, "\0" ) || '/' === $relative[0] || false !== strpos( $relative, '\\' ) ) {
			return null;
		}
		$real      = realpath( $base . '/' . $relative );
		$base_real = realpath( $base );
		if ( false === $real || false === $base_real ) {
			return null;
		}
		$real      = wp_normalize_path( $real );
		$base_real = wp_normalize_path( $base_real );
		if ( 0 !== strpos( $real, $base_real . '/' ) || ! is_file( $real ) ) {
			return null;
		}
		return $real;
	}

	/** Remove um PDF identificado pelo caminho relativo. */
	public static function delete_file( string $relative ): void {
		$abs = self::resolve( $relative );
		if ( null !== $abs && 'pdf' === strtolower( pathinfo( $abs, PATHINFO_EXTENSION ) ) ) {
			wp_delete_file( $abs );
		}
	}

	/**
	 * Remove PDFs órfãos (sem registro) e temporários antigos.
	 */
	public static function cleanup(): void {
		global $wpdb;

		$dir = self::dir();
		if ( null === $dir || ! is_dir( $dir ) ) {
			return;
		}

		$table      = Database::orders_table();
		$referenced = array_flip( (array) $wpdb->get_col( "SELECT pdf_path FROM {$table} WHERE pdf_path <> ''" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$limit      = time() - DAY_IN_SECONDS;

		foreach ( (array) glob( $dir . '/*.pdf' ) as $file ) {
			$rel = self::relative( $file );
			if ( ! isset( $referenced[ $rel ] ) && is_file( $file ) && filemtime( $file ) < $limit ) {
				wp_delete_file( $file );
			}
		}
		foreach ( (array) glob( $dir . '/.tmp-*' ) as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < $limit ) {
				wp_delete_file( $file );
			}
		}
		$tmp = self::tmp_dir( false );
		if ( null !== $tmp ) {
			foreach ( (array) glob( $tmp . '/*' ) as $file ) {
				if ( is_file( $file ) && 'index.php' !== basename( $file ) && filemtime( $file ) < $limit ) {
					wp_delete_file( $file );
				}
			}
		}
	}

	/** Remove toda a pasta de armazenamento (desinstalação com remoção de dados). */
	public static function remove_all(): void {
		$dir  = self::dir();
		$base = self::base_dir();
		if ( null === $dir || null === $base || ! is_dir( $dir ) ) {
			return;
		}
		$real = realpath( $dir );
		$root = realpath( $base );
		if ( false === $real || false === $root || 0 !== strpos( wp_normalize_path( $real ), wp_normalize_path( $root ) . '/' ) ) {
			return;
		}
		self::rrmdir( $real );
	}

	private static function rrmdir( string $dir ): void {
		$items = scandir( $dir );
		if ( false === $items ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				self::rrmdir( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
