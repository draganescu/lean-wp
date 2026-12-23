<?php
/**
 * Lets core run without the parts that ship as plugins.
 *
 * Each without-*.php file covers one missing part. It removes the hooks that would call the missing
 * code, and stands in for the functions that core, plugins and themes still call. It is not loaded
 * while the part is there.
 */

/**
 * Removes callbacks from their hooks, at whatever priority core added them.
 *
 * @param array<string, array<string|string[]>> $hooks Callbacks, keyed by hook name.
 */
function _lean_remove_hooks( array $hooks ): void {
	foreach ( $hooks as $hook => $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$priority = has_filter( $hook, $callback );
			if ( false === $priority ) {
				// The checks fail on this, so a new WordPress version cannot leave a dead entry behind.
				_doing_it_wrong( __FUNCTION__, esc_html( "Core has no such callback on $hook." ), '' );
			}
			while ( false !== $priority ) {
				remove_filter( $hook, $callback, $priority );
				$priority = has_filter( $hook, $callback );
			}
		}
	}
}

/**
 * Hides REST API routes whose code is missing.
 *
 * @param string $pattern Regular expression that matches the routes.
 */
function _lean_remove_routes( string $pattern ): void {
	add_filter(
		'rest_endpoints',
		static fn( array $endpoints ): array => array_filter(
			$endpoints,
			static fn( string $route ): bool => ! preg_match( $pattern, $route ),
			ARRAY_FILTER_USE_KEY
		)
	);
}

/**
 * Returns the error for something that a missing part would do.
 */
function _lean_missing( string $part ): WP_Error {
	return new WP_Error( 'lean_missing_part', "This needs the lean-$part plugin." );
}

require __DIR__ . '/core.php';

foreach ( glob( __DIR__ . '/without-*.php' ) as $_lean_file ) {
	if ( ! lean_has( substr( basename( $_lean_file, '.php' ), strlen( 'without-' ) ) ) ) {
		require $_lean_file;
	}
}
unset( $_lean_file );
