// @vitest-environment node
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import gallery from '../../scripts/gallery.cjs';

const png = Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64' );
const shot = { chapter: 'Perfiles', title: 'Equipo', note: '', screen: 'desktop', img: 'img/a.png', ok: true, error: '' };
const sha = 'a'.repeat( 40 );
const repo = { full_name: 'owner/app', default_branch: 'main' };
const pr = { number: 2, state: 'open', head: { ref: 'branch', sha, repo }, base: { ref: 'main' }, body: 'Descripción' };
const run = { id: 21, head_sha: sha, head_branch: 'branch', head_repository: repo, pull_requests: [ { number: 2 } ], conclusion: 'success' };
let root, source, output;

beforeEach( () => {
    root = mkdtempSync( join( tmpdir(), 'dot-gallery-' ) );
    vi.stubEnv( 'RUNNER_TEMP', root );
    source = join( root, 'in' );
    output = join( root, 'dot-validated' );
    mkdirSync( join( source, 'img' ), { recursive: true } );
    writeFileSync( join( source, 'index.json' ), JSON.stringify( [ shot ] ) );
    writeFileSync( join( source, shot.img ), png );
    writeFileSync( join( source, 'informe.html' ), 'Local report' );
} );

afterEach( () => {
    vi.unstubAllEnvs();
    rmSync( root, { recursive: true, force: true } );
} );

function validate() {
    return spawnSync( process.execPath, [ 'scripts/check-capturas-artifact.mjs', source, output ], { encoding: 'utf8' } );
}

describe( 'Capture data', () => {
    it( 'keeps only checked images and the index, without overwriting an existing destination', () => {
        const result = validate();
        expect( result.status, result.stderr ).toBe( 0 );
        expect( readFileSync( join( output, shot.img ) ) ).toEqual( png );
        expect( existsSync( join( output, 'informe.html' ) ) ).toBe( false );
        expect( validate().status ).not.toBe( 0 );
    } );

    it.each( [
        [ 'empty index', [] ],
        [ 'duplicate', [ shot, shot ] ],
        [ 'path', [ { ...shot, img: '../a.png' } ] ],
        [ 'multiline', [ { ...shot, title: 'x\u2028y' } ] ],
        [ 'inconsistent', [ { ...shot, error: 'failure' } ] ],
        [ 'extra field', [ { ...shot, url: 'unknown' } ] ],
    ] )( 'rejects %s', ( _, shots ) => {
        writeFileSync( join( source, 'index.json' ), JSON.stringify( shots ) );
        expect( validate().status ).not.toBe( 0 );
        expect( existsSync( output ) ).toBe( false );
    } );

    it( 'requires the report promised by the gallery', () => {
        rmSync( join( source, 'informe.html' ) );
        expect( validate().status ).not.toBe( 0 );
    } );

    it( 'rejects links, extra files and unlisted images', () => {
        for ( const name of [ 'unrelated.js', 'img/b.png', 'img/link.png' ] ) {
            const file = join( source, name );
            if ( name.includes( 'link' ) ) {
                symlinkSync( join( source, shot.img ), file );
            } else {
                writeFileSync( file, png );
            }
            expect( validate().status ).not.toBe( 0 );
            rmSync( file );
        }
        rmSync( join( source, shot.img ) );
        symlinkSync( join( source, 'informe.html' ), join( source, shot.img ) );
        expect( validate().status ).not.toBe( 0 );
        expect( existsSync( output ) ).toBe( false );
    } );

    it( 'rejects a signature alone, malformed CRCs and trailing bytes', () => {
        const damaged = Buffer.from( png );
        damaged[ 30 ] ^= 1;
        for ( const bytes of [ png.subarray( 0, 8 ), damaged, Buffer.concat( [ png, png ] ) ] ) {
            writeFileSync( join( source, shot.img ), bytes );
            expect( validate().status ).not.toBe( 0 );
            expect( existsSync( output ) ).toBe( false );
        }
    } );
} );

function api( first, last = first, payload = { workflow_run: run } ) {
    const get = vi.fn().mockResolvedValueOnce( { data: first } ).mockResolvedValue( { data: last } );
    const context = { repo: { owner: 'owner', repo: 'app' }, payload: { repository: repo, ...payload }, serverUrl: 'https://github.com', runId: 99 };
    const pulls = { get, update: vi.fn() };
    return { context, github: { rest: { pulls } }, core: { setOutput: vi.fn() } };
}

