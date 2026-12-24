// Everything in FUNCTIONS.md has to exist in lean core. Hooks cannot be looked up, so they are not checked.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { root, start } from '../tools/playground.mjs';

test( 'lean core has every function and class in the table', async () => {
	const names = {};
	let section;
	for ( const line of readFileSync( `${ root }/FUNCTIONS.md`, 'utf8' ).split( '\n' ) ) {
		section = line.match( /^## (.+)/ )?.[ 1 ] ?? section;
		const cell = line.match( /^\| (`.+?`) \|/ )?.[ 1 ];
		if ( cell ) {
			( names[ section ] ??= [] ).push( ...Array.from( cell.matchAll( /`(\w+)/g ), ( match ) => match[ 1 ] ) );
		}
	}
	const site = await start();
	try {
		const missing = await site.php(
			`return array_values( array_merge(
				array_filter( $input['functions'], fn( $name ) => ! function_exists( $name ) ),
				array_filter( $input['classes'], fn( $name ) => ! class_exists( $name ) )
			) );`,
			{ functions: [ ...names.Functions, ...names[ 'Safe to print' ], ...names.PHP ], classes: names.Classes }
		);
		assert.ok( names.Functions.length > 80 );
		assert.deepEqual( missing, [] );
	} finally {
		await site.stop();
	}
} );
