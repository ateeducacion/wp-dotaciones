<?php
/**
 * Tests for codes, the grid parser and the CSV source.
 *
 * @package Dot
 */

use Dot\Domain\Codes;
use Dot\Source\CsvSource;
use Dot\Source\DemoSource;
use Dot\Sync\GridParser;
use Dot\Sync\SyncException;

/**
 * La importación: de la rejilla de celdas a una instantánea validada.
 */
class Test_Import extends WP_UnitTestCase {

    use Dot_Fixtures;

    /**
     * Los códigos se guardan como cadena de ocho cifras y conservan los ceros.
     */
    public function test_centre_codes_keep_leading_zeros() {
        $this->assertSame( '90000011', Codes::centre( 90000011 ) );
        $this->assertSame( '90000011', Codes::centre( 90000011.0 ) );
        $this->assertSame( '03500001', Codes::centre( '03500001' ), 'una cadena con cero inicial se conserva' );
        $this->assertSame( '03500001', Codes::centre( 3500001 ), 'un número de siete cifras perdió su cero' );
        $this->assertSame( '', Codes::centre( '3500001' ), 'una cadena de siete cifras no se adivina' );
        $this->assertSame( '', Codes::centre( '3500001A' ) );
        $this->assertSame( '', Codes::centre( -90000011 ) );
        $this->assertSame( '', Codes::centre( 90000011.5 ) );
        $this->assertSame( '', Codes::centre( null ) );
        $this->assertSame( '', Codes::centre( array( '90000011' ) ) );
        $this->assertSame( '90000012', Codes::centre( ' 90000012 ' ) );
    }

    /**
     * El ámbito de CEP se parte en código y nombre; «Sin ámbito» no es un CEP.
     */
    public function test_cep_labels_are_split() {
        $this->assertSame(
            array(
                'code' => '90700001',
                'name' => 'CEP EJEMPLO NORTE',
            ),
            Codes::cep( '90700001 -  CEP   EJEMPLO NORTE' )
        );
        $this->assertSame( '90700001', Codes::cep( '90700001' )['code'] );
        $this->assertSame( '', Codes::cep( 'Sin ámbito' )['code'] );
        $this->assertSame( '', Codes::cep( '' )['code'] );
        $this->assertSame( 'tipo de dotacion', Codes::fold( 'Tipo de  dotación (esto es una categoría)' ) );
    }

    /**
     * La rejilla de demostración se importa entera y solo con su programa.
     */
    public function test_the_demo_grid_parses() {
        $parsed = GridParser::parse( DemoSource::grid(), 'PROG-DEMO' );

        $this->assertTrue( $parsed['ok'], implode( ' ', $parsed['errors'] ) );
        $snapshot = $parsed['snapshot'];
        $this->assertSame( array_keys( DemoSource::lines() ), array_keys( $snapshot['lines'] ), 'solo las líneas del programa, sin la cancelada ni la de otro programa' );
        $this->assertCount( count( DemoSource::centres() ), $snapshot['centres'] );
        $this->assertSame( 'Equipamiento', $snapshot['lines']['L1P1']['device'] );
        $this->assertSame( 'Previsto', $snapshot['lines']['L1P1']['status'] );
        $this->assertSame( '2025', $snapshot['lines']['L1P1']['year'] );

        $centre = $snapshot['centres']['90000001'];
        $this->assertSame( '90000001', $centre['code'] );
        $this->assertSame( 'CENTRO ALFA', $centre['name'] );
        $this->assertSame( '90700001', $centre['cep'] );
        $this->assertSame( 'CEP EJEMPLO NORTE', $centre['cep_name'] );
        $this->assertSame( 'ISLA UNO', $centre['island'] );
        $this->assertArrayNotHasKey( 'row', $centre, 'la fila de la hoja no es un identificador y no se guarda' );

        $this->assertSame( '', $snapshot['centres']['90000011']['cep'], '«Sin ámbito»' );
        $this->assertSame( array(), $snapshot['centres']['90000011']['quantities'], 'celdas vacías: sin datos' );
        $this->assertSame( array( 0 ), array_values( array_unique( $snapshot['centres']['90000007']['quantities'] ) ), 'ceros: dato, no ausencia' );
        $this->assertNotEmpty( $parsed['warnings'], 'avisa de la línea cancelada y del centro sin CEP' );
        $this->assertSame( 64, strlen( $snapshot['hash'] ) );
        $this->assertSame( count( DemoSource::centres() ), $snapshot['stats']['centres'] );
    }

    /**
     * Importar dos veces lo mismo da la misma instantánea.
     */
    public function test_parsing_is_deterministic() {
        $this->assertSame(
            GridParser::parse( DemoSource::grid(), 'PROG-DEMO' )['snapshot']['hash'],
            GridParser::parse( DemoSource::grid(), 'PROG-DEMO' )['snapshot']['hash']
        );
    }

