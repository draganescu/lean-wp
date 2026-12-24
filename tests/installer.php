<?php
/**
 * Installs a site the way a person and an agent do: the person over the setup screen's API, the agent over MCP.
 * Usage: php tests/installer.php <release-dir> [mysql://user:password@host:port/database]
 *
 * With the second argument, the site uses that database, which has to be empty and on this machine. The check empties it.
 * The folder holds the assets of one release. A file in it with the same name as another download of
 * the installer, such as wp-cli.phar, replaces that download, so that the check can run offline.
 */

$release = realpath( $argv[1] ?? '' ) ?: exit( "Usage: php tests/installer.php <release-dir> [mysql://user:password@host:port/database]\n" );
$mysql   = isset( $argv[2] ) ? array_map( 'rawurldecode', array_map( 'strval', parse_url( $argv[2] ) ) ) : array();
$work    = sys_get_temp_dir() . '/lean-installer-' . bin2hex( random_bytes( 6 ) );
$ports   = array( (int) ( getenv( 'PORT' ) ?: 8098 ), (int) ( getenv( 'PORT' ) ?: 8098 ) + 1 );
$site    = "$work/site";
$url     = "http://127.0.0.1:$ports[0]/";
$failed  = 0;
$servers = array();

register_shutdown_function(
	function () use ( &$servers, $work ) {
		array_map( 'proc_terminate', $servers );
		exec( 'rm -rf ' . escapeshellarg( $work ) );
	}
);

function check( string $what, bool $passed, mixed $seen = null ): void {
	global $failed;
	echo $passed ? '  ok    ' : '  FAIL  ', $what, "\n";
	if ( ! $passed ) {
		++$failed;
		echo '        ', substr( json_encode( $seen, JSON_UNESCAPED_SLASHES ), 0, 1500 ), "\n";
	}
}

function serve( string $dir, int $port, string $log ): void {
	global $servers;
	$servers[] = proc_open( array( PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $dir ), array( 1 => array( 'file', $log, 'a' ), 2 => array( 'file', $log, 'a' ) ), $pipes, null, array( 'PHP_CLI_SERVER_WORKERS' => '4', 'WP_ENVIRONMENT_TYPE' => 'local' ) + getenv() );
	for ( $i = 0; $i < 50 && ! @fsockopen( '127.0.0.1', $port ); $i++ ) {
		usleep( 100000 );
	}
}

/** @return array{0: int, 1: mixed, 2: string, 3: string} The status, the decoded body, the raw body and the MCP session. */
function request( string $url, ?array $body = null, array $headers = array(), string $cookies = '' ): array {
	$curl = curl_init( $url );
	curl_setopt_array( $curl, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => array_merge( array( 'Content-Type: application/json' ), $headers ) ) );
	if ( null !== $body ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, json_encode( $body ?: new stdClass() ) );
	}
	if ( $cookies ) {
		curl_setopt_array( $curl, array( CURLOPT_COOKIEFILE => $cookies, CURLOPT_COOKIEJAR => $cookies ) );
	}
	$session = '';
	curl_setopt(
		$curl,
		CURLOPT_HEADERFUNCTION,
		function ( $curl, $line ) use ( &$session ) {
			$session = preg_match( '/^mcp-session-id: *(\S+)/i', $line, $match ) ? $match[1] : $session;
			return strlen( $line );
		}
	);
	$raw = (string) curl_exec( $curl );
	return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), json_decode( $raw, true ), $raw, $session );
}

function owner( string $action, array $data = array(), string $browser = 'owner' ): array {
	global $url, $work;
	return request( "$url?setup-api=$action", $data, array( 'X-Lean-Setup: 1' ), "$work/$browser.cookies" );
}

function agent( string $tool, array $arguments = array() ): array {
	global $mcp;
	$answer = request( $mcp, array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => array( 'name' => $tool, 'arguments' => $arguments ?: new stdClass() ) ) );
	return $answer[1]['result']['structuredContent'] ?? array( 'error' => $answer[2] );
}

