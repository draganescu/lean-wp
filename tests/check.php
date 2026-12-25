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

/**
 * Says whether a part is there.
 */
function has( string $part ): bool {
	global $site;
	clearstatcache();
	return (bool) filesize( "$site/wp-includes/lean/parts/$part.txt" );
}

/**
 * Lists the scripts, styles and images of this site that a page asks for and does not get.
 */
function missing_assets( string $html ): array {
	global $url;
	static $status = array();
	preg_match_all( '#(?:src|href)=["\'](' . preg_quote( $url, '#' ) . '/[^"\']+\.(?:js|css|png|svg|gif)[^"\']*)#', $html, $matches );
	$missing = array();
	foreach ( array_unique( $matches[1] ) as $asset ) {
		$status[ $asset ] ??= request( 'GET', html_entity_decode( $asset ) )['status'];
		if ( 200 !== $status[ $asset ] ) {
			$missing[] = $asset;
		}
	}
	return $missing;
}

/**
 * Checks that a page is complete, shows a text and gets all of its files.
 */
function check_page( string $what, array $response, string $text ): void {
	$missing = missing_assets( $response['body'] );
	check(
		$what . ( $missing ? ' (missing ' . implode( ', ', $missing ) . ')' : '' ),
		200 === $response['status'] && ! $missing && str_contains( $response['body'], $text ) && str_contains( $response['body'], '</html>' ),
		$response
	);
}

$form = array( 'Content-Type: application/x-www-form-urlencoded' );

echo "Front\n";
if ( array( 'checks' ) === array_map( 'basename', glob( "$site/wp-content/themes/*", GLOB_ONLYDIR ) ) ) {
	$response = request( 'GET', "$url/" );
	check( 'without a theme, the site says that it has no pages', 404 === $response['status'] && str_contains( $response['body'], 'no public pages' ), $response );
}

// The post that every new site starts with, in the small theme of these checks.
$response = request( 'GET', "$url/?p=1" );
preg_match( '/^Location: (.+)$/mi', implode( "\n", $response['headers'] ), $location );
$post     = trim( $location[1] ?? "$url/?p=1" );
$front    = request( 'GET', "$post?lean_theme=checks" );
$headers  = implode( "\n", $front['headers'] );
check_page( 'open a post', $front, 'Welcome to WordPress' );
check( has( 'comment-form' ) ? 'it has a comment form' : 'it has no comment form', has( 'comment-form' ) === str_contains( $front['body'], 'wp-comments-post.php' ), $front );
check( has( 'rest-api' ) ? 'it points to the REST API' : 'it does not point to a REST API', has( 'rest-api' ) === str_contains( $headers, 'api.w.org' ), $front );
check( has( 'xml-rpc' ) ? 'it points to XML-RPC' : 'it does not point to XML-RPC', has( 'xml-rpc' ) === str_contains( $headers, 'X-Pingback' ), $front );

$response = request( 'GET', "$url/?feed=rss2" );
check( 'open the feed', 200 === $response['status'] && str_contains( $response['body'], 'Hello world!' ), $response );
if ( ! has( 'classic-themes' ) ) {
	$response = request( 'GET', "$url/?customize_changeset_uuid=00000000-0000-4000-8000-000000000000" );
	check( 'a Customizer address does no harm', $response['status'] < 500, $response );
}
$response = request( 'GET', "$post?embed=true" );
check( 'open the page that other sites embed', 200 === $response['status'] && str_contains( $response['body'], 'wp-embed' ), $response );
foreach ( array( "$url/?tb=1&p=1", "{$post}trackback/" ) as $trackback ) {
	$response = request( 'GET', $trackback );
	check( 'a trackback address leads to the post', in_array( $response['status'], array( 301, 302 ), true ), $response );
}

$locked   = "$url/?p={$credentials['locked']}&post_type=post";
$response = request( 'GET', "$locked&lean_theme=checks" );
if ( preg_match( '/^Location: (.+)$/mi', implode( "\n", $response['headers'] ), $location ) ) {
	$locked   = trim( $location[1] );
	$response = request( 'GET', $locked );
}
preg_match( '#<form action="([^"]+)" class="post-password-form#', $response['body'], $action );
check( 'a post with a password asks for it', ! empty( $action[1] ) && ! str_contains( $response['body'], 'The secret' ), $response );
$response = request( 'POST', html_entity_decode( $action[1] ?? $url ), http_build_query( array( 'post_password' => 'open', 'redirect_to' => $locked ) ), $form );
preg_match( '/^Set-Cookie: (wp-postpass_[^;]+)/mi', implode( "\n", $response['headers'] ), $cookie );
$response = request( 'GET', $locked, '', array( 'Cookie: ' . ( $cookie[1] ?? '' ) ) );
check( 'the password opens it', str_contains( $response['body'], 'The secret' ), $response );

