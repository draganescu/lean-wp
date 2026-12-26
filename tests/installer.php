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

/** @return array{0: int, 1: mixed, 2: string, 3: string, 4: string} The status, the decoded body, the raw body, the MCP session and where it redirects. */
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
	return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), json_decode( $raw, true ), $raw, $session, (string) curl_getinfo( $curl, CURLINFO_REDIRECT_URL ) );
}

/** Sends the request that starts a setup for an agent. */
function start_as_agent( string $address, array $headers = array(), string $query = '' ): array {
	global $url;
	return request( "$url?setup-new$query", array( 'url' => $address ), $headers );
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

function setup_state(): array {
	global $site;
	$file = "$site/lean-setup/state.php";
	return is_file( $file ) ? json_decode( substr( file_get_contents( $file ), strlen( "<?php exit; ?>\n" ) ), true ) : array();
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
// Links, so that a check can put an altered file in place of one of them.
mkdir( "$work/release" );
foreach ( glob( "$release/*" ) as $file ) {
	symlink( $file, "$work/release/" . basename( $file ) );
}
serve( "$work/release", $ports[1], "$work/release.log" );

echo "== A setup that an agent starts\n";
$state_file = "$site/lean-setup/state.php";
$visit      = request( $url );
check( 'an agent that opens the address reads how to start', str_contains( $visit[2], "curl -d 'url=$url' '$url?setup-new'" ) && ! str_contains( $visit[2], '<' ), $visit );
$page = request( $url, null, array( 'Accept: text/html' ) );
check( 'a browser gets the page with the same instructions', str_contains( $page[2], 'id="start"' ) && str_contains( $page[2], '?setup-new' ), $page );
check( 'reading an address starts nothing', 405 === request( "$url?setup-new" )[0] && empty( setup_state()['agent_key'] ) );
check( 'another web page cannot start it', 403 === start_as_agent( $url, array( 'Origin: https://example.com' ) )[0] );
check( 'the address has to be the one of this site', 400 === start_as_agent( 'https://example.com/' )[0] );
file_put_contents( "$site/lean-setup/config.php", str_replace( "'setup_key' => ''", "'setup_key' => 'host'", $config ) );
check( 'the key of a host keeps others out', 403 === start_as_agent( $url )[0] && 403 === start_as_agent( $url, array(), '&setup-key=wrong' )[0] );
check( 'the host starts it with the key', 201 === start_as_agent( $url, array(), '&setup-key=host' )[0] );
unlink( $state_file );
file_put_contents( "$site/lean-setup/config.php", $config );

$new = start_as_agent( $url );
check( 'the agent starts it', 201 === $new[0] && isset( $new[1]['site'], $new[1]['tools'], $new[1]['claim'], $new[1]['next'] ), $new );
check( 'nobody else can start it after that', 400 === start_as_agent( $url )[0] && 400 === owner( 'start', array( 'url' => $url ), 'stranger' )[0] );
check( 'a visitor cannot get in', 403 === request( $url )[0] && 403 === owner( 'state', array(), 'stranger' )[0] );
$mcp = $new[1]['tools'];
list( $link, $key ) = explode( '#', $new[1]['claim'] );
check( 'the agent plans the site', 'Mine' === ( agent( 'blueprint_update', array( 'title' => 'Mine' ) )['blueprint']['siteOptions']['blogname'] ?? '' ) );
check( 'the tools do not give away the claim link', ! str_contains( json_encode( array( agent( 'setup_status' ), agent( 'blueprint_get' ) ) ), $key ) );
check( 'opening the claim link does not use it up', str_contains( request( $link )[2], 'id="take"' ) && str_contains( request( $link )[2], 'id="take"' ) );
check( 'a wrong key does not claim', 400 === owner( 'take', array( 'key' => 'wrong' ), 'stranger' )[0] );
check( 'the person gets in with it', 200 === owner( 'take', array( 'key' => $key ), 'person' )[0] && 'Mine' === ( owner( 'state', array(), 'person' )[1]['choices']['title'] ?? '' ) );
check( 'the link works once', 400 === owner( 'take', array( 'key' => $key ), 'stranger' )[0] && str_contains( request( $link )[2], 'already used' ) );
check( 'the agent can still plan', ! isset( agent( 'blueprint_get' )['error'] ) );
unlink( $state_file );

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

foreach ( array(
	'another type'        => array( 'type' => 'attachment', 'title' => 'A', 'content' => '' ),
	'another status'      => array( 'type' => 'page', 'title' => 'A', 'content' => '', 'status' => 'private' ),
	'an unknown field'    => array( 'type' => 'page', 'title' => 'A', 'content' => '', 'ID' => 1 ),
	'no title'            => array( 'type' => 'page', 'title' => ' ', 'content' => '' ),
	'too much text'       => array( 'type' => 'page', 'title' => 'A', 'content' => str_repeat( 'a', 100001 ) ),
) as $what => $item ) {
	check( "a page with $what is refused", isset( agent( 'blueprint_update', array( 'content' => array( $item ) ) )['error'] ) );
}
check( 'and changes nothing', ! isset( agent( 'blueprint_get' )['blueprint']['content'] ) );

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

echo "== A download that was altered\n";
agent( 'blueprint_update', array( 'theme' => 'twentytwentyfive' ) );
foreach ( array( 'lean-core.zip', 'lean-github-plugins.zip', 'twentytwentyfive.zip' ) as $file ) {
	unlink( "$work/release/$file" );
	copy( "$release/$file", "$work/release/$file" );
	$zip->open( "$work/release/$file" );
	$zip->addFromString( strtok( $zip->getNameIndex( 0 ), '/' ) . '/altered.php', '<?php' );
	$zip->close();
	$run = agent( 'blueprint_run' );
	$end = isset( $run['error'] ) ? $run : finished();
	check( "an altered $file is refused", str_contains( $end['last_run']['error'] ?? '', "$file does not match the checksum" ), $end );
	check( 'nothing is installed', array( 'index.php', 'lean-setup' ) === array_values( array_diff( scandir( $site ), array( '.', '..' ) ) ) );
	unlink( "$work/release/$file" );
	symlink( "$release/$file", "$work/release/$file" );
	if ( 'done' === ( $end['phase'] ?? '' ) ) {
		exit( 1 );
	}
}
agent( 'blueprint_update', array( 'theme' => '' ) );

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
$pages = agent(
	'blueprint_update',
	array(
		'content' => array(
			array( 'type' => 'page', 'title' => 'About "the" C:\\studio', 'content' => '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">Pots &amp; cups</p><!-- /wp:paragraph --><script>alert(1)</script><p onclick="alert(2)">Hi</p>' ),
			array( 'type' => 'post', 'title' => 'First firing', 'content' => '<p>Glaze</p>' ),
			array( 'type' => 'post', 'title' => 'Not yet', 'content' => '<p>Kiln</p>', 'status' => 'draft' ),
		),
	)
);
check( 'the first pages are in the blueprint', 'First firing' === ( $pages['blueprint']['content'][0]['source'][1]['post_title'] ?? '' ), $pages );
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

check( 'a claim link still opens setup, not the site', str_contains( request( "$url?setup-claim" )[2], 'already used' ) );
$posts = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'require $argv[1]; echo json_encode( array_map( fn( $p ) => array( $p->post_type, $p->post_title, $p->post_status, $p->post_content ), get_posts( array( "post_type" => array( "page", "post" ), "post_status" => array( "publish", "draft" ), "numberposts" => -1, "orderby" => "ID", "order" => "ASC" ) ) ) );' ) . ' ' . escapeshellarg( "$site/wp-load.php" ) ), true ) ?? array();
$about = array_values( array_filter( $posts, fn( $post ) => str_starts_with( $post[1], 'About' ) ) )[0] ?? array();
check( 'the site has the first pages and posts', array( 'page', 'About "the" C:\\studio', 'publish' ) === array_slice( $about, 0, 3 ) && in_array( array( 'post', 'First firing', 'publish', '<p>Glaze</p>' ), $posts, true ) && in_array( array( 'post', 'Not yet', 'draft', '<p>Kiln</p>' ), $posts, true ), $posts );
check( 'blocks survive and scripts do not', str_contains( $about[3] ?? '', '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">Pots &amp; cups</p>' ) && ! preg_match( '/script|onclick/', $about[3] ?? '' ), $about );
check( 'the samples of WordPress are gone', ! array_intersect( array( 'Hello world!', 'Sample Page' ), array_column( $posts, 1 ) ), $posts );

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
echo "== A sign-in at another service\n";
$site = "$work/other";
$url  = "http://127.0.0.1:" . ( $ports[1] + 1 ) . '/';
mkdir( $site );
$zip->open( "$release/lean-installer.zip" ) === true && $zip->extractTo( $site );
file_put_contents( "$site/lean-setup/config.php", $config );
serve( $site, $ports[1] + 1, "$work/site.log" );
$new = start_as_agent( $url );
$mcp = $new[1]['tools'] ?? '';
owner( 'take', array( 'key' => explode( '#', $new[1]['claim'] ?? '#' )[1] ), 'other' );
agent( 'blueprint_run' );
$end = finished();
check( 'the agent installs a second site', 'done' === ( $end['phase'] ?? '' ), $end );
$ways = owner( 'state', array(), 'other' )[1]['claim'] ?? null;
check( 'without a sign-in plugin the owner uses a password', array( 'password' => true, 'links' => array() ) === $ways, $ways );
// Stands in for a sign-in plugin that is back from its service.
file_put_contents(
	"$site/wp-content/mu-plugins/service.php",
	<<<'PHP'
	<?php
	add_filter( 'lean_setup_claim', fn() => array( 'password' => false, 'links' => array( array( 'label' => 'Continue with Service', 'url' => home_url( '/service?back' ) ) ) ) );
	add_action( 'init', function () {
		if ( isset( $_GET['back'] ) ) {
			$user = apply_filters( 'lean_setup_owner', null, 'Ana Pop' );
			wp_send_json( $user instanceof WP_User ? array( $user->user_login, $user->user_email, $user->roles ) : $user );
		}
	} );
	PHP
);
check( 'a sign-in plugin offers its service instead', 'Continue with Service' === ( owner( 'state', array(), 'other' )[1]['claim']['links'][0]['label'] ?? '' ) );
check( 'setup asks for an email address first', 'null' === request( "{$url}service?back", null, array(), "$work/other.cookies" )[2] && 400 === owner( 'email', array( 'email' => 'no' ), 'other' )[0] );
owner( 'email', array( 'email' => 'ana@example.com' ), 'other' );
check( 'another browser does not become the owner', 'null' === request( "{$url}service?back", null, array(), "$work/stranger.cookies" )[2] );
$back = request( "{$url}service?back", null, array(), "$work/other.cookies" );
check( 'the person becomes the owner without a password', array( 'Ana Pop', 'ana@example.com', array( 'administrator' ) ) === $back[1], $back );
check( 'coming back again makes no second owner', $back[1] === request( "{$url}service?back", null, array(), "$work/other.cookies" )[1] );
check( 'the setup screen knows it', true === ( owner( 'state', array(), 'other' )[1]['signed_in'] ?? null ) );
$claim = owner( 'claim', array(), 'other' );
check( 'setup finishes and removes itself', 200 === $claim[0] && ! file_exists( "$site/lean-setup" ), $claim );
$users = shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'require $argv[1]; echo implode( ",", wp_list_pluck( get_users(), "user_login" ) );' ) . ' ' . escapeshellarg( "$site/wp-load.php" ) );
check( 'the owner is the only user', 'Ana Pop' === $users, $users );

