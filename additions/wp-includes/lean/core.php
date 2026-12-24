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
