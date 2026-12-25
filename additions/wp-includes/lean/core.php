<?php
/**
 * What differs in lean core whichever parts are there.
 */

// WordPress.org offers full WordPress, and an automatic update would put every removed part back.
add_filter(
	'site_transient_update_core',
	static function ( $updates ) {
		if ( is_object( $updates ) ) {
			$updates->updates = array();
		}
		return $updates;
	}
);
add_filter( 'auto_update_core', '__return_false' );

// Themes cannot say which plugins they need. A block theme shows nothing without block templates.
add_filter(
	'validate_theme_requirements',
	static function ( $met, $stylesheet ) {
		if ( true === $met && ! lean_has( 'block-themes' ) && wp_get_theme( $stylesheet )->is_block_theme() ) {
			return new WP_Error( 'lean_missing_part', 'This is a block theme, so it needs the lean-block-themes plugin.' );
		}
		return $met;
	},
	10,
	2
);

// Without a theme that works, WordPress would answer with an empty page.
add_filter(
	'template_include',
	static fn( $template ) => $template ? $template : __DIR__ . '/no-theme.php',
	PHP_INT_MAX
);

// Our plugins are not on wordpress.org. If someone else takes one of the names there, it must not show up here.
add_filter(
	'plugins_api',
	static function ( $result, $action, $args ) {
		if ( 'plugin_information' === $action && str_starts_with( $args->slug ?? '', 'lean-' ) ) {
			return new WP_Error( 'lean_not_there', 'Plugins of lean core are not on WordPress.org.' );
		}
		return $result;
	},
	10,
	3
);

/**
 * Takes the address off core scripts and styles whose file is missing.
 *
 * They stay registered, so a plugin that depends on one still gets its own files.
 */
function _lean_drop_missing_assets(): void {
	// The address of this one, the colors of the admin, is worked out only when it prints.
	$colors = wp_styles()->query( 'colors' );
	if ( $colors && ! is_dir( ABSPATH . 'wp-admin/css/colors' ) ) {
		$colors->src = false;
	}
	foreach ( array( wp_scripts(), wp_styles() ) as $assets ) {
		foreach ( $assets->registered as $asset ) {
			$path = is_string( $asset->src ) ? str_replace( $assets->base_url, '', $asset->src ) : '';
			if ( preg_match( '#^/(wp-admin|wp-includes)/#', $path ) && ! is_file( ABSPATH . $path ) ) {
				$asset->src = false;
				unset( $asset->extra['path'] );
			}
		}
	}
}
if ( ! lean_has( 'classic-admin' ) || ! lean_has( 'scripts' ) ) {
	foreach ( array( 'admin_enqueue_scripts', 'enqueue_block_assets', 'enqueue_embed_scripts', 'login_enqueue_scripts', 'wp_enqueue_scripts' ) as $_lean_hook ) {
		add_action( $_lean_hook, '_lean_drop_missing_assets', PHP_INT_MAX );
	}
	unset( $_lean_hook );
	// Blocks add styles while the page renders.
	add_action( 'wp_footer', '_lean_drop_missing_assets', 0 );
}

// Without this, core takes the files of every plugin for files of the missing theme.
$_lean_theme_directory = static fn( $dir ) => is_dir( $dir ) ? $dir : __DIR__;
add_filter( 'template_directory', $_lean_theme_directory );
add_filter( 'stylesheet_directory', $_lean_theme_directory );
unset( $_lean_theme_directory );

/**
 * Drops the action of WordPress that admin-ajax.php was asked for, if its code is missing.
 *
 * admin-ajax.php registers its own actions whether or not their code is there. It does so after the last
 * hook that this could use, so this runs as the first callback of the action itself.
 */
function _lean_drop_missing_ajax_action(): void {
	global $wp_filter;
	$hook     = current_action();
	$action   = $_REQUEST['action'];
	$callback = strtr( $hook, '-', '_' );
	$known    = ! is_user_logged_in() || in_array( $action, _LEAN_EDITOR_ACTIONS, true );
	// A plugin can have a function with such a name too, for its own action.
	if ( ! function_exists( $callback ) || ( ! $known && str_ends_with( ( new ReflectionFunction( $callback ) )->getFileName(), 'ajax-actions.php' ) ) ) {
		remove_action( $hook, $callback, has_action( $hook, $callback ) );
	}
	// This callback is the only one left, so answer as admin-ajax.php does for an action that nobody has.
	if ( 1 === count( $wp_filter[ $hook ]->callbacks ) ) {
		wp_die( '0', 400 );
	}
}
if ( ! lean_has( 'classic-admin' ) && is_string( $_REQUEST['action'] ?? null ) ) {
	add_action(
		'admin_init',
		static function () {
			if ( wp_doing_ajax() ) {
				add_action( ( is_user_logged_in() ? 'wp_ajax_' : 'wp_ajax_nopriv_' ) . $_REQUEST['action'], '_lean_drop_missing_ajax_action', PHP_INT_MIN );
			}
		}
	);
}
