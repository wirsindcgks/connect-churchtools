// Test for assets/js/frontend.js: a second copy on the page stays idle. Run: npm run test:node
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const source = readFileSync( new URL( '../assets/js/frontend.js', import.meta.url ), 'utf8' );

test( 'frontend.js attaches its listeners only once per page', () => {
	const listeners = [];
	const listen = ( type ) => listeners.push( type );
	const context = vm.createContext( {
		document: { readyState: 'complete', addEventListener: listen, querySelectorAll: () => [] },
		setInterval: () => 0,
		setTimeout: () => 0,
		URL,
	} );
	context.window = { addEventListener: listen, location: { href: 'https://example.test/' } };

	vm.runInContext( source, context );
	const first = listeners.length;
	assert.ok( first > 0 );

	vm.runInContext( source, context );
	assert.equal( listeners.length, first );
} );
