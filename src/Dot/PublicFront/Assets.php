<?php
/**
 * The application stylesheet and script, inlined in the bundle.
 *
 * @package Dot
 */

namespace Dot\PublicFront;

/**
 * En producción no hay ficheros que servir: el empaquetador mete el CSS y el
 * JavaScript dentro del bundle y llama a `set_inline()`. En desarrollo y en
 * los tests se leen de `assets/`. Se registran sin URL, con
 * `wp_add_inline_style()` y `wp_add_inline_script()`, y solo en la página que
 * lleva el aplicativo.
 */
final class Assets {

    public const HANDLE = 'dot-app';

    /**
     * Asset contents inlined by the bundler, keyed by path relative to assets/.
     *
     * @var array<string, string>
     */
    private static $inline = array();

    /**
     * Receive the asset contents that `build/pack-snippet.php` inlined.
     *
     * @param array<string, string> $assets Path => contents.
     * @return void
     */
    public static function set_inline( array $assets ): void {
        self::$inline = $assets;
    }

    /**
     * Contents of an asset.
     *
     * @param string $rel Path relative to assets/.
     * @return string
     */
    public static function contents( string $rel ): string {
        if ( isset( self::$inline[ $rel ] ) ) {
            return self::$inline[ $rel ];
        }
        $path = defined( 'DOT_SRC_DIR' ) ? dirname( DOT_SRC_DIR, 2 ) . '/assets/' . $rel : '';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero del repositorio, solo en desarrollo.
        return '' !== $path && is_readable( $path ) ? (string) file_get_contents( $path ) : '';
    }

    /**
     * Enqueue the stylesheet and the script. Safe to call more than once.
     *
     * @return void
     */
    public static function enqueue(): void {
        if ( wp_style_is( self::HANDLE, 'enqueued' ) ) {
            return;
        }
        wp_register_style( self::HANDLE, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline, sin URL que cachear.
        wp_enqueue_style( self::HANDLE );
        wp_add_inline_style( self::HANDLE, self::contents( 'css/dot-app.css' ) );

        wp_register_script( self::HANDLE, false, array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- inline, sin URL que cachear.
        wp_enqueue_script( self::HANDLE );
        wp_add_inline_script( self::HANDLE, self::contents( 'js/dot-app.js' ) );
    }
}
