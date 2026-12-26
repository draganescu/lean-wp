<?php
/**
 * Installs the site that the blueprint describes. blueprint_run starts it in its own process.
 *
 * Everything happens in a folder with a random name. The site moves to its place, and becomes
 * reachable, only when all of it worked.
 */

namespace Lean\Setup;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

require __DIR__ . '/setup.php';

use WordPress\Blueprints\DataReference\AbsoluteLocalPath;
use WordPress\Blueprints\DataReference\DataReference;
use WordPress\Blueprints\ProgressObserver;
use WordPress\Blueprints\Runner;
use WordPress\Blueprints\RunnerConfiguration;

set_time_limit( 0 );

// Setup takes the run for dead once this lock is free. "e" keeps it out of the processes that the run starts.
$lock = fopen( __DIR__ . '/run.lock', 'ce' );
flock( $lock, LOCK_EX );

$state = new State( __DIR__ );
$tools = new Tools( $state, new Plan( new Release( $state ) ), dirname( __DIR__ ) );
$setup = $state->get();
if ( 'running' !== $setup['phase'] ) {
	exit;
}

/** Records progress, which setup_status and the screen show. */
function report( float $percent, string $step ): void {
	global $state;
	static $last = '';
	static $time = 0;
	if ( $step === $last && time() - $time < 2 ) {
		return;
	}
	$state->update(
		function ( $setup ) use ( $percent, $step, $last ) {
			$setup['run']['percent'] = max( $setup['run']['percent'], (int) $percent );
			if ( $step !== $last && '' !== $step ) {
				$setup['run']['step']  = $step;
				$setup['run']['log'][] = $step;
			}
			return $setup;
		}
	);
	$last = $step;
	$time = time();
}

/** Runs one of the scripts that need WordPress loaded. */
function in_wordpress( string $script, string $site, array $data ): void {
	$process = proc_open(
		array( PHP_BINARY, __DIR__ . "/$script", $site ),
		array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'redirect', 1 ) ),
		$pipes
	);
	fwrite( $pipes[0], json_encode( $data ) );
	fclose( $pipes[0] );
	$output = stream_get_contents( $pipes[1] );
	if ( 0 !== proc_close( $process ) ) {
		throw new Setup_Error( trim( strip_tags( mb_substr( $output, -600 ) ) ) ?: "$script failed." );
	}
}

/** Downloads a file of the release, and refuses it if it is not the one that the manifest describes. */
function fetch_from_release( string $url, string $sha256, string $to ): void {
	global $state;
	Release::fetch( $url, $to );
	if ( ! hash_equals( $sha256, hash_file( 'sha256', $to ) ) ) {
		// If the release was published again after setup read it, the next try has to read it again.
		$state->update( fn( $setup ) => array_merge( $setup, array( 'manifest' => null ) ) );
		throw new Setup_Error( basename( $url ) . ' does not match the checksum in its release, so nothing was installed. Try again. If it happens again, the file may have been altered.' );
	}
}

/** Unpacks a zip and returns the folder inside it that holds $file. */
function unpack_zip( string $zip, string $to, string $file ): string {
	$archive = new \ZipArchive();
	if ( true !== $archive->open( $zip ) || ! $archive->extractTo( $to ) ) {
		throw new Setup_Error( 'Could not unpack ' . basename( $zip ) . '.' );
	}
	$archive->close();
	foreach ( array_merge( array( $to ), glob( "$to/*", GLOB_ONLYDIR ) ) as $folder ) {
		if ( is_file( "$folder/$file" ) ) {
			return $folder;
		}
	}
	throw new Setup_Error( basename( $zip ) . " does not contain $file." );
}

/**
 * Puts a repository that is one plugin in place. finish.php activates it.
 *
 * The blueprint runner would call the folder of every repository "git-repo", so a second one would be lost.
 */
function add_repository( array $source, string $plugins, string $work ): void {
	$url    = substr( $source['gitRepository'], 0, -strlen( '.git' ) );
	$folder = $plugins . '/' . basename( $url );
	$copy   = "$work/repository-" . basename( $url );
	if ( file_exists( $folder ) ) {
		throw new Setup_Error( 'Two plugins want the folder ' . basename( $folder ) . '.' );
	}
	$archive = new \ZipArchive();
	if ( true !== $archive->open( Release::fetch( "$url/archive/" . ( $source['ref'] ?? 'HEAD' ) . '.zip', "$copy.zip" ) ) || ! $archive->extractTo( $copy ) ) {
		throw new Setup_Error( "Could not unpack $url." );
	}
	$archive->close();
	// GitHub names the only folder in the zip after the branch or commit.
	rename( glob( "$copy/*", GLOB_ONLYDIR )[0], $folder );
}

/**
 * Asks wordpress.org where the current version of a plugin is.
 *
 * The blueprint runner would guess <slug>.latest-stable.zip, which some plugins, such as mcp-adapter, do not have.
 */
