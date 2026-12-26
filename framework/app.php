<?php
/**
 * Plugin Name:       My App
 * Description:       What the app is for.
 * Version:           0.1.0
 * Requires at least: 7.2
 * Requires PHP:      8.1
 */

namespace MyApp;

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/kit.php';

// WordPress builds its list of addresses again, with those of the app.
register_activation_hook( __FILE__, fn() => delete_option( 'rewrite_rules' ) );

page(
	'',
	'everyone',
	function () {
		echo '<p>This app is empty.</p>';
		return get_bloginfo( 'name' );
	}
);
