# Build an app on lean WordPress

You are building an app for a person. This folder has an empty app that runs, a list of common WordPress functions, and commands that run and test the app.

The app is one WordPress plugin. It runs on [lean WordPress](https://github.com/draganescu/lean-wp), which is WordPress without its admin, themes, editor and scripts. It gives you content, users, permissions, addresses, email and scheduled work. All of that works as you know it, with the same functions, `$wpdb` and tables, so the app runs on normal WordPress too.

## What is one install away

There is no theme. The app prints its whole pages, so nothing else gets into your HTML.

Every other part that was removed is a plugin. Add the ones that the app needs before you write code for them. Without its part, a function such as `register_rest_route()` or `add_menu_page()` does nothing. `npm start` and `npm test` stop and name the part when the app calls one of those that are easy to miss.

| The app needs | Add |
| --- | --- |
| A sign-in page, `/wp-login.php` | `lean-local-sign-in` |
| REST addresses, `/wp-json/` | `lean-rest-api` |
| The admin, `/wp-admin/`, with menus and screens. Brings sign-in, REST and the block editor. | `lean-classic-admin` |
| Scripts of WordPress, such as jQuery and the block editor | `lean-scripts` |
| Themes, menus and widgets | `lean-block-themes` or `lean-classic-themes` |

Name them in `package.json`, such as `"lean": [ "lean-rest-api" ]`. `npm start` and `npm test` then install them with everything they require. Add only what the app needs, because each part makes the start slower. The other parts are in the [README](https://github.com/draganescu/lean-wp#the-plugins).

## Pages and forms: use `kit.php`

`kit.php` does what you would otherwise write by hand. Do not write this yourself:

- `page()` answers an address. It prints the HTML around your body, sends people to sign in, answers "not allowed" (403) and "not found" (404), and turns caching off.
- `action()` handles a form. It checks the token and the permission, removes slashes, checks and cleans each field, and goes back to the page with your message.

```php
page(
	'notes',
	'everyone',
	function () {
		if ( current_user_can( 'manage_options' ) ) {
			foreach ( get_posts( array( 'post_type' => 'myapp_note', 'post_status' => 'private' ) ) as $note ) {
				echo '<p>' . e( $note->post_title ) . '</p>' . button( 'delete-note', array( 'id' => $note->ID ), 'Delete' ); // One click.
			}
		}
		echo form( 'add-note' ) . '<label>Title <input name="title" required></label><button>Add</button></form>';
		return 'Notes'; // The title. Return null for "not found".
	}
);
page( 'notes/{id}', 'manage_options', fn( int $id ) => 'myapp_note' === get_post_type( $id ) ? get_the_title( $id ) : null );

action(
	'add-note',
	'everyone',
	array( 'title' => 'text', 'stars' => 'number?' ),
	function ( array $in ) {
		$note = add_note( $in['title'], (int) $in['stars'] );
		return is_wp_error( $note ) ? $note : 'Added'; // A message, or a WP_Error.
	}
);
action(
	'delete-note',
	'manage_options',
	array( 'id' => 'number' ),
	fn( array $in ) => 'myapp_note' === get_post_type( $in['id'] ) && wp_delete_post( $in['id'] ) ? 'Deleted' : 'This note is gone.'
);
```

- Who may do it: `'everyone'`, `'signed-in'`, or a permission such as `'manage_options'`.
- Fields: `text`, `lines`, `email`, `date` (2026-12-31), `number`. A `?` allows an empty field.
- `e()` escapes text. Use it for every value that you print.
- On a screen of the WordPress admin, `form()` and `button()` work too. Print `answer()` there to show the message.
- The look is in `style.css`.

## Does it fit?

Take the app, leave only its content, and ask if that is still the product in a smaller form. A shop leaves a catalog, a course leaves lessons, a club leaves its directory. Those fit. Chat, banking and analytics do not. Say so before you build one.

## Run it

You need Node 24.18 or later, because Playground asks for it. PHP and a database come with Playground, which downloads lean core on the first run.

```sh
npm install   # about 580 MB, once
npm test      # under a minute: your tests, the check for missing functions, and PHPStan
npm start     # http://127.0.0.1:9400, a new site each time
```

## Finish

Give the app its name in the header of `app.php`, and change `namespace MyApp` in every file, also in `kit.php`. Run `npm test` until it passes, then open the pages and use them like a visitor. Tell the person what works, what you left out and which parts the site needs.

[GUIDE.md](GUIDE.md) has more, for when you need it: a table of your own, abilities for agents, types, tests, the limits, and how the app gets on a site. [FUNCTIONS.md](FUNCTIONS.md) lists common functions of WordPress.
