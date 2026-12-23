<?php
/**
 * Plugin Name:  Plugins from GitHub
 * Description:  Installs plugins from GitHub, and updates plugins and themes that come from GitHub releases. A release can hold many plugins.
 * Version:      0.1.0
 * Update URI:   https://github.com/draganescu/lean-wp
 * Requires PHP: 7.4
 * License:      GPL-2.0-or-later
 *
 * A plugin or theme gets updates when its header has "Update URI: https://github.com/owner/repo"
 * and the latest release of that repository has a file called <its folder>.zip.
 */

namespace Lean\GitHub_Plugins;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/** Holds lean core and its parts. A part works only with the lean core of the same version. */
const LEAN = 'draganescu/lean-wp';

const REPO = '~^https://github\.com/([A-Za-z0-9-]+/(?!\.{1,2}(?:/|$))[A-Za-z0-9._-]+?)(?:\.git)?/?$~';

/**
 * The release of a repository that a plugin or theme should come from: the latest one, except for parts of lean core.
 *
 * @return array{version: string, assets: array<string, string>}|WP_Error Asset names with their addresses.
 */
function find_release( string $repo, string $slug ) {
	$part  = 0 === strcasecmp( $repo, LEAN ) && 'lean-github-plugins' !== $slug && function_exists( 'lean_version' );
	$which = $part ? 'tags/' . lean_version() : 'latest';
	$key   = 'lean_github_' . md5( strtolower( "$repo $which" ) );
	$saved = get_site_transient( $key );
	if ( is_array( $saved ) ) {
		return $saved ? $saved : new WP_Error( 'github_no_release', "GitHub shows no release for $repo. Try again in five minutes." );
	}

	$response = wp_remote_get( "https://api.github.com/repos/$repo/releases/$which", array( 'headers' => array( 'Accept' => 'application/vnd.github+json' ) ) );
	if ( is_wp_error( $response ) ) {
		// One update check asks once for every plugin, so a failure is remembered too.
		set_site_transient( $key, array(), 5 * MINUTE_IN_SECONDS );
		return $response;
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) || empty( $body['tag_name'] ) ) {
		set_site_transient( $key, array(), 5 * MINUTE_IN_SECONDS );
		return new WP_Error( 'github_no_release', "GitHub shows no release for $repo." );
	}
	$release = array(
		'version' => ltrim( $body['tag_name'], 'v' ),
		'assets'  => array_column( $body['assets'] ?? array(), 'browser_download_url', 'name' ),
	);
	// GitHub allows 60 of these requests an hour from one address.
	set_site_transient( $key, $release, HOUR_IN_SECONDS );
	return $release;
}

/** Tells WordPress what the release holds. WordPress compares the versions. */
function find_update( $update, array $data, string $file ) {
	if ( $update || ! preg_match( REPO, $data['UpdateURI'], $match ) ) {
		return $update;
	}
	$slug    = strtok( $file, '/' );
	$release = find_release( $match[1], $slug );
	if ( is_wp_error( $release ) || empty( $release['assets'][ "$slug.zip" ] ) ) {
		return $update;
	}
	return array(
		'slug'    => $slug,
		'theme'   => $slug,
		'version' => $release['version'],
		'url'     => $data['UpdateURI'],
		'package' => $release['assets'][ "$slug.zip" ],
	);
}
add_filter( 'update_plugins_github.com', __NAMESPACE__ . '\find_update', 10, 3 );
add_filter( 'update_themes_github.com', __NAMESPACE__ . '\find_update', 10, 3 );

/**
 * Installs and activates a plugin from GitHub.
 *
 * @param string $url    https://github.com/owner/repo
 * @param string $plugin Which plugin of the latest release to install. Without it, the repository itself is the plugin.
 * @return string|WP_Error The plugin file.
 */
