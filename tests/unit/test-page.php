<?php
/**
 * Tests for the consultation screen.
 *
 * @package Dot
 */

use Dot\PublicFront\Page;
use Dot\PublicFront\Views;
use Dot\Source\DemoSource;

/**
 * La pantalla de consulta: lo que no está en el ámbito no llega al HTML.
 */
class Test_Page extends WP_UnitTestCase {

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
     * Render the screen for a user and a query.
     *
     * @param int                  $user  User.
     * @param array<string, mixed> $query Query.
     * @return string
     */
    private function html( int $user, array $query = array() ): string {
        wp_set_current_user( $user );
        return Views::page( Page::model( $user, $query, self::BASE ) );
    }

    /**
     * Names of invented centres outside a set of codes.
     *
     * @param string[] $allowed Codes that may appear.
     * @return string[]
     */
    private function foreign_names( array $allowed ): array {
        $names = array();
        foreach ( DemoSource::centres() as $code => $centre ) {
            if ( ! in_array( (string) $code, $allowed, true ) ) {
                $names[] = $centre[4];
            }
        }
        return $names;
    }

    /**
     * Sin sesión, la invitación a entrar y ningún dato.
     */
    public function test_anonymous_gets_a_login_link() {
        $html = $this->html( 0 );
        $this->assertStringContainsString( 'Iniciar sesión', $html );
        $this->assertStringContainsString( 'wp-login.php', $html );
        foreach ( $this->foreign_names( array() ) as $name ) {
            $this->assertStringNotContainsString( $name, $html );
        }
    }

    /**
     * Sin permisos, un aviso y ningún dato, aunque pida un centro.
     */
    public function test_without_permission_nothing_is_shown() {
        $html = $this->html( $this->person( 'subscriber', '90000001' ), array( 'centro' => '90000001' ) );
        $this->assertStringContainsString( 'no tiene permiso', $html );
        $this->assertStringNotContainsString( 'CENTRO ALFA', $html );
        $this->assertStringNotContainsString( 'Sincronización de las dotaciones', $html );
    }

    /**
     * El equipo directivo entra directamente en la ficha de su centro.
     */
    public function test_a_school_head_lands_on_their_centre() {
        $user  = $this->person( 'dot_school_head', '90000001' );
        $model = Page::model( $user, array(), self::BASE );

        $this->assertSame( 'centre', $model['state'] );
        $this->assertSame( '90000001', $model['centre']['code'] );
        $this->assertFalse( $model['can_back'], 'no hay lista a la que volver' );

        $html = $this->html( $user );
        $this->assertStringContainsString( 'CENTRO ALFA', $html );
        $this->assertStringContainsString( 'Kit de iniciación', $html );
        $this->assertStringNotContainsString( 'Buscar por nombre', $html, 'sin filtros: solo tiene un centro' );
        foreach ( $this->foreign_names( array( '90000001' ) ) as $name ) {
            $this->assertStringNotContainsString( $name, $html );
        }
    }

    /**
     * Pedir otro centro por la URL no lo enseña.
     */
    public function test_a_school_head_cannot_open_another_centre_by_url() {
        $user = $this->person( 'dot_school_head', '90000001' );
        foreach ( array( '90000002', '90000008', '90000002 ', array( '90000002' ), '90000001 OR 1=1', '../90000002' ) as $centro ) {
            $model = Page::model( $user, array( 'centro' => $centro ), self::BASE );
            $this->assertNotSame( '90000002', $model['centre']['code'] ?? '', wp_json_encode( $centro ) );
            $this->assertNotSame( '90000008', $model['centre']['code'] ?? '' );
            $html = Views::page( $model );
            $this->assertStringNotContainsString( 'CENTRO BETA', $html );
            $this->assertStringNotContainsString( 'CENTRO THETA', $html );
        }
    }

