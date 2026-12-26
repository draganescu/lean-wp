# Guide

Read the part that you need. [AGENTS.md](AGENTS.md) comes first.

## Steps

1. Write down what the app stores, who does what, and which pages it has. Ask the person only what you cannot decide.
2. Name the app: the header of `app.php`, and `namespace MyApp` in every file. Names of types, hooks and forms start with the namespace in small letters, such as `myapp_`. Keep `app.php` as the main file.
3. Write the app in this order, each part with its tests. Load each file with `require` in `app.php`.

| File | Holds |
| --- | --- |
| `src/data.php` | What the app stores |
| `src/actions.php` | What the app does. All rules are here. |
| `src/abilities.php` | What agents and other programs may do |
| `src/pages.php` | The pages and forms |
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
	const token = ( await site.get( '/notes/' ) ).text.match( /value="add-note"><input type="hidden" name="token" value="(\w+)"/ )[ 1 ];
	assert.match( ( await site.post( '/notes/', { do: 'add-note', token, title: 'Milk' } ) ).text, /Added/ );
	assert.equal( ( await site.post( '/notes/', { do: 'add-note', token: 'wrong', title: 'Milk' } ) ).status, 403 );
} );
```

## Limits

Tell the person about those that matter for the app.

- **Agents.** Abilities are there, but an agent reaches them only if the site has the "AI agent" option of the lean WordPress installer.
- **Email.** Playground does not send any. Test it on the real site.
- **Not for real sites yet.** Lean core cannot update itself yet.

## Put it on a site

Push this folder to a GitHub repository of its own. The person sets up a site with the [installer](https://github.com/draganescu/lean-wp#the-installer) and adds the address of the repository as a plugin. They approve it, because it is code. `.gitattributes` keeps the tests and tools out of the site.
