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

// WordPress builds its list of addresses again, with those of the app.
register_activation_hook( __FILE__, fn() => delete_option( 'rewrite_rules' ) );

// Which view shows a page. Without one, visitors get "not found".
add_filter( 'template_include', fn( $template ) => is_front_page() ? __DIR__ . '/views/home.php' : $template );
