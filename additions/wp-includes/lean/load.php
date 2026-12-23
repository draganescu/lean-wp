<?php
/**
 * Lets core run without the parts that ship as packages.
 *
 * This is not part of WordPress. Each without-*.php file covers one missing package. It removes the
 * hooks that would call the missing code, and stands in for the few functions that core still calls.
 * Adding the package makes its file unnecessary, so it is no longer loaded.
 */

/**
 * Removes callbacks from their hooks, at whatever priority core added them.
 *
 * @param array<string, callable[]|string[]> $hooks Callbacks, keyed by hook name.
 */
function _lean_remove_hooks( array $hooks ): void {
	foreach ( $hooks as $hook => $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$priority = has_filter( $hook, $callback );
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

$_lean_packages = array(
	'block-themes'   => ABSPATH . WPINC . '/block-template.php',
	'classic-admin'  => ABSPATH . WPINC . '/admin-bar.php',
	'classic-themes' => ABSPATH . WPINC . '/widgets.php',
	'rest-api'       => ABSPATH . WPINC . '/rest-api/class-wp-rest-server.php',
	'theme-support'  => ABSPATH . WPINC . '/fonts.php',
	'xml-rpc'        => ABSPATH . 'xmlrpc.php',
);
foreach ( $_lean_packages as $_lean_package => $_lean_file ) {
	if ( ! is_file( $_lean_file ) ) {
		require __DIR__ . "/without-$_lean_package.php";
	}
}
unset( $_lean_packages, $_lean_package, $_lean_file );
