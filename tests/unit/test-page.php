<?php
/**
 * Tests for the consultation screen.
 *
 * @package Dot
 */

use Dot\PublicFront\Page;
use Dot\PublicFront\Views;
use Dot\Repository\Store;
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
        $this->assertStringNotContainsString( 'id="dot-q"', $html, 'sin filtros: solo tiene un centro' );
        foreach ( $this->foreign_names( array( '90000001' ) ) as $name ) {
            $this->assertStringNotContainsString( $name, $html );
        }
    }

    /**
     * La ficha enseña primero lo que el centro recibe, y aparte lo que no.
     */
    public function test_the_centre_shows_what_it_gets_first() {
        $user     = $this->person( 'dot_school_head', '90000001' );
        $html     = $this->html( $user );
        $centre   = Store::snapshot()['centres']['90000001'];
        $assigned = count( array_filter( $centre['quantities'] ) );

        $this->assertGreaterThan( 1, $assigned );
        $this->assertLessThan( count( $centre['quantities'] ), $assigned, 'la demostración le deja algún material sin asignar' );
        $this->assertSame( $assigned, substr_count( $html, 'class="dot-item"' ), 'una tarjeta por material que recibe' );
        $this->assertStringContainsString( 'Su centro recibe <strong>' . $assigned . ' materiales</strong>', $html );
        $this->assertStringContainsString( '<h3 class="dot-item-name">Robi Mini</h3>', $html, 'el modelo, que es por lo que se conoce el material' );
        $this->assertStringContainsString( '<p class="dot-item-desc">Kit de iniciación</p>', $html );
        $this->assertStringNotContainsString( 'Criterio de reparto', $html, 'el criterio de reparto no se enseña' );
        $this->assertStringNotContainsString( 'Criterio de reparto inventado', $html );
        $this->assertStringContainsString( 'no se asignan a este centro', $html );
        $this->assertStringNotContainsString( 'Datos del centro', $html );
        $this->assertStringNotContainsString( 'Lote', $html );
        $this->assertStringNotContainsString( 'Sin dato', $html, 'solo se dice cuando ocurre' );

        $mentor = $this->html( $this->person( 'dot_mentor', '', '90700001' ), array( 'centro' => '90000001' ) );
        $this->assertStringContainsString( 'Este centro recibe', $mentor );
        $this->assertStringContainsString( 'Volver a la lista de centros', $mentor );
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
        $this->assertSame( count( $codes ), $model['total'] );

        $html = $this->html( $user );
        $this->assertStringContainsString( 'Buscar un centro', $html );
        $this->assertStringNotContainsString( 'Todos los CEP', $html, 'un solo CEP: nada que elegir' );
        $this->assertStringNotContainsString( 'Todas las islas', $html, 'una sola isla: nada que elegir' );
        foreach ( $this->foreign_names( $codes ) as $name ) {
            $this->assertStringNotContainsString( $name, $html );
        }

        $centre = Page::model( $user, array( 'centro' => '90000002' ), self::BASE );
        $this->assertSame( 'centre', $centre['state'] );
        $this->assertTrue( $centre['can_back'] );
    }

    /**
     * La lista es una tabla de centros por materiales, con sus totales.
     */
    public function test_the_list_is_a_table_of_centres_by_materials() {
        $user     = $this->person( 'dot_mentor', '', '90700001' );
        $codes    = $this->demo_codes_of( '90700001' );
        $model    = Page::model( $user, array(), self::BASE );
        $snapshot = Store::snapshot();

        $this->assertSame( $snapshot['centres']['90000002']['quantities'], $model['rows']['90000002']['quantities'] );
        $expected = 0;
        foreach ( $codes as $code ) {
            $expected += (int) ( $snapshot['centres'][ $code ]['quantities']['L1P1'] ?? 0 );
        }
        $this->assertSame( $expected, $model['totals']['L1P1'] );

        $html = $this->html( $user );
        $this->assertMatchesRegularExpression( '~<th scope="col" class="dot-qty" title="Kit de iniciación"><a href="[^"]+">Robi Mini</a></th>~', $html );
        $this->assertStringContainsString( '<tfoot>', $html );
        $this->assertSame( count( $codes ), substr_count( $html, '<option value="CENTRO' ) + substr_count( $html, '<option value="OFICINA' ), 'el autocompletado solo ofrece sus centros' );
        $this->assertStringContainsString( 'id="dot-municipio"', $html, 'su CEP tiene más de un municipio' );
        $this->assertStringNotContainsString( 'tipos de material', $html );
    }

    /**
     * Se filtra por municipio y por material, y el CEP acota los municipios.
     */
    public function test_filtering_by_municipality_and_material() {
        $user     = $this->person( 'dot_programme_manager' );
        $snapshot = Store::snapshot();

        $town = Page::model( $user, array( 'municipio' => 'MUNICIPIO B' ), self::BASE );
        $this->assertEqualsCanonicalizing( array( '90000003', '90000004' ), array_map( 'strval', array_keys( $town['rows'] ) ) );

        $with = array();
        foreach ( $snapshot['centres'] as $code => $centre ) {
            if ( ( $centre['quantities']['L5P1'] ?? 0 ) > 0 ) {
                $with[] = (string) $code;
            }
        }
        $this->assertGreaterThan( 1, count( $with ) );
        $this->assertLessThan( count( $snapshot['centres'] ), count( $with ) );

        $material = Page::model( $user, array( 'material' => 'L5P1' ), self::BASE );
        $this->assertEqualsCanonicalizing( $with, array_map( 'strval', array_keys( $material['rows'] ) ) );

        $html = $this->html( $user, array( 'material' => 'L5P1' ) );
        $this->assertStringContainsString( count( $with ) . ' centros reciben Láser Uno', $html );
        $this->assertStringContainsString( 'aria-current="true"', $html, 'el material elegido queda marcado' );
        $this->assertStringContainsString( 'class="dot-qty is-on"', $html, 'y su columna, resaltada' );
        $this->assertStringContainsString( 'name="material" value="L5P1"', $html, 'buscar conserva el material' );

        $cep = Page::model( $user, array( 'cep' => '90700003' ), self::BASE );
        $this->assertSame( array( 'MUNICIPIO E', 'MUNICIPIO F' ), array_keys( $cep['municipalities'] ) );
    }

    /**
     * Los filtros van encadenados: la isla acota los CEP, y el CEP los municipios.
     */
    public function test_the_filters_are_chained() {
        $user = $this->person( 'dot_programme_manager' );
        $keys = static function ( array $options ) {
            return array_map( 'strval', array_keys( $options ) );
        };

        $island = Page::model( $user, array( 'isla' => 'ISLA DOS' ), self::BASE );
        $this->assertSame( array( '90700003' ), $keys( $island['ceps'] ), 'solo los CEP de esa isla' );
        $this->assertSame( array( 'MUNICIPIO E', 'MUNICIPIO F' ), $keys( $island['municipalities'] ) );

        $other = Page::model(
            $user,
            array(
                'isla' => 'ISLA UNO',
                'cep'  => '90700003',
            ),
            self::BASE
        );
        $this->assertSame( '', $other['filters']['cep'], 'un CEP de otra isla se ignora' );
        $this->assertSame( 8, $other['total'] );

        $town = Page::model(
            $user,
            array(
                'isla'      => 'ISLA UNO',
                'cep'       => '90700002',
                'municipio' => 'MUNICIPIO A',
            ),
            self::BASE
        );
        $this->assertSame( '', $town['filters']['municipio'], 'un municipio de otro CEP se ignora' );
        $this->assertEqualsCanonicalizing( $this->demo_codes_of( '90700002' ), $keys( $town['rows'] ) );

        $html  = $this->html( $user );
        $order = array_map(
            static function ( $id ) use ( $html ) {
                return strpos( $html, 'id="' . $id . '"' );
            },
            array( 'dot-isla', 'dot-cep', 'dot-municipio', 'dot-q' )
        );
        $this->assertNotContains( false, $order );
        $sorted = $order;
        sort( $sorted );
        $this->assertSame( $sorted, $order, 'isla, CEP, municipio y, al final, el texto' );
    }

    /**
     * Lo que no se puede elegir sale ya elegido: la isla y el CEP de una mentoría o una asesoría.
     */
    public function test_a_single_choice_comes_already_selected() {
        foreach ( array(
            'dot_mentor'      => array( '90700001', 'CEP EJEMPLO NORTE' ),
            'dot_cep_adviser' => array( '90700002', 'CEP EJEMPLO SUR' ),
        ) as $role => $cep ) {
            $user  = $this->person( $role, '', $cep[0] );
            $model = Page::model( $user, array( 'cep' => $cep[0] ), self::BASE );
            $this->assertSame( array( 'isla', 'cep' ), $model['fixed'], $role );
            $this->assertSame( '', $model['filters']['cep'], 'pedir el propio CEP no añade un filtro' );

            $html = $this->html( $user );
            $this->assertMatchesRegularExpression( '~<select[^>]* id="dot-isla"[^>]* disabled[^>]*><option[^>]*>ISLA UNO</option></select>~', $html, $role );
            $this->assertMatchesRegularExpression( '~<select[^>]* id="dot-cep"[^>]* disabled[^>]*><option[^>]*>[^<]*' . $cep[1] . '</option></select>~', $html, $role );
            $this->assertMatchesRegularExpression( '~<select[^>]* id="dot-municipio" name="municipio"><option value="">Todos los municipios</option>~', $html, 'el municipio sí se elige' );
            $this->assertStringNotContainsString( 'Quitar filtros', $html );
            $this->assertStringNotContainsString( 'value="' . $cep[0] . '"', $html, 'lo que sale ya elegido va sin su código' );
        }

        // En la ISLA DOS hay un centro sin CEP: elegir el único CEP sí cambia la lista.
        $manager = $this->person( 'dot_programme_manager' );
        $model   = Page::model( $manager, array( 'isla' => 'ISLA DOS' ), self::BASE );
        $this->assertSame( array(), $model['fixed'] );
        $this->assertStringContainsString( 'Todos los CEP', $this->html( $manager, array( 'isla' => 'ISLA DOS' ) ) );
    }

    /**
     * La tabla se ordena por cualquier columna, y volver a pulsarla invierte el orden.
     */
    public function test_the_table_sorts_by_any_column() {
        $user = $this->person( 'dot_programme_manager' );

        $default = Page::model( $user, array(), self::BASE );
        $this->assertSame(
            array(
                'by'  => 'nombre',
                'dir' => 'asc',
            ),
            $default['sort']
        );
        $this->assertSame( 'CENTRO ALFA', reset( $default['rows'] )['name'] );

        $z_to_a = Page::model(
            $user,
            array(
                'orden' => 'nombre',
                'dir'   => 'desc',
            ),
            self::BASE
        );
        $this->assertSame( 'UNIDAD SIN ÁMBITO', reset( $z_to_a['rows'] )['name'] );

        $quantity = static function ( $row ) {
            return $row['quantities']['L5P1'] ?? -1;
        };
        $most     = array_map( $quantity, array_values( Page::model( $user, array( 'orden' => 'L5P1' ), self::BASE )['rows'] ) );
        $sorted   = $most;
        rsort( $sorted );
        $this->assertSame( $sorted, $most, 'de más a menos al primer clic' );
        $this->assertGreaterThan( 0, $most[0] );
        $this->assertSame( -1, end( $most ), 'el centro sin dato, detrás de los ceros' );

        $least = array_map(
            $quantity,
            array_values(
                Page::model(
                    $user,
                    array(
                        'orden' => 'L5P1',
                        'dir'   => 'asc',
                    ),
                    self::BASE
                )['rows']
            )
        );
        $this->assertSame( array_reverse( $sorted ), $least );

        $bogus = Page::model(
            $user,
            array(
                'orden' => 'NOPE',
                'dir'   => array( 'x' ),
            ),
            self::BASE
        );
        $this->assertSame( $default['sort'], $bogus['sort'], 'una columna que no existe no ordena' );

        $html = $this->html(
            $user,
            array(
                'orden'     => 'L5P1',
                'municipio' => 'MUNICIPIO B',
            )
        );
        $this->assertMatchesRegularExpression( '~title="Cortadora" aria-sort="descending"><a href="[^"]*municipio=MUNICIPIO%20B[^"]*orden=L5P1&#038;dir=asc[^"]*">Láser Uno</a>~', $html, 'la columna ordenada lo dice y su enlace invierte el orden sin perder el filtro' );
        $this->assertMatchesRegularExpression( '~<a href="[^"]*orden=L1P1&#038;dir=desc[^"]*">Robi Mini</a>~', $html );
        $this->assertMatchesRegularExpression( '~<a href="[^"]*orden=nombre&#038;dir=asc[^"]*">Centro</a>~', $html );
        $this->assertStringContainsString( 'name="orden" value="L5P1"', $html, 'buscar conserva el orden' );
        $this->assertMatchesRegularExpression( '~class="dot-chip[^>]*href="[^"]*orden=L5P1~', $html, 'elegir material, también' );
    }

    /**
     * Una casilla esconde los centros que no reciben nada.
     */
    public function test_centres_without_allocation_can_be_hidden() {
        $user = $this->person( 'dot_programme_manager' );

        $all = Page::model( $user, array(), self::BASE );
        $this->assertSame( 2, $all['without'], 'el centro con todo a cero y el que no tiene datos' );
        $this->assertStringContainsString( 'Ocultar centros sin dotación (2)', $this->html( $user ) );
        $this->assertStringNotContainsString( "checked='checked'", $this->html( $user ) );

        $some = Page::model( $user, array( 'dotados' => '1' ), self::BASE );
        $this->assertSame( count( $all['rows'] ) - 2, $some['total'] );
        $this->assertArrayNotHasKey( '90000007', $some['rows'] );
        $this->assertArrayNotHasKey( '90000011', $some['rows'] );
        $this->assertSame( $all['totals'], $some['totals'], 'los que se esconden no sumaban nada' );

        $html = $this->html( $user, array( 'dotados' => '1' ) );
        $this->assertStringContainsString( "name=\"dotados\" value=\"1\" checked='checked'", $html );
        $this->assertStringNotContainsString( 'CENTRO ETA', $html );
        $this->assertStringContainsString( 'Quitar filtros', $html );

        foreach ( array( 'si', '0', array( '1' ) ) as $value ) {
            $this->assertSame( '', Page::model( $user, array( 'dotados' => $value ), self::BASE )['filters']['dotados'], wp_json_encode( $value ) );
        }

        $mentor = $this->person( 'dot_mentor', '', '90700001' );
        $this->assertStringNotContainsString( 'id="dot-dotados"', $this->html( $mentor ), 'en su CEP todos reciben algo: la casilla sobra' );
    }

    /**
     * Los filtros no amplían el ámbito: un CEP ajeno en la URL se ignora.
     */
    public function test_filters_cannot_widen_the_scope() {
        $user  = $this->person( 'dot_mentor', '', '90700001' );
        $model = Page::model(
            $user,
            array(
                'cep'       => '90700003',
                'isla'      => 'ISLA DOS',
                'municipio' => 'MUNICIPIO E',
                'material'  => 'L9P9',
                'q'         => '90',
            ),
            self::BASE
        );

        $this->assertSame( '', $model['filters']['cep'] );
        $this->assertSame( '', $model['filters']['isla'] );
        $this->assertSame( '', $model['filters']['municipio'] );
        $this->assertSame( '', $model['filters']['material'] );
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
        $this->assertCount( 6, $all['municipalities'] );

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
     * La lista sale entera: el total y el autocompletado cuentan con todos.
     */
    public function test_long_lists_are_not_paginated() {
        $centres = array();
        for ( $i = 1; $i <= 60; $i++ ) {
            $centres[ sprintf( '9%07d', $i ) ] = array( sprintf( 'CENTRO %02d', $i ), '90700001 - CEP', 'ISLA', 1, 0 );
        }
        $this->publish_grid( $this->grid( $centres ) );
        $user = $this->person( 'dot_programme_manager' );

        $model = Page::model( $user, array( 'pagina' => '2' ), self::BASE );
        $this->assertCount( 60, $model['rows'] );
        $this->assertSame( 60, $model['totals']['L1'] );
        $this->assertStringNotContainsString( 'pagination', Views::page( $model ) );
    }

    /**
     * Cero y sin dato son cosas distintas también en pantalla.
     */
    public function test_zero_and_missing_are_shown_differently() {
        $user = $this->person( 'dot_programme_manager' );

        $zero = $this->html( $user, array( 'centro' => '90000007' ) );
        $this->assertStringContainsString( 'no tiene material asignado', $zero );
        $this->assertStringNotContainsString( 'class="dot-item"', $zero );

        $missing = $this->html( $user, array( 'centro' => '90000011' ) );
        $this->assertStringContainsString( 'no tiene datos de este centro', $missing );
        $this->assertStringContainsString( 'Sin dato', $missing );
        $this->assertStringContainsString( 'Sin CEP asignado', $missing );

        $list = $this->html( $user );
        $this->assertStringContainsString( '<td class="dot-qty is-zero">0</td>', $list );
        $this->assertStringContainsString( '<abbr title="Sin dato en la hoja">?</abbr>', $list );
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
        $manifest = wp_json_file_decode( dirname( __DIR__, 2 ) . '/snippet-app.json' );
        $this->assertContains( Page::class, $manifest->check->classes );
        $this->assertContains( Page::SHORTCODE, $manifest->check->shortcodes );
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
