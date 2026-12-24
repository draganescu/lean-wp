<?php
/**
 * What visitors see, and the forms they send. No theme is needed.
 */

namespace MyApp;

defined( 'ABSPATH' ) || exit;

add_filter(
	'template_include',
	function ( $template ) {
		if ( is_front_page() ) {
			return __DIR__ . '/../views/home.php';
		}
		return $template ? $template : __DIR__ . '/../views/not-found.php';
	}
);

add_action( 'after_setup_theme', fn() => add_theme_support( 'title-tag' ) );
add_action( 'wp_enqueue_scripts', fn() => wp_enqueue_style( 'my-app', plugins_url( '../assets/app.css', __FILE__ ), array(), '0.1.0' ) );
