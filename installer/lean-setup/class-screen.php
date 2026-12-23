<?php

namespace Lean\Setup;

/**
 * The setup screen and the calls it makes. Only the browser that started setup gets in.
 */
class Screen {
	const COOKIE = 'lean_setup';

	public function __construct( private State $state, private Tools $tools ) {}

	public function page(): void {
		$state = $this->state->get();
		$owner = $state['owner_key'] ? $state['owner_key'] : config()['setup_key'];
		if ( isset( $_GET['setup-key'] ) && $owner && hash_equals( $owner, (string) $_GET['setup-key'] ) ) {
			$this->let_in( $owner );
			header( 'Location: ' . base_path() );
			respond( 302 );
		}

		$view = $owner ? ( $this->is_owner( $state ) ? 'setup' : 'locked' ) : 'start';
		if ( 'locked' === $view ) {
			http_response_code( 403 );
		}
		$nonce = bin2hex( random_bytes( 12 ) );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		header( "Content-Security-Policy: default-src 'none'; connect-src 'self'; script-src 'nonce-$nonce'; style-src 'nonce-$nonce'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'" );
		require __DIR__ . '/screen.php';
	}

	public function api( string $action ): void {
		// Another site's page cannot send this header without asking this server first.
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || '1' !== ( $_SERVER['HTTP_X_LEAN_SETUP'] ?? '' ) ) {
			respond( 405, array( 'error' => 'Not allowed.' ) );
		}
		$data = json_decode( (string) file_get_contents( 'php://input' ), true );
		$data = is_array( $data ) ? $data : array();