/** Runs an ability on the finished site the way an agent does. */
function ability( string $name, array $input ): array {
	global $claim, $auth, $session;
	$call   = array( 'name' => 'mcp-adapter-execute-ability', 'arguments' => array( 'ability_name' => $name, 'parameters' => $input ) );
	$answer = request( $claim[1]['agent']['url'], array( 'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => $call ), array( ...$auth, "Mcp-Session-Id: $session" ) );
	return json_decode( $answer[1]['result']['content'][0]['text'] ?? '', true ) ?? array( 'error' => $answer[2] );
}

/** The tables in the MySQL database that start with the prefix of the site. */
function tables(): array {
	global $mysql;
	static $server;
	$server ??= new mysqli( $mysql['host'], $mysql['user'], $mysql['pass'], ltrim( $mysql['path'], '/' ), (int) $mysql['port'] );
	return array_column( $server->query( "SHOW TABLES LIKE 'site\\_%'" )->fetch_all(), 0 );
}

function finished(): array {
	for ( $i = 0; $i < 180; $i++ ) {
		$status = agent( 'setup_status' );
		if ( 'running' !== ( $status['phase'] ?? '' ) ) {
			break;
		}
		sleep( 1 );
	}
	return $status;
}

mkdir( $site, 0755, true );
$zip = new ZipArchive();
$zip->open( "$release/lean-installer.zip" ) === true && $zip->extractTo( $site ) || exit( "There is no lean-installer.zip in $release.\n" );

$local  = "http://127.0.0.1:$ports[1]";
$config = preg_replace_callback(
	"~'(https://[^']+)'~",
	fn( $match ) => is_file( "$release/" . basename( $match[1] ) ) ? "'$local/" . basename( $match[1] ) . "'" : $match[0],
	str_replace(
		array( 'https://github.com/draganescu/lean-wp/releases/latest/download', 'https://raw.githubusercontent.com/draganescu/lean-wp/main/' ),
		array( $local, 'file://' . dirname( __DIR__ ) . '/' ),
		file_get_contents( "$site/lean-setup/config.php" )
	)
);
file_put_contents( "$site/lean-setup/config.php", $config );
serve( $site, $ports[0], "$work/site.log" );
serve( $release, $ports[1], "$work/release.log" );

echo "== Before the installation\n";
$started = owner( 'start', array( 'url' => $url, 'address' => $url, 'site_url' => $url ) );
check( 'the first browser starts the setup', 200 === $started[0], $started );
check( 'another browser cannot join', 403 === owner( 'state', array(), 'stranger' )[0] );
$mcp = owner( 'state' )[1]['mcp_url'];

$list = array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list' );
check( 'an agent sees the tools', 6 === count( request( $mcp, $list )[1]['result']['tools'] ?? array() ) );
check( 'a wrong key does not work', 404 === request( "$url?setup-mcp=wrong", $list )[0] );
check( 'another web page cannot call it', 403 === request( $mcp, $list, array( 'Origin: https://example.com' ) )[0] );

$modern = $list + array( 'params' => array( '_meta' => array( 'io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new stdClass() ) ) );
check( 'MCP 2026-07-28 works', 'complete' === ( request( $mcp, $modern, array( 'MCP-Protocol-Version: 2026-07-28', 'Mcp-Method: tools/list' ) )[1]['result']['resultType'] ?? '' ) );

check( 'an agent cannot set the site address', isset( agent( 'blueprint_update', array( 'options' => array( 'siteurl' => 'http://example.com' ) ) )['error'] ) );
check( 'an agent cannot switch on agent access', isset( agent( 'blueprint_update', array( 'add_plugins' => array( 'wordpress.org:mcp-adapter' ) ) )['error'] ) );
$repository = 'https://github.com/example/plugin';
agent( 'blueprint_update', array( 'add_plugins' => array( $repository ) ) );
check( 'code from GitHub waits for the owner', isset( agent( 'blueprint_run' )['error'] ) );
owner( 'approve', array( 'name' => $repository, 'on' => true ) );
check( 'the owner approves it', array() === agent( 'blueprint_get' )['waiting_for_owner'] );
owner( 'update', array( 'remove_plugins' => array( $repository ) ) );
$back = agent( 'blueprint_update', array( 'add_plugins' => array( $repository ) ) );
check( 'code that was taken out needs a new approval', array( $repository ) === $back['waiting_for_owner'], $back );
agent( 'blueprint_update', array( 'remove_plugins' => array( $repository ) ) );

$admin = agent( 'blueprint_update', array( 'add_plugins' => array( 'https://github.com/draganescu/wordpress-for-writers' ) ) );
$names = array_column( $admin['plugins'] ?? array(), 'name' );
check( 'another admin brings the parts that it needs', in_array( 'wordpress-for-writers', $names, true ) && in_array( 'lean-local-sign-in', $names, true ) && ! in_array( 'lean-classic-admin', $names, true ), $admin );
check( 'and waits for the owner', array( 'wordpress-for-writers' ) === ( $admin['waiting_for_owner'] ?? null ), $admin );
agent( 'blueprint_update', array( 'remove_plugins' => array( 'wordpress-for-writers' ) ) );
$choices = array_column( agent( 'catalog_search' )['choices'] ?? array(), null, 'name' );
check( 'an agent finds the choices of the catalog', ! array_diff( array( 'lean-classic-admin', 'wordpress-for-writers', 'agent' ), array_keys( $choices ) ), $choices );
check( 'only the owner can choose an agent as the admin', true === ( $choices['agent']['owner_only'] ?? null ) && isset( agent( 'blueprint_update', array( 'add_plugins' => array( 'agent' ) ) )['error'] ), $choices );

check( 'a plan without an admin has a warning', '' !== ( agent( 'blueprint_get' )['warning'] ?? '' ) );
$normal = agent( 'blueprint_update', array( 'add_plugins' => array( 'todays-wordpress' ) ) );
check( 'one choice gives a normal WordPress', '' === ( $normal['warning'] ?? null ) && isset( $normal['blueprint']['activeTheme'] ) && in_array( 'lean-xml-rpc', array_column( $normal['plugins'], 'name' ), true ), $normal );
agent( 'blueprint_update', array( 'theme' => '', 'remove_plugins' => array( 'todays-wordpress' ) ) );

$both = agent( 'blueprint_update', array( 'add_plugins' => array( 'local-sign-in', 'wordpress-com' ) ) );
check( 'local sign-in keeps passwords next to WordPress.com', str_contains( json_encode( $both['blueprint'] ?? null ), 'lean_password_sign_in' ), $both );
$only = agent( 'blueprint_update', array( 'remove_plugins' => array( 'local-sign-in' ) ) );
check( 'WordPress.com alone does not', isset( $only['blueprint'] ) && ! str_contains( json_encode( $only['blueprint'] ), 'lean_password_sign_in' ), $only );
agent( 'blueprint_update', array( 'remove_plugins' => array( 'wordpress-com' ) ) );

echo "== The database\n";
$remote = array( 'type' => 'mysql', 'host' => '192.0.2.1', 'name' => 'a', 'user' => 'b', 'password' => 'c' );
check( 'an agent cannot choose a database on another machine', str_contains( agent( 'database_set', $remote )['error'] ?? '', 'another machine' ) );
check( 'the site uses SQLite until somebody chooses', 'sqlite' === ( agent( 'setup_status' )['server']['database']['type'] ?? '' ) );
if ( $mysql ) {
	$database = array( 'type' => 'mysql', 'host' => "$mysql[host]:$mysql[port]", 'name' => ltrim( $mysql['path'], '/' ), 'user' => $mysql['user'], 'password' => $mysql['pass'], 'prefix' => 'site_' );
	$wrong    = agent( 'database_set', array( 'password' => 'wrong-password' ) + $database );
	check( 'a wrong password is reported and not repeated', str_contains( $wrong['error'] ?? '', 'Access denied' ) && ! str_contains( $wrong['error'], 'wrong-password' ), $wrong );
	$server = new mysqli( $mysql['host'], $mysql['user'], $mysql['pass'], $database['name'], (int) $mysql['port'] );
	$server->query( 'CREATE TABLE site_posts (id INT)' );
	$server->query( 'CREATE TABLE sitex (id INT)' );
	check( 'tables of another site are safe', str_contains( agent( 'database_set', $database )['error'] ?? '', 'already has tables' ) );
	$server->query( 'DROP TABLE site_posts' );
	$set = agent( 'database_set', $database );
	check( 'the agent chooses the database', 'mysql' === ( $set['server']['database']['type'] ?? '' ), $set );
	$seen = json_encode( array( $set, agent( 'setup_status' ), agent( 'blueprint_get' ), owner( 'state' )[1] ) );
	check( 'nobody sees the password', ! str_contains( $seen, trim( json_encode( $mysql['pass'] ), '"' ) ) );
	agent( 'blueprint_update', array( 'add_plugins' => array( 'wordpress.org:classic-editor' ) ) );
}

echo "== A run that fails\n";
// With MySQL it fails after WordPress made its tables.
$broken = preg_replace( $mysql ? "~('directory' *=> *')[^']+~" : "~('sqlite' *=> *')[^']+~", "\\1$local/missing.zip", $config );
file_put_contents( "$site/lean-setup/config.php", $broken );
$run = agent( 'blueprint_run' );
$end = isset( $run['error'] ) ? $run : finished();
check( 'a missing download is reported', isset( $end['last_run']['error'] ), $end );
check( 'nothing is left behind', array( 'index.php', 'lean-setup' ) === array_values( array_diff( scandir( $site ), array( '.', '..' ) ) ) );
$mysql && check( 'no table is left behind', array() === tables(), tables() );
file_put_contents( "$site/lean-setup/config.php", $config );

echo "== A run that is killed\n";
agent( 'blueprint_run' );
for ( $i = 0; $i < 600 && ! ( $mysql ? tables() : glob( "$site/lean-setup/build-*" ) ); $i++ ) {
	usleep( 50000 );
}
exec( 'pkill -KILL -f ' . escapeshellarg( "$site/lean-setup/run.php" ) );
check( 'setup notices it', 'The run stopped without finishing.' === ( finished()['last_run']['error'] ?? '' ) );
$mysql && check( 'nobody sees the password of the run', ! str_contains( json_encode( array( agent( 'setup_status' ), owner( 'state' )[1] ) ), trim( json_encode( $mysql['pass'] ), '"' ) ) );
$mysql && check( 'and removes its tables', array() === tables(), tables() );
agent( 'blueprint_update', array( 'remove_plugins' => array( 'wordpress.org:classic-editor' ) ) );

echo "== The installation\n";
$plan = agent( 'blueprint_update', array( 'title' => 'Ceramics & "Co"', 'theme' => 'twentytwentyfive', 'add_plugins' => array( 'lean-classic-admin' ) ) );
check( 'the plan is a blueprint', 2 === ( $plan['blueprint']['version'] ?? 0 ), $plan );
agent( 'blueprint_update', array( 'add_plugins' => array( 'wordpress-com' ) ) );
$plan = owner( 'update', array( 'add_plugins' => array( 'agent' ) ) );
check( 'the owner adds an agent as another admin', true === ( $plan[1]['agent_access'] ?? null ) && in_array( 'wordpress.org:ai', array_column( $plan[1]['plugins'], 'name' ), true ), $plan );
$repositories = array( 'https://github.com/WordPress/classic-editor', 'https://github.com/WordPress/classic-widgets' );
agent( 'blueprint_update', array( 'add_plugins' => $repositories ) );
foreach ( $repositories as $name ) {
	owner( 'approve', array( 'name' => $name, 'on' => true ) );
}
$run = agent( 'blueprint_run' );
$end = isset( $run['error'] ) ? $run : finished();
check( 'the agent installs the site', 'done' === ( $end['phase'] ?? '' ), $end );
check( 'each repository has its own folder', is_dir( "$site/wp-content/plugins/classic-editor" ) && is_dir( "$site/wp-content/plugins/classic-widgets" ) );
if ( $mysql ) {
	check( 'the site is in the database', in_array( 'site_posts', tables(), true ) && ! file_exists( "$site/wp-content/db.php" ), tables() );
	check( 'other tables are still there', 1 === $server->query( "SHOW TABLES LIKE 'sitex'" )->num_rows );
}
check( 'the front page shows', 200 === request( $url )[0] );
check( 'the browser can find out which addresses work', 204 === request( "{$url}lean-setup-check" )[0] );

$claim = owner( 'claim', array( 'email' => 'owner@example.com', 'username' => 'owner', 'password' => 'a long test password', 'well_known' => true ) );
check( 'the owner claims the site', 200 === $claim[0], $claim );
check( 'an agent needs no password with OAuth', true === ( $claim[1]['agent']['oauth'] ?? null ) && '' === $claim[1]['agent']['password'], $claim );
check( 'connecting WordPress.com ends password sign-in', str_contains( $claim[1]['next'][0]['text'] ?? '', 'nobody can sign in here with a password' ), $claim );
check( 'the next step is to connect WordPress.com', str_contains( $claim[1]['next'][0]['url'] ?? '', 'lean_wpcom_account' ) && 302 === request( $claim[1]['next'][0]['url'] )[0], $claim );
check( 'setup has removed itself', ! file_exists( "$site/lean-setup" ) );
check( 'the setup address is dead', null === request( $mcp, $list )[1] );
check( 'the MCP address asks an agent to sign in', 401 === request( $claim[1]['agent']['url'] ?? $url, $list )[0] );
// tests/mcp-adapter.php signs in over OAuth. A password is enough to see what an agent can do here.
$password = shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'require $argv[1]; echo WP_Application_Passwords::create_new_application_password( get_user_by( "login", "owner" )->ID, array( "name" => "check" ) )[0];' ) . ' ' . escapeshellarg( "$site/wp-load.php" ) );
$auth = array( 'Authorization: Basic ' . base64_encode( "owner:$password" ), 'Accept: application/json, text/event-stream' );
$hello = request( $claim[1]['agent']['url'] ?? $url, array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'check', 'version' => '1' ) ) ), $auth );
check( 'an agent connects to the finished site', isset( $hello[1]['result']['serverInfo'] ), $hello );
$session = $hello[3];
$post = ability( 'core-experimental/content-create', array( 'type' => 'post', 'title.raw' => 'By an agent', 'status' => 'publish' ) );
check( 'the agent publishes a post', true === ( $post['success'] ?? null ), $post );
$settings = ability( 'core-experimental/settings-update', array( 'description' => 'Set by an agent' ) );
check( 'the agent changes a setting', true === ( $settings['success'] ?? null ), $settings );
check( 'no PHP warnings', ! preg_match( '/PHP (Warning|Fatal|Notice|Deprecated).*/', file_get_contents( "$work/site.log" ), $match ), $match ?? null );

if ( $mysql ) {
	$server->query( 'DROP TABLE sitex, ' . implode( ', ', tables() ) );
}

exit( $failed ? 1 : 0 );
