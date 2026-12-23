# lean-wp

Cuts a WordPress release down to a lean core and turns the rest into optional packages.

The fork is a list of cuts and a few small patches, not a copy of WordPress. Each new release goes through the same script, so upstream fixes keep arriving.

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
| `classic-admin` | The `wp-admin` screens | `local-sign-in`, `rest-api`, `scripts` |
| `comment-form` | `wp-comments-post.php` | |
| `hello-dolly` | The Hello Dolly plugin | |
| `link-export` | `wp-links-opml.php` | |
| `local-sign-in` | `wp-login.php` | `scripts` |
| `multisite-sign-up` | Sign-up and activation on a multisite network | `local-sign-in` |
| `post-by-email` | `wp-mail.php` | |
| `rest-api` | The REST server and all its routes | |
| `scripts` | The block editor and all other scripts, styles and images | |
| `theme-*` | One package per bundled theme | `scripts` |
| `trackbacks` | `wp-trackback.php` | |
| `xml-rpc` | `xmlrpc.php`, its server and client, and outgoing pingbacks | |

Two kinds of `wp-admin` file stay in core. `wp-admin/includes` is a library that core itself loads, and core reads `view-transitions.css` while it starts.

Plugins that use the REST API need the `rest-api` package. A plugin that extends one of its classes stops the site without it. Core keeps `rest-api.php` and the request and response classes, because other parts of core call them.

## Patches

Most parts leave without a change to core. Two do not, so each has a patch in [`patches/`](patches):

- `rest-api.patch` loads the REST API only if its files are there, and stops core from pointing to it.
- `xml-rpc.patch` does the same for XML-RPC and pingbacks. The installer used the pingback header to test pretty permalinks, so it now looks for the short link of the post instead.

The patches fit WordPress 7.1 and 7.2. If a new release changes the lines around them, the cut stops.

## What is checked

- `bin/cut.php` stops if a rule no longer matches anything or a patch no longer fits, because that means WordPress changed something.
- `bin/verify.php` confirms that core and the packages add up to the release, byte for byte, apart from the patches.
- `tests/run.sh` installs a cut on SQLite, then checks content and permissions inside WordPress and the public site over HTTP. Name packages after the directory to add them, and their own checks run too:

  ```sh
  tests/run.sh build/cut classic-admin local-sign-in rest-api scripts
  ```

The checks do not cover MySQL, multisite, the front end or the block editor in a browser. They do not run core's own test suite.

## Not done yet

- **Core updates.** A lean site still asks wordpress.org for its next core version, and that update would bring full WordPress back. Do not run a real site on this yet.
- **A web API for the lean core.** MCP and GraphQL plugins are the likely choices, but no check here covers them yet.
- **Akismet.** The GitHub mirror that `bin/fetch.sh` uses does not include it.
