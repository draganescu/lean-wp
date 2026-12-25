<?php
/**
 * Plugin Name:       WordPress.com sign-in
 * Description:       Sign in with a WordPress.com account. Once an administrator has connected one, the site takes no passwords, unless Local sign-in was chosen too.
 * Version:           0.1.0
 * Update URI:        https://github.com/draganescu/lean-wp
 * Requires at least: 7.2
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 *
 * A WordPress.com account opens only the user that it is connected to. A user connects one while signed in,
 * by entering the password once after coming back from WordPress.com, or with a link that the site sends by email.
 * The email address at WordPress.com is never compared.
 *
 * To let passwords in again: wp option update lean_password_sign_in 1. Without WP-CLI, rename the folder of this plugin.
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
const LOCAL   = 'lean_password_sign_in'; // Option: passwords work next to WordPress.com. Setup sets it for Local sign-in.
const VISIT   = 'lean_wpcom_visit';   // Cookie: ties a trip to WordPress.com to this browser.
const PENDING = 'lean_wpcom_pending'; // Cookie and form field: an account that waits for a password.
const INVITE  = 'lean_wpcom_invite';  // Cookie and form field: a user who came with a link from an email.
const MINUTES = 10 * MINUTE_IN_SECONDS;

add_action( 'login_form', __NAMESPACE__ . '\show_button' );
add_action( 'login_form_lean_wpcom', __NAMESPACE__ . '\leave' );
add_action( 'login_form_lean_wpcom_claim', __NAMESPACE__ . '\leave' );
add_action( 'login_form_lean_wpcom_return', __NAMESPACE__ . '\come_back' );
add_action( 'login_form_lean_wpcom_account', __NAMESPACE__ . '\account_page' );
add_filter( 'wp_login_errors', __NAMESPACE__ . '\explain' );
add_action( 'wp_login', __NAMESPACE__ . '\connect_after_password', 10, 2 );
add_action( 'show_user_profile', __NAMESPACE__ . '\show_in_profile' );
add_filter( 'authenticate', __NAMESPACE__ . '\refuse_passwords', 1, 2 );
add_filter( 'wp_login_errors', __NAMESPACE__ . '\sign_in_page', PHP_INT_MAX );
add_action( 'login_form_lostpassword', __NAMESPACE__ . '\link_page' );
add_action( 'login_form_retrievepassword', __NAMESPACE__ . '\link_page' );
add_action( 'validate_password_reset', __NAMESPACE__ . '\invite_page', 10, 2 );
add_filter( 'retrieve_password_title', __NAMESPACE__ . '\link_title' );
add_filter( 'retrieve_password_message', __NAMESPACE__ . '\link_message', 10, 3 );
add_filter( 'wp_new_user_notification_email', __NAMESPACE__ . '\welcome_message' );
add_filter( 'show_password_fields', __NAMESPACE__ . '\show_password_fields' );
add_filter( 'lean_setup_claim', __NAMESPACE__ . '\offer_claim' );
add_filter( 'lean_setup_next_steps', __NAMESPACE__ . '\add_setup_step' );

function login_address( string $action ): string {
	return site_url( "wp-login.php?action=$action", 'login' );
}

/** Whether WordPress.com is the only way in. An administrator has to be connected first, so that nobody is locked out. */
function only_wpcom(): bool {
	return ! get_option( LOCAL )
		&& (bool) get_users( array( 'role' => 'administrator', 'meta_key' => ACCOUNT, 'meta_compare' => 'EXISTS', 'number' => 1, 'fields' => 'ID' ) );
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

/**
 * Stops passwords wherever WordPress takes them, also in XML-RPC and in forms of plugins.
 * Application passwords still work for programs: they are long and random.
 *
 * @param WP_User|WP_Error|null $user
 */
function refuse_passwords( $user, $username ) {
	if ( '' === (string) $username || ! only_wpcom() ) {
		return $user;
	}
	remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
	remove_filter( 'authenticate', 'wp_authenticate_email_password', 20 );
	return $user ?? new WP_Error( 'lean_wpcom_only', esc_html__( 'This site does not take passwords. Sign in with WordPress.com.' ) );
}

/**
 * Shows the sign-in page without a password form. WordPress has no other place to leave the form out.
 *
 * @param WP_Error $errors Messages of the form.
 */
function sign_in_page( $errors ) {
	// The page that says that an email was sent uses the same filter.
	if ( isset( $_GET['checkemail'] ) || ! only_wpcom() ) {
		return $errors;
	}
	// WordPress.com does not open in the small window that asks to sign in again, so it gets its own tab.
	$small = isset( $_REQUEST['interim-login'] );
	login_header( __( 'Log In' ), '', $errors );
	?>
	<form action="<?php echo esc_url( site_url( 'wp-login.php', 'login' ) ); ?>"<?php echo $small ? ' target="_blank"' : ''; ?>>
		<input type="hidden" name="action" value="lean_wpcom">
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $small ? '' : sent( $_REQUEST, 'redirect_to' ) ); ?>">
		<button class="button button-primary button-large" style="float:none;width:100%"><?php esc_html_e( 'Continue with WordPress.com' ); ?></button>
	</form>
	<?php if ( ! $small ) : ?>
		<p id="nav"><a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'First time here, or a new WordPress.com account?' ); ?></a></p>
	<?php endif; ?>
	<?php
	login_footer();
	exit;
}