    /**
     * Pedir un centro ajeno y uno inexistente dan el mismo aviso.
     */
    public function test_foreign_and_missing_centres_look_the_same() {
        $user    = $this->person( 'dot_mentor', '', '90700001' );
        $foreign = Page::model( $user, array( 'centro' => '90000008' ), self::BASE );
        $missing = Page::model( $user, array( 'centro' => '90009999' ), self::BASE );

        $this->assertSame( 'list', $foreign['state'] );
        $this->assertSame( $foreign['notices'], $missing['notices'] );
    }

    /**
     * La mentoría ve la lista de su CEP y nada de otros.
     */
    public function test_a_mentor_sees_the_list_of_their_cep() {
        $user  = $this->person( 'dot_mentor', '', '90700001' );
        $codes = $this->demo_codes_of( '90700001' );
        $model = Page::model( $user, array(), self::BASE );

        $this->assertSame( 'list', $model['state'] );
        $this->assertEqualsCanonicalizing( $codes, array_map( 'strval', array_keys( $model['rows'] ) ) );
        $this->assertSame( count( $codes ), $model['scope_size'] );

        $html = $this->html( $user );
        $this->assertStringContainsString( 'Buscar por nombre', $html );
        $this->assertStringNotContainsString( 'id="dot-cep"', $html, 'un solo CEP: sin filtro de CEP' );
        $this->assertStringNotContainsString( 'id="dot-isla"', $html, 'una sola isla: sin filtro de isla' );
        foreach ( $this->foreign_names( $codes ) as $name ) {
            $this->assertStringNotContainsString( $name, $html );
        }

        $centre = Page::model( $user, array( 'centro' => '90000002' ), self::BASE );
        $this->assertSame( 'centre', $centre['state'] );
        $this->assertTrue( $centre['can_back'] );
    }

    /**
     * Los filtros no amplían el ámbito: un CEP ajeno en la URL se ignora.
     */
    public function test_filters_cannot_widen_the_scope() {
        $user  = $this->person( 'dot_mentor', '', '90700001' );
        $model = Page::model(
            $user,
            array(
                'cep'  => '90700003',
                'isla' => 'ISLA DOS',
                'q'    => '90',
            ),
            self::BASE
        );

        $this->assertSame( '', $model['filters']['cep'] );
        $this->assertSame( '', $model['filters']['isla'] );
        $this->assertEqualsCanonicalizing( $this->demo_codes_of( '90700001' ), array_map( 'strval', array_keys( $model['rows'] ) ) );
    }

    /**
     * El responsable ve todo, busca por nombre y por código y filtra.
     */
    public function test_a_programme_manager_searches_and_filters() {
        $user = $this->person( 'dot_programme_manager' );

        $all = Page::model( $user, array(), self::BASE );
        $this->assertSame( count( DemoSource::centres() ), $all['total'] );
        $this->assertCount( 3, $all['ceps'] );
        $this->assertCount( 2, $all['islands'] );

        $by_name = Page::model( $user, array( 'q' => 'iota' ), self::BASE );
        $this->assertSame( array( '90000009' ), array_map( 'strval', array_keys( $by_name['rows'] ) ), 'sin mayúsculas' );

        $by_code = Page::model( $user, array( 'q' => '90000004' ), self::BASE );
        $this->assertSame( array( '90000004' ), array_map( 'strval', array_keys( $by_code['rows'] ) ) );

        $by_accent = Page::model( $user, array( 'q' => 'montana' ), self::BASE );
        $this->assertSame( array( '90000010' ), array_map( 'strval', array_keys( $by_accent['rows'] ) ), 'sin tildes' );

        $by_cep = Page::model( $user, array( 'cep' => '90700002' ), self::BASE );
        $this->assertEqualsCanonicalizing( $this->demo_codes_of( '90700002' ), array_map( 'strval', array_keys( $by_cep['rows'] ) ) );

        $by_island = Page::model( $user, array( 'isla' => 'ISLA DOS' ), self::BASE );
        $this->assertSame( 4, $by_island['total'] );

        $nothing = $this->html( $user, array( 'q' => 'no existe' ) );
        $this->assertStringContainsString( 'Ningún centro coincide', $nothing );

        $html = $this->html( $user );
        $this->assertStringContainsString( 'id="dot-cep"', $html );
        $this->assertStringContainsString( 'Sincronización de las dotaciones', $html );
        $this->assertStringContainsString( 'Importar CSV', $html );
    }

