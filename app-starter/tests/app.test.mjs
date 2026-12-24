import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { start } from '../tools/playground.mjs';

let site;
before( async () => ( site = await start() ) );
after( () => site?.stop() );

const createEvent = ( input, as ) => site.php( `return wp_get_ability( 'events/create-event' )->execute( $input );`, input, as );
const field = ( html, name ) => html.match( new RegExp( `name="${ name }" value="([^"]*)"` ) )?.[ 1 ];

async function book( event, name, email ) {
	const { text } = await site.get( event.url );
	return site.post( '/wp-admin/admin-post.php', {
		action: 'events_book',
		event: event.id,
		_wpnonce: field( text, '_wpnonce' ) ?? '',
		name,
		email,
	} );
}

test( 'the site starts without events', async () => {
	const page = await site.get( '/' );
	assert.equal( page.status, 200 );
	assert.match( page.text, /There are no events yet/ );
} );

test( 'an unknown address is not found', async () => {
	const page = await site.get( '/no-such-page/' );
	assert.equal( page.status, 404 );
	assert.match( page.text, /This page does not exist/ );
} );

test( 'only people who may publish can create an event', async () => {
	const input = { title: 'Concert', starts_at: '2099-01-31 18:00', seats: 5 };
	assert.equal( ( await createEvent( input ) ).error, 'ability_invalid_permissions' );
	assert.equal( ( await createEvent( input, 'subscriber' ) ).error, 'ability_invalid_permissions' );
	assert.ok( ( await createEvent( input, 'author' ) ).id );
} );

test( 'an event needs a real start time', async () => {
	assert.equal( ( await createEvent( { title: 'Never', starts_at: 'soon-ish', seats: 5 }, 'author' ) ).error, 'events_incomplete' );
} );

test( 'visitors see upcoming events only, with their text made safe', async () => {
	await createEvent( { title: 'Old talk', starts_at: '2001-01-01 10:00', seats: 5 }, 'author' );
	const event = await createEvent( { title: 'New talk', about: 'Hello<script>alert(1)</script>', starts_at: '2099-02-01 10:00', seats: 5 }, 'author' );
	const list = await site.get( '/events/' );
	assert.match( list.text, /New talk/ );
	assert.doesNotMatch( list.text, /Old talk/ );
	assert.doesNotMatch( ( await site.get( event.url ) ).text, /<script>alert/ );
} );

test( 'a visitor books the last seat and the next visitor cannot', async () => {
	const event = await createEvent( { title: 'Small dinner', starts_at: '2099-03-01 19:00', seats: 1 }, 'author' );
	const { text: form } = await site.get( event.url );
	assert.match( ( await book( event, "Ana O'Neil", 'ana@example.com' ) ).text, /You have a seat/ );
	assert.match( ( await site.get( event.url ) ).text, /This event is full/ );

	// Someone who opened the form before the seat was gone.
	const late = await site.post( '/wp-admin/admin-post.php', { action: 'events_book', event: event.id, _wpnonce: field( form, '_wpnonce' ), name: 'Bo', email: 'bo@example.com' } );
	assert.match( late.text, /Sorry, this event is full/ );

	const list = ( as ) => site.php( `return wp_get_ability( 'events/list-bookings' )->execute( $input );`, { event: event.id }, as );
	assert.deepEqual( await list( 'editor' ), [ { name: "Ana O'Neil", email: 'ana@example.com' } ] );
	assert.equal( ( await list( 'author' ) ).error, 'ability_invalid_permissions' );
	assert.equal( ( await list() ).error, 'ability_invalid_permissions' );
} );

test( 'a booking needs the form of this site', async () => {
	const event = await createEvent( { title: 'Walk', starts_at: '2099-04-01 09:00', seats: 5 }, 'author' );
	const answer = await site.post( '/wp-admin/admin-post.php', { action: 'events_book', event: event.id, _wpnonce: 'wrong', name: 'Eve', email: 'eve@example.com' } );
	assert.equal( answer.status, 403 );
} );
