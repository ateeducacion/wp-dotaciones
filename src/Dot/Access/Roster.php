<?php
/**
 * The lists that enrol mentors and CEP advisers in bulk.
 *
 * @package Dot
 */

namespace Dot\Access;

use Dot\Domain\Codes;

/**
 * Las listas de mentorías y asesorías (ADR-0016) y la de centros asignados (ADR-0017).
 *
 * Ningún sistema dice quién es mentoría o asesoría, así que la administración
 * pega dos listas en Herramientas → Dotaciones: una línea por persona, con el
 * usuario de inicio de sesión —o el correo de la cuenta— y, si hace falta, el
 * código de su CEP de referencia (`usuario;90700001`). Lo que sigue a `#` es
 * un comentario: el texto se guarda tal cual se pegó, para poder agrupar por
 * CEP o anotar de qué programa es cada persona.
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
    public const TEXT    = 'dot_roster_text';
    public const GRANTED = 'dot_roster_role';

    /**
     * Form field of each list => role it gives.
     */
    public const ROLES = array(
        'roster_mentor'  => 'dot_mentor',
        'roster_adviser' => 'dot_cep_adviser',
        'roster_centres' => 'dot_mentor',
    );

    /**
     * The list whose lines name centres, not a CEP (ADR-0017).
     */
    public const CENTRES_FIELD = 'roster_centres';

    /**
     * Apply the lists on every visit of a logged-in person.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'init', array( self::class, 'on_visit' ), 30 );
    }

    /**
     * The people on the lists: login or e-mail => [role, cep, centres].
     *
     * @return array<string, array{role:string, cep:string, centres?:string[]}>
     */
    public static function entries(): array {
        $entries = get_option( self::OPTION, array() );
        return is_array( $entries ) ? $entries : array();
    }

    /**
     * The entry of one person, by login or by e-mail.
     *
     * @param \WP_User $user Person.
     * @return array{role:string, cep:string, centres?:string[]}|null
     */
    public static function entry( \WP_User $user ): ?array {
        $entries = self::entries();
        // El correo lo fija el inicio de sesión corporativo; cambiarlo a mano pide confirmarlo desde el nuevo.
        return $entries[ strtolower( $user->user_login ) ] ?? $entries[ strtolower( $user->user_email ) ] ?? null;
    }

    /**
     * The centres the list of centres gives a person, or null when they are not on it.
     *
     * @param int $user_id User ID.
     * @return string[]|null
     */
    public static function assigned_centres( int $user_id ): ?array {
        $user  = get_user_by( 'id', $user_id );
        $entry = $user ? self::entry( $user ) : null;
        return null !== $entry && ! empty( $entry['centres'] ) ? $entry['centres'] : null;
    }

    /**
     * The lines of one list, as they were pasted, comments included.
     *
     * @param string $field Form field of the list.
     * @return string
     */
    public static function text( string $field ): string {
        $texts = get_option( self::TEXT, array() );
        if ( is_array( $texts ) && isset( $texts[ $field ] ) ) {
            return (string) $texts[ $field ];
        }
        $lines = array();
        foreach ( self::entries() as $login => $entry ) {
            if ( self::CENTRES_FIELD !== $field && self::ROLES[ $field ] === $entry['role'] && empty( $entry['centres'] ) ) {
                $lines[] = $login . ( '' !== $entry['cep'] ? ';' . $entry['cep'] : '' );
            }
        }
        return implode( "\n", $lines );
    }

    /**
     * Validate and store the lists of the form.
     *
     * Una línea vale si es «usuario» o «usuario;código de ocho cifras», y el
     * usuario puede ser también un correo. Lo que va tras `#` no cuenta. Las
     * demás se descartan enteras —también las que repiten usuario—: una línea
     * a medias nunca da un perfil. En la lista de centros la línea es
     * «usuario;centro» (o varios centros), y la misma persona puede repetirse
     * para sumar centros.
     *
     * @param array<string, mixed> $post Unslashed form data.
     * @return array{kept:int, discarded:int}
     */
    public static function save( array $post ): array {
        $entries   = array();
        $from      = array();
        $texts     = array();
        $discarded = 0;
        foreach ( self::ROLES as $field => $role ) {
            $text            = isset( $post[ $field ] ) && is_string( $post[ $field ] ) ? $post[ $field ] : '';
            $texts[ $field ] = sanitize_textarea_field( $text );
            foreach ( preg_split( '/\R/', $text ) as $line ) {
                $line = trim( explode( '#', $line, 2 )[0] );
                if ( '' === $line ) {
                    continue;
                }
                $centres = self::CENTRES_FIELD === $field;
                $parsed  = self::parse_line( $line, $centres );
                $login   = $parsed[0] ?? '';
                $codes   = $parsed[1] ?? array();
                $merge   = $centres && ( $from[ $login ] ?? '' ) === $field;
                if ( null === $parsed || ( isset( $entries[ $login ] ) && ! $merge ) ) {
                    ++$discarded;
                    continue;
                }
                $from[ $login ] = $field;
                if ( $centres ) {
                    $codes = array_values( array_unique( array_merge( $merge ? $entries[ $login ]['centres'] : array(), $codes ) ) );
                }
                $entries[ $login ] = array(
                    'role'    => $role,
                    'cep'     => $centres ? '' : (string) ( $codes[0] ?? '' ),
                    'centres' => $centres ? $codes : array(),
                );
            }
        }
        // Con autocarga: es pequeña y se consulta en cada visita con sesión.
        update_option( self::OPTION, $entries, true );
        update_option( self::TEXT, $texts, false );
        return array(
            'kept'      => count( $entries ),
            'discarded' => $discarded,
        );
    }

    /**
     * Read one line: the login or e-mail and its codes, or null if it is not valid.
     *
     * @param string $line    Line without its comment.
     * @param bool   $centres Whether it is the list of centres (one or more codes) or not (at most one CEP).
     * @return array{0:string, 1:string[]}|null
     */
    private static function parse_line( string $line, bool $centres ): ?array {
        $parts = preg_split( '/[;,\s]+/', $line );
        $login = strtolower( (string) array_shift( $parts ) );
        $codes = array_map( array( Codes::class, 'centre' ), $parts );
        $valid = str_contains( $login, '@' ) ? is_email( $login ) === $login : sanitize_user( $login, true ) === $login;
        if ( '' === $login || ! $valid || in_array( '', $codes, true ) || ( $centres ? ! $codes : count( $codes ) > 1 ) ) {
            return null;
        }
        return array( $login, $codes );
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
        $entry   = self::entry( $user );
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
