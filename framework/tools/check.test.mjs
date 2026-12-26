import assert from 'node:assert/strict';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { after, before, test } from 'node:test';
import { start } from './playground.mjs';

let site;
before( async () => ( site = await start() ) );
after( () => site.stop() );

test( 'the app calls only functions that this WordPress has', async () => {
	assert.deepEqual( await site.php( "return require WP_PLUGIN_DIR . '/app/tools/check.php';" ), [] );
} );

test( 'PHPStan finds no mistakes in the types', async () => {
	const cache = new URL( '../node_modules/.cache/', import.meta.url );
	mkdirSync( cache, { recursive: true } );
	for ( const address of [
		'https://github.com/phpstan/phpstan/releases/download/2.4.1/phpstan.phar',
		'https://raw.githubusercontent.com/php-stubs/wordpress-stubs/v7.2.0/wordpress-stubs.php',
	] ) {
		const file = new URL( address.split( '/' ).pop(), cache );
		if ( ! existsSync( file ) ) {
			const response = await fetch( address );
			assert.ok( response.ok, `Could not download ${ address }` );
			writeFileSync( file, Buffer.from( await response.arrayBuffer() ) );
		}
	}
	const app = '/wordpress/wp-content/plugins/app';
	const result = await site.cli( `php -d memory_limit=-1 ${ app }/node_modules/.cache/phpstan.phar analyse -c ${ app }/tools/phpstan.neon --debug --no-progress --error-format=raw` );
	assert.equal( await result.exitCode, 0, ( await result.stdoutText ) + ( await result.stderrText ) );
} );
