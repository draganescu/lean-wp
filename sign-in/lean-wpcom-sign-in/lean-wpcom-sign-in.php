<?php
/**
 * Plugin Name:       WordPress.com sign-in
 * Description:       Adds "Continue with WordPress.com" to the sign-in page. Your password keeps working, so you can get in when WordPress.com cannot be reached.
 * Version:           0.1.0
 * Update URI:        https://github.com/draganescu/lean-wp
 * Requires at least: 7.2
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 *
 * A WordPress.com account opens only the user that it is connected to. A user connects one while signed in,
 * or by entering the password once after coming back from WordPress.com. Email addresses are never compared.
 *
 * WordPress.com is an OpenID Connect provider, see https://public-api.wordpress.com/.well-known/openid-configuration.
 * The site registers itself there on first use, so nobody has to create an app.
 */

namespace Lean\WPCOM;

use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

const API     = 'https://public-api.wordpress.com/oauth2-1';
const CLIENT  = 'lean_wpcom_client';  // Option: the app that the site registered.
const ACCOUNT = 'lean_wpcom_id';      // User meta: the ID of the connected account.
const NAME    = 'lean_wpcom_name';    // User meta: its username, only to show it.
const VISIT   = 'lean_wpcom_visit';   // Cookie: ties a trip to WordPress.com to this browser.
const PENDING = 'lean_wpcom_pending'; // Cookie and form field: an account that waits for a password.
const MINUTES = 10 * MINUTE_IN_SECONDS;

add_action( 'login_form', __NAMESPACE__ . '\show_button' );
add_action( 'login_form_lean_wpcom', __NAMESPACE__ . '\leave' );
add_action( 'login_form_lean_wpcom_return', __NAMESPACE__ . '\come_back' );
add_action( 'login_form_lean_wpcom_account', __NAMESPACE__ . '\account_page' );
add_filter( 'wp_login_errors', __NAMESPACE__ . '\explain' );
add_action( 'wp_login', __NAMESPACE__ . '\connect_after_password', 10, 2 );
add_action( 'show_user_profile', __NAMESPACE__ . '\show_in_profile' );
add_filter( 'lean_setup_next_steps', __NAMESPACE__ . '\add_setup_step' );

function login_address( string $action ): string {
	return site_url( "wp-login.php?action=$action", 'login' );
}

/** The ID of this site at WordPress.com, which it gets when it registers. */
function client() {
	$return = login_address( 'lean_wpcom_return' );
	$saved  = get_option( CLIENT );
	// The address is part of the registration, so a site that moved registers again.
	if ( is_array( $saved ) && $return === $saved['return'] ) {
		return $saved['id'];
	}
	$answer = ask(
		'/register',
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'client_name'                => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ?: wp_parse_url( home_url(), PHP_URL_HOST ),
					'redirect_uris'              => array( $return ),
					'grant_types'                => array( 'authorization_code' ),
					'token_endpoint_auth_method' => 'none',
				)
			),
		)
	);
	if ( is_wp_error( $answer ) || empty( $answer['client_id'] ) ) {
		return new WP_Error( 'lean_wpcom_register' );
	}
	update_option( CLIENT, array( 'id' => (string) $answer['client_id'], 'return' => $return ), false );
	return (string) $answer['client_id'];
}

/**
 * Sends a request to WordPress.com. It is a POST if there is a body.
 *
 * @return array|WP_Error
 */
function ask( string $path, array $request ) {
	$request += array( 'method' => isset( $request['body'] ) ? 'POST' : 'GET', 'timeout' => 10, 'redirection' => 0 );
	$response = wp_remote_request( API . $path, $request );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || wp_remote_retrieve_response_code( $response ) >= 300 ) {
		return new WP_Error( 'lean_wpcom_answer', is_string( $data['error'] ?? null ) ? $data['error'] : '' );
	}
	return $data;
}

/** Keeps data for ten minutes under a secret that only this browser has, in a cookie. */
function remember( string $cookie, array $data ): string {
	$secret = bin2hex( random_bytes( 32 ) );
	set_transient( $cookie . '_' . hash( 'sha256', $secret ), $data, MINUTES );
	set_cookie( $cookie, $secret, time() + MINUTES );
	return $secret;
}

