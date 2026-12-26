# lean-wp

Cuts each WordPress release into a lean core and turns everything else into plugins you can add.

No file of WordPress is edited. The repository holds a list of cuts and some short files, not a copy of WordPress. Each new release goes through the same script, so upstream fixes keep arriving.

## Install it

Every [release](https://github.com/draganescu/lean-wp/releases) has these files:

- `lean-core.zip`: WordPress without the parts below. It unpacks to `wordpress/`, like the official download.
- `lean-<part>.zip`: one plugin for each removed part
- The bundled themes, Hello Dolly and Akismet, each as its own zip
- `lean-framework.zip`: what an AI agent needs to [build an app](#build-an-app-on-it)
- `manifest.json`: every file with its version, checksum and requirements, in the order to install them

Install lean core as you would install WordPress. Then put the plugins you want in `wp-content/plugins` and activate them in the order of the manifest.

A plugin puts its files back at their original paths when you activate it, and takes them away when you deactivate it. Core uses them from the next request on. So other plugins find each file, class and address where they expect it. For this, PHP needs to be able to write to the WordPress directory. For a moment, visitors see the maintenance message of WordPress.

Keep `wp-content/mu-plugins/0-lean.php`. It lets WordPress run without the parts, and the site stops without it. If `wp-config.php` sets another place for `wp-content` or for must-use plugins, move the file there.

A new lean core has no web pages, no sign-in screen, no admin and no web API. Add a theme and the plugins you need before you use it.

### Versions

A release has the version of the WordPress it is cut from, always with three numbers: WordPress 7.2 becomes 7.2.0. Lean core and the `lean-` plugins must have the same version. Themes, Hello Dolly and Akismet are unchanged copies, so they keep their own version and update from WordPress.org.

## The plugins

| Plugin | Contents | Requires |
| --- | --- | --- |
| `lean-admin-screens` | Functions that build admin screens, such as `WP_Screen`, `WP_List_Table` and the settings functions |  |
| `lean-ajax-actions` | Actions of the block editor and the media library in `admin-ajax.php` | `lean-admin-screens` |
| `lean-scripts` | Block editor, scripts, styles and images |  |
| `lean-theme-support` | Theme support: block styles and fonts | `lean-scripts` |
| `lean-block-themes` | Block theme support | `lean-theme-support` |
| `lean-comment-form` | Comment form handler |  |
| `lean-classic-editor` | Classic editor | `lean-scripts` |
| `lean-classic-themes` | Classic theme support: widgets, menus and the Customizer | `lean-scripts`, `lean-theme-support` |
| `lean-local-sign-in` | Local sign-in | `lean-scripts` |
| `lean-rest-api` | REST API |  |
| `lean-classic-admin` | Classic Admin | `lean-admin-screens`, `lean-ajax-actions`, `lean-block-themes`, `lean-classic-editor`, `lean-classic-themes`, `lean-link-export`, `lean-local-sign-in`, `lean-old-names`, `lean-rest-api`, `lean-scripts`, `lean-theme-support` |
| `lean-link-export` | Link export, and the functions for the old list of links |  |
| `lean-multisite` | Multisite: networks of sites |  |
| `lean-multisite-admin` | Multisite admin screens | `lean-classic-admin`, `lean-multisite` |
| `lean-multisite-sign-up` | Multisite sign-up and activation | `lean-local-sign-in`, `lean-multisite` |
| `lean-old-names` | Functions and files that WordPress has replaced, such as `get_page_by_title()` |  |
| `lean-post-by-email` | Posting by email |  |
| `lean-trackbacks` | Incoming trackbacks |  |
| `lean-xml-rpc` | XML-RPC and pingbacks |  |
| `lean-oauth` | OAuth server for agents and apps | `lean-local-sign-in`, `lean-rest-api` |
| `lean-wpcom-sign-in` | Sign-in with WordPress.com | `lean-local-sign-in` |

Themes require `lean-comment-form`, `lean-scripts`, and `lean-block-themes` or `lean-classic-themes`.

### Choose an admin

`lean-classic-admin` is the admin of WordPress. It is one choice, not a requirement: a plugin can be the admin instead.

[WordPress for Writers](https://github.com/draganescu/wordpress-for-writers) is one. It is only for writing posts. It needs `lean-ajax-actions`, `lean-classic-editor`, `lean-local-sign-in`, `lean-rest-api`, `lean-scripts` and `lean-theme-support`, and the installer adds these with it. Settings, plugins and users have no screens then, so an agent or WP-CLI manages them.

A plugin that wants to be the admin does two things:

- It answers at an address that core has, such as `admin-post.php?action=<name>`, because `admin.php` comes with the classic admin.
- It gives that address with the `lean_admin_url` filter. Then `/wp-admin/`, `/admin` and the end of the installer lead there.

If it builds its screens with the functions of WordPress, it also needs `lean-admin-screens`.

```php
add_filter( 'lean_admin_url', fn( $url ) => $url ?: admin_url( 'admin-post.php?action=my_admin' ) );
```

### Choose how to sign in

Core has no sign-in of its own. `lean-local-sign-in` is the sign-in page of WordPress, with a password. Two plugins in [`sign-in/`](sign-in) build on it:

- **`lean-oauth`** makes the site its own OAuth server. An agent or app opens the site in the browser of the person, who signs in and approves it. It gets a token that lasts an hour and that it can renew. The server is the one proposed for the MCP Adapter in [WordPress/mcp-adapter#437](https://github.com/WordPress/mcp-adapter/pull/437). `bin/package-sign-in.sh` adds a fixed version of it, unchanged. Once the MCP Adapter ships it, this plugin can go.
- **`lean-wpcom-sign-in`** adds "Continue with WordPress.com" to the sign-in page. The site registers itself with WordPress.com on first use, so there is no app to create. A WordPress.com account opens only the user that connected it: while signed in, by entering the password once, or with a link that the site sends by email. The email address at WordPress.com is not compared.

WordPress.com only says who a person is. It does not give agents access to the site, so agents need `lean-oauth` with both choices.

Setup offers two choices, and you can take both:

| Choice | People | Agents and apps |
| --- | --- | --- |
| Local sign-in | A password | OAuth |
| WordPress.com sign-in | WordPress.com, no password | OAuth |
| Both | Either | OAuth |
| None | A password | An application password |

The owner of a new site can claim it with one trip to WordPress.com. Without Local sign-in, such a site takes no passwords from the start.

With only WordPress.com, the site stops taking passwords when the first administrator has connected an account. Until then the password works, so that the owner is not locked out. From then on the sign-in page has no password form, and WordPress refuses passwords everywhere, also in XML-RPC. Application passwords still work, because they are long and random. "Lost your password?" becomes a link by email that connects a WordPress.com account, for new users and for people who lost theirs.

If WordPress.com cannot be reached, let passwords in again on the server: run `wp option update lean_password_sign_in 1`, or rename the folder `wp-content/plugins/lean-wpcom-sign-in`.

Good to know about `lean-oauth`:

- It needs HTTPS, except on a local site, and readable addresses. The web server has to hand `/.well-known/oauth-protected-resource` and `/.well-known/oauth-authorization-server` to WordPress. If it does not, the installer gives the agent an application password instead.
- An administrator approves each new app once for the site. Then each user approves it for their own account.
- Apps name themselves with the address of a public document (Client ID Metadata Documents), as MCP recommends. An app that can only use Dynamic Client Registration cannot connect by itself. With `lean-classic-admin`, add it under Settings > OAuth Clients.
- To disconnect an app, delete its application password in the profile, or with `wp user application-password delete`.

### What other plugins need

Lean core is for plugins and themes that work with WordPress 7.2 or later. It keeps the functions and base classes that they call or extend while they load, or has stand-ins for them. So a plugin that adds a widget, a REST route or an admin screen does not stop the site. It just has no effect until the part is there:

- A REST route answers only with `lean-rest-api`. That includes the HTTP server of the MCP Adapter.
- Widgets and classic menus show only with `lean-classic-themes`.
- Admin screens need `lean-classic-admin`. Without `lean-admin-screens`, a plugin can still register settings, boxes and tables, but they do nothing.
- The classic editor (`wp_editor()`) needs `lean-classic-editor`.
- A plugin that calls an old function, such as `get_page_by_title()`, stops with a fatal error without `lean-old-names`. WordPress marks these functions as deprecated.
- A site that is already a multisite network needs `lean-multisite`. It stops without it.
- `admin-ajax.php` and `admin-post.php` are in core, for the actions of plugins. The actions of WordPress itself come with `lean-ajax-actions`. Those that belong to a screen of the classic admin also need `lean-classic-admin`.

Scripts and styles of WordPress, such as jQuery, need `lean-scripts`. Without it, a plugin's own scripts still load, but those that build on WordPress scripts do not work.

### What stays in core, and why

Core is the framework: what a plugin or an app builds on. What serves only a screen, a theme or a network is in a part.

- **All core blocks.** They are the building blocks of content, and lean core shows them without any part.
- **Uploads, installs and updates.** This is most of what is left in `wp-admin/includes`.
- **The functions for themes in `theme.php` and `template.php`, and `WP_Theme`.** Plugins and hundreds of places in core call them.
- **The REST server class and the base class for REST controllers.** Plugins and abilities build on them.
- **The code for hidden blocks, and the code that removes custom CSS from the blocks of untrusted users.** Without it, hidden blocks would show, and untrusted users could save CSS.
- **The checks for multisite.** About 50 files ask whether the site is a network. On a single site this does nothing. A network without `lean-multisite` answers with a message that names the plugin.
- **A few functions for pingbacks and the Customizer.** They are in the same files as code that core needs, and we do not edit files.

### Stand-ins

WordPress loads some files without checking that they are there. When such a file is in a part, lean core has a stand-in at the same path: an empty file, or a short one with the functions and classes that core and plugins still call. The part replaces it with the original, and puts it back when you deactivate the part.

### Good to know

- While a part is off, its data does not follow. For example, the REST API is not told about a change, and menus do not notice a deleted page.
- If you activate a part from the command line, the web server can take about two seconds to notice, because PHP keeps files in memory (OPcache). If your server has `opcache.validate_timestamps` off, restart PHP.
- If you turned on the JIT compiler of PHP, restart PHP after you activate a part or replace the files of WordPress. In our tests PHP 8.3 sometimes crashed at that moment. JIT is off unless you turn it on.
- Without `lean-theme-support`, lean core cannot tell which theme styles are safe. So if a user without full HTML rights saves some, it keeps none of them.
- If you copy a new lean core over a site, the active parts put their files back on the next request.
- If WordPress crashes, it emails a link to `wp-login.php`. That link works only with `lean-local-sign-in`.
- Lean core does not offer core updates, because the ones from WordPress.org would bring full WordPress back. Updates from this repository are not built yet, so do not run a real site on this.

## The installer

`installer/` sets up a new site from a release of this repository. The person opens the site in a browser, and their AI agent plans it with them. Or the person tells the agent "set up mysite.com", and the agent starts.

1. Put the contents of `lean-installer.zip` in an empty web folder. Open its address and press Start, or let an agent [start the setup](#let-an-agent-start). The browser that presses Start owns the setup.
2. The screen shows an MCP address. Any agent that speaks MCP can use it without signing in, because the address holds a key. The person can also plan the site on the screen, without an agent.
3. The plan is a [blueprint](https://github.com/WordPress/php-toolkit): the title, options, a theme, plugins, and the first pages and posts. It never holds code to run. Plugins come from the release, wordpress.org or GitHub.
4. The person or the agent starts the run. It installs lean core, then the blueprint runner of php-toolkit does the rest in a separate folder. The site moves into place only if everything worked.
5. The person becomes the owner with the [sign-in of the site](#become-the-owner). All keys stop working and the installer deletes itself.

Only the owner of the setup can approve code from GitHub, let agents work on the finished site, or become the owner of the site.

### Let an agent start

The address of a new site tells an agent what to do. The agent sends one request, with the address as it opened it:

```sh
curl -d 'url=https://mysite.com/' 'https://mysite.com/?setup-new'
```

| In the answer | Meaning |
| --- | --- |
| `site` | The address of the site |
| `tools` | The MCP address. It also takes plain POST requests, so the agent does not need an MCP client. |
| `claim` | The claim link, which the agent gives to the person |
| `next` | How to go on |

- The person opens the claim link and presses Continue. That browser then owns the setup, before or after the installation.
- The link works once. The first browser that presses Continue uses it up. Opening the link does not.
- **The agent holds the claim link, so it could use the link itself** and then approve code or become the owner. Setup cannot prevent that. The person would see that the link was already used, and should then not use the site.
- If the link is lost or somebody else used it, start again on the server. Before the installation, delete `lean-setup/state.php`. After it, empty the folder and unpack the installer again.
- If a host set `setup_key`, only a request with `&setup-key=<key>` can start the setup.

### Become the owner

The last page of setup asks for an email address, and then offers what the plan has:

| Sign-in in the plan | The person uses |
| --- | --- |
| Local sign-in, or none | A new username and password. With `lean-oauth`, agents then connect through the site's own OAuth server. |
| Another service, such as WordPress.com | An account there |
| Both | Either |

A sign-in plugin adds its service with two filters. Setup knows no service by name.

- `lean_setup_claim` gets `array( 'password' => true, 'links' => array() )`. The plugin adds a link with `label` and `url`, and sets `password` to false if the site is not meant to take passwords. If no plugin adds a link, the person always gets the password form.
- `lean_setup_owner` creates the owner once the service said who the person is: `apply_filters( 'lean_setup_owner', null, $username )`. It returns the new administrator, already signed in, a `WP_Error`, or null if this browser does not own a setup that waits for an owner.

Then the plugin sends the browser to `site_url( '/' )`, where setup finishes, or to `site_url( '/?setup-problem' )` if something failed. In that case setup offers a password too, so that nobody is locked out.

### The first pages and posts

An agent can write up to 20 pages and posts with `content` in `blueprint_update`, with 100,000 bytes of text together. They can be published or drafts. They replace the sample page and post of WordPress. Setup takes out scripts, forms and embedded frames.

In the blueprint they are standard `content`. The installer adds them itself, because the runner of php-toolkit 0.10.2 ignores the title, type and status of a post. Setup cannot choose a page as the front page yet, and cannot add images.

### What setup offers

[`catalog.json`](catalog.json) lists the choices, such as the admins. Setup reads it from the `main` branch when it starts, so a new choice needs neither a new installer nor a new release. It appears in every new setup as soon as the change is merged. A host can offer other choices with its own file, set as `catalog` in `lean-setup/config.php`.

The file has groups, and each group has options:

| Key | Meaning |
| --- | --- |
| `name` | A part of the release, or a name of its own. An agent adds the option by this name. |
| `title`, `about` | What the person and the agent read |
| `requires` | What to install: parts of the release, `wordpress.org:<slug>`, or addresses on GitHub. Not needed if `name` is a part. |
| `source`, `repository` | The zip and the repository of a plugin on GitHub that is the option itself |
| `theme` | A theme to start with, unless another one is chosen |
| `site_options` | Options of WordPress to set after the plugins started. |

- `start_with` lists the parts that a new setup starts with.
- An option is not shown if it requires a part that the release does not have.
- The catalog cannot skip an approval. The person still approves code from GitHub, and still has to choose anything that installs the MCP Adapter.

The **WordPress as you know it** option is a normal single site: Classic Admin with every part that is not for networks, and the default theme. Akismet and Hello Dolly are not in it.

Setup warns the person and the agent if the plan has no option of the `admin` group, or only an agent on a site without HTTPS, because then nobody could manage the finished site.

The **AI agent** option is an admin without screens. It installs the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) and the [AI plugin](https://wordpress.org/plugins/ai/), and switches on every feature of the AI plugin that has abilities. The abilities that generate text, images or speech work only after an AI provider is connected, which needs `lean-classic-admin`. Automatic checks of comments from guests stay off.

The server needs PHP 8.1 or later with SQLite, MySQL or both, a command-line PHP that the web server may start, and a folder that PHP can write to. A host that prepares sites can set `setup_key` in `lean-setup/config.php`, so that no one else can press Start first.

`installer/lean-github-plugins` is an ordinary plugin that the installer starts with. It adds plugins from GitHub, either a repository that is one plugin or one plugin out of a release that holds many, such as the releases of this repository. Parts of lean core always come from the release with the same version as the core. It also offers updates for plugins and themes with `Update URI: https://github.com/owner/repo`.

### The database

A site keeps its data in a SQLite file unless somebody chooses a MySQL or MariaDB database. There are three ways to do that:

- **On the screen.** The person enters the server, database name, user, password and table prefix. An agent can do the same with the tool `database_set`, but only for a server on the same machine. Only the person can choose a server on another machine, because whoever runs the database of a site can take over the site.
- **With the script, if there is no database server yet.** `sudo sh lean-setup/database.sh` installs MariaDB with apt, dnf or apk, makes a database with its own user and random password, and tells setup about it. If MySQL or MariaDB is there already, it only adds the database and the user. An agent that can run commands on the server can do this.
- **From the environment, in a container.** Setup reads the variables of the WordPress image for Docker: `WORDPRESS_DB_HOST`, `WORDPRESS_DB_NAME`, `WORDPRESS_DB_USER`, `WORDPRESS_DB_PASSWORD` and `WORDPRESS_TABLE_PREFIX`.

Setup connects before it accepts a database, and refuses one that already has tables with the same prefix. If a run fails, it removes the tables that this run made. The password is not in the blueprint, and setup shows it to nobody, not even to the agent that entered it.

`bin/package-installer.sh build/release` adds both zips to a release. `php tests/installer.php build/release` then installs a site from it, with the test in the place of the person and the agent. Add `mysql://user:password@127.0.0.1:3306/database` to install it on an empty database.

## Build an app on it

[`framework/`](framework) is what an AI agent works with when someone asks it for an app, in place of Laravel, Next.js or code from nothing. Unpack `lean-framework.zip` from a release and tell the agent what you want. It starts with an empty app that runs.

- [`AGENTS.md`](framework/AGENTS.md) is the one page that an agent reads first. [`GUIDE.md`](framework/GUIDE.md) has the rules with a pattern for each, and the limits, for when it needs them.
- [`kit.php`](framework/kit.php) handles pages and forms for the app: tokens, permissions, input, redirects and the HTML around a page. It uses only functions of normal WordPress.
- [`FUNCTIONS.md`](framework/FUNCTIONS.md) lists the WordPress functions that small apps use most. An app may use all of WordPress, with its tables and `$wpdb`. The tests fail if it calls a function that lean core does not have.
- [PHPStan](https://phpstan.org/) checks the types of the app against those of WordPress, as part of the tests.
- `npm start` and `npm test` run the app on lean core in [Playground](https://wordpress.github.io/wordpress-playground/), so you only need Node 24. Playground installs WordPress through `wp-admin/install.php`, which lean core does not have, so the framework puts a small one there.
- An app names the [plugins](#the-plugins) it needs under `lean` in `package.json`, and Playground installs them. `AGENTS.md` starts with what is one install away.
- `npm run test:wordpress` runs the same tests on normal WordPress.

`bin/package-framework.sh build/release` adds the zip to a release. `tests/framework.sh build/release` runs the empty app, and then an app made of the patterns in `AGENTS.md` and `GUIDE.md`, on lean core and on normal WordPress.

## Make a release

Run the **Release** action. It downloads the latest WordPress, checks it against the checksums of WordPress.org, cuts it, runs all checks and publishes the result. If there is already a release for that version, it is replaced once the new one is complete.

## Work on it

You need PHP 8.1 or later with SQLite and zip, plus git, jq and unzip.

```sh
php bin/fetch.php latest build/wordpress
php bin/cut.php build/wordpress build/cut
php bin/verify.php build/wordpress build/cut
php bin/pack.php build/cut build/release
bin/package-installer.sh build/release
bin/package-sign-in.sh build/release
bin/package-framework.sh build/release
tests/run.sh build/release
```

- [`cut.json`](cut.json) says which file goes to which part. Files that no rule names stay in core.
- [`stand-ins/`](stand-ins) holds the [stand-ins](#stand-ins) that are not empty. `bin/cut.php` makes the empty ones.
- [`additions/`](additions) holds the code that installs and removes parts, and one short file for each part that core has hooks or calls for. That file is loaded only while the part is missing. It removes the hooks and stands in for the functions that others still call.
- [`templates/part.php`](templates/part.php) is the main file of each `lean-` plugin.

### What is checked

- `bin/cut.php` stops if a rule or a stand-in no longer matches anything, because that means WordPress changed something.
- `bin/verify.php` confirms that core and the parts add up to the release, byte for byte, and that every file that WordPress always loads is there.
- `bin/verify.php` also stops if WordPress adds, changes or removes a function in a file that has a stand-in. [`originals.txt`](originals.txt) lists those functions and their arguments. Update the stand-in if core or plugins need the change. Then run `php bin/verify.php build/wordpress build/cut accept`, which writes the list again. It does not notice a change inside a function.
- `tests/run.sh` installs lean core on SQLite and activates the plugins you name. It checks content and permissions, the public site, the web APIs, the admin screens and a multisite network, as far as the parts are there. It fails on any PHP warning. Then it deactivates the plugins and checks that lean core is back to what it was.
- With `MYSQL_HOST`, `MYSQL_USER` and `MYSQL_PASSWORD` set, `tests/run.sh` uses that server instead of SQLite.
- `tests/database.sh` runs the installer's database script in a fresh container.
- `tests/each.sh` does that for each plugin alone, and for everything but one plugin.
- The checks also run with WooCommerce, which has to sell a product on lean core.

```sh
tests/run.sh build/release lean-classic-admin twentytwentyfive
tests/run.sh build/release all -lean-rest-api
```

They do not cover MySQL, networks that use subdomains, or anything in a browser, such as the block editor. They do not run core's own test suite.
