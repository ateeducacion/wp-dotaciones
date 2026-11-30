<?php
/**
 * Load modular application classes (development includes).
 *
 * The load order lives in load-order.php, shared with build/pack-snippet.php.
 * The Code Snippets bundle inlines the same files in that same order.
 *
 * @package Dot
 */

if ( ! defined( 'DOT_SRC_DIR' ) ) {
    define( 'DOT_SRC_DIR', __DIR__ );
}

// When the Code Snippets bundle already defined the classes, skip file loads
// (require_once is path-based; the bundle is a different file and would redeclare).
if ( ! class_exists( \Dot\App::class, false ) ) {
    $dot_app_files = require __DIR__ . '/load-order.php';

    foreach ( $dot_app_files as $dot_app_file ) {
        $dot_app_path = DOT_SRC_DIR . '/' . $dot_app_file;
        if ( is_readable( $dot_app_path ) ) {
            require_once $dot_app_path;
        }
    }
}

if ( class_exists( \Dot\App::class ) ) {
    \Dot\App::boot();
}
