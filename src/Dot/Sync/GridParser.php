<?php
/**
 * Turn the allocation map grid into a validated snapshot.
 *
 * @package Dot
 */

namespace Dot\Sync;

use Dot\Domain\Codes;

/**
 * La hoja de dotaciones tiene dos secciones en la misma pestaña (ADR-0005):
 *
 * - **Arriba, una columna por línea de dotación.** La primera columna dice qué
 *   es cada fila («Proyecto/Programa de inversión», «Actuación», «Lote»,
 *   «Dispositivo», «Marca»…), y cada columna de la derecha es una línea.
 * - **Abajo, una fila por centro.** Una fila de cabecera que empieza por
 *   «CodCentro» y, debajo, cada centro con sus datos y la cantidad que recibe
 *   de cada línea.
 *
 * Solo se importan las columnas cuyo programa coincide con el configurado. La
 * posición de las filas y las columnas no se da por sabida: se buscan por su
 * rótulo, y si falta uno obligatorio la importación se para, porque eso es
 * que la hoja ha cambiado de forma y no hay que adivinar qué significa.
 *
 * Este analizador no toca WordPress más allá de `remove_accents()`: recibe una
 * rejilla de celdas y devuelve una instantánea o la lista de errores.
 */
final class GridParser {

    public const SCHEMA = 1;

    /**
     * Above this share of unreadable quantity cells the import stops.
     */
    public const MAX_INVALID_RATIO = 0.05;

    /**
     * Warnings kept in a result; the rest are only counted.
     */
    public const MAX_WARNINGS = 20;

    /**
     * Folded row labels of the line section => snapshot field.
     *
     * @return array<string, string>
     */
    public static function line_labels(): array {
        return array(
            'proyecto/programa de inversion' => 'programme',
            'actuacion'                      => 'title',
            'estado'                         => 'status',
            'lote'                           => 'lot',
            'dispositivo'                    => 'device',
            'marca'                          => 'brand',
            'ano de ejecucion'               => 'year',
            'criterios de reparto'           => 'criteria',
            'tipo de dotacion'               => 'type',
            'agrupamiento de la dotacion'    => 'group',
        );
    }

    /**
     * Folded header labels of the centre section => snapshot field.
     *
     * @return array<string, string>
     */
    public static function centre_labels(): array {
        return array(
            'codcentro'             => 'code',
            'isla'                  => 'island',
            'municipio'             => 'municipality',
            'ambito de cep'         => 'cep',
            'desetapacentro'        => 'stage',
            'denominacion completa' => 'name',
            'centro'                => 'short_name',
        );
    }

    /**
     * Parse a grid.
     *
     * @param array<int, array<int, mixed>> $grid      Rows of cells, as read from the sheet.
     * @param string                        $programme Value of «Proyecto/Programa de inversión» to import.
     * @return array{ok:bool, errors:string[], warnings:string[], snapshot:array<string,mixed>|null}
     */
    public static function parse( array $grid, string $programme ): array {
        $state = array(
            'errors'   => array(),
            'warnings' => array(),
            'dropped'  => 0,
        );
        $rows  = array_values(
            array_map(
                static function ( $row ) {
                    return is_array( $row ) ? array_values( $row ) : array();
                },
                $grid
            )
        );

        $structure = self::structure( $rows );
        if ( is_string( $structure ) ) {
            return self::fail( $structure );
        }
        list( $header, $columns, $meta ) = $structure;

        $lines = self::lines( $rows, $meta, max( $columns ) + 1, $programme, $state );
        if ( $state['errors'] ) {
            return self::result( $state, null );
        }
        if ( ! $lines ) {
            return self::fail( 'No hay ninguna columna del programa «' . $programme . '» en la hoja.' );
        }

        $centres = self::centres( $rows, $header, $columns, $lines, $state );
        if ( $state['errors'] ) {
            return self::result( $state, null );
        }
        if ( ! $centres ) {
            return self::fail( 'La hoja no tiene ningún centro con un código válido.' );
        }

        $public_lines = array();
        foreach ( $lines as $key => $line ) {
            unset( $line['column'] );
            $public_lines[ $key ] = $line;
        }

        $snapshot = array(
            'schema'    => self::SCHEMA,
            'programme' => $programme,
            'lines'     => $public_lines,
            'centres'   => $centres,
        );

        $snapshot['stats'] = self::stats( $snapshot );
        $snapshot['hash']  = self::content_hash( $snapshot );

        return self::result( $state, $snapshot );
    }

