<?php
/**
 * Tests for the access guard and the scope of each profile.
 *
 * @package Dot
 */

use Dot\Access\Capabilities;
use Dot\Access\Guard;
use Dot\Access\UserScope;
use Dot\Source\DemoSource;

/**
 * Quién ve qué (ADR-0009, ADR-0010). Todo falla en cerrado.
 */
class Test_Access extends WP_UnitTestCase {

    use Dot_Fixtures;

    /**
     * Clean state with the demo data published.
     */
    public function set_up() {
        parent::set_up();
        $this->reset_dot();
        $this->publish_grid();
    }

    /**
     * Sin sesión, nada.
     */
    public function test_anonymous_sees_nothing() {
        $scope = Guard::scope( 0 );
        $this->assertSame( array(), $scope['codes'] );
        $this->assertSame( 'login', $scope['reason'] );
        $this->assertFalse( Guard::can_sync( 0 ) );
    }

    /**
     * Con sesión pero sin permisos, nada, aunque tenga un centro en su cuenta.
     */
    public function test_a_user_without_permission_sees_nothing() {
        $user  = $this->person( 'subscriber', '90000001', '90700001' );
        $scope = Guard::scope( $user );
        $this->assertSame( array(), $scope['codes'] );
        $this->assertSame( 'no_permission', $scope['reason'] );
        $this->assertFalse( Guard::can_view_centre( $user, '90000001' ) );
        $this->assertFalse( Guard::can_sync( $user ) );
    }

    /**
     * El equipo directivo ve su centro y ninguno más.
     */
    public function test_a_school_head_sees_only_their_centre() {
        $user = $this->person( 'dot_school_head', '90000001' );

        $this->assertSame( array( '90000001' ), Guard::scope( $user )['codes'] );
        $this->assertTrue( Guard::can_view_centre( $user, '90000001' ) );
        $this->assertFalse( Guard::can_view_centre( $user, '90000002' ), 'otro centro del mismo CEP' );
        $this->assertFalse( Guard::can_view_centre( $user, '90000008' ) );
        $this->assertFalse( Guard::can_sync( $user ) );
    }

    /**
     * Sin centro identificado, el equipo directivo no ve ninguno.
     */
    public function test_a_school_head_without_centre_sees_nothing() {
        foreach ( array( '', 'no-es-un-codigo', '1234', '9000000' ) as $centre ) {
            $user = $this->person( 'dot_school_head' );
            update_user_meta( $user, 'codigo', $centre );
            $scope = Guard::scope( $user );
            $this->assertSame( array(), $scope['codes'], 'centro: ' . $centre );
            $this->assertSame( 'no_centre', $scope['reason'] );
        }
        $user = $this->person( 'dot_school_head', '90009999' );
        $this->assertSame( 'not_in_programme', Guard::scope( $user )['reason'] );
    }

    /**
     * La mentoría ve los centros de su CEP de referencia, y ninguno más.
     */
    public function test_a_mentor_sees_the_centres_of_their_cep() {
        $user = $this->person( 'dot_mentor', '', '90700002' );

        $this->assertSame( $this->demo_codes_of( '90700002' ), Guard::scope( $user )['codes'] );
        $this->assertFalse( Guard::can_view_centre( $user, '90000001' ), 'centro de otro CEP' );
        $this->assertFalse( Guard::can_view_centre( $user, '90000011' ), 'centro sin CEP' );
        $this->assertFalse( Guard::can_sync( $user ) );
    }

    /**
     * Su CEP sale de su cuenta cuando el centro de la cuenta es un CEP.
     */
    public function test_a_mentor_cep_comes_from_their_account() {
        $user = $this->person( 'dot_mentor', '90700001' );
        $this->assertSame( '90700001', UserScope::cep_code( $user ) );
        $this->assertSame( $this->demo_codes_of( '90700001' ), Guard::scope( $user )['codes'] );

        UserScope::set_assigned_cep( $user, '90700003' );
        $this->assertSame( $this->demo_codes_of( '90700003' ), Guard::scope( $user )['codes'], 'el fijado a mano manda' );

        $user = $this->person( 'dot_mentor', '90000001' );
        $this->assertSame( '', UserScope::cep_code( $user ), 'un centro que no es CEP no es su CEP' );
    }

    /**
     * Sin CEP, la mentoría no ve nada; nunca «todos los CEP».
     */
    public function test_a_mentor_without_cep_sees_nothing() {
        $user  = $this->person( 'dot_mentor' );
        $scope = Guard::scope( $user );
        $this->assertSame( array(), $scope['codes'] );
        $this->assertSame( 'no_cep', $scope['reason'] );
        $this->assertFalse( $scope['all'] );

        $user = $this->person( 'dot_mentor', '', '90799999' );
        $this->assertSame( 'cep_without_centres', Guard::scope( $user )['reason'] );
    }

    /**
     * La asesoría de CEP, igual que la mentoría.
     */
    public function test_an_adviser_sees_the_centres_of_their_cep() {
        $user = $this->person( 'dot_cep_adviser', '', '90700003' );
        $this->assertSame( $this->demo_codes_of( '90700003' ), Guard::scope( $user )['codes'] );
        $this->assertFalse( Guard::can_view_centre( $user, '90000005' ) );
        $this->assertSame( 'no_cep', Guard::scope( $this->person( 'dot_cep_adviser' ) )['reason'] );
    }

