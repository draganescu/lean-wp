# Build an app on lean WordPress

You are building an app for a person. This folder has an empty app that runs, a list of common WordPress functions, and commands that run and test the app.

The app is one WordPress plugin. It runs on [lean WordPress](https://github.com/draganescu/lean-wp), which is WordPress without its admin, themes, editor and scripts. It gives you content, users, permissions, addresses, email and scheduled work. All of that works as you know it, with the same functions, `$wpdb` and tables, so the app runs on normal WordPress too.

## What is one install away

There is no theme. The app prints its whole pages, so nothing else gets into your HTML.

Every other part that was removed is a plugin. Add the ones that the app needs before you write code for them. **Without its part, a function does nothing and gives no error:** `register_rest_route()` answers nobody, and `add_menu_page()` shows nothing.

| The app needs | Add |
| --- | --- |
| A sign-in page, `/wp-login.php` | `lean-local-sign-in` |
| REST addresses, `/wp-json/` | `lean-rest-api` |
| The admin, `/wp-admin/`, with menus and screens. Brings sign-in, REST and the block editor. | `lean-classic-admin` |
| Scripts of WordPress, such as jQuery and the block editor | `lean-scripts` |
| Themes, menus and widgets | `lean-block-themes` or `lean-classic-themes` |

Name them in `package.json`, such as `"lean": [ "lean-rest-api" ]`. `npm start` and `npm test` then install them with everything they require. Add only what the app needs, because each part makes the start slower. The other parts are in the [README](https://github.com/draganescu/lean-wp#the-plugins).

## Run it

You need Node 24.18 or later, because Playground asks for it. PHP and a database come with Playground, which downloads lean core on the first run.

```sh
npm install   # about 580 MB, once
npm test      # under a minute: your tests, the check for missing functions, and PHPStan
npm start     # http://127.0.0.1:9400, a new site each time
```

## Does it fit?

Take the app, leave only its content, and ask if that is still the product in a smaller form. A shop leaves a catalog, a course leaves lessons, a club leaves its directory. Those fit. Chat, banking and analytics do not. Say so before you build one.

## Steps

1. Write down what the app stores, who does what, and which pages it has. Ask the person only what you cannot decide.
2. Name the app: the header of `app.php`, and `namespace MyApp` in every file. Names of types, hooks and forms start with the namespace in small letters, such as `myapp_`.
3. Write the app in this order, each part with its tests. Load each file with `require` in `app.php`.

| File | Holds |
| --- | --- |
| `src/data.php` | What the app stores |
| `src/actions.php` | What the app does. All rules are here. |
| `src/abilities.php` | What agents and other programs may do |
| `src/forms.php` | The forms that arrive |
| `views/` | The pages |
| `tests/` | What the app promises |

4. Run `npm test` until it passes. Then run `npm start`, open the pages and use them like a visitor.
5. Tell the person what works, what you left out, which parts the site needs, and the [limits](#limits) that matter for them.

## Rules

### Functions

Use WordPress as you know it: its functions, classes, `$wpdb` and tables. [FUNCTIONS.md](FUNCTIONS.md) lists the common functions. `npm test` tells you if you call one that this site does not have. Do not change `tools/`.

### Types

Every function has native types for its arguments and its result, such as `int|\WP_Error`. Say in a comment what PHP cannot, such as `/** @return \WP_Post[] */`. `npm test` compares them with every call, also of WordPress, so it finds wrong arguments and forgotten errors before the code runs. Fix the cause. Do not silence PHPStan.

Leave out the type of a value that a hook passes to you, because another plugin can pass something else.

### One declaration for each kind of data

`src/data.php` declares each kind of data once, with all its fields.

- **Content that people read or edit** is a post type. Give each field its `type` and `sanitize_callback`. Link two entries with `post_parent`, or with a field that holds the ID.
- **Records that you count, search by value or keep unique**, such as votes, orders or log lines, go in a table of the app.

```php
add_action(
	'init',
	function () {
		register_post_type( 'myapp_note', array( 'label' => __( 'Notes', 'my-app' ), 'public' => false ) );
		register_post_meta( 'myapp_note', 'stars', array( 'type' => 'integer', 'single' => true, 'sanitize_callback' => 'absint' ) );
	}
);
```

A type is `'public' => false` unless every visitor may read every entry. Names, email addresses, orders and messages are never public. Save them with the status `private`. A public type gets its own pages: add `'has_archive' => 'notes'` and `'rewrite' => array( 'slug' => 'notes' )`, and choose their views with `is_singular()` and `is_post_type_archive()` at `template_include`.

A table is made the way WordPress plugins do it. Raise the version when you change the table: `dbDelta()` then adds what is new on sites that already run the app.

```php
add_action(
	'init',
	function () {
		if ( '1' === get_option( 'myapp_tables' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}myapp_votes (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				note_id bigint(20) unsigned NOT NULL,
				email varchar(191) NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY note_email (note_id,email)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'myapp_tables', '1' );
	}
);
```

Values go into a query with `$wpdb->insert()` or `$wpdb->prepare()`, never as text. Many people can press at the same moment, so do not check first and save after. Let one query decide: a unique key refuses the second vote, and `UPDATE ... SET taken = taken + 1 WHERE id = %d AND taken < places` changes no row when nothing is left.

```php
function add_vote( int $note, string $email ): bool|\WP_Error {
	global $wpdb;
	$added = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}myapp_votes (note_id, email) VALUES (%d, %s)", $note, $email ) );
	return $added ? true : new \WP_Error( 'myapp_voted', __( 'You already voted.', 'my-app' ) );
}
```

### One function for each action

It checks the data and returns the result or a `WP_Error`. The form and the ability both call it.

```php
function add_note( string $title, int $stars ): int|\WP_Error {
	if ( '' === trim( $title ) || $stars > 5 ) {
		return new \WP_Error( 'myapp_incomplete', __( 'A note needs a title and at most five stars.', 'my-app' ) );
	}
	return wp_insert_post(
		array(
			'post_type'   => 'myapp_note',
			'post_status' => 'private',
			'post_title'  => wp_slash( sanitize_text_field( $title ) ),
			'meta_input'  => array( 'stars' => $stars ),
		),
		true
	);
}
```

### Check permission where the request arrives

WordPress does not do it for you: `wp_insert_post()`, `get_posts()` and `$wpdb` work for anyone who reaches them. A table of the app also has no trash and no revisions, so a deleted row is gone. An ID from outside can be anything, so check its type and status, and if it belongs to this person.

An ability has a `permission_callback`:

```php
add_action(
	'wp_abilities_api_categories_init',
	fn() => wp_register_ability_category( 'my-app', array( 'label' => __( 'My App', 'my-app' ), 'description' => __( 'Notes.', 'my-app' ) ) )
);
add_action(
	'wp_abilities_api_init',
	fn() => wp_register_ability(
		'my-app/add-note',
		array(
			'label'               => __( 'Add a note', 'my-app' ),
			'description'         => __( 'Saves a private note.', 'my-app' ),
			'category'            => 'my-app',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'title' ),
				'properties'           => array( 'title' => array( 'type' => 'string' ), 'stars' => array( 'type' => 'integer' ) ),
			),
			'permission_callback' => fn() => current_user_can( 'publish_posts' ),
			'execute_callback'    => fn( array $input ) => add_note( $input['title'], $input['stars'] ?? 0 ),
			'meta'                => array( 'mcp' => array( 'public' => true ) ),
		)
	)
);
```

A form posts to `admin_url( 'admin-post.php' )` with a hidden `action`, here `myapp_add_note`, and `wp_nonce_field( 'myapp_add_note' )`. Check the nonce first. This one is for everyone. If yours is not, check `current_user_can()` next.

```php
function receive_note(): void {
	check_admin_referer( 'myapp_add_note' );
	$note = add_note( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), absint( $_POST['stars'] ?? 0 ) );
	// Send a code back, not a text, so that nobody can put their own words on the page.
	wp_safe_redirect( add_query_arg( 'myapp_answer', is_wp_error( $note ) ? $note->get_error_code() : 'saved', home_url( '/' ) ) );
	exit;
}
add_action( 'admin_post_myapp_add_note', receive_note( ... ) );        // Someone who is signed in
add_action( 'admin_post_nopriv_myapp_add_note', receive_note( ... ) ); // A visitor
```

### Clean on the way in, escape on the way out

`sanitize_*( wp_unslash( ... ) )` around input, and `esc_*()` around every value in a view: `<?= esc_html( get_the_title( $note ) ) ?>`.

### Test every promise

For each action, test that it works, that it refuses bad data, and that it refuses people who may not. `site.get( path )` and `site.post( path, fields )` act as a visitor. `site.php( code, input, role )` runs code inside WordPress as a role such as `editor`. A PHP warning fails the test.

```js
const add = ( input, role ) => site.php( `return wp_get_ability( 'my-app/add-note' )->execute( $input );`, input, role );

test( 'only people who may publish add notes', async () => {
	assert.ok( ( await add( { title: 'Milk' }, 'author' ) ) > 0 );
	assert.equal( ( await add( { title: '' }, 'author' ) ).error, 'myapp_incomplete' );
	assert.equal( ( await add( { title: 'Milk' }, 'subscriber' ) ).error, 'ability_invalid_permissions' );
} );

test( 'everyone votes once', async () => {
	const vote = () => site.php( "return MyApp\\add_vote( 1, 'ann@example.org' );" );
	assert.equal( await vote(), true );
	assert.equal( ( await vote() ).error, 'myapp_voted' );
} );

test( 'a visitor sends a note with the form', async () => {
	const form = { action: 'myapp_add_note', title: 'Milk', _wpnonce: await site.php( "return wp_create_nonce( 'myapp_add_note' );" ) };
	assert.match( ( await site.post( '/wp-admin/admin-post.php', form ) ).url, /myapp_answer=saved/ );
	assert.equal( ( await site.post( '/wp-admin/admin-post.php', { ...form, _wpnonce: 'wrong' } ) ).status, 403 );
} );
```

## Limits

Tell the person about those that matter for the app.

- **Agents.** Abilities are there, but an agent reaches them only if the site has the "AI agent" option of the lean WordPress installer.
- **Email.** Playground does not send any. Test it on the real site.
- **Not for real sites yet.** Lean core cannot update itself yet.

## Put it on a site

Push this folder to a GitHub repository of its own. The person sets up a site with the [installer](https://github.com/draganescu/lean-wp#the-installer) and adds the address of the repository as a plugin. They approve it, because it is code. `.gitattributes` keeps the tests and tools out of the site.
