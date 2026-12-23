<?php
/**
 * Activates or deactivates plugins in one go, as a setup tool would.
 *
 * Usage: php tests/activate.php <site-dir> on|off <plugin-file>...
 */

$_SERVER['HTTP_HOST']   = substr( getenv( 'LEAN_URL' ), strlen( 'http://' ) );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$plugins = array_slice( $argv, 3 );
if ( 'off' === $argv[2] ) {
	deactivate_plugins( array_reverse( $plugins ) );
	exit;
}

foreach ( $plugins as $plugin ) {
	$result = activate_plugin( $plugin );
	if ( is_wp_error( $result ) ) {
		echo "  FAIL  activate $plugin: ", $result->get_error_message(), "\n";
		exit( 1 );
	}
}
echo '  ok    activate ', count( $plugins ), " plugins\n";
