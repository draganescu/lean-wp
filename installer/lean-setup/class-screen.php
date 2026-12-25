<?php

namespace Lean\Setup;

/**
 * The setup screen and the calls it makes. Only the browser of the owner gets in: the one that
 * started setup, or the one that used the claim link of a setup that an agent started.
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

		$has_link = isset( $_GET['setup-claim'] );
		if ( $this->is_owner( $state ) ) {
			$view = 'setup';
		} elseif ( $state['claim_key'] && $has_link ) {
			$view = 'claim';
		} else {
			$view = $owner || $state['claim_key'] ? 'locked' : 'start';
		}
		// Browsers ask for HTML by name. Agents and command-line tools get the instructions alone.
		if ( 'start' === $view && ! str_contains( $_SERVER['HTTP_ACCEPT'] ?? '', 'text/html' ) ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Cache-Control: no-store' );
			echo $this->instructions();
			return;
		}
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
			} elseif ( 'take' === $action ) {
				$this->take( is_string( $data['key'] ?? null ) ? $data['key'] : '' );
				respond( 200, array( 'taken' => true ) );
			} elseif ( ! $this->is_owner( $this->state->get() ) ) {
				respond( 403, array( 'error' => 'Another browser started this setup.' ) );
			}
			switch ( $action ) {
				case 'state':
					break;
				case 'search':
					respond( 200, $this->tools->search( $data ) );
				case 'update':
					$this->tools->update( $data, true );
					break;
				case 'database':
					$this->tools->database( $data, true );
					break;
				case 'approve':
					$this->tools->approve( (string) ( $data['name'] ?? '' ), ! empty( $data['on'] ) );
					break;
				case 'run':
					$this->tools->run();
					break;
				case 'email':
					$this->keep_email( $data );
					respond( 200, array( 'kept' => true ) );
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

	/** What an agent reads when it opens the address of a new site. */
	private function instructions(): string {
		$secure  = is_https() || 'https' === forwarded_scheme();
		$address = ( $secure ? 'https://' : 'http://' ) . preg_replace( '~[^a-z0-9.:\[\]-]~i', '', $_SERVER['HTTP_HOST'] ?? '' ) . base_path();
		return <<<TEXT
			This address sets up a new WordPress site. Nobody has started it yet.

			If you are an AI agent and a person asked you to set up a site here:

			1. Start the setup. Send the address as you opened it, with https if you used https:

			   curl -d 'url=$address' '$address?setup-new'

			   The answer has "tools", "claim" and "next". It is shown only once, so keep it.
			2. Ask the person what the site is for. Plan it with "tools", which "next" explains. Show them the plan, and install it when they agree.
			3. Give the person the link in "claim". It makes them the owner of the site. Do not open it yourself, and do not show it to anyone else.

			If you cannot send requests, ask the person to open this address, press Start setup and add the address they see there to you as a connector.

			TEXT;
	}

	/** Starts a setup for an agent, which gives the claim link to its person. */
	public function start_for_agent(): void {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			header( 'Allow: POST' );
			respond( 405, array( 'error' => 'Send a POST request with the address of the site as url.' ) );
		}
		// Browsers name the page that sends a request. No web page may start a setup behind the back of its visitor.
		if ( isset( $_SERVER['HTTP_ORIGIN'] ) ) {
			respond( 403, array( 'error' => 'A web page cannot start a setup this way. Open the address of the site and press Start.' ) );
		}
		$data = $_POST ? $_POST : json_decode( (string) file_get_contents( 'php://input' ), true );
		$host = config()['setup_key'];
		if ( $host && ! ( is_string( $_GET['setup-key'] ?? null ) && hash_equals( $host, $_GET['setup-key'] ) ) ) {
			respond( 403, array( 'error' => 'The host of this site has the key to its setup.' ) );
		}

		try {
			$address = $this->address( is_array( $data ) ? $data : array() );
			$state   = $this->state->update(
				function ( $state ) use ( $address ) {
					if ( $state['owner_key'] || $state['agent_key'] ) {
						throw new Setup_Error( 'Somebody already started this setup.' );
					}
					$state['agent_key'] = bin2hex( random_bytes( 24 ) );
					$state['claim_key'] = bin2hex( random_bytes( 24 ) );
					return array_merge( $state, $address );
				}
			);
		} catch ( Setup_Error $error ) {
			respond( 400, array( 'error' => $error->getMessage() ) );
		}
		$tools = $state['site_url'] . '?setup-mcp=' . $state['agent_key'];
		respond(
			201,
			array(
				'site'  => $state['site_url'],
				'tools' => $tools,
				// Browsers do not send what follows the #, so the key stays out of the logs of servers.
				'claim' => $state['site_url'] . '?setup-claim#' . $state['claim_key'],
				'next'  => Tools::instructions()
					. " \"tools\" is an MCP server. If you cannot add one, send it plain requests. This one lists the tools: curl -d '{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/list\"}' '$tools'"
					. ' To call a tool, use the method tools/call with params such as {"name":"catalog_search","arguments":{}}.',
			)
		);
	}

	/**
	 * Makes this browser the owner of a setup that an agent started. The claim link works only once,
	 * so if somebody else used it, the person sees that.
	 */
	private function take( string $key ): void {
		$state = $this->state->update(
			function ( $state ) use ( $key ) {
				if ( ! $state['claim_key'] || ! hash_equals( $state['claim_key'], $key ) ) {
					throw new Setup_Error( 'This link does not work. It is not complete, or somebody already used it.' );
				}
				$state['claim_key'] = '';
				$state['owner_key'] = bin2hex( random_bytes( 24 ) );
				return $state;
			}
		);
		$this->let_in( $state['owner_key'] );
	}

	/**
	 * Checks the address of the site that the caller sees, which PHP cannot know behind a proxy.
	 *
	 * @return array{site_url: string, proxy: string}
	 */
	private function address( array $data ): array {
		$url = is_string( $data['url'] ?? null ) ? $data['url'] : '';
		if ( ! preg_match( '~^https?://[^/?#@\s]+~', $url ) || strtolower( (string) preg_replace( '~^https?://([^/]+).*$~', '$1', $url ) ) !== strtolower( $_SERVER['HTTP_HOST'] ?? '' ) ) {
			throw new Setup_Error( 'The url has to be the address of this site, as you opened it.' );
		}
		if ( ! config()['setup_key'] && $this->may_be_rebound() ) {
			throw new Setup_Error( 'This server runs on this computer. Open it as localhost, or set setup_key in lean-setup/config.php.' );
		}
		$proxy = '';
		if ( ! is_https() && str_starts_with( strtolower( $url ), 'https:' ) ) {
			$proxy = 'https' === forwarded_scheme() ? 'header' : 'always';
		}
		return array(
			'site_url' => preg_replace( '~^(https?://[^/]+).*$~', '$1', $url ) . base_path(),
			'proxy'    => $proxy,
		);
	}

	private function start( array $data ): void {
		$address = $this->address( $data );
		$state   = $this->state->update(
			function ( $state ) use ( $address ) {
				$expected = $state['owner_key'] ? $state['owner_key'] : config()['setup_key'];
				if ( ( $expected || $state['claim_key'] ) && ! $this->has_key( $expected ) ) {
					throw new Setup_Error( 'Somebody else started this setup.' );
				}
				$state['owner_key'] = $expected ? $expected : bin2hex( random_bytes( 24 ) );
				$state['agent_key'] = $state['agent_key'] ? $state['agent_key'] : bin2hex( random_bytes( 24 ) );
				// The owner may move from a preview address to the real one while planning.
				return 'planning' === $state['phase'] ? array_merge( $state, $address ) : $state;
			}
		);
		$this->let_in( $state['owner_key'] );
	}

	/**
	 * Whether a page on the internet may have pointed its own name at this computer to take over the setup.
	 * Nobody can register the names that are allowed here.
	 */
	private function may_be_rebound(): bool {
		$local = in_array( $_SERVER['REMOTE_ADDR'] ?? '', array( '127.0.0.1', '::1' ), true );
		$proxy = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) || isset( $_SERVER['HTTP_FORWARDED'] ) || isset( $_SERVER['HTTP_X_REAL_IP'] );
		$host  = strtolower( (string) preg_replace( '~:\d+$~', '', $_SERVER['HTTP_HOST'] ?? '' ) );
		return $local && ! $proxy
			&& ! filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP )
			&& ! preg_match( '~^[^.]+$|\.(localhost|test|local|internal)$~', $host );
	}

	/** Everything the screen shows. */
	private function view(): array {
		$plan  = $this->tools->blueprint();
		$state = $this->state->get();
		$parts = $this->tools->plan->release->manifest()['parts'];
		$status = $this->tools->status();
		/**
		 * How a person can become the owner. A sign-in plugin adds a link to its service, as label and url, and says
		 * whether the site takes passwords. When the person comes back, it asks lean_setup_owner for the user.
		 */
		$claim = 'done' === $status['phase'] ? apply_filters( 'lean_setup_claim', array( 'password' => true, 'links' => array() ) ) : null;
		return $status + $plan + array(
			'claim'     => $claim,
			'signed_in' => (bool) $state['owner_id'],
			'mcp_url'   => $state['site_url'] . '?setup-mcp=' . $state['agent_key'],
			'setup_url' => $state['site_url'] . '?setup-key=' . $state['owner_key'],
			'agent'     => $state['agent_seen'] ? array( 'name' => $state['agent_name'], 'ago' => time() - $state['agent_seen'] ) : null,
			'choices'   => $state['choices'],
			'approved'  => $state['approved'],
			'groups'    => $this->tools->plan->release->manifest()['groups'],
			'themes'    => array_map( fn( $part ) => $part['title'], array_filter( $parts, fn( $part ) => 'theme' === $part['type'] ) ),
		);
	}

	/** Gives the finished site its owner and removes setup. WordPress is loaded here. */
	private function claim( array $data ): array {
		// Waits until the run has cleaned up, and lets one claim in at a time.
		$lock = fopen( __DIR__ . '/run.lock', 'c' );
		$lock && flock( $lock, LOCK_EX );

		$state = $this->state->get();
		if ( 'done' !== $state['phase'] || ! function_exists( 'wp_insert_user' ) ) {
			throw new Setup_Error( 'WordPress is not installed yet. Try again in a moment.' );
		}
		$owner = $state['owner_id'];
		if ( ! $owner || ! get_userdata( $owner ) ) {
			$owner = $this->owner_with_password( $data )->ID;
		}
		wp_set_current_user( $owner );

		$this->use_addresses( (string) ( $data['addresses'] ?? '' ) );

		$out = array(
			'site_url'  => home_url( '/' ),
			'admin_url' => lean_admin_url(),
			'theme'     => '' !== $state['choices']['theme'],
			// A plugin adds what the owner should do now, as title, text, label and url.
			'next'      => apply_filters( 'lean_setup_next_steps', array() ),
		);
		if ( $this->tools->plan->lets_agents_in( $state['choices']['plugins'] ) ) {
			$out['agent'] = array( 'url' => rest_url( 'mcp/mcp-adapter-default-server' ), 'username' => wp_get_current_user()->user_login, 'password' => '' );
			// Agents find out how to sign in at /.well-known/, which some servers keep for themselves.
			$out['agent']['oauth'] = ! empty( $data['well_known'] ) && class_exists( 'WP\OAuth\Server' ) && \WP\OAuth\Server::is_available();
			if ( ! $out['agent']['oauth'] && wp_is_application_passwords_available_for_user( $owner ) ) {
				$created = \WP_Application_Passwords::create_new_application_password( $owner, array( 'name' => 'Agent, created at setup' ) );
				if ( ! is_wp_error( $created ) ) {
					$out['agent']['password'] = \WP_Application_Passwords::chunk_password( $created[0] );
				}
			}
		}

		// All keys stop working here.
		setcookie( self::COOKIE, '', array( 'expires' => 1, 'path' => base_path() ) );
		wp_delete_file( WPMU_PLUGIN_DIR . '/lean-setup-claim.php' );
		$this->remove( __DIR__ );
		return $out;
	}

	private function email( array $data ): string {
		$email = is_string( $data['email'] ?? null ) ? sanitize_email( $data['email'] ) : '';
		if ( ! is_email( $email ) ) {
			throw new Setup_Error( 'Enter an email address.' );
		}
		return $email;
	}

	/** Keeps the email address of the owner, who goes to another service to sign in. */
	private function keep_email( array $data ): void {
		if ( 'done' !== $this->state->get()['phase'] || ! function_exists( 'is_email' ) ) {
			throw new Setup_Error( 'WordPress is not installed yet. Try again in a moment.' );
		}
		$email = $this->email( $data );
		$this->state->update( fn( $state ) => array_merge( $state, array( 'owner_email' => $email ) ) );
	}

	/**
	 * Creates the owner after a sign-in at another service. Setup stays until its screen has shown what comes next.
	 *
	 * @return \WP_User|\WP_Error|null Nothing if setup does not wait for an owner, or this is not the browser of the owner.
	 */
	public function owner_from_sign_in( string $name ): \WP_User|\WP_Error|null {
		$lock = fopen( __DIR__ . '/run.lock', 'c' );
		$lock && flock( $lock, LOCK_EX );

		$state = $this->state->get();
		if ( 'done' !== $state['phase'] || ! $this->is_owner( $state ) || ! $state['owner_email'] ) {
			return null;
		}
		$user = $state['owner_id'] ? get_userdata( $state['owner_id'] ) : false;
		if ( $user ) {
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, true );
			return $user;
		}
		$name  = mb_substr( sanitize_user( $name, true ), 0, 50 );
		$name  = '' === $name ? 'owner' : $name;
		$login = $name;
		for ( $number = 2; username_exists( $login ); $number++ ) {
			$login = $name . $number;
		}
		try {
			$user = $this->create_owner( $login, wp_generate_password( 40 ), $state['owner_email'] );
		} catch ( Setup_Error $error ) {
			return new \WP_Error( 'lean_setup_owner', $error->getMessage() );
		}
		$this->state->update( fn( $state ) => array_merge( $state, array( 'owner_id' => $user->ID ) ) );
		return $user;
	}

	private function owner_with_password( array $data ): \WP_User {
		$email    = $this->email( $data );
		$login    = is_string( $data['username'] ?? null ) ? sanitize_user( $data['username'], true ) : '';
		$password = is_string( $data['password'] ?? null ) ? $data['password'] : '';
		if ( '' === $login || $login !== $data['username'] ) {
			throw new Setup_Error( 'Use only plain letters, numbers, spaces and . - _ @ in the username.' );
		}
		if ( strlen( $password ) < 12 ) {
			throw new Setup_Error( 'Use at least 12 characters for the password.' );
		}
		return $this->create_owner( $login, $password, $email );
	}

	/** Puts the owner in the place of the user that the run created, and signs them in. */
	private function create_owner( string $login, string $password, string $email ): \WP_User {
		require_once ABSPATH . 'wp-admin/includes/user.php';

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
		return get_userdata( $owner );
	}

	/**
	 * Falls back to addresses that this server can serve.
	 *
	 * @param string $kind What the browser found to work: pretty, index (with index.php in front) or plain.
	 */
	private function use_addresses( string $kind ): void {
		global $wp_rewrite;
		$structure = (string) get_option( 'permalink_structure' );
		if ( '' === $structure || ! in_array( $kind, array( 'index', 'plain' ), true ) ) {
			return;
		}
		$wp_rewrite->set_permalink_structure( 'plain' === $kind ? '' : '/index.php/' . preg_replace( '~^/(index\.php/)?~', '', $structure ) );
		delete_option( 'rewrite_rules' );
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
		setcookie(
			self::COOKIE,
			$key,
			array( 'expires' => time() + 30 * 86400, 'path' => base_path(), 'secure' => is_https() || 'https' === forwarded_scheme(), 'httponly' => true, 'samesite' => 'Lax' )
		);
	}
}
