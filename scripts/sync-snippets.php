<?php
/**
 * Sync the versioned snippets/*.php files into the Code Snippets plugin.
 *
 * Runs under `wp eval-file` (Docker) and under Playground `runPHP`/require —
 * it must never depend on WP_CLI. Idempotent: existing snippets (matched by
 * exact name) are updated, never duplicated.
 *
 * Usage:
 *   npx wp-env run cli wp eval-file wp-content/dot-dev/scripts/sync-snippets.php
 *
 * @package Dot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/lib/snippet-sync.php';

if ( ! dot_code_snippets_is_active() ) {
    throw new RuntimeException( 'El plugin Code Snippets no está activo; no se pueden sincronizar los snippets.' );
}

$dot_snippets_dir = dirname( __DIR__ ) . '/snippets';

echo esc_html( sprintf( 'Sincronizando snippets desde %s ...', $dot_snippets_dir ) ) . "\n";

$dot_results = dot_sync_snippets_from_dir( $dot_snippets_dir );

if ( empty( $dot_results ) ) {
    throw new RuntimeException( 'No se ha encontrado ningún fichero de snippet que sincronizar.' );
}

$dot_created   = 0;
$dot_updated   = 0;
$dot_unchanged = 0;
$dot_errors    = 0;

foreach ( $dot_results as $dot_file => $dot_result ) {
    if ( 'error' === $dot_result['status'] ) {
        ++$dot_errors;
        echo esc_html( sprintf( '- %s: ERROR — %s', $dot_file, $dot_result['error'] ) ) . "\n";
        continue;
    }

    switch ( $dot_result['status'] ) {
        case 'created':
            ++$dot_created;
            $dot_action = 'creado';
            break;
        case 'updated':
            ++$dot_updated;
            $dot_action = 'actualizado';
            break;
        case 'unchanged':
            ++$dot_unchanged;
            $dot_action = $dot_result['reactivated'] ? 'sin cambios, reactivado' : 'sin cambios';
            break;
        default:
            ++$dot_errors;
            echo esc_html( sprintf( '- %s: ERROR — estado de sincronización inesperado: %s', $dot_file, $dot_result['status'] ) ) . "\n";
            continue 2;
    }

    if ( $dot_result['active'] ) {
        $dot_state = '' === $dot_result['error']
            ? 'activo'
            : sprintf( 'activo con AVISO — %s', $dot_result['error'] );
    } else {
        ++$dot_errors;
        $dot_state = sprintf( 'ERROR al activar: %s', $dot_result['error'] );
    }

    echo esc_html(
        sprintf(
            '- %1$s → «%2$s» (ID %3$d): %4$s, %5$s',
            $dot_file,
            $dot_result['name'],
            $dot_result['id'],
            $dot_action,
            $dot_state
        )
    ) . "\n";
}

echo esc_html(
    sprintf(
        'Resumen: %1$d creado(s), %2$d actualizado(s), %3$d sin cambios, %4$d error(es).',
        $dot_created,
        $dot_updated,
        $dot_unchanged,
        $dot_errors
    )
) . "\n";

if ( $dot_errors > 0 ) {
    throw new RuntimeException( 'La sincronización de snippets terminó con errores; revise el resumen anterior.' );
}
