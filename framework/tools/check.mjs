// Runs tools/check.php with the PHP of Playground, so that nobody has to install PHP.
import { createRequire } from 'node:module';
import { basename } from 'node:path';

// These two come with Playground.
const require = createRequire( createRequire( import.meta.url ).resolve( '@wp-playground/cli' ) );
const { createNodeFsMountHandler, loadNodeRuntime } = require( '@php-wasm/node' );
const { PHP } = require( '@php-wasm/universal' );

const root = new URL( '..', import.meta.url ).pathname.replace( /\/$/, '' );
const php = new PHP( await loadNodeRuntime( '8.3', { emscriptenOptions: { processId: 1 } } ) );
const folder = `/${ basename( root ) }`;
php.mkdir( folder );
await php.mount( folder, createNodeFsMountHandler( root ) );
const result = await php.cli( [ 'php', `${ folder }/tools/check.php` ] );
process.stdout.write( await result.stdoutText );
process.stderr.write( await result.stderrText );
process.exit( await result.exitCode );
