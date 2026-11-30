<?php
/**
 * Idempotent role registration for local provision (wp eval-file).
 *
 * Relies on the roles snippet functions after Code Snippets has activated
 * them, or loads the versioned file directly if functions are missing.
 *
 * @package Dot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$dot_snippet = dirname( __DIR__ ) . '/snippets/roles-and-profiles.php';
if ( ! function_exists( 'dot_register_roles' ) && is_readable( $dot_snippet ) ) {
    require_once $dot_snippet;
}

if ( ! function_exists( 'dot_register_roles' ) ) {
    throw new RuntimeException( 'No está disponible dot_register_roles().' );
}

dot_register_roles();

// Las capacidades propias las reparte el aplicativo en
// `init` prioridad 11. En la primera provisión los roles todavía no existían
// cuando pasó ese `init`, así que se vuelve a llamar aquí: es idempotente y
// aditiva, y así los roles salen completos en la misma ejecución.
if ( class_exists( '\\Dot\\Access\\Capabilities' ) ) {
    \Dot\Access\Capabilities::grant_caps_to_roles();
} else {
    echo "AVISO: el bundle del aplicativo no está cargado; los roles quedan sin las capacidades del aplicativo.\n";
}

$dot_slugs = function_exists( 'dot_role_slugs' ) ? dot_role_slugs() : array();
echo esc_html( 'Roles DOT asegurados: ' . implode( ', ', $dot_slugs ) ) . "\n";
foreach ( $dot_slugs as $dot_slug ) {
    $dot_role = get_role( $dot_slug );
    if ( ! $dot_role ) {
        throw new RuntimeException( esc_html( 'No se pudo crear el rol ' . $dot_slug . '.' ) );
    }
    // translators: 1: role slug, 2: capability count.
    echo esc_html( sprintf( '- %s: OK (%d caps)', $dot_slug, count( $dot_role->capabilities ) ) ) . "\n";
}