/** Gives the data back if the browser has the secret. */
function recall( string $cookie, string $secret, bool $forget ): array {
	$mine = $_COOKIE[ $cookie ] ?? '';
	if ( '' === $secret || ! is_string( $mine ) || ! hash_equals( $mine, $secret ) ) {
		return array();
	}
	$key  = $cookie . '_' . hash( 'sha256', $secret );
	$data = get_transient( $key );
	if ( $forget ) {
		set_cookie( $cookie, '', 1 );
		// Only one request can delete it, so nothing is used twice.
		if ( ! delete_transient( $key ) ) {
			return array();
		}
	}
	return is_array( $data ) ? $data : array();
}

function set_cookie( string $name, string $value, int $expires ): void {
	setcookie( $name, $value, array( 'expires' => $expires, 'path' => SITECOOKIEPATH, 'domain' => (string) COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
}

/** A text that came with the request, such as a query argument. */
function sent( array $from, string $name ): string {
	return is_string( $from[ $name ] ?? null ) ? wp_unslash( $from[ $name ] ) : '';
}

/** Shows the sign-in form with a message from explain(). */
function to_login( string $message, string $redirect_to = '' ): void {
	$address = add_query_arg( 'lean_wpcom', $message, wp_login_url() );
	wp_safe_redirect( $redirect_to ? add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $address ) : $address );
	exit;
}

function user_of( string $account ): ?WP_User {
	$users = get_users( array( 'meta_key' => ACCOUNT, 'meta_value' => $account, 'number' => 1, 'blog_id' => 0 ) );
	return $users[0] ?? null;
}

/** Connects an account to a user. An account opens one user only. */
function connect( int $user, array $account ): bool {
	$owner = user_of( $account['id'] );
	if ( $owner && $owner->ID !== $user ) {
		return false;
	}
	update_user_meta( $user, ACCOUNT, wp_slash( $account['id'] ) );
	update_user_meta( $user, NAME, wp_slash( $account['name'] ) );
	return true;
}

function show_button(): void {
	$pending = sent( $_POST, PENDING );
	if ( '' === $pending && 'new' === sent( $_GET, 'lean_wpcom' ) ) {
		$pending = sent( $_COOKIE, PENDING );
	}
	if ( recall( PENDING, $pending, false ) ) {
		echo '<input type="hidden" name="' . esc_attr( PENDING ) . '" value="' . esc_attr( $pending ) . '">';
		return;
	}
	// WordPress.com does not open in the small window that asks to sign in again.
	if ( isset( $_REQUEST['interim-login'] ) ) {
		return;
	}
	$address = add_query_arg( 'redirect_to', rawurlencode( sent( $_REQUEST, 'redirect_to' ) ), login_address( 'lean_wpcom' ) );
	?>
	<style>
		#loginform { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; }
		#loginform > * { width: 100%; }
		#loginform > .forgetmenot, #loginform > .submit { width: auto; }
		#loginform > .lean-wpcom { order: 1; margin-top: 16px; }
		#loginform .lean-wpcom .button { display: block; float: none; text-align: center; }
	</style>
	<p class="lean-wpcom"><a class="button button-large" href="<?php echo esc_url( $address ); ?>"><?php esc_html_e( 'Continue with WordPress.com' ); ?></a></p>
	<?php
}

/** Sends the browser to WordPress.com. */
function leave(): void {
	nocache_headers();
	$user = 0;
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		check_admin_referer( 'lean_wpcom_account' );
		$user = get_current_user_id();
	}
	$redirect_to = sent( $_REQUEST, 'redirect_to' );
	$client      = client();
	if ( is_wp_error( $client ) ) {
		to_login( 'failed', $redirect_to );
	}

	$verifier = bin2hex( random_bytes( 32 ) );
	$state    = remember( VISIT, compact( 'user', 'redirect_to', 'verifier' ) );
	$query    = array(
		'response_type'         => 'code',
		'client_id'             => $client,
		'redirect_uri'          => login_address( 'lean_wpcom_return' ),
		'scope'                 => 'openid profile',
		'state'                 => $state,
		'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
		'code_challenge_method' => 'S256',
	);
	wp_redirect( API . '/authorize?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) );
	exit;
}

/** Takes the browser back from WordPress.com. */
function come_back(): void {
	nocache_headers();
	$visit = recall( VISIT, sent( $_GET, 'state' ), true );
	if ( ! $visit ) {
		to_login( 'expired' );
	}
	$code    = sent( $_GET, 'code' );
	$account = '' === $code ? new WP_Error( 'lean_wpcom_denied' ) : account( $code, $visit['verifier'] );
	if ( is_wp_error( $account ) ) {
		$problem = 'access_denied' === sent( $_GET, 'error' ) ? 'denied' : 'failed';
		$visit['user'] ? to_account_page( $problem ) : to_login( $problem, $visit['redirect_to'] );
	}

	if ( $visit['user'] ) {
		if ( get_current_user_id() !== $visit['user'] ) {
			to_login( 'expired' );
		}
		to_account_page( connect( $visit['user'], $account ) ? 'connected' : 'taken' );
	}

	$user = user_of( $account['id'] );
	if ( ! $user ) {
		remember( PENDING, $account );
		to_login( 'new', $visit['redirect_to'] );
	}
	/** This filter is documented in wp-includes/user.php. Plugins use it to keep users out. */
	$user = apply_filters( 'wp_authenticate_user', $user, '' );
	if ( ! $user instanceof WP_User ) {
		to_login( 'refused' );
	}
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID );
	/** This action is documented in wp-includes/user.php */
	do_action( 'wp_login', $user->user_login, $user );
	/** This filter is documented in wp-login.php */
	wp_safe_redirect( apply_filters( 'login_redirect', $visit['redirect_to'] ?: admin_url(), $visit['redirect_to'], $user ) );
	exit;
}