    /**
     * La lista se pagina cuando es larga.
     */
    public function test_long_lists_are_paginated() {
        $centres = array();
        for ( $i = 1; $i <= 60; $i++ ) {
            $centres[ sprintf( '9%07d', $i ) ] = array( sprintf( 'CENTRO %02d', $i ), '90700001 - CEP', 'ISLA', 1, 0 );
        }
        $this->publish_grid( $this->grid( $centres ) );
        $user = $this->person( 'dot_programme_manager' );

        $first = Page::model( $user, array(), self::BASE );
        $this->assertSame( 3, $first['pages'] );
        $this->assertCount( Page::PER_PAGE, $first['rows'] );

        $last = Page::model( $user, array( 'pagina' => '99' ), self::BASE );
        $this->assertSame( 3, $last['page'] );
        $this->assertCount( 10, $last['rows'] );
        $this->assertStringContainsString( 'aria-current="page"', Views::page( $last ) );
    }

    /**
     * Cero y sin dato son cosas distintas también en pantalla.
     */
    public function test_zero_and_missing_are_shown_differently() {
        $user = $this->person( 'dot_programme_manager' );

        $zero = $this->html( $user, array( 'centro' => '90000007' ) );
        $this->assertStringContainsString( 'no tiene material asignado', $zero );
        $this->assertStringContainsString( '<strong>0</strong>', $zero );

        $missing = $this->html( $user, array( 'centro' => '90000011' ) );
        $this->assertStringContainsString( 'no tiene datos de este centro', $missing );
        $this->assertStringContainsString( 'Sin dato', $missing );
        $this->assertStringContainsString( 'Sin CEP asignado', $missing );
    }

    /**
     * Lo que viene de la hoja se escapa.
     */
    public function test_sheet_content_is_escaped() {
        $this->publish_grid(
            $this->grid(
                array(
                    '90000001' => array( '<script>alert(1)</script> CENTRO', '90700001 - CEP "<b>"', 'ISLA<img src=x>', 1, 2 ),
                    '90000002' => array( 'CENTRO B', '90700001 - CEP', 'ISLA', 1, 2 ),
                )
            )
        );
        $user = $this->person( 'dot_programme_manager' );
        foreach ( array( array(), array( 'centro' => '90000001' ), array( 'q' => '<script>' ) ) as $query ) {
            $html = $this->html( $user, $query );
            $this->assertStringNotContainsString( '<script>', $html );
            $this->assertStringNotContainsString( '<img', $html );
            $this->assertStringNotContainsString( '<b>', $html );
        }
    }

    /**
     * El shortcode está registrado y la página se protege de las cachés.
     */
    public function test_the_shortcode_renders_and_the_page_is_protected() {
        $this->assertTrue( shortcode_exists( Page::SHORTCODE ) );
        $page = self::factory()->post->create(
            array(
                'post_type'    => 'page',
                'post_content' => '[' . Page::SHORTCODE . ']',
            )
        );
        $this->go_to( get_permalink( $page ) );
        $this->assertTrue( Page::is_app_page() );

        wp_set_current_user( $this->person( 'dot_school_head', '90000001' ) );
        $html = do_shortcode( '[' . Page::SHORTCODE . ']' );
        $this->assertStringContainsString( 'dot-app', $html );
        $this->assertTrue( wp_style_is( 'dot-app', 'enqueued' ) );

        Page::protect();
        $this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
        $this->assertNotFalse( has_filter( 'wp_robots', 'wp_robots_no_robots' ) );

        $this->go_to( home_url( '/' ) );
        $this->assertFalse( Page::is_app_page() );
    }
}
