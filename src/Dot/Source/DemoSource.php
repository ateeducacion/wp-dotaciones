<?php
/**
 * Invented allocation map with the shape of the real sheet.
 *
 * @package Dot
 */

namespace Dot\Source;

/**
 * La fuente de demostración (ADR-0006): la misma forma que la hoja de
 * verdad —filas de descripción arriba, cabecera «CodCentro» y una fila por
 * centro— con todo inventado: centros, municipios, islas, CEP, materiales y
 * cantidades. La usan el entorno local, WordPress Playground y los tests.
 *
 * Solo se ofrece cuando el filtro `dot_demo_source` lo permite; el
 * mu-plugin de desarrollo lo enciende y en producción no existe.
 */
final class DemoSource {

    public const PROGRAMME = 'PROG-DEMO';

    /**
     * Whether the demo source may be used on this site.
     *
     * @return bool
     */
    public static function enabled(): bool {
        /**
         * Filters whether the invented demo data may be synchronised.
         *
         * @param bool $enabled False by default.
         */
        return (bool) apply_filters( 'dot_demo_source', false );
    }

    /**
     * Invented CEP: code => label as the sheet writes it.
     *
     * @return array<string, string>
     */
    public static function ceps(): array {
        return array(
            '90700001' => '90700001 -  CEP EJEMPLO NORTE',
            '90700002' => '90700002 -  CEP EJEMPLO SUR',
            '90700003' => '90700003 -  CEP EJEMPLO ISLA MENOR',
        );
    }

    /**
     * Invented centres: code => [island, municipality, cep, stage, name].
     *
     * @return array<string, string[]>
     */
    public static function centres(): array {
        return array(
            '90000001' => array( 'ISLA UNO', 'MUNICIPIO A', '90700001', 'TIPO A', 'CENTRO ALFA' ),
            '90000002' => array( 'ISLA UNO', 'MUNICIPIO A', '90700001', 'TIPO B', 'CENTRO BETA' ),
            '90000003' => array( 'ISLA UNO', 'MUNICIPIO B', '90700001', 'TIPO C', 'CENTRO GAMMA' ),
            '90000004' => array( 'ISLA UNO', 'MUNICIPIO B', '90700001', 'TIPO A', 'CENTRO DELTA' ),
            '90000005' => array( 'ISLA UNO', 'MUNICIPIO C', '90700002', 'TIPO A', 'CENTRO ÉPSILON' ),
            '90000006' => array( 'ISLA UNO', 'MUNICIPIO C', '90700002', 'TIPO B', 'CENTRO ZETA' ),
            '90000007' => array( 'ISLA UNO', 'MUNICIPIO D', '90700002', 'TIPO D', 'CENTRO ETA' ),
            '90000008' => array( 'ISLA DOS', 'MUNICIPIO E', '90700003', 'TIPO A', 'CENTRO THETA' ),
            '90000009' => array( 'ISLA DOS', 'MUNICIPIO E', '90700003', 'TIPO B', 'CENTRO IOTA' ),
            '90000010' => array( 'ISLA DOS', 'MUNICIPIO F', '90700003', 'TIPO C', 'CENTRO KAPPA DE LA MONTAÑA' ),
            '90000011' => array( 'ISLA DOS', 'MUNICIPIO F', '', 'TIPO E', 'UNIDAD SIN ÁMBITO' ),
            '90700001' => array( 'ISLA UNO', 'MUNICIPIO A', '90700001', 'OFICINA', 'OFICINA DE ZONA NORTE' ),
        );
    }

    /**
     * Invented lines of the programme: lot => [title, device, brand].
     *
     * @return array<string, string[]>
     */
    public static function lines(): array {
        return array(
            'L1P1' => array( 'Kit de iniciación', 'Equipamiento', 'Modelo A' ),
            'L1P2' => array( 'Kit de iniciación por lotes', 'Equipamiento', 'Modelo B' ),
            'L1P3' => array( 'Kit intermedio con batería', 'Equipamiento', 'Modelo C' ),
            'L2P1' => array( 'Kit de montaje', 'Equipamiento', 'Modelo D' ),
            'L3P1' => array( 'Equipo compacto con sensores', 'Equipamiento', 'Modelo E' ),
            'L4P1' => array( 'Placa programable', 'Equipamiento', 'Modelo F' ),
            'L5P1' => array( 'Cortadora', 'Taller', 'Modelo G' ),
            'L5P2' => array( 'Impresora 3D', 'Taller', 'Modelo H' ),
        );
    }