/** Sends a user the link that connects an account. It takes the place of "Lost your password?". */
function link_page(): void {
	if ( ! only_wpcom() ) {
		return;
	}
	nocache_headers();
	// WordPress leads here from a link that is old or was used.
	$errors = '' === sent( $_GET, 'error' ) ? null : new WP_Error( 'lean_wpcom_link', esc_html__( 'That link no longer works. Get a new one.' ) );
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		$errors = retrieve_password();
		if ( ! is_wp_error( $errors ) ) {
			wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
			exit;
		}
	}
	login_header( __( 'Connect WordPress.com' ), '<p class="message">' . esc_html__( 'Get a link by email that connects your WordPress.com account to your user on this site.' ) . '</p>', $errors );
	?>
	<form method="post" action="<?php echo esc_url( login_address( 'lostpassword' ) ); ?>">
		<p>
			<label for="user_login"><?php esc_html_e( 'Username or Email Address' ); ?></label>
			<input type="text" name="user_login" id="user_login" class="input" size="20" autocapitalize="off" autocomplete="username" required>
		</p>
		<button class="button button-primary button-large" style="float:none"><?php esc_html_e( 'Send the link' ); ?></button>
	</form>
	<p id="nav"><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Log in' ); ?></a></p>
	<?php
	login_footer( 'user_login' );
	exit;
}

/**
 * Connects an account where WordPress would ask for a new password. The link from the email has been checked here.
 *
 * @param WP_Error         $errors
 * @param WP_User|WP_Error $user
 */
function invite_page( $errors, $user ): void {
	if ( ! $user instanceof WP_User || ! only_wpcom() ) {
		return;
	}
	$secret = remember( INVITE, array( 'user' => $user->ID ) );
	login_header( __( 'Connect WordPress.com' ) );
	?>
	<form method="post" action="<?php echo esc_url( login_address( 'lean_wpcom' ) ); ?>">
		<input type="hidden" name="<?php echo esc_attr( INVITE ); ?>" value="<?php echo esc_attr( $secret ); ?>">
		<?php /* translators: %s: username on this site. */ ?>
		<p style="margin-bottom:16px"><?php echo esc_html( sprintf( __( 'Connect a WordPress.com account to %s, and use it to sign in here.' ), $user->user_login ) ); ?></p>
		<button class="button button-primary button-large" style="float:none"><?php esc_html_e( 'Connect WordPress.com' ); ?></button>
	</form>
	<?php
	login_footer();
	exit;
}

function link_title( $title ) {
	/* translators: %s: site title. */
	return only_wpcom() ? sprintf( __( '[%s] Connect your WordPress.com account' ), wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) ) : $title;
}

function link_message( $message, $key, $login ) {
	if ( ! only_wpcom() ) {
		return $message;
	}
	/* translators: 1: username, 2: site address. */
	return sprintf( __( 'Someone asked for a link that connects a WordPress.com account to the user %1$s on %2$s.' ), $login, home_url( '/' ) ) . "\r\n\r\n"
		. __( 'If this was not you, ignore this email and nothing will happen.' ) . "\r\n\r\n"
		. add_query_arg( array( 'key' => $key, 'login' => rawurlencode( $login ) ), login_address( 'rp' ) ) . "\r\n";
}

/** The email to a new user has the same link. */
function welcome_message( $email ) {
	if ( only_wpcom() ) {
		$email['message'] = str_replace( __( 'To set your password, visit the following address:' ), __( 'To connect your WordPress.com account, visit the following address:' ), $email['message'] );
	}
	return $email;
}

function show_password_fields( $show ) {
	return $show && ! only_wpcom();
}

