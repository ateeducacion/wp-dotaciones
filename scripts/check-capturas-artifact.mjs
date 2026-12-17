#!/usr/bin/env node
/*
 * Valida el artefacto de capturas antes de publicarlo.
 *
 * El artefacto lo produce un workflow que ejecuta código del PR, así que es
 * dato no fiable: aquí no se ejecuta nada de lo que trae, solo se lee. Se
 * comprueba su forma (index.json con las claves esperadas, imágenes PNG de
 * verdad), que no haya enlaces simbólicos ni ficheros de más, y que ninguna
 * ruta se salga del directorio. Lo validado se copia a un directorio limpio,
 * que es el único que la publicación toca.
 *
 * Uso: node scripts/check-capturas-artifact.mjs <artefacto> <salida>
 *
 * Node y sin dependencias, como el resto de las comprobaciones.
 */
import { copyFileSync, lstatSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve, sep } from 'node:path';

const MAX_INDICE = 1024 * 1024;
const MAX_IMAGEN = 8 * 1024 * 1024;
const MAX_TOTAL = 100 * 1024 * 1024;
const MAX_CAPTURAS = 200;
const MAX_TEXTO = 400;
const PNG = Buffer.from( [ 0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a ] );

const [ origen, destino ] = process.argv.slice( 2 );
if ( ! origen || ! destino ) {
    console.error( 'Uso: node scripts/check-capturas-artifact.mjs <artefacto> <salida>' );
    process.exit( 2 );
}

/**
 * Para con un mensaje que dice qué no encaja.
 *
 * @param {string} mensaje The problem.
 * @return {never}
 */
function fallo( mensaje ) {
    console.error( `capturas: ${mensaje}` );
    process.exit( 1 );
}

/**
 * Si una ruta es un directorio real, sin enlaces.
 *
 * @param {string} ruta Path.
 * @return {boolean} Whether it is.
 */
function esDirectorio( ruta ) {
    try {
        const estado = lstatSync( ruta );
        return estado.isDirectory() && ! estado.isSymbolicLink();
    } catch {
        return false;
    }
}

const raizOrigen = resolve( origen );
const raizDestino = resolve( destino );
if ( ! esDirectorio( raizOrigen ) ) {
    fallo( `no existe el directorio del artefacto (${ origen })` );
}
if ( raizDestino === raizOrigen || raizDestino.startsWith( raizOrigen + sep ) || raizOrigen.startsWith( raizDestino + sep ) ) {
    fallo( 'la salida no puede ser el artefacto ni estar dentro de él, ni al revés' );
}

// Recorre el artefacto sin seguir enlaces: solo ficheros regulares y
// directorios reales, y una ruta relativa por cada uno.
const ficheros = new Map();
let total = 0;
const pendientes = [ [ '', raizOrigen ] ];
while ( pendientes.length ) {
    const [ relativo, absoluto ] = pendientes.pop();
    for ( const nombre of readdirSync( absoluto ) ) {
        if ( '.' === nombre || '..' === nombre || /[\\/]/.test( nombre ) ) {
            fallo( `nombre de fichero inesperado: ${ nombre }` );
        }
        const ruta = relativo ? `${ relativo }/${ nombre }` : nombre;
        const completa = join( absoluto, nombre );
        const estado = lstatSync( completa );
        if ( estado.isSymbolicLink() ) {
            fallo( `enlace simbólico: ${ ruta }` );
        }
        if ( estado.isDirectory() ) {
            pendientes.push( [ ruta, completa ] );
        } else if ( estado.isFile() ) {
            total += estado.size;
            if ( total > MAX_TOTAL ) {
                fallo( 'el artefacto ocupa más de lo permitido' );
            }
            ficheros.set( ruta, { ruta: completa, tamano: estado.size } );
        } else {
            fallo( `no es un fichero ni un directorio: ${ ruta }` );
        }
    }
}

// Solo lo que el generador escribe: el índice, el informe local y las PNG.
for ( const ruta of ficheros.keys() ) {
    if ( 'index.json' === ruta || 'informe.html' === ruta || /^img\/[^/]+\.png$/.test( ruta ) ) {
        continue;
    }
    fallo( `fichero inesperado en el artefacto: ${ ruta }` );
}

