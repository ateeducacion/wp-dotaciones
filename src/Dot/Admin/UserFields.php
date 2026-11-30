<?php
/**
 * The «CEP de referencia» field of the user profile.
 *
 * @package Dot
 */

namespace Dot\Admin;

use Dot\Access\Capabilities;
use Dot\Access\UserScope;
use Dot\Domain\Codes;

/**
 * El CEP de una mentoría o una asesoría, fijado a mano (ADR-0010). Solo lo
 * ve y lo cambia la administración, en el perfil de cada persona, y se guarda
 * por sitio. Vacío, vale el CEP que trae la cuenta del inicio de sesión.
 */
final class UserFields {

    public const NONCE = 'dot_user_cep';

    /**
     * Hook the profile field.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'show_user_profile', array( self::class, 'render' ) );
        add_action( 'edit_user_profile', array( self::class, 'render' ) );
        add_action( 'personal_options_update', array( self::class, 'save' ) );
        add_action( 'edit_user_profile_update', array( self::class, 'save' ) );
    }

    /**
     * Print the field.
     *
     * @param \WP_User $user Profile being edited.
     * @return void
     */
    public static function render( $user ): void {
        if ( ! $user instanceof \WP_User || ! current_user_can( Capabilities::MANAGE ) ) {
            return;
        }
        $current = UserScope::assigned_cep( $user->ID );
        $ceps    = UserScope::known_ceps();
        $derived = UserScope::cep_code( $user->ID );

        echo '<h2>Dotaciones</h2><table class="form-table" role="presentation"><tbody><tr>';
        echo '<th scope="row"><label for="dot-cep-code">CEP de referencia</label></th><td>';
        wp_nonce_field( self::NONCE, 'dot_user_cep_nonce' );
        echo '<select id="dot-cep-code" name="dot_cep_code"><option value="">El de su cuenta (si es un CEP)</option>';
        if ( '' !== $current && ! isset( $ceps[ $current ] ) ) {
            $ceps[ $current ] = $current;
        }
        foreach ( $ceps as $code => $name ) {
            echo '<option value="' . esc_attr( (string) $code ) . '"' . selected( $current, (string) $code, false ) . '>' . esc_html( $code . ' — ' . $name ) . '</option>';
        }
        echo '</select><p class="description">Para mentorías y asesorías: ven los centros de este CEP. ';
        echo esc_html( '' !== $derived ? 'Ahora mismo se usa el ' . $derived . '.' : 'Ahora mismo no tiene ninguno: no ve ningún centro.' );
        echo '</p></td></tr></tbody></table>';
    }

    /**
     * Save the field.
     *
     * @param int $user_id Profile being saved.
     * @return void
     */
    public static function save( $user_id ): void {
        $user_id = (int) $user_id;
        if ( ! current_user_can( Capabilities::MANAGE ) || ! current_user_can( 'edit_user', $user_id ) ) {
            return;
        }
        if ( ! isset( $_POST['dot_user_cep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dot_user_cep_nonce'] ) ), self::NONCE ) ) {
            return;
        }
        $code = isset( $_POST['dot_cep_code'] ) ? sanitize_text_field( wp_unslash( $_POST['dot_cep_code'] ) ) : '';
        UserScope::set_assigned_cep( $user_id, Codes::is_centre( $code ) ? $code : '' );
    }
}
