// Tests for bin/ct-check.mjs. Run: npm run test:node
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { compare, compareVersions, matchPath, usedEndpoints } from './ct-check.mjs';

test( 'sorts versions by their numbers', () => {
	assert.deepEqual( [ '3.140.0', '3.138', '3.139.1' ].sort( compareVersions ), [ '3.138', '3.139.1', '3.140.0' ] );
} );

test( 'finds the calls of Api\\Client, a concatenation as {}, the query cut off', () => {
	const found = usedEndpoints( [
		[
			'includes/Api/Client.php',
			"$this->request('GET', '/api/whoami', ['x' => 'y']); $this->send('GET', '/api/config');\n" +
				"$this->request('GET', '/api/publicgroups/' . $groupId); $this->request( 'POST', '/api/markdown/convert', [] );\n" +
				"$this->request('GET', '/api/whoami');",
		],
	] );
	assert.deepEqual(
		found.map( ( e ) => `${ e.method } ${ e.route }` ),
		[ 'get /whoami', 'get /config', 'get /publicgroups/{}', 'post /markdown/convert' ]
	);
} );

test( 'matches a route to the most literal path of the specification', () => {
	const paths = [ '/tags/{domainType}', '/tags/{tagId}', '/publicgroups/{groupId}', '/calendars/appointments', '/calendars/{calendarId}' ];
	assert.equal( matchPath( '/calendars/appointments', paths ), '/calendars/appointments' );
	assert.equal( matchPath( '/publicgroups/{}', paths ), '/publicgroups/{groupId}' );
	assert.match( matchPath( '/tags/appointment', paths ), /^\/tags\/\{/ );
	assert.equal( matchPath( '/posts', paths ), null );
	// Our placeholder takes the placeholder of the specification, never a literal before it.
	assert.equal( matchPath( '/grouphomepages/{}', [ '/grouphomepages/mine', '/grouphomepages/{hash}' ] ), '/grouphomepages/{hash}' );
	assert.equal( matchPath( '/grouphomepages/{}', [ '/grouphomepages/mine' ] ), null );
} );

test( 'reports a field gone, a type changed and an endpoint gone, through $ref', () => {
	const spec = ( props, withPosts = true ) => ( {
		components: { schemas: { Post: { type: 'object', required: [ 'id' ], properties: props } } },
		paths: {
			'/info': { get: {} },
			...( withPosts
				? {
						'/posts': {
							get: {
								responses: {
									200: {
										content: {
											'application/json': {
												schema: { type: 'object', properties: { data: { type: 'array', items: { $ref: '#/components/schemas/Post' } } } },
											},
										},
									},
								},
							},
						},
				  }
				: {} ),
		},
	} );
	const endpoints = [
		{ method: 'get', route: '/posts' },
		{ method: 'get', route: '/info' },
		{ method: 'get', route: '/grouphomepages' },
	];
	const before = spec( { id: { type: 'integer' }, title: { type: 'string' }, image: { type: 'string' } } );
	const after = spec( { id: { type: 'integer' }, title: { type: [ 'string', 'null' ] } } );
	const report = compare( before, after, endpoints );
	assert.equal( report.same, 1 );
	assert.deepEqual( report.undocumented, [ 'GET /grouphomepages' ] );
	assert.deepEqual( report.changed[ 0 ].lines, [ '- answer 200 data[].image: string', '~ answer 200 data[].title: string → string|null' ] );
	assert.deepEqual( compare( before, spec( {}, false ), endpoints ).gone, [ 'GET /posts (vorher /posts)' ] );
} );

test( 'reports deprecated only when it really changes', () => {
	const spec = ( op ) => ( { paths: { '/info': { get: op } } } );
	const endpoints = [ { method: 'get', route: '/info' } ];
	assert.equal( compare( spec( {} ), spec( { deprecated: false } ), endpoints ).same, 1 );
	assert.deepEqual( compare( spec( {} ), spec( { deprecated: true } ), endpoints ).changed[ 0 ].lines, [ '~ deprecated: false → true' ] );
} );

test( 'matches only paths that know the method', () => {
	const spec = { paths: { '/files/{domainType}': { get: {} }, '/files/{id}': { delete: {} } } };
	const report = compare( spec, spec, [ { method: 'delete', route: '/files/{}' } ] );
	assert.equal( report.same, 1 );
	assert.deepEqual( report.undocumented, [] );
} );
