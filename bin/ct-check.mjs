#!/usr/bin/env node
// Watches the ChurchTools API for changes that touch the plugin: reads the
// version of the instance named in `.env`, and where it is newer than the last
// recording, pulls its OpenAPI specification and compares, for each endpoint
// the plugin calls, parameters, request and answer with the recording before.
// Only reads. Taken over from the Infoscreen Designer (scripts/ct-check.js).
//
// Usage:
//   npm run ct:check                      the instance's version against the last recording
//   npm run ct:check -- --from 3.139.1    against an older recording
//   npm run ct:check -- --offline         compare the two newest recordings, nothing fetched
//
// Settings, from the environment or `.env` (not versioned):
//   CT_BASE_URL     address of the instance, https://…
//   CT_LOGIN_TOKEN  login token of an account that may read the specification
//   CTP_SPEC_DIR    where the recordings live (default: fixtures/schema, not versioned)
//
// Exit code: 0 nothing changed, 2 something changed or is gone, 1 error.

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );

/** `3.139.1` → [3, 139, 1], for sorting. */
const parts = ( version ) => version.split( '.' ).map( Number );
export function compareVersions( a, b ) {
	const x = parts( a );
	const y = parts( b );
	for ( let i = 0; i < Math.max( x.length, y.length ); i++ ) {
		if ( ( x[ i ] ?? 0 ) !== ( y[ i ] ?? 0 ) ) {
			return ( x[ i ] ?? 0 ) - ( y[ i ] ?? 0 );
		}
	}
	return 0;
}

/** The recordings in a folder, oldest first. */
function recordings( dir ) {
	if ( ! fs.existsSync( dir ) ) {
		return [];
	}
	return fs
		.readdirSync( dir )
		.map( ( f ) => /^openapi-(\d+\.\d+(?:\.\d+)?)\.json$/.exec( f )?.[ 1 ] )
		.filter( Boolean )
		.sort( compareVersions );
}

/**
 * The endpoints the PHP code calls through `Api\Client`: `$this->request('GET', '/api/…')`
 * and `$this->send(…)`, `/api` cut off. A concatenation after the path
 * (`'/api/publicgroups/' . $groupId`) becomes a `{}` segment.
 */
export function usedEndpoints( sources ) {
	const found = new Map();
	const call = /\$this->(?:request|send)\(\s*'(GET|POST|PUT|PATCH|DELETE)'\s*,\s*'\/api(\/[^'?]*)'(\s*\.)?/g;
	for ( const [ file, text ] of sources ) {
		for ( const m of text.matchAll( call ) ) {
			let route = m[ 2 ];
			if ( m[ 3 ] ) {
				route = route.replace( /\/?$/, '/{}' );
			}
			const method = m[ 1 ].toLowerCase();
			const key = `${ method } ${ route }`;
			if ( ! found.has( key ) ) {
				found.set( key, { method, route, files: new Set() } );
			}
			found.get( key ).files.add( file );
		}
	}
	return [ ...found.values() ];
}

function sourceFiles( dir ) {
	const out = [];
	for ( const entry of fs.readdirSync( dir, { withFileTypes: true } ) ) {
		const full = path.join( dir, entry.name );
		if ( entry.isDirectory() ) {
			out.push( ...sourceFiles( full ) );
		} else if ( entry.name.endsWith( '.php' ) ) {
			out.push( full );
		}
	}
	return out;
}

/** The path of the specification a route stands for: equal segments, or a placeholder of the specification; the most literal wins. */
export function matchPath( route, specPaths ) {
	const ours = route.split( '/' );
	let best = null;
	let bestScore = -1;
	for ( const candidate of specPaths ) {
		const theirs = candidate.split( '/' );
		if ( theirs.length !== ours.length ) {
			continue;
		}
		let score = 0;
		let ok = true;
		for ( let i = 0; i < ours.length; i++ ) {
			if ( ours[ i ] === theirs[ i ] ) {
				score += 2;
			} else if ( ! /^\{.*\}$/.test( theirs[ i ] ) ) {
				// A literal of the specification never stands for our placeholder.
				ok = false;
				break;
			}
		}
		if ( ok && score > bestScore ) {
			best = candidate;
			bestScore = score;
		}
	}
	return best;
}

/**
 * A schema as flat lines – `data[].appointment.title: string` –, `$ref`
 * resolved, cycles and depth cut off. The lines are what is compared.
 */
