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
                    'role' => 'dot_mentor',
                    'cep'  => '90700001',
                ),
                'sola'  => array(
                    'role' => 'dot_mentor',
                    'cep'  => '',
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

        $manager = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $manager );
        try {
            AdminPage::handle_roster(
                array(
                    '_wpnonce'      => wp_create_nonce( AdminPage::ROSTER_NONCE ),
                    'roster_mentor' => 'curiosa;90700001',
                ),
                $manager
            );
            $this->fail( 'un responsable ha guardado la lista' );
        } catch ( WPDieException $e ) {
            $this->assertSame( array(), Roster::entries() );
        }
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
        $this->assertStringNotContainsString( 'mal;1', $form );
    }
}
