#!/usr/bin/env node
/**
 * Capturas del aplicativo con cada perfil de demostración, en ordenador y en
 * móvil, contra el entorno local (`make up`). Además de fotografiar, comprueba
 * lo que cada perfil NO debe ver: si un centro ajeno aparece en la página, la
 * captura sale marcada y el guion falla.
 *
 * Uso: `make capturas` (o `node scripts/capturas.mjs`). ONLY=desktop|mobile
 * limita a un tamaño. BASE_URL cambia el sitio (por defecto el local).
 *
 * Deja en capturas/ (que no se versiona):
 * - img/*.png
 * - index.json: lo que lee el workflow `capturas.yml` para la galería del PR
 *   ({ chapter, title, note, screen, img, ok, error } por captura);
 * - informe.html: la misma galería para abrir en local.
 */
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const ROOT = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const OUT = join( ROOT, 'capturas' );
const IMG = join( OUT, 'img' );
const BASE = ( process.env.BASE_URL || 'http://localhost:8598' ).replace( /\/$/, '' );
const APP = `${ BASE }/dotaciones/`;

const SIZES = {
    desktop: { width: 1280, height: 900 },
    mobile: { width: 390, height: 844, isMobile: true, hasTouch: true },
};

// Qué ve cada perfil y qué no puede ver (nombres inventados de la demostración).
const PROFILES = [
    { login: 'direccion', title: 'Equipo directivo', sees: [ 'CENTRO ALFA' ], never: [ 'CENTRO BETA', 'CENTRO THETA' ], tryCentre: '90000002' },
    { login: 'mentoria', title: 'Mentoría', sees: [ 'CENTRO BETA' ], never: [ 'CENTRO ÉPSILON', 'CENTRO THETA' ], tryCentre: '90000008', open: '90000002', material: 'L5P1', tabs: [ 'sincronizacion' ] },
    { login: 'mentoria2', title: 'Mentoría con el CEP asignado en su perfil', sees: [ 'CENTRO THETA' ], never: [ 'CENTRO ALFA' ] },
    { login: 'asesoria', title: 'Asesoría de CEP', sees: [ 'CENTRO ÉPSILON' ], never: [ 'CENTRO ALFA', 'CENTRO IOTA' ] },
    { login: 'responsable', title: 'Responsable del programa', sees: [ 'CENTRO ALFA', 'CENTRO IOTA' ], never: [], open: '90000007', tabs: [ 'sincronizacion' ], search: 'iota' },
    { login: 'sinpermisos', title: 'Cuenta sin permisos', sees: [ 'no tiene permiso' ], never: [ 'CENTRO ALFA' ], tryCentre: '90000001' },
];

const TAB_NAMES = { sincronizacion: 'Sincronización' };

const only = process.env.ONLY;
// Modo sin capturas: recorre y comprueba lo mismo, pero no escribe imágenes.
// Es la comprobación funcional de ámbitos que corre el CI obligatorio.
const CHECK_ONLY = [ '1', 'true' ].includes( process.env.ONLY_CHECK );
const sizes = Object.entries( SIZES ).filter( ( [ name ] ) => ! only || name === only );
const shots = [];
const failures = [];

async function login( page, user ) {
    await page.goto( `${ BASE }/wp-login.php`, { waitUntil: 'domcontentloaded' } );
    // WordPress focuses and selects this field on a timer, which can interrupt the next fill.
    await page.locator( '#user_login:focus' ).fill( user );
    await page.fill( '#user_pass', 'password' );
    // Se espera a salir de wp-login.php y no a una navegación concreta:
    // waitForNavigation, obsoleta, no ve el salto del POST y se queda
    // esperando hasta agotar el tiempo.
    await page.click( '#wp-submit' );
    await page.waitForURL( ( url ) => ! url.pathname.startsWith( '/wp-login' ), { waitUntil: 'domcontentloaded' } );
}

/**
 * Comprueba lo que se ve y lo que no; devuelve el error o ''.
 */
