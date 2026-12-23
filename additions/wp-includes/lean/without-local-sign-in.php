<?php
/**
 * Core without wp-login.php: visitors can still open posts that have a password.
 */

add_filter(
	'the_password_form',
	static fn( $form ) => str_replace(
		esc_url( site_url( 'wp-login.php?action=postpass', 'login_post' ) ),
		esc_url( home_url( '/?lean_action=postpass' ) ),
		$form
	),
	0
);

// Does what the postpass action in wp-login.php does.
add_action(
	'init',
	static function () {
		if ( 'postpass' !== ( $_GET['lean_action'] ?? '' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}

		$redirect_to = $_POST['redirect_to'] ?? wp_get_referer();
		$redirect_to = is_string( $redirect_to ) ? $redirect_to : home_url( '/' );
		if ( isset( $_POST['post_password'] ) && is_string( $_POST['post_password'] ) ) {
			require_once ABSPATH . WPINC . '/class-phpass.php';
			$hasher = new PasswordHash( 8, true );
			/** This filter is documented in wp-login.php */
			$expire = apply_filters( 'post_password_expires', time() + 10 * DAY_IN_SECONDS );
			$secure = 'https' === parse_url( $redirect_to, PHP_URL_SCHEME );
			setcookie( 'wp-postpass_' . COOKIEHASH, $hasher->HashPassword( wp_unslash( $_POST['post_password'] ) ), $expire, COOKIEPATH, COOKIE_DOMAIN, $secure );
		}
		wp_safe_redirect( $redirect_to );
		exit;
	}
);