describe( 'Gallery lifecycle', () => {
    it( 'links to the capture, escapes labels and uses the latest description', async () => {
        const body = 'Nueva descripción  \n<!-- playground -->\n';
        const mock = api( pr, { ...pr, body } );
        const input = { ...shot, title: '[x](url) @name', ok: false, error: 'A & B' };
        writeFileSync( join( source, 'index.json' ), JSON.stringify( [ input ] ) );
        expect( validate().status ).toBe( 0 );
        const write = vi.fn();
        await gallery.update( mock, write );
        expect( write ).toHaveBeenCalledWith( 'publish', '2', sha, output );
        const next = mock.github.rest.pulls.update.mock.calls[ 0 ][ 0 ].body;
        expect( next.startsWith( body ) ).toBe( true );
        expect( next ).toContain( '/actions/runs/21)' );
        expect( next ).not.toContain( '/actions/runs/99' );
        expect( next ).toContain( '/capturas/pr-2/img/a.png' );
        expect( next ).not.toContain( '[x](url)' );
        expect( next ).not.toContain( '@name' );
        expect( next ).toContain( '<details open>' );
    } );

    it( 'changes only the delimited block and rejects ambiguous markers', () => {
        const before = 'Inicio   \n';
        const after = '\nFinal';
        const body = before + gallery.replaceGallery( '', 'Old' ) + after;
        const next = gallery.replaceGallery( body, '$&' );
        expect( next ).toEqual( body.replace( 'Old', () => '$&' ) );
        expect( gallery.replaceGallery( next, '$&' ) ).toBe( next );
        expect( gallery.replaceGallery( next, '' ) ).toBe( before + '\n\n' + after );
        expect( () => gallery.replaceGallery( body + body, 'new' ) ).toThrow();
        expect( () => gallery.replaceGallery( '<!-- dot-capturas:inicio -->', 'new' ) ).toThrow();
    } );

    it( 'ignores stale, ambiguous, external and reopened PRs', async () => {
        for ( const mock of [
            api( { ...pr, head: { ...pr.head, sha: 'b'.repeat( 40 ) } } ),
            api( { ...pr, head: { ...pr.head, repo: null } } ),
            api( pr, pr, { workflow_run: { ...run, pull_requests: [] } } ),
            api( pr, pr, { pull_request: pr } ),
            { ...api( pr ), action: 'remove' },
        ] ) {
            const write = vi.fn();
            await gallery.update( mock, write );
            expect( write ).not.toHaveBeenCalled();
            expect( mock.github.rest.pulls.update ).not.toHaveBeenCalled();
        }
    } );

    it( 'removes images if a push overtakes the write and leaves the body alone', async () => {
        expect( validate().status ).toBe( 0 );
        const mock = api( pr, { ...pr, head: { ...pr.head, sha: 'b'.repeat( 40 ) } } );
        const write = vi.fn();
        await gallery.update( mock, write );
        expect( write ).toHaveBeenCalledTimes( 2 );
        expect( write ).toHaveBeenLastCalledWith( 'remove', '2' );
        expect( mock.github.rest.pulls.update ).not.toHaveBeenCalled();
    } );

    it( 'removes obsolete links too when a push overtakes an existing gallery', async () => {
        expect( validate().status ).toBe( 0 );
        const next = { ...pr, body: gallery.replaceGallery( 'Nueva descripción', 'Old' ), head: { ...pr.head, sha: 'b'.repeat( 40 ) } };
        const mock = api( pr, next );
        const write = vi.fn();
        await gallery.update( mock, write );
        expect( write ).toHaveBeenLastCalledWith( 'remove', '2' );
        expect( mock.github.rest.pulls.update.mock.calls[ 0 ][ 0 ].body ).toBe( 'Nueva descripción\n\n' );
    } );

    it( 'cleans up a closed PR, even if it closed during publication', async () => {
        expect( validate().status ).toBe( 0 );
        const closed = { ...pr, state: 'closed', base: { ref: 'other' }, body: gallery.replaceGallery( pr.body, 'Old' ) };
        for ( const mock of [ api( pr, closed ), api( closed, closed, { pull_request: closed } ) ] ) {
            const write = vi.fn();
            await gallery.update( mock, write );
            expect( write ).toHaveBeenLastCalledWith( 'remove', '2' );
            expect( mock.github.rest.pulls.update.mock.calls[ 0 ][ 0 ].body ).toBe( pr.body + '\n\n' );
        }
    } );

    it( 'publishes a failed capture only when a report is available', async () => {
        const mock = api( pr, pr, { workflow_run: { ...run, conclusion: 'failure' } } );
        const list = vi.fn().mockResolvedValueOnce( { data: { artifacts: [] } } ).mockResolvedValue( { data: { artifacts: [ { expired: false } ] } } );
        mock.github.rest.actions = { listWorkflowRunArtifacts: list };
        await gallery.prepare( mock );
        expect( mock.core.setOutput ).not.toHaveBeenCalled();
        await gallery.prepare( mock );
        expect( mock.core.setOutput ).toHaveBeenCalledWith( 'action', 'publish' );
        expect( validate().status ).toBe( 0 );
        await gallery.update( mock, vi.fn() );
        const body = mock.github.rest.pulls.update.mock.calls[ 0 ][ 0 ].body;
        expect( body ).toContain( 'La ejecución de captura falló' );
        expect( body ).not.toContain( 'Todas completadas' );
    } );

    it( 'writes only PNGs and removes just one PR in a disposable bare remote', () => {
        expect( validate().status ).toBe( 0 );
        const remote = join( root, 'gallery.git' );
        execFileSync( 'git', [ 'init', '--bare', '-q', remote ] );
        const env = { ...process.env, DOT_GALERIA_REMOTO: remote, DOT_GALERIA_RAMA: 'capturas', DOT_GALERIA_INTENTOS: '1' };
        delete env.GITHUB_TOKEN;
        const write = ( ...args ) => execFileSync( 'scripts/galeria-capturas.sh', args, { env, stdio: 'pipe' } );
        write( 'publish', '2', sha, output );
        write( 'publish', '3', sha, output );
        write( 'remove', '2' );
        write( 'remove', '2' );
        expect( execFileSync( 'git', [ '--git-dir', remote, 'ls-tree', '-r', '--name-only', 'capturas' ], { encoding: 'utf8' } ) ).toBe( 'pr-3/img/a.png\n' );
    }, 15000 );
} );
