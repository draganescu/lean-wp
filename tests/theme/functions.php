<?php
register_nav_menus( array( 'main' => 'Main' ) );
add_action( 'widgets_init', static fn() => register_sidebar( array( 'id' => 'side' ) ) );

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'custom-background' );
		add_theme_support( 'custom-header' );
		add_theme_support( 'post-thumbnails' );
	}
);
