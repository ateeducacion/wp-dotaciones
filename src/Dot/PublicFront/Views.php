<?php
/**
 * HTML of the screens: consultation, synchronisation and help.
 *
 * @package Dot
 */

namespace Dot\PublicFront;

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
        $html  = '<div class="dot-app dot-embedded" id="dot-app">';
        $html .= '<header class="dot-embedded-head"><h2 class="dot-h1">Consulta de dotaciones — ' . esc_html( (string) $m['label'] ) . '</h2>';
        $html .= '<p class="dot-sub">' . ( $m['synced_at'] ? 'Datos actualizados el ' . esc_html( self::when( (int) $m['synced_at'] ) ) : 'Todavía no hay datos sincronizados' ) . '.</p></header>';
        $html .= self::consultation( $m );
        if ( isset( $m['sync'] ) ) {
            $html .= self::sync_panel( (array) $m['sync'], true );
        }
        return $html . '</div>';
    }

    /**
     * The consultation tab: a notice, the list or one centre.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    public static function consultation( array $m ): string {
        $html = '';
        foreach ( (array) $m['notices'] as $notice ) {
            $html .= self::notice( (string) $notice['type'], (string) $notice['text'] );
        }
        switch ( $m['state'] ) {
            case 'login':
                return $html . self::notice( 'info', (string) $m['message'], '<a class="btn btn-primary dot-btn mt-2" href="' . esc_url( (string) $m['login_url'] ) . '">Iniciar sesión</a>' );
            case 'centre':
                return $html . self::centre( $m );
            case 'list':
                return $html . self::centre_list( $m );
            default:
                return $html . '<div class="dot-empty"><i class="bi bi-info-circle" aria-hidden="true"></i> ' . esc_html( (string) $m['message'] ) . '</div>';
        }
    }

    /**
     * Figures, filters, table and pagination.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function centre_list( array $m ): string {
        $html  = '<div class="dot-figures">';
        $html .= self::figure( (string) $m['scope_size'], 'centros en su ámbito', 'building' );
        $html .= self::figure( (string) $m['allocated'], 'con material asignado', 'box-seam' );
        $html .= self::figure( (string) count( (array) $m['lines'] ), 'tipos de material en la actuación', 'cpu' );
        $html .= '</div>';
        $html .= self::filters( $m );

        $rows = (array) $m['rows'];
        if ( ! $rows ) {
            return $html . '<div class="dot-empty">Ningún centro coincide con la búsqueda. Pruebe con otro nombre, otro código o quite los filtros.</div>';
        }

        $html .= '<p class="visually-hidden" id="dot-live" role="status" aria-live="polite"></p>';
        $html .= '<div class="dot-card p-0"><div class="table-responsive"><table class="table table-hover dot-table dot-table--stack mb-0" id="dot-centres">';
        $html .= '<caption class="px-3">' . esc_html( self::count_text( (int) $m['total'] ) ) . ( $m['pages'] > 1 ? esc_html( ' Página ' . $m['page'] . ' de ' . $m['pages'] . '.' ) : '' ) . '</caption>';
        $html .= '<thead><tr><th scope="col">Centro</th><th scope="col">Código</th><th scope="col">Municipio</th><th scope="col">Isla</th><th scope="col">CEP</th><th scope="col">Material</th></tr></thead><tbody>';
        foreach ( $rows as $row ) {
            $url   = add_query_arg( 'centro', $row['code'], (string) $m['base'] );
            $html .= '<tr data-dot-search="' . esc_attr( $row['code'] . ' ' . $row['name'] . ' ' . $row['municipality'] ) . '">';
            $html .= '<th scope="row" data-label="Centro"><a class="dot-link" href="' . esc_url( $url ) . '">' . esc_html( $row['name'] ) . '</a></th>';
            $html .= '<td data-label="Código" class="font-monospace">' . esc_html( $row['code'] ) . '</td>';
            $html .= '<td data-label="Municipio">' . esc_html( $row['municipality'] ) . '</td>';
            $html .= '<td data-label="Isla">' . esc_html( $row['island'] ) . '</td>';
            $html .= '<td data-label="CEP">' . esc_html( '' !== $row['cep_name'] ? $row['cep_name'] : '—' ) . '</td>';
            $html .= '<td data-label="Material">' . self::row_badge( $row ) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div></div>';
        return $html . self::pagination( $m );
    }

    /**
     * The filter form, only with the filters that make sense for this scope.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function filters( array $m ): string {
        $filters = (array) $m['filters'];
        $html    = '<form class="dot-filters" method="get" action="' . esc_url( strtok( (string) $m['base'], '?' ) ) . '" role="search" aria-label="Buscar centros">';
        $html   .= self::base_inputs( (string) $m['base'] );
        $html   .= '<div class="dot-filter-q"><label class="visually-hidden" for="dot-q">Buscar por nombre, código o municipio</label>';
        $html   .= '<div class="input-group"><span class="input-group-text" aria-hidden="true"><i class="bi bi-search"></i></span>';
        $html   .= '<input class="form-control" type="search" id="dot-q" name="q" maxlength="80" placeholder="Buscar por nombre, código o municipio" value="' . esc_attr( (string) $filters['q'] ) . '" data-dot-live-filter="dot-centres" data-dot-live-status="dot-live" autocomplete="off"></div></div>';
        if ( count( (array) $m['ceps'] ) > 1 ) {
            $html .= self::select( 'dot-cep', 'cep', 'CEP de referencia', 'Todos los CEP de su ámbito', (array) $m['ceps'], (string) $filters['cep'] );
        }
        if ( count( (array) $m['islands'] ) > 1 ) {
            $html .= self::select( 'dot-isla', 'isla', 'Isla', 'Todas las islas', (array) $m['islands'], (string) $filters['isla'] );
        }
        $html .= '<button type="submit" class="btn btn-primary dot-btn">Buscar</button>';
        if ( '' !== $filters['q'] || '' !== $filters['cep'] || '' !== $filters['isla'] ) {
            $html .= '<a class="btn btn-link" href="' . esc_url( (string) $m['base'] ) . '">Quitar filtros</a>';
        }
        return $html . '</form>';
    }

    /**
     * One centre: facts and its allocation lines.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function centre( array $m ): string {
        $items = (array) $m['items'];
        $html  = '';
        if ( $m['can_back'] ) {
            $html .= '<p class="dot-back"><a class="dot-link" href="' . esc_url( (string) $m['base'] ) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a la lista de centros</a></p>';
        }
        $html .= self::centre_card( (array) $m['centre'], (string) $m['label'] );
        $html .= self::centre_summary( $items );
        $html .= '<div class="dot-card p-0"><h2 class="dot-card-title px-3 pt-3">Material de la actuación</h2><div class="table-responsive"><table class="table dot-table dot-table--stack mb-0">';
        $html .= '<caption class="px-3">Cantidad asignada al centro de cada material. «0» significa que no se le asigna; «Sin dato», que la hoja no lo indica.</caption>';
        $html .= '<thead><tr><th scope="col">Material</th><th scope="col">Modelo</th><th scope="col">Lote</th><th scope="col">Estado</th><th scope="col" class="text-end">Cantidad</th></tr></thead><tbody>';
        foreach ( $items as $item ) {
            $html .= self::item_row( (array) $item );
        }
        return $html . '</tbody></table></div></div>';
    }

    /**
     * The facts of a centre.
     *
     * @param array<string, mixed> $centre Centre.
     * @param string               $label  Name of the action.
     * @return string
     */
    private static function centre_card( array $centre, string $label ): string {
        $cep   = '' !== $centre['cep_name'] ? $centre['cep_name'] : $centre['cep'];
        $html  = '<div class="dot-card"><h2 class="dot-card-title" id="dot-centre-title"><i class="bi bi-building" aria-hidden="true"></i> Datos del centro</h2>';
        $html .= '<dl class="dot-facts">';
        $html .= self::fact( 'Centro', $centre['name'] );
        $html .= self::fact( 'Código de centro', $centre['code'] );
        $html .= self::fact( 'Etapa', $centre['stage'] );
        $html .= self::fact( 'Municipio', $centre['municipality'] );
        $html .= self::fact( 'Isla', $centre['island'] );
        $html .= self::fact( 'CEP de referencia', '' !== $cep ? $cep : 'Sin CEP asignado' );
        $html .= self::fact( 'Actuación', $label );
        return $html . '</dl></div>';
    }

    /**
     * Figures of a centre and the notice when it has nothing.
     *
     * @param array<int, array<string, mixed>> $items Allocation lines.
     * @return string
     */
    private static function centre_summary( array $items ): string {
        $known = array_filter(
            array_column( $items, 'quantity' ),
            static function ( $quantity ) {
                return null !== $quantity;
            }
        );
        $with  = count( array_filter( $known ) );

        $html  = '<div class="dot-figures">';
        $html .= self::figure( (string) $with, 1 === $with ? 'tipo de material asignado' : 'tipos de material asignados', 'box-seam' );
        $html .= self::figure( (string) count( $items ), 'tipos de material en la actuación', 'cpu' );
        $html .= '</div>';
        if ( array() === $known ) {
            return $html . self::notice( 'info', 'La hoja no tiene datos de este centro para esta actuación.' );
        }
        return 0 === $with ? $html . self::notice( 'info', 'Este centro no tiene material asignado en esta actuación.' ) : $html;
    }

    /**
     * One allocation line of a centre.
     *
     * @param array<string, mixed> $item Line with its quantity.
     * @return string
     */
    private static function item_row( array $item ): string {
        $quantity = $item['quantity'];
        $html     = '<tr' . ( empty( $quantity ) ? ' class="dot-row--zero"' : '' ) . '>';
        $html    .= '<th scope="row" data-label="Material">' . esc_html( $item['title'] );
        if ( '' !== $item['criteria'] ) {
            $html .= '<details class="dot-criteria"><summary>Criterio de reparto</summary><p>' . esc_html( $item['criteria'] ) . '</p></details>';
        }
        $html .= '</th>';
        foreach ( array(
            'brand'  => 'Modelo',
            'lot'    => 'Lote',
            'status' => 'Estado',
        ) as $field => $label ) {
            $value = '' !== $item[ $field ] ? $item[ $field ] : '—';
            $html .= '<td data-label="' . esc_attr( $label ) . '">' . ( 'status' === $field && '—' !== $value ? '<span class="dot-state dot-state-plan">' . esc_html( $value ) . '</span>' : esc_html( $value ) ) . '</td>';
        }
        $html .= '<td data-label="Cantidad" class="text-end dot-num">';
        $html .= null === $quantity ? '<span class="dot-state dot-state-none">Sin dato</span>' : '<strong>' . esc_html( number_format_i18n( (int) $quantity ) ) . '</strong>';
        return $html . '</td></tr>';
    }

    /**
     * The synchronisation panel.
     *
     * @param array<string, mixed> $s       Panel model.
     * @param bool                 $heading Whether to print its own heading (embedded mode).
     * @return string
     */
    public static function sync_panel( array $s, bool $heading ): string {
        $html = '<section class="dot-manage" id="dot-gestion" aria-labelledby="dot-manage-title">';
        if ( $heading ) {
            $html .= '<h2 class="dot-section" id="dot-manage-title">Sincronización de las dotaciones</h2>';
        } else {
            $html .= '<h2 id="dot-manage-title" class="visually-hidden">Sincronización de las dotaciones</h2>';
        }
        if ( $s['notice'] ) {
            $html .= self::result_notice( (array) $s['notice'], 'Resultado: ' );
        }
        $html .= self::sync_status( $s );
        if ( $s['pending'] ) {
            $html .= self::pending( $s );
        }
        $html .= self::sync_forms( $s );
        $html .= self::history( (array) $s['history'] );
        return $html . '</section>';
    }

    /**
     * Last success, published figures and the last failed attempt.
     *
     * @param array<string, mixed> $s Panel model.
     * @return string
     */
    private static function sync_status( array $s ): string {
        $ok      = $s['last_success'];
        $attempt = $s['last_attempt'];
        $html    = '<div class="dot-figures">';
        $html   .= self::figure( $ok ? self::when( (int) $ok['at'] ) : '—', 'última sincronización correcta' . ( $ok ? ' (' . $ok['by'] . ')' : '' ), 'clock-history', true );
        $html   .= self::figure( (string) ( $s['published']['centres'] ?? 0 ), 'centros publicados', 'building' );
        $html   .= self::figure( (string) ( $s['published']['records'] ?? 0 ), 'cantidades publicadas', 'list-ol' );
        $html   .= self::figure( $attempt ? (string) $attempt['result_label'] : '—', 'resultado del último intento', 'activity', true );
        $html   .= '</div>';
        $failed  = $attempt && 'success' !== SyncPanel::result_type( (string) $attempt['result'] );
        return $failed && ! $s['notice'] ? $html . self::result_notice( (array) $attempt, 'Último intento: ' ) : $html;
    }

    /**
     * The buttons to synchronise and the CSV upload form.
     *
     * @param array<string, mixed> $s Panel model.
     * @return string
     */
    private static function sync_forms( array $s ): string {
        $html  = '<div class="row g-3"><div class="col-lg-6"><div class="dot-card h-100"><h2 class="dot-card-title"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Sincronizar</h2>';
        $html .= '<p class="dot-note">Aquí no se cambia nada de la hoja. Al sincronizar se lee, se comprueba y, si todo está bien, sustituye a los datos publicados. Si algo falla, siguen publicados los anteriores.</p>';
        if ( $s['google_ready'] ) {
            $html .= self::action_form( $s, 'dot_sync', '<input type="hidden" name="dot_origin" value="google">', 'Sincronizar dotaciones', 'Sincronizando…' );
        } else {
            $html .= self::notice( 'warning', 'La conexión directa con la hoja no está configurada.', $s['can_manage'] ? '<a class="alert-link" href="' . esc_url( (string) $s['settings_url'] ) . '">Configurar la conexión</a>' : 'Puede subir el CSV de la hoja mientras la administración del sitio la configura.' );
        }
        if ( $s['demo'] ) {
            $html .= self::action_form( $s, 'dot_sync', '<input type="hidden" name="dot_origin" value="demo">', 'Sincronizar datos de demostración', 'Sincronizando…', 'btn-outline-primary' );
        }
        $html .= '</div></div><div class="col-lg-6"><div class="dot-card h-100"><h2 class="dot-card-title"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Subir un CSV de la hoja</h2>';
        $html .= '<p class="dot-note">Si la conexión no funciona: abra la pestaña de las dotaciones en la hoja, elija «Archivo → Descargar → Valores separados por comas (.csv)» y súbalo aquí. Pasa por las mismas comprobaciones.</p>';
        $html .= '<form method="post" action="' . esc_url( (string) $s['action_url'] ) . '" enctype="multipart/form-data" class="dot-upload" data-dot-busy="Importando…">';
        $html .= self::hidden( $s, 'dot_sync_csv' );
        $html .= '<label class="form-label" for="dot-csv">Fichero CSV</label><input class="form-control mb-3" type="file" id="dot-csv" name="dot_csv" accept=".csv,text/csv" required>';
        $html .= '<button type="submit" class="btn btn-outline-primary dot-btn">Importar CSV</button></form>';
        return $html . '</div></div></div>';
    }

    /**
     * The box of a pending synchronisation.
     *
     * @param array<string, mixed> $s Panel model.
     * @return string
     */
    private static function pending( array $s ): string {
        $p     = (array) $s['pending'];
        $extra = '<p class="mb-2">Preparada por ' . esc_html( (string) $p['by'] ) . ' el ' . esc_html( self::when( (int) $p['created_at'] ) ) . '. Traería ' . esc_html( (string) ( $p['stats']['centres'] ?? 0 ) ) . ' centros: ' . esc_html( (string) $p['added'] ) . ' nuevos, ' . esc_html( (string) $p['changed'] ) . ' con cambios y <strong>' . esc_html( (string) $p['removed_count'] ) . ' que desaparecerían</strong>.</p>';
        if ( $p['removed_lines'] ) {
            $extra .= '<p class="mb-2">Desaparecerían las líneas: <strong>' . esc_html( implode( ', ', (array) $p['removed_lines'] ) ) . '</strong>.</p>';
        }
        if ( $p['removed'] ) {
            $extra .= '<details class="mb-2"><summary>Centros que desaparecerían' . ( $p['removed_count'] > count( $p['removed'] ) ? ' (los 20 primeros)' : '' ) . '</summary><ul class="mb-0">';
            foreach ( (array) $p['removed'] as $centre ) {
                $extra .= '<li>' . esc_html( $centre['code'] . ( '' !== $centre['name'] ? ' — ' . $centre['name'] : '' ) ) . '</li>';
            }
            $extra .= '</ul></details>';
        }
        $extra .= '<div class="d-flex flex-wrap gap-2">';
        $extra .= self::action_form( $s, 'dot_sync_confirm', '<input type="hidden" name="dot_token" value="' . esc_attr( (string) $p['token'] ) . '">', 'Confirmar y publicar', 'Publicando…', '', '¿Publicar estos datos? Los centros que desaparecen dejarán de verse.' );
        $extra .= self::action_form( $s, 'dot_sync_discard', '', 'Descartar', 'Descartando…', 'btn-outline-danger' );
        $extra .= '</div>';
        return self::notice( 'warning', 'Hay una sincronización esperando confirmación.', $extra );
    }

    /**
     * The last synchronisations.
     *
     * @param array<int, array<string, mixed>> $history Entries.
     * @return string
     */
    private static function history( array $history ): string {
        if ( ! $history ) {
            return '';
        }
        $labels = array(
            'centres' => 'Centros',
            'added'   => 'Añadidos',
            'changed' => 'Con cambios',
            'removed' => 'Eliminados',
        );
        $html   = '<details class="dot-card mt-3"><summary class="dot-card-title">Historial de sincronizaciones</summary><div class="table-responsive mt-3"><table class="table table-sm dot-table dot-table--stack mb-0">';
        $html  .= '<caption>Las ' . count( $history ) . ' últimas, de la más reciente a la más antigua.</caption>';
        $html  .= '<thead><tr><th scope="col">Fecha</th><th scope="col">Persona</th><th scope="col">Origen</th><th scope="col">Resultado</th>';
        foreach ( $labels as $label ) {
            $html .= '<th scope="col" class="text-end">' . esc_html( $label ) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ( $history as $entry ) {
            $counts = (array) $entry['counts'];
            $html  .= '<tr><th scope="row" data-label="Fecha">' . esc_html( self::when( (int) $entry['at'] ) ) . '</th>';
            $html  .= '<td data-label="Persona">' . esc_html( (string) $entry['by'] ) . '</td>';
            $html  .= '<td data-label="Origen">' . esc_html( (string) $entry['origin_label'] ) . '</td>';
            $html  .= '<td data-label="Resultado">' . self::result_badge( (array) $entry ) . '</td>';
            foreach ( $labels as $key => $label ) {
                $html .= '<td class="text-end dot-num" data-label="' . esc_attr( $label ) . '">' . esc_html( isset( $counts[ $key ] ) ? (string) $counts[ $key ] : '—' ) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div></details>';
    }

    /**
     * The help tab.
     *
     * @param string $scope What the user sees, in words.
     * @param string $label Name of the action.
     * @return string
     */
    public static function help( string $scope, string $label ): string {
        $html  = '<div class="dot-card"><h2 class="dot-card-title"><i class="bi bi-person-check" aria-hidden="true"></i> Qué ve usted</h2><p class="mb-0">' . esc_html( $scope ) . '</p></div>';
        $html .= '<div class="dot-card"><h2 class="dot-card-title"><i class="bi bi-info-circle" aria-hidden="true"></i> Qué es esta consulta</h2>';
        $html .= '<p>Muestra el material asignado a cada centro en la actuación ' . esc_html( $label ) . '. Los datos proceden de la hoja de cálculo del programa: aquí solo se consultan, no se pueden cambiar. Se actualizan cuando el equipo responsable los sincroniza; la fecha de la última actualización sale bajo el título.</p>';
        $html .= '<ul class="mb-0">';
        $html .= '<li><strong>Equipos directivos</strong>: ven directamente la ficha de su centro.</li>';
        $html .= '<li><strong>Mentorías y asesorías de CEP</strong>: ven los centros de su CEP de referencia.</li>';
        $html .= '<li><strong>Responsables del programa</strong>: ven todos los centros y sincronizan los datos.</li>';
        $html .= '</ul></div>';
        $html .= '<div class="dot-card"><h2 class="dot-card-title"><i class="bi bi-table" aria-hidden="true"></i> Cómo leer la ficha de un centro</h2><dl class="dot-facts">';
        $html .= self::fact( 'Cantidad', 'Unidades asignadas al centro de ese material.' );
        $html .= self::fact( '0', 'Ese material no se asigna al centro.' );
        $html .= self::fact( 'Sin dato', 'La hoja no indica nada para ese centro.' );
        $html .= self::fact( 'Estado', 'Situación de la línea en la hoja (por ejemplo, «Previsto»).' );
        $html .= self::fact( 'Lote', 'Lote del expediente al que pertenece el material.' );
        $html .= self::fact( 'Criterio de reparto', 'Cómo se decidió la cantidad de cada tipo de centro.' );
        $html .= '</dl></div>';
        $html .= '<div class="dot-card"><h2 class="dot-card-title"><i class="bi bi-question-circle" aria-hidden="true"></i> Si algo no cuadra</h2><p class="mb-0">Si no ve su centro, o ve centros que no le corresponden, o una cantidad no coincide con lo que sabe, contacte con quien coordina el programa: los datos se corrigen en la hoja, y su perfil o su CEP de referencia los asigna la administración del sitio.</p></div>';
        return $html;
    }

    /**
     * A notice for a synchronisation result, with its warnings.
     *
     * @param array<string, mixed> $entry  Result entry.
     * @param string               $prefix Text before the result label.
     * @return string
     */
    private static function result_notice( array $entry, string $prefix ): string {
        $extra    = '';
        $counts   = (array) ( $entry['counts'] ?? array() );
        $warnings = (array) ( $entry['warnings'] ?? array() );
        if ( isset( $counts['centres'] ) ) {
            $extra .= '<p class="mb-1">' . esc_html( $counts['centres'] . ' centros y ' . ( $counts['lines'] ?? 0 ) . ' líneas leídas' . ( isset( $counts['added'] ) ? '; ' . $counts['added'] . ' añadidos, ' . $counts['changed'] . ' con cambios, ' . $counts['removed'] . ' eliminados' : '' ) . '.' ) . '</p>';
        }
        if ( $warnings ) {
            $extra .= '<details><summary>' . esc_html( count( $warnings ) . ' aviso(s)' ) . '</summary><ul class="mb-0">';
            foreach ( $warnings as $warning ) {
                $extra .= '<li>' . esc_html( (string) $warning ) . '</li>';
            }
            $extra .= '</ul></details>';
        }
        $type = SyncPanel::result_type( (string) $entry['result'] );
        return self::notice( $type, $prefix . $entry['result_label'] . '. ' . $entry['message'], $extra, 'error' === $type ? 'alert' : 'status' );
    }

    /**
     * Pill of a synchronisation result.
     *
     * @param array<string, mixed> $entry Result entry.
     * @return string
     */
    private static function result_badge( array $entry ): string {
        $classes = array(
            'success' => 'dot-state-ok',
            'warning' => 'dot-state-wait',
            'error'   => 'dot-state-bad',
        );
        $class   = $classes[ SyncPanel::result_type( (string) $entry['result'] ) ] ?? 'dot-state-none';
        return '<span class="dot-state ' . esc_attr( $class ) . '">' . esc_html( (string) $entry['result_label'] ) . '</span>';
    }

    /**
     * A POST form with one button.
     *
     * @param array<string, mixed> $s        Panel model.
     * @param string               $action   Form action.
     * @param string               $fields   Extra hidden fields (already escaped).
     * @param string               $label    Button label.
     * @param string               $busy     Busy label.
     * @param string               $modifier Bootstrap button class; primary by default.
     * @param string               $confirm  Confirmation question, or ''.
     * @return string
     */
    private static function action_form( array $s, string $action, string $fields, string $label, string $busy, string $modifier = '', string $confirm = '' ): string {
        $html  = '<form class="d-inline-block me-2 mb-2" method="post" action="' . esc_url( (string) $s['action_url'] ) . '" data-dot-busy="' . esc_attr( $busy ) . '"' . ( '' !== $confirm ? ' data-dot-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
        $html .= self::hidden( $s, $action ) . $fields;
        $html .= '<button type="submit" class="btn ' . esc_attr( '' !== $modifier ? $modifier : 'btn-primary' ) . ' dot-btn">' . esc_html( $label ) . '</button>';
        return $html . '</form>';
    }

    /**
     * Action, nonce and return fields.
     *
     * @param array<string, mixed> $s      Panel model.
     * @param string               $action Form action.
     * @return string
     */
    private static function hidden( array $s, string $action ): string {
        return '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">'
            . wp_nonce_field( SyncActions::NONCE, '_wpnonce', false, false )
            . '<input type="hidden" name="dot_back" value="' . esc_attr( remove_query_arg( 'dot_sync', (string) $s['back'] ) ) . '">';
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
            if ( is_scalar( $value ) && ! in_array( $key, array( 'q', 'cep', 'isla', 'pagina', 'centro' ), true ) ) {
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
     * @param string                $any     Label of the empty option.
     * @param array<string, string> $options Value => label.
     * @param string                $current Current value.
     * @return string
     */
    private static function select( string $id, string $name, string $label, string $any, array $options, string $current ): string {
        $html  = '<div class="dot-filter-select"><label class="visually-hidden" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select class="form-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
        $html .= '<option value="">' . esc_html( $any ) . '</option>';
        foreach ( $options as $value => $text ) {
            $html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
        }
        return $html . '</select></div>';
    }

    /**
     * Page links.
     *
     * @param array<string, mixed> $m Model.
     * @return string
     */
    private static function pagination( array $m ): string {
        if ( $m['pages'] <= 1 ) {
            return '';
        }
        $args = array_filter( (array) $m['filters'], 'strlen' );
        $html = '<nav class="mt-3" aria-label="Páginas de la lista de centros"><ul class="pagination flex-wrap">';
        for ( $i = 1; $i <= $m['pages']; $i++ ) {
            if ( $i === $m['page'] ) {
                $html .= '<li class="page-item active"><span class="page-link" aria-current="page">' . esc_html( (string) $i ) . '</span></li>';
                continue;
            }
            $url   = add_query_arg( array_merge( $args, array( 'pagina' => $i ) ), (string) $m['base'] );
            $html .= '<li class="page-item"><a class="page-link" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( 'Página ' . $i ) . '">' . esc_html( (string) $i ) . '</a></li>';
        }
        return $html . '</ul></nav>';
    }

    /**
     * Pill for the allocation state of a row.
     *
     * @param array<string, mixed> $row Row.
     * @return string
     */
    private static function row_badge( array $row ): string {
        if ( ! $row['has_data'] ) {
            return '<span class="dot-state dot-state-none">Sin datos</span>';
        }
        if ( 0 === $row['lines'] ) {
            return '<span class="dot-state dot-state-wait">Sin material</span>';
        }
        return '<span class="dot-state dot-state-ok">' . esc_html( 1 === $row['lines'] ? '1 tipo de material' : $row['lines'] . ' tipos de material' ) . '</span>';
    }

    /**
     * One figure.
     *
     * @param string $value Value.
     * @param string $label Label.
     * @param string $icon  Bootstrap Icons name.
     * @param bool   $small Whether the value is text rather than a number.
     * @return string
     */
    private static function figure( string $value, string $label, string $icon, bool $small = false ): string {
        return '<div class="dot-figure"><i class="bi bi-' . esc_attr( $icon ) . '" aria-hidden="true"></i><strong' . ( $small ? ' class="is-text"' : '' ) . '>' . esc_html( $value ) . '</strong> <span>' . esc_html( $label ) . '</span></div>';
    }

    /**
     * One fact of a card, skipped when empty.
     *
     * @param string $term  Term.
     * @param string $value Value.
     * @return string
     */
    private static function fact( string $term, string $value ): string {
        return '' === $value ? '' : '<div><dt>' . esc_html( $term ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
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
     * «N centros» text.
     *
     * @param int $total Count.
     * @return string
     */
    private static function count_text( int $total ): string {
        return 1 === $total ? '1 centro.' : $total . ' centros.';
    }

    /**
     * Local date and time.
     *
     * @param int $timestamp Unix time.
     * @return string
     */
    private static function when( int $timestamp ): string {
        return (string) wp_date( 'd/m/Y H:i', $timestamp );
    }
}
