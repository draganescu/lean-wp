<?php
/**
 * Pages and actions of the app. It uses only functions of normal WordPress.
 */

namespace MyApp;

defined( 'ABSPATH' ) || exit;

/** Text for HTML. */
function e( mixed $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Declares a page. $path is such as 'events' or 'events/{id}', where {id} is a number. '' is the front page.
 *
 * @param string   $can  'everyone', 'signed-in', or a permission such as 'manage_options'.
 * @param (callable(): ?string)|(callable(int): ?string)|(callable(int, int): ?string) $show Gets the numbers of the path. Returns the title and prints the body, or returns null for "not found".
 */
function page( string $path, string $can, callable $show ): void {
	$pattern                = (string) preg_replace( '/\\\\{\w+\\\\}/', '(\d+)', preg_quote( trim( $path, '/' ), '~' ) );
	Kit::$pages[ $pattern ] = array( $can, $show );
}

/**
 * Declares what a form or button does.
 *
 * @param string   $can    As for page().
 * @param array<string, string> $fields Name => type: 'text', 'lines', 'email', 'date', 'number', or with '?' at the end if it may be empty.
 * @param callable(array<string, mixed>): (string|\WP_Error) $run Gets the clean fields. Returns the message for the person, or a WP_Error.
 */
function action( string $name, string $can, array $fields, callable $run ): void {
	Kit::$actions[ $name ] = array( $can, $fields, $run );
}

/**
 * The start of a form for an action. End it with </form>.
 *
 * @param array<string, string|int> $values Sent along, such as an ID.
 */
function form( string $name, array $values = array() ): string {
	if ( ! isset( Kit::$actions[ $name ] ) ) {
		throw new \LogicException( "There is no action '$name'." );
	}
	$html = '<form method="post"><input type="hidden" name="do" value="' . e( $name ) . '"><input type="hidden" name="token" value="' . e( wp_create_nonce( __NAMESPACE__ . $name ) ) . '">';
	foreach ( $values as $key => $value ) {
		$html .= '<input type="hidden" name="' . e( $key ) . '" value="' . e( $value ) . '">';
	}
	return $html;
}

/**
 * A button that runs an action with one click.
 *
 * @param array<string, string|int> $values Sent along, such as an ID.
 */
function button( string $name, array $values, string $label ): string {
	return form( $name, $values ) . '<button>' . e( $label ) . '</button></form>';
}

/** The answer of the last action, as HTML. page() prints it. Print it yourself on an admin screen. */
function answer(): string {
	$said = explode( '.', is_string( $_GET['said'] ?? null ) ? $_GET['said'] : '', 2 );
	$text = base64_decode( strtr( $said[1] ?? '', '-_', '+/' ) );
	// The signature stops others from putting their own words on the page.
	return $text && hash_equals( wp_hash( __NAMESPACE__ . $text ), $said[0] ) ? '<p role="status">' . e( $text ) . '</p>' : '';
}

/** @internal What the app has declared. */
final class Kit {
	/** @var array<string, array{string, callable}> */
	public static array $pages = array();
	/** @var array<string, array{string, array<string, string>, callable}> */
	public static array $actions = array();
}

/** @internal */
function allowed( string $can ): bool {
	return 'everyone' === $can || ( 'signed-in' === $can ? is_user_logged_in() : current_user_can( $can ) );
}

/** @internal Returns the clean value, or null if it is not valid. */
function clean( mixed $value, string $type ): string|int|null {
	$value    = is_string( $value ) ? wp_check_invalid_utf8( wp_unslash( $value ) ) : '';
	$value    = trim( (string) ( 'lines' === $type ? preg_replace( '/(?![\n\t])\p{Cc}/u', '', $value ) : preg_replace( '/\p{Cc}+/u', ' ', $value ) ) );
	$date     = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
	$is_valid = match ( $type ) {
		'text', 'lines' => '' !== $value,
		'email'         => (bool) is_email( $value ),
		'date'          => $date && $date->format( 'Y-m-d' ) === $value,
		'number'        => false !== filter_var( $value, FILTER_VALIDATE_INT ),
		default         => throw new \LogicException( "There is no field type '$type'." ),
	};
	return $is_valid ? ( 'number' === $type ? (int) $value : $value ) : null;
}

/** @internal */
function receive(): void {
	$name = $_POST['do'] ?? '';
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! is_string( $name ) || ! isset( Kit::$actions[ $name ], $_POST['token'] ) ) {
		return;
	}
	list( $can, $fields, $run ) = Kit::$actions[ $name ];
	if ( ! is_string( $_POST['token'] ) || ! wp_verify_nonce( $_POST['token'], __NAMESPACE__ . $name ) ) {
		wp_die( 'This page was open for too long. Go back, load it again and try once more.', '', array( 'response' => 403 ) );
	}
	if ( ! allowed( $can ) ) {
		wp_die( 'You may not do this.', '', array( 'response' => 403 ) );
	}
	$input  = array();
	$answer = null;
	foreach ( $fields as $key => $type ) {
		$sent          = $_POST[ $key ] ?? '';
		$is_empty      = is_string( $sent ) && '' === trim( $sent );
		$input[ $key ] = $is_empty && str_ends_with( $type, '?' ) ? '' : clean( $sent, rtrim( $type, '?' ) );
		if ( null === $input[ $key ] ) {
			$answer ??= 'Please fill in "' . str_replace( '_', ' ', $key ) . '" correctly.';
		}
	}
	$answer ??= $run( $input );
	$text     = is_wp_error( $answer ) ? $answer->get_error_message() : (string) $answer;
	wp_safe_redirect( add_query_arg( 'said', wp_hash( __NAMESPACE__ . $text ) . '.' . strtr( base64_encode( $text ), '+/', '-_' ), remove_query_arg( 'said' ) ), 303 );
	exit;
}
add_action( 'wp_loaded', receive( ... ) );

