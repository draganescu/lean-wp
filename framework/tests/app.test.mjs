import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { start } from '../tools/playground.mjs';

let site;
before( async () => ( site = await start() ) );
after( () => site?.stop() );

test( 'the front page works', async () => {
	assert.equal( ( await site.get( '/' ) ).status, 200 );
} );

test( 'an unknown address is not found', async () => {
	assert.equal( ( await site.get( '/no-such-page/' ) ).status, 404 );
} );
