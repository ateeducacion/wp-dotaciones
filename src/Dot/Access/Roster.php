<?php
/**
 * The lists that enrol mentors and CEP advisers in bulk.
 *
 * @package Dot
 */

namespace Dot\Access;

use Dot\Domain\Codes;

/**
 * Las listas de mentorías y asesorías (ADR-0016).
 *
 * Ningún sistema dice quién es mentoría o asesoría, así que la administración
 * pega dos listas en Herramientas → Dotaciones: una línea por persona, con el
 * usuario de inicio de sesión y, si hace falta, el código de su CEP de
 * referencia (`usuario;90700001`).
 *
 * No se crean cuentas ni se recorre a nadie: la lista se aplica **cuando la
 * persona entra**, que es cuando su cuenta existe seguro. Quien está en una
 * lista recibe ese perfil (y se le añade al sitio si no era miembro) y ese
 * CEP; quien sale de ella, los pierde. La marca `dot_roster_role` recuerda
 * qué perfil dio la lista, para no tocar los que la administración da a mano
 * en Usuarios; va bajo el mismo candado que el CEP (`CentreLock`).
 */
final class Roster {

    public const OPTION  = 'dot_roster';
    public const GRANTED = 'dot_roster_role';

    /**
     * Form field of each list => role it gives.
     */
    public const ROLES = array(
        'roster_mentor'  => 'dot_mentor',
        'roster_adviser' => 'dot_cep_adviser',
    );

    /**
     * Apply the lists on every visit of a logged-in person.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'init', array( self::class, 'on_visit' ), 30 );
    }

    /**
     * The people on the lists: login => [role, cep].
     *
     * @return array<string, array{role:string, cep:string}>
     */
    public static function entries(): array {
        $entries = get_option( self::OPTION, array() );
        return is_array( $entries ) ? $entries : array();
    }

    /**
     * The lines of one list, as the form shows them.
     *
     * @param string $role Role of the list.
     * @return string
     */
    public static function text( string $role ): string {
        $lines = array();
        foreach ( self::entries() as $login => $entry ) {
            if ( $entry['role'] === $role ) {
                $lines[] = $login . ( '' !== $entry['cep'] ? ';' . $entry['cep'] : '' );
            }
        }
        return implode( "\n", $lines );
    }

    /**
     * Validate and store the lists of the form.
     *
     * Una línea vale si es «usuario» o «usuario;código de ocho cifras». Las
     * demás se descartan enteras —también las que repiten usuario—: una línea
     * a medias nunca da un perfil.
     *
     * @param array<string, mixed> $post Unslashed form data.
     * @return array{kept:int, discarded:int}
     */
    public static function save( array $post ): array {
        $entries   = array();
        $discarded = 0;
        foreach ( self::ROLES as $field => $role ) {
            $text = isset( $post[ $field ] ) && is_string( $post[ $field ] ) ? $post[ $field ] : '';
            foreach ( preg_split( '/\R/', $text ) as $line ) {
                if ( '' === trim( $line ) ) {
                    continue;
                }
                $parts = preg_split( '/[;,\s]+/', trim( $line ) );
                $login = strtolower( (string) $parts[0] );
                $cep   = isset( $parts[1] ) ? Codes::centre( $parts[1] ) : '';
                if ( count( $parts ) > 2 || '' === $login || sanitize_user( $login, true ) !== $login
                    || ( isset( $parts[1] ) && '' === $cep ) || isset( $entries[ $login ] ) ) {
                    ++$discarded;
                    continue;
                }
                $entries[ $login ] = array(
                    'role' => $role,
                    'cep'  => $cep,
                );
            }
        }
        // Con autocarga: es pequeña y se consulta en cada visita con sesión.
        update_option( self::OPTION, $entries, true );
        return array(
            'kept'      => count( $entries ),
            'discarded' => $discarded,
        );
    }

    /**
     * Apply the lists to whoever is visiting.
     *
     * @return void
     */
    public static function on_visit(): void {
        $user = wp_get_current_user();
        if ( $user->exists() ) {
            self::apply( $user );
        }
    }

    /**
     * Give a person what the lists say, and take away what they no longer say.
     *
     * @param \WP_User $user Person.
     * @return void
     */
    public static function apply( \WP_User $user ): void {
        $entry   = self::entries()[ strtolower( $user->user_login ) ] ?? null;
        $granted = (string) get_user_option( self::GRANTED, $user->ID );
        $granted = in_array( $granted, self::ROLES, true ) ? $granted : '';
        if ( null === $entry && '' === $granted ) {
            return;
        }

        // Lo escribe el aplicativo con la lista de la administración, no la persona (ADR-0014).
        add_filter( 'dot_allow_centre_change', '__return_true' );
        if ( '' !== $granted && ( null === $entry || $entry['role'] !== $granted ) ) {
            $user->remove_role( $granted );
            delete_user_option( $user->ID, self::GRANTED );
            UserScope::set_assigned_cep( $user->ID, '' );
        }
        if ( null !== $entry && $entry['role'] !== $granted ) {
            self::grant( $user, $entry['role'] );
            update_user_option( $user->ID, self::GRANTED, $entry['role'] );
        }
        if ( null !== $entry && '' !== $entry['cep'] && UserScope::assigned_cep( $user->ID ) !== $entry['cep'] ) {
            UserScope::set_assigned_cep( $user->ID, $entry['cep'] );
        }
        remove_filter( 'dot_allow_centre_change', '__return_true' );
    }

    /**
     * Give a role on this site, adding the person to it when the network knows them but the site does not.
     *
     * @param \WP_User $user Person.
     * @param string   $role Role.
     * @return void
     */
    private static function grant( \WP_User $user, string $role ): void {
        if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
            // No manda correo. El objeto de la sesión se relee para que el perfil valga ya en esta visita.
            add_user_to_blog( get_current_blog_id(), $user->ID, $role );
            $user->for_site( get_current_blog_id() );
            return;
        }
        $user->add_role( $role );
    }
}
