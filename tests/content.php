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
$hidden = '<!-- wp:paragraph {"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}} --><p>Wide</p><!-- /wp:paragraph -->';
check( 'a block that is hidden on phones stays hidden there', str_contains( do_blocks( $hidden ), 'wp-block-hidden-mobile' ) && str_contains( wp_style_engine_get_stylesheet_from_context( 'block-supports' ), 'wp-block-hidden-mobile' ) );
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
// Without the code for styles, nothing can tell the good ones from the bad ones, so none are kept.
check( 'styles from an author are cleaned', lean_has( 'theme-support' ) === str_contains( $saved, '#fff' ) && ! str_contains( $saved, 'evil' ) && ! str_contains( $saved, 'red' ) );
$saved = wp_unslash( apply_filters( 'content_save_pre', wp_slash( '<!-- wp:paragraph {"style":{"css":"color:red"}} --><p>Text</p><!-- /wp:paragraph -->' ) ) );
check( 'CSS from an author is removed from blocks', str_contains( $saved, '<p>Text</p>' ) && ! str_contains( $saved, 'red' ) );
check( 'an author cannot edit the work of others', ! current_user_can( 'edit_post', $book ) );

wp_set_current_user( 0 );
check( 'a visitor cannot create', ! current_user_can( 'edit_posts' ) );
check( 'a visitor cannot read a draft', ! current_user_can( 'read_post', $draft ) && array() === find_books( array( 's' => "Draft $run" ) ) );

wp_set_current_user( $admin );
check( 'delete it', (bool) wp_delete_post( $book, true ) && null === get_post( $book ) );

echo "Extension points\n";
check( 'list plugins', getenv( 'MYSQL_HOST' ) ? is_array( get_plugins() ) : array_key_exists( 'sqlite-database-integration/load.php', get_plugins() ) );
$ability = wp_get_ability( 'core/get-site-info' );
check( 'run an ability', $ability && ! is_wp_error( $ability->execute() ) );

echo "Parts\n";
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/list-table.php';
$orphans = array();
foreach ( $GLOBALS['wp_filter'] as $hook => $callbacks ) {
	// Only the admin runs these, and it loads their code first.
	if ( str_starts_with( $hook, 'wp_ajax_' ) ) {
		continue;
	}
	foreach ( $callbacks->callbacks as $entries ) {
		foreach ( $entries as $entry ) {
			if ( ! is_callable( $entry['function'], false, $name ) && ! ( getenv( 'LEAN_KNOWN' ) && preg_match( '~' . getenv( 'LEAN_KNOWN' ) . '~', $name ) ) ) {
				$orphans[] = "$hook: $name";
			}
		}
	}
}
check( 'no hook calls missing code' . ( $orphans ? ' (' . implode( ', ', $orphans ) . ')' : '' ), ! $orphans );
check( 'pretty permalinks were detected', '' !== get_option( 'permalink_structure' ) );

echo "What plugins expect\n";
$response = rest_do_request( new WP_REST_Request( 'GET', '/lean-checks/v1/hello' ) );
check( 'call its own REST route from PHP', array( 'hello' => 'world' ) === $response->get_data() );
$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
check( 'WordPress routes are there only with their part', ( lean_has( 'rest-api' ) ? 200 : 404 ) === $response->get_status() );
check( 'describe REST arguments', is_array( rest_get_endpoint_args_for_schema( array( 'properties' => array() ) ) ) );

ob_start();
wp_editor( '<b>text</b>', 'lean_field' );
check( 'show an editor', str_contains( ob_get_clean(), 'name="lean_field"' ) );
wp_enqueue_editor();
wp_enqueue_media();
check( 'ask for a table of posts', lean_has( 'classic-admin' ) || false === _get_list_table( 'WP_Posts_List_Table' ) );

$feed = fetch_feed( home_url( '/?feed=rss2' ) );
check( 'read a feed', ! is_wp_error( $feed ) && $feed->get_item_quantity() > 0 );

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
$zip     = wp_tempnam( 'lean-checks.zip' );
$archive = new ZipArchive();
$archive->open( $zip, ZipArchive::OVERWRITE );
$archive->addFromString( 'lean-checks/lean-checks.php', "<?php\n// Plugin Name: Lean checks\n// Version: 1\n" );
$archive->close();
$install = static fn(): mixed => ( new Plugin_Upgrader( new Automatic_Upgrader_Skin() ) )->install( $zip, array( 'overwrite_package' => true ) );
check( 'install a plugin from a zip', true === $install() && isset( get_plugins()['lean-checks/lean-checks.php'] ) );
check( 'install it again over itself', true === $install() );
$ftp = static fn(): string => 'ftpext';
add_filter( 'filesystem_method', $ftp );
check( 'refuse an install that needs an FTP password', true !== $install() );
remove_filter( 'filesystem_method', $ftp );
WP_Filesystem();
check( 'delete a plugin', true === delete_plugins( array( 'lean-checks/lean-checks.php' ) ) );
unlink( $zip );

ob_start();
wp_nav_menu();
the_widget( 'Lean_Checks_Widget' );
wp_print_font_faces();
block_template_part( 'header' );
ob_end_clean();
check( 'menus, widgets, fonts and templates can be asked for', ! is_active_sidebar( 'side' ) && ! has_nav_menu( 'main' ) && null === get_block_template( 'x//y' ) );

// The other tasks of WordPress ask wordpress.org.
$tasks = array( 'delete_expired_transients', 'recovery_mode_clean_expired_keys', 'wp_delete_temp_updater_backups', 'wp_privacy_delete_old_export_files', 'wp_privacy_personal_data_cleanup_requests', 'wp_scheduled_auto_draft_delete', 'wp_scheduled_delete', 'wp_update_user_counts' );
array_map( 'do_action', $tasks );
check( 'run the daily tasks of WordPress', true );

echo "Updates and themes\n";
set_site_transient( 'update_core', (object) array( 'updates' => array( (object) array( 'response' => 'autoupdate', 'current' => '99.0' ) ), 'translations' => array() ) );
check( 'full WordPress is not offered as an update', array() === get_site_transient( 'update_core' )->updates );
delete_site_transient( 'update_core' );
foreach ( wp_get_themes() as $stylesheet => $theme ) {
	$usable = ! $theme->is_block_theme() || lean_has( 'block-themes' );
	check( "$stylesheet can" . ( $usable ? '' : 'not' ) . ' be switched to', $usable === ( true === validate_theme_requirements( $stylesheet ) ) );
}

exit( $failures ? 1 : 0 );
