#!/usr/bin/env node
/**
 * Copia de los datos del aplicativo antes de cada despliegue, por REST.
 *
 *   npm run backup [-- --env-file .env]
 *
 * Usa la sesión de `npm run snippets` y la ruta de solo lectura
 * `GET /pse/v1/backup`, que pide una cuenta de administración. Escribe
 * `.local/backups/datos-AAAAMMDD-HHMM.json` y dice la ruta, el tamaño y los
 * recuentos. Si algo falla, sale con un código distinto de cero.
 */
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { parseArgs, parseEnv } from 'node:util';

export const ROUTE = '/pse/v1/backup';

/**
 * File name for a copy taken at a given moment, in local time.
 *
 * @param {Date} date Moment.
 * @return {string}
 */
export function fileName( date ) {
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	return `datos-${ date.getFullYear() }${ pad( date.getMonth() + 1 ) }${ pad( date.getDate() ) }-${ pad( date.getHours() ) }${ pad( date.getMinutes() ) }.json`;
}

/**
 * Take the copy.
 *
 * @param {string[]} argv Arguments.
 * @param {{env?: Record<string, string|undefined>, client?: {rest: Function}, write?: (s: string) => void, dir?: string, now?: Date}} deps Injected for tests.
 * @return {Promise<number>} Exit code.
 */
export async function run( argv, deps = {} ) {
	const write = deps.write ?? ( ( s ) => process.stdout.write( s ) );
	const { values } = parseArgs( {
		args: argv,
		strict: true,
		options: { 'env-file': { type: 'string', default: '.env' } },
	} );
	let client = deps.client;
	if ( ! client ) {
		// Lo mismo que hace `wp-code-snippets --env-file`: el proceso manda sobre el fichero.
		const { CodeSnippetsClient, clientOptions } = await import( '@erseco/code-snippets-client' );
		const env = { ...parseEnv( await readFile( values[ 'env-file' ], 'utf8' ) ), ...( deps.env ?? process.env ) };
		client = new CodeSnippetsClient( clientOptions( env ) );
	}
	const data = await client.rest( ROUTE );
	if ( ! data || 'object' !== typeof data || ! data.options || ! Array.isArray( data.posts ) ) {
		throw new Error( `La respuesta de ${ ROUTE } no es una copia de datos` );
	}
	const dir = deps.dir ?? join( '.local', 'backups' );
	await mkdir( dir, { recursive: true } );
	const path = join( dir, fileName( deps.now ?? new Date() ) );
	const json = JSON.stringify( data, null, 2 ) + '\n';
	await writeFile( path, json, { flag: 'wx' } );
	const kb = ( Buffer.byteLength( json ) / 1024 ).toFixed( 1 );
	write( `${ path } (${ kb } KB): versión ${ data.version || 'desconocida' }, ${ Object.keys( data.options ).length } opciones, ${ data.posts.length } solicitudes, ${ ( data.user_meta ?? [] ).length } datos de cuentas\n` );
	return 0;
}

if ( import.meta.url === pathToFileURL( process.argv[ 1 ] ?? '' ).href ) {
	run( process.argv.slice( 2 ) ).then(
		( code ) => process.exit( code ),
		( error ) => {
			const status = error?.status && ! String( error.message ).includes( `HTTP ${ error.status }` ) ? ` (HTTP ${ error.status })` : '';
			process.stderr.write( `No se ha hecho la copia: ${ error?.message ?? error }${ status }\n` );
			process.exit( 1 );
		}
	);
}
