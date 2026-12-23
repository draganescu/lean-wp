<?php
/**
 * Core without its scripts and styles: pages do not ask for files that are missing.
 */

_lean_remove_hooks(
	array(
		'embed_head'            => array( 'print_emoji_detection_script' ),
		'enqueue_embed_scripts' => array( 'wp_enqueue_emoji_styles' ),
		'wp_enqueue_scripts'    => array( 'wp_enqueue_emoji_styles' ),
		'wp_head'               => array( 'print_emoji_detection_script' ),
		'wp_print_styles'       => array( 'print_emoji_styles' ),
	)
);
