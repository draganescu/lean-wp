<?php

namespace Lean\Setup;

/**
 * Turns choices into a blueprint, and decides which choices are allowed.
 *
 * A plugin is chosen by one of these names:
 * - `lean-rest-api`: a part of this release
 * - `wordpress-for-writers`: a choice from the catalog, which can stand for several plugins
 * - `wordpress.org:woocommerce`: a plugin from the wordpress.org directory
 * - `https://github.com/owner/repo` or `https://github.com/owner/repo#ref`: a repository that is one plugin
 * - `https://github.com/owner/repo/releases/download/tag/plugin.zip`: a zip from a GitHub release
 */
class Plan {
	const OPTIONS = array(
		'timezone_string', 'date_format', 'time_format', 'start_of_week', 'permalink_structure',
		'posts_per_page', 'blog_public', 'default_comment_status', 'default_ping_status',
	);

	const MAX_CONTENT = 20;

	/** The most bytes that all pages and posts may have. Every answer about the plan holds them. */
	const MAX_CONTENT_BYTES = 100000;

	public function __construct( public Release $release ) {}

	/**
	 * Resolves a name to something that can be installed.
	 *
	 * @return array{name: string, from: string, title: string, source: string|array, requires: string[]}
	 */
	public function resolve( string $name, string $type = 'plugin' ): array {
		$name = trim( $name );
		foreach ( 'plugin' === $type ? $this->options() : array() as $option ) {
			if ( ! isset( $option['requires'] ) ) {
				continue;
			}
			// The address of its repository means the same choice, with everything that it requires.
			if ( $name === $option['name'] || strtolower( $name ) === strtolower( $option['repository'] ?? '' ) ) {
				return array(
					'name'     => $option['name'],
					'from'     => isset( $option['source'] ) ? 'github' : 'catalog',
					'title'    => $option['title'],
					'source'   => $option['source'] ?? '',
					'requires' => $option['requires'],
				);
			}
		}

		$parts = $this->release->manifest()['parts'];
		if ( isset( $parts[ $name ] ) ) {
			if ( $parts[ $name ]['type'] !== $type ) {
				throw new Setup_Error( "$name is a {$parts[ $name ]['type']}, not a $type." );
			}
			return array(
				'name'     => $name,
				'from'     => 'release',
				'title'    => $parts[ $name ]['title'],
				'source'   => $parts[ $name ]['source'],
				'requires' => $parts[ $name ]['requires'],
			);
		}

		if ( preg_match( '~^wordpress\.org:([a-z0-9-]{1,200})$~', $name, $match ) ) {
			return array(
				'name'     => $name,
				'from'     => 'wordpress.org',
				'title'    => $match[1],
				'source'   => $match[1],
				// Setup cannot tell which kind of theme it is, so it gets the support for both, and for comments.
				'requires' => 'theme' === $type ? array_values( array_intersect( array( 'lean-block-themes', 'lean-classic-themes', 'lean-comment-form' ), array_keys( $parts ) ) ) : array(),
			);
		}

		if ( 'plugin' === $type ) {
			$repo = '~^https://github\.com/([A-Za-z0-9-]+/(?!\.{1,2}(?:[/#]|$))[A-Za-z0-9._-]+)';
			if ( preg_match( $repo . '/releases/(?:latest/download|download/[A-Za-z0-9._-]+)/([A-Za-z0-9._-]+)\.zip$~', $name, $match ) ) {
				return array(
					'name'     => $name,
					'from'     => 'github',
					'title'    => "$match[2] from $match[1]",
					'source'   => $name,
					'requires' => array(),
				);
			}
			if ( preg_match( $repo . '?(?:\.git)?/?(?:#([A-Za-z0-9._/-]+))?$~U', $name, $match ) ) {
				return array(
					'name'     => $name,
					'from'     => 'github',
					'title'    => $match[1] . ( isset( $match[2] ) ? " at $match[2]" : '' ),
					'source'   => array_filter(
						array(
							'gitRepository' => "https://github.com/$match[1].git",
							'ref'           => $match[2] ?? '',
						)
					),
					'requires' => array(),
				);
			}
		}

		throw new Setup_Error( "There is no $type called \"$name\". Use catalog_search to find names." );
	}

	/** Every option of the catalog. */
	private function options(): array {
		return array_merge( ...array_column( $this->release->manifest()['groups'], 'options' ) );
	}

	/** Whether these choices let agents work on the finished site. Only the owner can choose that. */
	public function lets_agents_in( array $names ): bool {
		return (bool) preg_grep( '~(^|[:/])mcp-adapter([.#/]|$)~i', array_column( $this->plugins( $names ), 'name' ) );
	}

