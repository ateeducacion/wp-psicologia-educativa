// @vitest-environment node
/**
 * Tests for scripts/backup.mjs, with a fake client: no network.
 */
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, describe, expect, it } from 'vitest';
import { ROUTE, fileName, run } from '../../scripts/backup.mjs';

let dir = '';

afterEach( async () => {
	if ( dir ) {
		await rm( dir, { recursive: true, force: true } );
	}
} );

describe( 'backup', () => {
	it( 'names the file after the local date and time', () => {
		expect( fileName( new Date( 2026, 11, 3, 9, 5 ) ) ).toBe( 'datos-20261203-0905.json' );
	} );

	it( 'writes the copy and tells what it holds', async () => {
		dir = await mkdtemp( join( tmpdir(), 'pse-backup-' ) );
		const data = { version: '0.4.2', options: { pse_zone_staff: {} }, posts: [ { ID: 1 } ], user_meta: [] };
		const routes = [];
		const out = [];
		const code = await run( [], {
			client: { rest: async ( route ) => routes.push( route ) && data },
			dir,
			now: new Date( 2026, 11, 18, 12, 30 ),
			write: ( s ) => out.push( s ),
		} );
		expect( code ).toBe( 0 );
		expect( routes ).toEqual( [ ROUTE ] );
		const path = join( dir, 'datos-20261218-1230.json' );
		expect( JSON.parse( await readFile( path, 'utf8' ) ) ).toEqual( data );
		expect( out.join( '' ) ).toContain( '1 opciones, 1 solicitudes, 0 datos de cuentas' );
	} );

	it( 'fails when the answer is not a copy', async () => {
		dir = await mkdtemp( join( tmpdir(), 'pse-backup-' ) );
		await expect( run( [], { client: { rest: async () => ( { code: 'rest_forbidden' } ) }, dir } ) ).rejects.toThrow( 'no es una copia de datos' );
	} );
} );
