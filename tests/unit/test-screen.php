<?php
/**
 * Tests for the application document: header, profile, tabs.
 *
 * @package Dot
 */

use Dot\PublicFront\Page;
use Dot\PublicFront\Screen;

/**
 * El documento propio, como en los aplicativos hermanos (ADR-0013).
 */
class Test_Screen extends WP_UnitTestCase {

    use Dot_Fixtures;

    private const BASE = 'http://example.org/dotaciones/';

    /**
     * Clean state with the demo data published.
     */
    public function set_up() {
        parent::set_up();
        $this->reset_dot();
        $this->publish_grid();
    }

    /**
     * Each profile gets its own tabs, in order.
     */
    public function test_tabs_by_profile() {
        $this->assertSame( array( 'consulta', 'sincronizacion', 'mentorias' ), array_keys( Screen::tabs( $this->person( 'administrator' ) ) ) );
        $this->assertSame(
            array(
                'consulta'       => 'Todos los centros',
                'sincronizacion' => 'Sincronización',
                'mentorias'      => 'Mentorías',
            ),
            Screen::tabs( $this->person( 'dot_programme_manager' ) )
        );
        $this->assertSame(
            array( 'consulta' => 'Centros de mi CEP' ),
            Screen::tabs( $this->person( 'dot_mentor', '', '90700001' ) )
        );
        $this->assertSame( 'Centros de mi CEP', Screen::tabs( $this->person( 'dot_cep_adviser' ) )['consulta'] );
        $this->assertSame( 'Mi centro', Screen::tabs( $this->person( 'dot_school_head', '90000001' ) )['consulta'] );
        $this->assertSame( array(), Screen::tabs( $this->person( 'subscriber' ) ), 'sin pestaña de ayuda: la pantalla se explica sola' );
    }

    /**
     * A tab the person does not have falls back to the first one.
     */
    public function test_a_forbidden_tab_falls_back() {
        $mentor = $this->person( 'dot_mentor', '', '90700001' );
        $screen = Screen::screen( $mentor, array( Screen::ARG_TAB => 'sincronizacion' ), self::BASE );

        $this->assertSame( 'consulta', $screen['tab'] );
        $this->assertStringNotContainsString( 'Subir un CSV', $screen['body'] );
        $this->assertSame( 'consulta', Screen::tab( $mentor, 'ayuda' ) );
        $this->assertSame( '', Screen::tab( $this->person( 'subscriber' ), 'consulta' ) );
    }

    /**
     * Each tab has its screen.
     */
    public function test_screens() {
        $manager = $this->person( 'dot_programme_manager' );

        $list = Screen::screen( $manager, array(), self::BASE );
        $this->assertSame( 'Todos los centros', $list['title'] );
        $this->assertStringContainsString( 'Datos actualizados el', $list['subtitle'] );
        $this->assertStringContainsString( 'CENTRO IOTA', $list['body'] );
        $this->assertStringNotContainsString( 'Subir un CSV', $list['body'], 'la sincronización va en su pestaña' );

        $centre = Screen::screen( $manager, array( 'centro' => '90000002' ), self::BASE );
        $this->assertSame( 'CENTRO BETA', $centre['title'] );
        $this->assertStringContainsString( '90000002 · MUNICIPIO A, ISLA UNO · CEP EJEMPLO NORTE', $centre['subtitle'] );

        $sync = Screen::screen( $manager, array( Screen::ARG_TAB => 'sincronizacion' ), self::BASE );
        $this->assertSame( 'Sincronización', $sync['title'] );
        $this->assertStringContainsString( 'Subir un CSV', $sync['body'] );
        $this->assertStringContainsString( 'dot_tab=sincronizacion', $sync['body'], 'vuelve a su pestaña tras sincronizar' );

        $this->assertStringContainsString( '¿Algo no cuadra?', $list['body'], 'lo que decía la ayuda, al pie' );

        $nobody = Screen::screen( $this->person( 'subscriber' ), array(), self::BASE );
        $this->assertSame( Screen::APP_NAME, $nobody['title'], 'sin perfil no hay «Mi centro» que titular' );
        $this->assertStringContainsString( 'no tiene permiso', $nobody['body'] );
    }