    /**
     * Sin la cabecera de los centros la hoja no se importa.
     */
    public function test_a_grid_without_the_centre_header_fails() {
        $grid = DemoSource::grid();
        foreach ( $grid as $i => $row ) {
            if ( 'CodCentro' === ( $row[0] ?? '' ) ) {
                $grid[ $i ][0] = 'Código';
            }
        }
        $parsed = GridParser::parse( $grid, 'PROG-DEMO' );
        $this->assertFalse( $parsed['ok'] );
        $this->assertNull( $parsed['snapshot'] );
        $this->assertStringContainsString( 'CodCentro', $parsed['errors'][0] );
    }

    /**
     * Si cambia el nombre de una columna obligatoria, se para y lo dice.
     */
    public function test_a_renamed_required_column_fails() {
        $grid = $this->grid( array( '90000001' => array( 'CENTRO A', '90700001 - CEP', 'ISLA', 1, 2 ) ) );

        $grid[5][3] = 'CEP';
        $parsed     = GridParser::parse( $grid, 'PROG-DEMO' );
        $this->assertFalse( $parsed['ok'] );
        $this->assertStringContainsString( 'Ámbito de CEP', $parsed['errors'][0] );

        $grid       = $this->grid( array( '90000001' => array( 'CENTRO A', '90700001 - CEP', 'ISLA', 1, 2 ) ) );
        $grid[3][0] = 'Programa';
        $parsed     = GridParser::parse( $grid, 'PROG-DEMO' );
        $this->assertFalse( $parsed['ok'] );
        $this->assertStringContainsString( 'Proyecto/Programa', $parsed['errors'][0] );
    }

    /**
     * Sin columnas del programa no hay nada que importar.
     */
    public function test_a_grid_without_the_programme_fails() {
        $parsed = GridParser::parse( $this->grid( array( '90000001' => array( 'CENTRO A', '90700001 - CEP', 'ISLA', 1, 2 ) ) ), 'OTRO' );
        $this->assertFalse( $parsed['ok'] );
        $this->assertStringContainsString( 'OTRO', $parsed['errors'][0] );
        $this->assertFalse( GridParser::parse( $this->grid( array() ), 'PROG-DEMO' )['ok'], 'sin centros tampoco' );
        $this->assertFalse( GridParser::parse( array(), 'PROG-DEMO' )['ok'], 'ni una rejilla vacía' );
    }

    /**
     * Un centro repetido para la importación: no se sabe cuál vale.
     */
    public function test_duplicate_centres_fail() {
        $grid   = $this->grid( array( '90000001' => array( 'CENTRO A', '90700001 - CEP', 'ISLA', 1, 2 ) ) );
        $grid[] = array( 90000001, 'ISLA', 'MUNICIPIO', '90700001 - CEP', 'CENTRO A bis', 3, 4 );
        $parsed = GridParser::parse( $grid, 'PROG-DEMO' );
        $this->assertFalse( $parsed['ok'] );
        $this->assertStringContainsString( '90000001', $parsed['errors'][0] );
    }

    /**
     * Dos líneas con el mismo lote no se pueden distinguir.
     */
    public function test_duplicate_line_keys_fail() {
        $parsed = GridParser::parse( $this->grid( array( '90000001' => array( 'CENTRO A', '90700001 - CEP', 'ISLA', 1, 2 ) ), array( 'L1', 'L1' ) ), 'PROG-DEMO' );
        $this->assertFalse( $parsed['ok'] );
        $this->assertStringContainsString( 'L1', $parsed['errors'][0] );
    }

    /**
     * Sin lote, la clave sale del número de proyecto de la primera fila.
     */
    public function test_lines_without_lot_use_the_project_number() {
        $parsed = GridParser::parse( $this->grid( array( '90000001' => array( 'CENTRO A', '90700001 - CEP', 'ISLA', 1, 2 ) ), array( '', '' ) ), 'PROG-DEMO' );
        $this->assertTrue( $parsed['ok'] );
        $this->assertSame( array( 'n11', 'n12' ), array_keys( $parsed['snapshot']['lines'] ) );
    }

    /**
     * Filas vacías, códigos malos y cantidades raras: se avisan y se siguen.
     */
    public function test_bad_rows_are_skipped_with_warnings() {
        $grid   = $this->grid(
            array(
                '90000001' => array( 'CENTRO A', '90700001 - CEP', 'ISLA', '1.234', '' ),
                '900000X'  => array( 'CENTRO CORTO', '90700001 - CEP', 'ISLA', 1, 1 ),
                '90000003' => array( 'CENTRO C', '90700001 - CEP', 'ISLA', 2, 3 ),
            )
        );
        $grid[] = array();
        $grid[] = array( '', '', 'MUNICIPIO', '', 'CENTRO SIN CÓDIGO', 1, 1 );
        $grid[] = array( '', '', '', '', '', 9999, 9999 );

        $parsed = GridParser::parse( $grid, 'PROG-DEMO' );

        $this->assertTrue( $parsed['ok'], implode( ' ', $parsed['errors'] ) );
        $this->assertSame( array( '90000001', '90000003' ), array_map( 'strval', array_keys( $parsed['snapshot']['centres'] ) ) );
        $this->assertSame( array( 'L1' => 1234 ), $parsed['snapshot']['centres']['90000001']['quantities'], 'separador de miles; la celda vacía no es cero' );
        $this->assertCount( 2, $parsed['warnings'], 'el código corto y la fila sin código; la de subtotales y la vacía, en silencio' );
    }