// This block shows the old comments template, and an author can add it to a post.
$response = request( 'GET', "$url/?feed=rss2&withoutcomments=1&p={$credentials['comments']}" );
check( 'the old comments block does no harm', $response['status'] < 500, $response );

echo "Addresses that plugins use\n";
$response = request( 'POST', "$url/wp-admin/admin-ajax.php?lean_theme=checks", 'action=lean_checks', $form );
check( 'admin-ajax.php runs the action of a plugin', 200 === $response['status'] && 'It answers' === $response['body'], $response );
$response = request( 'POST', "$url/wp-admin/admin-ajax.php", 'action=heartbeat', $form );
check( 'admin-ajax.php knows its own actions only with their part', ( has( 'ajax-actions' ) ? 200 : 400 ) === $response['status'], $response );
$response = request( 'POST', "$url/wp-admin/admin-ajax.php", 'action=add-category', array( ...$form, 'Authorization: Basic ' . base64_encode( "author:{$credentials['author']}" ) ) );
check( 'admin-ajax.php survives an action without code', $response['status'] < 500, $response );
$response = request( 'POST', "$url/wp-admin/admin-ajax.php", 'action=lean_checks_save', array( ...$form, 'Authorization: Basic ' . base64_encode( "author:{$credentials['author']}" ) ) );
check( 'admin-ajax.php runs the action of a plugin for a user', 'It saves' === $response['body'], $response );
$response = request( 'POST', "$url/wp-admin/admin-post.php", 'action=lean_checks', $form );
check( 'admin-post.php runs the action of a plugin', 200 === $response['status'] && str_contains( $response['body'], 'It answers' ), $response );
// WooCommerce adds code to every admin screen, and that code needs the REST API.
if ( has( 'admin-screens' ) && ( has( 'rest-api' ) || ! is_dir( "$site/wp-content/plugins/woocommerce" ) ) ) {
	$response = request( 'GET', "$url/wp-admin/admin-post.php?action=lean_checks_screen" );
	check( 'a plugin builds an admin screen', 200 === $response['status'] && str_contains( $response['body'], 'value="Save"' ) && str_contains( $response['body'], '</html>' ), $response );
}

if ( ! has( 'classic-admin' ) ) {
	echo "Another admin\n";
	$response = request( 'GET', "$url/wp-admin/" );
	check( 'without an admin, wp-admin says so', 404 === $response['status'] && str_contains( $response['body'], 'no admin' ), $response );
	$response = request( 'GET', "$url/wp-admin/?lean_admin=1" );
	check( 'wp-admin leads to the admin of a plugin', 302 === $response['status'] && str_contains( implode( "\n", $response['headers'] ), 'admin-post.php?action=lean_checks' ), $response );
}

echo "Parts with one address\n";
foreach (
	array(
		'comment-form'  => array( 'wp-comments-post.php', 'GET', 405 ),
		'link-export'   => array( 'wp-links-opml.php', 'GET', 200 ),
		'local-sign-in' => array( 'wp-login.php', 'GET', 200 ),
		'post-by-email' => array( 'wp-mail.php', 'GET', 403 ),
		'trackbacks'    => array( 'wp-trackback.php/1', 'GET', 302 ),
		'xml-rpc'       => array( 'xmlrpc.php', 'GET', 405 ),
	) as $part => list( $path, $method, $status )
) {
	$response = request( $method, "$url/$path" );
	$expected = has( $part ) ? $status : 404;
	check( "$path answers with $expected", $expected === $response['status'], $response );
	if ( 'local-sign-in' === $part && has( $part ) ) {
		check_page( 'the sign-in page is complete', $response, 'id="loginform"' );
	}
}

