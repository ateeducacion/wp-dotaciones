<?php
/**
 * Check that the bundle registered the application shortcode.
 *
 * The kit's manifest can check classes, functions, constants, post types and
 * taxonomies, but not shortcodes, and `[dot_allocations]` is the observable
 * effect of the bundle booting. This runs after the snippets have been synced,
 * in a request of its own, where Code Snippets has already loaded them and
 * `init` has registered the shortcode.
 *
 * Runs under `wp eval-file`; never depends on WP_CLI. Reads only.
 *
 * @package Dot
 */

use Dot\PublicFront\Page;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! shortcode_exists( Page::SHORTCODE ) ) {
    throw new RuntimeException(
        esc_html( sprintf( 'El shortcode %s no está registrado: el bundle del aplicativo no se ha cargado.', Page::SHORTCODE ) )
    );
}

echo esc_html( sprintf( 'Shortcode %s registrado.', Page::SHORTCODE ) ) . "\n";
