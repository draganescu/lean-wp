<?php
/**
 * Test plugin: a custom type, taxonomy, field and hook for the checks to use.
 * It also keeps the site offline, so that results do not depend on wordpress.org.
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'book',
			array(
				'label'        => 'Books',
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'custom-fields' ),
				'taxonomies'   => array( 'genre' ),
			)
		);
		register_taxonomy( 'genre', 'book', array( 'show_in_rest' => true ) );
		register_post_meta(
			'book',
			'isbn',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
	}
);

add_filter(
	'rest_prepare_book',
	static function ( $response ) {
		$response->data['from_hook'] = true;
		return $response;
	}
);

// The checks name a theme in the address, so that one site can try them all.
if ( isset( $_GET['lean_theme'] ) ) {
	$lean_theme = static fn() => $_GET['lean_theme'];
	add_filter( 'pre_option_template', $lean_theme );
	add_filter( 'pre_option_stylesheet', $lean_theme );
}
if ( isset( $_GET['lean_classic_editor'] ) ) {
	add_filter( 'use_block_editor_for_post', '__return_false' );
}

// Many plugins extend this class while they load.
class Lean_Checks_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct( 'lean_checks', 'Checks' );
	}
}

add_action( 'widgets_init', static fn() => register_widget( 'Lean_Checks_Widget' ) );

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'lean-checks/v1',
			'/hello',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => static fn() => array( 'hello' => 'world' ),
			)
		);
	}
);

foreach ( array( 'wp_ajax_lean_checks', 'wp_ajax_nopriv_lean_checks', 'admin_post_nopriv_lean_checks' ) as $lean_hook ) {
	add_action( $lean_hook, static fn() => wp_die( 'It answers', '', array( 'response' => 200 ) ) );
}

// Lets check.php sign in to admin-ajax.php the way it signs in to the REST API.
add_filter( 'application_password_is_api_request', static fn( $is_api ) => $is_api || wp_doing_ajax() );

// Plugins name their functions like this too, and WordPress has actions without code in lean core.
add_action( 'wp_ajax_lean_checks_save', 'wp_ajax_lean_checks_save' );
function wp_ajax_lean_checks_save() {
	wp_die( 'It saves' );
}

// Plugins prepare their settings and tables here, and admin-ajax.php and admin-post.php run it too.
add_action(
	'admin_init',
	static function () {
		add_settings_section( 'lean-checks', 'Checks', '__return_empty_string', 'lean-checks' );
		add_settings_field( 'lean-checks', 'Check', '__return_empty_string', 'lean-checks', 'lean-checks' );
		add_meta_box( 'lean-checks', 'Checks', '__return_empty_string', 'post' );
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		class Lean_Checks_Table extends WP_List_Table {}
		if ( ! lean_has( 'admin-screens' ) ) {
			( new Lean_Checks_Table() )->current_action();
		}
		get_current_screen();
	}
);

// Another admin, such as WordPress for Writers, builds its screens with these, from lean-admin-screens.
add_action(
	'admin_post_nopriv_lean_checks_screen',
	static function () {
		$GLOBALS['hook_suffix'] = 'lean-checks';
		set_current_screen( 'lean-checks' );
		iframe_header( 'Checks' );
		submit_button( 'Save' );
		iframe_footer();
	}
);

// An admin that is not the classic one says where it is.
if ( isset( $_GET['lean_admin'] ) ) {
	add_filter( 'lean_admin_url', static fn() => admin_url( 'admin-post.php?action=lean_checks' ) );
}

add_filter( 'pre_wp_mail', '__return_true' );

add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( str_starts_with( $url, getenv( 'LEAN_URL' ) ) ) {
			return $response;
		}
		return array(
			'headers'  => array(),
			'body'     => '{"upgrade":false,"insecure":false,"offers":[],"plugins":[],"themes":[],"no_update":[],"translations":[]}',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
