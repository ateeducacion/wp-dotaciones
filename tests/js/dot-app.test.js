import { afterEach, describe, expect, it, vi } from 'vitest';

async function load() {
    vi.resetModules();
    await import( '../../assets/js/dot-app.js' );
}

function page( html ) {
    document.body.innerHTML = html;
}

afterEach( () => {
    if ( window.dotApp ) {
        document.removeEventListener( 'input', window.dotApp.onInput );
        document.removeEventListener( 'submit', window.dotApp.onSubmit );
        document.removeEventListener( 'change', window.dotApp.onChange );
    }
    vi.restoreAllMocks();
} );

const LIST = `
<input id="q" data-dot-live-filter="t" data-dot-live-status="s">
<p id="s"></p>
<table id="t"><tbody>
  <tr data-dot-search="90000001 Centro Montaña de Ejemplo MUNICIPIO A"><td>1</td></tr>
  <tr data-dot-search="90000002 Centro Costa MUNICIPIO B"><td>2</td></tr>
  <tr data-dot-search="90000003 Centro Cumbre MUNICIPIO B"><td>3</td></tr>
</tbody></table>`;

function type( value ) {
    const input = document.getElementById( 'q' );
    input.value = value;
    input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
}

function visible() {
    return [ ...document.querySelectorAll( 'tbody tr' ) ].filter( ( row ) => ! row.hidden ).length;
}

describe( 'filtrar la lista mientras se escribe', () => {
    it( 'filtra por nombre sin tildes ni mayúsculas', async () => {
        page( LIST );
        await load();
        type( 'montana' );
        expect( visible() ).toBe( 1 );
        expect( document.getElementById( 's' ).textContent ).toBe( 'Se muestra 1 centro.' );
    } );

    it( 'filtra por código y por municipio', async () => {
        page( LIST );
        await load();
        type( '90000002' );
        expect( visible() ).toBe( 1 );
        type( 'municipio b' );
        expect( visible() ).toBe( 2 );
        expect( document.getElementById( 's' ).textContent ).toBe( 'Se muestran 2 centros.' );
    } );

    it( 'vuelve a enseñarlo todo al borrar', async () => {
        page( LIST );
        await load();
        type( 'nada' );
        expect( visible() ).toBe( 0 );
        type( '' );
        expect( visible() ).toBe( 3 );
    } );

    it( 'esconde los totales mientras se busca por texto', async () => {
        page( LIST.replace( '</tbody>', '</tbody><tfoot><tr><td>6</td></tr></tfoot>' ) );
        await load();
        type( 'costa' );
        expect( document.querySelector( 'tfoot' ).hidden ).toBe( true );
        type( '' );
        expect( document.querySelector( 'tfoot' ).hidden ).toBe( false );
    } );

    it( 'no hace nada si falta la tabla o no es el buscador', async () => {
        page( '<input id="q" data-dot-live-filter="no-existe"><input id="otro">' );
        await load();
        expect( window.dotApp.filterRows( document.getElementById( 'q' ) ) ).toBe( 0 );
        document.getElementById( 'otro' ).dispatchEvent( new Event( 'input', { bubbles: true } ) );
        expect( window.dotApp.fold( null ) ).toBe( '' );
    } );
} );

describe( 'filtros encadenados', () => {
    const FILTERS = `
<form class="dot-filters" id="f">
  <select name="isla"><option value=""></option><option value="A" selected>A</option><option value="B">B</option></select>
  <select name="cep"><option value=""></option><option value="1" selected>1</option></select>
  <select name="municipio" disabled><option value="M" selected>M</option></select>
  <input name="q" value="alfa">
</form>
<form id="otro"><select name="x"><option value="1">1</option></select></form>`;

    function pick( form, name, value ) {
        const select = document.querySelector( '#' + form + ' [name="' + name + '"]' );
        select.form.requestSubmit = vi.fn();
        select.value = value;
        select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        return select.form;
    }

    it( 'al cambiar uno, los siguientes vuelven a empezar y se envía', async () => {
        page( FILTERS );
        await load();
        const form = pick( 'f', 'isla', 'B' );
        expect( form.elements.cep.value ).toBe( '' );
        expect( form.elements.municipio.value ).toBe( 'M' );
        expect( form.elements.q.value ).toBe( 'alfa' );
        expect( form.requestSubmit ).toHaveBeenCalledTimes( 1 );
    } );

    it( 'no toca los anteriores', async () => {
        page( FILTERS );
        await load();
        const form = pick( 'f', 'cep', '' );
        expect( form.elements.isla.value ).toBe( 'A' );
        expect( form.requestSubmit ).toHaveBeenCalledTimes( 1 );
    } );

    it( 'deja en paz los desplegables de otros formularios', async () => {
        page( FILTERS );
        await load();
        expect( pick( 'otro', 'x', '1' ).requestSubmit ).not.toHaveBeenCalled();
    } );
} );

describe( 'formularios de sincronización', () => {
    const FORM = '<form data-dot-busy="Sincronizando…"><button type="submit">Sincronizar dotaciones</button></form>';

    function submit( form ) {
        const event = new Event( 'submit', { bubbles: true, cancelable: true } );
        form.dispatchEvent( event );
        return event;
    }

    it( 'desactiva el botón y avisa de que está trabajando', async () => {
        page( FORM );
        await load();
        const form = document.querySelector( 'form' );
        const event = submit( form );
        const button = form.querySelector( 'button' );
        expect( event.defaultPrevented ).toBe( false );
        expect( button.disabled ).toBe( true );
        expect( button.textContent ).toBe( 'Sincronizando…' );
        expect( form.getAttribute( 'aria-busy' ) ).toBe( 'true' );
    } );

    it( 'no deja enviar dos veces', async () => {
        page( FORM );
        await load();
        const form = document.querySelector( 'form' );
        submit( form );
        expect( submit( form ).defaultPrevented ).toBe( true );
    } );

    it( 'pide confirmación y no envía si se cancela', async () => {
        page( '<form data-dot-confirm="¿Seguro?" data-dot-busy="x"><button type="submit">Confirmar</button></form>' );
        await load();
        const ask = vi.spyOn( window, 'confirm' ).mockReturnValue( false );
        const form = document.querySelector( 'form' );
        expect( submit( form ).defaultPrevented ).toBe( true );
        expect( ask ).toHaveBeenCalledWith( '¿Seguro?' );
        expect( form.querySelector( 'button' ).disabled ).toBe( false );
    } );

    it( 'envía si se confirma', async () => {
        page( '<form data-dot-confirm="¿Seguro?"><button type="submit">Confirmar</button></form>' );
        await load();
        vi.spyOn( window, 'confirm' ).mockReturnValue( true );
        expect( submit( document.querySelector( 'form' ) ).defaultPrevented ).toBe( false );
    } );

    it( 'deja en paz los formularios sin marcar', async () => {
        page( '<form><button type="submit">Buscar</button></form>' );
        await load();
        const form = document.querySelector( 'form' );
        submit( form );
        expect( form.querySelector( 'button' ).disabled ).toBe( false );
    } );

    it( 'usa un texto por defecto si no lo hay', async () => {
        page( '<form data-dot-busy=""><button type="submit">Ir</button></form>' );
        await load();
        const form = document.querySelector( 'form' );
        submit( form );
        expect( form.querySelector( 'button' ).textContent ).toBe( 'Trabajando…' );
    } );
} );