/**
 * Trades a code for the account of the person. The token is not kept.
 *
 * @return array{id: string, name: string}|WP_Error
 */
function account( string $code, string $verifier ) {
	$client = client();
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$token = ask(
		'/token',
		array(
			'body' => array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => login_address( 'lean_wpcom_return' ),
				'client_id'     => $client,
				'code_verifier' => $verifier,
			),
		)
	);
	if ( is_wp_error( $token ) ) {
		if ( 'invalid_client' === $token->get_error_message() ) {
			delete_option( CLIENT ); // WordPress.com forgot this site, so the next try registers it again.
		}
		return $token;
	}
	if ( ! is_string( $token['access_token'] ?? null ) ) {
		return new WP_Error( 'lean_wpcom_token' );
	}
	$me = ask( '/userinfo', array( 'headers' => array( 'Authorization' => 'Bearer ' . $token['access_token'] ) ) );
	if ( is_wp_error( $me ) ) {
		return $me;
	}
	$id = $me['sub'] ?? '';
	if ( ( ! is_string( $id ) && ! is_int( $id ) ) || ! preg_match( '/^[\x21-\x7e]{1,255}$/', (string) $id ) ) {
		return new WP_Error( 'lean_wpcom_account' );
	}
	$name = $me['preferred_username'] ?? $me['name'] ?? '';
	return array( 'id' => (string) $id, 'name' => ( is_string( $name ) ? sanitize_text_field( $name ) : '' ) ?: (string) $id );
}

/**
 * Adds what happened at WordPress.com to the sign-in form.
 *
 * @param WP_Error $errors Messages of the form.
 */
function explain( $errors ) {
	$message = sent( $_GET, 'lean_wpcom' );
	$pending = 'new' === $message ? recall( PENDING, sent( $_COOKIE, PENDING ), false ) : array();
	if ( $pending ) {
		/* translators: %s: WordPress.com username. */
		$errors->add( 'lean_wpcom', sprintf( esc_html__( 'The WordPress.com account %s is not connected to a user of this site yet. Sign in with your password once to connect it.' ), '<strong>' . esc_html( $pending['name'] ) . '</strong>' ), 'message' );
		return $errors;
	}
	$texts = array(
		'new'     => __( 'That took too long. Start again.' ),
		'expired' => __( 'That took too long. Start again.' ),
		'denied'  => __( 'You did not allow this at WordPress.com. You can sign in with your password.' ),
		'failed'  => __( 'WordPress.com could not sign you in. Try again, or sign in with your password.' ),
		'refused' => __( 'This user may not sign in.' ),
	);
	if ( isset( $texts[ $message ] ) ) {
		$errors->add( 'lean_wpcom', esc_html( $texts[ $message ] ) );
	}
	return $errors;
}

