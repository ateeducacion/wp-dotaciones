<?php
/**
 * HTML of the screens: consultation and synchronisation.
 *
 * @package Dot
 */

namespace Dot\PublicFront;

use Dot\Domain\Codes;

/**
 * Solo pinta lo que `Page::model()` y `SyncPanel::model()` ya decidieron.
 * Todo lo que sale pasa por `esc_html()`, `esc_attr()` o `esc_url()` justo al
 * escribirse. El marcado es el de Bootstrap 5 con la piel de los aplicativos
 * hermanos (ADR-0013).
 */
final class Views {

    /**
     * The consultation embedded in a theme page (when not standalone).
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    public static function page( array $m ): string {
        $centre  = 'centre' === $m['state'];
        $updated = $m['synced_at'] ? 'Datos actualizados el ' . self::when( (int) $m['synced_at'] ) : 'Todavía no hay datos sincronizados';
        $html    = '<div class="dot-app dot-embedded" id="dot-app">';
        $html   .= '<header class="dot-embedded-head"><h2 class="dot-h1">' . esc_html( $centre ? (string) $m['centre']['name'] : 'Consulta de dotaciones — ' . $m['label'] ) . '</h2>';
        $html   .= '<p class="dot-sub">' . esc_html( ( $centre ? self::centre_line( (array) $m['centre'] ) . ' · ' : '' ) . $updated ) . '.</p></header>';
        $html   .= self::consultation( $m );
        if ( isset( $m['sync'] ) ) {
            $html .= SyncViews::panel( (array) $m['sync'], true );
        }
        return $html . '</div>';
    }

    /**
     * The consultation: a notice, the table of centres or one centre.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    public static function consultation( array $m ): string {
        $html = '';
        foreach ( (array) $m['notices'] as $notice ) {
            $html .= self::notice( (string) $notice['type'], (string) $notice['text'] );
        }
        $foot = '<p class="dot-note">¿Algo no cuadra? Los datos proceden de la hoja del programa y se corrigen allí: contacte con quien lo coordina.</p>';
        switch ( $m['state'] ) {
            case 'login':
                return $html . self::notice( 'info', (string) $m['message'], '<a class="btn btn-primary dot-btn mt-2" href="' . esc_url( (string) $m['login_url'] ) . '">Iniciar sesión</a>' );
            case 'centre':
                return $html . self::centre( $m ) . $foot;
            case 'list':
                return $html . self::centre_list( $m ) . $foot;
            default:
                return $html . '<div class="dot-empty"><i class="bi bi-info-circle" aria-hidden="true"></i> ' . esc_html( (string) $m['message'] ) . '</div>';
        }
    }

    /**
     * Code, place and CEP of a centre, in one line.
     *
     * @param array<string, mixed> $centre Centre.
     * @return string
     */
    public static function centre_line( array $centre ): string {
        $cep   = '' !== $centre['cep_name'] ? $centre['cep_name'] : $centre['cep'];
        $place = implode( ', ', array_filter( array( (string) $centre['municipality'], (string) $centre['island'] ), 'strlen' ) );
        return implode( ' · ', array_filter( array( (string) $centre['code'], $place, '' !== $cep ? (string) $cep : 'Sin CEP asignado' ), 'strlen' ) );
    }