    /**
     * El responsable ve todo y sincroniza sin ser administrador.
     */
    public function test_a_programme_manager_sees_all_and_syncs() {
        $user  = $this->person( 'dot_programme_manager' );
        $scope = Guard::scope( $user );

        $this->assertTrue( $scope['all'] );
        $this->assertCount( count( DemoSource::centres() ), $scope['codes'] );
        $this->assertTrue( Guard::can_sync( $user ) );
        $this->assertFalse( Guard::can_manage( $user ), 'no configura la hoja' );
        $this->assertFalse( user_can( $user, 'manage_options' ), 'y no es administrador' );
    }

    /**
     * La administración, todo.
     */
    public function test_an_administrator_sees_all_and_manages() {
        $user = $this->person( 'administrator' );
        $this->assertTrue( Guard::scope( $user )['all'] );
        $this->assertTrue( Guard::can_sync( $user ) );
        $this->assertTrue( Guard::can_manage( $user ) );
    }

    /**
     * Varios perfiles a la vez: se suman, sin ampliar nada más.
     */
    public function test_several_profiles_add_up() {
        $user = $this->person( 'dot_school_head', '90000008', '90700002' );
        get_user_by( 'id', $user )->add_role( 'dot_mentor' );

        $expected = array_merge( $this->demo_codes_of( '90700002' ), array( '90000008' ) );
        sort( $expected, SORT_STRING );
        $this->assertSame( $expected, Guard::scope( $user )['codes'] );
        $this->assertFalse( Guard::can_view_centre( $user, '90000001' ) );
    }

    /**
     * Si uno de sus perfiles no se resuelve, el otro sigue valiendo.
     */
    public function test_one_unresolved_profile_does_not_block_the_other() {
        $user = $this->person( 'dot_school_head', '90000001' );
        get_user_by( 'id', $user )->add_role( 'dot_mentor' );

        $this->assertSame( array( '90000001' ), Guard::scope( $user )['codes'] );
    }

    /**
     * Sin datos publicados nadie ve nada, y se dice por qué.
     */
    public function test_without_data_nobody_sees_anything() {
        $this->reset_dot();
        $this->assertSame( 'no_data', Guard::scope( $this->person( 'dot_programme_manager' ) )['reason'] );
        $this->assertSame( 'no_data', Guard::scope( $this->person( 'dot_school_head', '90000001' ) )['reason'] );
    }

    /**
     * La meta del centro es configurable; una configuración rota no abre nada.
     */
    public function test_the_centre_meta_key_is_configurable_and_fails_closed() {
        $user = self::factory()->user->create( array( 'role' => 'dot_school_head' ) );
        update_user_meta( $user, 'otra_clave', '90000002' );

        add_filter(
            'dot_centre_code_meta_key',
            static function () {
                return 'otra_clave';
            }
        );
        $this->assertSame( array( '90000002' ), Guard::scope( $user )['codes'] );

        remove_all_filters( 'dot_centre_code_meta_key' );
        add_filter( 'dot_centre_code_meta_key', '__return_false' );
        $this->assertSame( array(), Guard::scope( $user )['codes'] );
        remove_all_filters( 'dot_centre_code_meta_key' );

        add_filter(
            'dot_user_cep_code',
            static function () {
                return array( 'todos' );
            }
        );
        $this->assertSame( '', UserScope::cep_code( $this->person( 'dot_mentor', '', '90700001' ) ), 'un filtro con basura no da acceso' );
        remove_all_filters( 'dot_user_cep_code' );
    }

    /**
     * El CEP asignado a mano es de este sitio, no de toda la red.
     */
    public function test_the_assigned_cep_is_stored_per_site() {
        global $wpdb;
        $user = $this->person( 'dot_mentor', '', '90700001' );

        $this->assertSame( '90700001', get_user_meta( $user, $wpdb->get_blog_prefix() . UserScope::CEP_OPTION, true ) );
        $this->assertSame( '', get_user_meta( $user, UserScope::CEP_OPTION, true ), 'no queda copia global' );

        UserScope::set_assigned_cep( $user, 'basura' );
        $this->assertSame( '90700001', UserScope::assigned_cep( $user ), 'un valor malo no se guarda' );
        UserScope::set_assigned_cep( $user, '' );
        $this->assertSame( '', UserScope::assigned_cep( $user ) );
    }

    /**
     * Una capacidad concedida a un rol del sitio funciona sin los roles propios.
     */
    public function test_capabilities_work_on_any_role() {
        $user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
        get_user_by( 'id', $user )->add_cap( Capabilities::VIEW_OWN );
        update_user_meta( $user, 'codigo', '90000003' );

        $this->assertSame( array( '90000003' ), Guard::scope( $user )['codes'] );
    }

    /**
     * Cada motivo tiene su mensaje.
     */
    public function test_every_reason_has_a_message() {
        foreach ( array( 'login', 'no_permission', 'no_centre', 'not_in_programme', 'no_cep', 'cep_without_centres', 'no_data' ) as $reason ) {
            $this->assertNotSame( '', Guard::reason_message( $reason ) );
        }
        $this->assertSame( Guard::reason_message( 'no_permission' ), Guard::reason_message( 'desconocido' ) );
    }
}