export function flatten( spec, node, prefix = '', seen = new Set(), depth = 0, out = new Map() ) {
	if ( ! node || typeof node !== 'object' || depth > 12 ) {
		return out;
	}
	if ( node.$ref ) {
		if ( seen.has( node.$ref ) ) {
			out.set( prefix || '(root)', `→ ${ node.$ref.split( '/' ).pop() }` );
			return out;
		}
		const target = node.$ref.split( '/' ).slice( 1 ).reduce( ( o, k ) => o?.[ k ], spec );
		return flatten( spec, target, prefix, new Set( [ ...seen, node.$ref ] ), depth + 1, out );
	}
	for ( const key of [ 'allOf', 'oneOf', 'anyOf' ] ) {
		if ( Array.isArray( node[ key ] ) ) {
			node[ key ].forEach( ( sub ) => flatten( spec, sub, prefix, seen, depth + 1, out ) );
		}
	}
	const type = [].concat( node.type ?? [] ).join( '|' );
	if ( type && ! node.properties && ! node.items ) {
		let extra = '';
		if ( node.enum ) {
			extra = ` (${ node.enum.join( ', ' ) })`;
		} else if ( node.format ) {
			extra = ` (${ node.format })`;
		}
		out.set( prefix || '(root)', type + extra );
	}
	const required = new Set( node.required ?? [] );
	for ( const [ name, child ] of Object.entries( node.properties ?? {} ) ) {
		const key = `${ prefix ? `${ prefix }.` : '' }${ name }${ required.has( name ) ? '!' : '' }`;
		flatten( spec, child, key, seen, depth + 1, out );
	}
	if ( node.items ) {
		flatten( spec, node.items, `${ prefix }[]`, seen, depth + 1, out );
	}
	return out;
}

/** An operation as flat lines: parameters, request and the answers with 2xx. */
export function describeOperation( spec, op ) {
	const out = new Map();
	for ( const p of op.parameters ?? [] ) {
		const param = p.$ref ? p.$ref.split( '/' ).slice( 1 ).reduce( ( o, k ) => o?.[ k ], spec ) : p;
		if ( ! param ) {
			continue;
		}
		const schema = flatten( spec, param.schema ?? {}, '' );
		out.set( `param ${ param.in } ${ param.name }${ param.required ? '!' : '' }`, [ ...schema.values() ].join( ' ' ) || '?' );
	}
	const body = op.requestBody?.content?.[ 'application/json' ]?.schema;
	if ( body ) {
		for ( const [ k, v ] of flatten( spec, body, '' ) ) {
			out.set( `request ${ k }`, v );
		}
	}
	for ( const [ status, response ] of Object.entries( op.responses ?? {} ) ) {
		const schema = /^2/.test( status ) && response?.content?.[ 'application/json' ]?.schema;
		if ( schema ) {
			for ( const [ k, v ] of flatten( spec, schema, '' ) ) {
				out.set( `answer ${ status } ${ k }`, v );
			}
		}
	}
	return out;
}

/** Old against new: lines gone, changed and new. */
export function diffLines( before, after ) {
	const removed = [ ...before.keys() ].filter( ( k ) => ! after.has( k ) ).map( ( k ) => `- ${ k }: ${ before.get( k ) }` );
	const changed = [ ...after.keys() ]
		.filter( ( k ) => before.has( k ) && before.get( k ) !== after.get( k ) )
		.map( ( k ) => `~ ${ k }: ${ before.get( k ) } → ${ after.get( k ) }` );
	const added = [ ...after.keys() ].filter( ( k ) => ! before.has( k ) ).map( ( k ) => `+ ${ k }: ${ after.get( k ) }` );
	return [ ...removed, ...changed, ...added ];
}

/** The report for the endpoints the plugin calls: what changed, what is gone, what the specification does not describe. */
export function compare( oldSpec, newSpec, endpoints ) {
	const report = { changed: [], gone: [], undocumented: [], same: 0 };
	const oldPaths = Object.keys( oldSpec.paths ?? {} );
	const newPaths = Object.keys( newSpec.paths ?? {} );
	for ( const e of endpoints ) {
		const label = `${ e.method.toUpperCase() } ${ e.route }`;
		// Only paths that know the method: a GET-only path must not hide the DELETE of another.
		const oldPath = matchPath( e.route, oldPaths.filter( ( p ) => oldSpec.paths[ p ][ e.method ] ) );
		const newPath = matchPath( e.route, newPaths.filter( ( p ) => newSpec.paths[ p ][ e.method ] ) );
		const oldOp = oldPath && oldSpec.paths[ oldPath ][ e.method ];
		const newOp = newPath && newSpec.paths[ newPath ][ e.method ];
		if ( ! oldOp && ! newOp ) {
			report.undocumented.push( label );
		} else if ( oldOp && ! newOp ) {
			report.gone.push( `${ label } (vorher ${ oldPath })` );
		} else if ( ! oldOp ) {
			report.changed.push( { label, path: newPath, lines: [ '+ neu beschrieben in der Spezifikation' ] } );
		} else {
			const lines = diffLines( describeOperation( oldSpec, oldOp ), describeOperation( newSpec, newOp ) );
			if ( !! oldOp.deprecated !== !! newOp.deprecated ) {
				lines.unshift( `~ deprecated: ${ !! oldOp.deprecated } → ${ !! newOp.deprecated }` );
			}
			if ( lines.length ) {
				report.changed.push( { label, path: newPath, lines } );
			} else {
				report.same++;
			}
		}
	}
	return report;
}