async function check( page, profile, where ) {
    // El nombre del centro va en el título, fuera de #dot-app.
    const text = ( await page.locator( '.dot-head, #dot-app' ).allInnerTexts().catch( () => [] ) ).join( '\n' );
    const html = await page.content();
    const errors = [];
    for ( const expected of profile.sees ) {
        if ( ! text.includes( expected ) ) {
            errors.push( `falta «${ expected }»` );
        }
    }
    for ( const forbidden of profile.never ) {
        if ( html.includes( forbidden ) ) {
            errors.push( `aparece «${ forbidden }», que no es de su ámbito` );
        }
    }
    if ( errors.length ) {
        failures.push( `${ profile.login } (${ where }): ${ errors.join( '; ' ) }` );
    }
    return errors.join( '; ' );
}

async function shot( page, { name, chapter, title, note, screen, error = '', fullPage = true } ) {
    const img = `${ screen }-${ name }.png`;
    if ( ! CHECK_ONLY ) {
        await page.screenshot( { path: join( IMG, img ), fullPage } );
    }
    shots.push( { chapter, title, note, screen, img: `img/${ img }`, ok: '' === error, error } );
}

/**
 * La administración cambia de perfil desde la propia vista, como en los
 * aplicativos hermanos: «DOT: Cambiar a…» en la barra, y vuelta.
 */
async function switchTour( browser, options ) {
    const chapter = 'Cambiar de perfil';
    const context = await browser.newContext( { viewport: { width: options.width, height: options.height } } );
    const page = await context.newPage();
    await login( page, 'admin' );
    await page.goto( APP, { waitUntil: 'networkidle' } );
    await shot( page, { name: 'admin', chapter, title: 'Administración', note: 'todos los centros, con la barra de WordPress', screen: 'desktop' } );

    const menu = page.locator( '#wp-admin-bar-dot-switch-user' );
    if ( ! ( await menu.count() ) ) {
        failures.push( 'admin: no aparece «DOT: Cambiar a…» en la vista principal' );
        await context.close();
        return;
    }
    await menu.hover();
    await page.waitForTimeout( 300 );
    await shot( page, { name: 'admin-cambiar-a', chapter, title: '«DOT: Cambiar a…»', note: 'las cuentas de prueba, desde la propia vista', screen: 'desktop', fullPage: false } );

    await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle' } ), page.locator( '#wp-admin-bar-dot-switch-mentoria a' ).click( { force: true } ) ] );
    const text = await page.locator( '#dot-app' ).innerText().catch( () => '' );
    let error = '';
    if ( ! page.url().startsWith( APP ) || ! text.includes( 'CENTRO BETA' ) || text.includes( 'CENTRO THETA' ) ) {
        error = `el cambio no aterriza en la vista con el ámbito de la mentoría (${ page.url() })`;
        failures.push( `admin → mentoria: ${ error }` );
    }
    await shot( page, { name: 'admin-como-mentoria', chapter, title: 'Vista como la mentoría', note: 'la misma página con su ámbito, y la barra para volver', screen: 'desktop', error } );
    await context.close();
}

