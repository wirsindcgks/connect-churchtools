import assert from 'node:assert/strict';
import { cpSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';
import postcss from 'postcss';
import { minifyAsset, minifyDirectory } from './minify-assets.mjs';

const repository = path.join( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
let copy;

before( () => {
	copy = mkdtempSync( path.join( tmpdir(), 'ctp-minify-' ) );
	cpSync( path.join( repository, 'assets' ), path.join( copy, 'assets' ), { recursive: true } );
} );
after( () => rmSync( copy, { recursive: true, force: true } ) );

/**
 * Regeln und Angaben in ihrer Reihenfolge. Nur bedeutungsloser Leerraum wird
 * angeglichen: `.a .b` und `.a.b` oder `1px + 2px` und `1px +2px` bleiben
 * verschieden. Zeichenketten zaehlen zusaetzlich unveraendert (discardComments
 * wuerde auch in ihnen kuerzen), und jede Zeile nennt ihre Verschachtelung.
 *
 * @param {string} css Stylesheet
 * @return {string[]} eine Zeile je Regel und Angabe
 */
function rules( css ) {
	const list = [];
	const tidy = ( value ) =>
		value
			.replace( /\/\*[\s\S]*?\*\//g, '' )
			.replace( /\s+/g, ' ' )
			.replace( / ?([,>~]) ?/g, '$1' )
			.replace( /\( /g, '(' )
			.replace( / \)/g, ')' )
			.trim();

	const depth = ( node ) => ( node.parent.type === 'root' ? 0 : 1 + depth( node.parent ) );
	const strings = ( value ) => ( value.match( /"[^"]*"|'[^']*'/g ) || [] ).join( '' );

	postcss.parse( css ).walk( ( node ) => {
		if ( node.type === 'comment' ) {
			return;
		}

		list.push( `${ depth( node ) } ${ strings( node.value || node.selector || node.params || '' ) }` );

		if ( node.type === 'decl' ) {
			list.push( `${ node.prop }:${ tidy( node.value ).replace( / ?\/ ?/g, '/' ) }${ node.important ? '!' : '' }` );
		} else if ( node.type === 'rule' ) {
			list.push( tidy( node.selector ).replace( / ?\+ ?/g, '+' ) );
		} else if ( node.type === 'atrule' ) {
			list.push( `@${ node.name } ${ tidy( node.params ).replace( /: /g, ':' ) }` );
		}
	} );

	return list;
}

test( 'der Vergleich erkennt bedeutsamen Leerraum', () => {
	assert.notDeepEqual( rules( '.a .b { top: 0; }' ), rules( '.a.b{top:0}' ) );
	assert.notDeepEqual( rules( '.a { top: calc(1px + 2px); }' ), rules( '.a{top:calc(1px+2px)}' ) );
	assert.notDeepEqual( rules( '.a { content: "x /* n */ y"; }' ), rules( '.a{content:"x  y"}' ) );
	assert.notDeepEqual( rules( '@media print { .a { top: 0; } }' ), rules( '@media print{}.a{top:0}' ) );
	assert.deepEqual( rules( '.a > .b,\n.c { top: 0; }' ), rules( '.a>.b,.c{top:0}' ) );
} );

test( 'alle Dateien werden kleiner, gueltig und nennen ihre Quelle', async () => {
	const result = await minifyDirectory( copy );
	const expected = [ 'js', 'css' ].flatMap( ( type ) =>
		readdirSync( path.join( repository, 'assets', type ) )
			.filter( ( file ) => file.endsWith( `.${ type }` ) )
			.map( ( file ) => `assets/${ type }/${ file }` )
	);

	assert.deepEqual( result.map( ( [ name ] ) => name ).sort(), expected.sort() );

	for ( const [ name, sizeBefore, sizeAfter ] of result ) {
		const code = readFileSync( path.join( copy, name ), 'utf8' );
		assert.ok( sizeAfter < sizeBefore * 0.6, `${ name } wird deutlich kleiner` );
		assert.ok( code.startsWith( '/* Connect ChurchTools' ) && code.includes( `blob/main/${ name } */` ) );

		if ( name.endsWith( '.js' ) ) {
			new vm.Script( code, { filename: name } );
		} else {
			assert.deepEqual( rules( code ), rules( readFileSync( path.join( repository, name ), 'utf8' ) ), name );
		}
	}
} );

test( 'die Quellen werden nie ueberschrieben, auch nicht ueber einen Symlink', async () => {
	await assert.rejects( minifyDirectory( repository ), /Quellen selbst/ );

	const linked = path.join( copy, 'verlinkt' );
	mkdirSync( linked );
	symlinkSync( path.join( repository, 'assets' ), path.join( linked, 'assets' ) );
	await assert.rejects( minifyDirectory( linked ), /Quellen selbst/ );

	const clone = path.join( copy, 'klon' );
	mkdirSync( path.join( clone, '.git' ), { recursive: true } );
	cpSync( path.join( repository, 'assets' ), path.join( clone, 'assets' ), { recursive: true } );
	await assert.rejects( minifyDirectory( clone ), /Quellen selbst/ );
} );

test( 'bei einem Fehler bleibt der Ordner unveraendert', async () => {
	const broken = path.join( copy, 'kaputt' );
	mkdirSync( path.join( broken, 'assets/js' ), { recursive: true } );
	mkdirSync( path.join( broken, 'assets/css' ), { recursive: true } );
	const good = '// Kommentar\n'.repeat( 40 ) + 'window.a = 1;\n';
	writeFileSync( path.join( broken, 'assets/js/a.js' ), good );
	writeFileSync( path.join( broken, 'assets/js/b.js' ), 'function (' );
	writeFileSync( path.join( broken, 'assets/css/a.css' ), '.a { top: 0; }' );

	await assert.rejects( minifyDirectory( broken ) );
	assert.equal( readFileSync( path.join( broken, 'assets/js/a.js' ), 'utf8' ), good );
} );

test( 'eine leere Datei bricht ab', async () => {
	await assert.rejects( minifyAsset( 'assets/js/leer.js', '/* nur Kommentar */' ), /leer oder nicht kleiner/ );
} );