const indice = ficheros.get( 'index.json' );
if ( ! indice ) {
    fallo( 'falta index.json' );
}
if ( indice.tamano > MAX_INDICE ) {
    fallo( 'index.json es demasiado grande' );
}

let entradas;
try {
    entradas = JSON.parse( readFileSync( indice.ruta, 'utf8' ) );
} catch ( error ) {
    fallo( `index.json no es JSON válido: ${ error.message }` );
}
if ( ! Array.isArray( entradas ) ) {
    fallo( 'index.json no es una lista' );
}
if ( entradas.length > MAX_CAPTURAS ) {
    fallo( `index.json trae más de ${ MAX_CAPTURAS } capturas` );
}

/**
 * Si un valor es texto corto, de una línea y sin marcas que rompan la galería.
 *
 * @param {unknown} valor Value.
 * @return {boolean} Whether it is.
 */
function esTexto( valor ) {
    return typeof valor === 'string' && valor.length <= MAX_TEXTO && ! /[\u0000-\u001f\u007f<>]/.test( valor );
}

const CLAVES = [ 'chapter', 'title', 'note', 'screen', 'img', 'ok', 'error' ];
const imagenes = new Set();
entradas.forEach( ( entrada, i ) => {
    if ( null === entrada || 'object' !== typeof entrada || Array.isArray( entrada ) ) {
        fallo( `la captura ${ i } no es un objeto` );
    }
    const claves = Object.keys( entrada ).sort().join( ',' );
    if ( claves !== [ ...CLAVES ].sort().join( ',' ) ) {
        fallo( `la captura ${ i } no tiene exactamente las claves esperadas (${ CLAVES.join( ', ' ) })` );
    }
    for ( const clave of [ 'chapter', 'title', 'note', 'error' ] ) {
        if ( ! esTexto( entrada[ clave ] ) ) {
            fallo( `la captura ${ i } tiene ${ clave } que no es texto de una línea` );
        }
    }
    if ( ! [ 'desktop', 'mobile' ].includes( entrada.screen ) ) {
        fallo( `la captura ${ i } tiene una pantalla desconocida: ${ entrada.screen }` );
    }
    if ( 'boolean' !== typeof entrada.ok ) {
        fallo( `la captura ${ i } no dice si salió bien` );
    }
    if ( entrada.ok && '' !== entrada.error ) {
        fallo( `la captura ${ i } dice que salió bien y trae un error` );
    }
    if ( 'string' !== typeof entrada.img || ! /^img\/[a-z0-9][a-z0-9._-]*\.png$/.test( entrada.img ) || entrada.img.includes( '..' ) ) {
        fallo( `la captura ${ i } tiene una imagen fuera de img/: ${ entrada.img }` );
    }
    const imagen = ficheros.get( entrada.img );
    if ( ! imagen ) {
        fallo( `la captura ${ i } nombra una imagen que no está: ${ entrada.img }` );
    }
    if ( imagen.tamano > MAX_IMAGEN ) {
        fallo( `la imagen ${ entrada.img } es demasiado grande` );
    }
    const cabecera = readFileSync( imagen.ruta ).subarray( 0, PNG.length );
    if ( ! cabecera.equals( PNG ) ) {
        fallo( `la imagen ${ entrada.img } no es un PNG` );
    }
    imagenes.add( entrada.img );
} );

// La salida se rehace entera: nunca se mezcla con restos de una ejecución anterior.
rmSync( raizDestino, { recursive: true, force: true } );
mkdirSync( join( raizDestino, 'img' ), { recursive: true } );
writeFileSync( join( raizDestino, 'index.json' ), JSON.stringify( entradas, null, 2 ) + '\n' );
for ( const imagen of imagenes ) {
    copyFileSync( ficheros.get( imagen ).ruta, join( raizDestino, imagen ) );
}

console.log( `Capturas válidas: ${ entradas.length } entrada(s) y ${ imagenes.size } imagen(es).` );
