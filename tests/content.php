<?php
/**
 * Checks content and permissions inside WordPress, so that no web API is needed.
 *
 * Usage: php tests/content.php <site-dir>
 */

$_SERVER['HTTP_HOST'] = parse_url( getenv( 'LEAN_URL' ), PHP_URL_HOST );
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/post.php';

$failures = 0;

function check( string $what, bool $passed ): void {
	global $failures;
	echo $passed ? '  ok    ' : '  FAIL  ', $what, "\n";
	$failures += $passed ? 0 : 1;
}

/**
 * Finds the IDs of books.
 */
function find_books( array $query ): array {
	return get_posts( $query + array( 'post_type' => 'book', 'fields' => 'ids', 'suppress_filters' => false ) );
}

$admin  = get_user_by( 'login', 'admin' )->ID;
$author = get_user_by( 'login', 'author' )->ID;
$run    = uniqid();

echo "Content\n";
wp_set_current_user( $admin );
$genre = wp_insert_term( "Genre $run", 'genre' );
check( 'create a term', ! is_wp_error( $genre ) );

$book = wp_insert_post(
	array(
		'post_type'    => 'book',
		'post_title'   => "Zebra $run",
		'post_content' => '<!-- wp:paragraph --><p>Hello <a href="https://example.org/page">link</a></p><!-- /wp:paragraph -->',
		'post_status'  => 'publish',
		'meta_input'   => array( 'isbn' => '123' ),
	)
);
wp_set_object_terms( $book, $genre['term_id'], 'genre' );
check( 'create an item with a custom field', $book > 0 && '123' === get_post_meta( $book, 'isbn', true ) );

wp_update_post( array( 'ID' => $book, 'post_title' => "Yak $run" ) );
check( 'edit it', "Yak $run" === get_post( $book )->post_title );
check( 'find it by search', array( $book ) === find_books( array( 's' => "Yak $run" ) ) );
check(
	'find it by term',
	array( $book ) === find_books( array( 'tax_query' => array( array( 'taxonomy' => 'genre', 'terms' => $genre['term_id'] ) ) ) )
);
check( 'render its blocks', str_contains( apply_filters( 'the_content', get_post( $book )->post_content ), 'Hello <a' ) );

$hidden = '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} --><p>Secret</p><!-- /wp:paragraph -->';
check( 'a hidden block stays hidden', ! str_contains( do_blocks( $hidden ), 'Secret' ) );
check( 'read the styles of the theme', is_string( wp_get_global_stylesheet() ) );

$file = wp_tempnam( 'pixel.png' );
file_put_contents( $file, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
$image = media_handle_sideload( array( 'name' => 'pixel.png', 'tmp_name' => $file ) );
check( 'add an image', ! is_wp_error( $image ) && wp_attachment_is_image( $image ) );

// Publishing schedules these. They have to finish whether or not XML-RPC is there.
pingback( '', $book );
do_enclose( null, $book );
weblog_ping( 'http://example.org/ping' );
check( 'send notifications about it', true );

echo "Permissions\n";
$draft = wp_insert_post( array( 'post_type' => 'book', 'post_title' => "Draft $run", 'post_status' => 'draft', 'post_author' => $admin ) );
check( 'an administrator can edit and delete', current_user_can( 'edit_post', $book ) && current_user_can( 'delete_post', $book ) );

wp_set_current_user( $author );
check( 'an author can write', current_user_can( 'edit_posts' ) );
$styles = array( 'isGlobalStylesUserThemeJSON' => true, 'version' => 3, 'styles' => array( 'css' => 'body{color:red}', 'color' => array( 'text' => 'expression(evil)', 'background' => '#fff' ) ) );
$saved  = wp_unslash( apply_filters( 'content_save_pre', wp_slash( wp_json_encode( $styles ) ) ) );
check( 'styles from an author are cleaned', str_contains( $saved, '#fff' ) && ! str_contains( $saved, 'evil' ) && ! str_contains( $saved, 'red' ) );
check( 'an author cannot edit the work of others', ! current_user_can( 'edit_post', $book ) );

wp_set_current_user( 0 );
check( 'a visitor cannot create', ! current_user_can( 'edit_posts' ) );
check( 'a visitor cannot read a draft', ! current_user_can( 'read_post', $draft ) && array() === find_books( array( 's' => "Draft $run" ) ) );

wp_set_current_user( $admin );
check( 'delete it', (bool) wp_delete_post( $book, true ) && null === get_post( $book ) );

echo "Extension points\n";
check( 'list plugins', array_key_exists( 'sqlite-database-integration/load.php', get_plugins() ) );
$ability = wp_get_ability( 'core/get-site-info' );
check( 'run an ability', $ability && ! is_wp_error( $ability->execute() ) );

echo "Parts\n";
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
$orphans = array();
foreach ( $GLOBALS['wp_filter'] as $hook => $callbacks ) {
	// Only the admin runs these, and it loads their code first.
	if ( str_starts_with( $hook, 'wp_ajax_' ) ) {
		continue;
	}
	foreach ( $callbacks->callbacks as $entries ) {
		foreach ( $entries as $entry ) {
			if ( ! is_callable( $entry['function'], false, $name ) ) {
				$orphans[] = "$hook: $name";
			}
		}
	}
}
check( 'no hook calls missing code' . ( $orphans ? ' (' . implode( ', ', $orphans ) . ')' : '' ), ! $orphans );
check( 'pretty permalinks were detected', '' !== get_option( 'permalink_structure' ) );
check( 'REST API ' . ( is_dir( ABSPATH . 'wp-includes/rest-api/endpoints' ) ? 'is loaded' : 'is gone' ), is_dir( ABSPATH . 'wp-includes/rest-api/endpoints' ) === class_exists( 'WP_REST_Server' ) );

exit( $failures ? 1 : 0 );
