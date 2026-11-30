<?php
/**
 * HTML of the synchronisation panel.
 *
 * @package Dot
 */

namespace Dot\PublicFront;

/**
 * Solo pinta lo que `SyncPanel::model()` ya decidió, escapando cada valor al
 * escribirlo. Es el mismo panel en la pestaña «Sincronización», en el modo
 * incrustado y en Herramientas → Dotaciones.
 */
final class SyncViews {

    /**
     * The synchronisation panel.
     *
     * @param array<string, mixed> $s       Panel model.
     * @param bool                 $heading Whether to print its own heading (embedded mode).
     * @return string
     */
    public static function panel( array $s, bool $heading ): string {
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
        $html   .= self::figure( $ok ? Views::when( (int) $ok['at'] ) : '—', 'última sincronización correcta' . ( $ok ? ' (' . $ok['by'] . ')' : '' ), 'clock-history', true );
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
            $html .= Views::notice( 'warning', 'La conexión directa con la hoja no está configurada.', $s['can_manage'] ? '<a class="alert-link" href="' . esc_url( (string) $s['settings_url'] ) . '">Configurar la conexión</a>' : 'Puede subir el CSV de la hoja mientras la administración del sitio la configura.' );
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
        $extra = '<p class="mb-2">Preparada por ' . esc_html( (string) $p['by'] ) . ' el ' . esc_html( Views::when( (int) $p['created_at'] ) ) . '. Traería ' . esc_html( (string) ( $p['stats']['centres'] ?? 0 ) ) . ' centros: ' . esc_html( (string) $p['added'] ) . ' nuevos, ' . esc_html( (string) $p['changed'] ) . ' con cambios y <strong>' . esc_html( (string) $p['removed_count'] ) . ' que desaparecerían</strong>.</p>';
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
        return Views::notice( 'warning', 'Hay una sincronización esperando confirmación.', $extra );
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
            $html  .= '<tr><th scope="row" data-label="Fecha">' . esc_html( Views::when( (int) $entry['at'] ) ) . '</th>';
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
        return Views::notice( $type, $prefix . $entry['result_label'] . '. ' . $entry['message'], $extra, 'error' === $type ? 'alert' : 'status' );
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
}