$themes = array();
foreach ( glob( "$site/wp-content/themes/*/style.css" ) as $style ) {
	$theme            = basename( dirname( $style ) );
	if ( 'checks' === $theme ) {
		continue;
	}
	$themes[ $theme ] = is_file( dirname( $style ) . '/templates/index.html' ) ? 'block' : 'classic';
}
if ( $themes ) {
	echo "Themes\n";
}
foreach ( $themes as $theme => $kind ) {
	$response = request( 'GET', "$url/?lean_theme=$theme" );
	if ( 'block' === $kind && ! has( 'block-themes' ) ) {
		check( "$theme (block) needs its plugin", 404 === $response['status'] && str_contains( $response['body'], 'no public pages' ), $response );
		continue;
	}
	$styled   = 'classic' === $kind || str_contains( $response['body'], 'global-styles-inline-css' );
	check_page( "$theme ($kind) shows the front page", $response, 'Hello world!' );
	check( 'with its styles', $styled, $response );
}

if ( has( 'rest-api' ) ) {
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
	$response = request( 'GET', "$url/wp-json/lean-checks/v1/hello" );
	check( 'wp-json answers for a plugin', array( 'hello' => 'world' ) === $response['json'], $response );

	$response = rest( 'GET', '/wp/v2/plugins', 'admin' );
	check( 'list plugins', 200 === $response['status'], $response );

	$response = rest( 'GET', '/wp-abilities/v1/abilities', 'admin' );
	check( 'list abilities', 200 === $response['status'] && ! empty( $response['json'] ), $response );
} else {
	$response = rest( 'GET', '/lean-checks/v1/hello' );
	check( 'nothing answers as a REST API', null === $response['json'], $response );
	$response = request( 'GET', "$url/wp-json/" );
	check( 'wp-json is not found', 404 === $response['status'], $response );
}

if ( has( 'xml-rpc' ) ) {
	$call     = '<?xml version="1.0"?><methodCall><methodName>demo.sayHello</methodName><params/></methodCall>';
	$response = request( 'POST', "$url/xmlrpc.php", $call, array( 'Content-Type: text/xml' ) );
	check( 'XML-RPC answers', str_contains( $response['body'], 'Hello!' ), $response );
}

$cookies = array();
if ( has( 'local-sign-in' ) ) {
	echo "Signed in\n";
	$response = request(
		'POST',
		"$url/wp-login.php",
		http_build_query( array( 'log' => 'admin', 'pwd' => $credentials['password'], 'testcookie' => 1 ) ),
		array( 'Content-Type: application/x-www-form-urlencoded', 'Cookie: wordpress_test_cookie=WP%20Cookie%20check' )
	);
	preg_match_all( '/^Set-Cookie: ([^;]+)/mi', implode( "\n", $response['headers'] ), $cookies );
	check( 'sign in', 302 === $response['status'] && count( $cookies[1] ) > 1, $response );
	$cookies = array( 'Cookie: ' . implode( '; ', $cookies[1] ) );

	$response = request( 'GET', "$url/wp-admin/admin-ajax.php?action=rest-nonce", '', $cookies );
	check( has( 'ajax-actions' ) ? 'admin-ajax.php renews the key of the block editor' : 'admin-ajax.php does not know the block editor', ( has( 'ajax-actions' ) ? 200 : 400 ) === $response['status'], $response );
	$response = request( 'POST', "$url/wp-admin/admin-ajax.php", 'action=query-attachments', array( ...$form, ...$cookies ) );
	check( has( 'ajax-actions' ) ? 'it lists the media library' : 'nor the media library', has( 'ajax-actions' ) === ( true === ( $response['json']['success'] ?? null ) ), $response );
	if ( ! has( 'classic-admin' ) ) {
		$response = request( 'GET', "$url/wp-admin/admin-ajax.php?action=dashboard-widgets&widget=dashboard_primary", '', $cookies );
		check( 'it refuses actions whose code comes with the classic admin', 400 === $response['status'], $response );
	}
}

if ( has( 'classic-admin' ) ) {
	echo "Admin\n";
	$screens = array( 'index.php', 'edit.php', 'post-new.php', 'post.php?post=1&action=edit&lean_classic_editor=1', 'upload.php', 'edit-comments.php', 'themes.php', 'plugins.php', 'users.php', 'options-general.php' );
	$classic = array_search( 'classic', $themes, true ) ?: 'checks';
	array_push( $screens, "widgets.php?lean_theme=$classic", "nav-menus.php?action=edit&menu=0&lean_theme=$classic", "customize.php?lean_theme=$classic" );
	$block = array_search( 'block', $themes, true );
	if ( $block ) {
		$screens[] = "site-editor.php?p=%2F&lean_theme=$block";
	}
	foreach ( $screens as $screen ) {
		$response = request( 'GET', "$url/wp-admin/$screen", '', $cookies );
		check_page( "open $screen", $response, '</html>' );
	}
}

exit( $failures ? 1 : 0 );
