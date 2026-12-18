<?php
/**
 * Read-only REST export of the application data, taken before each deployment.
 *
 * @package Dot
 */

namespace Dot\Admin;

use Dot\Sync\Settings;

/**
 * `GET /wp-json/dot/v1/backup`: las opciones `dot_` del sitio y las opciones de
 * usuario `dot_` de este sitio, en un JSON, para que `npm run backup` guarde
 * una copia de los datos antes de cada despliegue. El aplicativo no tiene
 * tipos de contenido ni tablas propias (ADR-0007): todo lo suyo está ahí. Solo
 * lee, y solo para quien administra el sitio.
 */
final class Backup {

    public const ROUTE_NAMESPACE = 'dot/v1';

    /**
     * Register the route on rest_api_init.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'rest_api_init', array( self::class, 'routes' ) );
    }

    /**
     * Declare the route.
     *
     * @return void
     */
    public static function routes(): void {
        register_rest_route(
            self::ROUTE_NAMESPACE,
            '/backup',
            array(
                'methods'             => 'GET',
                'callback'            => array( self::class, 'export' ),
                'permission_callback' => static function () {
                    return current_user_can( 'manage_options' );
                },
            )
        );
    }

    /**
     * Every option and user option of the application, raw.
     *
     * @return \WP_REST_Response
     */
    public static function export(): \WP_REST_Response {
        global $wpdb;

        $options = array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off export: every dot_ option, autoloaded or not.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM ' . $wpdb->options . ' WHERE option_name LIKE %s ORDER BY option_name', $wpdb->esc_like( 'dot_' ) . '%' ) );
        foreach ( $rows as $row ) {
            // El candado de la sincronización no es un dato: caduca solo.
            if ( 'dot_sync_lock' !== $row->option_name ) {
                $options[ $row->option_name ] = maybe_unserialize( $row->option_value );
            }
        }
        // La clave privada de la cuenta de servicio no sale del sitio: tras
        // restaurar, la administración la vuelve a pegar.
        if ( ! empty( $options[ Settings::OPTION ]['credentials'] ) ) {
            $options[ Settings::OPTION ]['credentials'] = 'omitida';
        }

        // update_user_option() guarda con el prefijo de este sitio: en un
        // multisitio, cada subsitio tiene las suyas.
        $user_options = array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off export across all users.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_key, meta_value FROM ' . $wpdb->usermeta . ' WHERE meta_key LIKE %s ORDER BY user_id, meta_key', $wpdb->esc_like( $wpdb->get_blog_prefix() . 'dot_' ) . '%' ) );
        foreach ( $rows as $row ) {
            $user_options[] = array(
                'user_id' => (int) $row->user_id,
                'key'     => $row->meta_key,
                'value'   => maybe_unserialize( $row->meta_value ),
            );
        }

        return new \WP_REST_Response(
            array(
                'version'      => \defined( 'DOT_VERSION' ) ? DOT_VERSION : 'dev',
                'generated'    => gmdate( 'c' ),
                'site'         => home_url( '/' ),
                'options'      => $options,
                'user_options' => $user_options,
            )
        );
    }
}
