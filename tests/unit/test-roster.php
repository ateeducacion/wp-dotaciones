<?php
/**
 * Tests for the lists that enrol mentors and advisers in bulk.
 *
 * @package Dot
 */

use Dot\Access\Guard;
use Dot\Access\Roster;
use Dot\Access\UserScope;
use Dot\Admin\AdminPage;

/**
 * Las listas de mentorías y asesorías (ADR-0016): quien está en una recibe su
 * perfil y su CEP al entrar; quien sale, lo pierde; y solo las escribe la
 * administración.
 */
class Test_Roster extends WP_UnitTestCase {

    use Dot_Fixtures;

    /**
     * Clean state with the demo data published.
     */
    public function set_up() {
        parent::set_up();
        $this->reset_dot();
        delete_option( Roster::OPTION );
        delete_option( Roster::TEXT );
        $this->publish_grid();
    }

    /**
     * A plain account with a known login, as the corporate login creates it.
     *
     * @param string $login Login.
     * @return WP_User
     */
    private function account( string $login ): WP_User {
        $id = self::factory()->user->create(
            array(
                'role'       => 'subscriber',
                'user_login' => $login,
            )
        );
        return get_user_by( 'id', $id );
    }

    /**
     * Visit the site as that person: the lists are applied with their own session.
     *
     * @param WP_User $user Person.
     * @return WP_User The same account, read again.
     */
    private function visit( WP_User $user ): WP_User {
        wp_set_current_user( $user->ID );
        Roster::on_visit();
        wp_set_current_user( 0 );
        return get_user_by( 'id', $user->ID );
    }

    /**
     * Quien está en la lista recibe el perfil y el CEP la próxima vez que entra.
     */
    public function test_people_on_a_list_get_the_profile_and_the_cep_when_they_visit() {
        $mentor  = $this->account( 'mentora1' );
        $adviser = $this->account( 'asesor1' );
        Roster::save(
            array(
                'roster_mentor'  => "MENTORA1;90700001\n",
                'roster_adviser' => 'asesor1',
            )
        );

        $this->assertSame( array(), Guard::scope( $mentor->ID )['codes'], 'hasta que entra no tiene nada' );

        $mentor = $this->visit( $mentor );
        $this->assertContains( 'dot_mentor', $mentor->roles );
        $this->assertSame( '90700001', UserScope::cep_code( $mentor->ID ) );
        $this->assertSame( $this->demo_codes_of( '90700001' ), Guard::scope( $mentor->ID )['codes'] );

        $adviser = $this->visit( $adviser );
        $this->assertContains( 'dot_cep_adviser', $adviser->roles );
        $this->assertSame( '', UserScope::assigned_cep( $adviser->ID ), 'sin código en la lista, vale el de su cuenta' );
        $this->assertSame( array(), Guard::scope( $adviser->ID )['codes'], 'y sin CEP no ve ninguno' );
    }

    /**
     * Quien sale de la lista pierde el perfil y el CEP; quien cambia de lista, cambia de perfil.
     */
    public function test_leaving_a_list_takes_the_profile_away() {
        $person = $this->account( 'mentora1' );
        Roster::save( array( 'roster_mentor' => 'mentora1;90700001' ) );
        $this->visit( $person );

        Roster::save( array( 'roster_adviser' => 'mentora1;90700002' ) );
        $person = $this->visit( $person );
        $this->assertNotContains( 'dot_mentor', $person->roles );
        $this->assertContains( 'dot_cep_adviser', $person->roles );
        $this->assertSame( $this->demo_codes_of( '90700002' ), Guard::scope( $person->ID )['codes'] );

        Roster::save( array() );
        $person = $this->visit( $person );
        $this->assertNotContains( 'dot_cep_adviser', $person->roles );
        $this->assertSame( '', UserScope::assigned_cep( $person->ID ) );
        $this->assertSame( array(), Guard::scope( $person->ID )['codes'] );
    }