    /**
     * Filters, materials to filter by and the table of centres by materials.
     *
     * Cada centro es una fila y cada material una columna, para ver el ámbito
     * entero de un vistazo. En pantallas estrechas las columnas de cantidades
     * se esconden y cada fila enseña su resumen (`dot-row-sum`).
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function centre_list( array $m ): string {
        $lines  = (array) $m['lines'];
        $rows   = (array) $m['rows'];
        $picked = (string) $m['filters']['material'];

        $html  = self::filters( $m ) . self::chips( $m );
        $html .= '<p class="dot-count" id="dot-live" role="status" aria-live="polite">' . esc_html( self::count_text( $m ) ) . '</p>';
        if ( ! $rows ) {
            return $html . '<div class="dot-empty">Ningún centro coincide. Pruebe con otro nombre o quite los filtros.</div>';
        }

        $html .= '<div class="dot-card p-0"><div class="table-responsive"><table class="table table-hover dot-table dot-matrix mb-0" id="dot-centres">';
        $html .= '<thead><tr>' . self::sort_head( $m, 'nombre', 'Centro', '' );
        foreach ( $lines as $key => $line ) {
            $html .= self::sort_head( $m, (string) $key, self::line_name( (array) $line ), ' class="dot-qty' . ( (string) $key === $picked ? ' is-on' : '' ) . '" title="' . esc_attr( (string) $line['title'] ) . '"' );
        }
        $html    .= '</tr></thead><tbody>';
        $with_cep = count( (array) $m['ceps'] ) > 1;
        foreach ( $rows as $row ) {
            $html .= self::matrix_row( (array) $row, $m, $with_cep );
        }
        $html .= '</tbody>';
        // Con búsqueda por texto no hay total: el guion lo esconde igual al escribir.
        if ( '' === $m['filters']['q'] ) {
            $html .= '<tfoot><tr><th scope="row">Total</th>';
            foreach ( array_keys( $lines ) as $key ) {
                $html .= '<td class="dot-qty' . ( (string) $key === $picked ? ' is-on' : '' ) . '">' . esc_html( number_format_i18n( (int) $m['totals'][ $key ] ) ) . '</td>';
            }
            $html .= '</tr></tfoot>';
        }
        $html .= '</table></div></div>';
        return $html . '<p class="dot-note dot-matrix-note">Cada cifra son las unidades asignadas al centro; «0» significa que ese material no se le asigna. Pulse un centro para ver su ficha, con el estado y el criterio de reparto de cada material.</p>';
    }

    /**
     * A column heading that sorts the table by that column.
     *
     * Es un enlace, para que ordene sin guion. El primer clic ordena los
     * nombres de la A a la Z y las cantidades de más a menos; el segundo lo
     * invierte.
     *
     * @param array<string, mixed> $m     Model.
     * @param string               $key   «nombre» or the key of a line.
     * @param string               $label Heading.
     * @param string               $attrs More attributes of the cell (already escaped).
     * @return string
     */
    private static function sort_head( array $m, string $key, string $label, string $attrs ): string {
        $sort = (array) $m['sort'];
        $dir  = 'nombre' === $key ? 'asc' : 'desc';
        $aria = '';
        if ( $sort['by'] === $key ) {
            $dir  = 'asc' === $sort['dir'] ? 'desc' : 'asc';
            $aria = ' aria-sort="' . ( 'asc' === $sort['dir'] ? 'ascending' : 'descending' ) . '"';
        }
        $link = self::url(
            $m,
            array(
                'orden' => $key,
                'dir'   => $dir,
            )
        );
        return '<th scope="col"' . $attrs . $aria . '><a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a></th>';
    }

    /**
     * The address of the table with its filters and order, and something changed.
     *
     * @param array<string, mixed>  $m      Model.
     * @param array<string, string> $change Arguments to set; '' removes one.
     * @return string
     */
    private static function url( array $m, array $change ): string {
        $args = array_merge( (array) $m['filters'], self::sort_args( $m ), $change );
        return add_query_arg( array_map( 'rawurlencode', array_filter( array_map( 'strval', $args ), 'strlen' ) ), (string) $m['base'] );
    }

    /**
     * The order as query arguments; nothing when it is the default one.
     *
     * @param array<string, mixed> $m Model.
     * @return array<string, string>
     */
    private static function sort_args( array $m ): array {
        $sort = (array) $m['sort'];
        if ( 'nombre' === $sort['by'] && 'asc' === $sort['dir'] ) {
            return array();
        }
        return array(
            'orden' => (string) $sort['by'],
            'dir'   => (string) $sort['dir'],
        );
    }