if ( ! CHECK_ONLY ) {
    rmSync( OUT, { recursive: true, force: true } );
    mkdirSync( IMG, { recursive: true } );
}
const browser = await chromium.launch();
try {
    for ( const [ screen, options ] of sizes ) {
        for ( const profile of PROFILES ) {
            const chapter = profile.title;
            const context = await browser.newContext( { viewport: { width: options.width, height: options.height }, isMobile: !! options.isMobile, hasTouch: !! options.hasTouch } );
            const page = await context.newPage();
            await login( page, profile.login );

            await page.goto( APP, { waitUntil: 'networkidle' } );
            let error = await check( page, profile, 'portada' );
            await shot( page, { name: profile.login, chapter, title: 'Al entrar', note: 'lo primero que ve', screen, error } );

            if ( profile.open ) {
                await page.goto( `${ APP }?centro=${ profile.open }`, { waitUntil: 'networkidle' } );
                await shot( page, { name: `${ profile.login }-ficha`, chapter, title: 'Ficha de un centro', note: 'el material asignado', screen } );
            }
            if ( profile.material ) {
                await page.goto( `${ APP }?material=${ profile.material }`, { waitUntil: 'networkidle' } );
                error = await check( page, profile, `?material=${ profile.material }` );
                await shot( page, { name: `${ profile.login }-material`, chapter, title: 'Centros que reciben un material', note: 'solo los de su ámbito', screen, error } );
            }
            if ( profile.search ) {
                await page.goto( `${ APP }?q=${ profile.search }`, { waitUntil: 'networkidle' } );
                await shot( page, { name: `${ profile.login }-busqueda`, chapter, title: 'Búsqueda', note: `«${ profile.search }»`, screen } );
            }
            if ( profile.tryCentre ) {
                await page.goto( `${ APP }?centro=${ profile.tryCentre }`, { waitUntil: 'networkidle' } );
                error = await check( page, profile, `?centro=${ profile.tryCentre }` );
                await shot( page, { name: `${ profile.login }-centro-ajeno`, chapter, title: 'Pide un centro ajeno por la URL', note: 'no se muestra', screen, error } );
            }
            for ( const tab of profile.tabs || [] ) {
                await page.goto( `${ APP }?dot_tab=${ tab }`, { waitUntil: 'networkidle' } );
                error = '';
                if ( 'sincronizacion' === tab && 'responsable' !== profile.login && ( await page.content() ).includes( 'Subir un CSV' ) ) {
                    error = 'puede abrir la pestaña de sincronización';
                    failures.push( `${ profile.login }: ${ error }` );
                }
                await shot( page, { name: `${ profile.login }-${ tab }`, chapter, title: `Pestaña «${ TAB_NAMES[ tab ] || tab }»`, note: 'sincronizacion' === tab && 'responsable' !== profile.login ? 'pedida por la URL: no la tiene' : '', screen, error } );
            }
            await context.close();
        }

        const context = await browser.newContext( { viewport: { width: options.width, height: options.height } } );
        const page = await context.newPage();
        await page.goto( APP, { waitUntil: 'networkidle' } );
        await shot( page, { name: 'anonimo', chapter: 'Sin sesión', title: 'Sin sesión', note: 'lleva al inicio de sesión', screen } );
        await context.close();

        if ( 'desktop' === screen ) {
            await switchTour( browser, options );
        }
    }
} finally {
    await browser.close();
}

if ( CHECK_ONLY ) {
    console.log( `Ámbitos: ${ shots.length } pantallas comprobadas, en escritorio y móvil, con cada perfil.` );
} else {
    writeFileSync( join( OUT, 'index.json' ), JSON.stringify( shots, null, 2 ) + '\n' );
    const items = shots.map( ( s ) => `<figure><figcaption>${ s.ok ? '' : '✗ ' }${ s.chapter } — ${ s.title } (${ s.screen })${ s.error ? `: ${ s.error }` : '' }</figcaption><img src="${ s.img }" alt="" loading="lazy"></figure>` ).join( '\n' );
    writeFileSync( join( OUT, 'informe.html' ), `<!doctype html><meta charset="utf-8"><title>Capturas — Consulta de dotaciones</title><style>body{font-family:sans-serif;margin:2rem}figure{display:inline-block;vertical-align:top;margin:0 1rem 2rem 0;max-width:640px}img{max-width:100%;border:1px solid #ccc}</style><h1>Capturas — Consulta de dotaciones</h1>${ items }\n` );
    console.log( `Capturas: ${ shots.length } en capturas/ (index.json e informe.html).` );
}
if ( failures.length ) {
    console.error( failures.map( ( f ) => `✗ ${ f }` ).join( '\n' ) );
    process.exit( 1 );
}
console.log( 'Aislamiento: ningún perfil ve centros fuera de su ámbito.' );
