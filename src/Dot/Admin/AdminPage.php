<?php
/**
 * Tools → Dotaciones: data source settings and synchronisation.
 *
 * @package Dot
 */

namespace Dot\Admin;

use Dot\Access\Capabilities;
use Dot\Access\Guard;
use Dot\PublicFront\Assets;
use Dot\PublicFront\SyncPanel;
use Dot\PublicFront\Views;
use Dot\Sync\Settings;

/**
 * La pantalla del escritorio (ADR-0006). La ve quien puede sincronizar, y
 * tiene lo mismo que el panel de la página pública. Debajo, solo para la
 * administración, los ajustes de la fuente: la hoja, la pestaña, el programa
 * y la credencial de la cuenta de servicio, que se escribe y no se vuelve a
 * enseñar.
 */
final class AdminPage {

    public const SLUG  = 'dot-dotaciones';
    public const NONCE = 'dot_save_settings';

    /**
     * Hook the screen and the settings handler.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ) );
        add_action( 'admin_post_' . self::NONCE, array( self::class, 'save' ) );
    }

    /**
     * Add the screen under Tools.
     *
     * @return void
     */
    public static function menu(): void {
        $hook = add_management_page( 'Dotaciones', 'Dotaciones', Capabilities::SYNC, self::SLUG, array( self::class, 'render' ) );
        if ( $hook ) {
            add_action( 'load-' . $hook, array( Assets::class, 'enqueue' ) );
        }
        // Quien administra sin tener `dot_sync` en su rol también entra.
        if ( ! current_user_can( Capabilities::SYNC ) && current_user_can( Capabilities::MANAGE ) ) {
            add_management_page( 'Dotaciones', 'Dotaciones', Capabilities::MANAGE, self::SLUG, array( self::class, 'render' ) );
        }
    }