echo "== A claim with WordPress.com\n";
$site = "$work/wpcom";
$url  = "http://127.0.0.1:" . ( $ports[1] + 2 ) . '/';
mkdir( $site );
$zip->open( "$release/lean-installer.zip" ) === true && $zip->extractTo( $site );
file_put_contents( "$site/lean-setup/config.php", $config );
serve( $site, $ports[1] + 2, "$work/site.log" );
$new = start_as_agent( $url );
$mcp = $new[1]['tools'] ?? '';
owner( 'take', array( 'key' => explode( '#', $new[1]['claim'] ?? '#' )[1] ), 'wpcom' );
owner( 'update', array( 'add_plugins' => array( 'local-sign-in', 'wordpress-com', 'agent' ) ), 'wpcom' );
agent( 'blueprint_run' );
$end = finished();
check( 'the agent installs a site with both ways to sign in', 'done' === ( $end['phase'] ?? '' ), $end );
copy( __DIR__ . '/wordpress-com.php', "$site/wp-content/mu-plugins/wordpress-com.php" );
$ways = owner( 'state', array(), 'wpcom' )[1]['claim'] ?? array();
check( 'the owner can use both', true === ( $ways['password'] ?? null ) && 'Continue with WordPress.com' === ( $ways['links'][0]['label'] ?? '' ), $ways );
exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'require $argv[1]; delete_option( "lean_password_sign_in" );' ) . ' ' . escapeshellarg( "$site/wp-load.php" ) );
$ways = owner( 'state', array(), 'wpcom' )[1]['claim'] ?? array();
check( 'without local sign-in, only WordPress.com', false === ( $ways['password'] ?? null ) && 1 === count( $ways['links'] ), $ways );

