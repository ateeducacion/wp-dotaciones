/*
 * Mejoras para quien tiene JavaScript; sin él, todo funciona igual.
 *
 * - Filtra en vivo la lista de centros mientras se escribe. La lista que hay
 *   en la página ya es solo la del ámbito de quien consulta: el servidor no
 *   manda nada más, así que filtrar aquí no enseña nada nuevo.
 * - Los filtros van encadenados: al cambiar un desplegable, los que dependen
 *   de él vuelven a empezar y se busca, sin tener que pulsar el botón.
 * - Al sincronizar, desactiva el botón y avisa de que se está trabajando,
 *   para que nadie lo pulse dos veces.
 * - Pide confirmación antes de las acciones marcadas con data-dot-confirm.
 */
( function () {
    function fold( text ) {
        return String( text || '' )
            .normalize( 'NFD' )
            .replace( /[\u0300-\u036f]/g, '' )
            .toLowerCase()
            .trim();
    }

    function filterRows( input ) {
        const table = document.getElementById( input.getAttribute( 'data-dot-live-filter' ) );
        if ( ! table ) {
            return 0;
        }
        const needle = fold( input.value );
        let visible = 0;
        table.querySelectorAll( 'tbody tr[data-dot-search]' ).forEach( function ( row ) {
            const match = '' === needle || fold( row.getAttribute( 'data-dot-search' ) ).indexOf( needle ) !== -1;
            row.hidden = ! match;
            if ( match ) {
                visible++;
            }
        } );
        // El total que pinta el servidor no cuenta con lo que se escribe aquí.
        if ( table.tFoot ) {
            table.tFoot.hidden = '' !== needle;
        }
        const status = document.getElementById( input.getAttribute( 'data-dot-live-status' ) );
        if ( status ) {
            status.textContent = 1 === visible ? 'Se muestra 1 centro.' : 'Se muestran ' + visible + ' centros.';
        }
        return visible;
    }

    function onInput( event ) {
        const input = event.target;
        if ( input && input.matches && input.matches( 'input[data-dot-live-filter]' ) ) {
            filterRows( input );
        }
    }

    function onChange( event ) {
        const select = event.target;
        if ( ! select || ! select.matches || ! select.matches( 'form.dot-filters select' ) ) {
            return;
        }
        let after = false;
        select.form.querySelectorAll( 'select' ).forEach( function ( other ) {
            if ( after && ! other.disabled ) {
                other.value = '';
            }
            after = after || other === select;
        } );
        ( select.form.requestSubmit || select.form.submit ).call( select.form );
    }

    function onSubmit( event ) {
        const form = event.target;
        if ( ! form || ! form.matches || ! form.matches( 'form' ) ) {
            return;
        }
        const question = form.getAttribute( 'data-dot-confirm' );
        if ( question && ! window.confirm( question ) ) {
            event.preventDefault();
            return;
        }
        if ( ! form.hasAttribute( 'data-dot-busy' ) ) {
            return;
        }
        if ( 'true' === form.getAttribute( 'aria-busy' ) ) {
            event.preventDefault();
            return;
        }
        form.setAttribute( 'aria-busy', 'true' );
        const button = form.querySelector( 'button[type="submit"]' );
        if ( button ) {
            button.disabled = true;
            button.classList.add( 'dot-is-busy' );
            button.textContent = form.getAttribute( 'data-dot-busy' ) || 'Trabajando…';
        }
    }

    document.addEventListener( 'input', onInput );
    document.addEventListener( 'submit', onSubmit );
    document.addEventListener( 'change', onChange );
    window.dotApp = { fold, filterRows, onInput, onSubmit, onChange };
}() );