    /**
     * The document: header, profile badge, tabs, title and the app inside.
     */
    public function test_the_document() {
        $mentor = $this->person( 'dot_mentor', '', '90700001' );
        wp_update_user(
            array(
                'ID'           => $mentor,
                'display_name' => 'Mentoría de Ejemplo',
            )
        );
        wp_set_current_user( $mentor );

        $html = Screen::document( Screen::screen( $mentor, array(), self::BASE ), self::BASE );

        $this->assertStringStartsWith( '<!doctype html>', $html );
        $this->assertStringContainsString( 'class="dot-top"', $html );
        $this->assertStringContainsString( Screen::APP_NAME, $html );
        $this->assertStringContainsString( '<strong>Mentoría de Ejemplo</strong><small>Mentoría</small>', $html );
        $this->assertStringContainsString( '<h1 class="dot-h1">Centros de mi CEP</h1>', $html );
        $this->assertStringNotContainsString( 'class="dot-nav"', $html, 'con una sola sección no hay pestañas' );
        $this->assertStringNotContainsString( 'dot_tab=', $html );
        $this->assertStringNotContainsString( 'Sincronización', $html );
        $this->assertStringContainsString( 'noindex', $html );
        $this->assertStringContainsString( 'integrity="sha384-', $html, 'Bootstrap con SRI' );
        $this->assertStringContainsString( 'CENTRO GAMMA', $html );
        $this->assertStringNotContainsString( 'CENTRO THETA', $html );
        $this->assertStringNotContainsString( 'Escritorio', $html, 'el menú de la cuenta no ofrece el escritorio a quien no administra' );

        $manager = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $manager );
        $html = Screen::document( Screen::screen( $manager, array(), self::BASE ), self::BASE );
        $this->assertStringContainsString( 'class="dot-nav"', $html );
        $this->assertStringContainsString( 'dotaciones/?dot_tab=sincronizacion', $html );
    }

    /**
     * Labels of each profile in the account menu.
     */
    public function test_role_labels() {
        $this->assertSame( 'Administración', Screen::role_label( get_user_by( 'id', $this->person( 'administrator' ) ) ) );
        $this->assertSame( 'Responsable del programa', Screen::role_label( get_user_by( 'id', $this->person( 'dot_programme_manager' ) ) ) );
        $this->assertSame( 'Asesoría de CEP', Screen::role_label( get_user_by( 'id', $this->person( 'dot_cep_adviser' ) ) ) );
        $this->assertSame( 'Equipo directivo', Screen::role_label( get_user_by( 'id', $this->person( 'dot_school_head' ) ) ) );
        $this->assertSame( 'Sin perfil en el aplicativo', Screen::role_label( get_user_by( 'id', $this->person( 'subscriber' ) ) ) );

        $editor = get_user_by( 'id', $this->person( 'editor' ) );
        $editor->add_cap( 'dot_view_cep_centres' );
        $this->assertSame( 'Mentoría o asesoría', Screen::role_label( $editor ), 'con un rol del sitio, por su capacidad' );
    }

    /**
     * The admin bar shows on the app page only for administration.
     */
    public function test_the_admin_bar() {
        $page = self::factory()->post->create(
            array(
                'post_type'    => 'page',
                'post_content' => '[' . Page::SHORTCODE . ']',
            )
        );
        $this->go_to( get_permalink( $page ) );

        wp_set_current_user( $this->person( 'administrator' ) );
        $this->assertTrue( Screen::show_admin_bar( false ) );

        wp_set_current_user( $this->person( 'dot_mentor' ) );
        $this->assertFalse( Screen::show_admin_bar( true ), 'sin suplantación, una mentoría no la ve' );

        wp_set_current_user( 0 );
        $this->assertFalse( Screen::show_admin_bar( true ) );
    }

    /**
     * Without the standalone document, the shortcode lives in the theme.
     */
    public function test_embedded_mode() {
        add_filter( 'dot_standalone_page', '__return_false' );
        $this->assertFalse( Screen::standalone() );
        wp_set_current_user( $this->person( 'dot_school_head', '90000001' ) );
        $html = do_shortcode( '[' . Page::SHORTCODE . ']' );
        $this->assertStringContainsString( 'dot-embedded', $html );
        $this->assertStringContainsString( 'CENTRO ALFA', $html );
        remove_filter( 'dot_standalone_page', '__return_false' );
        $this->assertTrue( Screen::standalone() );
    }
}
