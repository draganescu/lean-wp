<?php
/**
 * Checks a running site over HTTP: the parts that are there work, and the others leave no trace.
 *
 * Usage: php tests/check.php <url> <credentials.json> <site-dir>
 */

declare( strict_types = 1 );

[ , $url, $credentials_file, $site ] = $argv;

$credentials = json_decode( file_get_contents( $credentials_file ), true, 512, JSON_THROW_ON_ERROR );
$failures    = 0;

function check( string $what, bool $passed, array $response = array() ): void {
	global $failures;
	echo $passed ? '  ok    ' : '  FAIL  ', $what, "\n";
	if ( ! $passed ) {
		++$failures;
		if ( $response ) {
			echo '        ', $response['status'], ' ', substr( $response['body'], 0, 300 ), "\n";
		}
	}
}

/**
 * Sends a request and returns its status, headers, body and decoded JSON.
 */
function request( string $method, string $url, string $body = '', array $headers = array() ): array {
	$context = stream_context_create(
		array(
			'http' => array(
				'method'          => $method,
				'header'          => $headers,
				'content'         => $body,
				'ignore_errors'   => true,
				'follow_location' => 0,
				'timeout'         => 30,
			),
		)
	);
	$result  = file_get_contents( $url, false, $context );
	$headers = $http_response_header ?? array( 'HTTP/1.1 0' );

	return array(
		'status'  => (int) explode( ' ', $headers[0] )[1],
		'headers' => $headers,
		'body'    => (string) $result,
		'json'    => json_decode( (string) $result, true ),
	);
}

/**
 * Calls the REST API, as a named user or as a visitor.
 */
function rest( string $method, string $route, ?string $user = null, ?array $data = null, array $query = array() ): array {
	global $url, $credentials;
	$headers = array( 'Content-Type: application/json' );
	if ( $user ) {
		$headers[] = 'Authorization: Basic ' . base64_encode( "$user:{$credentials[ $user ]}" );
	}
	$query = http_build_query( array( 'rest_route' => $route ) + $query );
	return request( $method, "$url/index.php?$query", null === $data ? '' : json_encode( $data ), $headers );
}

// The post that every new site starts with.
$response = request( 'GET', "$url/?p=1" );
preg_match( '/^Location: (.+)$/mi', implode( "\n", $response['headers'] ), $location );
$front   = request( 'GET', trim( $location[1] ?? "$url/?p=1" ) );
$headers = implode( "\n", $front['headers'] );

echo "Front\n";
check( 'open a post', 200 === $front['status'], $front );

$has_rest    = is_file( "$site/wp-includes/rest-api/class-wp-rest-server.php" );
$has_xml_rpc = is_file( "$site/xmlrpc.php" );
check( $has_rest ? 'it points to the REST API' : 'it does not point to a REST API', $has_rest === str_contains( $headers, 'api.w.org' ), $front );
check( $has_xml_rpc ? 'it points to XML-RPC' : 'it does not point to XML-RPC', $has_xml_rpc === str_contains( $headers, 'X-Pingback' ), $front );

if ( ! is_file( "$site/wp-includes/class-wp-customize-manager.php" ) ) {
	$response = request( 'GET', "$url/?customize_changeset_uuid=00000000-0000-4000-8000-000000000000" );
	check( 'a Customizer address does no harm', $response['status'] < 500, $response );
}
$response = request( 'GET', trim( $location[1] ?? "$url/?p=1" ) . '?embed=true' );
check( 'an embed address does no harm', $response['status'] < 500, $response );

$themes = array();
foreach ( glob( "$site/wp-content/themes/*/style.css" ) as $style ) {
	$theme            = basename( dirname( $style ) );
	$themes[ $theme ] = is_file( dirname( $style ) . '/templates/index.html' ) ? 'block' : 'classic';
}
if ( $themes ) {
	echo "Themes\n";
}
foreach ( $themes as $theme => $kind ) {
	$response = request( 'GET', "$url/?lean_theme=$theme" );
	$styled   = 'classic' === $kind || str_contains( $response['body'], 'global-styles-inline-css' );
	check( "$theme ($kind) shows the front page", 200 === $response['status'] && $styled && str_contains( $response['body'], 'Hello world!' ) && str_contains( $response['body'], '</html>' ), $response );
}

