// Checks framework/kit.php with the pages and actions of kit-app.php. tests/framework.sh runs it inside an app.
import assert from 'node:assert/strict';
import { start } from './tools/playground.mjs';

const site = await start();
// A new site has the keys that sign forms and messages. If it made them later, two first visitors could each get their own.
assert.deepEqual( await site.php( "return array_map( fn( $name ) => (bool) get_site_option( $name ), array( 'auth_key', 'auth_salt', 'nonce_key', 'nonce_salt' ) );" ), [ true, true, true, true ] );
assert.equal( ( await site.get( '/' ) ).status, 200 );
const base = new URL( site.url ).origin;
const saved = () => site.php( "return get_option( 'n' );" );

// Returns the cookie of a new user with that role.
const signIn = ( role ) =>
	site.php( `
		$id     = wp_insert_user( array( 'user_login' => uniqid(), 'user_pass' => uniqid(), 'role' => $input ) );
		$until  = time() + HOUR_IN_SECONDS;
		$secret = WP_Session_Tokens::get_instance( $id )->create( $until );
		return LOGGED_IN_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $id, $until, 'logged_in', $secret ) );`, role );

// Opens a page, or posts to it and follows the answer.
async function go( path, { cookie = '', body } = {} ) {
	const response = await fetch( base + path, { method: body ? 'POST' : 'GET', body: body && new URLSearchParams( body ), headers: { cookie }, redirect: 'manual' } );
	const to = response.headers.get( 'location' );
	if ( body && to ) {
		const { pathname, search } = new URL( to, base );
		return go( pathname + search, { cookie } );
	}
	return { status: response.status, to, text: await response.text() };
}
const tokenOf = ( { text }, action ) => text.match( new RegExp( `value="${ action }"><input type="hidden" name="token" value="(\\w+)"` ) )[ 1 ];

// A visitor's form keeps the text as typed.
const notes = await go( '/notes/' );
assert.equal( notes.status, 200 );
assert.match( notes.text, /<title>Notes &amp; &quot;more&quot;/ );
const token = tokenOf( notes, 'add' );
const add = ( fields ) => go( '/notes/', { body: { do: 'add', token, ...fields } } );
const typed = `Zoë O'Brien & <b>x</b> \\ %20 &amp; "q"  🍰`;
assert.match( ( await add( { title: ` ${ typed }\n` } ) ).text, /role="status">Saved Zoë/ );
assert.deepEqual( await saved(), [ typed ] );

// An optional field with only spaces is empty.
assert.match( ( await add( { title: 'a', mail: '  ' } ) ).text, /Saved a/ );
assert.equal( ( await saved() ).length, 2 );

// Wrong fields, forged tokens and forged messages do nothing.
assert.match( ( await add( { title: 'bad' } ) ).text, /Not &lt;b&gt;that/ );
for ( const fields of [ { title: '  ' }, {}, { title: 'a', mail: 'x' }, { title: 'a', day: '2026-02-30' }, { title: 'a', n: '1.5' }, { 'title[]': 'a' } ] ) {
	assert.match( ( await add( fields ) ).text, /Please fill in/, JSON.stringify( fields ) );
}
assert.equal( ( await add( { title: 'a', token: 'wrong' } ) ).status, 403 );
assert.ok( ! ( await go( `/notes/?said=abc.${ btoa( 'Send money' ) }` ) ).text.includes( 'Send money' ) );
assert.equal( ( await saved() ).length, 2 );

// Addresses with a number.
assert.equal( ( await go( '/notes/7/' ) ).status, 200 );
assert.equal( ( await go( '/notes/8/' ) ).status, 404 );

// Only people with the permission see the page and run the action.
const editor = await signIn( 'editor' );
const boss = await signIn( 'administrator' );
const visitor = await go( '/boss/' );
assert.equal( visitor.status, 302 );
assert.match( visitor.to, /wp-login\.php/ );
assert.equal( ( await go( '/boss/', { cookie: editor } ) ).status, 403 );
const wipe = ( cookie, own ) => go( '/boss/', { cookie, body: { do: 'wipe', token: own, x: '5' } } );
const own = tokenOf( await go( '/boss/', { cookie: boss } ), 'wipe' );
assert.equal( ( await wipe( '', own ) ).status, 403 );
assert.equal( ( await wipe( boss, 'x' ) ).status, 403 );
const refused = await wipe( editor, tokenOf( await go( '/open/', { cookie: editor } ), 'wipe' ) );
assert.equal( refused.status, 403 );
assert.match( refused.text, /may not do this/ );
assert.equal( ( await saved() ).length, 2 );
assert.match( ( await wipe( boss, own ) ).text, /Wiped/ );
assert.equal( await saved(), false );

console.log( 'kit.php: all checks passed' );
process.exit();
