<?php
/**
 * Plugin Name:       Lean: {title}
 * Plugin URI:        https://github.com/draganescu/lean-wp
 * Description:       Puts back a part of WordPress that lean core leaves out. Its files go to their original paths while this plugin is active.
 * Version:           {version}
 * Requires at least: {wordpress}
 * Requires PHP:      {php}
 * Requires Plugins:  {requires}
 * Network:           true
 * Update URI:        https://github.com/draganescu/lean-wp
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

register_activation_hook(
	__FILE__,
	static function () {
		if ( ! function_exists( 'lean_has' ) ) {
			wp_die( 'This plugin works only on lean core. This site runs full WordPress, which already has this part.' );
		}
		require_once ABSPATH . WPINC . '/lean/install.php';
		$result = lean_install_part( __DIR__ );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( ! function_exists( 'lean_has' ) ) {
			return;
		}
		require_once ABSPATH . WPINC . '/lean/install.php';
		$result = lean_remove_part( '{part}' );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
	}
);

if ( function_exists( 'lean_keep_part' ) ) {
	lean_keep_part( __DIR__, '{part}', '{version}', '{build}' );
}