/** @internal */
function show(): void {
	$home = (string) wp_parse_url( home_url(), PHP_URL_PATH );
	$path = trim( substr( (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), strlen( $home ) ), '/' );
	foreach ( Kit::$pages as $pattern => list( $can, $show ) ) {
		// The front page also gets addresses such as /?p=1, which belong to WordPress.
		if ( ! preg_match( "~^$pattern$~", $path, $numbers ) || ( '' === $path && ! is_front_page() ) ) {
			continue;
		}
		nocache_headers();
		$can_sign_in = is_file( ABSPATH . 'wp-login.php' ); // Lean core can be without.
		if ( ! allowed( $can ) && ! is_user_logged_in() && $can_sign_in ) {
			wp_safe_redirect( wp_login_url( home_url( trailingslashit( "/$path" ) ) ) );
			exit;
		}
		ob_start();
		$title  = allowed( $can ) ? $show( ...array_map( 'intval', array_slice( $numbers, 1 ) ) ) : 'You may not see this page';
		$body   = ob_get_clean();
		$status = allowed( $can ) ? ( null === $title ? 404 : 200 ) : 403;
		$title ??= 'Not found';
		status_header( $status );
		$style = plugins_url( 'style.css', __FILE__ );
		echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
			. '<title>' . e( $title ) . '</title><link rel="stylesheet" href="' . esc_url( $style ) . '"></head>'
			. '<body><main><h1>' . e( $title ) . '</h1>' . answer() . $body . '</main></body></html>';
		exit;
	}
}
add_action( 'template_redirect', show( ... ), 0 );

register_activation_hook(
	__DIR__ . '/app.php',
	function () {
		// A site without keys in wp-config.php makes them on first use. If two visitors came first, one would get keys that do not last.
		wp_salt( 'auth' );
		wp_salt( 'nonce' );
		// Addresses such as /events/ need permalinks. A new site can be without.
		if ( ! get_option( 'permalink_structure' ) ) {
			$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
			flush_rewrite_rules();
		}
	}
);
