// Runs the app on lean core in Playground, which brings its own PHP and database.
import { createServer } from 'node:http';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { basename, join, resolve } from 'node:path';
import { runCLI } from '@wp-playground/cli';

export const root = resolve( import.meta.dirname, '..' );
const wordpress = '/wordpress';
const plugin = `${ wordpress }/wp-content/plugins/${ basename( root ) }`;

// The zip is downloaded once. Delete .site/lean-core.zip to get the latest one, or name another zip in LEAN_CORE.
async function leanCore() {
	const zip = process.env.LEAN_CORE || join( root, '.site/lean-core.zip' );
	if ( ! existsSync( zip ) ) {
		if ( process.env.LEAN_CORE ) {
			throw new Error( `LEAN_CORE names a file that does not exist: ${ zip }` );
		}
		const response = await fetch( 'https://github.com/draganescu/lean-wp/releases/latest/download/lean-core.zip' );
		if ( ! response.ok ) {
			throw new Error( `Could not download lean core: ${ response.status }` );
		}
		mkdirSync( join( root, '.site' ), { recursive: true } );
		writeFileSync( zip, Buffer.from( await response.arrayBuffer() ) );
	}
	return readFileSync( zip );
}

/**
 * @param {Object}  options
 * @param {number}  options.port
 * @param {boolean} options.keep Keep the data in .site/ for the next time.
 */
export async function start( { port = 0, keep = false } = {} ) {
	// Playground takes the address of a zip, not a file.
	const zip = await leanCore();
	const files = createServer( ( request, response ) => response.end( zip ) );
	await new Promise( ( done ) => files.listen( 0, '127.0.0.1', done ) );

	const before = [ { hostPath: join( root, 'tools/install.php' ), vfsPath: `${ wordpress }/wp-admin/install.php` } ];
	if ( keep ) {
		for ( const folder of [ 'database', 'uploads' ] ) {
			mkdirSync( join( root, '.site', folder ), { recursive: true } );
			before.push( { hostPath: join( root, '.site', folder ), vfsPath: `${ wordpress }/wp-content/${ folder }` } );
		}
	}

	const site = await runCLI( {
		command: 'server',
		port,
		wp: `http://127.0.0.1:${ files.address().port }/lean-core.zip`,
		verbosity: 'quiet',
		'mount-before-install': before,
		mount: [ { hostPath: root, vfsPath: plugin } ],
		'define-bool': { WP_DEBUG: true, WP_DEBUG_DISPLAY: true },
		blueprint: {
			steps: [
				{
					step: 'runPHP',
					code: `<?php
						require '${ wordpress }/wp-load.php';
						require_once ABSPATH . 'wp-admin/includes/plugin.php';
						update_option( 'permalink_structure', '/%postname%/' );
						$GLOBALS['wp_rewrite']->init();
						$result = activate_plugin( '${ basename( root ) }/app.php' );
						if ( is_wp_error( $result ) ) {
							throw new Exception( $result->get_error_message() );
						}`,
				},
			],
		},
	} );
	files.close();

	const url = site.serverUrl;

	// Every warning counts as a failure, because WP_DEBUG prints them into the page.
	async function request( path, options ) {
		const response = await fetch( new URL( path, url ), options );
		const text = await response.text();
		const problem = text.match( /<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>:.*/ );
		if ( problem ) {
			throw new Error( `${ path }: ${ problem[ 0 ].replace( /<[^>]+>/g, '' ) }` );
		}
		return { status: response.status, url: response.url, text };
	}

	return {
		url,
		get: ( path ) => request( path ),
		post: ( path, fields ) => request( path, { method: 'POST', body: new URLSearchParams( fields ) } ),

		/**
		 * Runs PHP code inside WordPress and gives back what it returns.
		 *
		 * @param {string} code  Such as "return get_option( 'blogname' );"
		 * @param {Object} input What the code can read in $input.
		 * @param {string} as    A role, or nothing for a visitor.
		 */
		async php( code, input = {}, as = '' ) {
			const data = Buffer.from( JSON.stringify( { input, as } ) ).toString( 'base64' );
			const mark = '<<result>>';
			const result = await site.playground.run( {
				code: `<?php
					require '${ wordpress }/wp-load.php';
					[ 'input' => $input, 'as' => $as ] = json_decode( base64_decode( '${ data }' ), true );
					if ( $as ) {
						$user = get_user_by( 'login', "test-$as" );
						wp_set_current_user( $user ? $user->ID : wp_insert_user( array( 'user_login' => "test-$as", 'user_pass' => wp_generate_password(), 'role' => $as ) ) );
					}
					$result = ( function () use ( $input ) { ${ code } } )();
					echo '${ mark }', wp_json_encode( is_wp_error( $result ) ? array( 'error' => $result->get_error_code() ) : $result );`,
			} );
			const [ printed, value ] = result.text.split( mark );
			if ( value === undefined || printed.trim() || result.errors.trim() ) {
				throw new Error( `PHP failed: ${ printed } ${ result.errors }`.replace( /<[^>]+>/g, '' ).trim() );
			}
			return JSON.parse( value );
		},

		stop: () => site[ Symbol.asyncDispose ](),
	};
}
