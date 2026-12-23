# lean-wp

Cuts a WordPress release down to a lean core and turns the rest into optional packages.

The fork is a list of cuts, not a copy of WordPress. Each new release goes through the same script, so upstream fixes keep arriving.

## Use it

You need PHP 8.1 or later with SQLite, and git.

```sh
bin/fetch.sh 7.2 build/wordpress
php bin/cut.php build/wordpress build/cut
php bin/verify.php build/wordpress build/cut
tests/run.sh build/cut
```

`build/cut` then holds:

- `core/`: the lean core, which runs on its own
- `packages/`: the removed parts, each with its files at their original paths
- `dropped/`: files that do not ship at all, kept only so the cut can be verified
- `manifest.json`: the version, the packages with what they require, and a checksum for every file

To put a part back, copy its package over the core.

## What gets cut

The rules are in [`cut.json`](cut.json). Files that no rule names stay in core.

| Package | Contents | Requires |
| --- | --- | --- |
| `classic-admin` | The `wp-admin` screens | `local-sign-in`, `scripts` |
| `local-sign-in` | `wp-login.php`, sign-up and activation | `scripts` |
| `scripts` | The block editor and all other scripts, styles and images | |
| `comment-form` | `wp-comments-post.php` | |
| `legacy` | Trackbacks, link export and posting by email | |
| `theme-*` | One package per bundled theme | `scripts` |

XML-RPC (`xmlrpc.php`) and Hello Dolly are dropped.

Two kinds of `wp-admin` file stay in core. `wp-admin/includes` is a library that core itself loads, and core reads `view-transitions.css` while it starts.

## What is checked

- `bin/cut.php` stops if a rule no longer matches anything, because that means WordPress moved something.
- `bin/verify.php` confirms that core, packages and dropped files add up to the release, byte for byte.
- `tests/run.sh` installs a cut on SQLite and checks content, permissions and extension points over HTTP. Name packages after the directory to add them. With the admin and sign-in added, it also signs in and opens five admin screens:

  ```sh
  tests/run.sh build/cut classic-admin local-sign-in scripts
  ```

The checks do not cover MySQL, multisite, the front end or the block editor in a browser. They do not run core's own test suite.

## Not done yet

- **Core updates.** A lean site still asks wordpress.org for its next core version, and that update would bring full WordPress back. Do not run a real site on this yet.
- **REST API and XML-RPC code.** The REST API is still in core, and so is the code behind `xmlrpc.php`.
- **Akismet.** The GitHub mirror that `bin/fetch.sh` uses does not include it.
