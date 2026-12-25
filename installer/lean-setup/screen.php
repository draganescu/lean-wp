<?php
/**
 * The page behind Screen::page(). It has $view, $nonce, $has_link and, after setup started, an owner.
 */

namespace Lean\Setup;

$host = htmlspecialchars( (string) ( $_SERVER['HTTP_HOST'] ?? '' ), ENT_QUOTES );
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup · <?php echo $host; ?></title>
<style nonce="<?php echo $nonce; ?>">
:root { --brand: #3858e9; --brand-dark: #2145e6; --text: #1e1e1e; --soft: #646464; --line: #dbdbdb; --ground: #fcfcfc; }
* { box-sizing: border-box; }
[hidden] { display: none !important; }
body { margin: 0; background: var(--ground); color: var(--text); font: 14px/22px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; }
.bar { display: flex; align-items: center; gap: 10px; padding: 12px 24px; background: #fff; border-bottom: 1px solid var(--line); }
.bar span:last-child { color: var(--soft); overflow-wrap: anywhere; }
main { max-width: 680px; margin: 0 auto; padding: 40px 24px 64px; display: flex; flex-direction: column; gap: 24px; }
section { display: flex; flex-direction: column; gap: 16px; }
h1 { margin: 0; font-size: 28px; line-height: 36px; font-weight: 600; }
h2 { margin: 0; font-size: 18px; line-height: 26px; font-weight: 600; }
p { margin: 0; }
.lead { font-size: 16px; line-height: 25px; color: var(--soft); margin-top: 6px; }
.soft { color: var(--soft); }
.card { background: #fff; border: 1px solid var(--line); border-radius: 8px; }
.card > * { padding: 16px 20px; }
.card > * + * { border-top: 1px solid var(--line); }
.stack { display: flex; flex-direction: column; gap: 12px; }
.row { display: flex; align-items: center; gap: 16px; }
.row > :first-child { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.row strong { display: block; font-weight: 600; }
button, .button { font: inherit; font-weight: 600; min-height: 40px; padding: 0 16px; border: 1px solid var(--brand); border-radius: 2px; background: #fff; color: var(--brand); cursor: pointer; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; flex: 0 0 auto; }
button:hover, .button:hover { border-color: var(--brand-dark); color: var(--brand-dark); }
.primary { background: var(--brand); color: #fff; }
.primary:hover { background: var(--brand-dark); color: #fff; }
button:disabled { background: #e8e8e8; border-color: #e8e8e8; color: #6b6b6b; cursor: default; }
.plain { border-color: transparent; background: transparent; padding: 0 8px; }
:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }
label, .label { font-weight: 600; }
input, select { font: inherit; width: 100%; min-height: 40px; padding: 0 12px; border: 1px solid #8c8c8c; border-radius: 2px; background: #fff; color: var(--text); }
.field { display: flex; flex-direction: column; gap: 6px; }
.address { display: flex; gap: 8px; }
.address input { font-family: Menlo, Consolas, monaco, monospace; font-size: 13px; min-width: 0; }
.dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #949494; margin-right: 8px; }
.on .dot { background: #008030; }
.notice { padding: 12px 16px; border-left: 4px solid var(--brand); background: #fff; box-shadow: 0 0 0 1px var(--line); overflow-wrap: anywhere; }
.notice.warn { border-color: #f0b849; background: #fef8ee; }
.notice.bad { border-color: #cc1818; background: #fcf0f0; }
.switch { min-width: 44px; min-height: 44px; padding: 0; border: 0; background: transparent; }
.switch i { width: 40px; height: 20px; border: 1px solid var(--text); border-radius: 10px; background: #fff; display: flex; align-items: center; padding: 0 3px; }
.switch i::after { content: ""; width: 12px; height: 12px; border-radius: 50%; background: var(--text); }
.switch[aria-checked="true"] i { background: var(--brand); border-color: var(--brand); justify-content: flex-end; }
.switch[aria-checked="true"] i::after { background: #fff; }
.switch:disabled { background: transparent; opacity: .5; }
progress { width: 100%; height: 6px; appearance: none; border: 0; border-radius: 3px; background: #e8e8e8; overflow: hidden; }
progress::-webkit-progress-bar { background: #e8e8e8; }
progress::-webkit-progress-value { background: var(--brand); }
progress::-moz-progress-bar { background: var(--brand); }
ol { margin: 0; padding-left: 28px; }
ul { list-style: none; margin: 0; padding: 0; }
#plugins, #needed, #needed-list, #content-list { margin-top: 10px; }
.unseen { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
[tabindex="-1"]:focus { outline: 0; }
li + li { margin-top: 8px; }
pre { margin: 12px 0 0; padding: 16px; background: #f6f6f6; border-radius: 4px; overflow: auto; font: 12px/19px Menlo, Consolas, monaco, monospace; }
pre.text { white-space: pre-wrap; overflow-wrap: anywhere; }
summary { cursor: pointer; font-weight: 600; }
.actions { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
.two { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 560px) { .two { grid-template-columns: 1fr; } main { padding-top: 24px; } }
</style>
</head>
<body>
<div class="bar"><strong>WordPress</strong><span><?php echo $host; ?></span></div>
<main id="main">
<?php if ( 'locked' === $view ) : ?>
	<div>
<?php if ( $has_link ) : ?>
		<h1>This link was already used</h1>
		<p class="lead">It works once. If you used it, go back to that browser. If you did not, somebody else took this site: do not use it. If the server is yours, empty the folder of the site and start again.</p>
<?php else : ?>
		<h1>This site isn’t ready yet</h1>
		<p class="lead">Somebody already started its setup. If that is you, open the link from your agent or your host, or the setup link you saved.</p>
<?php endif; ?>
	</div>
<?php elseif ( 'claim' === $view ) : ?>
	<div>
		<h1>Your agent started this site for you</h1>
		<p class="lead">Continue to see what is on it and to become its owner. The link works once, and from then on only this browser can finish the setup.</p>
	</div>
	<div id="error" class="notice bad" role="alert" hidden></div>
	<div><button class="primary" id="take">Continue</button></div>
	<p class="soft">Whoever has this link can take the site, also your agent. If you see that it was already used, and not by you, do not use the site.</p>
<?php elseif ( 'start' === $view ) : ?>
	<div>
		<h1>Set up a new WordPress site</h1>
		<p class="lead">Nobody owns this site yet. The browser that starts the setup becomes the only one that can finish it.</p>
	</div>
	<div id="error" class="notice bad" role="alert" hidden></div>
	<div><button class="primary" id="start">Start setup</button></div>
	<details>
		<summary>Let an AI agent start it</summary>
		<pre class="text"><?php echo htmlspecialchars( $this->instructions(), ENT_QUOTES ); ?></pre>
	</details>
<?php else : ?>
	<div id="error" class="notice bad" role="alert" hidden></div>
	<p id="news" class="unseen" role="status"></p>

	<section id="planning" hidden>
		<div>
			<h1 tabindex="-1">Plan your site</h1>
			<p class="lead">Let your AI agent plan it with you, or choose everything yourself below. Nothing is installed until one of you starts it.</p>
		</div>
		<div id="problems" class="notice bad" hidden></div>
		<div id="failed" class="notice bad" hidden></div>

		<div class="card">
			<div class="stack">
				<div class="field">
					<label for="mcp">Setup address for your agent</label>
					<div class="address"><input id="mcp" readonly><button class="primary" data-copy="mcp">Copy</button></div>
				</div>
				<p class="soft">Add it as a connector or MCP server. It needs no sign-in, so share it only with your agent. It stops working when you become the owner.</p>
				<p id="agent" aria-live="polite"><span class="dot"></span><span id="agent-text">No agent has connected yet.</span></p>
			</div>
			<details>
				<summary>How to add it</summary>
				<ul class="stack">
					<li><strong>Claude or ChatGPT:</strong> add a custom connector in the settings and paste the address. The site must be reachable from the internet.</li>
					<li><strong>Claude Code:</strong> <code id="claude-code"></code></li>
					<li><strong>Other agents:</strong> add a remote MCP server over HTTP with this address.</li>
				</ul>
			</details>
			<div class="field">
				<label for="prompt">Then say something like this</label>
				<div class="address"><input id="prompt" readonly value="Set up my WordPress site with me. It’s for my ceramics studio: a journal I can write in from the browser."><button data-copy="prompt">Copy</button></div>
			</div>
		</div>

		<h2>The plan so far</h2>
		<div id="approvals" class="stack" hidden></div>
		<div class="card">
			<form id="basics" class="two">
				<div class="field"><label for="title">Site title</label><input id="title" maxlength="100"></div>
				<div class="field"><label for="theme">Theme</label><select id="theme"></select></div>
			</form>
			<form id="database" class="stack">
				<div class="field"><label for="engine">Database</label><select id="engine"><option value="sqlite">SQLite: a file on this server, nothing to set up</option><option value="mysql">MySQL or MariaDB</option></select></div>
				<p id="connected" class="soft" hidden></p>
				<div id="server" class="stack" hidden>
					<div class="two">
						<div class="field"><label for="db-host">Server</label><input id="db-host" value="localhost" required></div>
						<div class="field"><label for="db-name">Database name</label><input id="db-name" autocomplete="off" required></div>
						<div class="field"><label for="db-user">Database user</label><input id="db-user" autocomplete="off" required></div>
						<div class="field"><label for="db-password">Database password</label><input id="db-password" type="password" autocomplete="off"></div>
						<div class="field"><label for="db-prefix">Table prefix</label><input id="db-prefix" value="wp_" required></div>
					</div>
					<div><button>Connect</button></div>
					<details>
						<summary>There is no database server yet</summary>
						<div class="field">
							<label for="db-script">Run this on the server</label>
							<div class="address"><input id="db-script" readonly><button data-copy="db-script">Copy</button></div>
							<p class="soft">It installs MariaDB, makes a database for this site and connects it here. An agent that can run commands on the server can do this for you.</p>
						</div>
					</details>
				</div>
			</form>
			<div id="choices" class="stack"></div>
			<div>
				<span class="label" id="plugins-label" tabindex="-1">Plugins and parts</span>
				<ul id="plugins" aria-labelledby="plugins-label"></ul>
				<details id="needed"><summary></summary><ul id="needed-list"></ul></details>
			</div>
			<div id="content" hidden>
				<span class="label" id="content-label" tabindex="-1">First pages and posts</span>
				<ul id="content-list" aria-labelledby="content-label"></ul>
			</div>
			<div class="stack">
				<form id="search" class="field">
					<label for="query">Add something</label>
					<div class="address"><input id="query" placeholder="Search, or paste a GitHub address"><button>Find</button></div>
				</form>
				<ul id="results" aria-live="polite"></ul>
			</div>
			<details>
				<summary>Blueprint</summary>
				<pre id="blueprint" tabindex="0"></pre>
				<p><button class="plain" id="download">Download blueprint.json</button></p>
			</details>
		</div>
		<div id="warning" class="notice warn" aria-live="polite" hidden></div>
		<div class="actions"><button class="primary" id="run">Install this site</button><span class="soft" id="run-note"></span></div>
		<details>
			<summary>Continue in another browser</summary>
			<div class="field">
				<label for="setup-link">Your private setup link</label>
				<div class="address"><input id="setup-link" readonly><button data-copy="setup-link">Copy</button></div>
				<p class="soft">Whoever opens it can finish this setup and own the site. Do not give it to an agent.</p>
			</div>
		</details>
	</section>

	<section id="running" hidden>
		<div><h1 tabindex="-1">Installing your site</h1><p class="lead" id="step" aria-live="polite"></p></div>
		<progress id="percent" max="100" aria-label="Setup progress"></progress>
		<div class="card"><ol id="log"></ol></div>
		<p class="soft">You can close this page. The installation carries on.</p>
	</section>

	<section id="done" hidden>
		<div><h1 tabindex="-1">Who owns this site?</h1><p class="lead">WordPress is installed. Sign in as its owner to finish. After that, the setup address and the setup link stop working.</p></div>
		<div id="claim-problem" class="notice bad" role="alert" hidden>The sign-in did not finish. Try again, or use a password.</div>
		<form id="claim" class="card">
			<div class="stack">
				<div class="field"><label for="email">Email address</label><input id="email" type="email" autocomplete="email" required><span class="soft">The site sends its notices there.</span></div>
				<div id="claim-links" class="stack" hidden></div>
				<p id="claim-or" class="soft" hidden>Or choose a username and password for this site:</p>
			</div>
			<div class="stack" id="claim-password">
				<div class="field"><label for="username">Username</label><input id="username" autocomplete="username" required></div>
				<div class="field"><label for="password">Password</label><input id="password" type="password" autocomplete="new-password" minlength="12" required aria-describedby="password-help"><span class="soft" id="password-help">At least 12 characters. No email is sent, so keep it safe.</span></div>
				<div><button class="primary">Become the owner</button></div>
			</div>
		</form>
	</section>

	<section id="claimed" hidden>
		<div><h1 tabindex="-1" id="claimed-title">The site is yours</h1><p class="lead" id="claimed-text"></p></div>
		<div class="card" id="agent-card" hidden>
			<div class="stack">
				<strong>Connect an agent to the site</strong>
				<p class="soft" id="agent-note"></p>
				<div class="field"><label for="agent-url">MCP address</label><div class="address"><input id="agent-url" readonly><button data-copy="agent-url">Copy</button></div></div>
				<div class="field" id="agent-user-field"><label for="agent-user">Username</label><input id="agent-user" readonly></div>
				<div class="field" id="agent-password-field"><label for="agent-password">Application password</label><div class="address"><input id="agent-password" readonly><button data-copy="agent-password">Copy</button></div></div>
			</div>
		</div>
		<div id="next" class="stack"></div>
		<div class="actions"><a class="button primary" id="open-admin" hidden>Open the admin</a><a class="button" id="open-site">Open the site</a></div>
	</section>
<?php endif; ?>
</main>
<script nonce="<?php echo $nonce; ?>">
( () => {
	const $ = ( id ) => document.getElementById( id );
	const make = ( tag, props = {}, ...children ) => {
		const element = Object.assign( document.createElement( tag ), props );
		element.append( ...children );
		return element;
	};
	const fail = ( message ) => {
		$( 'error' ).textContent = message;
		$( 'error' ).hidden = ! message;
	};
	const call = async ( action, data = {} ) => {
		let response, body;
		try {
			response = await fetch( `?setup-api=${ action }`, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-Lean-Setup': '1' },
				body: JSON.stringify( data ),
			} );
			body = await response.json();
		} catch {
			throw new Error( 'The server did not answer. Try again.' );
		}
		if ( ! response.ok ) {
			throw new Error( body.error || 'Something went wrong.' );
		}
		return body;
	};
	const here = location.origin + location.pathname;

	if ( $( 'start' ) ) {
		$( 'start' ).onclick = async () => {
			$( 'start' ).disabled = true;
			try {
				await call( 'start', { url: here } );
			} catch ( error ) {
				$( 'start' ).disabled = false;
				return fail( error.message );
			}
			location.reload();
		};
		return;
	}
	if ( $( 'take' ) ) {
		$( 'take' ).onclick = async () => {
			$( 'take' ).disabled = true;
			try {
				await call( 'take', { key: location.hash.slice( 1 ) } );
			} catch ( error ) {
				$( 'take' ).disabled = false;
				return fail( error.message );
			}
			location.replace( here );
		};
		return;
	}
	if ( ! $( 'planning' ) ) {
		return;
	}

	let state = null;
	let shown = '';
	let busy = false;
	let connecting = false; // Somebody chose a database server and has not connected it yet.
	let timer;

	// news is for screen readers. leave says that the button that was pressed is about to go.
	const act = async ( action, data, news = '', leave = false ) => {
		busy = true;
		$( 'news' ).textContent = '';
		try {
			show( await call( action, data ) );
			fail( '' );
			$( 'news' ).textContent = news;
			if ( leave ) {
				$( 'plugins-label' ).focus();
			}
		} catch ( error ) {
			fail( error.message );
			$( 'error' ).scrollIntoView( { block: 'nearest' } );
		}
		busy = false;
	};
	const change = ( data, news, leave ) => act( 'update', data, news, leave );

	// How to become the owner depends on the sign-in of the site.
	let ways = '';
	const signIn = () => {
		if ( state.signed_in ) {
			$( 'claim' ).hidden = true;
			finish( {} );
			return;
		}
		if ( ways === JSON.stringify( state.claim ) ) {
			return;
		}
		ways = JSON.stringify( state.claim );
		const problem = new URLSearchParams( location.search ).has( 'setup-problem' );
		const { links } = state.claim;
		// Without a password there would be no way on if the other service does not work.
		const password = state.claim.password || ! links.length || problem;
		$( 'claim-problem' ).hidden = ! problem;
		$( 'claim-links' ).hidden = ! links.length;
		$( 'claim-links' ).replaceChildren( ...links.map( ( link ) => make( 'div', {}, make( 'button', {
			type: 'button',
			className: 'primary',
			textContent: link.label,
			onclick: async () => {
				if ( ! $( 'email' ).reportValidity() ) {
					return;
				}
				try {
					await call( 'email', { email: $( 'email' ).value } );
					location.assign( link.url );
				} catch ( error ) {
					fail( error.message );
				}
			},
		} ) ) ) );
		$( 'claim-or' ).hidden = ! links.length || ! password;
		$( 'claim-password' ).hidden = ! password;
		for ( const input of $( 'claim-password' ).querySelectorAll( 'input, button' ) ) {
			input.disabled = ! password;
		}
	};

	const show = ( next ) => {
		const moved = state && state.phase !== next.phase;
		state = next;
		for ( const phase of [ 'planning', 'running', 'done' ] ) {
			$( phase ).hidden = phase !== state.phase;
		}
		if ( moved ) {
			$( state.phase ).querySelector( 'h1' ).focus();
		}
		if ( 'running' === state.phase ) {
			$( 'step' ).textContent = state.step;
			$( 'percent' ).value = state.percent;
			$( 'log' ).replaceChildren( ...state.log.map( ( line ) => make( 'li', { textContent: line } ) ) );
		}
		if ( 'planning' === state.phase ) {
			plan();
		}
		if ( 'done' === state.phase ) {
			signIn();
		}
	};

	const plan = () => {
		$( 'mcp' ).value = state.mcp_url;
		$( 'setup-link' ).value = state.setup_url;
		$( 'claude-code' ).textContent = `claude mcp add --transport http wordpress-setup "${ state.mcp_url }"`;
		$( 'agent' ).className = state.agent && state.agent.ago < 600 ? 'on' : '';
		$( 'agent-text' ).textContent = state.agent ? `${ state.agent.name || 'An agent' } is connected.` : 'No agent has connected yet.';
		$( 'problems' ).hidden = ! state.server.problems.length;
		$( 'problems' ).textContent = `Setup cannot run on this server yet. ${ state.server.problems.join( ' ' ) }`;
		$( 'failed' ).hidden = ! state.last_run;
		$( 'failed' ).textContent = state.last_run ? `The last installation did not finish, and nothing was changed on the site. ${ state.last_run.error }` : '';

		// Redrawing would take the focus away, so it happens only when the plan changed.
		const now = JSON.stringify( [ state.choices, state.approved, state.plugins, state.server.database ] );
		if ( now === shown ) {
			return;
		}
		shown = now;

		const database = state.server.database;
		connecting = connecting && 'mysql' !== database.type;
		if ( ! connecting ) {
			$( 'engine' ).value = database.type;
			$( 'server' ).hidden = true;
		}
		$( 'connected' ).hidden = connecting || 'mysql' !== database.type;
		$( 'connected' ).textContent = `Setup uses the database ${ database.name } on ${ database.host }.`;
		$( 'db-script' ).value = state.server.database_script;

		if ( document.activeElement !== $( 'title' ) ) {
			$( 'title' ).value = state.choices.title;
		}
		const themes = { '': 'None: no public pages', ...state.themes };
		if ( ! ( state.choices.theme in themes ) ) {
			themes[ state.choices.theme ] = state.choices.theme;
		}
		$( 'theme' ).replaceChildren( ...Object.entries( themes ).map( ( [ value, label ] ) => new Option( label, value, false, value === state.choices.theme ) ) );

		const used = document.activeElement.id;
		$( 'choices' ).replaceChildren( ...state.groups.map( ( group ) => {
			const list = make( 'div', { className: 'stack', role: 'group' }, make( 'div', {}, make( 'strong', { id: `group-${ group.name }`, textContent: group.title } ), make( 'div', { className: 'soft', textContent: group.about } ) ) );
			list.setAttribute( 'aria-labelledby', `group-${ group.name }` );
			list.append( ...group.options.map( ( option ) => {
				const id = `choice-${ option.name }`;
				const planned = state.plugins.find( ( plugin ) => plugin.name === option.name );
				const on = !! planned || state.choices.plugins.includes( option.name );
				const button = make( 'button', { id, type: 'button', className: 'switch', onclick: () => change( { [ on ? 'remove_plugins' : 'add_plugins' ]: [ option.name ] } ) }, make( 'i' ) );
				button.disabled = !! planned?.required_by;
				button.setAttribute( 'role', 'switch' );
				button.setAttribute( 'aria-checked', on );
				button.setAttribute( 'aria-labelledby', `${ id }-title` );
				button.setAttribute( 'aria-describedby', `${ id }-about` );
				return make( 'div', { className: 'row' }, make( 'div', {}, make( 'strong', { id: `${ id }-title`, textContent: option.title } ), make( 'span', { id: `${ id }-about`, className: 'soft', textContent: option.about } ) ), button );
			} ) );
			return list;
		} ) );
		if ( used.startsWith( 'choice-' ) ) {
			$( used )?.focus();
		}

		const rows = ( plugins ) => plugins.map( ( plugin ) => {
			const about = plugin.required_by ? `Needed by ${ plugin.required_by }` : { release: 'Part of WordPress', github: 'From GitHub', 'wordpress.org': 'From wordpress.org' }[ plugin.from ];
			const row = make( 'li', { className: 'row' }, make( 'div', {}, make( 'strong', { textContent: plugin.title } ), make( 'span', { className: 'soft', textContent: about } ) ) );
			if ( state.choices.plugins.includes( plugin.name ) ) {
				const remove = make( 'button', { className: 'plain', textContent: 'Remove', onclick: () => change( { remove_plugins: [ plugin.name ] }, `Removed ${ plugin.title }`, true ) } );
				remove.setAttribute( 'aria-label', `Remove ${ plugin.title }` );
				row.append( remove );
			}
			return row;
		} );
		const needed = state.plugins.filter( ( plugin ) => plugin.required_by );
		$( 'plugins' ).replaceChildren( ...rows( state.plugins.filter( ( plugin ) => ! plugin.required_by ) ) );
		$( 'needed-list' ).replaceChildren( ...rows( needed ) );
		$( 'needed' ).hidden = ! needed.length;
		$( 'needed' ).firstElementChild.textContent = `${ needed.length } more that your choices need`;
		if ( ! state.plugins.length ) {
			$( 'plugins' ).append( make( 'li', { className: 'soft', textContent: 'None yet.' } ) );
		}

		$( 'content' ).hidden = ! state.choices.content.length;
		$( 'content-list' ).replaceChildren( ...state.choices.content.map( ( item, index ) => {
			const about = { page: 'Page', post: 'Post' }[ item.type ] + ( 'draft' === item.status ? ', draft' : '' );
			const remove = make( 'button', { className: 'plain', textContent: 'Remove', onclick: () => change( { content: state.choices.content.filter( ( other, place ) => place !== index ) }, `Removed ${ item.title }`, true ) } );
			remove.setAttribute( 'aria-label', `Remove ${ item.title }` );
			return make( 'li', { className: 'row' }, make( 'div', {}, make( 'strong', { textContent: item.title } ), make( 'span', { className: 'soft', textContent: about } ) ), remove );
		} ) );

		$( 'approvals' ).replaceChildren( ...state.waiting_for_owner.map( ( name ) =>
			make( 'div', { className: 'notice warn row' },
				make( 'div', {}, make( 'strong', { textContent: 'Do you trust this code from GitHub?' } ), make( 'span', { textContent: `${ name } can do anything on your site.` } ) ),
				make( 'button', { textContent: 'Approve', onclick: () => act( 'approve', { name, on: true }, `Approved ${ name }`, true ) } )
			)
		) );
		$( 'approvals' ).hidden = ! state.waiting_for_owner.length;
		$( 'blueprint' ).textContent = JSON.stringify( state.blueprint, null, 2 );
		$( 'run' ).disabled = !! ( state.waiting_for_owner.length || state.server.problems.length );
		$( 'run' ).textContent = state.warning ? 'Install it anyway' : 'Install this site';
		$( 'warning' ).hidden = ! state.warning;
		$( 'warning' ).textContent = state.warning;
		$( 'run-note' ).textContent = state.waiting_for_owner.length ? 'Approve or remove the code from GitHub first.' : '';
	};

	$( 'basics' ).onsubmit = ( event ) => event.preventDefault();
	$( 'title' ).onchange = () => change( { title: $( 'title' ).value } );
	$( 'theme' ).onchange = () => change( { theme: $( 'theme' ).value } );
	$( 'engine' ).onchange = () => {
		connecting = 'mysql' === $( 'engine' ).value;
		$( 'server' ).hidden = ! connecting;
		if ( ! connecting ) {
			act( 'database', { type: 'sqlite' } );
		}
	};
	$( 'database' ).onsubmit = async ( event ) => {
		event.preventDefault();
		event.submitter.disabled = true;
		await act( 'database', { type: 'mysql', host: $( 'db-host' ).value, name: $( 'db-name' ).value, user: $( 'db-user' ).value, password: $( 'db-password' ).value, prefix: $( 'db-prefix' ).value }, 'Connected' );
		event.submitter.disabled = false;
	};
	$( 'run' ).onclick = () => act( 'run' );
	$( 'download' ).onclick = () => {
		const link = make( 'a', { href: URL.createObjectURL( new Blob( [ JSON.stringify( state.blueprint, null, 2 ) ], { type: 'application/json' } ) ), download: 'blueprint.json' } );
		link.click();
		URL.revokeObjectURL( link.href );
	};

	$( 'search' ).onsubmit = async ( event ) => {
		event.preventDefault();
		const query = $( 'query' ).value.trim();
		if ( query.startsWith( 'https://github.com/' ) ) {
			await change( { add_plugins: [ query ] }, `Added ${ query }. Approve it before the installation.` );
			return;
		}
		$( 'results' ).replaceChildren( make( 'li', { className: 'soft', textContent: 'Searching…' } ) );
		try {
			const found = await call( 'search', { query } );
			const items = [ ...found.choices, ...found.parts, ...( found.wordpress_org ? found.wordpress_org.results : [] ) ];
			$( 'results' ).replaceChildren( ...items.map( ( item ) => {
				const add = make( 'button', { textContent: 'Add', onclick: () => change( { add_plugins: [ item.name ] }, `Added ${ item.title }` ) } );
				add.setAttribute( 'aria-label', `Add ${ item.title }` );
				return make( 'li', { className: 'row' }, make( 'div', {}, make( 'strong', { textContent: item.title } ), make( 'span', { className: 'soft', textContent: item.about || item.description || item.name } ) ), add );
			} ) );
			if ( found.note || ! items.length ) {
				$( 'results' ).append( make( 'li', { className: 'soft', textContent: found.note || 'Nothing found.' } ) );
			}
		} catch ( error ) {
			$( 'results' ).replaceChildren( make( 'li', { textContent: error.message } ) );
		}
	};

	document.querySelectorAll( '[data-copy]' ).forEach( ( button ) => {
		button.type = 'button';
		button.onclick = async () => {
			const input = $( button.dataset.copy );
			input.select();
			try {
				await navigator.clipboard.writeText( input.value );
			} catch {
				document.execCommand( 'copy' ); // Without HTTPS there is no clipboard API.
			}
			button.textContent = 'Copied';
			setTimeout( () => ( button.textContent = 'Copy' ), 2000 );
		};
	} );

	// Only a request from outside shows which addresses the web server hands to WordPress.
	const addresses = async () => {
		for ( const [ kind, path ] of [ [ 'pretty', 'lean-setup-check' ], [ 'index', 'index.php/lean-setup-check' ] ] ) {
			try {
				if ( 204 === ( await fetch( new URL( path, new URL( '.', here ) ) ) ).status ) {
					return kind;
				}
			} catch {}
		}
		return 'plain';
	};
	const wellKnown = async () => {
		try {
			return 204 === ( await fetch( '/.well-known/lean-setup-check' ) ).status;
		} catch {
			return false;
		}
	};

	let finishing = false;
	const finish = async ( person ) => {
		if ( finishing ) {
			return;
		}
		finishing = true;
		busy = true;
		try {
			const site = await call( 'claim', { ...person, addresses: await addresses(), well_known: await wellKnown() } );
			clearInterval( timer );
			fail( '' );
			$( 'done' ).hidden = true;
			$( 'claimed' ).hidden = false;
			$( 'claimed-text' ).textContent = site.admin_url
				? 'Setup has removed itself. You are signed in.'
				: `Setup has removed itself. ${ site.agent ? 'Your agent manages this site.' : 'This site has no admin, so only WP-CLI manages it.' }`;
			$( 'open-site' ).href = site.site_url;
			$( 'open-site' ).hidden = ! site.theme;
			$( 'open-admin' ).href = site.admin_url;
			$( 'open-admin' ).hidden = ! site.admin_url;
			$( 'next' ).replaceChildren( ...site.next.map( ( step ) =>
				make( 'div', { className: 'card' }, make( 'div', { className: 'row' },
					make( 'div', {}, make( 'strong', { textContent: step.title } ), make( 'span', { className: 'soft', textContent: step.text } ) ),
					make( 'a', { className: 'button', href: step.url, textContent: step.label } )
				) )
			) );
			if ( site.agent ) {
				$( 'agent-card' ).hidden = false;
				$( 'agent-url' ).value = site.agent.url;
				$( 'agent-user' ).value = site.agent.username;
				$( 'agent-password' ).value = site.agent.password;
				$( 'agent-user-field' ).hidden = site.agent.oauth;
				$( 'agent-password-field' ).hidden = ! site.agent.password;
				$( 'agent-note' ).textContent = site.agent.oauth
					? 'Add this address to your agent. It opens this site in your browser, where you sign in and approve it.'
					: site.agent.password
					? 'The agent signs in with this username and password. Copy the password now, because it is shown only once.'
					: 'WordPress creates application passwords only on HTTPS sites. Create one after the site has HTTPS.';
			}
			$( 'claimed-title' ).focus();
		} catch ( error ) {
			fail( error.message );
			busy = false;
		}
		finishing = false;
	};
	$( 'claim' ).onsubmit = async ( event ) => {
		event.preventDefault();
		event.submitter.disabled = true;
		await finish( { email: $( 'email' ).value, username: $( 'username' ).value, password: $( 'password' ).value } );
		event.submitter.disabled = false;
	};

	const refresh = async () => {
		if ( busy || document.hidden ) {
			return;
		}
		try {
			const next = await call( 'state' );
			if ( ! busy ) {
				show( next );
				if ( $( 'error' ).dataset.offline ) {
					delete $( 'error' ).dataset.offline;
					fail( '' );
				}
			}
		} catch ( error ) {
			if ( ! busy ) {
				$( 'error' ).dataset.offline = '1';
				fail( error.message );
			}
		}
	};
	const begin = async () => {
		try {
			await call( 'start', { url: here } ); // A key from the host lets a browser in before setup knows the address.
		} catch ( error ) {
			fail( error.message );
		}
		await act( 'state' );
		timer = setInterval( refresh, 2500 );
	};
	begin();
} )();
</script>
</body>
</html>