function directory_download( string $slug ): string {
	$query = http_build_query( array( 'action' => 'plugin_information', 'request' => array( 'slug' => $slug ) ) );
	$about = json_decode( Release::fetch( config()['directory'] . "/plugins/info/1.2/?$query" ), true );
	if ( ! str_starts_with( $about['download_link'] ?? '', 'https://' ) ) {
		throw new Setup_Error( "wordpress.org has no download for the plugin $slug." );
	}
	return $about['download_link'];
}

function remove( string $path ): void {
	if ( is_dir( $path ) && ! is_link( $path ) ) {
		foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $entry ) {
			remove( "$path/$entry" );
		}
		rmdir( $path );
	} elseif ( file_exists( $path ) || is_link( $path ) ) {
		unlink( $path );
	}
}

/** Moves the finished site into place. index.php goes last, because it switches setup off. */
function move_into_place( string $site, string $root, callable $before_switch ): void {
	$moved = array();
	try {
		foreach ( array_diff( scandir( $site ), array( '.', '..', 'index.php' ) ) as $entry ) {
			if ( file_exists( "$root/$entry" ) || ! rename( "$site/$entry", "$root/$entry" ) ) {
				throw new Setup_Error( "Could not put $entry in place." );
			}
			$moved[] = $entry;
		}
		$before_switch();
		if ( ! rename( "$site/index.php", "$root/index.php" ) ) {
			throw new Setup_Error( 'Could not put index.php in place.' );
		}
	} catch ( \Throwable $error ) {
		foreach ( $moved as $entry ) {
			rename( "$root/$entry", "$site/$entry" );
		}
		throw $error;
	}
}

