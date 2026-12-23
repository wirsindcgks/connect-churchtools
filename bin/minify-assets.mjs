// Verkleinert assets/js und assets/css in einer Kopie des Plugins, unter
// denselben Dateinamen. Der groesste Teil der Quellen sind Kommentare.
//
//   node bin/minify-assets.mjs <plugin-kopie>
//
// Laeuft im Release (release.yml) auf dem zusammengestellten Ordner und in der
// CI vor den Browsertests (ci.yml). Kein .min.js: Ausnahmen in Caching-Plugins
// nennen die heutigen Pfade (docs/GUT-ZU-WISSEN.md).

import { existsSync, readdirSync, readFileSync, realpathSync, statSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import postcss from 'postcss';
import discardComments from 'postcss-discard-comments';
import normalizeWhitespace from 'postcss-normalize-whitespace';
import { minify } from 'terser';

const SOURCE = 'https://github.com/wirsindcgks/connect-churchtools/blob/main/';

/**
 * CSS verliert nur Kommentare und Leerraum. cssnano wuerde auch Regeln
 * zusammenfassen und Werte umschreiben - das spart gemessen 23 Byte und koennte
 * aendern, welche Regel gewinnt.
 *
 * @param {string} name   Pfad im Plugin, etwa assets/css/frontend.css
 * @param {string} source Inhalt der Quelldatei
 * @return {Promise<string>} verkleinerter Inhalt mit Kopfzeile
 */
export async function minifyAsset( name, source ) {
	const code = name.endsWith( '.css' )
		? ( await postcss( [ discardComments( { removeAll: true } ), normalizeWhitespace() ] ).process( source, { from: name, map: false } ) ).css
		: ( await minify( source, { format: { comments: false } } ) ).code;

	const result = `/* Connect ChurchTools, GPL-2.0-or-later. Quelltext: ${ SOURCE }${ name } */\n${ code }\n`;

	if ( ! code || result.length >= source.length ) {
		throw new Error( `${ name }: leer oder nicht kleiner geworden` );
	}

	return result;
}

/**
 * Erst alles berechnen, dann schreiben: Bricht eine Datei ab, bleibt der Ordner,
 * wie er war.
 *
 * @param {string} directory Kopie des Plugins
 * @return {Promise<Array<[string, number, number]>>} Datei, Bytes vorher, nachher
 */
export async function minifyDirectory( directory ) {
	const target = realpathSync( directory );
	const repository = path.join( path.dirname( fileURLToPath( import.meta.url ) ), '..' );

	// Verglichen wird der Ordner selbst, nicht sein Pfad: Der kann ueber einen
	// Symlink oder in anderer Schreibweise (macOS) auf dieselben Quellen zeigen.
	const same = ( folder ) => {
		const [ a, b ] = [ target, repository ].map( ( root ) => statSync( path.join( root, folder ) ) );

		return a.dev === b.dev && a.ino === b.ino;
	};

	if ( existsSync( path.join( target, '.git' ) ) || same( 'assets/js' ) || same( 'assets/css' ) ) {
		throw new Error( 'Das sind die Quellen selbst - nur eine Kopie ohne .git wird verkleinert.' );
	}

	const results = [];

	for ( const [ folder, extension ] of [ [ 'assets/js', '.js' ], [ 'assets/css', '.css' ] ] ) {
		const files = readdirSync( path.join( target, folder ) ).filter( ( file ) => file.endsWith( extension ) );

		if ( files.length === 0 ) {
			throw new Error( `${ folder }: keine Dateien gefunden` );
		}

		for ( const file of files ) {
			const name = `${ folder }/${ file }`;
			const source = readFileSync( path.join( target, name ), 'utf8' );
			results.push( [ name, source, await minifyAsset( name, source ) ] );
		}
	}

	for ( const [ name, , code ] of results ) {
		writeFileSync( path.join( target, name ), code );
	}

	return results.map( ( [ name, source, code ] ) => [ name, Buffer.byteLength( source ), Buffer.byteLength( code ) ] );
}

if ( process.argv[ 1 ] && realpathSync( process.argv[ 1 ] ) === fileURLToPath( import.meta.url ) ) {
	if ( ! process.argv[ 2 ] ) {
		console.error( 'Aufruf: node bin/minify-assets.mjs <plugin-kopie>' );
		process.exit( 1 );
	}

	for ( const [ name, before, after ] of await minifyDirectory( process.argv[ 2 ] ) ) {
		console.log( `${ name }: ${ before } -> ${ after } Bytes` );
	}
}