    /**
     * Content hash of a snapshot: lines and centres only.
     *
     * Con él se sabe si una sincronización trae algo nuevo, sin importar si
     * llegó de la hoja o de un CSV ni cuándo.
     *
     * @param array<string, mixed> $snapshot Snapshot.
     * @return string
     */
    public static function content_hash( array $snapshot ): string {
        return hash( 'sha256', (string) wp_json_encode( array( $snapshot['programme'] ?? '', $snapshot['lines'] ?? array(), $snapshot['centres'] ?? array() ) ) );
    }

    /**
     * Counters of a snapshot.
     *
     * @param array<string, mixed> $snapshot Snapshot.
     * @return array{centres:int, lines:int, records:int, allocated:int}
     */
    public static function stats( array $snapshot ): array {
        $records   = 0;
        $allocated = 0;
        foreach ( (array) ( $snapshot['centres'] ?? array() ) as $centre ) {
            $quantities = (array) ( $centre['quantities'] ?? array() );
            $records   += count( $quantities );
            if ( array_filter( $quantities ) ) {
                ++$allocated;
            }
        }
        return array(
            'centres'   => count( (array) ( $snapshot['centres'] ?? array() ) ),
            'lines'     => count( (array) ( $snapshot['lines'] ?? array() ) ),
            'records'   => $records,
            'allocated' => $allocated,
        );
    }

    /**
     * Header row, centre columns and line rows, or the error when one is missing.
     *
     * @param array<int, array<int, mixed>> $rows Rows.
     * @return array{0:int, 1:array<string,int>, 2:array<string,int>}|string
     */
    private static function structure( array $rows ) {
        $header = self::find_header( $rows );
        if ( null === $header ) {
            return 'La hoja no tiene la fila de cabecera de los centros («CodCentro»). Puede que se haya elegido otra pestaña o que la hoja haya cambiado de forma.';
        }
        $columns = self::centre_columns( $rows[ $header ] );
        $missing = array_diff( array( 'code', 'cep' ), array_keys( $columns ) );
        if ( ! isset( $columns['name'] ) && ! isset( $columns['short_name'] ) ) {
            $missing[] = 'name';
        }
        if ( $missing ) {
            return 'Faltan columnas obligatorias en la cabecera de los centros: ' . implode( ', ', self::human( $missing ) ) . '.';
        }
        $meta    = self::line_rows( $rows, $header );
        $missing = array_diff( array( 'programme', 'title' ), array_keys( $meta ) );
        if ( $missing ) {
            return 'Faltan filas obligatorias en la descripción de las dotaciones: ' . implode( ', ', self::human( $missing ) ) . '.';
        }
        return array( $header, $columns, $meta );
    }

    /**
     * Index of the centre header row, or null.
     *
     * @param array<int, array<int, mixed>> $rows Rows.
     * @return int|null
     */
    private static function find_header( array $rows ): ?int {
        foreach ( $rows as $i => $row ) {
            if ( 'codcentro' === Codes::fold( $row[0] ?? '' ) ) {
                return $i;
            }
        }
        return null;
    }

    /**
     * Column index of every known centre header.
     *
     * @param array<int, mixed> $header Header row.
     * @return array<string, int>
     */
    private static function centre_columns( array $header ): array {
        $labels  = self::centre_labels();
        $columns = array();
        foreach ( $header as $index => $cell ) {
            $field = $labels[ Codes::fold( $cell ) ] ?? '';
            if ( '' !== $field && ! isset( $columns[ $field ] ) ) {
                $columns[ $field ] = $index;
            }
        }
        return $columns;
    }

    /**
     * Row index of every known line label above the header.
     *
     * @param array<int, array<int, mixed>> $rows   Rows.
     * @param int                           $header Header row index.
     * @return array<string, int>
     */
    private static function line_rows( array $rows, int $header ): array {
        $labels = self::line_labels();
        $meta   = array();
        for ( $i = 0; $i < $header; $i++ ) {
            $field = $labels[ Codes::fold( $rows[ $i ][0] ?? '' ) ] ?? '';
            if ( '' !== $field && ! isset( $meta[ $field ] ) ) {
                $meta[ $field ] = $i;
            }
        }
        return $meta;
    }

