<?php
/**
 * Tools → Dotaciones: data source settings and synchronisation.
 *
 * @package Dot
 */

namespace Dot\Admin;

use Dot\Access\Capabilities;
use Dot\Access\Guard;
use Dot\Access\Roster;
use Dot\Access\UserScope;
use Dot\PublicFront\Assets;
use Dot\PublicFront\SyncPanel;
use Dot\PublicFront\SyncViews;
use Dot\PublicFront\Views;
use Dot\Sync\Settings;

/**
 * La pantalla del escritorio (ADR-0006). La ve quien puede sincronizar, y
 * tiene lo mismo que el panel de la página pública. Debajo, solo para la
 * administración, los ajustes de la fuente: la hoja, la pestaña, el programa
 * y la credencial de la cuenta de servicio, que se escribe y no se vuelve a
 * enseñar; y las listas con las que se da de alta de golpe a mentorías y
 * asesorías (ADR-0016).
 */
final class AdminPage {

    public const SLUG         = 'dot-dotaciones';
    public const NONCE        = 'dot_save_settings';
    public const ROSTER_NONCE = 'dot_save_roster';

    /**
     * Hook the screen and the settings handler.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ) );
        add_action( 'admin_post_' . self::NONCE, array( self::class, 'save' ) );
        add_action( 'admin_post_' . self::ROSTER_NONCE, array( self::class, 'save_roster' ) );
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
        echo SyncViews::panel( SyncPanel::model( $user_id, $back ), false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SyncViews escapa cada valor al escribirlo.
        if ( Guard::can_manage( $user_id ) ) {
            echo self::settings_form( $back ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- se escapa dentro.
        }
        if ( Guard::can_manage_roster( $user_id ) ) {
            echo self::roster_form( $back ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- se escapa dentro.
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
     * The lists that enrol mentors and advisers.
     *
     * @param string $back Return URL.
     * @return string
     */
    public static function roster_form( string $back ): string {
        $result = get_transient( 'dot_roster_result_' . get_current_user_id() );
        delete_transient( 'dot_roster_result_' . get_current_user_id() );

        $html = '<section class="dot-manage" aria-labelledby="dot-roster-title"><h2 id="dot-roster-title">Mentorías y asesorías</h2>';
        if ( is_array( $result ) ) {
            $discarded = (int) $result['discarded'];
            $text      = 'Listas guardadas: ' . (int) $result['kept'] . ' personas.';
            if ( $discarded ) {
                $text .= ' ' . ( 1 === $discarded ? '1 línea descartada' : $discarded . ' líneas descartadas' ) . ' por no tener la forma «usuario» o «usuario;código de ocho cifras» (el usuario puede ser el correo), o por repetir usuario.';
            }
            $html .= Views::notice( $discarded ? 'warning' : 'success', $text );
        }
        $html .= '<p><strong>Las listas son opcionales.</strong> Solo verán las dotaciones las personas que estén en alguna (o a quienes se dé el perfil a mano en Usuarios). Quien entra en una lista recibe el perfil la próxima vez que inicia sesión, aunque todavía no tenga cuenta en este sitio; quien sale, lo pierde.</p>';
        $html .= '<p>Una línea por persona, con el usuario con el que inicia sesión o el correo de su cuenta. Lo que va tras <code>#</code> es un comentario y se conserva: sirve para agrupar por CEP o anotar el tipo de mentoría (<code># CEP Norte — programa A</code>).</p>';
        $html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        $html .= '<input type="hidden" name="action" value="' . esc_attr( self::ROSTER_NONCE ) . '">' . wp_nonce_field( self::ROSTER_NONCE, '_wpnonce', false, false );
        $html .= '<input type="hidden" name="dot_back" value="' . esc_attr( $back ) . '">';
        foreach ( array(
            'roster_mentor'  => array( 'Mentorías (por CEP)', 'Ven los centros de su CEP. Cada línea: <code>usuario;código del CEP</code>. Sin código vale el CEP de su cuenta.' ),
            'roster_centres' => array( 'Mentorías con centros asignados', 'Ven solo sus centros, no los de su CEP. Cada línea: <code>usuario;</code> y los códigos de sus centros separados por espacios (<code>usuario;90000001 90000002 90000003</code>).' ),
            'roster_adviser' => array( 'Asesorías de CEP', 'Ven los centros de su CEP. Cada línea: <code>usuario;código del CEP</code>. Sin código vale el CEP de su cuenta.' ),
        ) as $field => $text ) {
            $id    = 'dot-' . $field;
            $html .= '<div class="dot-roster-list mb-4" style="margin:1.5em 0">';
            $html .= '<label class="form-label fw-semibold" style="display:block;font-weight:600;font-size:1.05em" for="' . esc_attr( $id ) . '">' . esc_html( $text[0] ) . '</label>';
            // La ayuda va escrita en el código, con marcado fijo.
            $html .= '<p class="form-text description" style="margin:.25em 0 .5em" id="' . esc_attr( $id ) . '-help">' . wp_kses( $text[1], array( 'code' => array() ) ) . '</p>';
            $html .= '<textarea class="large-text code form-control font-monospace" style="width:100%;box-sizing:border-box" rows="12" wrap="off" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" aria-describedby="' . esc_attr( $id ) . '-help" autocomplete="off" spellcheck="false">' . esc_textarea( Roster::text( $field ) ) . '</textarea>';
            $html .= '</div>';
        }
        $ceps = UserScope::known_ceps();
        if ( $ceps ) {
            $html .= '<details><summary>Códigos de los CEP de la hoja</summary><ul>';
            foreach ( $ceps as $code => $name ) {
                $html .= '<li><code>' . esc_html( (string) $code ) . '</code> ' . esc_html( $name ) . '</li>';
            }
            $html .= '</ul></details>';
        }
        return $html . '<p><button type="submit" class="button button-primary btn btn-primary">Guardar listas</button></p></form></section>';
    }

    /**
     * Save the lists form.
     *
     * @return void
     */
    public static function save_roster(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- se comprueba en handle_roster().
        $post = wp_unslash( $_POST );
        wp_safe_redirect( self::handle_roster( is_array( $post ) ? $post : array(), get_current_user_id() ) );
        exit;
    }

    /**
     * Validate and store the lists; return where to go.
     *
     * @param array<string, mixed> $post    Unslashed POST data.
     * @param int                  $user_id Current user.
     * @return string
     */
    public static function handle_roster( array $post, int $user_id ): string {
        if ( ! wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::ROSTER_NONCE ) || ! Guard::can_manage_roster( $user_id ) ) {
            wp_die( esc_html( 'No tiene permiso para cambiar estas listas.' ), '', array( 'response' => 403 ) );
        }
        set_transient( 'dot_roster_result_' . $user_id, Roster::save( $post ), 300 );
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
