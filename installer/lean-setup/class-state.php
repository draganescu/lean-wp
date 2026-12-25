<?php

namespace Lean\Setup;

/**
 * What setup remembers between requests.
 *
 * It holds the keys, so it lives in a PHP file that prints nothing when a browser asks for it.
 */
class State {
	const GUARD = "<?php exit; ?>\n";

	private string $file;

	public function __construct( private string $dir ) {
		$this->file = $dir . '/state.php';
	}

	public function get(): array {
		$json = is_file( $this->file ) ? substr( (string) file_get_contents( $this->file ), strlen( self::GUARD ) ) : '';
		return ( json_decode( $json, true ) ?: array() ) + array(
			'phase'        => 'planning', // Then running, then done. A failed run goes back to planning.
			'owner_key'    => '',
			'agent_key'    => '',
			'claim_key'    => '', // In the claim link of a setup that an agent started, until a person uses it.
			'owner_email'  => '', // Kept while the owner signs in at another service.
			'owner_id'     => 0,  // The owner that such a sign-in created.
			'site_url'     => '',
			'proxy'        => '', // Whether a proxy ends HTTPS, see Screen::start().
			'php'          => '', // The command-line PHP.
			'php_for'      => '', // The type of database that it was checked for.
			'database'     => null, // What somebody chose, see Database.
			'agent_seen'   => 0,
			'agent_name'   => '',
			'choices'      => array(
				'title'    => '',
				'tagline'  => '',
				'language' => '',
				'theme'    => '',
				'options'  => array(),
				'content'  => array(),
				'plugins'  => array(), // Release::manifest() puts in what the catalog starts with.
			),
			'approved'     => array(),
			'manifest'     => null,
			'run'          => array( 'percent' => 0, 'step' => '', 'started' => 0, 'log' => array(), 'error' => '', 'database' => null, 'tables' => false ),
		);
	}

	/**
	 * Changes the state while no other request can.
	 *
	 * @param callable $change Receives the state and returns the new one.
	 */
	public function update( callable $change ): array {
		$lock = fopen( $this->dir . '/state.lock', 'c' );
		if ( ! $lock || ! flock( $lock, LOCK_EX ) ) {
			throw new Setup_Error( 'The setup folder is not writable.' );
		}
		try {
			$state = $change( $this->get() );
			$new   = $this->dir . '/state-' . bin2hex( random_bytes( 8 ) ) . '.php';
			if ( false === file_put_contents( $new, self::GUARD . json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE ) ) ) {
				throw new Setup_Error( 'The setup folder is not writable.' );
			}
			chmod( $new, 0600 );
			rename( $new, $this->file );
			return $state;
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock );
		}
	}
}