    /**
     * The programme's allocation lines, keyed by a stable key.
     *
     * La clave es el lote («L1P1») cuando lo hay y no se repite: es lo que
     * identifica la línea en el expediente y no cambia si alguien inserta una
     * columna. Si no, el número de proyecto de la primera fila.
     *
     * @param array<int, array<int, mixed>> $rows      Rows.
     * @param array<string, int>            $meta      Line labels => row index.
     * @param int                           $first     First column that can hold a line.
     * @param string                        $programme Programme to import.
     * @param array<string, mixed>          $state     Errors and warnings, by reference.
     * @return array<string, array<string, mixed>>
     */
    private static function lines( array $rows, array $meta, int $first, string $programme, array &$state ): array {
        $wanted = Codes::fold( $programme );
        $width  = 0;
        foreach ( $meta as $row ) {
            $width = max( $width, count( $rows[ $row ] ) );
        }

        $lines = array();
        for ( $column = $first; $column < $width; $column++ ) {
            if ( '' === $wanted || Codes::fold( $rows[ $meta['programme'] ][ $column ] ?? '' ) !== $wanted ) {
                continue;
            }
            $line = self::read_line( $rows, $meta, $column );
            if ( 'cancelado' === Codes::fold( $line['status'] ) ) {
                self::warn( $state, 'Se omite la línea «' . $line['title'] . '» porque está cancelada.' );
                continue;
            }
            if ( '' === $line['title'] ) {
                self::warn( $state, 'Se omite la columna ' . self::column_name( $column ) . ': no dice qué material es.' );
                continue;
            }
            $key = self::line_key( $line, $rows[0][ $column ] ?? '', $column );
            if ( isset( $lines[ $key ] ) ) {
                $state['errors'][] = 'Hay dos líneas del programa con la misma clave («' . $key . '»): no se puede saber cuál es cuál.';
                return array();
            }
            $line['key']    = $key;
            $line['column'] = $column;
            $lines[ $key ]  = $line;
        }
        return $lines;
    }

    /**
     * The description of one line column.
     *
     * @param array<int, array<int, mixed>> $rows   Rows.
     * @param array<string, int>            $meta   Line labels => row index.
     * @param int                           $column Column index.
     * @return array<string, string>
     */
    private static function read_line( array $rows, array $meta, int $column ): array {
        $line = array();
        foreach ( self::line_labels() as $field ) {
            $line[ $field ] = isset( $meta[ $field ] ) ? Codes::squash( $rows[ $meta[ $field ] ][ $column ] ?? '' ) : '';
        }
        unset( $line['programme'] );
        return $line;
    }

    /**
     * Stable key of a line: its lot, else its project number, else its column.
     *
     * @param array<string, string> $line   Line.
     * @param mixed                 $number Cell of the first row.
     * @param int                   $column Column index.
     * @return string
     */
    private static function line_key( array $line, $number, int $column ): string {
        if ( '' !== $line['lot'] ) {
            return $line['lot'];
        }
        return is_numeric( $number ) ? 'n' . (int) $number : 'c' . ( $column + 1 );
    }