    /**
     * One centre of the table: its name and a cell per material.
     *
     * @param array<string, mixed> $row      Row.
     * @param array<string, mixed> $m        Model.
     * @param bool                 $with_cep Whether the scope has several CEP, so the row says its own.
     * @return string
     */
    private static function matrix_row( array $row, array $m, bool $with_cep ): string {
        $picked = (string) $m['filters']['material'];
        $meta   = $row['code'] . ' · ' . $row['municipality'] . ( $with_cep && '' !== $row['cep_name'] ? ' · ' . $row['cep_name'] : '' );
        $html   = '<tr data-dot-search="' . esc_attr( $row['code'] . ' ' . $row['name'] . ' ' . $row['municipality'] ) . '">';
        $html  .= '<th scope="row"><a class="dot-link" href="' . esc_url( add_query_arg( 'centro', $row['code'], (string) $m['base'] ) ) . '">' . esc_html( $row['name'] ) . '</a>';
        $html  .= '<span class="dot-row-meta">' . esc_html( $meta ) . '</span><span class="dot-row-sum">' . esc_html( self::row_summary( $row, $m ) ) . '</span></th>';
        foreach ( array_keys( (array) $m['lines'] ) as $key ) {
            $known    = array_key_exists( $key, (array) $row['quantities'] );
            $quantity = $known ? (int) $row['quantities'][ $key ] : 0;
            $html    .= '<td class="dot-qty' . ( (string) $key === $picked ? ' is-on' : '' ) . ( $quantity > 0 ? '' : ' is-zero' ) . '">';
            $html    .= $known ? esc_html( number_format_i18n( $quantity ) ) : '<abbr title="Sin dato en la hoja">?</abbr>';
            $html    .= '</td>';
        }
        return $html . '</tr>';
    }

    /**
     * What a row says when the quantity columns do not fit (narrow screens).
     *
     * @param array<string, mixed> $row Row.
     * @param array<string, mixed> $m   Model.
     * @return string
     */
    private static function row_summary( array $row, array $m ): string {
        $picked = (string) $m['filters']['material'];
        if ( ! $row['has_data'] ) {
            return 'Sin datos en la hoja';
        }
        if ( '' !== $picked ) {
            return self::units( (int) ( $row['quantities'][ $picked ] ?? 0 ) );
        }
        return 0 === $row['lines'] ? 'Sin material' : $row['lines'] . ' de ' . count( (array) $m['lines'] ) . ' materiales';
    }

