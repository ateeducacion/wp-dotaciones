<?php
/**
 * Snippet Name: DOT — Roles
 * Description: Registra los cuatro roles del aplicativo de consulta de dotaciones —equipo directivo, mentoría, asesoría de CEP y responsable del programa—. Las capacidades las reparte el aplicativo; con el filtro dot_role_caps se pueden dar a roles que ya existan en el sitio.
 * Scope: global
 * Priority: 5
 *
 * @package Dot
 */

// Code Snippets evalúa esto, no lo incluye como fichero; la guarda va igual
// por si el código acaba algún día en un fichero servido.
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'dot_role_definitions' ) ) {
    /**
     * Role labels and the capabilities this snippet owns.
     *
     * Solo `read`. Las capacidades propias del aplicativo las reparte
     * `Dot\Access\Capabilities::grant_caps_to_roles()` en `init` 11, para no
     * tener el mismo mapa escrito en dos sitios (ADR-0009). El filtro
     * `dot_role_labels` cambia el rótulo de cada rol por su slug.
     *
     * @return array<string, array{label:string, caps:string[]}>
     */
    function dot_role_definitions(): array {
        $roles = array(
            'dot_school_head'       => array(
                'label' => 'Dotaciones: equipo directivo',
                'caps'  => array( 'read' ),
            ),
            'dot_mentor'            => array(
                'label' => 'Dotaciones: mentoría',
                'caps'  => array( 'read' ),
            ),
            'dot_cep_adviser'       => array(
                'label' => 'Dotaciones: asesoría de CEP',
                'caps'  => array( 'read' ),
            ),
            'dot_programme_manager' => array(
                'label' => 'Dotaciones: responsable del programa',
                'caps'  => array( 'read' ),
            ),
        );

        /**
         * Filters the label of each product role.
         *
         * @param array<string, string> $labels Role slug => label. Vacío por defecto.
         */
        $labels = (array) apply_filters( 'dot_role_labels', array() );
        foreach ( $roles as $slug => $def ) {
            $label = isset( $labels[ $slug ] ) ? trim( (string) $labels[ $slug ] ) : '';
            if ( '' !== $label ) {
                $roles[ $slug ]['label'] = $label;
            }
        }
        return $roles;
    }
}

if ( ! function_exists( 'dot_role_slugs' ) ) {
    /**
     * Return the product role slugs.
     *
     * @return string[]
     */
    function dot_role_slugs(): array {
        return array_keys( dot_role_definitions() );
    }
}

if ( ! function_exists( 'dot_forbidden_role_caps' ) ) {
    /**
     * Capabilities no product role may ever hold.
     *
     * Configurar la fuente de datos es de la administración, y
     * `unfiltered_html` no se concede a nadie.
     *
     * @return string[]
     */
    function dot_forbidden_role_caps(): array {
        return array( 'dot_manage_settings', 'unfiltered_html' );
    }
}

if ( ! function_exists( 'dot_register_roles' ) ) {
    /**
     * Idempotently register the product roles.
     *
     * Aditiva: crea el rol si falta y añade la capacidad si falta. El rótulo
     * sí es el del código: si cambia, el rol ya creado lo coge.
     *
     * @return void
     */
    function dot_register_roles(): void {
        foreach ( dot_role_definitions() as $slug => $def ) {
            $role = get_role( $slug );
            if ( ! $role ) {
                add_role( $slug, $def['label'], array() );
                $role = get_role( $slug );
            }
            $roles = wp_roles();
            if ( isset( $roles->roles[ $slug ] ) && $def['label'] !== $roles->roles[ $slug ]['name'] ) {
                $roles->roles[ $slug ]['name'] = $def['label'];
                $roles->role_names[ $slug ]    = $def['label'];
                if ( $roles->use_db ) {
                    update_option( $roles->role_key, $roles->roles );
                }
            }
            foreach ( $role ? $def['caps'] : array() as $cap ) {
                if ( ! $role->has_cap( $cap ) ) {
                    $role->add_cap( $cap );
                }
            }
        }
    }
}

if ( ! function_exists( 'dot_roles_status' ) ) {
    /**
     * Forbidden capabilities someone granted by hand to a product role.
     *
     * @return array<string, string[]> role => forbidden caps it holds.
     */
    function dot_roles_status(): array {
        $out = array();
        foreach ( dot_role_slugs() as $slug ) {
            $role = get_role( $slug );
            if ( ! $role ) {
                continue;
            }
            $bad = array_values( array_filter( dot_forbidden_role_caps(), array( $role, 'has_cap' ) ) );
            if ( $bad ) {
                $out[ $slug ] = $bad;
            }
        }
        return $out;
    }
}

add_action( 'init', 'dot_register_roles', 5 );
