# Build an app on lean WordPress

You are building an app for a person. This folder is a small finished app, Events: visitors see events and book a seat. Change it into the app they asked for.

The app is one WordPress plugin. It runs on [lean WordPress](https://github.com/draganescu/lean-wp), which is WordPress without its admin, themes, editor and scripts. It gives you content, users, permissions, addresses, email and scheduled work.

## Run it

You need Node 24.18 or later, because Playground asks for it. PHP and a database come with Playground, which downloads lean core on the first run.

```sh
npm install       # about 580 MB, once
npm run check     # a second: is everything in FUNCTIONS.md?
npm test          # under a minute: the check, then the tests on a new site
npm start         # http://127.0.0.1:9400, keeps its data in .site/
```

## Does it fit?

Take the app, leave only its content, and ask if that is still the product in a smaller form. A shop leaves a catalog, a course leaves lessons, a club leaves its directory. Those fit. Chat, banking and analytics do not. Say so before you build one.

## Steps

1. Write down what the app stores, who does what, and which pages it has. Ask the person only what you cannot decide.
2. Rename the app everywhere: the plugin name and `namespace` in each file, and the prefix `events_` of types, hooks and forms.
3. Change the files in this order, and the tests with them:

| File | Holds |
| --- | --- |
| `src/data.php` | What the app stores |
| `src/actions.php` | What the app does. All rules are here. |
| `src/abilities.php` | What agents and other programs may do |
| `src/pages.php` | Which view shows a page, and the forms that arrive |
| `views/` | The HTML |
| `assets/` | Styles and scripts |
| `tests/` | What the app promises |

4. Run `npm test` until it passes. Then run `npm start`, open the pages and use them like a visitor.
5. Tell the person what works, what you left out, and the [limits](#limits) that matter for them.

## Rules

**Functions.** Use only what [FUNCTIONS.md](FUNCTIONS.md) lists. Do not change the tables or `tools/` to make the check pass. If you need something else, ask the person first.

**One declaration for each kind of data.** `src/data.php` names each type once, with all its fields, their `type` and their `sanitize_callback`. Give each kind of data that has fields of its own its own post type. Link two entries with `post_parent`, or with a field that holds the ID.

**Private data stays private.** A type is `'public' => false` unless every visitor may read every entry. Names, email addresses, orders and messages are never public. Save them with the status `private`.

**One function for each action.** The function in `src/actions.php` checks the data and returns the result or a `WP_Error`. The form and the ability both call it.

**Check permission where the request arrives.** WordPress does not do it for you: `wp_insert_post()` and `get_posts()` work for anyone who reaches them.

- An ability has a `permission_callback` with `current_user_can()`.
- A form checks its nonce first. If it is not for everyone, it then checks `current_user_can()`.
- An ID from outside can be anything. Check its type and status, and if it belongs to this person.

**Clean on the way in, escape on the way out.** `sanitize_*( wp_unslash( ... ) )` around input, `esc_*()` around every value in a view.

**Test every promise.** For each action, test that it works, that it refuses bad data, and that it refuses people who may not. `site.get()` and `site.post()` act as a visitor. `site.php( code, input, role )` runs code inside WordPress as a role such as `editor`. A PHP warning fails the test.

## Limits

Tell the person about those that matter for the app.

- **The last seat.** Checking and then saving is not safe when people press at the same moment. In a test with 8 requests at once, 18 of 20 slots were booked twice. That is fine for a club evening, not for ticket sales or payments.
- **Searching by field.** Fields are stored as text without an index on the value. With 100,000 bookings, listing one month took more than half a second.
- **Sign-in and screens.** Lean core has neither. Visitors can use pages and forms. For people who sign in, the site needs `lean-local-sign-in`. To manage entries on screens, it needs `lean-classic-admin`.
- **Agents.** Abilities are there, but an agent reaches them only if the site has the "AI agent" option of the lean WordPress installer.
- **Email.** Playground does not send any. Test it on the real site.
- **Not for real sites yet.** Lean core cannot update itself yet.

## Put it on a site

Push this folder to a GitHub repository of its own. The person sets up a site with the [installer](https://github.com/draganescu/lean-wp#the-installer) and adds the address of the repository as a plugin. They approve it, because it is code. `.gitattributes` keeps the tests and tools out of the site.
