// Runs the app on a new site in Playground, which brings its own PHP and database. The site has lean core, or normal WordPress.
import { globSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { runCLI } from '@wp-playground/cli';

const root = join( import.meta.dirname, '..' );
const normal = process.env.NORMAL_WORDPRESS;
const leanCore = process.env.LEAN_CORE || 'https://github.com/draganescu/lean-wp/releases/latest/download/lean-core.zip';
const core = normal
	? { wp: 'https://downloads.wordpress.org/release/wordpress-7.2.zip' }
	: {
			wp: leanCore,
			'mount-before-install': [ { hostPath: join( root, 'tools/install.php' ), vfsPath: '/wordpress/wp-admin/install.php' } ],
	  };

// Without their part, these functions do nothing and give no error.
const silent = {
	register_rest_route: 'lean-rest-api',
	add_menu_page: 'lean-classic-admin',
	add_submenu_page: 'lean-classic-admin',
	add_options_page: 'lean-classic-admin',
};

// Steps that install the parts named under "lean" in package.json, and what they require.
async function parts() {
	const { lean = [] } = JSON.parse( readFileSync( join( root, 'package.json' ), 'utf8' ) );
	if ( normal ) {
		return [];
	}
	const { items } = await ( await fetch( new URL( 'manifest.json', leanCore ) ) ).json();
	const names = new Set();
	const add = ( name ) => {
		const item = items.find( ( one ) => one.name === name );
		if ( ! item ) {
			throw new Error( `package.json: there is no part "${ name }".` );
		}
		item.requires.forEach( add );
		names.add( name );
	};
	lean.forEach( add );
	for ( const file of globSync( '{*.php,!(node_modules|tests|tools)/**/*.php}', { cwd: root } ) ) {
		const code = readFileSync( join( root, file ), 'utf8' );
		for ( const [ name, part ] of Object.entries( silent ) ) {
			if ( new RegExp( `\\b${ name }\\s*\\(` ).test( code ) && ! names.has( part ) ) {
				throw new Error( `${ file } calls ${ name }(), which does nothing without ${ part }. Add it to "lean" in package.json.` );
			}
		}
	}
	return [ ...names ].map( ( name ) => ( {
		step: 'installPlugin',
		pluginData: { resource: 'url', url: new URL( `${ name }.zip`, leanCore ).href },
	} ) );
}

export async function start( port = 0 ) {
	const site = await runCLI( {
		command: 'server',
		port,
		...core,
		verbosity: 'quiet',
		mount: [ { hostPath: root, vfsPath: '/wordpress/wp-content/plugins/app' } ],
		'define-bool': { WP_DEBUG: true },
		blueprint: {
			steps: [
				{ step: 'setSiteOptions', options: { permalink_structure: '/%postname%/' } },
				...( await parts() ),
				{ step: 'activatePlugin', pluginPath: 'app/app.php' },
			],
		},
	} );

	async function request( path, options ) {
		const response = await fetch( new URL( path, site.serverUrl ), options );
		const text = await response.text();
		// PHP prints its warnings into the page.
		const problem = text.match( /<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>:.*/ );
		if ( problem ) {
			throw new Error( `${ path }: ${ problem[ 0 ] }` );
		}
		return { status: response.status, url: response.url, text };
	}

	return {
		url: site.serverUrl,
		stop: () => site[ Symbol.asyncDispose ](),
		cli: ( command ) => site.playground.cli( command.split( ' ' ) ),
		get: ( path ) => request( path ),
		post: ( path, fields ) => request( path, { method: 'POST', body: new URLSearchParams( fields ) } ),

		// Runs PHP code such as "return get_option( $input );" as a new user with that role, or as a visitor.
		async php( code, input = null, role = '' ) {
			const { text } = await site.playground.run( {
				env: { INPUT: JSON.stringify( input ), ROLE: role },
				code: `<?php
					require '/wordpress/wp-load.php';
					if ( getenv( 'ROLE' ) ) {
						wp_set_current_user( wp_insert_user( array( 'user_login' => uniqid(), 'user_pass' => uniqid(), 'role' => getenv( 'ROLE' ) ) ) );
					}
					$result = ( function ( $input ) { ${ code } } )( json_decode( getenv( 'INPUT' ), true ) );
					echo wp_json_encode( is_wp_error( $result ) ? array( 'error' => $result->get_error_code() ) : $result );`,
			} );
			try {
				return JSON.parse( text );
			} catch {
				throw new Error( `PHP printed: ${ text }` );
			}
		},
	};
}
