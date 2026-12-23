<?php
/**
 * Checks a running site: content, permissions and extension points, plus the admin if it is there.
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

echo "Content\n";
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

echo "Permissions\n";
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

echo "Extension points\n";
$response = rest( 'GET', '/wp/v2/plugins', 'admin' );
check( 'list plugins', 200 === $response['status'], $response );

$response = rest( 'GET', '/wp-abilities/v1/abilities', 'admin' );
check( 'list abilities', 200 === $response['status'] && ! empty( $response['json'] ), $response );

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

	foreach ( array( 'index.php', 'edit.php', 'post-new.php', 'plugins.php', 'options-general.php' ) as $screen ) {
		$response = request( 'GET', "$url/wp-admin/$screen", '', array( 'Cookie: ' . implode( '; ', $cookies[1] ) ) );
		check( "open $screen", 200 === $response['status'] && str_contains( $response['body'], '</html>' ), $response );
	}
} else {
	echo "No admin\n";
	foreach ( array( 'wp-login.php', 'wp-admin/', 'xmlrpc.php' ) as $path ) {
		check( "$path is gone", ! is_file( "$site/$path" ) && ! is_file( "$site/{$path}index.php" ) );
	}
}

exit( $failures ? 1 : 0 );
