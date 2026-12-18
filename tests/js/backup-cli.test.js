import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { fileName, run, ROUTE } from '../../scripts/backup.mjs';

describe( 'npm run backup', () => {
	it( 'writes the export to a dated file', async () => {
		const dir = join( await mkdtemp( join( tmpdir(), 'dot-backup-' ) ), 'backups' );
		const calls = [];
		let out = '';
		const datos = { version: '1.2.3', options: { dot_roster: [], dot_snapshot: {} }, user_options: [ { user_id: 2 } ] };
		const code = await run( [], {
			client: { rest: async ( ...args ) => ( calls.push( args ), datos ) },
			dir,
			now: new Date( 2026, 11, 18, 9, 5 ),
			write: ( s ) => ( out += s ),
		} );
		const ruta = join( dir, 'datos-20261218-0905.json' );
		expect( code ).toBe( 0 );
		expect( calls ).toEqual( [ [ ROUTE, { method: 'GET' } ] ] );
		expect( JSON.parse( await readFile( ruta, 'utf8' ) ) ).toEqual( datos );
		expect( out ).toContain( ruta );
		expect( out ).toContain( '2 opciones, 1 opciones de usuario' );
		await rm( dir, { recursive: true } );
	} );

	it( 'fails when the endpoint does not answer', async () => {
		const error = Object.assign( new Error( 'WordPress request failed (HTTP 404)' ), { status: 404 } );
		await expect( run( [], { client: { rest: async () => Promise.reject( error ) }, dir: '/nonexistent' } ) ).rejects.toBe( error );
		await expect( run( [], { client: { rest: async () => ( { code: 'x' } ) }, dir: '/nonexistent' } ) ).rejects.toThrow( 'no devolvió' );
	} );

	it( 'pads the file name', () => {
		expect( fileName( new Date( 2027, 0, 2, 3, 4 ) ) ).toBe( 'datos-20270102-0304.json' );
	} );
} );