    /**
     * The filter form: island, CEP, municipality and, last, the text.
     *
     * El buscador autocompleta con los centros de la tabla (`datalist`), que
     * ya son solo los del ámbito de quien consulta y los que dejan los filtros.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function filters( array $m ): string {
        $filters = (array) $m['filters'];
        $html    = '<form class="dot-filters" method="get" action="' . esc_url( strtok( (string) $m['base'], '?' ) ) . '" role="search" aria-label="Buscar centros">';
        $html   .= self::base_inputs( (string) $m['base'] );
        // Lo que se eligió fuera del formulario —el material y el orden— se conserva al buscar.
        foreach ( array_filter( array_merge( array( 'material' => (string) $filters['material'] ), self::sort_args( $m ) ), 'strlen' ) as $name => $value ) {
            $html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
        }
        // Encadenados y en este orden: isla, CEP, municipio y, al final, el texto. Donde
        // no hay nada que elegir —una sola opción, que cumplen todos—, sale ya elegida.
        foreach ( array(
            'isla'      => array( 'islands', 'Isla', 'Todas las islas' ),
            'cep'       => array( 'ceps', 'CEP de referencia', 'Todos los CEP' ),
            'municipio' => array( 'municipalities', 'Municipio', 'Todos los municipios' ),
        ) as $name => $select ) {
            if ( $m[ $select[0] ] ) {
                $html .= self::select( 'dot-' . $name, $name, $select[1], in_array( $name, (array) $m['fixed'], true ) ? '' : $select[2], (array) $m[ $select[0] ], (string) $filters[ $name ] );
            }
        }
        $html .= '<div class="dot-filter-q"><label class="form-label" for="dot-q">Buscar un centro</label>';
        $html .= '<input class="form-control" type="search" id="dot-q" name="q" maxlength="80" list="dot-centres-list" placeholder="Escriba el nombre o el código" value="' . esc_attr( (string) $filters['q'] ) . '" data-dot-live-filter="dot-centres" data-dot-live-status="dot-live" autocomplete="off">';
        $html .= '<datalist id="dot-centres-list">';
        foreach ( (array) $m['rows'] as $row ) {
            $html .= '<option value="' . esc_attr( $row['name'] ) . '" label="' . esc_attr( $row['code'] . ' · ' . $row['municipality'] ) . '"></option>';
        }
        $html .= '</datalist></div>';
        if ( $m['without'] > 0 || '' !== $filters['dotados'] ) {
            $html .= '<div class="dot-filter-check form-check"><input class="form-check-input" type="checkbox" id="dot-dotados" name="dotados" value="1"' . checked( '1', (string) $filters['dotados'], false ) . '> <label class="form-check-label" for="dot-dotados">Ocultar centros sin dotación (' . (int) $m['without'] . ')</label></div>';
        }
        $html .= '<button type="submit" class="btn btn-primary dot-btn">Buscar</button>';
        if ( array_filter( $filters, 'strlen' ) ) {
            $html .= '<a class="btn btn-link" href="' . esc_url( (string) $m['base'] ) . '">Quitar filtros</a>';
        }
        return $html . '</form>';
    }

    /**
     * The materials as links: each one leaves only the centres that get it.
     *
     * Son enlaces y no botones: funcionan sin guion y conservan el resto de
     * filtros en la dirección.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function chips( array $m ): string {
        $picked = (string) $m['filters']['material'];
        $html   = '<nav class="dot-chips" aria-labelledby="dot-chips-label"><span id="dot-chips-label">Ver qué centros reciben…</span>';
        $html  .= self::chip( 'Todo el material', '', self::url( $m, array( 'material' => '' ) ), '' === $picked );
        foreach ( (array) $m['lines'] as $key => $line ) {
            $html .= self::chip( self::line_name( (array) $line ), (string) $line['title'], self::url( $m, array( 'material' => (string) $key ) ), (string) $key === $picked );
        }
        return $html . '</nav>';
    }

    /**
     * One material link.
     *
     * @param string $label Text.
     * @param string $title Longer description, or ''.
     * @param string $url   Where it goes.
     * @param bool   $on    Whether it is the chosen one.
     * @return string
     */
    private static function chip( string $label, string $title, string $url, bool $on ): string {
        return '<a class="dot-chip' . ( $on ? ' is-on" aria-current="true' : '' ) . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . ' href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
    }

