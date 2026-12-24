import { start } from './playground.mjs';

const site = await start( { port: Number( process.env.PORT || 9400 ), keep: true } );
console.log( `The app runs at ${ site.url }. The data stays in .site/. Press Ctrl+C to stop.` );
