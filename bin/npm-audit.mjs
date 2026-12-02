#!/usr/bin/env node
// Runs `npm audit` against package-lock.json and fails on every advisory that
// is not listed in .github/audit-allowlist.txt. npm audit itself has no
// ignore list; without one, a single accepted advisory would turn the weekly
// run red forever and hide every new one behind it.
//
// Usage: node bin/npm-audit.mjs   (no node_modules needed, the lockfile is enough)

import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const allowlistPath = new URL( '../.github/audit-allowlist.txt', import.meta.url );

// One GHSA id per line, a reason after "#" is expected but not parsed.
const allowed = new Set(
	readFileSync( allowlistPath, 'utf8' )
		.split( '\n' )
		.map( ( line ) => line.replace( /#.*/, '' ).trim() )
		.filter( Boolean )
);

let raw;
try {
	raw = execFileSync( 'npm', [ 'audit', '--json', '--package-lock-only' ], {
		encoding: 'utf8',
		maxBuffer: 64 * 1024 * 1024,
	} );
} catch ( error ) {
	// npm audit exits non-zero as soon as it finds anything; the JSON is still on stdout.
	raw = error.stdout;
}

const report = JSON.parse( raw );
if ( report.error ) {
	console.error( 'npm audit lieferte keinen Bericht:', report.error.summary || report.error );
	process.exit( 2 );
}

const found = new Map();
for ( const vuln of Object.values( report.vulnerabilities || {} ) ) {
	for ( const via of vuln.via ) {
		if ( typeof via !== 'object' ) {
			continue;
		}
		const id = via.url.split( '/' ).pop();
		found.set( id, `${ via.severity } ${ via.name } ${ via.range } – ${ via.title } (${ via.url })` );
	}
}

const open = [ ...found ].filter( ( [ id ] ) => ! allowed.has( id ) );
const accepted = [ ...found ].filter( ( [ id ] ) => allowed.has( id ) );
const stale = [ ...allowed ].filter( ( id ) => ! found.has( id ) );

for ( const [ , line ] of accepted ) {
	console.log( `akzeptiert: ${ line }` );
}
for ( const id of stale ) {
	// Not an error: the advisory is gone, the entry can be removed.
	console.log( `::notice::${ id } steht in .github/audit-allowlist.txt, tritt aber nicht mehr auf – Eintrag entfernen.` );
}
for ( const [ , line ] of open ) {
	console.log( `::error::${ line }` );
}

if ( open.length ) {
	console.log( `\n${ open.length } offene Advisories. Vorgehen: plan.md, „Abhängigkeiten im Blick“.` );
	process.exit( 1 );
}
console.log( 'npm: keine offenen Advisories.' );
