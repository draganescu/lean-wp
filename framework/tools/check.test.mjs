import assert from 'node:assert/strict';
import { test } from 'node:test';
import { start } from './playground.mjs';

test( 'the app uses only what FUNCTIONS.md lists', async () => {
	const site = await start();
	try {
		assert.deepEqual( await site.php( "return require WP_PLUGIN_DIR . '/app/tools/check.php';" ), [] );
	} finally {
		await site.stop();
	}
} );