	/** The plugins behind these names and the theme, with everything they require in front of them. */
	public function plugins( array $names, string $theme = '' ): array {
		$chosen = array();
		$add    = function ( array $item, string $because ) use ( &$add, &$chosen ) {
			foreach ( $item['requires'] as $name ) {
				if ( ! isset( $chosen[ $name ] ) ) {
					$add( $this->resolve( $name ), $item['title'] );
				}
			}
			if ( 'catalog' !== $item['from'] ) {
				$chosen[ $item['name'] ] ??= $item + array( 'because' => $because );
			}
		};

		if ( $theme ) {
			$theme = $this->resolve( $theme, 'theme' );
			foreach ( $theme['requires'] as $name ) {
				isset( $chosen[ $name ] ) || $add( $this->resolve( $name ), $theme['title'] );
			}
		}
		foreach ( $names as $name ) {
			$add( $this->resolve( $name ), '' );
		}
		foreach ( array_intersect( $names, array_keys( $chosen ) ) as $name ) {
			$chosen[ $name ]['because'] = '';
		}
		return array_values( $chosen );
	}

	/** Every plugin that setup will install. */
	public function planned( array $state ): array {
		return $this->plugins( $state['choices']['plugins'], $state['choices']['theme'] );
	}

	/** Why nobody could manage the finished site, or nothing if somebody can. */
	public function warning( array $state ): string {
		$admins = array();
		foreach ( $this->release->manifest()['groups'] as $group ) {
			if ( 'admin' === $group['name'] ) {
				$admins = array_column( $group['options'], 'name' );
			}
		}
		$planned = array_merge( $state['choices']['plugins'], array_column( $this->planned( $state ), 'name' ) );
		$screens = array_filter( array_intersect( $admins, $planned ), fn( $name ) => ! $this->lets_agents_in( array( $name ) ) );
		if ( $screens ) {
			return '';
		}
		if ( ! $this->lets_agents_in( $planned ) ) {
			return 'The plan has no admin. Nobody can manage the finished site in a browser or through an agent, only with WP-CLI on the server.';
		}
		// WordPress gives out application passwords only then.
		if ( ! str_starts_with( $state['site_url'], 'https:' ) && 'local' !== getenv( 'WP_ENVIRONMENT_TYPE' ) ) {
			return 'The plan has only an agent as the admin, but this site does not use HTTPS. An agent can sign in only over HTTPS, so nobody could manage the finished site. Add another admin, or open setup over HTTPS.';
		}
		return '';
	}

	/** Code from GitHub that the owner has not approved yet. */
	public function waiting( array $state ): array {
		$names = array_column( array_filter( $this->planned( $state ), fn( $plugin ) => 'github' === $plugin['from'] ), 'name' );
		return array_values( array_diff( $names, $state['approved'] ) );
	}

	/** The result of setup: a standard version 2 blueprint. */
	public function blueprint( array $state ): array {
		$choices   = $state['choices'];
		$blueprint = array(
			'version'          => 2,
			// Lean core itself. Its parts do not work on full WordPress.
			'wordpressVersion' => $this->release->manifest()['core'],
			'siteOptions'      => array_filter(
				array(
					'blogname'        => $choices['title'],
					'blogdescription' => $choices['tagline'],
				),
				'strlen'
			) + $choices['options'] + array( 'permalink_structure' => '/%postname%/' ),
		);
		if ( $choices['language'] ) {
			$blueprint['siteLanguage'] = $choices['language'];
		}
		if ( $choices['theme'] ) {
			$blueprint['activeTheme'] = $this->resolve( $choices['theme'], 'theme' )['source'];
		}
		$plugins = array_map(
			fn( $plugin ) => is_array( $plugin['source'] ) ? array( 'source' => $plugin['source'], 'active' => true ) : $plugin['source'],
			$this->planned( $state )
		);
		if ( $plugins ) {
			$blueprint['plugins'] = $plugins;
		}
		if ( $choices['content'] ) {
			$blueprint['content'] = array(
				array(
					'type'   => 'posts',
					'source' => array_map(
						fn( $item ) => array(
							'post_type'    => $item['type'],
							'post_title'   => $item['title'],
							'post_content' => $item['content'],
							'post_status'  => $item['status'],
						),
						$choices['content']
					),
				),
			);
		}
		// These come after the plugins, because a plugin may reset its own options when it starts.
		foreach ( $this->options() as $option ) {
			if ( isset( $option['site_options'] ) && in_array( $option['name'], $choices['plugins'], true ) ) {
				$blueprint['additionalStepsAfterExecution'][] = array( 'step' => 'setSiteOptions', 'options' => $option['site_options'] );
			}
		}
		return $blueprint;
	}

