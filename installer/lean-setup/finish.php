<?php
/**
 * Checks a site after its blueprint ran and prepares it for its owner.
 * Usage: php finish.php <site>, with {"root", "theme", "plugins", "content"} on standard input.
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
$folders  = array();
foreach ( get_plugins() as $file => $plugin ) {
	$folders[ strtok( $file, '/' ) ][ $file ] = $plugin['Name'];
}
unset( $folders['sqlite-database-integration'] );
if ( count( $folders ) < $data['plugins'] ) {
	$problems[] = 'Only ' . count( $folders ) . " of $data[plugins] plugins were installed. Two may use the same folder, or a download holds no plugin.";
}
foreach ( $folders as $files ) {
	// One download can hold several plugins. One of them has to work.
	$reasons = array();
	foreach ( $files as $file => $name ) {
		$result = is_plugin_active( $file ) ? null : activate_plugin( $file );
		if ( ! is_wp_error( $result ) && is_plugin_active( $file ) ) {
			continue 2;
		}
		$reasons[] = "$name: " . ( is_wp_error( $result ) ? $result->get_error_message() : 'it does not stay active.' );
	}
	array_push( $problems, ...$reasons );
}

// The blueprint runner starts the theme before the plugins, and WordPress refuses a theme without the parts it needs.
$themes = wp_get_themes();
if ( $data['theme'] && ! isset( $themes[ get_stylesheet() ] ) ) {
	// A child theme comes with its parent. The child is the one that was chosen.
	$parents = array_map( fn( $theme ) => $theme->get_stylesheet() === $theme->get_template() ? '' : $theme->get_template(), $themes );
	$theme   = current( array_diff( array_keys( $themes ), $parents ) );
	$ready   = $theme ? validate_theme_requirements( $theme ) : new WP_Error( 'missing', 'it was not installed.' );
	if ( is_wp_error( $ready ) ) {
		$problems[] = 'Theme: ' . $ready->get_error_message();
	} else {
		switch_theme( $theme );
	}
}
if ( $problems ) {
	echo 'Some plugins or the theme did not start. ' . wp_strip_all_tags( implode( ' ', $problems ) );
	exit( 1 );
}

if ( $data['content'] ) {
	foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
		$sample = get_page_by_path( $slug, OBJECT, $type );
		$sample && wp_delete_post( $sample->ID, true );
	}
	foreach ( $data['content'] as $post ) {
		// Nobody is signed in here, so nothing else says what this HTML may hold.
		$post['post_title']   = sanitize_text_field( $post['post_title'] );
		$post['post_content'] = wp_kses_post( $post['post_content'] );
		$result               = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $result ) ) {
			echo 'Could not add "' . $post['post_title'] . '": ' . $result->get_error_message();
			exit( 1 );
		}
	}
}

wp_mkdir_p( WPMU_PLUGIN_DIR );
copy( __DIR__ . '/claim-plugin.txt', WPMU_PLUGIN_DIR . '/lean-setup-claim.php' );

// Apache needs these rules for readable addresses. Other servers ignore the file.
$rules = is_file( $data['root'] . '/.htaccess' ) ? $data['root'] . '/.htaccess' : ABSPATH . '.htaccess';
insert_with_markers( $rules, 'WordPress', explode( "\n", $GLOBALS['wp_rewrite']->mod_rewrite_rules() ) );

// The stored addresses date from before the plugins started. WordPress builds them again on the next request.
delete_option( 'rewrite_rules' );
