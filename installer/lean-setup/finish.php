<?php
/**
 * Checks a site after its blueprint ran and prepares it for its owner.
 * Usage: php finish.php <site>, with {"root", "theme"} on standard input.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$data = json_decode( stream_get_contents( STDIN ), true );

require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';
require_once ABSPATH . 'wp-admin/includes/file.php';

// The blueprint runner does not notice when WordPress refuses to activate a plugin.
$problems = array();
foreach ( get_plugins() as $file => $plugin ) {
	if ( is_plugin_active( $file ) || str_starts_with( $file, 'sqlite-database-integration/' ) ) {
		continue;
	}
	$result     = activate_plugin( $file );
	$problems[] = $plugin['Name'] . ': ' . ( is_wp_error( $result ) ? $result->get_error_message() : 'it was not active after the run.' );
}
// The blueprint runner starts the theme before the plugins, and WordPress refuses a theme without the parts it needs.
$theme = $data['theme'] ? array_key_first( wp_get_themes() ) : null;
if ( $theme ) {
	$ready = validate_theme_requirements( $theme );
	if ( is_wp_error( $ready ) ) {
		$problems[] = 'Theme: ' . $ready->get_error_message();
	} elseif ( get_stylesheet() !== $theme ) {
		switch_theme( $theme );
	}
} elseif ( $data['theme'] ) {
	$problems[] = 'The theme was not installed.';
}
if ( $problems ) {
	echo 'Some plugins or the theme did not start. ' . wp_strip_all_tags( implode( ' ', $problems ) );
	exit( 1 );
}

wp_mkdir_p( WPMU_PLUGIN_DIR );
copy( __DIR__ . '/claim-plugin.txt', WPMU_PLUGIN_DIR . '/lean-setup-claim.php' );

// Apache needs these rules for readable addresses. Other servers ignore the file.
$rules = is_file( $data['root'] . '/.htaccess' ) ? $data['root'] . '/.htaccess' : ABSPATH . '.htaccess';
insert_with_markers( $rules, 'WordPress', explode( "\n", $GLOBALS['wp_rewrite']->mod_rewrite_rules() ) );

// The stored addresses date from before the plugins started. WordPress builds them again on the next request.
delete_option( 'rewrite_rules' );