$work = __DIR__ . '/build-' . bin2hex( random_bytes( 16 ) );
try {
	// A run that was killed could not clean up.
	array_map( __NAMESPACE__ . '\remove', glob( __DIR__ . '/build-*' ) );

	putenv( 'PHP_BINARY=' . PHP_BINARY );
	putenv( 'PATH=' . dirname( PHP_BINARY ) . PATH_SEPARATOR . getenv( 'PATH' ) );
	$manifest  = $tools->plan->release->manifest();
	$blueprint = $tools->plan->blueprint( $setup );
	// Core is already there when the blueprint runs, so the runner only compares versions.
	$blueprint['wordpressVersion'] = $manifest['version'];
	// The runner of php-toolkit 0.10.2 ignores the title, type and status of a post, so finish.php adds them.
	$content = $blueprint['content'][0]['source'] ?? array();
	unset( $blueprint['content'] );
	mkdir( $work, 0755 );

	report( 1, "Downloading lean WordPress $manifest[version]" );
	fetch_from_release( $manifest['core'], $manifest['core_sha256'], "$work/core.zip" );

	// The runner cannot compare checksums. So it gets these files from here, and never downloads them itself.
	mkdir( "$work/blueprint" );
	$checked = array();
	foreach ( $manifest['parts'] as $part ) {
		if ( in_array( $part['source'], array( $blueprint['activeTheme'] ?? '', ...( $blueprint['plugins'] ?? array() ) ), true ) ) {
			$file = basename( $part['source'] );
			report( 5, "Downloading $part[title]" );
			fetch_from_release( $part['source'], $part['sha256'], "$work/blueprint/$file" );
			$checked[ $part['source'] ] = "./$file";
		}
	}

	$site = unpack_zip( "$work/core.zip", "$work/core", 'wp-load.php' );

	$database = $setup['run']['database'];
	$plugins  = "$site/wp-content/plugins";
	is_dir( $plugins ) || mkdir( $plugins, 0755, true );
	if ( 'sqlite' === $database['type'] ) {
		report( 10, 'Downloading the SQLite database driver' );
		$sqlite = unpack_zip( Release::fetch( config()['sqlite'], "$work/sqlite.zip" ), "$work/sqlite", 'db.copy' );
		rename( $sqlite, "$plugins/sqlite-database-integration" );
		copy( "$plugins/sqlite-database-integration/db.copy", "$site/wp-content/db.php" );
	}

	report( 15, 'Installing WordPress' );
	$keys = '';
	foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $name ) {
		$keys .= "define( '$name', '" . bin2hex( random_bytes( 32 ) ) . "' );\n";
	}
	// WordPress redirects forever if it does not know that visitors use HTTPS.
	$proxy = array(
		''       => '',
		'header' => "// A proxy in front of this server handles HTTPS.\nif ( 'https' === strtolower( strtok( \$_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '', ', ' ) ) ) {\n\t\$_SERVER['HTTPS'] = 'on';\n}\n\n",
		'always' => "// A proxy in front of this server handles HTTPS and does not say so.\n\$_SERVER['HTTPS'] = 'on';\n\n",
	)[ $setup['proxy'] ];
	file_put_contents( "$site/wp-config.php", strtr( file_get_contents( __DIR__ . '/wp-config-template.txt' ), array( "/* DATABASE */\n" => Database::constants( $database ), '/* PREFIX */' => $database['prefix'] ?? 'wp_', '/* KEYS */' => $keys, "/* PROXY */\n" => $proxy ) ) );
	// From here on, tables with this prefix are from this run, so that a failed run can remove them.
	Database::check( $database );
	$state->update(
		function ( $setup ) {
			$setup['run']['tables'] = true;
			return $setup;
		}
	);
	in_wordpress( 'install.php', $site, array( 'url' => rtrim( $setup['site_url'], '/' ) ) );

	$planned = count( $blueprint['plugins'] ?? array() );
	foreach ( $blueprint['plugins'] ?? array() as $index => $plugin ) {
		if ( is_array( $plugin ) ) {
			report( 18, 'Downloading ' . $plugin['source']['gitRepository'] );
			add_repository( $plugin['source'], $plugins, $work );
			unset( $blueprint['plugins'][ $index ] );
		} elseif ( isset( $checked[ $plugin ] ) ) {
			$blueprint['plugins'][ $index ] = $checked[ $plugin ];
		} elseif ( ! str_contains( $plugin, '://' ) ) {
			$blueprint['plugins'][ $index ] = directory_download( $plugin );
		}
	}
	if ( $planned ) {
		$blueprint['plugins'] = array_values( $blueprint['plugins'] );
	}
	if ( isset( $blueprint['activeTheme'] ) ) {
		$blueprint['activeTheme'] = $checked[ $blueprint['activeTheme'] ] ?? $blueprint['activeTheme'];
	}
	// The runner looks for "./" next to the file that holds the blueprint.
	file_put_contents( "$work/blueprint/blueprint.json", json_encode( $blueprint, JSON_THROW_ON_ERROR ) );

	report( 20, 'Applying the blueprint' );
	require 'phar://' . __DIR__ . '/blueprints.phar/vendor/autoload.php';
	$progress = new ProgressObserver(
		function ( $percent, $caption ) {
			report( 20 + $percent * 0.7, trim( (string) $caption ) );
		}
	);
	$runner = ( new RunnerConfiguration() )
		->set_blueprint( new AbsoluteLocalPath( "$work/blueprint/blueprint.json" ) )
		->set_execution_mode( Runner::EXECUTION_MODE_APPLY_TO_EXISTING_SITE )
		->set_target_site_root( $site )
		->set_target_site_url( $setup['site_url'] )
		->set_database_engine( $database['type'] )
		->set_wp_cli_reference( DataReference::create( config()['wp_cli'] ) )
		->set_progress_observer( $progress );
	if ( 'mysql' === $database['type'] ) {
		$address = Database::address( $database );
		$runner->set_database_credentials(
			array(
				// The runner puts this into the address for PDO, which takes a socket that way.
				'host'         => $address['socket'] ? "localhost;unix_socket=$address[socket]" : trim( $address['host'], '[]' ),
				'port'         => $address['port'] ?: 3306,
				'username'     => $database['user'],
				'password'     => $database['password'],
				'databaseName' => $database['name'],
			)
		);
	}
	// The runner of php-toolkit 0.10.2 calls this old function, which lean core has only with lean-old-names.
	$helper = "$site/wp-content/mu-plugins/lean-setup-runner.php";
	file_put_contents( $helper, "<?php\nfunction set_current_user( \$user ) {\n\treturn wp_set_current_user( \$user );\n}\n" );
	( new Runner( $runner ) )->run();
	unlink( $helper );

	report( 92, 'Checking the site' );
	in_wordpress( 'finish.php', $site, array( 'root' => dirname( __DIR__ ), 'theme' => '' !== $setup['choices']['theme'], 'plugins' => $planned, 'content' => $content ) );

	report( 97, 'Putting the site in place' );
	move_into_place(
		$site,
		dirname( __DIR__ ),
		function () use ( $state ) {
			$state->update(
				function ( $setup ) {
					$setup['phase']          = 'done';
					$setup['run']['percent'] = 100;
					$setup['run']['step']    = 'Installed';
					$setup['run']['log'][]   = 'Installed';
					return $setup;
				}
			);
		}
	);
} catch ( \Throwable $error ) {
	$reasons = array();
	for ( $cause = $error; $cause; $cause = $cause->getPrevious() ) {
		// A failed script reports its command first and the cause last. PHP names the cause in its "Fatal error" line.
		$message   = str_replace( $work . '/', '', $cause->getMessage() );
		$message   = preg_match( '/PHP Fatal error:\s*(.+?)(?=\s*(?:Stack trace:|$))/s', $message, $match ) ? $match[1] : $message;
		$reasons[] = mb_substr( trim( $message ), 0, 800 );
	}
	$tools->fail( implode( ' ', array_unique( $reasons ) ) );
} finally {
	remove( $work );
}