    /**
     * Print the screen.
     *
     * @return void
     */
    public static function render(): void {
        $user_id = get_current_user_id();
        if ( ! Guard::can_sync( $user_id ) ) {
            wp_die( esc_html( 'Su cuenta no puede gestionar las dotaciones.' ), '', array( 'response' => 403 ) );
        }
        $back = admin_url( 'tools.php?page=' . self::SLUG );
        echo '<div class="wrap"><h1>Dotaciones</h1><div class="dot-app dot-admin">';
        echo Views::sync_panel( SyncPanel::model( $user_id, $back ), false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Views escapa cada valor al escribirlo.
        if ( Guard::can_manage( $user_id ) ) {
            echo self::settings_form( $back ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- se escapa dentro.
        }
        echo '</div></div>';
    }

    /**
     * The data source form.
     *
     * @param string $back Return URL.
     * @return string
     */
    public static function settings_form( string $back ): string {
        $settings = Settings::all();
        $email    = Settings::service_account_email();
        $errors   = get_transient( 'dot_settings_errors_' . get_current_user_id() );
        delete_transient( 'dot_settings_errors_' . get_current_user_id() );

        $html = '<section class="dot-manage" aria-labelledby="dot-settings-title"><h2 id="dot-settings-title">Conexión con la hoja</h2>';
        if ( is_array( $errors ) && $errors ) {
            $list = '<ul>';
            foreach ( $errors as $error ) {
                $list .= '<li>' . esc_html( (string) $error ) . '</li>';
            }
            $html .= Views::notice( 'error', 'Algunos ajustes no se han guardado:', $list . '</ul>', 'alert' );
        } elseif ( false !== $errors ) {
            $html .= Views::notice( 'success', 'Ajustes guardados.' );
        }
        $html .= '<p>La lectura es de solo lectura, con una cuenta de servicio de Google. Comparta la hoja con la dirección de la cuenta como <strong>lectora</strong>. La credencial no se vuelve a mostrar una vez guardada.</p>';
        $html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        $html .= '<input type="hidden" name="action" value="' . esc_attr( self::NONCE ) . '">' . wp_nonce_field( self::NONCE, '_wpnonce', false, false );
        $html .= '<input type="hidden" name="dot_back" value="' . esc_attr( $back ) . '">';
        $html .= '<table class="form-table" role="presentation"><tbody>';
        $html .= self::row( 'dot-sheet-id', 'Identificador de la hoja', '<input class="regular-text" type="text" id="dot-sheet-id" name="spreadsheet_id" value="' . esc_attr( $settings['spreadsheet_id'] ) . '"' . ( Settings::locked( 'spreadsheet_id' ) ? ' readonly' : '' ) . ' autocomplete="off"><p class="description">La parte de la dirección de la hoja entre <code>/d/</code> y <code>/edit</code>.' . ( Settings::locked( 'spreadsheet_id' ) ? ' Fijado en la configuración del servidor.' : '' ) . '</p>' );
        $html .= self::row( 'dot-sheet', 'Pestaña', '<input class="regular-text" type="text" id="dot-sheet" name="sheet" value="' . esc_attr( $settings['sheet'] ) . '" required>' );
        $html .= self::row( 'dot-programme', 'Programa que se importa', '<input class="regular-text" type="text" id="dot-programme" name="programme" value="' . esc_attr( $settings['programme'] ) . '" required><p class="description">Valor de la fila «Proyecto/Programa de inversión» de las columnas de la actuación.</p>' );
        $html .= self::row( 'dot-label', 'Nombre de la actuación en pantalla', '<input class="regular-text" type="text" id="dot-label" name="label" value="' . esc_attr( $settings['label'] ) . '" required>' );
        if ( Settings::locked( 'credentials' ) ) {
            $cred = '<p>Fijada en la configuración del servidor.</p>';
        } else {
            $cred  = '<textarea class="large-text code" rows="4" id="dot-credentials" name="credentials" autocomplete="off" spellcheck="false" placeholder="' . esc_attr( '' !== $email ? 'Guardada. Pegue otra para sustituirla.' : 'Pegue aquí el JSON de la cuenta de servicio.' ) . '"></textarea>';
            $cred .= '' !== $email ? '<p><label><input type="checkbox" name="forget_credentials" value="1"> Borrar la credencial guardada</label></p>' : '';
        }
        $cred .= '<p class="description">' . ( '' !== $email ? 'Cuenta de servicio: <code>' . esc_html( $email ) . '</code>' : 'Sin credencial.' ) . '</p>';
        $html .= self::row( 'dot-credentials', 'Credencial de la cuenta de servicio', $cred );
        $html .= '</tbody></table><p><button type="submit" class="button button-primary">Guardar ajustes</button></p></form></section>';
        return $html;
    }

    /**
     * Save the settings form.
     *
     * @return void
     */
    public static function save(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- se comprueba en handle_save().
        $post = wp_unslash( $_POST );
        wp_safe_redirect( self::handle_save( is_array( $post ) ? $post : array(), get_current_user_id() ) );
        exit;
    }

    /**
     * Validate and store the settings; return where to go.
     *
     * @param array<string, mixed> $post    Unslashed POST data.
     * @param int                  $user_id Current user.
     * @return string
     */
    public static function handle_save( array $post, int $user_id ): string {
        if ( ! wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::NONCE ) || ! Guard::can_manage( $user_id ) ) {
            wp_die( esc_html( 'No tiene permiso para cambiar estos ajustes.' ), '', array( 'response' => 403 ) );
        }
        set_transient( 'dot_settings_errors_' . $user_id, Settings::save( $post ), 300 );
        return wp_validate_redirect( esc_url_raw( (string) ( $post['dot_back'] ?? '' ) ), admin_url( 'tools.php?page=' . self::SLUG ) );
    }

    /**
     * One row of the form table.
     *
     * @param string $id    Field ID.
     * @param string $label Label.
     * @param string $field Field HTML (already escaped).
     * @return string
     */
    private static function row( string $id, string $label, string $field ): string {
        return '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>' . $field . '</td></tr>';
    }
}
