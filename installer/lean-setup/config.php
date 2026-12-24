<?php
/**
 * Where setup downloads from, and what it knows by name. A host can change this file.
 */

return array(
	/*
	 * A host that prepares sites sets a long random key here and gives the owner the address
	 * https://the-site/?setup-key=<key>. Without a key, the first person to press Start owns the setup.
	 */
	'setup_key' => '',

	// The release that holds lean core, its parts and manifest.json.
	'release'   => 'https://github.com/draganescu/lean-wp/releases/latest/download',

	'sqlite'    => 'https://github.com/WordPress/sqlite-database-integration/releases/download/v3.2.1/plugin-sqlite-database-integration.zip',
	'wp_cli'    => 'https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar',
	'directory' => 'https://api.wordpress.org',

	/*
	 * The admins that setup offers, by the name of their plugin. The first one is a part of the release. The
	 * others come from GitHub, so the owner has to approve them. An admin tells lean core its address with the
	 * lean_admin_url filter.
	 */
	'admins'    => array(
		'lean-classic-admin'    => array(
			'title' => 'Classic Admin',
		),
		'wordpress-for-writers' => array(
			'title'      => 'WordPress for Writers',
			'repository' => 'https://github.com/draganescu/wordpress-for-writers',
			'source'     => 'https://github.com/draganescu/wordpress-for-writers/releases/latest/download/wordpress-for-writers.zip',
			'requires'   => array( 'lean-ajax-actions', 'lean-classic-editor', 'lean-local-sign-in', 'lean-rest-api', 'lean-scripts', 'lean-theme-support' ),
		),
	),

	// Only the owner can add this one, with the switch on the setup screen.
	'agent_access' => array(
		'source'   => 'https://github.com/WordPress/mcp-adapter/releases/download/v0.7.4/mcp-adapter.zip',
		'requires' => array( 'lean-rest-api' ),
	),

	// Parts that a new setup starts with. They can be removed.
	'preselected'  => array( 'lean-github-plugins' ),
);