/** Settings from the environment, else from `.env`. */
function settings() {
	const env = {};
	const file = path.join( ROOT, '.env' );
	if ( fs.existsSync( file ) ) {
		for ( const line of fs.readFileSync( file, 'utf8' ).split( '\n' ) ) {
			const m = /^\s*([A-Z_]+)\s*=\s*(.*?)\s*$/.exec( line );
			if ( m ) {
				env[ m[ 1 ] ] = m[ 2 ].replace( /^["']|["']$/g, '' );
			}
		}
	}
	const get = ( name ) => process.env[ name ] || env[ name ] || '';
	const specDir = get( 'CTP_SPEC_DIR' ) || 'fixtures/schema';
	return {
		base: get( 'CT_BASE_URL' ).replace( /\/$/, '' ),
		token: get( 'CT_LOGIN_TOKEN' ),
		specDir: path.resolve( ROOT, specDir ),
	};
}

async function fetchJson( url, token ) {
	const response = await fetch( url, { headers: { Authorization: `Login ${ token }` }, redirect: 'error' } );
	if ( ! response.ok ) {
		// Never print the address of the instance.
		throw new Error( `${ url.replace( /^https?:\/\/[^/]+/, '<instanz>' ) }: HTTP ${ response.status }` );
	}
	return response.json();
}

function printReport( from, to, report, count ) {
	console.log( `\nChurchTools ${ from } → ${ to }: ${ count } genutzte Endpunkte geprüft.\n` );
	console.log( `  unverändert: ${ report.same }` );
	console.log( `  geändert:    ${ report.changed.length }` );
	console.log( `  entfallen:   ${ report.gone.length }` );
	console.log( `  nicht beschrieben: ${ report.undocumented.length }\n` );
	for ( const g of report.gone ) {
		console.log( `ENTFALLEN  ${ g }` );
	}
	for ( const c of report.changed ) {
		console.log( `GEÄNDERT   ${ c.label }  (${ c.path })` );
		for ( const line of c.lines.slice( 0, 40 ) ) {
			console.log( `    ${ line }` );
		}
		if ( c.lines.length > 40 ) {
			console.log( `    … und ${ c.lines.length - 40 } weitere Zeilen` );
		}
	}
	if ( report.undocumented.length ) {
		console.log( `\nNicht in der Spezifikation: ${ report.undocumented.join( '; ' ) }` );
	}
	console.log( '\nNicht geprüft: der iCal-Feed `?q=churchcal/ical` (Sync\\ServiceTitles) – keine REST-API, steht in keiner Spezifikation.' );
}

async function main( args ) {
	const fromArg = args.includes( '--from' ) ? args[ args.indexOf( '--from' ) + 1 ] : null;
	const offline = args.includes( '--offline' );
	const { base, token, specDir } = settings();
	const known = recordings( specDir );
	const endpoints = usedEndpoints(
		sourceFiles( path.join( ROOT, 'includes' ) ).map( ( f ) => [ path.relative( ROOT, f ), fs.readFileSync( f, 'utf8' ) ] )
	);

	let to;
	if ( offline ) {
		if ( known.length < 2 ) {
			throw new Error( `Für --offline braucht es zwei Aufzeichnungen in ${ specDir }.` );
		}
		to = known.at( -1 );
	} else {
		if ( ! base.startsWith( 'https://' ) || ! token ) {
			throw new Error( 'CT_BASE_URL (https://…) und CT_LOGIN_TOKEN fehlen – in der Umgebung oder in .env.' );
		}
		const info = await fetchJson( `${ base }/api/info`, token );
		to = info.version;
		if ( ! /^\d+\.\d+(?:\.\d+)?$/.test( to ?? '' ) ) {
			throw new Error( `Unerwartete Version von /api/info: ${ to }` );
		}
		if ( ! known.includes( to ) ) {
			console.log( `Neue Version ${ to } (Build ${ info.build }) – lade die Spezifikation …` );
			const spec = await fetchJson( `${ base }/system/runtime/swagger/openapi.json`, token );
			fs.mkdirSync( specDir, { recursive: true } );
			fs.writeFileSync( path.join( specDir, `openapi-${ to }.json` ), JSON.stringify( spec, null, 2 ) );
			known.push( to );
			known.sort( compareVersions );
		} else if ( ! fromArg ) {
			console.log( `ChurchTools ${ to }: schon aufgezeichnet – nichts Neues. Vergleich der beiden letzten Aufzeichnungen mit --offline.` );
			return;
		}
	}
	const from = fromArg ?? known.filter( ( v ) => compareVersions( v, to ) < 0 ).at( -1 );
	if ( ! from ) {
		throw new Error( `Keine ältere Aufzeichnung als ${ to } zum Vergleichen.` );
	}
	const load = ( v ) => JSON.parse( fs.readFileSync( path.join( specDir, `openapi-${ v }.json` ), 'utf8' ) );
	const report = compare( load( from ), load( to ), endpoints );
	printReport( from, to, report, endpoints.length );
	process.exitCode = report.gone.length || report.changed.length ? 2 : 0;
}

if ( process.argv[ 1 ] === fileURLToPath( import.meta.url ) ) {
	main( process.argv.slice( 2 ) ).catch( ( error ) => {
		console.error( error.message );
		process.exitCode = 1;
	} );
}