/** Sends the browser to WordPress.com. */
function leave(): void {
	nocache_headers();
	$user    = 0;
	$invited = false;
	$claim   = 'lean_wpcom_claim' === sent( $_REQUEST, 'action' );
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		$invite = recall( INVITE, sent( $_POST, INVITE ), true );
		if ( $invite ) {
			$user    = $invite['user'];
			$invited = true;
		} else {
			check_admin_referer( 'lean_wpcom_account' );
			$user = get_current_user_id();
		}
	}
	$redirect_to = sent( $_REQUEST, 'redirect_to' );
	$client      = client();
	if ( is_wp_error( $client ) ) {
		$claim ? to_setup( false ) : to_login( 'failed', $redirect_to );
	}

	$verifier = bin2hex( random_bytes( 32 ) );
	$state    = remember( VISIT, compact( 'user', 'invited', 'claim', 'redirect_to', 'verifier' ) );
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
	if ( $visit['claim'] ) {
		to_setup( ! is_wp_error( $account ) && claim( $account ) );
	}
	if ( is_wp_error( $account ) ) {
		$problem = 'access_denied' === sent( $_GET, 'error' ) ? 'denied' : 'failed';
		$visit['user'] && ! $visit['invited'] ? to_account_page( $problem ) : to_login( $problem, $visit['redirect_to'] );
	}

	if ( $visit['invited'] ) {
		if ( ! connect( $visit['user'], $account ) ) {
			to_login( 'taken' );
		}
		// The link in the email works once.
		wp_update_user( array( 'ID' => $visit['user'], 'user_activation_key' => '' ) );
	} elseif ( $visit['user'] ) {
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
	$only    = '' !== $message && only_wpcom();
	if ( $pending ) {
		$text = $only
			/* translators: %s: WordPress.com username. */
			? esc_html__( 'The WordPress.com account %s is not connected to a user of this site yet. If you have a user here, get a link by email to connect it.' )
			/* translators: %s: WordPress.com username. */
			: esc_html__( 'The WordPress.com account %s is not connected to a user of this site yet. Sign in with your password once to connect it.' );
		$errors->add( 'lean_wpcom', sprintf( $text, '<strong>' . esc_html( $pending['name'] ) . '</strong>' ), 'message' );
		return $errors;
	}
	$texts = array(
		'new'     => __( 'That took too long. Start again.' ),
		'expired' => __( 'That took too long. Start again.' ),
		'denied'  => $only ? __( 'You did not allow this at WordPress.com.' ) : __( 'You did not allow this at WordPress.com. You can sign in with your password.' ),
		'failed'  => $only ? __( 'WordPress.com could not sign you in. Try again in a few minutes.' ) : __( 'WordPress.com could not sign you in. Try again, or sign in with your password.' ),
		'taken'   => __( 'That WordPress.com account is connected to another user of this site.' ),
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
		'connected'    => only_wpcom() ? __( 'Connected. Sign in with WordPress.com from now on. This site takes no passwords.' ) : __( 'Connected. You can now sign in with WordPress.com.' ),
		'disconnected' => only_wpcom() ? __( 'Disconnected. Connect an account before you sign out, or get a link by email later.' ) : __( 'Disconnected. Sign in with your password from now on.' ),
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
					: sprintf( __( 'Connect a WordPress.com account to %s, and use it to sign in here.' ), $user->user_login ) . ' ' . password_note( $user )
			);
			?>
		</p>
		<button class="button button-large<?php echo $name ? '' : ' button-primary'; ?>" style="float:none"><?php echo esc_html( $name ? __( 'Disconnect' ) : __( 'Connect WordPress.com' ) ); ?></button>
	</form>
	<?php
	login_footer();
	exit;
}

/** What connecting an account means for passwords. */
function password_note( WP_User $user ): string {
	if ( get_option( LOCAL ) || ( ! only_wpcom() && ! in_array( 'administrator', $user->roles, true ) ) ) {
		return __( 'Your password keeps working.' );
	}
	return only_wpcom() ? '' : __( 'After that, nobody can sign in here with a password.' );
}

/**
 * @param WP_User $user The user of the profile screen.
 */
function show_in_profile( $user ): void {
	echo '<h2>' . esc_html__( 'WordPress.com' ) . '</h2><p><a href="' . esc_url( login_address( 'lean_wpcom_account' ) ) . '">'
		. esc_html( $user->get( ACCOUNT ) ? __( 'Manage your connected WordPress.com account' ) : __( 'Sign in with a WordPress.com account' ) ) . '</a></p>';
}

/** Lets the installer give a new site to the person with an account, so that they need no password. */
function offer_claim( $claim ) {
	$claim['password'] = $claim['password'] && get_option( LOCAL );
	$claim['links'][]  = array( 'label' => __( 'Continue with WordPress.com' ), 'url' => login_address( 'lean_wpcom_claim' ) );
	return $claim;
}

/** Makes the person the owner. The installer checks that this browser may do that, and signs the new user in. */
function claim( array $account ): bool {
	$owner = apply_filters( 'lean_setup_owner', null, sanitize_user( $account['name'], true ) ?: 'owner' );
	return $owner instanceof WP_User && connect( $owner->ID, $account );
}

/** Goes back to the installer, which finishes or offers another way. */
function to_setup( bool $claimed ): void {
	wp_safe_redirect( site_url( $claimed ? '/' : '/?setup-problem' ) );
	exit;
}

/** Lets the installer lead the new owner to the page above. */
function add_setup_step( $steps ) {
	if ( wp_get_current_user()->get( ACCOUNT ) ) {
		return $steps;
	}
	$steps[] = array(
		'title' => 'Sign in with WordPress.com',
		'text'  => 'Connect your WordPress.com account to use it here. ' . password_note( wp_get_current_user() ),
		'label' => 'Connect WordPress.com',
		'url'   => login_address( 'lean_wpcom_account' ),
	);
	return $steps;
}