    /**
     * The centre rows, keyed by centre code.
     *
     * @param array<int, array<int, mixed>>       $rows    Rows.
     * @param int                                 $header  Header row index.
     * @param array<string, int>                  $columns Header field => column index.
     * @param array<string, array<string, mixed>> $lines   Lines.
     * @param array<string, mixed>                $state   Errors and warnings, by reference.
     * @return array<string, array<string, mixed>>
     */
    private static function centres( array $rows, int $header, array $columns, array $lines, array &$state ): array {
        $centres = array();
        $cells   = 0;
        $invalid = 0;
        $no_cep  = 0;
        $count   = count( $rows );

        for ( $i = $header + 1; $i < $count; $i++ ) {
            $row  = $rows[ $i ];
            $code = self::row_code( $row, $columns, $i + 1, $state );
            if ( '' === $code ) {
                continue;
            }
            if ( isset( $centres[ $code ] ) ) {
                $state['errors'][] = 'El centro ' . $code . ' aparece dos veces (filas ' . $centres[ $code ]['row'] . ' y ' . ( $i + 1 ) . ').';
                return array();
            }

            $cep        = Codes::cep( $row[ $columns['cep'] ] ?? '' );
            $quantities = self::quantities( $row, $lines, $i + 1, $state );
            $cells     += count( $lines );
            $invalid   += $quantities['invalid'];
            $quantities = $quantities['values'];
            if ( '' === $cep['code'] ) {
                ++$no_cep;
            }

            $centres[ $code ] = array(
                'code'         => $code,
                'name'         => self::name( $row, $columns ),
                'stage'        => self::cell( $row, $columns, 'stage' ),
                'municipality' => self::cell( $row, $columns, 'municipality' ),
                'island'       => self::cell( $row, $columns, 'island' ),
                'cep'          => $cep['code'],
                'cep_name'     => $cep['name'],
                'quantities'   => $quantities,
                'row'          => $i + 1,
            );
        }

        if ( $cells > 0 && $invalid / $cells > self::MAX_INVALID_RATIO ) {
            $state['errors'][] = 'Hay ' . $invalid . ' cantidades que no son números enteros (de ' . $cells . '): la hoja parece haber cambiado de forma.';
            return array();
        }
        if ( $no_cep > 0 ) {
            self::warn( $state, $no_cep . ' centro(s) sin CEP de referencia: ninguna mentoría ni asesoría los verá.' );
        }

        foreach ( $centres as $code => $centre ) {
            unset( $centres[ $code ]['row'] );
        }
        ksort( $centres, SORT_STRING );
        return $centres;
    }

    /**
     * Centre code of a row, or '' when the row is skipped.
     *
     * @param array<int, mixed>    $row     Row.
     * @param array<string, int>   $columns Header field => column index.
     * @param int                  $number  Row number, for warnings.
     * @param array<string, mixed> $state   Errors and warnings, by reference.
     * @return string
     */
    private static function row_code( array $row, array $columns, int $number, array &$state ): string {
        $raw = $row[ $columns['code'] ] ?? '';
        if ( '' === Codes::squash( $raw ) ) {
            if ( self::has_identity( $row, $columns ) ) {
                self::warn( $state, 'Fila ' . $number . ': tiene datos de centro pero no código; se omite.' );
            }
            return '';
        }
        $code = Codes::centre( $raw );
        if ( '' === $code ) {
            self::warn( $state, 'Fila ' . $number . ': el código de centro no tiene ocho cifras; se omite.' );
        }
        return $code;
    }

    /**
     * Quantities of one centre row.
     *
     * @param array<int, mixed>                   $row    Row.
     * @param array<string, array<string, mixed>> $lines  Lines.
     * @param int                                 $number Row number, for warnings.
     * @param array<string, mixed>                $state  Errors and warnings, by reference.
     * @return array{values:array<string,int>, invalid:int}
     */
    private static function quantities( array $row, array $lines, int $number, array &$state ): array {
        $values  = array();
        $invalid = 0;
        foreach ( $lines as $key => $line ) {
            $quantity = self::quantity( $row[ $line['column'] ] ?? null );
            if ( false === $quantity ) {
                ++$invalid;
                self::warn( $state, 'Fila ' . $number . ', línea ' . $key . ': la cantidad no es un número entero; se deja sin dato.' );
            } elseif ( null !== $quantity ) {
                $values[ $key ] = $quantity;
            }
        }
        return array(
            'values'  => $values,
            'invalid' => $invalid,
        );
    }

    /**
     * An optional text cell of a centre row.
     *
     * @param array<int, mixed>  $row     Row.
     * @param array<string, int> $columns Header field => column index.
     * @param string             $field   Field.
     * @return string
     */
    private static function cell( array $row, array $columns, string $field ): string {
        return isset( $columns[ $field ] ) ? Codes::squash( $row[ $columns[ $field ] ] ?? '' ) : '';
    }

