<?php
/**
 * Where setup downloads from. A host can change this file.
 */

return array(
	/*
	 * A host that prepares sites sets a long random key here and gives the owner the address
	 * https://the-site/?setup-key=<key>. Without a key, the first person to press Start owns the setup.
	 */
	'setup_key' => '',

	// The release that holds lean core, its parts and manifest.json.
	'release'   => 'https://github.com/draganescu/lean-wp/releases/latest/download',

	// What setup offers: the admins and other choices. A new choice needs only a change to this file.
	'catalog'   => 'https://raw.githubusercontent.com/draganescu/lean-wp/main/catalog.json',

	/*
	 * A MySQL or MariaDB database for the site, as host, name, user, password and prefix. Without one, setup uses
	 * SQLite until somebody chooses another database. These variables are the ones of the WordPress image for Docker.
	 */
	'database'  => getenv( 'WORDPRESS_DB_HOST' ) ? array(
		'host'     => getenv( 'WORDPRESS_DB_HOST' ),
		'name'     => getenv( 'WORDPRESS_DB_NAME' ) ?: 'wordpress',
		'user'     => (string) getenv( 'WORDPRESS_DB_USER' ),
		'password' => (string) getenv( 'WORDPRESS_DB_PASSWORD' ),
		'prefix'   => getenv( 'WORDPRESS_TABLE_PREFIX' ) ?: 'wp_',
	) : null,

	'sqlite'    => 'https://github.com/WordPress/sqlite-database-integration/releases/download/v3.2.1/plugin-sqlite-database-integration.zip',
	'wp_cli'    => 'https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar',
	'directory' => 'https://api.wordpress.org',
);