	/** Checks the first pages and posts. finish.php cleans their HTML, because that takes WordPress. */
	private function content( mixed $items ): array {
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > self::MAX_CONTENT ) {
			throw new Setup_Error( 'content must be a list of at most ' . self::MAX_CONTENT . ' pages and posts.' );
		}
		$bytes = 0;
		foreach ( $items as &$item ) {
			$item = is_array( $item ) ? $item + array( 'status' => 'publish' ) : array();
			if ( array_diff( array_keys( $item ), array( 'type', 'title', 'content', 'status' ) ) || 4 !== count( array_filter( $item, 'is_string' ) ) ) {
				throw new Setup_Error( 'Each page or post needs type, title and content as text, and can have a status.' );
			}
			if ( ! in_array( $item['type'], array( 'page', 'post' ), true ) || ! in_array( $item['status'], array( 'publish', 'draft' ), true ) ) {
				throw new Setup_Error( 'The type must be page or post, and the status publish or draft.' );
			}
			$item['title'] = trim( $item['title'] );
			if ( '' === $item['title'] || strlen( $item['title'] ) > 200 ) {
				throw new Setup_Error( 'Each page or post needs a title of at most 200 bytes.' );
			}
			$bytes += strlen( $item['content'] );
		}
		if ( $bytes > self::MAX_CONTENT_BYTES ) {
			throw new Setup_Error( 'The pages and posts together can have at most ' . self::MAX_CONTENT_BYTES . ' bytes.' );
		}
		return $items;
	}

	/**
	 * Applies a change to the choices, or throws and applies nothing.
	 *
	 * @param bool $by_owner Whether the owner makes it, on the setup screen.
	 */
	public function change( array $choices, array $change, bool $by_owner ): array {
		$text = function ( string $key, int $max ) use ( $change ): string {
			if ( ! is_string( $change[ $key ] ) || strlen( $change[ $key ] ) > $max ) {
				throw new Setup_Error( "$key must be text of at most $max bytes." );
			}
			return trim( $change[ $key ] );
		};
		$names = function ( string $key ) use ( $change ): array {
			if ( ! is_array( $change[ $key ] ) || ! array_is_list( $change[ $key ] ) || array_filter( $change[ $key ], fn( $name ) => ! is_string( $name ) ) ) {
				throw new Setup_Error( "$key must be a list of names." );
			}
			return array_map( 'trim', $change[ $key ] );
		};

		$unknown = array_diff( array_keys( $change ), array( 'title', 'tagline', 'language', 'theme', 'content', 'options', 'add_plugins', 'remove_plugins' ) );
		if ( $unknown ) {
			throw new Setup_Error( 'Setup does not change: ' . implode( ', ', $unknown ) . '.' );
		}

		foreach ( array( 'title', 'tagline' ) as $key ) {
			if ( isset( $change[ $key ] ) ) {
				$choices[ $key ] = $text( $key, 200 );
			}
		}
		if ( isset( $change['language'] ) ) {
			$choices['language'] = $text( 'language', 20 );
			if ( 'en_US' === $choices['language'] ) {
				$choices['language'] = '';
			} elseif ( $choices['language'] && ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z0-9]+)?$/', $choices['language'] ) ) {
				throw new Setup_Error( 'language must be a WordPress locale, such as de_DE.' );
			}
		}
		if ( isset( $change['theme'] ) ) {
			$choices['theme'] = $text( 'theme', 220 );
			if ( $choices['theme'] ) {
				$choices['theme'] = $this->resolve( $choices['theme'], 'theme' )['name'];
			}
		}
		if ( isset( $change['content'] ) ) {
			$choices['content'] = $this->content( $change['content'] );
		}
		if ( isset( $change['options'] ) ) {
			foreach ( (array) $change['options'] as $option => $value ) {
				if ( ! in_array( $option, self::OPTIONS, true ) ) {
					throw new Setup_Error( "Setup does not set the option $option. It can set: " . implode( ', ', self::OPTIONS ) . '.' );
				}
				if ( ! is_scalar( $value ) || strlen( (string) $value ) > 200 ) {
					throw new Setup_Error( "The value of $option must be short text or a number." );
				}
				$choices['options'][ $option ] = $value;
			}
		}
		if ( isset( $change['remove_plugins'] ) ) {
			$choices['plugins'] = array_values( array_diff( $choices['plugins'], $names( 'remove_plugins' ) ) );
		}
		if ( isset( $change['add_plugins'] ) ) {
			foreach ( $names( 'add_plugins' ) as $name ) {
				$name = $this->resolve( $name )['name'];
				if ( ! $by_owner && ! in_array( $name, $choices['plugins'], true ) && $this->lets_agents_in( array( $name ) ) ) {
					throw new Setup_Error( "$name lets agents work on the finished site. Only the site owner can choose it, on the setup screen." );
				}
				$choices['plugins'][] = $name;
				// An option can bring a theme, but does not replace one that was chosen.
				$theme = array_column( $this->options(), 'theme', 'name' )[ $name ] ?? '';
				if ( $theme && ! $choices['theme'] ) {
					$choices['theme'] = $this->resolve( $theme, 'theme' )['name'];
				}
			}
			$choices['plugins'] = array_values( array_unique( $choices['plugins'] ) );
			if ( count( $choices['plugins'] ) > 60 ) {
				throw new Setup_Error( 'Setup installs at most 60 plugins.' );
			}
		}
		return $choices;
	}
}
