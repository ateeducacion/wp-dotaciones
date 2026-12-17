<?php
/**
 * Check that the bundle loaded and registered the application shortcode.
 *
 * The kit's manifest can check classes, functions, constants, post types and
 * taxonomies, but not shortcodes, and `[dot_allocations]` is the observable
 * effect of the bundle booting. This is the first script of `provision`: it
 * runs right after the snippets are synced and before anything changes local
 * data, in a request of its own, where Code Snippets has already loaded them
 * and `init` has registered the shortcode.
 *
 * Runs under `wp eval-file`; never depends on WP_CLI. Reads only.
 *
 * @package Dot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// No se toca la clase antes de saber que existe: si el bundle no cargó, un
// acceso a ella sería un fatal sin explicación.
if ( ! class_exists( '\Dot\PublicFront\Page' ) ) {
    throw new RuntimeException( 'No está cargada la clase Dot\PublicFront\Page: el bundle del aplicativo no se ha cargado.' );
}

$dot_shortcode = \Dot\PublicFront\Page::SHORTCODE;

if ( ! shortcode_exists( $dot_shortcode ) ) {
    throw new RuntimeException(
        esc_html( sprintf( 'El shortcode %s no está registrado: el bundle del aplicativo no se ha cargado, o ha dejado de registrar el shortcode.', $dot_shortcode ) )
    );
}

echo esc_html( sprintf( 'Shortcode %s registrado.', $dot_shortcode ) ) . "\n";
