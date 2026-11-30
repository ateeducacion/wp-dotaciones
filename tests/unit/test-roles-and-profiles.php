<?php
/**
 * Tests for the product roles snippet and the capability map.
 *
 * @package Dot
 */

use Dot\Access\Capabilities;

/**
 * El snippet suelto de roles y el reparto de capacidades.
 *
 * Los dos son aditivos a propósito: crean lo que falta y no quitan nada, para
 * que lo que se conceda a mano en el editor de roles siga ahí.
 */
class Test_Roles_And_Profiles extends WP_UnitTestCase {

    /**
     * Los cuatro roles del contrato, en este orden.
     */
    public function test_role_slugs_are_the_four_of_the_contract() {
        $this->assertSame( array( 'dot_school_head', 'dot_mentor', 'dot_cep_adviser', 'dot_programme_manager' ), dot_role_slugs() );
    }

    /**
     * El registro crea los roles, y configurar la hoja es solo de la administración.
     */
    public function test_register_roles_creates_the_roles() {
        dot_register_roles();
        Capabilities::grant_caps_to_roles();

        foreach ( dot_role_slugs() as $slug ) {
            $role = get_role( $slug );
            $this->assertNotNull( $role, $slug );
            $this->assertTrue( $role->has_cap( 'read' ), $slug );
            $this->assertFalse( $role->has_cap( Capabilities::MANAGE ), $slug );
        }
        $this->assertTrue( get_role( 'administrator' )->has_cap( Capabilities::MANAGE ) );
        $this->assertSame( array(), dot_roles_status() );
    }

    /**
     * Cada rol recibe exactamente lo suyo.
     */
    public function test_each_role_gets_its_capabilities() {
        dot_register_roles();
        Capabilities::grant_caps_to_roles();

        $this->assertTrue( get_role( 'dot_school_head' )->has_cap( Capabilities::VIEW_OWN ) );
        $this->assertFalse( get_role( 'dot_school_head' )->has_cap( Capabilities::VIEW_CEP ) );
        $this->assertTrue( get_role( 'dot_mentor' )->has_cap( Capabilities::VIEW_CEP ) );
        $this->assertFalse( get_role( 'dot_mentor' )->has_cap( Capabilities::SYNC ) );
        $this->assertTrue( get_role( 'dot_cep_adviser' )->has_cap( Capabilities::VIEW_CEP ) );
        $this->assertTrue( get_role( 'dot_programme_manager' )->has_cap( Capabilities::VIEW_ALL ) );
        $this->assertTrue( get_role( 'dot_programme_manager' )->has_cap( Capabilities::SYNC ) );
        $this->assertFalse( get_role( 'dot_programme_manager' )->has_cap( Capabilities::MANAGE ) );
        $this->assertFalse( get_role( 'subscriber' )->has_cap( Capabilities::VIEW_OWN ) );
    }

    /**
     * El despliegue puede dar las capacidades a un rol que ya existe en su
     * sitio, pero la de configurar nunca sale de la administración.
     */
    public function test_the_deployment_maps_caps_to_existing_roles_but_not_manage() {
        $filter = static function ( $map ) {
            $map['editor'] = array( Capabilities::VIEW_CEP, Capabilities::MANAGE, 'edit_users' );
            return $map;
        };
        add_filter( 'dot_role_caps', $filter );

        $map = Capabilities::role_caps();
        Capabilities::grant_caps_to_roles();

        $this->assertSame( array( Capabilities::VIEW_CEP ), $map['editor'] );
        $this->assertTrue( get_role( 'editor' )->has_cap( Capabilities::VIEW_CEP ) );
        $this->assertFalse( get_role( 'editor' )->has_cap( Capabilities::MANAGE ) );

        remove_filter( 'dot_role_caps', $filter );
        get_role( 'editor' )->remove_cap( Capabilities::VIEW_CEP );
    }

    /**
     * Es idempotente y no quita lo que se concedió a mano.
     */
    public function test_register_roles_is_additive() {
        dot_register_roles();
        get_role( 'dot_mentor' )->add_cap( 'moderate_comments' );

        dot_register_roles();

        $this->assertTrue( get_role( 'dot_mentor' )->has_cap( 'moderate_comments' ) );
        get_role( 'dot_mentor' )->remove_cap( 'moderate_comments' );
    }

    /**
     * Si el código cambia el rótulo de un rol, el rol ya creado lo coge.
     */
    public function test_a_renamed_role_takes_its_new_label() {
        dot_register_roles();
        $roles = wp_roles();
        $roles->roles['dot_programme_manager']['name'] = 'Rótulo de antes';
        $roles->role_names['dot_programme_manager']    = 'Rótulo de antes';
        update_option( $roles->role_key, $roles->roles );

        dot_register_roles();

        $this->assertSame( 'Dotaciones: responsable del programa', wp_roles()->role_names['dot_programme_manager'] );
    }

    /**
     * El despliegue pone el rótulo de cada perfil, y nada más.
     */
    public function test_the_deployment_renames_a_role_without_touching_its_caps() {
        $filter = static function ( $labels ) {
            $labels['dot_mentor']      = 'Mentoría del programa';
            $labels['dot_cep_adviser'] = '  ';
            return $labels;
        };
        add_filter( 'dot_role_labels', $filter );

        $definitions = dot_role_definitions();

        $this->assertSame( 'Mentoría del programa', $definitions['dot_mentor']['label'] );
        $this->assertSame( 'Dotaciones: asesoría de CEP', $definitions['dot_cep_adviser']['label'], 'un rótulo en blanco no pisa el del código' );
        $this->assertSame( array( 'read' ), $definitions['dot_mentor']['caps'], 'el filtro no reparte capacidades' );

        remove_filter( 'dot_role_labels', $filter );
    }

    /**
     * Una capacidad prohibida concedida a mano se avisa, no se quita.
     */
    public function test_a_forbidden_cap_granted_by_hand_is_reported() {
        dot_register_roles();
        get_role( 'dot_programme_manager' )->add_cap( 'unfiltered_html' );

        $this->assertSame( array( 'dot_programme_manager' => array( 'unfiltered_html' ) ), dot_roles_status() );

        get_role( 'dot_programme_manager' )->remove_cap( 'unfiltered_html' );
    }
}
