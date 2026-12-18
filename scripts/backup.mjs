#!/usr/bin/env node
/**
 * Copia de los datos del aplicativo antes de desplegar, con la sesión de
 * `npm run snippets` (GET /dot/v1/backup).
 *
 *   npm run backup [-- --env-file .env]
 *
 * Escribe .local/backups/datos-AAAAMMDD-HHMM.json. Sale con 1 si no puede.
 */
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { parseArgs, parseEnv } from 'node:util';

export const ROUTE = '/dot/v1/backup';

/**
 * File name for a date, in local time: datos-AAAAMMDD-HHMM.json.
 *
 * @param {Date} date Date.
 * @return {string}
 */
export function fileName( date ) {
	const p = ( n ) => String( n ).padStart( 2, '0' );
	return `datos-${ date.getFullYear() }${ p( date.getMonth() + 1 ) }${ p( date.getDate() ) }-${ p( date.getHours() ) }${ p( date.getMinutes() ) }.json`;
}

/**
 * Fetch the export and write it.
 *
 * @param {string[]} argv Arguments.
 * @param {{client?: {rest: Function}, dir?: string, now?: Date, write?: (s: string) => void}} deps Injected for tests.
 * @return {Promise<number>} Exit code.
 */
export async function run( argv, deps = {} ) {
	const write = deps.write ?? ( ( s ) => process.stdout.write( s ) );
	const { values } = parseArgs( { args: argv, strict: true, options: { 'env-file': { type: 'string', default: '.env' } } } );
	let client = deps.client;
	if ( ! client ) {
		// Lo mismo que hace `wp-code-snippets --env-file`: el proceso manda sobre el fichero.
		const { CodeSnippetsClient, clientOptions } = await import( '@erseco/code-snippets-client' );
		const env = { ...parseEnv( await readFile( values[ 'env-file' ], 'utf8' ) ), ...process.env };
		client = new CodeSnippetsClient( clientOptions( env ) );
	}
	const datos = await client.rest( ROUTE, { method: 'GET' } );
	if ( ! datos || 'object' !== typeof datos.options ) {
		throw new Error( `${ ROUTE } no devolvió una copia válida` );
	}
	const dir = deps.dir ?? join( '.local', 'backups' );
	await mkdir( dir, { recursive: true } );
	const ruta = join( dir, fileName( deps.now ?? new Date() ) );
	const json = JSON.stringify( datos, null, 2 ) + '\n';
	await writeFile( ruta, json );
	write( `${ ruta }\n${ Buffer.byteLength( json ) } bytes, versión ${ datos.version }: ${ Object.keys( datos.options ).length } opciones, ${ ( datos.user_options ?? [] ).length } opciones de usuario\n` );
	return 0;
}

if ( import.meta.url === pathToFileURL( process.argv[ 1 ] ?? '' ).href ) {
	run( process.argv.slice( 2 ) ).then(
		( code ) => process.exit( code ),
		( error ) => {
			const status = error?.status && ! String( error.message ).includes( `HTTP ${ error.status }` ) ? ` (HTTP ${ error.status })` : '';
			const hint = 404 === error?.status ? '\nEl endpoint no está en el destino: este despliegue se respalda con el pull del snippet.' : '';
			process.stderr.write( `No se pudo hacer la copia de los datos: ${ error?.message ?? error }${ status }${ hint }\n` );
			process.exit( 1 );
		}
	);
}