    /**
     * One centre: what it gets, one card per material, and apart what it does not.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function centre( array $m ): string {
        $given = array();
        $rest  = array();
        $known = false;
        foreach ( (array) $m['items'] as $item ) {
            $known = $known || null !== $item['quantity'];
            if ( (int) $item['quantity'] > 0 ) {
                $given[] = $item;
            } else {
                $rest[] = $item;
            }
        }

        $html = '';
        if ( $m['can_back'] ) {
            $html .= '<p class="dot-back"><a class="dot-link" href="' . esc_url( (string) $m['base'] ) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a la lista de centros</a></p>';
        }
        if ( ! $given ) {
            return $html . self::notice( 'info', $known ? 'Este centro no tiene material asignado en esta actuación.' : 'La hoja no tiene datos de este centro para esta actuación.' ) . self::rest( $rest );
        }

        $count = count( $given );
        $html .= '<div class="dot-card dot-lead"><p class="dot-lead-text">' . ( $m['can_back'] ? 'Este centro' : 'Su centro' ) . ' recibe <strong>' . esc_html( 1 === $count ? '1 material' : $count . ' materiales' ) . '</strong> de la actuación ' . esc_html( (string) $m['label'] ) . '.</p><p class="dot-lead-states">';
        foreach ( array_count_values( array_filter( array_column( $given, 'status' ), 'strlen' ) ) as $status => $times ) {
            $html .= self::state( (string) $status, ': ' . $times );
        }
        $html .= '</p></div><h2 class="dot-section">Material asignado</h2><ul class="dot-items">';
        foreach ( $given as $item ) {
            $html .= self::item( (array) $item );
        }
        return $html . '</ul>' . self::rest( $rest );
    }

    /**
     * One material the centre gets.
     *
     * El modelo va primero: es el nombre por el que se conoce el material.
     *
     * @param array<string, mixed> $item Line with its quantity.
     * @return string
     */
    private static function item( array $item ): string {
        $name  = self::line_name( $item );
        $html  = '<li class="dot-item"><div class="dot-item-top"><span class="dot-item-icon" aria-hidden="true"><i class="bi bi-' . esc_attr( self::device_icon( (string) $item['device'] ) ) . '"></i></span>';
        $html .= '<p class="dot-item-qty"><strong>' . esc_html( number_format_i18n( (int) $item['quantity'] ) ) . '</strong> ' . ( 1 === (int) $item['quantity'] ? 'unidad' : 'unidades' ) . '</p>';
        $html .= '' !== $item['status'] ? self::state( (string) $item['status'] ) : '';
        $html .= '</div><h3 class="dot-item-name">' . esc_html( $name ) . '</h3>';
        if ( $name !== $item['title'] ) {
            $html .= '<p class="dot-item-desc">' . esc_html( (string) $item['title'] ) . '</p>';
        }
        if ( '' !== $item['criteria'] ) {
            $html .= '<details class="dot-criteria"><summary>Criterio de reparto</summary><p>' . esc_html( (string) $item['criteria'] ) . '</p></details>';
        }
        return $html . '</li>';
    }

    /**
     * The materials of the action the centre does not get, and why.
     *
     * @param array<int, array<string, mixed>> $rest Lines with no quantity for the centre.
     * @return string
     */
    private static function rest( array $rest ): string {
        if ( ! $rest ) {
            return '';
        }
        $count = count( $rest );
        $html  = '<details class="dot-card dot-rest"><summary class="dot-card-title">' . esc_html( 1 === $count ? '1 material de la actuación no se asigna a este centro' : $count . ' materiales de la actuación no se asignan a este centro' ) . '</summary><ul>';
        foreach ( $rest as $item ) {
            $name  = self::line_name( (array) $item );
            $more  = array_filter( array( $name !== $item['title'] ? (string) $item['title'] : '', null === $item['quantity'] ? 'Sin dato en la hoja' : (string) $item['criteria'] ), 'strlen' );
            $html .= '<li><strong>' . esc_html( $name ) . '</strong>' . ( $more ? ' <span>· ' . esc_html( implode( ' — ', $more ) ) . '</span>' : '' ) . '</li>';
        }
        return $html . '</ul></details>';
    }

    /**
     * Pill of the state of a line, as the sheet words it.
     *
     * El texto dice el estado; el color y el icono solo lo acompañan.
     *
     * @param string $status State.
     * @param string $suffix Text after it, or ''.
     * @return string
     */
    private static function state( string $status, string $suffix = '' ): string {
        $looks = array(
            'entregado'       => array( 'ok', 'check2' ),
            'en distribucion' => array( 'wait', 'truck' ),
            'previsto'        => array( 'plan', 'clock' ),
        );
        $look  = $looks[ Codes::fold( $status ) ] ?? array( 'none', 'info-circle' );
        return '<span class="dot-state dot-state-' . $look[0] . '"><i class="bi bi-' . $look[1] . '" aria-hidden="true"></i> ' . esc_html( $status . $suffix ) . '</span>';
    }

    /**
     * Bootstrap Icons name for the device of a line; a box when unknown.
     *
     * @param string $device «Dispositivo» of the sheet.
     * @return string
     */
    private static function device_icon( string $device ): string {
        $device = Codes::fold( $device );
        foreach ( array(
            'robot'     => 'robot',
            'impresora' => 'printer',
            'cortadora' => 'scissors',
        ) as $needle => $icon ) {
            if ( false !== strpos( $device, $needle ) ) {
                return $icon;
            }
        }
        return 'box-seam';
    }