    /**
     * Las cantidades: enteros no negativos; lo vacío es «sin dato».
     */
    public function test_quantities() {
        $this->assertSame( 0, GridParser::quantity( 0 ) );
        $this->assertSame( 0, GridParser::quantity( '0' ) );
        $this->assertSame( 12, GridParser::quantity( 12.0 ) );
        $this->assertSame( 12, GridParser::quantity( ' 12 ' ) );
        $this->assertNull( GridParser::quantity( '' ) );
        $this->assertNull( GridParser::quantity( null ) );
        $this->assertFalse( GridParser::quantity( -1 ) );
        $this->assertFalse( GridParser::quantity( 1.5 ) );
        $this->assertFalse( GridParser::quantity( 'doce' ) );
        $this->assertFalse( GridParser::quantity( '#N/A' ) );
        $this->assertFalse( GridParser::quantity( true ) );
    }

    /**
     * Demasiadas cantidades ilegibles: la hoja ha cambiado y no se importa.
     */
    public function test_too_many_invalid_quantities_fail() {
        $centres = array();
        for ( $i = 1; $i <= 10; $i++ ) {
            $centres[ sprintf( '900000%02d', $i ) ] = array( 'CENTRO ' . $i, '90700001 - CEP', 'ISLA', 'x', 1 );
        }
        $parsed = GridParser::parse( $this->grid( $centres ), 'PROG-DEMO' );
        $this->assertFalse( $parsed['ok'] );
        $this->assertStringContainsString( 'no son números enteros', $parsed['errors'][0] );
    }

    /**
     * Los avisos no crecen sin límite.
     */
    public function test_warnings_are_capped() {
        $centres = array( '90000001' => array( 'CENTRO A', '', 'ISLA', 1, 1 ) );
        for ( $i = 0; $i < 30; $i++ ) {
            $centres[ 'X' . $i ] = array( 'CENTRO MAL', '', 'ISLA', 1, 1 );
        }
        $parsed = GridParser::parse( $this->grid( $centres ), 'PROG-DEMO' );
        $this->assertTrue( $parsed['ok'] );
        $this->assertCount( GridParser::MAX_WARNINGS + 1, $parsed['warnings'] );
        $this->assertStringContainsString( 'más', end( $parsed['warnings'] ) );
    }

    /**
     * El CSV exportado de la hoja da la misma instantánea que la rejilla.
     */
    public function test_a_csv_export_gives_the_same_snapshot() {
        $csv = '';
        foreach ( DemoSource::grid() as $row ) {
            $csv .= implode(
                ',',
                array_map(
                    static function ( $cell ) {
                        return '"' . str_replace( '"', '""', (string) $cell ) . '"';
                    },
                    $row
                )
            ) . "\r\n";
        }
        $from_csv  = GridParser::parse( CsvSource::grid( "\xEF\xBB\xBF" . $csv ), 'PROG-DEMO' );
        $from_grid = GridParser::parse( DemoSource::grid(), 'PROG-DEMO' );

        $this->assertTrue( $from_csv['ok'], implode( ' ', $from_csv['errors'] ) );
        $this->assertSame( $from_grid['snapshot']['hash'], $from_csv['snapshot']['hash'] );
    }

    /**
     * El CSV con punto y coma y con saltos de línea dentro de una celda.
     */
    public function test_csv_with_semicolons_and_multiline_cells() {
        $grid = CsvSource::grid( "a;\"b\nc\";d\n1;2;3\n" );
        $this->assertSame( array( 'a', "b\nc", 'd' ), $grid[0] );
        $this->assertSame( array( '1', '2', '3' ), $grid[1] );
    }

    /**
     * Ficheros que no son el CSV de la hoja se rechazan con un mensaje claro.
     */
    public function test_csv_rejects_bad_files() {
        foreach ( array( '', "   \n", "solo una fila\n", "\xFF\xFEa,b\n1,2\n" ) as $contents ) {
            try {
                CsvSource::grid( $contents );
                $this->fail( 'se esperaba un error para ' . bin2hex( $contents ) );
            } catch ( SyncException $e ) {
                $this->assertNotSame( '', $e->getMessage() );
            }
        }
    }
}