function install( string $url, string $plugin = '' ) {
	if ( ! preg_match( REPO, trim( $url ), $match ) ) {
		return new WP_Error( 'github_bad_address', 'Use an address like https://github.com/owner/repo.' );
	}
	$folder = $plugin ? $plugin : basename( $match[1] );
	if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $folder ) || '' === trim( $folder, '.' ) ) {
		return new WP_Error( 'github_bad_name', 'That is not the name of a plugin.' );
	}
	$package = "https://github.com/$match[1]/archive/HEAD.zip";
	if ( $plugin ) {
		$release = find_release( $match[1], $plugin );
		if ( is_wp_error( $release ) ) {
			return $release;
		}
		if ( empty( $release['assets'][ "$plugin.zip" ] ) ) {
			return new WP_Error( 'github_no_plugin', "The release of $match[1] has no $plugin.zip." );
		}
		$package = $release['assets'][ "$plugin.zip" ];
	}

	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	// GitHub names the folder after the commit or branch. WordPress needs the same name each time.
	$rename = function ( $source ) use ( $folder ) {
		global $wp_filesystem;
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$wanted = trailingslashit( dirname( untrailingslashit( $source ) ) ) . $folder . '/';
		if ( trailingslashit( $source ) === $wanted ) {
			return $source;
		}
		return $wp_filesystem->move( $source, $wanted ) ? $wanted : new WP_Error( 'github_rename', 'Could not name the plugin folder.' );
	};
	$skin     = new \WP_Ajax_Upgrader_Skin();
	$upgrader = new \Plugin_Upgrader( $skin );
	$plugin ? null : add_filter( 'upgrader_source_selection', $rename, 5 );
	$result = $upgrader->install( $package );
	remove_filter( 'upgrader_source_selection', $rename, 5 );

	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( ! $result ) {
		return $skin->get_errors()->has_errors() ? $skin->get_errors() : new WP_Error( 'github_install', 'WordPress could not install the plugin.' );
	}
	$file      = $upgrader->plugin_info();
	$activated = $file ? activate_plugin( $file ) : new WP_Error( 'github_not_plugin', 'The download holds no plugin.' );
	return is_wp_error( $activated ) ? $activated : $file;
}

/** Whether the current user may install and activate a plugin. */
function allowed(): bool {
	return current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' );
}

add_action(
	'wp_abilities_api_categories_init',
	function () {
		wp_register_ability_category( 'lean-plugins', array( 'label' => 'Plugins', 'description' => 'Installing plugins.' ) );
	}
);

add_action(
	'wp_abilities_api_init',
	function () {
		wp_register_ability(
			'lean-github-plugins/install',
			array(
				'label'               => 'Install a plugin from GitHub',
				'description'         => 'Installs and activates a plugin from GitHub. The code runs on this site, so ask the person first.',
				'category'            => 'lean-plugins',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'repository' => array( 'type' => 'string', 'description' => 'https://github.com/owner/repo' ),
						'plugin'     => array( 'type' => 'string', 'description' => 'For a repository whose releases hold several plugins: the one to install, such as lean-rest-api.' ),
					),
					'required'             => array( 'repository' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array( 'plugin' => array( 'type' => 'string' ) ) ),
				'permission_callback' => __NAMESPACE__ . '\allowed',
				'execute_callback'    => function ( $input ) {
					$file = install( $input['repository'], $input['plugin'] ?? '' );
					return is_wp_error( $file ) ? $file : array( 'plugin' => $file );
				},
				'meta'                => array(
					'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
					'mcp'         => array( 'public' => true ),
				),
			)
		);
	}
);

// The screen for people, when the classic admin is installed.
add_action(
	'admin_menu',
	function () {
		add_plugins_page( 'Add plugin from GitHub', 'Add from GitHub', 'install_plugins', 'lean-github-plugins', __NAMESPACE__ . '\screen' );
	}
);

function screen(): void {
	$repository = '';
	$plugin     = '';
	echo '<div class="wrap"><h1>Add plugin from GitHub</h1>';
	if ( isset( $_POST['repository'] ) ) {
		check_admin_referer( 'lean-github-plugins' );
		$repository = sanitize_text_field( wp_unslash( $_POST['repository'] ) );
		$plugin     = sanitize_text_field( wp_unslash( $_POST['plugin'] ?? '' ) );
		$file       = allowed() ? install( $repository, $plugin ) : new WP_Error( 'forbidden', 'You cannot install plugins.' );
		wp_admin_notice(
			esc_html( is_wp_error( $file ) ? $file->get_error_message() : "Installed and activated $file." ),
			array( 'type' => is_wp_error( $file ) ? 'error' : 'success' )
		);
	}
	?>
	<p>The plugin's code runs on this site. Install only code that you trust.</p>
	<form method="post">
		<?php wp_nonce_field( 'lean-github-plugins' ); ?>
		<table class="form-table">
			<tr>
				<th><label for="repository">Repository</label></th>
				<td><input class="regular-text" type="url" id="repository" name="repository" required placeholder="https://github.com/owner/repo" value="<?php echo esc_attr( $repository ); ?>"></td>
			</tr>
			<tr>
				<th><label for="plugin">Plugin in the release</label></th>
				<td>
					<input class="regular-text" type="text" id="plugin" name="plugin" aria-describedby="plugin-help" value="<?php echo esc_attr( $plugin ); ?>">
					<p class="description" id="plugin-help">Only for a repository whose releases hold several plugins, such as lean-rest-api.</p>
				</td>
			</tr>
		</table>
		<?php submit_button( 'Install and activate' ); ?>
	</form>
	</div>
	<?php
}