    /**
     * A quantity: null when the cell is empty, false when unreadable.
     *
     * Un cero es un dato —el centro no recibe esa línea— y una celda vacía no
     * lo es: por eso son cosas distintas y se guardan distintas.
     *
     * @param mixed $cell Cell value.
     * @return int|null|false
     */
    public static function quantity( $cell ) {
        if ( null === $cell ) {
            return null;
        }
        if ( is_int( $cell ) ) {
            return $cell >= 0 ? $cell : false;
        }
        if ( is_float( $cell ) ) {
            return ( $cell >= 0 && floor( $cell ) === $cell ) ? (int) $cell : false;
        }
        if ( ! is_string( $cell ) ) {
            return false;
        }
        $text = trim( $cell );
        if ( '' === $text ) {
            return null;
        }
        if ( 1 === preg_match( '/^\d{1,3}(?:\.\d{3})+$/D', $text ) ) {
            $text = str_replace( '.', '', $text );
        }
        return 1 === preg_match( '/^\d{1,9}$/D', $text ) ? (int) $text : false;
    }

    /**
     * Best available name of a centre row.
     *
     * @param array<int, mixed>  $row     Row.
     * @param array<string, int> $columns Header field => column index.
     * @return string
     */
    private static function name( array $row, array $columns ): string {
        $name = isset( $columns['name'] ) ? Codes::squash( $row[ $columns['name'] ] ?? '' ) : '';
        if ( '' === $name && isset( $columns['short_name'] ) ) {
            $name = Codes::squash( $row[ $columns['short_name'] ] ?? '' );
        }
        return $name;
    }

    /**
     * Whether a row without a code still carries centre data.
     *
     * Las filas en blanco y la de subtotales no tienen ni código ni centro:
     * se saltan en silencio. Una fila con nombre pero sin código es un
     * descuido en la hoja, y eso sí se avisa.
     *
     * @param array<int, mixed>  $row     Row.
     * @param array<string, int> $columns Header field => column index.
     * @return bool
     */
    private static function has_identity( array $row, array $columns ): bool {
        foreach ( array( 'name', 'short_name', 'municipality' ) as $field ) {
            if ( isset( $columns[ $field ] ) && '' !== Codes::squash( $row[ $columns[ $field ] ] ?? '' ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Spreadsheet column letters for a zero-based index.
     *
     * @param int $index Zero-based column index.
     * @return string
     */
    private static function column_name( int $index ): string {
        $name = '';
        for ( $n = $index + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
            $name = chr( 65 + ( $n - 1 ) % 26 ) . $name;
        }
        return $name;
    }

    /**
     * Human names of missing fields.
     *
     * @param string[] $fields Field keys.
     * @return string[]
     */
    private static function human( array $fields ): array {
        $names = array(
            'code'      => '«CodCentro»',
            'cep'       => '«Ámbito de CEP»',
            'name'      => '«Denominación completa» o «Centro»',
            'programme' => '«Proyecto/Programa de inversión»',
            'title'     => '«Actuación»',
        );
        return array_map(
            static function ( $field ) use ( $names ) {
                return $names[ $field ] ?? $field;
            },
            array_values( $fields )
        );
    }

    /**
     * Add a warning, keeping only the first few.
     *
     * @param array<string, mixed> $state   State, by reference.
     * @param string               $message Message.
     * @return void
     */
    private static function warn( array &$state, string $message ): void {
        if ( count( $state['warnings'] ) < self::MAX_WARNINGS ) {
            $state['warnings'][] = $message;
            return;
        }
        ++$state['dropped'];
    }

    /**
     * A failed result with one error.
     *
     * @param string $error Error.
     * @return array{ok:bool, errors:string[], warnings:string[], snapshot:null}
     */
    private static function fail( string $error ): array {
        return array(
            'ok'       => false,
            'errors'   => array( $error ),
            'warnings' => array(),
            'snapshot' => null,
        );
    }

    /**
     * Build the result.
     *
     * @param array<string, mixed>      $state    State.
     * @param array<string, mixed>|null $snapshot Snapshot or null.
     * @return array{ok:bool, errors:string[], warnings:string[], snapshot:array<string,mixed>|null}
     */
    private static function result( array $state, ?array $snapshot ): array {
        $warnings = $state['warnings'];
        if ( $state['dropped'] > 0 ) {
            $warnings[] = 'Y ' . $state['dropped'] . ' aviso(s) más.';
        }
        return array(
            'ok'       => ! $state['errors'] && null !== $snapshot,
            'errors'   => $state['errors'],
            'warnings' => $warnings,
            'snapshot' => $state['errors'] ? null : $snapshot,
        );
    }
}