    /**
     * Los comentarios no cuentan, pero se conservan; y la línea puede llevar el correo de la cuenta.
     */
    public function test_comments_are_kept_and_the_email_also_works() {
        $id     = self::factory()->user->create(
            array(
                'role'       => 'subscriber',
                'user_login' => '99999999z',
                'user_email' => 'persona1@example.org',
            )
        );
        $text   = "# CEP EJEMPLO NORTE\nPERSONA1@example.org;90700001 # Programa A\n\n# Programa B\notra;90700002";
        $result = Roster::save( array( 'roster_mentor' => $text ) );

        $this->assertSame( 2, $result['kept'] );
        $this->assertSame( 0, $result['discarded'] );
        $this->assertSame( $text, Roster::text( 'roster_mentor' ), 'el texto vuelve tal cual se pegó' );

        $person = $this->visit( get_user_by( 'id', $id ) );
        $this->assertContains( 'dot_mentor', $person->roles );
        $this->assertSame( '90700001', UserScope::cep_code( $id ) );

        $other = $this->visit( $this->account( 'persona1' ) );
        $this->assertNotContains( 'dot_mentor', $other->roles, 'el usuario del correo no basta: hace falta el correo entero' );
    }

    /**
     * Quien está en la lista de centros ve solo esos centros, no los de su CEP (ADR-0017).
     */
    public function test_the_centres_list_shows_only_the_assigned_centres() {
        $north  = $this->demo_codes_of( '90700001' );
        $south  = $this->demo_codes_of( '90700002' );
        $person = $this->account( 'asignada' );
        update_user_meta( $person->ID, 'codigo', '90700002' );
        $result = Roster::save(
            array(
                'roster_centres' => 'asignada;' . $north[0] . " # uno\nasignada;" . $south[0] . "\nasignada\nasignada;123",
            )
        );
        $this->assertSame( 1, $result['kept'] );
        $this->assertSame( 2, $result['discarded'], 'sin centro o con un código mal escrito, la línea no vale' );

        $person = $this->visit( $person );
        $this->assertContains( 'dot_mentor', $person->roles );
        $expected = array( $north[0], $south[0] );
        sort( $expected, SORT_STRING );
        $this->assertSame( $expected, Guard::scope( $person->ID )['codes'], 'sus centros, aunque su cuenta sea de un CEP' );
        foreach ( array_slice( $south, 1 ) as $other ) {
            $this->assertFalse( Guard::can_view_centre( $person->ID, $other ) );
        }
        $this->assertSame( 'Mis centros', \Dot\PublicFront\Screen::consultation_label( $person->ID ) );
        $this->assertSame( 'Centros asignados', \Dot\PublicFront\Screen::role_label( $person ), 'en el menú de la cuenta no figura como mentoría' );

        Roster::save( array( 'roster_mentor' => 'otra;90700001' ) );
        $person = $this->visit( $person );
        $this->assertNotContains( 'dot_mentor', $person->roles );
        $this->assertSame( array(), Guard::scope( $person->ID )['codes'], 'fuera de la lista no ve nada' );
    }

    /**
     * Los perfiles dados a mano en Usuarios no los toca la lista.
     */
    public function test_profiles_given_by_hand_are_left_alone() {
        $manual = $this->person( 'dot_mentor', '', '90700003' );
        Roster::save( array( 'roster_mentor' => 'otra;90700001' ) );

        $after = $this->visit( get_user_by( 'id', $manual ) );
        $this->assertContains( 'dot_mentor', $after->roles );
        $this->assertSame( '90700003', UserScope::cep_code( $manual ) );
    }

    /**
     * Las líneas mal escritas se descartan: nunca dan un perfil a medias.
     */
    public function test_malformed_lines_are_discarded() {
        $result = Roster::save(
            array(
                'roster_mentor'  => "bien1;90700001\nmal;123\n;90700001\nbien1;90700002\n  sola  \n\nuna dos tres",
                'roster_adviser' => "bien1\n<script>;90700001",
            )
        );

        $this->assertSame(
            array(
                'bien1' => array(
                    'role'    => 'dot_mentor',
                    'cep'     => '90700001',
                    'centres' => array(),
                ),
                'sola'  => array(
                    'role'    => 'dot_mentor',
                    'cep'     => '',
                    'centres' => array(),
                ),
            ),
            Roster::entries()
        );
        $this->assertSame( 2, $result['kept'] );
        $this->assertSame( 6, $result['discarded'] );
    }

