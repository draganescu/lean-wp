# lean-wp

Cuts a WordPress release down to a lean core and turns the rest into optional packages.

The fork is a list of cuts, a few small patches and seven short files, not a copy of WordPress. Each new release goes through the same script, so upstream fixes keep arriving.

## Use it

You need PHP 8.1 or later with SQLite, and git.

```sh
bin/fetch.sh 7.2 build/wordpress
php bin/cut.php build/wordpress build/cut
php bin/verify.php build/wordpress build/cut
tests/run.sh build/cut
```

`build/cut` then holds:

- `core/`: the lean core, which runs on its own. It has no web API and no admin until you add one.
- `packages/`: the removed parts, each with its files at their original paths
- `manifest.json`: the version, the packages with what they require, and a checksum for every file

To put a part back, copy its package over the core. Core notices the files and uses them.

## What gets cut

The rules are in [`cut.json`](cut.json). Files that no rule names stay in core.

Nothing is thrown away: every removed file is in exactly one package.

| Package | Contents | Requires |
| --- | --- | --- |
| `block-themes` | Block templates and template parts | `theme-support` |
| `classic-admin` | The `wp-admin` screens, the code only they use, and the toolbar | `block-themes`, `classic-editor`, `classic-themes`, `local-sign-in`, `rest-api`, `scripts`, `theme-support` |
| `classic-editor` | The classic editor and TinyMCE | `scripts` |
| `classic-themes` | Widgets, classic menus and the Customizer | `scripts`, `theme-support` |
| `comment-form` | `wp-comments-post.php` | |
| `hello-dolly` | The Hello Dolly plugin | |
| `link-export` | `wp-links-opml.php` | |
| `local-sign-in` | `wp-login.php` | `scripts` |
| `multisite` | Networks of sites | |
| `multisite-admin` | The network admin and My Sites screens | `classic-admin`, `multisite` |
| `multisite-sign-up` | Sign-up and activation on a multisite network | `local-sign-in`, `multisite`, `theme-support` |
| `post-by-email` | `wp-mail.php` | |
| `rest-api` | The REST server and all its routes | |
| `scripts` | The block editor and all other scripts, styles and images | |
| `theme-support` | What both kinds of theme use: block styles, fonts and fallback templates | `scripts` |
| `theme-*` | One package per bundled theme | `scripts`, and `block-themes` or `classic-themes` |
| `trackbacks` | `wp-trackback.php` | |
| `xml-rpc` | `xmlrpc.php`, its server and client, and outgoing pingbacks | |

### What stays in core, and why

- **Most of `wp-admin/includes`.** It is a library that core loads for uploads, installs and updates. Core also reads `view-transitions.css` while it starts.
- **`theme.php`, `template.php` and `WP_Theme`.** Hundreds of places in core call them.
- **The code that reads `theme.json`.** Core uses it to clean styles that untrusted users save.
- **The code for hidden blocks and custom CSS on blocks.** Without it, hidden blocks would show, and untrusted users could save CSS.
- **The checks for multisite.** About 50 files in core ask whether the site is a network, and the database code can switch between sites. On a single site this does nothing. Taking it out would mean patching all those files.
- **`rest-api.php` and the request and response classes.** Other parts of core call them.

### What sites and plugins need

- A site that is already a multisite network needs `multisite`. It stops without it.
- A plugin that extends a REST API class needs `rest-api`.
- A plugin that adds a widget, a sidebar or a classic menu needs `classic-themes`.
- A plugin that shows the classic editor needs `classic-editor`.
- A plugin that calls `admin-ajax.php`, on the front end too, needs `classic-admin`.

Without the package, such a plugin can stop the site.

## Changes to core

- [`patches/`](patches) makes core load a part only if its files are there. `xml-rpc.patch` also changes the installer: it used the pingback header to test pretty permalinks, so it now looks for the short link of the post instead.
- [`additions/`](additions) holds one short file for each part that core has hooks or calls for. It is loaded only while that part is missing. It removes the hooks, hides REST API routes that cannot work, and stands in for the few functions that core still calls.

The patches fit WordPress 7.1 and 7.2. If a new release changes the lines around them, the cut stops.

## The installer

`installer/` sets up a new site from a release of this repository. The person opens the site in a browser, and their AI agent plans it with them.

1. Put the contents of `lean-installer.zip` in an empty web folder and open its address. The browser that presses Start owns the setup.
2. The screen shows an MCP address. Any agent that speaks MCP can use it without signing in, because the address holds a key. The person can also plan the site on the screen, without an agent.
3. The plan is a [blueprint](https://github.com/WordPress/php-toolkit): the title, options, a theme and plugins. It never holds code to run. Plugins come from the release, wordpress.org or GitHub.
4. The person or the agent starts the run. It installs lean core, then the blueprint runner of php-toolkit does the rest in a separate folder. The site moves into place only if everything worked.
5. The person creates the owner's account. Both keys stop working and the installer deletes itself.

Only the person can approve code from GitHub, switch on agent access to the finished site, or become the owner.

The server needs PHP 8.1 or later with SQLite, a command-line PHP that the web server may start, and a folder that PHP can write to. A host that prepares sites can set `setup_key` in `lean-setup/config.php`, so that no one else can press Start first.

`installer/lean-github-plugins` is an ordinary plugin that the installer starts with. It adds plugins from GitHub, either a repository that is one plugin or one plugin out of a release that holds many, such as the releases of this repository. It also offers updates for plugins and themes with `Update URI: https://github.com/owner/repo`.

`bin/package-installer.sh 7.2.0 <dir>` builds both zips. `php tests/installer.php <dir>` installs a site from a folder that holds the assets of a release, with the test in the place of the person and the agent.

## What is checked

- `bin/cut.php` stops if a rule no longer matches anything or a patch no longer fits, because that means WordPress changed something.
- `bin/verify.php` confirms that core and the packages add up to the release, byte for byte, apart from `patches/` and `additions/`.
- `tests/run.sh` installs a cut on SQLite, then checks content and permissions inside WordPress and the public site over HTTP. It also checks that no hook in core calls missing code. Name packages after the directory to add them. The packages that they require come along, and their own checks run too:

  ```sh
  tests/run.sh build/cut classic-admin
  ```

With `multisite`, the test site also becomes a network, and the checks confirm that its sites work and stay apart.

The checks do not cover MySQL, networks that use subdomains, or anything in a browser, such as the block editor. They do not run core's own test suite.

## Not done yet

- **Core updates.** A lean site still asks wordpress.org for its next core version, and that update would bring full WordPress back. Do not run a real site on this yet.
- **A web API for the lean core.** MCP and GraphQL plugins are the likely choices, but no check here covers them yet.
- **Akismet.** The GitHub mirror that `bin/fetch.sh` uses does not include it.
