<?php
/**
 * Form handlers of the synchronisation panel.
 *
 * @package Dot
 */

namespace Dot\PublicFront;

use Dot\Access\Guard;
use Dot\Source\CsvSource;
use Dot\Sync\Synchronizer;

/**
 * Los cuatro formularios del panel: sincronizar desde la hoja (o la
 * demostración), subir un CSV, confirmar lo pendiente y descartarlo. Todos
 * van por POST a `admin-post.php`, solo para sesiones iniciadas, con su nonce
 * y la capacidad comprobada **aquí**, no en la pantalla que pinta el botón.
 * Después, POST → redirección → GET, con el resultado guardado para la
 * persona.
 */
final class SyncActions {

    public const NONCE = 'dot_sync_action';

    /**
     * Hook the handlers.
     *
     * @return void
     */
    public static function register(): void {
        foreach ( self::actions() as $action ) {
            add_action( 'admin_post_' . $action, array( self::class, 'dispatch' ) );
        }
    }

    /**
     * Form actions this class answers.
     *
     * @return string[]
     */
    public static function actions(): array {
        return array( 'dot_sync', 'dot_sync_csv', 'dot_sync_confirm', 'dot_sync_discard' );
    }

    /**
     * Handle the current request and redirect back.
     *
     * @return void
     */
    public static function dispatch(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- el nonce se comprueba en handle().
        $post  = wp_unslash( $_POST );
        $files = $_FILES;
        // phpcs:enable
        $url = self::handle( is_array( $post ) ? $post : array(), is_array( $files ) ? $files : array(), get_current_user_id() );
        wp_safe_redirect( $url );
        exit;
    }

    /**
     * Process one form and return where to go next.
     *
     * @param array<string, mixed> $post    Unslashed POST data.
     * @param array<string, mixed> $files   Uploaded files.
     * @param int                  $user_id Current user.
     * @return string Redirect URL.
     */
    public static function handle( array $post, array $files, int $user_id ): string {
        $back   = wp_validate_redirect( esc_url_raw( (string) ( $post['dot_back'] ?? '' ) ), admin_url( 'tools.php?page=' . \Dot\Admin\AdminPage::SLUG ) );
        $action = sanitize_key( (string) ( $post['action'] ?? '' ) );

        if ( ! in_array( $action, self::actions(), true ) || ! wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::NONCE ) ) {
            wp_die( esc_html( 'El enlace ha caducado. Vuelva a la página e inténtelo de nuevo.' ), '', array( 'response' => 403 ) );
        }
        if ( ! Guard::can_sync( $user_id ) ) {
            wp_die( esc_html( 'Su cuenta no puede sincronizar las dotaciones.' ), '', array( 'response' => 403 ) );
        }

        SyncPanel::put_notice( $user_id, self::run( $action, $post, $files, $user_id ) );
        return add_query_arg( 'dot_sync', '1', remove_query_arg( 'dot_sync', $back ) ) . '#dot-gestion';
    }

    /**
     * Run the requested operation.
     *
     * @param string               $action  Action.
     * @param array<string, mixed> $post    POST data.
     * @param array<string, mixed> $files   Uploaded files.
     * @param int                  $user_id Current user.
     * @return array<string, mixed> Synchronisation result.
     */
    private static function run( string $action, array $post, array $files, int $user_id ): array {
        switch ( $action ) {
            case 'dot_sync_confirm':
                return Synchronizer::confirm( sanitize_text_field( (string) ( $post['dot_token'] ?? '' ) ), $user_id );
            case 'dot_sync_discard':
                return Synchronizer::discard( $user_id );
            case 'dot_sync_csv':
                $contents = self::uploaded( $files['dot_csv'] ?? null );
                if ( is_array( $contents ) ) {
                    return $contents;
                }
                return Synchronizer::from_csv( $contents, $user_id );
            default:
                if ( 'demo' === ( $post['dot_origin'] ?? '' ) ) {
                    return Synchronizer::from_demo( $user_id );
                }
                return Synchronizer::from_google( $user_id );
        }
    }

    /**
     * Contents of the uploaded CSV, or an error result.
     *
     * @param mixed $file Entry of $_FILES.
     * @return string|array<string, mixed>
     */
    private static function uploaded( $file ) {
        $error = '';
        if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
            $error = 'No ha llegado ningún fichero. Elija el CSV descargado de la hoja.';
        } elseif ( (int) ( $file['size'] ?? 0 ) > CsvSource::MAX_BYTES ) {
            $error = 'El fichero es demasiado grande (más de 10 MB).';
        } elseif ( ! self::is_upload( (string) ( $file['tmp_name'] ?? '' ) ) ) {
            $error = 'El fichero no se ha subido correctamente.';
        } elseif ( 'csv' !== strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) ) ) {
            $error = 'El fichero tiene que ser un CSV (.csv).';
        }
        if ( '' !== $error ) {
            return array(
                'at'       => time(),
                'origin'   => 'csv',
                'result'   => 'error',
                'message'  => $error,
                'counts'   => array(),
                'warnings' => array(),
            );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero temporal de la subida, recién comprobado.
        return (string) file_get_contents( (string) $file['tmp_name'] );
    }

    /**
     * Whether a temporary path is a genuine upload of this request.
     *
     * @param string $path Temporary path.
     * @return bool
     */
    private static function is_upload( string $path ): bool {
        /**
         * Filters whether a path counts as an uploaded file (tests only).
         *
         * @param bool   $is_upload Result of is_uploaded_file().
         * @param string $path      Temporary path.
         */
        return (bool) apply_filters( 'dot_is_uploaded_file', '' !== $path && is_uploaded_file( $path ), $path );
    }
}