/** Goes to WordPress.com with the link of the claim page, and comes back with what it says. */
function claim_at_wpcom( string $browser, string $says ): string {
	global $ways, $work;
	parse_str( (string) parse_url( request( $ways['links'][0]['url'], null, array(), "$work/$browser.cookies" )[4], PHP_URL_QUERY ), $there );
	$answer = str_replace( 'CHALLENGE', $there['code_challenge'] ?? '', $says );
	return request( ( $there['redirect_uri'] ?? $ways['links'][0]['url'] ) . "&$answer&state=" . ( $there['state'] ?? '' ), null, array(), "$work/$browser.cookies" )[4];
}
owner( 'email', array( 'email' => 'ana@example.com' ), 'wpcom' );
check( 'another browser cannot claim', "$url?setup-problem" === claim_at_wpcom( 'stranger', 'code=701.CHALLENGE' ) );
check( 'a person who says no goes back to setup', "$url?setup-problem" === claim_at_wpcom( 'wpcom', 'error=access_denied' ) && is_dir( "$site/lean-setup" ) );
$back = claim_at_wpcom( 'wpcom', 'code=702.CHALLENGE' );
check( 'the person claims it with WordPress.com', $url === $back && true === ( owner( 'state', array(), 'wpcom' )[1]['signed_in'] ?? null ), $back );
$claim = owner( 'claim', array( 'well_known' => true ), 'wpcom' );
check( 'setup finishes, with nothing left to connect', 200 === $claim[0] && array() === $claim[1]['next'] && ! file_exists( "$site/lean-setup" ), $claim );
check( 'the agent signs in with OAuth', true === ( $claim[1]['agent']['oauth'] ?? null ) && 'wpcom702' === $claim[1]['agent']['username'], $claim );
$page = request( "{$url}wp-login.php" )[2];
check( 'the site takes no passwords', str_contains( $page, 'Continue with WordPress.com' ) && ! str_contains( $page, 'name="pwd"' ), $page );
check( 'no PHP warnings', ! preg_match( '/PHP (Warning|Fatal|Notice|Deprecated).*/', file_get_contents( "$work/site.log" ), $match ), $match ?? null );

if ( $mysql ) {
	$server->query( 'DROP TABLE sitex, ' . implode( ', ', tables() ) );
}

exit( $failed ? 1 : 0 );
