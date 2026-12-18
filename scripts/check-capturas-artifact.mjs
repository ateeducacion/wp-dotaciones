#!/usr/bin/env node
/**
 * Copy only validated gallery data to a new directory. No PR dependencies.
 * Usage: node scripts/check-capturas-artifact.mjs <artifact> <output>
 */
import assert from 'node:assert/strict';
import { lstatSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { join, resolve, sep } from 'node:path';
import { crc32 } from 'node:zlib';

const MAX_INDEX = 1024 * 1024;
const MAX_IMAGE = 8 * 1024 * 1024;
const MAX_TOTAL = 100 * 1024 * 1024;
const MAX_SHOTS = 200;
const KEYS = [ 'chapter', 'error', 'img', 'note', 'ok', 'screen', 'title' ];
const [ source, destination ] = process.argv.slice( 2 );

if ( ! source || ! destination ) {
    console.error( 'Uso: node scripts/check-capturas-artifact.mjs <artefacto> <salida>' );
    process.exit( 2 );
}

const root = resolve( source );
const output = resolve( destination );
assert( output !== root && ! output.startsWith( root + sep ) && ! root.startsWith( output + sep ), 'La salida y el artefacto deben estar separados.' );
assert( lstatSync( root ).isDirectory() && lstatSync( join( root, 'img' ) ).isDirectory(), 'Se esperan directorios reales.' );
const entries = readdirSync( root );
assert( entries.every( name => [ 'index.json', 'img', 'informe.html' ].includes( name ) ), 'Archivo inesperado.' );

let total = 0;

/** Reject links, special files and oversized entries before reading bytes. */
function checkFile( path, limit ) {
    const stat = lstatSync( join( root, path ) );
    total += stat.size;
    assert( stat.isFile() && stat.nlink === 1 && stat.size <= limit && total <= MAX_TOTAL, 'Archivo no regular o demasiado grande.' );
}

/** Check PNG structure, dimensions and chunk CRCs without decoding pixels. */
function checkPng( bytes ) {
    assert( bytes.subarray( 0, 8 ).equals( Buffer.from( '89504e470d0a1a0a', 'hex' ) ), 'Firma PNG incorrecta.' );
    let hasData = false;
    for ( let pos = 8; pos + 12 <= bytes.length; ) {
        const size = bytes.readUInt32BE( pos );
        const end = pos + 8 + size;
        assert( end + 4 <= bytes.length, 'Bloque PNG incompleto.' );
        const type = bytes.toString( 'latin1', pos + 4, pos + 8 );
        assert.match( type, /^[A-Za-z]{4}$/ );
        assert.equal( crc32( bytes.subarray( pos + 4, end ) ), bytes.readUInt32BE( end ), 'CRC incorrecto.' );
        if ( pos === 8 ) {
            assert( type === 'IHDR' && size === 13, 'Cabecera PNG incorrecta.' );
            const width = bytes.readUInt32BE( pos + 8 );
            const height = bytes.readUInt32BE( pos + 12 );
            assert( width && height && width <= 4096 && height <= 32768 && width * height <= 40000000, 'Dimensiones fuera de rango.' );
        } else if ( type === 'IEND' ) {
            assert( hasData && ! size && end + 4 === bytes.length, 'Fin del PNG incorrecto.' );
            return;
        } else {
            assert.notEqual( type, 'IHDR' );
            if ( type === 'IDAT' && size ) {
                hasData = true;
            }
        }
        pos = end + 4;
    }
    throw new Error( 'PNG incompleto.' );
}

checkFile( 'informe.html', MAX_TOTAL );
checkFile( 'index.json', MAX_INDEX );
const shots = JSON.parse( new TextDecoder( 'utf-8', { fatal: true } ).decode( readFileSync( join( root, 'index.json' ) ) ) );
assert( Array.isArray( shots ) && shots.length && shots.length <= MAX_SHOTS, 'Número de capturas incorrecto.' );

const images = new Map();
for ( const shot of shots ) {
    assert.deepEqual( Object.keys( shot ).sort(), KEYS, 'Campos de la captura incorrectos.' );
    for ( const key of [ 'chapter', 'title', 'note', 'error' ] ) {
        const value = shot[ key ];
        assert( typeof value === 'string' && value.length <= 400 && ! /[\p{C}\p{Zl}\p{Zp}<>]/u.test( value ), 'Texto no válido.' );
    }
    assert( shot.chapter.trim() && shot.title.trim() && [ 'mobile', 'desktop' ].includes( shot.screen ), 'Pantalla no válida.' );
    assert( typeof shot.ok === 'boolean' && shot.ok === ( shot.error === '' ), 'Estado de captura incoherente.' );
    assert( typeof shot.img === 'string' && /^img\/[a-z0-9][a-z0-9._-]*\.png$/.test( shot.img ) && ! shot.img.includes( '..' ), 'Ruta de imagen no válida.' );
    assert( ! images.has( shot.img ), 'Imagen duplicada.' );
    checkFile( shot.img, MAX_IMAGE );
    const bytes = readFileSync( join( root, shot.img ) );
    checkPng( bytes );
    images.set( shot.img, bytes );
}
assert.equal( readdirSync( join( root, 'img' ) ).length, images.size, 'Hay imágenes o directorios sin declarar.' );

// Only write the exact bytes that passed validation. Never delete an existing directory.
mkdirSync( output );
mkdirSync( join( output, 'img' ) );
writeFileSync( join( output, 'index.json' ), JSON.stringify( shots ) + '\n' );
for ( const [ path, bytes ] of images ) {
    writeFileSync( join( output, path ), bytes );
}
console.log( `Capturas validadas: ${ images.size }.` );
