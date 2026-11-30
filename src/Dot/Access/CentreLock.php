<?php
/**
 * Nobody can change their own centre or CEP.
 *
 * @package Dot
 */

namespace Dot\Access;

/**
 * El ámbito de un equipo directivo sale del código de centro de su cuenta, y
 * el de una mentoría, de su CEP (ADR-0010). Si una persona pudiera cambiar ese
 * dato, podría ver cualquier otro centro: basta con un campo del perfil que se
 * pueda editar —en el sitio de destino el código es un campo ACF del perfil— o
 * un formulario que escriba metas de usuario.
 *
 * Por eso esas dos metas solo se escriben (ADR-0014):
 *
 * - sin sesión: el inicio de sesión corporativo, WP-CLI y las tareas
 *   programadas, que no tienen a nadie a quien engañar;
 * - durante `wp_login`, que es donde el inicio de sesión corporativo las
 *   rellena;
 * - por quien administra usuarios (`edit_users`) o el aplicativo
 *   (`dot_manage_settings`);
 * - o cuando el filtro `dot_allow_centre_change` lo permite expresamente (por
 *   ejemplo, un snippet que relea el directorio corporativo en `init`).
 *
 * Cualquier otro intento —la propia persona desde su perfil, un formulario,
 * otro plugin con su sesión— se descarta sin escribir nada.
 */
final class CentreLock {

    /**
     * Hook the guard on every way to write user meta.
     *
     * @return void
     */
    public static function register(): void {
        foreach ( array( 'add_user_metadata', 'update_user_metadata', 'delete_user_metadata' ) as $hook ) {
            add_filter( $hook, array( self::class, 'guard' ), 1, 3 );
        }
    }

    /**
     * Short-circuit writes of the scope keys that are not allowed.
     *
     * @param mixed  $check    Null to let WordPress write; anything else stops it.
     * @param int    $user_id  User whose meta is written.
     * @param string $meta_key Meta key.
     * @return mixed
     */
    public static function guard( $check, $user_id, $meta_key ) {
        if ( null !== $check || ! in_array( (string) $meta_key, self::keys(), true ) ) {
            return $check;
        }
        return self::allowed( (int) $user_id, (string) $meta_key ) ? $check : false;
    }

    /**
     * Meta keys that decide a person's scope.
     *
     * @return string[]
     */
    public static function keys(): array {
        global $wpdb;
        $keys = array(
            UserScope::CEP_OPTION,
            $wpdb->get_blog_prefix() . UserScope::CEP_OPTION,
            // La marca del perfil que dio la lista de altas decide a quién se le retira (ADR-0016).
            Roster::GRANTED,
            $wpdb->get_blog_prefix() . Roster::GRANTED,
        );
        $key  = UserScope::centre_meta_key();
        if ( '' !== $key ) {
            $keys[] = $key;
        }
        return $keys;
    }

    /**
     * Whether the current request may change a scope key of a user.
     *
     * @param int    $user_id  User whose meta is written.
     * @param string $meta_key Meta key.
     * @return bool
     */
    public static function allowed( int $user_id, string $meta_key ): bool {
        $current = get_current_user_id();
        if ( 0 === $current || doing_action( 'wp_login' ) ) {
            return true;
        }
        if ( current_user_can( 'edit_users' ) || current_user_can( Capabilities::MANAGE ) ) {
            return true;
        }
        /**
         * Filters whether a scope key may be written in this request.
         *
         * @param bool   $allowed  False by default.
         * @param int    $user_id  User whose meta is written.
         * @param string $meta_key Meta key.
         * @param int    $current  User making the request.
         */
        return (bool) apply_filters( 'dot_allow_centre_change', false, $user_id, $meta_key, $current );
    }
}