/** Connects the account that waited for a password. */
function connect_after_password( $login, $user ): void {
	$account = recall( PENDING, sent( $_POST, PENDING ), true );
	if ( $account && $user instanceof WP_User ) {
		connect( $user->ID, $account );
	}
}

function to_account_page( string $message ): void {
	wp_safe_redirect( add_query_arg( 'lean_wpcom', $message, login_address( 'lean_wpcom_account' ) ) );
	exit;
}

/** The page where a user connects or disconnects an account. It is part of sign-in, so that it works without an admin. */
function account_page(): void {
	nocache_headers();
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( login_address( 'lean_wpcom_account' ) ) );
		exit;
	}
	$user = wp_get_current_user();
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		check_admin_referer( 'lean_wpcom_account' );
		delete_user_meta( $user->ID, ACCOUNT );
		delete_user_meta( $user->ID, NAME );
		to_account_page( 'disconnected' );
	}

	$texts   = array(
		'connected'    => __( 'Connected. You can now sign in with WordPress.com.' ),
		'disconnected' => __( 'Disconnected. Sign in with your password from now on.' ),
		'taken'        => __( 'That WordPress.com account is connected to another user of this site.' ),
		'denied'       => __( 'You did not allow this at WordPress.com, so nothing changed.' ),
		'failed'       => __( 'WordPress.com did not answer as expected, so nothing changed. Try again.' ),
	);
	$message = $texts[ sent( $_GET, 'lean_wpcom' ) ] ?? '';
	$name    = $user->get( ACCOUNT ) ? $user->get( NAME ) : '';

	login_header( __( 'WordPress.com account' ), $message ? '<p class="message">' . esc_html( $message ) . '</p>' : '' );
	?>
	<form method="post" action="<?php echo esc_url( login_address( $name ? 'lean_wpcom_account' : 'lean_wpcom' ) ); ?>">
		<?php wp_nonce_field( 'lean_wpcom_account' ); ?>
		<p style="margin-bottom:16px">
			<?php
			echo esc_html(
				$name
					/* translators: 1: username on this site, 2: WordPress.com username. */
					? sprintf( __( '%1$s is connected to the WordPress.com account %2$s.' ), $user->user_login, $name )
					/* translators: %s: username on this site. */
					: sprintf( __( 'Connect a WordPress.com account to %s, and use it to sign in here. Your password keeps working.' ), $user->user_login )
			);
			?>
		</p>
		<button class="button button-large<?php echo $name ? '' : ' button-primary'; ?>" style="float:none"><?php echo esc_html( $name ? __( 'Disconnect' ) : __( 'Connect WordPress.com' ) ); ?></button>
	</form>
	<?php
	login_footer();
	exit;
}

/**
 * @param WP_User $user The user of the profile screen.
 */
function show_in_profile( $user ): void {
	echo '<h2>' . esc_html__( 'WordPress.com' ) . '</h2><p><a href="' . esc_url( login_address( 'lean_wpcom_account' ) ) . '">'
		. esc_html( $user->get( ACCOUNT ) ? __( 'Manage your connected WordPress.com account' ) : __( 'Sign in with a WordPress.com account' ) ) . '</a></p>';
}

/** Lets the installer lead the new owner to the page above. */
function add_setup_step( $steps ) {
	$steps[] = array(
		'title' => 'Sign in with WordPress.com',
		'text'  => 'Connect your WordPress.com account to use it here. Your password keeps working.',
		'label' => 'Connect WordPress.com',
		'url'   => login_address( 'lean_wpcom_account' ),
	);
	return $steps;
}