		try {
			if ( 'start' === $action ) {
				$this->start( $data );
				respond( 200, array( 'started' => true ) );
			} elseif ( ! $this->is_owner( $this->state->get() ) ) {
				respond( 403, array( 'error' => 'Another browser started this setup.' ) );
			}
			switch ( $action ) {
				case 'state':
					break;
				case 'search':
					respond( 200, $this->tools->search( $data ) );
				case 'update':
					$this->tools->update( $data );
					break;
				case 'approve':
					$this->tools->approve( (string) ( $data['name'] ?? '' ), ! empty( $data['on'] ) );
					break;
				case 'agent-access':
					$this->tools->agent_access( ! empty( $data['on'] ) );
					break;
				case 'run':
					$this->tools->run();
					break;
				case 'claim':
					respond( 200, $this->claim( $data ) );
				default:
					respond( 404, array( 'error' => 'Unknown action.' ) );
			}
			respond( 200, $this->view() );
		} catch ( Setup_Error $error ) {
			respond( 400, array( 'error' => $error->getMessage() ) );
		}
	}

	private function start( array $data ): void {
		$url = is_string( $data['url'] ?? null ) ? $data['url'] : '';
		// The browser knows the public address better than PHP does behind a proxy.
		if ( ! preg_match( '~^https?://[^/?#@\s]+~', $url ) || strtolower( (string) preg_replace( '~^https?://([^/]+).*$~', '$1', $url ) ) !== strtolower( $_SERVER['HTTP_HOST'] ?? '' ) ) {
			throw new Setup_Error( 'The address in the browser does not match the address this server was asked for.' );
		}
		$url   = preg_replace( '~^(https?://[^/]+).*$~', '$1', $url ) . base_path();
		$state = $this->state->update(
			function ( $state ) use ( $url ) {
				$expected = $state['owner_key'] ? $state['owner_key'] : config()['setup_key'];
				if ( $expected && ! $this->has_key( $expected ) ) {
					throw new Setup_Error( 'Another browser started this setup.' );
				}
				$state['owner_key'] = $expected ? $expected : bin2hex( random_bytes( 24 ) );
				$state['agent_key'] = $state['agent_key'] ? $state['agent_key'] : bin2hex( random_bytes( 24 ) );
				$state['site_url']  = $state['site_url'] ? $state['site_url'] : $url;
				return $state;
			}
		);
		$this->let_in( $state['owner_key'] );
	}

	/** Everything the screen shows. */
	private function view(): array {
		$state = $this->state->get();
		$plan  = $this->tools->blueprint();
		$parts = $this->tools->plan->release->manifest()['parts'];
		return $this->tools->status() + $plan + array(
			'mcp_url'   => $state['site_url'] . '?setup-mcp=' . $state['agent_key'],
			'setup_url' => $state['site_url'] . '?setup-key=' . $state['owner_key'],
			'agent'     => $state['agent_seen'] ? array( 'name' => $state['agent_name'], 'ago' => time() - $state['agent_seen'] ) : null,
			'choices'   => $state['choices'],
			'approved'  => $state['approved'],
			'themes'    => array_map( fn( $part ) => $part['title'], array_filter( $parts, fn( $part ) => 'theme' === $part['type'] ) ),
		);
	}

	/** Gives the finished site its owner and removes setup. WordPress is loaded here. */
	private function claim( array $data ): array {
		$state = $this->state->get();
		if ( 'done' !== $state['phase'] || ! function_exists( 'wp_insert_user' ) ) {
			throw new Setup_Error( 'WordPress is not installed yet. Try again in a moment.' );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$email    = is_string( $data['email'] ?? null ) ? sanitize_email( $data['email'] ) : '';
		$login    = is_string( $data['username'] ?? null ) ? sanitize_user( $data['username'], true ) : '';
		$password = is_string( $data['password'] ?? null ) ? $data['password'] : '';
		if ( ! is_email( $email ) ) {
			throw new Setup_Error( 'Enter an email address.' );
		}
		if ( '' === $login || $login !== $data['username'] ) {
			throw new Setup_Error( 'Use only plain letters, numbers, spaces and . - _ @ in the username.' );
		}
		if ( strlen( $password ) < 12 ) {
			throw new Setup_Error( 'Use at least 12 characters for the password.' );
		}

		$temporary = get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) );
		$owner     = wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => wp_slash( $password ),
				'user_email' => $email,
				'role'       => 'administrator',
			)
		);
		if ( is_wp_error( $owner ) ) {
			throw new Setup_Error( wp_strip_all_tags( $owner->get_error_message() ) );
		}
		foreach ( $temporary as $user ) {
			wp_delete_user( (int) $user, $owner );
		}
		update_option( 'admin_email', $email );
		wp_set_current_user( $owner );
		wp_set_auth_cookie( $owner, true );

		$has_admin = is_file( ABSPATH . 'wp-admin/index.php' );
		$out       = array(
			'site_url'  => home_url( '/' ),
			'admin_url' => $has_admin ? admin_url() : '',
			'theme'     => '' !== $state['choices']['theme'],
		);
		if ( $state['agent_access'] ) {
			$out['agent'] = array( 'url' => rest_url( 'mcp/mcp-adapter-default-server' ), 'username' => $login, 'password' => '' );
			if ( wp_is_application_passwords_available_for_user( $owner ) ) {
				$created = \WP_Application_Passwords::create_new_application_password( $owner, array( 'name' => 'Agent, created at setup' ) );
				if ( ! is_wp_error( $created ) ) {
					$out['agent']['password'] = \WP_Application_Passwords::chunk_password( $created[0] );
				}
			}
		}

		// Both keys stop working here.
		setcookie( self::COOKIE, '', array( 'expires' => 1, 'path' => base_path() ) );
		wp_delete_file( WPMU_PLUGIN_DIR . '/lean-setup-claim.php' );
		$this->remove( __DIR__ );
		return $out;
	}

	private function remove( string $folder ): void {
		$entries = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $entries as $entry ) {
			$entry->isDir() && ! $entry->isLink() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
		}
		rmdir( $folder );
	}

	private function is_owner( array $state ): bool {
		return $this->has_key( $state['owner_key'] ? $state['owner_key'] : config()['setup_key'] );
	}

	private function has_key( string $key ): bool {
		return '' !== $key && is_string( $_COOKIE[ self::COOKIE ] ?? null ) && hash_equals( $key, $_COOKIE[ self::COOKIE ] );
	}

	private function let_in( string $key ): void {
		$https = 'on' === strtolower( $_SERVER['HTTPS'] ?? '' ) || 'https' === ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' );
		setcookie(
			self::COOKIE,
			$key,
			array( 'expires' => time() + 30 * 86400, 'path' => base_path(), 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax' )
		);
	}
}
