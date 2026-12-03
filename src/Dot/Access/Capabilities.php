<?php
/**
 * Application capabilities and which roles get them.
 *
 * @package Dot
 */

namespace Dot\Access;

/**
 * Seis capacidades (ADR-0009, ADR-0018). Tres dicen **qué ámbito** se puede
 * consultar y tres **qué se puede hacer**:
 *
 * | Capacidad              | Para quién                         |
 * |------------------------|------------------------------------|
 * | `dot_view_own_centre`  | Equipos directivos: su centro      |
 * | `dot_view_cep_centres` | Mentorías y asesorías: su CEP      |
 * | `dot_view_all`         | Responsables del programa: todo    |
 * | `dot_sync`             | Responsables: sincronizar          |
 * | `dot_manage_roster`    | Responsables: listas de mentorías  |
 * | `dot_manage_settings`  | Administración: configurar la hoja |
 *
 * El código pregunta por capacidades, nunca por roles. Qué rol tiene cada
 * capacidad es configuración: por defecto los roles propios del snippet de
 * roles y la administración, y con el filtro `dot_role_caps` quien despliega
 * se las da a los roles que ya existan en su sitio.
 */
final class Capabilities {

    public const VIEW_OWN = 'dot_view_own_centre';
    public const VIEW_CEP = 'dot_view_cep_centres';
    public const VIEW_ALL = 'dot_view_all';
    public const SYNC     = 'dot_sync';
    public const ROSTER   = 'dot_manage_roster';
    public const MANAGE   = 'dot_manage_settings';

    /**
     * Every application capability.
     *
     * @return string[]
     */
    public static function all(): array {
        return array( self::VIEW_OWN, self::VIEW_CEP, self::VIEW_ALL, self::SYNC, self::ROSTER, self::MANAGE );
    }

    /**
     * Capabilities granted to each role.
     *
     * @return array<string, string[]>
     */
    public static function role_caps(): array {
        $map = array(
            'dot_school_head'       => array( self::VIEW_OWN ),
            'dot_mentor'            => array( self::VIEW_CEP ),
            'dot_cep_adviser'       => array( self::VIEW_CEP ),
            'dot_programme_manager' => array( self::VIEW_ALL, self::SYNC, self::ROSTER ),
            'administrator'         => self::all(),
        );

        /**
         * Filters which roles receive each application capability.
         *
         * Aditivo: lo que se quita de aquí no se retira de un rol que ya la
         * tenía. `dot_manage_settings` solo se concede a la administración:
         * se descarta para cualquier otro rol.
         *
         * @param array<string, string[]> $map Role slug => capabilities.
         */
        $map = (array) apply_filters( 'dot_role_caps', $map );

        $out = array();
        foreach ( $map as $role => $caps ) {
            $caps = array_values( array_intersect( (array) $caps, self::all() ) );
            if ( 'administrator' !== $role ) {
                $caps = array_values( array_diff( $caps, array( self::MANAGE ) ) );
            }
            $out[ (string) $role ] = $caps;
        }
        return $out;
    }

    /**
     * Grant the capabilities to the roles that exist. Idempotent and additive.
     *
     * @return void
     */
    public static function grant_caps_to_roles(): void {
        foreach ( self::role_caps() as $slug => $caps ) {
            $role = get_role( $slug );
            if ( ! $role ) {
                continue;
            }
            foreach ( $caps as $cap ) {
                if ( ! $role->has_cap( $cap ) ) {
                    $role->add_cap( $cap );
                }
            }
        }
    }
}
