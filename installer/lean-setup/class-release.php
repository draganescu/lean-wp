<?php

namespace Lean\Setup;

/**
 * What setup installs from: a release with lean core and its parts, as manifest.json lists them, and the
 * catalog of choices that setup offers.
 */
class Release {
	public function __construct( private State $state ) {}

	/**
	 * The manifest and the catalog, fetched once per setup so that the plan and the run use the same ones.
	 *
	 * @return array{version: string, core: string, core_sha256: string, parts: array<string, array{title: string, type: string, requires: string[], source: string, sha256: string}>, groups: array}
	 */
	public function manifest(): array {
		$saved = $this->state->get()['manifest'];
		if ( $saved ) {
			return $saved;
		}

		$base = rtrim( config()['release'], '/' );
		$raw  = json_decode( self::fetch( "$base/manifest.json" ), true );
		if ( empty( $raw['version'] ) || empty( $raw['wordpress'] ) || empty( $raw['core']['asset'] ) || empty( $raw['core']['sha256'] ) || empty( $raw['items'] ) ) {
			throw new Setup_Error( 'The release has no usable manifest.json.' );
		}
		// "latest" may move to a newer release during setup, so later downloads name the release itself.
		$base = preg_replace( '~/releases/latest/download$~', '/releases/download/' . rawurlencode( $raw['version'] ), $base );

		$parts = array();
		foreach ( $raw['items'] as $item ) {
			if ( empty( $item['sha256'] ) ) {
				throw new Setup_Error( "The release has no checksum for $item[name]." );
			}
			$parts[ $item['name'] ] = array(
				'title'    => $item['title'] ?? $item['name'],
				'type'     => $item['kind'],
				'requires' => $item['requires'] ?? array(),
				'source'   => $base . '/' . $item['asset'],
				'sha256'   => $item['sha256'],
			);
		}
		$manifest = array(
			'version'     => $raw['wordpress'],
			'core'        => $base . '/' . $raw['core']['asset'],
			'core_sha256' => $raw['core']['sha256'],
			'parts'       => $parts,
		);

		$catalog = json_decode( self::fetch( config()['catalog'] ), true );
		if ( 1 !== ( $catalog['format'] ?? null ) ) {
			throw new Setup_Error( 'This installer cannot read the catalog of choices. Download the latest installer.' );
		}
		$manifest['groups'] = $this->groups( $catalog['groups'], $parts );
		$this->state->update(
			function ( $state ) use ( $manifest, $catalog, $parts ) {
				// A setup starts with these only once. After that, they can be removed.
				if ( empty( $state['started'] ) ) {
					$state['started']            = true;
					$state['choices']['plugins'] = array_values( array_intersect( $catalog['start_with'], array_keys( $parts ) ) );
				}
				$state['manifest'] = $manifest;
				return $state;
			}
		);
		return $manifest;
	}

	/** The choices of the catalog that work with this release. The catalog can be newer. */
	private function groups( array $groups, array $parts ): array {
		foreach ( $groups as &$group ) {
			$group['options'] = array_values(
				array_filter(
					$group['options'],
					function ( $option ) use ( $parts ) {
						$needs = $option['requires'] ?? array( $option['name'] );
						return ! array_diff( preg_grep( '/^lean-/', $needs ), array_keys( $parts ) );
					}
				)
			);
		}
		return array_values( array_filter( $groups, fn( $group ) => $group['options'] ) );
	}

	/** Downloads a small document, or a file when $to is given. */
	public static function fetch( string $url, string $to = '' ): string {
		if ( ! extension_loaded( 'curl' ) ) {
			throw new Setup_Error( 'PHP needs the curl extension.' );
		}
		$curl = curl_init( $url );
		$file = $to ? fopen( $to, 'wb' ) : null;
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_FAILONERROR    => true,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT        => $to ? 300 : 20,
				CURLOPT_USERAGENT      => 'lean-wp-setup/' . VERSION,
			) + ( $file ? array( CURLOPT_FILE => $file ) : array( CURLOPT_RETURNTRANSFER => true ) )
		);
		$result = curl_exec( $curl );
		$error  = curl_error( $curl );
		if ( $file ) {
			fclose( $file );
		}
		if ( false === $result ) {
			throw new Setup_Error( 'Could not download ' . strtok( $url, '?' ) . ": $error" );
		}
		return $to ? $to : $result;
	}
}