if ( $has_rest ) {
	echo "REST API: content\n";
	$run = uniqid();

	$response = rest( 'POST', '/wp/v2/genre', 'admin', array( 'name' => "Genre $run" ) );
	check( 'create a term', 201 === $response['status'], $response );
	$genre = $response['json']['id'] ?? 0;

	$response = rest(
		'POST',
		'/wp/v2/book',
		'admin',
		array(
			'title'   => "Zebra $run",
			'content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
			'status'  => 'publish',
			'genre'   => array( $genre ),
			'meta'    => array( 'isbn' => '123' ),
		)
	);
	check( 'create an item with a custom field', 201 === $response['status'] && '123' === ( $response['json']['meta']['isbn'] ?? '' ), $response );
	check( 'a plugin hook changes the response', true === ( $response['json']['from_hook'] ?? false ), $response );
	$book = $response['json']['id'] ?? 0;

	$response = rest( 'POST', "/wp/v2/book/$book", 'admin', array( 'title' => "Yak $run" ) );
	check( 'edit it', "Yak $run" === ( $response['json']['title']['raw'] ?? '' ), $response );

	$response = rest( 'GET', '/wp/v2/book', null, null, array( 'search' => "Yak $run" ) );
	check( 'find it by search', array( $book ) === array_column( $response['json'] ?? array(), 'id' ), $response );

	$response = rest( 'GET', '/wp/v2/book', null, null, array( 'genre' => $genre ) );
	check( 'find it by term, with its blocks rendered', str_contains( $response['json'][0]['content']['rendered'] ?? '', 'Hello</p>' ), $response );

	$png      = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
	$response = request(
		'POST',
		"$url/index.php?rest_route=/wp/v2/media",
		$png,
		array(
			'Content-Type: image/png',
			'Content-Disposition: attachment; filename=pixel.png',
			'Authorization: Basic ' . base64_encode( "admin:{$credentials['admin']}" ),
		)
	);
	check( 'upload an image', 201 === $response['status'], $response );

	echo "REST API: permissions\n";
	$response = rest( 'POST', '/wp/v2/book', null, array( 'title' => 'No' ) );
	check( 'a visitor cannot create', 401 === $response['status'], $response );

	$response = rest( 'POST', "/wp/v2/book/$book", 'author', array( 'title' => 'No' ) );
	check( 'an author cannot edit the work of others', 403 === $response['status'], $response );

	$response = rest( 'POST', '/wp/v2/book', 'author', array( 'title' => "Draft $run", 'status' => 'draft' ) );
	check( 'an author can write a draft', 201 === $response['status'], $response );

	$response = rest( 'GET', '/wp/v2/book/' . ( $response['json']['id'] ?? 0 ) );
	check( 'a visitor cannot read a draft', 401 === $response['status'], $response );

	$response = rest( 'DELETE', "/wp/v2/book/$book", 'admin', null, array( 'force' => 'true' ) );
	check( 'an administrator can delete', true === ( $response['json']['deleted'] ?? false ), $response );

	echo "REST API: extension points\n";
	$response = rest( 'GET', '/wp/v2/plugins', 'admin' );
	check( 'list plugins', 200 === $response['status'], $response );

	$response = rest( 'GET', '/wp-abilities/v1/abilities', 'admin' );
	check( 'list abilities', 200 === $response['status'] && ! empty( $response['json'] ), $response );
} else {
	$response = rest( 'GET', '/wp/v2/posts' );
	check( 'nothing answers as a REST API', null === $response['json'], $response );
	$response = request( 'GET', "$url/wp-json/" );
	check( 'wp-json is not found', 404 === $response['status'], $response );
}

if ( $has_xml_rpc ) {
	$call     = '<?xml version="1.0"?><methodCall><methodName>demo.sayHello</methodName><params/></methodCall>';
	$response = request( 'POST', "$url/xmlrpc.php", $call, array( 'Content-Type: text/xml' ) );
	check( 'XML-RPC answers', str_contains( $response['body'], 'Hello!' ), $response );
}

if ( is_file( "$site/wp-login.php" ) && is_file( "$site/wp-admin/index.php" ) ) {
	echo "Admin\n";
	$response = request(
		'POST',
		"$url/wp-login.php",
		http_build_query( array( 'log' => 'admin', 'pwd' => $credentials['password'], 'testcookie' => 1 ) ),
		array( 'Content-Type: application/x-www-form-urlencoded', 'Cookie: wordpress_test_cookie=WP%20Cookie%20check' )
	);
	preg_match_all( '/^Set-Cookie: ([^;]+)/mi', implode( "\n", $response['headers'] ), $cookies );
	check( 'sign in', 302 === $response['status'] && count( $cookies[1] ) > 1, $response );

	$screens = array( 'index.php', 'edit.php', 'post-new.php', 'post.php?post=1&action=edit&lean_classic_editor=1', 'upload.php', 'edit-comments.php', 'themes.php', 'plugins.php', 'users.php', 'options-general.php' );
	$classic = array_search( 'classic', $themes, true );
	if ( $classic ) {
		array_push( $screens, "widgets.php?lean_theme=$classic", "nav-menus.php?lean_theme=$classic", "customize.php?lean_theme=$classic" );
	}
	$block = array_search( 'block', $themes, true );
	if ( $block ) {
		$screens[] = "site-editor.php?p=%2F&lean_theme=$block";
	}
	foreach ( $screens as $screen ) {
		$response = request( 'GET', "$url/wp-admin/$screen", '', array( 'Cookie: ' . implode( '; ', $cookies[1] ) ) );
		check( "open $screen", 200 === $response['status'] && str_contains( $response['body'], '</html>' ), $response );
	}
}

exit( $failures ? 1 : 0 );