    /**
     * The invented grid.
     *
     * @return array<int, array<int, mixed>>
     */
    public static function grid(): array {
        $identity = 10;
        $lines    = self::lines();
        $columns  = array(
            array(
                'programme' => 'OTRO PROGRAMA',
                'title'     => 'Material de otro programa',
                'status'    => 'Entregado',
                'lot'       => '',
                'device'    => 'Otros',
                'brand'     => 'Modelo X',
            ),
        );
        foreach ( $lines as $lot => $line ) {
            $columns[] = array(
                'programme' => self::PROGRAMME,
                'title'     => $line[0],
                'status'    => 'Previsto',
                'lot'       => $lot,
                'device'    => $line[1],
                'brand'     => $line[2],
            );
        }
        $columns[] = array(
            'programme' => self::PROGRAMME,
            'title'     => 'Línea cancelada de ejemplo',
            'status'    => 'Cancelado',
            'lot'       => 'L9P9',
            'device'    => 'Equipamiento',
            'brand'     => '',
        );

        $labels = array(
            'number'    => '',
            'title'     => 'Actuación',
            'status'    => 'Estado',
            'programme' => 'Proyecto/Programa de inversión',
            'lot'       => 'Lote',
            'year'      => 'Año de ejecución',
            'criteria'  => 'Criterios de reparto',
            'type'      => 'Tipo de dotación (esto es una categoría)',
            'device'    => 'Dispositivo',
            'brand'     => 'Marca',
        );
        $grid   = array();
        foreach ( $labels as $field => $label ) {
            $row = array_merge( array( $label ), array_fill( 0, $identity - 1, '' ) );
            foreach ( $columns as $index => $column ) {
                if ( 'number' === $field ) {
                    $row[] = 100 + $index;
                } elseif ( 'year' === $field ) {
                    $row[] = 2025;
                } elseif ( 'criteria' === $field ) {
                    $row[] = 'Criterio de reparto inventado para la demostración.';
                } elseif ( 'type' === $field ) {
                    $row[] = 'Espacios creativos';
                } else {
                    $row[] = $column[ $field ];
                }
            }
            $grid[] = $row;
        }

        $grid[] = array_merge(
            array( 'CodCentro', 'vigilar', 'Isla', 'Municipio', 'Ámbito de CEP', 'Naturaleza', 'DesEtapaCentro', 'Centro', 'Denominación completa', 'CER al que pertenece' ),
            array_fill( 0, count( $columns ), '' )
        );

        $ceps = self::ceps();
        $n    = 0;
        foreach ( self::centres() as $code => $centre ) {
            $row = array(
                (int) $code,
                '',
                $centre[0],
                $centre[1],
                '' === $centre[2] ? 'Sin ámbito' : $ceps[ $centre[2] ],
                'Público',
                $centre[3],
                $centre[4],
                $centre[4],
                '',
            );
            foreach ( $columns as $index => $column ) {
                $row[] = self::quantity( $n, $index, $code );
            }
            $grid[] = $row;
            ++$n;
        }

        // Una fila en blanco y la de subtotales, como en la hoja de verdad.
        $grid[] = array();
        $grid[] = array_merge( array_fill( 0, $identity, '' ), array_fill( 0, count( $columns ), 999 ) );

        return $grid;
    }

    /**
     * Deterministic invented quantity.
     *
     * Sin azar, para que dos provisiones den la misma pantalla. Un centro se
     * queda sin datos (celdas vacías) y otro con todo a cero, para que la
     * demostración enseñe las dos situaciones.
     *
     * @param int    $n      Centre position.
     * @param int    $column Column position.
     * @param string $code   Centre code.
     * @return int|string
     */
    private static function quantity( int $n, int $column, string $code ) {
        if ( '90000011' === $code ) {
            return '';
        }
        if ( '90000007' === $code && $column > 0 ) {
            return 0;
        }
        return ( $n * 7 + $column * 5 ) % 9 < 3 ? 0 : ( ( $n + 2 ) * ( $column + 3 ) ) % 23 + 1;
    }
}
