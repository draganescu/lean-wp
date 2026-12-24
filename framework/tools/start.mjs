import { start } from './playground.mjs';

const site = await start( 9400 );
console.log( `The app runs at ${ site.url } until you press Ctrl+C.` );