    /**
     * Nadie se apunta solo ni falsifica la marca de la lista.
     */
    public function test_nobody_enrols_themselves() {
        $person = $this->account( 'curiosa' );
        wp_set_current_user( $person->ID );

        update_user_option( $person->ID, Roster::GRANTED, 'dot_programme_manager' );
        $this->assertSame( '', (string) get_user_option( Roster::GRANTED, $person->ID ), 'la marca está bajo el mismo candado que el CEP' );

        try {
            AdminPage::handle_roster(
                array(
                    '_wpnonce'      => wp_create_nonce( AdminPage::ROSTER_NONCE ),
                    'roster_mentor' => 'curiosa;90700001',
                ),
                $person->ID
            );
            $this->fail( 'una cuenta sin permiso ha guardado la lista' );
        } catch ( WPDieException $e ) {
            $this->assertSame( array(), Roster::entries() );
        }

        foreach ( array( 'dot_mentor', 'dot_cep_adviser', 'dot_school_head' ) as $role ) {
            $other = $this->person( $role, '90700001', '90700001' );
            wp_set_current_user( $other );
            try {
                AdminPage::handle_roster(
                    array(
                        '_wpnonce'      => wp_create_nonce( AdminPage::ROSTER_NONCE ),
                        'roster_mentor' => 'curiosa;90700001',
                    ),
                    $other
                );
                $this->fail( 'el perfil ' . $role . ' ha guardado la lista' );
            } catch ( WPDieException $e ) {
                $this->assertSame( array(), Roster::entries() );
            }
            $this->assertArrayNotHasKey( 'mentorias', \Dot\PublicFront\Screen::tabs( $other ) );
        }
    }

    /**
     * Quien responde del programa mantiene las listas desde su pestaña, sin la administración (ADR-0018).
     */
    public function test_the_programme_manager_keeps_the_lists_from_their_tab() {
        $manager = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $manager );
        $base = home_url( '/dotaciones/' );

        $this->assertSame( 'Mentorías', \Dot\PublicFront\Screen::tabs( $manager )['mentorias'] );
        $screen = \Dot\PublicFront\Screen::screen( $manager, array( 'dot_tab' => 'mentorias' ), $base );
        $this->assertSame( 'mentorias', $screen['tab'] );
        $this->assertStringContainsString( 'name="roster_centres"', $screen['body'] );
        $this->assertStringNotContainsString( 'name="credentials"', $screen['body'], 'la credencial de la hoja sigue siendo de la administración' );

        $back = AdminPage::handle_roster(
            array(
                '_wpnonce'       => wp_create_nonce( AdminPage::ROSTER_NONCE ),
                'roster_centres' => 'mentora1;' . $this->demo_codes_of( '90700001' )[0],
                'dot_back'       => \Dot\PublicFront\Screen::url( $base, 'mentorias' ),
            ),
            $manager
        );
        $this->assertStringContainsString( 'dot_tab=mentorias', $back, 'vuelve a su pestaña' );
        $this->assertCount( 1, Roster::entries() );
    }

    /**
     * La administración guarda las listas desde el escritorio y las vuelve a ver.
     */
    public function test_the_administration_saves_the_lists() {
        $admin = $this->person( 'administrator' );
        wp_set_current_user( $admin );

        try {
            AdminPage::handle_roster( array( '_wpnonce' => 'falso' ), $admin );
            $this->fail( 'se ha guardado sin nonce' );
        } catch ( WPDieException $e ) {
            $this->assertSame( array(), Roster::entries() );
        }

        AdminPage::handle_roster(
            array(
                '_wpnonce'       => wp_create_nonce( AdminPage::ROSTER_NONCE ),
                'roster_mentor'  => "mentora1;90700001\nmal;1",
                'roster_adviser' => 'asesor1;90700002',
            ),
            $admin
        );
        $this->assertCount( 2, Roster::entries() );

        $form = AdminPage::roster_form( admin_url() );
        $this->assertStringContainsString( 'mentora1;90700001', $form );
        $this->assertStringContainsString( 'asesor1;90700002', $form );
        $this->assertStringContainsString( '1 línea descartada', $form );
        $this->assertStringContainsString( 'CEP EJEMPLO NORTE', $form, 'los códigos de CEP de la hoja, a mano' );
        $this->assertStringContainsString( 'mal;1', $form, 'lo descartado sigue en el cuadro para corregirlo' );
        $this->assertArrayNotHasKey( 'mal', Roster::entries() );
    }
}