    /**
     * The name people know a line by: its model, else its title.
     *
     * @param array<string, mixed> $line Line.
     * @return string
     */
    private static function line_name( array $line ): string {
        return '' !== (string) $line['brand'] ? (string) $line['brand'] : (string) $line['title'];
    }

    /**
     * «N unidades» text.
     *
     * @param int $units Quantity.
     * @return string
     */
    private static function units( int $units ): string {
        return 1 === $units ? '1 unidad' : number_format_i18n( $units ) . ' unidades';
    }

    /**
     * Hidden inputs that keep the base URL's own query (e.g. ?page_id=).
     *
     * @param string $base Base URL.
     * @return string
     */
    private static function base_inputs( string $base ): string {
        $html  = '';
        $query = (string) wp_parse_url( $base, PHP_URL_QUERY );
        parse_str( $query, $args );
        foreach ( $args as $key => $value ) {
            if ( is_scalar( $value ) && ! in_array( $key, array( 'q', 'cep', 'isla', 'municipio', 'material', 'dotados', 'orden', 'dir', 'centro' ), true ) ) {
                $html .= '<input type="hidden" name="' . esc_attr( (string) $key ) . '" value="' . esc_attr( (string) $value ) . '">';
            }
        }
        return $html;
    }

    /**
     * A labelled select.
     *
     * @param string                $id      Element ID.
     * @param string                $name    Field name.
     * @param string                $label   Label.
     * @param string                $any     Label of the empty option; '' when there is nothing to choose.
     * @param array<string, string> $options Value => label.
     * @param string                $current Current value.
     * @return string
     */
    private static function select( string $id, string $name, string $label, string $any, array $options, string $current ): string {
        $html = '<div class="dot-filter-select"><label class="form-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select class="form-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
        if ( '' === $any ) {
            // Lo que sale ya elegido no se envía: va desactivado y sin valor, solo con su nombre.
            return $html . ' disabled><option>' . esc_html( (string) reset( $options ) ) . '</option></select></div>';
        }
        $html .= '><option value="">' . esc_html( $any ) . '</option>';
        foreach ( $options as $value => $text ) {
            $html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
        }
        return $html . '</select></div>';
    }

    /**
     * A notice box.
     *
     * @param string $type  info, success, warning or error.
     * @param string $text  Main text.
     * @param string $extra Extra HTML (already escaped).
     * @param string $role  ARIA role: status or alert.
     * @return string
     */
    public static function notice( string $type, string $text, string $extra = '', string $role = 'status' ): string {
        $classes = array(
            'info'    => 'info',
            'success' => 'success',
            'warning' => 'warning',
            'error'   => 'danger',
        );
        return '<div class="alert alert-' . esc_attr( $classes[ $type ] ?? 'info' ) . ' dot-alert" role="' . esc_attr( $role ) . '"><p class="mb-1 fw-semibold">' . esc_html( $text ) . '</p>' . $extra . '</div>';
    }

    /**
     * How many centres the table shows and, with a material chosen, how many units.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function count_text( array $m ): string {
        $total  = (int) $m['total'];
        $text   = 1 === $total ? '1 centro' : $total . ' centros';
        $picked = (string) $m['filters']['material'];
        if ( '' === $picked ) {
            return $text . '.';
        }
        return $text . ( 1 === $total ? ' recibe ' : ' reciben ' ) . self::line_name( (array) $m['lines'][ $picked ] ) . ' · ' . self::units( (int) $m['totals'][ $picked ] ) . ' en total.';
    }

    /**
     * Local date and time.
     *
     * @param int $timestamp Unix time.
     * @return string
     */
    public static function when( int $timestamp ): string {
        return (string) wp_date( 'd/m/Y H:i', $timestamp );
    }
}
