<?php

namespace Lean\Setup;

/**
 * Where the site keeps its data: a SQLite file, or a database on a MySQL or MariaDB server.
 *
 * A database is an array with type (sqlite or mysql). For mysql it also has host, name, user, password and prefix.
 * The password stays on this server. It is in no blueprint, and setup never shows it.
 */
class Database {
	/** The database that the site will use: the chosen one, the prepared one, or SQLite. */
	public static function current( array $state ): array {
		return $state['database'] ?? self::prepared() ?? array( 'type' => 'sqlite' );
	}

	/** The database that database.sh or the host prepared. */
	public static function prepared(): ?array {
		if ( file_exists( __DIR__ . '/database.php' ) && ! is_readable( __DIR__ . '/database.php' ) ) {
			throw new Setup_Error( 'The web server may not read lean-setup/database.php. Change its owner to the user of the web server.' );
		}
		$prepared = is_file( __DIR__ . '/database.php' ) ? require __DIR__ . '/database.php' : config()['database'];
		return $prepared ? self::check_fields( $prepared + array( 'type' => 'mysql' ) ) : null;
	}

	/** What the screen and an agent may see. */
	public static function describe( array $database ): array {
		unset( $database['password'] );
		return $database;
	}

	/** The PHP extensions that the database needs. */
	public static function extensions( array $database ): array {
		return 'mysql' === $database['type'] ? array( 'mysqli', 'pdo_mysql' ) : array( 'pdo_sqlite' );
	}

	/** Checks what somebody entered, and returns a database or throws. */
	public static function check_fields( array $data ): array {
		if ( 'sqlite' === ( $data['type'] ?? '' ) ) {
			return array( 'type' => 'sqlite' );
		}
		if ( 'mysql' !== ( $data['type'] ?? '' ) ) {
			throw new Setup_Error( 'type must be sqlite or mysql.' );
		}
		$data    += array( 'host' => 'localhost', 'password' => '', 'prefix' => 'wp_' );
		$database = array( 'type' => 'mysql' );
		$rules    = array(
			'host'     => '~^[A-Za-z0-9._:/\[\]-]{1,255}$~',
			'name'     => '~^[^;`/\\\\.\x00-\x1f]{1,64}$~',
			'user'     => '~^[^\x00-\x1f]{1,80}$~',
			'password' => '~^[^\x00]{0,255}$~',
			'prefix'   => '~^[A-Za-z0-9_]{1,20}$~',
		);
		foreach ( $rules as $key => $rule ) {
			$value = $data[ $key ] ?? '';
			if ( ! is_string( $value ) || ! preg_match( $rule, $value ) ) {
				throw new Setup_Error( "The database needs a valid $key." );
			}
			$database[ $key ] = $value;
		}
		return $database;
	}

	/** Whether the server runs on this machine. Whoever runs the database of a site can become its owner. */
	public static function is_local( array $database ): bool {
		return 'sqlite' === $database['type'] || in_array( strtolower( trim( self::address( $database )['host'], '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	/** Splits a host the way WordPress does: host, host:port or host:/path/to/socket. */
	public static function address( array $database ): array {
		preg_match( '~^(\[[0-9a-fA-F:]+\]|[^:]*|[0-9a-fA-F:]+:[0-9a-fA-F:]+)(?::(\d+))?(?::(/.+))?$~', $database['host'], $match );
		return array(
			'host'   => ( $match[1] ?? '' ) ?: 'localhost',
			'port'   => (int) ( $match[2] ?? 0 ),
			'socket' => $match[3] ?? '',
		);
	}

	/** Connects, or throws with a reason. */
	private static function connect( array $database ): \mysqli {
		if ( ! extension_loaded( 'mysqli' ) ) {
			throw new Setup_Error( 'PHP needs the mysqli extension for MySQL and MariaDB.' );
		}
		$address = self::address( $database );
		mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
		$server = mysqli_init();
		$server->options( MYSQLI_OPT_CONNECT_TIMEOUT, 5 );
		// A server could otherwise ask for any file that PHP can read.
		$server->options( MYSQLI_OPT_LOCAL_INFILE, 0 );
		try {
			@$server->real_connect( $address['host'], $database['user'], $database['password'], $database['name'], $address['port'], $address['socket'] );
		} catch ( \mysqli_sql_exception $error ) {
			throw new Setup_Error( 'Could not connect to the database: ' . $error->getMessage() . '.' );
		}
		return $server;
	}

	private static function tables( \mysqli $server, string $prefix ): array {
		return array_column( $server->query( "SHOW TABLES LIKE '" . str_replace( '_', '\\_', $prefix ) . "%'" )->fetch_all(), 0 );
	}

	/** Makes sure that a site can go into the database without touching another one. */
	public static function check( array $database ): void {
		if ( 'mysql' !== $database['type'] ) {
			return;
		}
		if ( self::tables( self::connect( $database ), $database['prefix'] ) ) {
			throw new Setup_Error( "The database $database[name] already has tables that start with $database[prefix]. Use another prefix or an empty database." );
		}
	}

	/** Removes what a failed run left. Only for a run that made sure that no table had this prefix before. */
	public static function clean( array $database ): void {
		if ( 'mysql' !== $database['type'] ) {
			return;
		}
		$server = self::connect( $database );
		$server->query( 'SET FOREIGN_KEY_CHECKS = 0' );
		foreach ( self::tables( $server, $database['prefix'] ) as $table ) {
			$server->query( 'DROP TABLE `' . str_replace( '`', '``', $table ) . '`' );
		}
	}

	/** The lines about the database in wp-config.php. */
	public static function constants( array $database ): string {
		$lines  = 'mysql' === $database['type'] ? '' : "// The database is a file in wp-content/database, so these names connect to nothing.\n";
		$values = array(
			'DB_NAME'     => $database['name'] ?? 'wordpress',
			'DB_USER'     => $database['user'] ?? '',
			'DB_PASSWORD' => $database['password'] ?? '',
			'DB_HOST'     => $database['host'] ?? '',
			'DB_CHARSET'  => 'utf8mb4',
			'DB_COLLATE'  => '',
		) + ( 'mysql' === $database['type'] ? array() : array( 'DB_ENGINE' => 'sqlite' ) );
		foreach ( $values as $name => $value ) {
			$lines .= "define( '$name', " . var_export( $value, true ) . " );\n";
		}
		return $lines;
	}
}
