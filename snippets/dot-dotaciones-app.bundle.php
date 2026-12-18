<?php
/**
 * Snippet Name: DOT — Consulta de dotaciones
 * Description: Consulta, por ámbitos de acceso, del material asignado a cada centro, sincronizada desde una hoja de cálculo. Código generado desde src/Dot — no editar a mano; ejecutar php build/pack-snippet.php.
 * Scope: global
 * Priority: 15
 *
 * @package Dot
 * @version 0.0.10
 */

// phpcs:disable








namespace Dot\Domain;





defined( 'ABSPATH' ) || exit;





if ( \defined( 'DOT_BUNDLE_LOADED' ) ) {
	return;
}
\define( 'DOT_BUNDLE_LOADED', true );
\define( 'DOT_VERSION', '0.0.10' );











if ( ! class_exists( 'Dot\Domain\Codes', false ) ) {
final class Codes {







    public static function centre( $raw ): string {
        if ( is_int( $raw ) || ( is_float( $raw ) && floor( $raw ) === $raw ) ) {
            if ( $raw < 0 ) {
                return '';
            }
            $digits = (string) (int) $raw;
            return 1 === preg_match( '/^\d{7,8}$/D', $digits ) ? str_pad( $digits, 8, '0', STR_PAD_LEFT ) : '';
        }
        if ( ! is_string( $raw ) ) {
            return '';
        }
        $code = trim( $raw );
        return self::is_centre( $code ) ? $code : '';
    }







    public static function is_centre( string $code ): bool {
        return 1 === preg_match( '/^\d{8}$/D', $code );
    }











    public static function cep( $label ): array {
        $text = is_scalar( $label ) ? trim( (string) $label ) : '';
        if ( 1 !== preg_match( '/^(\d{8})(?:\s*-\s*(.*))?$/Du', $text, $parts ) ) {
            return array(
                'code' => '',
                'name' => '',
            );
        }
        return array(
            'code' => $parts[1],
            'name' => self::squash( $parts[2] ?? '' ),
        );
    }







    public static function squash( $text ): string {
        return is_scalar( $text ) ? trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) ) : '';
    }







    public static function fold( $text ): string {
        $text = remove_accents( self::squash( $text ) );
        return strtolower( self::squash( preg_replace( '/\(.*?\)/u', ' ', $text ) ) );
    }
}
}








namespace Dot\Sync;






if ( ! class_exists( 'Dot\Sync\SyncException', false ) ) {
final class SyncException extends \RuntimeException {
}
}








namespace Dot\Sync;














if ( ! class_exists( 'Dot\Sync\Settings', false ) ) {
final class Settings {

    public const OPTION = 'dot_source_settings';

    public const DEFAULT_SHEET     = '';
    public const DEFAULT_PROGRAMME = '';
    public const DEFAULT_LABEL     = 'ACT1';






    public static function all(): array {
        $stored = get_option( self::OPTION, array() );
        $stored = is_array( $stored ) ? $stored : array();
        $out    = array(
            'spreadsheet_id' => (string) ( $stored['spreadsheet_id'] ?? '' ),
            'sheet'          => (string) ( $stored['sheet'] ?? self::DEFAULT_SHEET ),
            'programme'      => (string) ( $stored['programme'] ?? self::DEFAULT_PROGRAMME ),
            'label'          => (string) ( $stored['label'] ?? self::DEFAULT_LABEL ),
            'credentials'    => (string) ( $stored['credentials'] ?? '' ),
        );
        if ( defined( 'DOT_GOOGLE_SPREADSHEET_ID' ) && is_string( DOT_GOOGLE_SPREADSHEET_ID ) && '' !== DOT_GOOGLE_SPREADSHEET_ID ) {
            $out['spreadsheet_id'] = DOT_GOOGLE_SPREADSHEET_ID;
        }
        if ( defined( 'DOT_GOOGLE_SERVICE_ACCOUNT' ) && is_string( DOT_GOOGLE_SERVICE_ACCOUNT ) && '' !== DOT_GOOGLE_SERVICE_ACCOUNT ) {
            $out['credentials'] = DOT_GOOGLE_SERVICE_ACCOUNT;
        }
        return $out;
    }







    public static function get( string $key ): string {
        return self::all()[ $key ] ?? '';
    }







    public static function locked( string $key ): bool {
        $constant = 'credentials' === $key ? 'DOT_GOOGLE_SERVICE_ACCOUNT' : 'DOT_GOOGLE_SPREADSHEET_ID';
        return defined( $constant ) && '' !== (string) constant( $constant );
    }










    public static function save( array $input ): array {
        $stored = get_option( self::OPTION, array() );
        $stored = is_array( $stored ) ? $stored : array();
        $errors = array();

        $id = trim( (string) ( $input['spreadsheet_id'] ?? '' ) );
        if ( '' !== $id && ! self::is_spreadsheet_id( $id ) ) {
            $errors[] = 'El identificador de la hoja no tiene la forma esperada (letras, cifras, guiones y guiones bajos).';
        } else {
            $stored['spreadsheet_id'] = $id;
        }

        $texts = array(
            'sheet'     => array( 100, 'Indique el nombre de la pestaña (hasta 100 caracteres).' ),
            'programme' => array( 60, 'Indique el programa que se importa (hasta 60 caracteres).' ),
            'label'     => array( 30, 'Indique cómo se llama la actuación en pantalla (hasta 30 caracteres).' ),
        );
        foreach ( $texts as $key => $rule ) {
            $value = sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
            if ( '' === $value || mb_strlen( $value ) > $rule[0] ) {
                $errors[] = $rule[1];
                continue;
            }
            $stored[ $key ] = $value;
        }

        if ( ! empty( $input['forget_credentials'] ) ) {
            $stored['credentials'] = '';
        }
        $credentials = trim( (string) ( $input['credentials'] ?? '' ) );
        if ( '' !== $credentials ) {
            $parsed = self::parse_credentials( $credentials );
            if ( null === $parsed ) {
                $errors[] = 'La credencial no es el JSON de una cuenta de servicio de Google (faltan client_email o private_key, o la clave no es válida).';
            } else {
                $stored['credentials'] = (string) wp_json_encode( $parsed );
            }
        }

        update_option( self::OPTION, $stored, false );
        return $errors;
    }







    public static function is_spreadsheet_id( string $id ): bool {
        return 1 === preg_match( '/^[A-Za-z0-9_-]{20,100}$/D', $id );
    }











    public static function parse_credentials( string $json ): ?array {
        $data = json_decode( $json, true );
        if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) ) {
            return null;
        }
        $email = (string) $data['client_email'];
        $key   = (string) $data['private_key'];
        if ( ! is_email( $email ) || false === openssl_pkey_get_private( $key ) ) {
            return null;
        }
        return array(
            'client_email'   => $email,
            'private_key'    => $key,
            'private_key_id' => (string) ( $data['private_key_id'] ?? '' ),
        );
    }






    public static function credentials(): ?array {
        $raw = self::get( 'credentials' );
        return '' === $raw ? null : self::parse_credentials( $raw );
    }






    public static function service_account_email(): string {
        $credentials = self::credentials();
        return null === $credentials ? '' : $credentials['client_email'];
    }






    public static function google_ready(): bool {
        return self::is_spreadsheet_id( self::get( 'spreadsheet_id' ) ) && '' !== self::get( 'sheet' ) && '' !== self::get( 'programme' ) && null !== self::credentials();
    }
}
}








namespace Dot\Sync;

use Dot\Domain\Codes;



















if ( ! class_exists( 'Dot\Sync\GridParser', false ) ) {
final class GridParser {

    public const SCHEMA = 1;




    public const MAX_INVALID_RATIO = 0.05;




    public const MAX_WARNINGS = 20;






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










    public static function content_hash( array $snapshot ): string {
        return hash( 'sha256', (string) wp_json_encode( array( $snapshot['programme'] ?? '', $snapshot['lines'] ?? array(), $snapshot['centres'] ?? array() ) ) );
    }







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







    private static function find_header( array $rows ): ?int {
        foreach ( $rows as $i => $row ) {
            if ( 'codcentro' === Codes::fold( $row[0] ?? '' ) ) {
                return $i;
            }
        }
        return null;
    }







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









    private static function read_line( array $rows, array $meta, int $column ): array {
        $line = array();
        foreach ( self::line_labels() as $field ) {
            $line[ $field ] = isset( $meta[ $field ] ) ? Codes::squash( $rows[ $meta[ $field ] ][ $column ] ?? '' ) : '';
        }
        unset( $line['programme'] );
        return $line;
    }









    private static function line_key( array $line, $number, int $column ): string {
        if ( '' !== $line['lot'] ) {
            return $line['lot'];
        }
        return is_numeric( $number ) ? 'n' . (int) $number : 'c' . ( $column + 1 );
    }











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









    private static function cell( array $row, array $columns, string $field ): string {
        return isset( $columns[ $field ] ) ? Codes::squash( $row[ $columns[ $field ] ] ?? '' ) : '';
    }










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








    private static function name( array $row, array $columns ): string {
        $name = isset( $columns['name'] ) ? Codes::squash( $row[ $columns['name'] ] ?? '' ) : '';
        if ( '' === $name && isset( $columns['short_name'] ) ) {
            $name = Codes::squash( $row[ $columns['short_name'] ] ?? '' );
        }
        return $name;
    }












    private static function has_identity( array $row, array $columns ): bool {
        foreach ( array( 'name', 'short_name', 'municipality' ) as $field ) {
            if ( isset( $columns[ $field ] ) && '' !== Codes::squash( $row[ $columns[ $field ] ] ?? '' ) ) {
                return true;
            }
        }
        return false;
    }







    private static function column_name( int $index ): string {
        $name = '';
        for ( $n = $index + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
            $name = chr( 65 + ( $n - 1 ) % 26 ) . $name;
        }
        return $name;
    }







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








    private static function warn( array &$state, string $message ): void {
        if ( count( $state['warnings'] ) < self::MAX_WARNINGS ) {
            $state['warnings'][] = $message;
            return;
        }
        ++$state['dropped'];
    }







    private static function fail( string $error ): array {
        return array(
            'ok'       => false,
            'errors'   => array( $error ),
            'warnings' => array(),
            'snapshot' => null,
        );
    }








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
}








namespace Dot\Source;

use Dot\Sync\SyncException;







if ( ! class_exists( 'Dot\Source\CsvSource', false ) ) {
final class CsvSource {

    public const MAX_BYTES = 10485760;
    public const MAX_ROWS  = 5000;
    public const MAX_CELLS = 1000;








    public static function grid( string $contents ): array {
        if ( strlen( $contents ) > self::MAX_BYTES ) {
            throw new SyncException( 'El fichero es demasiado grande (más de 10 MB).' );
        }
        $contents = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $contents );
        if ( '' === trim( $contents ) ) {
            throw new SyncException( 'El fichero está vacío.' );
        }
        if ( ! mb_check_encoding( $contents, 'UTF-8' ) ) {
            throw new SyncException( 'El fichero no está en UTF-8. Descárguelo de nuevo desde la hoja como CSV.' );
        }


        $handle = fopen( 'php://temp', 'r+' );
        if ( false === $handle ) {
            throw new SyncException( 'No se pudo leer el fichero.' );
        }
        fwrite( $handle, $contents );
        rewind( $handle );

        $delimiter = self::delimiter( $contents );
        $grid      = array();
        while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) { 
            if ( count( $grid ) >= self::MAX_ROWS || count( $row ) > self::MAX_CELLS ) {
                fclose( $handle );
                throw new SyncException( 'El fichero tiene demasiadas filas o columnas para ser la hoja de dotaciones.' );
            }
            $grid[] = array_map(
                static function ( $cell ) {
                    return null === $cell ? '' : (string) $cell;
                },
                $row
            );
        }
        fclose( $handle );


        if ( count( $grid ) < 2 ) {
            throw new SyncException( 'El fichero no parece un CSV de la hoja de dotaciones.' );
        }
        return $grid;
    }










    private static function delimiter( string $contents ): string {
        $first = strtok( $contents, "\n" );
        $first = false === $first ? '' : $first;
        return substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';
    }
}
}








namespace Dot\Source;










if ( ! class_exists( 'Dot\Source\DemoSource', false ) ) {
final class DemoSource {

    public const PROGRAMME = 'PROG-DEMO';






    public static function enabled(): bool {





        return (bool) apply_filters( 'dot_demo_source', false );
    }






    public static function ceps(): array {
        return array(
            '90700001' => '90700001 -  CEP EJEMPLO NORTE',
            '90700002' => '90700002 -  CEP EJEMPLO SUR',
            '90700003' => '90700003 -  CEP EJEMPLO ISLA MENOR',
        );
    }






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






    public static function lines(): array {
        return array(
            'L1P1' => array( 'Kit de iniciación', 'Robótica', 'Robi Mini' ),
            'L1P2' => array( 'Kit de iniciación por lotes', 'Robótica', 'Kit Zumbo' ),
            'L1P3' => array( 'Kit intermedio con batería', 'Robótica', 'Brik Prime' ),
            'L2P1' => array( 'Kit de montaje', 'Robótica', 'Kit Nexo' ),
            'L3P1' => array( 'Equipo compacto con sensores', 'Robótica', 'Rover R2' ),
            'L4P1' => array( 'Placa programable', 'Robótica', 'Placa Lumen' ),
            'L5P1' => array( 'Cortadora', 'Cortadora láser', 'Láser Uno' ),
            'L5P2' => array( 'Impresora 3D', 'Impresora 3D', 'Trazo 3D' ),
        );
    }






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


        $grid[] = array();
        $grid[] = array_merge( array_fill( 0, $identity, '' ), array_fill( 0, count( $columns ), 999 ) );

        return $grid;
    }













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
}








namespace Dot\Source;

use Dot\Sync\Settings;
use Dot\Sync\SyncException;















if ( ! class_exists( 'Dot\Source\GoogleSheetsSource', false ) ) {
final class GoogleSheetsSource {

    public const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
    public const VALUES_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';
    public const SCOPE      = 'https://www.googleapis.com/auth/spreadsheets.readonly';
    public const RANGE      = 'A1:ZZ3000';
    public const MAX_BYTES  = 20971520;







    public static function grid(): array {
        $credentials = Settings::credentials();
        $id          = Settings::get( 'spreadsheet_id' );
        if ( null === $credentials || ! Settings::is_spreadsheet_id( $id ) ) {
            throw new SyncException( 'La conexión con la hoja no está configurada. La administración del sitio tiene que indicar la hoja y la cuenta de servicio.' );
        }

        $token = self::access_token( $credentials );
        $range = "'" . str_replace( "'", "''", Settings::get( 'sheet' ) ) . "'!" . self::RANGE;
        $url   = self::VALUES_URL . rawurlencode( $id ) . '/values/' . rawurlencode( $range )
            . '?valueRenderOption=UNFORMATTED_VALUE&majorDimension=ROWS';

        $response = wp_remote_get(
            $url,
            array(
                'timeout'             => 30,
                'redirection'         => 0,
                'limit_response_size' => self::MAX_BYTES,
                'headers'             => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Accept'        => 'application/json',
                ),
            )
        );
        $body     = self::body( $response, 'leer la hoja', $credentials['client_email'] );
        $values   = $body['values'] ?? null;
        if ( ! is_array( $values ) ) {
            throw new SyncException( 'Google ha respondido sin datos: la pestaña está vacía o no es la de las dotaciones.' );
        }
        return $values;
    }








    private static function access_token( array $credentials ): string {
        $response = wp_remote_post(
            self::TOKEN_URL,
            array(
                'timeout'             => 15,
                'redirection'         => 0,
                'limit_response_size' => 65536,
                'body'                => array(
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion'  => self::jwt( $credentials, time() ),
                ),
            )
        );
        $body     = self::body( $response, 'identificarse ante Google' );
        $token    = $body['access_token'] ?? '';
        if ( ! is_string( $token ) || '' === $token ) {
            throw new SyncException( 'Google no ha devuelto un token de acceso para la cuenta de servicio.' );
        }
        return $token;
    }









    public static function jwt( array $credentials, int $now ): string {
        $header = array(
            'alg' => 'RS256',
            'typ' => 'JWT',
        );
        if ( '' !== $credentials['private_key_id'] ) {
            $header['kid'] = $credentials['private_key_id'];
        }
        $claims = array(
            'iss'   => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud'   => self::TOKEN_URL,
            'iat'   => $now,
            'exp'   => $now + 3600,
        );
        $input  = self::base64url( (string) wp_json_encode( $header ) ) . '.' . self::base64url( (string) wp_json_encode( $claims ) );

        $signature = '';
        $key       = openssl_pkey_get_private( $credentials['private_key'] );
        if ( false === $key || ! openssl_sign( $input, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
            throw new SyncException( 'La clave de la cuenta de servicio no sirve para firmar. Vuelva a pegar el JSON descargado de Google.' );
        }
        return $input . '.' . self::base64url( $signature );
    }










    private static function body( $response, string $doing, string $account = '' ): array {
        if ( is_wp_error( $response ) ) {
            throw new SyncException( 'No se pudo conectar con Google para ' . esc_html( $doing ) . '. Puede que el servidor no tenga salida a Internet o que Google no esté disponible; los datos publicados no se han tocado.' );
        }
        $status = (int) wp_remote_retrieve_response_code( $response );
        if ( 401 === $status || 403 === $status ) {

            if ( false !== strpos( (string) wp_remote_retrieve_body( $response ), 'SERVICE_DISABLED' ) ) {
                throw new SyncException( 'Google ha denegado el acceso al ' . esc_html( $doing ) . ' (' . (int) $status . '): la API de Google Sheets no está habilitada en el proyecto de la cuenta de servicio. Habilítela en la consola de Google Cloud y vuelva a intentarlo pasados unos minutos.' );
            }
            throw new SyncException( 'Google ha denegado el acceso al ' . esc_html( $doing ) . ' (' . (int) $status . '). Compruebe que la hoja está compartida, como lectora, con la cuenta de servicio' . ( '' !== $account ? ' ' . esc_html( $account ) : '' ) . '. Es una dirección propia: no basta con que la hoja esté compartida con quien creó esa cuenta.' );
        }
        if ( 404 === $status ) {
            throw new SyncException( 'Google no encuentra la hoja o la pestaña configurada (404).' );
        }
        if ( 200 !== $status ) {
            throw new SyncException( 'Google ha respondido con un error (' . (int) $status . ') al ' . esc_html( $doing ) . '. Inténtelo más tarde; los datos publicados no se han tocado.' );
        }
        $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) ) {
            throw new SyncException( 'La respuesta de Google no se entiende (no es JSON válido).' );
        }
        return $data;
    }







    private static function base64url( string $data ): string {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); 
    }
}
}








namespace Dot\Repository;
















if ( ! class_exists( 'Dot\Repository\Store', false ) ) {
final class Store {

    public const SNAPSHOT = 'dot_snapshot';
    public const PENDING  = 'dot_pending_snapshot';
    public const STATUS   = 'dot_sync_status';
    public const LOCK     = 'dot_sync_lock';

    public const LOCK_TTL = 300;
    public const HISTORY  = 10;






    private static $memo = false;






    public static function snapshot(): ?array {
        if ( false === self::$memo ) {
            $value      = get_option( self::SNAPSHOT, null );
            self::$memo = is_array( $value ) && isset( $value['centres'], $value['lines'] ) ? $value : null;
        }
        return self::$memo;
    }






    public static function forget(): void {
        self::$memo = false;
    }







    public static function publish( array $snapshot ): void {
        update_option( self::SNAPSHOT, $snapshot, false );
        self::forget();





        do_action( 'dot_snapshot_published', $snapshot );
    }






    public static function pending(): ?array {
        $value = get_option( self::PENDING, null );
        return is_array( $value ) && isset( $value['snapshot'], $value['token'] ) ? $value : null;
    }







    public static function set_pending( array $pending ): void {
        update_option( self::PENDING, $pending, false );
    }






    public static function clear_pending(): void {
        delete_option( self::PENDING );
    }






    public static function status(): array {
        $value = get_option( self::STATUS, array() );
        $value = is_array( $value ) ? $value : array();
        return array(
            'last_attempt' => is_array( $value['last_attempt'] ?? null ) ? $value['last_attempt'] : null,
            'last_success' => is_array( $value['last_success'] ?? null ) ? $value['last_success'] : null,
            'history'      => is_array( $value['history'] ?? null ) ? array_values( $value['history'] ) : array(),
        );
    }








    public static function record( array $entry, bool $success ): void {
        $status                 = self::status();
        $status['last_attempt'] = $entry;
        if ( $success ) {
            $status['last_success'] = $entry;
        }
        array_unshift( $status['history'], $entry );
        $status['history'] = array_slice( $status['history'], 0, self::HISTORY );
        update_option( self::STATUS, $status, false );
    }











    public static function lock(): string {
        $token = wp_generate_password( 20, false );
        $value = time() . ':' . $token;
        if ( add_option( self::LOCK, $value, '', false ) ) {
            return $token;
        }
        $current = (string) get_option( self::LOCK, '' );
        $since   = (int) strtok( $current, ':' );
        if ( $since > 0 && time() - $since < self::LOCK_TTL ) {
            return '';
        }

        global $wpdb;

        $deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->options . ' WHERE option_name = %s AND option_value = %s', self::LOCK, $current ) );
        wp_cache_delete( self::LOCK, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        if ( 1 !== (int) $deleted ) {
            return '';
        }
        return add_option( self::LOCK, $value, '', false ) ? $token : '';
    }







    public static function unlock( string $token ): void {
        $current = (string) get_option( self::LOCK, '' );
        if ( '' !== $token && substr( $current, (int) strpos( $current, ':' ) + 1 ) === $token ) {
            delete_option( self::LOCK );
        }
    }
}
}








namespace Dot\Sync;

use Dot\Repository\Store;
use Dot\Source\CsvSource;
use Dot\Source\DemoSource;
use Dot\Source\GoogleSheetsSource;















if ( ! class_exists( 'Dot\Sync\Synchronizer', false ) ) {
final class Synchronizer {

    public const ORIGIN_GOOGLE = 'google';
    public const ORIGIN_CSV    = 'csv';
    public const ORIGIN_DEMO   = 'demo';




    public const CONFIRM_RATIO = 0.10;




    public const CONFIRM_MIN = 5;




    public const PENDING_TTL = 86400;







    public static function from_google( int $user_id ): array {
        return self::run(
            self::ORIGIN_GOOGLE,
            static function () {
                return GoogleSheetsSource::grid();
            },
            $user_id
        );
    }








    public static function from_csv( string $contents, int $user_id ): array {
        return self::run(
            self::ORIGIN_CSV,
            static function () use ( $contents ) {
                return CsvSource::grid( $contents );
            },
            $user_id
        );
    }







    public static function from_demo( int $user_id ): array {
        return self::run(
            self::ORIGIN_DEMO,
            static function () {
                if ( ! DemoSource::enabled() ) {
                    throw new SyncException( 'Los datos de demostración no están disponibles en este sitio.' );
                }
                return DemoSource::grid();
            },
            $user_id
        );
    }









    public static function run( string $origin, callable $read, int $user_id ): array {
        $lock = Store::lock();
        if ( '' === $lock ) {
            return self::finish( $origin, $user_id, 'busy', 'Ya hay una sincronización en curso. Espere un par de minutos y vuelva a intentarlo.' );
        }

        try {
            try {
                $grid = $read();
            } catch ( SyncException $e ) {
                return self::finish( $origin, $user_id, 'error', $e->getMessage() );
            }

            $programme = self::ORIGIN_DEMO === $origin ? DemoSource::PROGRAMME : Settings::get( 'programme' );
            if ( '' === $programme ) {
                return self::finish( $origin, $user_id, 'error', 'Falta indicar qué programa se importa: la administración del sitio lo configura en Herramientas → Dotaciones.' );
            }
            $parsed = GridParser::parse( $grid, $programme );
            if ( ! $parsed['ok'] ) {
                return self::finish( $origin, $user_id, 'error', 'La hoja no se ha importado: ' . implode( ' ', $parsed['errors'] ), array( 'warnings' => $parsed['warnings'] ) );
            }

            $snapshot = $parsed['snapshot'];
            $current  = Store::snapshot();
            $extra    = array(
                'warnings' => $parsed['warnings'],
                'counts'   => $snapshot['stats'],
            );

            if ( null !== $current && ( $current['hash'] ?? '' ) === $snapshot['hash'] ) {
                Store::clear_pending();
                return self::finish( $origin, $user_id, 'unchanged', 'La hoja no ha cambiado desde la última sincronización.', $extra );
            }

            $diff            = self::diff( $current, $snapshot );
            $extra['counts'] = array_merge( $extra['counts'], self::diff_counts( $diff ) );

            $snapshot['synced_at'] = time();
            $snapshot['synced_by'] = $user_id;
            $snapshot['origin']    = $origin;

            if ( self::needs_confirmation( $current, $diff ) ) {
                Store::set_pending(
                    array(
                        'snapshot'   => $snapshot,
                        'token'      => $snapshot['hash'],
                        'base_hash'  => (string) ( $current['hash'] ?? '' ),
                        'created_at' => time(),
                        'user_id'    => $user_id,
                        'diff'       => $diff,
                    )
                );
                return self::finish( $origin, $user_id, 'needs_confirmation', self::confirmation_message( $diff ), $extra );
            }

            Store::publish( $snapshot );
            Store::clear_pending();
            return self::finish( $origin, $user_id, 'ok', 'Dotaciones sincronizadas.', $extra );
        } finally {
            Store::unlock( $lock );
        }
    }








    public static function confirm( string $token, int $user_id ): array {
        $lock = Store::lock();
        if ( '' === $lock ) {
            return self::finish( 'confirm', $user_id, 'busy', 'Ya hay una sincronización en curso. Espere un par de minutos y vuelva a intentarlo.' );
        }
        try {
            $pending = Store::pending();
            if ( null === $pending || '' === $token || ! hash_equals( (string) $pending['token'], $token ) ) {
                return self::finish( 'confirm', $user_id, 'error', 'No hay ninguna sincronización pendiente de confirmar, o ya se confirmó.' );
            }
            $origin = (string) ( $pending['snapshot']['origin'] ?? 'confirm' );
            if ( time() - (int) $pending['created_at'] > self::PENDING_TTL ) {
                Store::clear_pending();
                return self::finish( $origin, $user_id, 'error', 'La sincronización pendiente ha caducado. Vuelva a sincronizar.' );
            }
            $current = Store::snapshot();
            if ( (string) ( $current['hash'] ?? '' ) !== (string) $pending['base_hash'] ) {
                Store::clear_pending();
                return self::finish( $origin, $user_id, 'error', 'Los datos publicados han cambiado desde que se preparó esta sincronización. Vuelva a sincronizar.' );
            }

            $snapshot                 = $pending['snapshot'];
            $snapshot['confirmed_by'] = $user_id;
            Store::publish( $snapshot );
            Store::clear_pending();
            return self::finish(
                $origin,
                $user_id,
                'confirmed',
                'Sincronización confirmada y publicada.',
                array( 'counts' => array_merge( (array) $snapshot['stats'], self::diff_counts( (array) $pending['diff'] ) ) )
            );
        } finally {
            Store::unlock( $lock );
        }
    }







    public static function discard( int $user_id ): array {
        $had = null !== Store::pending();
        Store::clear_pending();
        return self::finish( 'confirm', $user_id, 'discarded', $had ? 'Sincronización descartada: siguen publicados los datos anteriores.' : 'No había nada pendiente.' );
    }








    public static function diff( ?array $previous, array $next ): array {
        $old_centres = (array) ( $previous['centres'] ?? array() );
        $new_centres = (array) $next['centres'];
        $changed     = array();
        foreach ( array_intersect_key( $new_centres, $old_centres ) as $code => $centre ) {
            if ( $centre !== $old_centres[ $code ] ) {
                $changed[] = (string) $code;
            }
        }
        return array(
            'added'         => array_map( 'strval', array_keys( array_diff_key( $new_centres, $old_centres ) ) ),
            'removed'       => array_map( 'strval', array_keys( array_diff_key( $old_centres, $new_centres ) ) ),
            'changed'       => $changed,
            'added_lines'   => array_map( 'strval', array_keys( array_diff_key( (array) $next['lines'], (array) ( $previous['lines'] ?? array() ) ) ) ),
            'removed_lines' => array_map( 'strval', array_keys( array_diff_key( (array) ( $previous['lines'] ?? array() ), (array) $next['lines'] ) ) ),
        );
    }








    public static function needs_confirmation( ?array $previous, array $diff ): bool {
        if ( null === $previous ) {
            return false;
        }
        $total = count( (array) $previous['centres'] );
        return count( $diff['removed'] ) > max( self::CONFIRM_MIN, (int) floor( $total * self::CONFIRM_RATIO ) )
            || array() !== $diff['removed_lines'];
    }







    private static function diff_counts( array $diff ): array {
        return array(
            'added'   => count( (array) ( $diff['added'] ?? array() ) ),
            'removed' => count( (array) ( $diff['removed'] ?? array() ) ),
            'changed' => count( (array) ( $diff['changed'] ?? array() ) ),
        );
    }







    private static function confirmation_message( array $diff ): string {
        $parts = array();
        if ( $diff['removed'] ) {
            $parts[] = 'desaparecerían ' . count( $diff['removed'] ) . ' centro(s)';
        }
        if ( $diff['removed_lines'] ) {
            $parts[] = 'desaparecerían las líneas ' . implode( ', ', $diff['removed_lines'] );
        }
        return 'La sincronización está preparada pero no publicada: ' . implode( ' y ', $parts ) . '. Revise la hoja y confirme solo si es correcto.';
    }











    private static function finish( string $origin, int $user_id, string $result, string $message, array $extra = array() ): array {
        $entry = array(
            'at'       => time(),
            'user_id'  => $user_id,
            'origin'   => $origin,
            'result'   => $result,
            'message'  => $message,
            'counts'   => (array) ( $extra['counts'] ?? array() ),
            'warnings' => array_values( (array) ( $extra['warnings'] ?? array() ) ),
        );
        Store::record( $entry, in_array( $result, array( 'ok', 'unchanged', 'confirmed' ), true ) );
        return $entry;
    }
}
}








namespace Dot\Access;



















if ( ! class_exists( 'Dot\Access\Capabilities', false ) ) {
final class Capabilities {

    public const VIEW_OWN = 'dot_view_own_centre';
    public const VIEW_CEP = 'dot_view_cep_centres';
    public const VIEW_ALL = 'dot_view_all';
    public const SYNC     = 'dot_sync';
    public const ROSTER   = 'dot_manage_roster';
    public const MANAGE   = 'dot_manage_settings';






    public static function all(): array {
        return array( self::VIEW_OWN, self::VIEW_CEP, self::VIEW_ALL, self::SYNC, self::ROSTER, self::MANAGE );
    }






    public static function role_caps(): array {
        $map = array(
            'dot_school_head'       => array( self::VIEW_OWN ),
            'dot_mentor'            => array( self::VIEW_CEP ),
            'dot_cep_adviser'       => array( self::VIEW_CEP ),
            'dot_programme_manager' => array( self::VIEW_ALL, self::SYNC, self::ROSTER ),
            'administrator'         => self::all(),
        );










        $map = (array) apply_filters( 'dot_role_caps', $map );

        $out = array();
        foreach ( $map as $role => $caps ) {
            $caps = array_values( array_intersect( (array) $caps, self::all() ) );
            if ( 'administrator' !== $role ) {
                $caps = array_values( array_diff( $caps, array( self::MANAGE ) ) );
            }
            $out[ (string) $role ] = $caps;
        }
        return $out;
    }






    public static function grant_caps_to_roles(): void {
        foreach ( self::role_caps() as $slug => $caps ) {
            $role = get_role( $slug );
            if ( ! $role ) {
                continue;
            }
            foreach ( $caps as $cap ) {
                if ( ! $role->has_cap( $cap ) ) {
                    $role->add_cap( $cap );
                }
            }
        }
    }
}
}








namespace Dot\Access;

use Dot\Domain\Codes;
use Dot\Repository\Store;





















if ( ! class_exists( 'Dot\Access\UserScope', false ) ) {
final class UserScope {

    public const CEP_OPTION = 'dot_cep_code';

    public const DEFAULT_CENTRE_META_KEY = 'codigo';






    public static function centre_meta_key(): string {





        $key = apply_filters( 'dot_centre_code_meta_key', self::DEFAULT_CENTRE_META_KEY );
        return is_string( $key ) ? trim( $key ) : '';
    }







    public static function centre_code( int $user_id ): string {
        $key = self::centre_meta_key();
        if ( $user_id <= 0 || '' === $key ) {
            return '';
        }
        $value = get_user_meta( $user_id, $key, true );
        return is_scalar( $value ) ? Codes::centre( is_string( $value ) ? $value : (string) $value ) : '';
    }







    public static function cep_code( int $user_id ): string {
        if ( $user_id <= 0 ) {
            return '';
        }
        $code = self::assigned_cep( $user_id );
        if ( '' === $code ) {
            $centre = self::centre_code( $user_id );
            $code   = isset( self::known_ceps()[ $centre ] ) ? $centre : '';
        }







        $code = apply_filters( 'dot_user_cep_code', $code, $user_id );
        return is_string( $code ) && Codes::is_centre( $code ) ? $code : '';
    }







    public static function assigned_cep( int $user_id ): string {
        $value = get_user_option( self::CEP_OPTION, $user_id );
        return is_string( $value ) && Codes::is_centre( $value ) ? $value : '';
    }








    public static function set_assigned_cep( int $user_id, string $code ): void {
        if ( '' === $code ) {
            delete_user_option( $user_id, self::CEP_OPTION );
            return;
        }
        if ( Codes::is_centre( $code ) ) {
            update_user_option( $user_id, self::CEP_OPTION, $code );
        }
    }






    public static function known_ceps(): array {
        $snapshot = Store::snapshot();
        $ceps     = array();
        foreach ( (array) ( $snapshot['centres'] ?? array() ) as $centre ) {
            if ( '' !== $centre['cep'] ) {
                $ceps[ $centre['cep'] ] = '' !== $centre['cep_name'] ? $centre['cep_name'] : $centre['cep'];
            }
        }
        ksort( $ceps, SORT_STRING );
        return $ceps;
    }
}
}








namespace Dot\Access;

use Dot\Domain\Codes;


















if ( ! class_exists( 'Dot\Access\Roster', false ) ) {
final class Roster {

    public const OPTION  = 'dot_roster';
    public const TEXT    = 'dot_roster_text';
    public const GRANTED = 'dot_roster_role';




    public const ROLES = array(
        'roster_mentor'  => 'dot_mentor',
        'roster_adviser' => 'dot_cep_adviser',
        'roster_centres' => 'dot_mentor',
    );




    public const CENTRES_FIELD = 'roster_centres';






    public static function register(): void {
        add_action( 'init', array( self::class, 'on_visit' ), 30 );
    }






    public static function entries(): array {
        $entries = get_option( self::OPTION, array() );
        return is_array( $entries ) ? $entries : array();
    }







    public static function entry( \WP_User $user ): ?array {
        $entries = self::entries();

        return $entries[ strtolower( $user->user_login ) ] ?? $entries[ strtolower( $user->user_email ) ] ?? null;
    }







    public static function assigned_centres( int $user_id ): ?array {
        $user  = get_user_by( 'id', $user_id );
        $entry = $user ? self::entry( $user ) : null;
        return null !== $entry && ! empty( $entry['centres'] ) ? $entry['centres'] : null;
    }







    public static function text( string $field ): string {
        $texts = get_option( self::TEXT, array() );
        if ( is_array( $texts ) && isset( $texts[ $field ] ) ) {
            return (string) $texts[ $field ];
        }
        $lines = array();
        foreach ( self::entries() as $login => $entry ) {
            if ( self::CENTRES_FIELD !== $field && self::ROLES[ $field ] === $entry['role'] && empty( $entry['centres'] ) ) {
                $lines[] = $login . ( '' !== $entry['cep'] ? ';' . $entry['cep'] : '' );
            }
        }
        return implode( "\n", $lines );
    }














    public static function save( array $post ): array {
        $entries   = array();
        $from      = array();
        $texts     = array();
        $discarded = 0;
        foreach ( self::ROLES as $field => $role ) {
            $text            = isset( $post[ $field ] ) && is_string( $post[ $field ] ) ? $post[ $field ] : '';
            $texts[ $field ] = sanitize_textarea_field( $text );
            foreach ( preg_split( '/\R/', $text ) as $line ) {
                $line = trim( explode( '#', $line, 2 )[0] );
                if ( '' === $line ) {
                    continue;
                }
                $centres = self::CENTRES_FIELD === $field;
                $parsed  = self::parse_line( $line, $centres );
                $login   = $parsed[0] ?? '';
                $codes   = $parsed[1] ?? array();
                $merge   = $centres && ( $from[ $login ] ?? '' ) === $field;
                if ( null === $parsed || ( isset( $entries[ $login ] ) && ! $merge ) ) {
                    ++$discarded;
                    continue;
                }
                $from[ $login ] = $field;
                if ( $centres ) {
                    $codes = array_values( array_unique( array_merge( $merge ? $entries[ $login ]['centres'] : array(), $codes ) ) );
                }
                $entries[ $login ] = array(
                    'role'    => $role,
                    'cep'     => $centres ? '' : (string) ( $codes[0] ?? '' ),
                    'centres' => $centres ? $codes : array(),
                );
            }
        }

        update_option( self::OPTION, $entries, true );
        update_option( self::TEXT, $texts, false );
        return array(
            'kept'      => count( $entries ),
            'discarded' => $discarded,
        );
    }








    private static function parse_line( string $line, bool $centres ): ?array {
        $parts = preg_split( '/[;,\s]+/', $line );
        $login = strtolower( (string) array_shift( $parts ) );
        $codes = array_map( array( Codes::class, 'centre' ), $parts );
        $valid = str_contains( $login, '@' ) ? is_email( $login ) === $login : sanitize_user( $login, true ) === $login;
        if ( '' === $login || ! $valid || in_array( '', $codes, true ) || ( $centres ? ! $codes : count( $codes ) > 1 ) ) {
            return null;
        }
        return array( $login, $codes );
    }






    public static function on_visit(): void {
        $user = wp_get_current_user();
        if ( $user->exists() ) {
            self::apply( $user );
        }
    }







    public static function apply( \WP_User $user ): void {
        $entry   = self::entry( $user );
        $granted = (string) get_user_option( self::GRANTED, $user->ID );
        $granted = in_array( $granted, self::ROLES, true ) ? $granted : '';
        if ( null === $entry && '' === $granted ) {
            return;
        }


        add_filter( 'dot_allow_centre_change', '__return_true' );
        if ( '' !== $granted && ( null === $entry || $entry['role'] !== $granted ) ) {
            $user->remove_role( $granted );
            delete_user_option( $user->ID, self::GRANTED );
            UserScope::set_assigned_cep( $user->ID, '' );
        }
        if ( null !== $entry && $entry['role'] !== $granted ) {
            self::grant( $user, $entry['role'] );
            update_user_option( $user->ID, self::GRANTED, $entry['role'] );
        }
        if ( null !== $entry && '' !== $entry['cep'] && UserScope::assigned_cep( $user->ID ) !== $entry['cep'] ) {
            UserScope::set_assigned_cep( $user->ID, $entry['cep'] );
        }
        remove_filter( 'dot_allow_centre_change', '__return_true' );
    }








    private static function grant( \WP_User $user, string $role ): void {
        if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {

            add_user_to_blog( get_current_blog_id(), $user->ID, $role );
            $user->for_site( get_current_blog_id() );
            return;
        }
        $user->add_role( $role );
    }
}
}








namespace Dot\Access;

use Dot\Repository\Store;














if ( ! class_exists( 'Dot\Access\Guard', false ) ) {
final class Guard {







    public static function scope( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return self::empty_scope( 'login' );
        }
        if ( ! self::can_view( $user_id ) ) {
            return self::empty_scope( 'no_permission' );
        }

        $centres = (array) ( Store::snapshot()['centres'] ?? array() );
        if ( user_can( $user_id, Capabilities::VIEW_ALL ) ) {
            return array(
                'all'    => true,
                'codes'  => array_map( 'strval', array_keys( $centres ) ),
                'reason' => array() === $centres ? 'no_data' : '',
            );
        }

        $reasons = array();
        $codes   = self::own_centre( $user_id, $centres, $reasons ) + self::cep_centres( $user_id, $centres, $reasons );

        $codes = array_map( 'strval', array_keys( $codes ) );
        sort( $codes, SORT_STRING );
        $reason = '';
        if ( array() === $centres ) {
            $reason = 'no_data';
        } elseif ( array() === $codes ) {
            $reason = $reasons[0] ?? 'no_permission';
        }
        return array(
            'all'    => false,
            'codes'  => $codes,
            'reason' => $reason,
        );
    }









    private static function own_centre( int $user_id, array $centres, array &$reasons ): array {
        if ( ! user_can( $user_id, Capabilities::VIEW_OWN ) ) {
            return array();
        }
        $own = UserScope::centre_code( $user_id );
        if ( '' === $own ) {
            $reasons[] = 'no_centre';
            return array();
        }
        if ( ! isset( $centres[ $own ] ) ) {
            $reasons[] = 'not_in_programme';
            return array();
        }
        return array( $own => true );
    }









    private static function cep_centres( int $user_id, array $centres, array &$reasons ): array {
        if ( ! user_can( $user_id, Capabilities::VIEW_CEP ) ) {
            return array();
        }

        $assigned = Roster::assigned_centres( $user_id );
        if ( null !== $assigned ) {
            $codes = array_fill_keys( array_values( array_intersect( $assigned, array_map( 'strval', array_keys( $centres ) ) ) ), true );
            if ( ! $codes ) {
                $reasons[] = 'assigned_without_centres';
            }
            return $codes;
        }
        $cep = UserScope::cep_code( $user_id );
        if ( '' === $cep ) {
            $reasons[] = 'no_cep';
            return array();
        }
        $codes = array();
        foreach ( $centres as $code => $centre ) {
            if ( $centre['cep'] === $cep ) {
                $codes[ (string) $code ] = true;
            }
        }
        if ( ! $codes ) {
            $reasons[] = 'cep_without_centres';
        }
        return $codes;
    }








    public static function can_view_centre( int $user_id, string $code ): bool {
        return '' !== $code && in_array( $code, self::scope( $user_id )['codes'], true );
    }







    public static function can_view( int $user_id ): bool {
        foreach ( array( Capabilities::VIEW_OWN, Capabilities::VIEW_CEP, Capabilities::VIEW_ALL ) as $cap ) {
            if ( user_can( $user_id, $cap ) ) {
                return true;
            }
        }
        return false;
    }







    public static function can_sync( int $user_id ): bool {
        return $user_id > 0 && ( user_can( $user_id, Capabilities::SYNC ) || user_can( $user_id, Capabilities::MANAGE ) );
    }







    public static function can_manage_roster( int $user_id ): bool {
        return $user_id > 0 && ( user_can( $user_id, Capabilities::ROSTER ) || user_can( $user_id, Capabilities::MANAGE ) );
    }







    public static function can_manage( int $user_id ): bool {
        return $user_id > 0 && user_can( $user_id, Capabilities::MANAGE );
    }







    public static function reason_message( string $reason ): string {
        $messages = array(
            'login'                    => 'Inicie sesión para consultar las dotaciones.',
            'no_permission'            => 'Su cuenta no tiene permiso para consultar las dotaciones. Si cree que debería tenerlo, contacte con quien coordina el programa.',
            'no_centre'                => 'No se ha podido identificar el centro de su cuenta, así que no se muestra ninguno. Contacte con quien coordina el programa.',
            'not_in_programme'         => 'Su centro no figura en las dotaciones de esta actuación.',
            'no_cep'                   => 'Su cuenta no tiene un CEP de referencia asignado, así que no se muestra ningún centro. Contacte con quien coordina el programa.',
            'cep_without_centres'      => 'Ningún centro de su CEP de referencia figura en las dotaciones de esta actuación.',
            'assigned_without_centres' => 'Ninguno de los centros que tiene asignados figura en las dotaciones de esta actuación.',
            'no_data'                  => 'Todavía no hay datos de dotaciones. Quien coordina el programa tiene que sincronizarlos.',
        );
        return $messages[ $reason ] ?? $messages['no_permission'];
    }







    private static function empty_scope( string $reason ): array {
        return array(
            'all'    => false,
            'codes'  => array(),
            'reason' => $reason,
        );
    }
}
}








namespace Dot\Access;






















if ( ! class_exists( 'Dot\Access\CentreLock', false ) ) {
final class CentreLock {






    public static function register(): void {
        foreach ( array( 'add_user_metadata', 'update_user_metadata', 'delete_user_metadata' ) as $hook ) {
            add_filter( $hook, array( self::class, 'guard' ), 1, 3 );
        }
    }









    public static function guard( $check, $user_id, $meta_key ) {
        if ( null !== $check || ! in_array( (string) $meta_key, self::keys(), true ) ) {
            return $check;
        }
        return self::allowed( (int) $user_id, (string) $meta_key ) ? $check : false;
    }






    public static function keys(): array {
        global $wpdb;
        $keys = array(
            UserScope::CEP_OPTION,
            $wpdb->get_blog_prefix() . UserScope::CEP_OPTION,

            Roster::GRANTED,
            $wpdb->get_blog_prefix() . Roster::GRANTED,
        );
        $key  = UserScope::centre_meta_key();
        if ( '' !== $key ) {
            $keys[] = $key;
        }
        return $keys;
    }








    public static function allowed( int $user_id, string $meta_key ): bool {
        $current = get_current_user_id();
        if ( 0 === $current || doing_action( 'wp_login' ) ) {
            return true;
        }
        if ( current_user_can( 'edit_users' ) || current_user_can( Capabilities::MANAGE ) ) {
            return true;
        }








        return (bool) apply_filters( 'dot_allow_centre_change', false, $user_id, $meta_key, $current );
    }
}
}








namespace Dot\PublicFront;








if ( ! class_exists( 'Dot\PublicFront\Assets', false ) ) {
final class Assets {

    public const HANDLE = 'dot-app';






    private static $inline = array();







    public static function set_inline( array $assets ): void {
        self::$inline = $assets;
    }







    public static function contents( string $rel ): string {
        if ( isset( self::$inline[ $rel ] ) ) {
            return self::$inline[ $rel ];
        }
        $path = defined( 'DOT_SRC_DIR' ) ? dirname( DOT_SRC_DIR, 2 ) . '/assets/' . $rel : '';

        return '' !== $path && is_readable( $path ) ? (string) file_get_contents( $path ) : '';
    }






    public static function enqueue(): void {
        if ( wp_style_is( self::HANDLE, 'enqueued' ) ) {
            return;
        }
        wp_register_style( self::HANDLE, false, array(), null ); 
        wp_enqueue_style( self::HANDLE );
        wp_add_inline_style( self::HANDLE, self::contents( 'css/dot-app.css' ) );

        wp_register_script( self::HANDLE, false, array(), null, true ); 
        wp_enqueue_script( self::HANDLE );
        wp_add_inline_script( self::HANDLE, self::contents( 'js/dot-app.js' ) );
    }
}
}








namespace Dot\PublicFront;

use Dot\Access\Guard;
use Dot\Repository\Store;
use Dot\Source\DemoSource;
use Dot\Sync\Settings;








if ( ! class_exists( 'Dot\PublicFront\SyncPanel', false ) ) {
final class SyncPanel {

    public const NOTICE_TTL = 300;








    public static function model( int $user_id, string $back ): array {
        $status  = Store::status();
        $pending = Store::pending();
        $model   = array(
            'back'         => $back,
            'action_url'   => admin_url( 'admin-post.php' ),
            'google_ready' => Settings::google_ready(),
            'demo'         => DemoSource::enabled(),
            'can_manage'   => Guard::can_manage( $user_id ),
            'settings_url' => admin_url( 'tools.php?page=' . \Dot\Admin\AdminPage::SLUG ),
            'last_success' => self::entry( $status['last_success'] ),
            'last_attempt' => self::entry( $status['last_attempt'] ),
            'history'      => array_map( array( self::class, 'entry' ), $status['history'] ),
            'pending'      => null,
            'notice'       => self::take_notice( $user_id ),
            'published'    => (array) ( Store::snapshot()['stats'] ?? array() ),
        );
        if ( null !== $pending ) {
            $diff             = (array) $pending['diff'];
            $model['pending'] = array(
                'token'         => (string) $pending['token'],
                'created_at'    => (int) $pending['created_at'],
                'by'            => self::user_name( (int) $pending['user_id'] ),
                'stats'         => (array) ( $pending['snapshot']['stats'] ?? array() ),
                'added'         => count( (array) $diff['added'] ),
                'changed'       => count( (array) $diff['changed'] ),
                'removed'       => self::removed( (array) $diff['removed'] ),
                'removed_count' => count( (array) $diff['removed'] ),
                'removed_lines' => (array) $diff['removed_lines'],
            );
        }
        return $model;
    }







    public static function entry( ?array $entry ): ?array {
        if ( null === $entry ) {
            return null;
        }
        $entry['by']           = self::user_name( (int) ( $entry['user_id'] ?? 0 ) );
        $entry['origin_label'] = self::origin_label( (string) ( $entry['origin'] ?? '' ) );
        $entry['result_label'] = self::result_label( (string) ( $entry['result'] ?? '' ) );
        return $entry;
    }











    public static function put_notice( int $user_id, array $result ): void {
        set_transient( 'dot_notice_' . $user_id, $result, self::NOTICE_TTL );
    }







    public static function take_notice( int $user_id ): ?array {
        $notice = get_transient( 'dot_notice_' . $user_id );
        if ( ! is_array( $notice ) ) {
            return null;
        }
        delete_transient( 'dot_notice_' . $user_id );
        return self::entry( $notice );
    }







    public static function user_name( int $user_id ): string {
        $user = $user_id > 0 ? get_userdata( $user_id ) : false;
        return $user ? (string) $user->display_name : 'Sistema';
    }







    public static function origin_label( string $origin ): string {
        $labels = array(
            'google'  => 'Hoja de cálculo',
            'csv'     => 'Fichero CSV',
            'demo'    => 'Datos de demostración',
            'confirm' => 'Confirmación',
        );
        return $labels[ $origin ] ?? $origin;
    }







    public static function result_label( string $result ): string {
        $labels = array(
            'ok'                 => 'Correcta',
            'unchanged'          => 'Sin cambios',
            'confirmed'          => 'Confirmada',
            'needs_confirmation' => 'Pendiente de confirmar',
            'discarded'          => 'Descartada',
            'busy'               => 'En curso',
            'error'              => 'Error',
        );
        return $labels[ $result ] ?? $result;
    }







    public static function result_type( string $result ): string {
        if ( in_array( $result, array( 'ok', 'unchanged', 'confirmed' ), true ) ) {
            return 'success';
        }
        return in_array( $result, array( 'error', 'busy' ), true ) ? 'error' : 'warning';
    }







    private static function removed( array $codes ): array {
        $centres = (array) ( Store::snapshot()['centres'] ?? array() );
        $out     = array();
        foreach ( array_slice( $codes, 0, 20 ) as $code ) {
            $out[] = array(
                'code' => (string) $code,
                'name' => (string) ( $centres[ $code ]['name'] ?? '' ),
            );
        }
        return $out;
    }
}
}








namespace Dot\PublicFront;

use Dot\Access\Guard;
use Dot\Source\CsvSource;
use Dot\Sync\Synchronizer;









if ( ! class_exists( 'Dot\PublicFront\SyncActions', false ) ) {
final class SyncActions {

    public const NONCE = 'dot_sync_action';






    public static function register(): void {
        foreach ( self::actions() as $action ) {
            add_action( 'admin_post_' . $action, array( self::class, 'dispatch' ) );
        }
    }






    public static function actions(): array {
        return array( 'dot_sync', 'dot_sync_csv', 'dot_sync_confirm', 'dot_sync_discard' );
    }






    public static function dispatch(): void {

        $post  = wp_unslash( $_POST );
        $files = $_FILES;

        $url = self::handle( is_array( $post ) ? $post : array(), is_array( $files ) ? $files : array(), get_current_user_id() );
        wp_safe_redirect( $url );
        exit;
    }









    public static function handle( array $post, array $files, int $user_id ): string {
        $back   = wp_validate_redirect( esc_url_raw( (string) ( $post['dot_back'] ?? '' ) ), admin_url( 'tools.php?page=' . \Dot\Admin\AdminPage::SLUG ) );
        $action = sanitize_key( (string) ( $post['action'] ?? '' ) );

        if ( ! in_array( $action, self::actions(), true ) || ! wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::NONCE ) ) {
            wp_die( esc_html( 'El enlace ha caducado. Vuelva a la página e inténtelo de nuevo.' ), '', array( 'response' => 403 ) );
        }
        if ( ! Guard::can_sync( $user_id ) ) {
            wp_die( esc_html( 'Su cuenta no puede sincronizar las dotaciones.' ), '', array( 'response' => 403 ) );
        }

        SyncPanel::put_notice( $user_id, self::run( $action, $post, $files, $user_id ) );
        return add_query_arg( 'dot_sync', '1', remove_query_arg( 'dot_sync', $back ) ) . '#dot-gestion';
    }










    private static function run( string $action, array $post, array $files, int $user_id ): array {
        switch ( $action ) {
            case 'dot_sync_confirm':
                return Synchronizer::confirm( sanitize_text_field( (string) ( $post['dot_token'] ?? '' ) ), $user_id );
            case 'dot_sync_discard':
                return Synchronizer::discard( $user_id );
            case 'dot_sync_csv':
                $contents = self::uploaded( $files['dot_csv'] ?? null );
                if ( is_array( $contents ) ) {
                    return $contents;
                }
                return Synchronizer::from_csv( $contents, $user_id );
            default:
                if ( 'demo' === ( $post['dot_origin'] ?? '' ) ) {
                    return Synchronizer::from_demo( $user_id );
                }
                return Synchronizer::from_google( $user_id );
        }
    }







    private static function uploaded( $file ) {
        $error = '';
        if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
            $error = 'No ha llegado ningún fichero. Elija el CSV descargado de la hoja.';
        } elseif ( (int) ( $file['size'] ?? 0 ) > CsvSource::MAX_BYTES ) {
            $error = 'El fichero es demasiado grande (más de 10 MB).';
        } elseif ( ! self::is_upload( (string) ( $file['tmp_name'] ?? '' ) ) ) {
            $error = 'El fichero no se ha subido correctamente.';
        } elseif ( 'csv' !== strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) ) ) {
            $error = 'El fichero tiene que ser un CSV (.csv).';
        }
        if ( '' !== $error ) {
            return array(
                'at'       => time(),
                'origin'   => 'csv',
                'result'   => 'error',
                'message'  => $error,
                'counts'   => array(),
                'warnings' => array(),
            );
        }

        return (string) file_get_contents( (string) $file['tmp_name'] );
    }







    private static function is_upload( string $path ): bool {






        return (bool) apply_filters( 'dot_is_uploaded_file', '' !== $path && is_uploaded_file( $path ), $path );
    }
}
}








namespace Dot\PublicFront;

use Dot\Domain\Codes;







if ( ! class_exists( 'Dot\PublicFront\Views', false ) ) {
final class Views {







    public static function page( array $m ): string {
        $centre  = 'centre' === $m['state'];
        $updated = $m['synced_at'] ? 'Datos actualizados el ' . self::when( (int) $m['synced_at'] ) : 'Todavía no hay datos sincronizados';
        $html    = '<div class="dot-app dot-embedded" id="dot-app">';
        $html   .= '<header class="dot-embedded-head"><h2 class="dot-h1">' . esc_html( $centre ? (string) $m['centre']['name'] : 'Consulta de dotaciones — ' . $m['label'] ) . '</h2>';
        $html   .= '<p class="dot-sub">' . esc_html( ( $centre ? self::centre_line( (array) $m['centre'] ) . ' · ' : '' ) . $updated ) . '.</p></header>';
        $html   .= self::consultation( $m );
        if ( isset( $m['sync'] ) ) {
            $html .= SyncViews::panel( (array) $m['sync'], true );
        }
        return $html . '</div>';
    }







    public static function consultation( array $m ): string {
        $html = '';
        foreach ( (array) $m['notices'] as $notice ) {
            $html .= self::notice( (string) $notice['type'], (string) $notice['text'] );
        }
        $foot = '<p class="dot-note">¿Algo no cuadra? Los datos proceden de la hoja del programa y se corrigen allí: contacte con quien lo coordina.</p>';
        switch ( $m['state'] ) {
            case 'login':
                return $html . self::notice( 'info', (string) $m['message'], '<a class="btn btn-primary dot-btn mt-2" href="' . esc_url( (string) $m['login_url'] ) . '">Iniciar sesión</a>' );
            case 'centre':
                return $html . self::centre( $m ) . $foot;
            case 'list':
                return $html . self::centre_list( $m ) . $foot;
            default:
                return $html . '<div class="dot-empty"><i class="bi bi-info-circle" aria-hidden="true"></i> ' . esc_html( (string) $m['message'] ) . '</div>';
        }
    }







    public static function centre_line( array $centre ): string {
        $cep   = '' !== $centre['cep_name'] ? $centre['cep_name'] : $centre['cep'];
        $place = implode( ', ', array_filter( array( (string) $centre['municipality'], (string) $centre['island'] ), 'strlen' ) );
        return implode( ' · ', array_filter( array( (string) $centre['code'], $place, '' !== $cep ? (string) $cep : 'Sin CEP asignado' ), 'strlen' ) );
    }











    private static function centre_list( array $m ): string {
        $lines  = (array) $m['lines'];
        $rows   = (array) $m['rows'];
        $picked = (string) $m['filters']['material'];

        $html  = self::filters( $m ) . self::chips( $m );
        $html .= '<p class="dot-count" id="dot-live" role="status" aria-live="polite">' . esc_html( self::count_text( $m ) ) . '</p>';
        if ( ! $rows ) {
            return $html . '<div class="dot-empty">Ningún centro coincide. Pruebe con otro nombre o quite los filtros.</div>';
        }

        $html .= '<div class="dot-card p-0"><div class="table-responsive"><table class="table table-hover dot-table dot-matrix mb-0" id="dot-centres">';
        $html .= '<thead><tr>' . self::sort_head( $m, 'nombre', 'Centro', '' );
        foreach ( $lines as $key => $line ) {
            $html .= self::sort_head( $m, (string) $key, self::line_name( (array) $line ), ' class="dot-qty' . ( (string) $key === $picked ? ' is-on' : '' ) . '" title="' . esc_attr( (string) $line['title'] ) . '"' );
        }
        $html    .= '</tr></thead><tbody>';
        $with_cep = count( (array) $m['ceps'] ) > 1;
        foreach ( $rows as $row ) {
            $html .= self::matrix_row( (array) $row, $m, $with_cep );
        }
        $html .= '</tbody>';

        if ( '' === $m['filters']['q'] ) {
            $html .= '<tfoot><tr><th scope="row">Total</th>';
            foreach ( array_keys( $lines ) as $key ) {
                $html .= '<td class="dot-qty' . ( (string) $key === $picked ? ' is-on' : '' ) . '">' . esc_html( number_format_i18n( (int) $m['totals'][ $key ] ) ) . '</td>';
            }
            $html .= '</tr></tfoot>';
        }
        $html .= '</table></div></div>';
        return $html . '<p class="dot-note dot-matrix-note">Cada cifra son las unidades asignadas al centro; «0» significa que ese material no se le asigna. Pulse un centro para ver su ficha, con el estado de cada material.</p>';
    }














    private static function sort_head( array $m, string $key, string $label, string $attrs ): string {
        $sort = (array) $m['sort'];
        $dir  = 'nombre' === $key ? 'asc' : 'desc';
        $aria = '';
        if ( $sort['by'] === $key ) {
            $dir  = 'asc' === $sort['dir'] ? 'desc' : 'asc';
            $aria = ' aria-sort="' . ( 'asc' === $sort['dir'] ? 'ascending' : 'descending' ) . '"';
        }
        $link = self::url(
            $m,
            array(
                'orden' => $key,
                'dir'   => $dir,
            )
        );
        return '<th scope="col"' . $attrs . $aria . '><a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a></th>';
    }








    private static function url( array $m, array $change ): string {
        $args = array_merge( (array) $m['filters'], self::sort_args( $m ), $change );
        return add_query_arg( array_map( 'rawurlencode', array_filter( array_map( 'strval', $args ), 'strlen' ) ), (string) $m['base'] );
    }







    private static function sort_args( array $m ): array {
        $sort = (array) $m['sort'];
        if ( 'nombre' === $sort['by'] && 'asc' === $sort['dir'] ) {
            return array();
        }
        return array(
            'orden' => (string) $sort['by'],
            'dir'   => (string) $sort['dir'],
        );
    }









    private static function matrix_row( array $row, array $m, bool $with_cep ): string {
        $picked = (string) $m['filters']['material'];
        $meta   = $row['code'] . ' · ' . $row['municipality'] . ( $with_cep && '' !== $row['cep_name'] ? ' · ' . $row['cep_name'] : '' );
        $html   = '<tr data-dot-search="' . esc_attr( $row['code'] . ' ' . $row['name'] . ' ' . $row['municipality'] ) . '">';
        $html  .= '<th scope="row"><a class="dot-link" href="' . esc_url( add_query_arg( 'centro', $row['code'], (string) $m['base'] ) ) . '">' . esc_html( $row['name'] ) . '</a>';
        $html  .= '<span class="dot-row-meta">' . esc_html( $meta ) . '</span><span class="dot-row-sum">' . esc_html( self::row_summary( $row, $m ) ) . '</span></th>';
        foreach ( array_keys( (array) $m['lines'] ) as $key ) {
            $known    = array_key_exists( $key, (array) $row['quantities'] );
            $quantity = $known ? (int) $row['quantities'][ $key ] : 0;
            $html    .= '<td class="dot-qty' . ( (string) $key === $picked ? ' is-on' : '' ) . ( $quantity > 0 ? '' : ' is-zero' ) . '">';
            $html    .= $known ? esc_html( number_format_i18n( $quantity ) ) : '<abbr title="Sin dato en la hoja">?</abbr>';
            $html    .= '</td>';
        }
        return $html . '</tr>';
    }








    private static function row_summary( array $row, array $m ): string {
        $picked = (string) $m['filters']['material'];
        if ( ! $row['has_data'] ) {
            return 'Sin datos en la hoja';
        }
        if ( '' !== $picked ) {
            return self::units( (int) ( $row['quantities'][ $picked ] ?? 0 ) );
        }
        return 0 === $row['lines'] ? 'Sin material' : $row['lines'] . ' de ' . count( (array) $m['lines'] ) . ' materiales';
    }










    private static function filters( array $m ): string {
        $filters = (array) $m['filters'];
        $html    = '<form class="dot-filters" method="get" action="' . esc_url( strtok( (string) $m['base'], '?' ) ) . '" role="search" aria-label="Buscar centros">';
        $html   .= self::base_inputs( (string) $m['base'] );

        foreach ( array_filter( array_merge( array( 'material' => (string) $filters['material'] ), self::sort_args( $m ) ), 'strlen' ) as $name => $value ) {
            $html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
        }


        foreach ( array(
            'isla'      => array( 'islands', 'Isla', 'Todas las islas' ),
            'cep'       => array( 'ceps', 'CEP de referencia', 'Todos los CEP' ),
            'municipio' => array( 'municipalities', 'Municipio', 'Todos los municipios' ),
        ) as $name => $select ) {
            if ( $m[ $select[0] ] ) {
                $html .= self::select( 'dot-' . $name, $name, $select[1], in_array( $name, (array) $m['fixed'], true ) ? '' : $select[2], (array) $m[ $select[0] ], (string) $filters[ $name ] );
            }
        }
        $html .= '<div class="dot-filter-q"><label class="form-label" for="dot-q">Buscar un centro</label>';
        $html .= '<input class="form-control" type="search" id="dot-q" name="q" maxlength="80" list="dot-centres-list" placeholder="Escriba el nombre o el código" value="' . esc_attr( (string) $filters['q'] ) . '" data-dot-live-filter="dot-centres" data-dot-live-status="dot-live" autocomplete="off">';
        $html .= '<datalist id="dot-centres-list">';
        foreach ( (array) $m['rows'] as $row ) {
            $html .= '<option value="' . esc_attr( $row['name'] ) . '" label="' . esc_attr( $row['code'] . ' · ' . $row['municipality'] ) . '"></option>';
        }
        $html .= '</datalist></div>';
        if ( $m['without'] > 0 || '' !== $filters['dotados'] ) {
            $html .= '<div class="dot-filter-check form-check"><input class="form-check-input" type="checkbox" id="dot-dotados" name="dotados" value="1"' . checked( '1', (string) $filters['dotados'], false ) . '> <label class="form-check-label" for="dot-dotados">Ocultar centros sin dotación (' . (int) $m['without'] . ')</label></div>';
        }
        $html .= '<button type="submit" class="btn btn-primary dot-btn">Buscar</button>';
        if ( array_filter( $filters, 'strlen' ) ) {
            $html .= '<a class="btn btn-link" href="' . esc_url( (string) $m['base'] ) . '">Quitar filtros</a>';
        }
        return $html . '</form>';
    }










    private static function chips( array $m ): string {
        $picked = (string) $m['filters']['material'];
        $html   = '<nav class="dot-chips" aria-labelledby="dot-chips-label"><span id="dot-chips-label">Ver qué centros reciben…</span>';
        $html  .= self::chip( 'Todo el material', '', self::url( $m, array( 'material' => '' ) ), '' === $picked );
        foreach ( (array) $m['lines'] as $key => $line ) {
            $html .= self::chip( self::line_name( (array) $line ), (string) $line['title'], self::url( $m, array( 'material' => (string) $key ) ), (string) $key === $picked );
        }
        return $html . '</nav>';
    }










    private static function chip( string $label, string $title, string $url, bool $on ): string {
        return '<a class="dot-chip' . ( $on ? ' is-on" aria-current="true' : '' ) . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . ' href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
    }







    private static function centre( array $m ): string {
        $given = array();
        $rest  = array();
        $known = false;
        foreach ( (array) $m['items'] as $item ) {
            $known = $known || null !== $item['quantity'];
            if ( (int) $item['quantity'] > 0 ) {
                $given[] = $item;
            } else {
                $rest[] = $item;
            }
        }

        $html = '';
        if ( $m['can_back'] ) {
            $html .= '<p class="dot-back"><a class="dot-link" href="' . esc_url( (string) $m['base'] ) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a la lista de centros</a></p>';
        }
        if ( ! $given ) {
            return $html . self::notice( 'info', $known ? 'Este centro no tiene material asignado en esta actuación.' : 'La hoja no tiene datos de este centro para esta actuación.' ) . self::rest( $rest );
        }

        $count = count( $given );
        $html .= '<div class="dot-card dot-lead"><p class="dot-lead-text">' . ( $m['can_back'] ? 'Este centro' : 'Su centro' ) . ' recibe <strong>' . esc_html( 1 === $count ? '1 material' : $count . ' materiales' ) . '</strong> de la actuación ' . esc_html( (string) $m['label'] ) . '.</p><p class="dot-lead-states">';
        foreach ( array_count_values( array_filter( array_column( $given, 'status' ), 'strlen' ) ) as $status => $times ) {
            $html .= self::state( (string) $status, ': ' . $times );
        }
        $html .= '</p></div><h2 class="dot-section">Material asignado</h2><ul class="dot-items">';
        foreach ( $given as $item ) {
            $html .= self::item( (array) $item );
        }
        return $html . '</ul>' . self::rest( $rest );
    }









    private static function item( array $item ): string {
        $name  = self::line_name( $item );
        $html  = '<li class="dot-item"><div class="dot-item-top"><span class="dot-item-icon" aria-hidden="true"><i class="bi bi-' . esc_attr( self::device_icon( (string) $item['device'] ) ) . '"></i></span>';
        $html .= '<p class="dot-item-qty"><strong>' . esc_html( number_format_i18n( (int) $item['quantity'] ) ) . '</strong> ' . ( 1 === (int) $item['quantity'] ? 'unidad' : 'unidades' ) . '</p>';
        $html .= '' !== $item['status'] ? self::state( (string) $item['status'] ) : '';
        $html .= '</div><h3 class="dot-item-name">' . esc_html( $name ) . '</h3>';
        if ( $name !== $item['title'] ) {
            $html .= '<p class="dot-item-desc">' . esc_html( (string) $item['title'] ) . '</p>';
        }
        return $html . '</li>';
    }







    private static function rest( array $rest ): string {
        if ( ! $rest ) {
            return '';
        }
        $count = count( $rest );
        $html  = '<details class="dot-card dot-rest"><summary class="dot-card-title">' . esc_html( 1 === $count ? '1 material de la actuación no se asigna a este centro' : $count . ' materiales de la actuación no se asignan a este centro' ) . '</summary><ul>';
        foreach ( $rest as $item ) {
            $name  = self::line_name( (array) $item );
            $more  = array_filter( array( $name !== $item['title'] ? (string) $item['title'] : '', null === $item['quantity'] ? 'Sin dato en la hoja' : '' ), 'strlen' );
            $html .= '<li><strong>' . esc_html( $name ) . '</strong>' . ( $more ? ' <span>· ' . esc_html( implode( ' — ', $more ) ) . '</span>' : '' ) . '</li>';
        }
        return $html . '</ul></details>';
    }










    private static function state( string $status, string $suffix = '' ): string {
        $looks = array(
            'entregado'       => array( 'ok', 'check2' ),
            'en distribucion' => array( 'wait', 'truck' ),
            'previsto'        => array( 'plan', 'clock' ),
        );
        $look  = $looks[ Codes::fold( $status ) ] ?? array( 'none', 'info-circle' );
        return '<span class="dot-state dot-state-' . $look[0] . '"><i class="bi bi-' . $look[1] . '" aria-hidden="true"></i> ' . esc_html( $status . $suffix ) . '</span>';
    }







    private static function device_icon( string $device ): string {
        $device = Codes::fold( $device );
        foreach ( array(
            'robot'     => 'robot',
            'impresora' => 'printer',
            'cortadora' => 'scissors',
        ) as $needle => $icon ) {
            if ( false !== strpos( $device, $needle ) ) {
                return $icon;
            }
        }
        return 'box-seam';
    }







    private static function line_name( array $line ): string {
        return '' !== (string) $line['brand'] ? (string) $line['brand'] : (string) $line['title'];
    }







    private static function units( int $units ): string {
        return 1 === $units ? '1 unidad' : number_format_i18n( $units ) . ' unidades';
    }







    private static function base_inputs( string $base ): string {
        $html  = '';
        $query = (string) wp_parse_url( $base, PHP_URL_QUERY );
        parse_str( $query, $args );
        foreach ( $args as $key => $value ) {
            if ( is_scalar( $value ) && ! in_array( $key, array( 'q', 'cep', 'isla', 'municipio', 'material', 'dotados', 'orden', 'dir', 'centro' ), true ) ) {
                $html .= '<input type="hidden" name="' . esc_attr( (string) $key ) . '" value="' . esc_attr( (string) $value ) . '">';
            }
        }
        return $html;
    }












    private static function select( string $id, string $name, string $label, string $any, array $options, string $current ): string {
        $html = '<div class="dot-filter-select"><label class="form-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select class="form-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
        if ( '' === $any ) {

            return $html . ' disabled><option>' . esc_html( (string) reset( $options ) ) . '</option></select></div>';
        }
        $html .= '><option value="">' . esc_html( $any ) . '</option>';
        foreach ( $options as $value => $text ) {
            $html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
        }
        return $html . '</select></div>';
    }










    public static function notice( string $type, string $text, string $extra = '', string $role = 'status' ): string {
        $classes = array(
            'info'    => 'info',
            'success' => 'success',
            'warning' => 'warning',
            'error'   => 'danger',
        );
        return '<div class="alert alert-' . esc_attr( $classes[ $type ] ?? 'info' ) . ' dot-alert" role="' . esc_attr( $role ) . '"><p class="mb-1 fw-semibold">' . esc_html( $text ) . '</p>' . $extra . '</div>';
    }







    private static function count_text( array $m ): string {
        $total  = (int) $m['total'];
        $text   = 1 === $total ? '1 centro' : $total . ' centros';
        $picked = (string) $m['filters']['material'];
        if ( '' === $picked ) {
            return $text . '.';
        }
        return $text . ( 1 === $total ? ' recibe ' : ' reciben ' ) . self::line_name( (array) $m['lines'][ $picked ] ) . ' · ' . self::units( (int) $m['totals'][ $picked ] ) . ' en total.';
    }







    public static function when( int $timestamp ): string {
        return (string) wp_date( 'd/m/Y H:i', $timestamp );
    }
}
}








namespace Dot\PublicFront;






if ( ! class_exists( 'Dot\PublicFront\SyncViews', false ) ) {
final class SyncViews {








    public static function panel( array $s, bool $heading ): string {
        $html = '<section class="dot-manage" id="dot-gestion" aria-labelledby="dot-manage-title">';
        if ( $heading ) {
            $html .= '<h2 class="dot-section" id="dot-manage-title">Sincronización de las dotaciones</h2>';
        } else {
            $html .= '<h2 id="dot-manage-title" class="visually-hidden">Sincronización de las dotaciones</h2>';
        }
        if ( $s['notice'] ) {
            $html .= self::result_notice( (array) $s['notice'], 'Resultado: ' );
        }
        $html .= self::sync_status( $s );
        if ( $s['pending'] ) {
            $html .= self::pending( $s );
        }
        $html .= self::sync_forms( $s );
        $html .= self::history( (array) $s['history'] );
        return $html . '</section>';
    }







    private static function sync_status( array $s ): string {
        $ok      = $s['last_success'];
        $attempt = $s['last_attempt'];
        $html    = '<div class="dot-figures">';
        $html   .= self::figure( $ok ? Views::when( (int) $ok['at'] ) : '—', 'última sincronización correcta' . ( $ok ? ' (' . $ok['by'] . ')' : '' ), 'clock-history', true );
        $html   .= self::figure( (string) ( $s['published']['centres'] ?? 0 ), 'centros publicados', 'building' );
        $html   .= self::figure( (string) ( $s['published']['records'] ?? 0 ), 'cantidades publicadas', 'list-ol' );
        $html   .= self::figure( $attempt ? (string) $attempt['result_label'] : '—', 'resultado del último intento', 'activity', true );
        $html   .= '</div>';
        $failed  = $attempt && 'success' !== SyncPanel::result_type( (string) $attempt['result'] );
        return $failed && ! $s['notice'] ? $html . self::result_notice( (array) $attempt, 'Último intento: ' ) : $html;
    }







    private static function sync_forms( array $s ): string {
        $html  = '<div class="row g-3"><div class="col-lg-6"><div class="dot-card h-100"><h2 class="dot-card-title"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Sincronizar</h2>';
        $html .= '<p class="dot-note">Aquí no se cambia nada de la hoja. Al sincronizar se lee, se comprueba y, si todo está bien, sustituye a los datos publicados. Si algo falla, siguen publicados los anteriores.</p>';
        if ( $s['google_ready'] ) {
            $html .= self::action_form( $s, 'dot_sync', '<input type="hidden" name="dot_origin" value="google">', 'Sincronizar dotaciones', 'Sincronizando…' );
        } else {
            $html .= Views::notice( 'warning', 'La conexión directa con la hoja no está configurada.', $s['can_manage'] ? '<a class="alert-link" href="' . esc_url( (string) $s['settings_url'] ) . '">Configurar la conexión</a>' : 'Puede subir el CSV de la hoja mientras la administración del sitio la configura.' );
        }
        if ( $s['demo'] ) {
            $html .= self::action_form( $s, 'dot_sync', '<input type="hidden" name="dot_origin" value="demo">', 'Sincronizar datos de demostración', 'Sincronizando…', 'btn-outline-primary' );
        }
        $html .= '</div></div><div class="col-lg-6"><div class="dot-card h-100"><h2 class="dot-card-title"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Subir un CSV de la hoja</h2>';
        $html .= '<p class="dot-note">Si la conexión no funciona: abra la pestaña de las dotaciones en la hoja, elija «Archivo → Descargar → Valores separados por comas (.csv)» y súbalo aquí. Pasa por las mismas comprobaciones.</p>';
        $html .= '<form method="post" action="' . esc_url( (string) $s['action_url'] ) . '" enctype="multipart/form-data" class="dot-upload" data-dot-busy="Importando…">';
        $html .= self::hidden( $s, 'dot_sync_csv' );
        $html .= '<label class="form-label" for="dot-csv">Fichero CSV</label><input class="form-control mb-3" type="file" id="dot-csv" name="dot_csv" accept=".csv,text/csv" required>';
        $html .= '<button type="submit" class="btn btn-outline-primary dot-btn">Importar CSV</button></form>';
        return $html . '</div></div></div>';
    }







    private static function pending( array $s ): string {
        $p     = (array) $s['pending'];
        $extra = '<p class="mb-2">Preparada por ' . esc_html( (string) $p['by'] ) . ' el ' . esc_html( Views::when( (int) $p['created_at'] ) ) . '. Traería ' . esc_html( (string) ( $p['stats']['centres'] ?? 0 ) ) . ' centros: ' . esc_html( (string) $p['added'] ) . ' nuevos, ' . esc_html( (string) $p['changed'] ) . ' con cambios y <strong>' . esc_html( (string) $p['removed_count'] ) . ' que desaparecerían</strong>.</p>';
        if ( $p['removed_lines'] ) {
            $extra .= '<p class="mb-2">Desaparecerían las líneas: <strong>' . esc_html( implode( ', ', (array) $p['removed_lines'] ) ) . '</strong>.</p>';
        }
        if ( $p['removed'] ) {
            $extra .= '<details class="mb-2"><summary>Centros que desaparecerían' . ( $p['removed_count'] > count( $p['removed'] ) ? ' (los 20 primeros)' : '' ) . '</summary><ul class="mb-0">';
            foreach ( (array) $p['removed'] as $centre ) {
                $extra .= '<li>' . esc_html( $centre['code'] . ( '' !== $centre['name'] ? ' — ' . $centre['name'] : '' ) ) . '</li>';
            }
            $extra .= '</ul></details>';
        }
        $extra .= '<div class="d-flex flex-wrap gap-2">';
        $extra .= self::action_form( $s, 'dot_sync_confirm', '<input type="hidden" name="dot_token" value="' . esc_attr( (string) $p['token'] ) . '">', 'Confirmar y publicar', 'Publicando…', '', '¿Publicar estos datos? Los centros que desaparecen dejarán de verse.' );
        $extra .= self::action_form( $s, 'dot_sync_discard', '', 'Descartar', 'Descartando…', 'btn-outline-danger' );
        $extra .= '</div>';
        return Views::notice( 'warning', 'Hay una sincronización esperando confirmación.', $extra );
    }







    private static function history( array $history ): string {
        if ( ! $history ) {
            return '';
        }
        $labels = array(
            'centres' => 'Centros',
            'added'   => 'Añadidos',
            'changed' => 'Con cambios',
            'removed' => 'Eliminados',
        );
        $html   = '<details class="dot-card mt-3"><summary class="dot-card-title">Historial de sincronizaciones</summary><div class="table-responsive mt-3"><table class="table table-sm dot-table dot-table--stack mb-0">';
        $html  .= '<caption>Las ' . count( $history ) . ' últimas, de la más reciente a la más antigua.</caption>';
        $html  .= '<thead><tr><th scope="col">Fecha</th><th scope="col">Persona</th><th scope="col">Origen</th><th scope="col">Resultado</th>';
        foreach ( $labels as $label ) {
            $html .= '<th scope="col" class="text-end">' . esc_html( $label ) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ( $history as $entry ) {
            $counts = (array) $entry['counts'];
            $html  .= '<tr><th scope="row" data-label="Fecha">' . esc_html( Views::when( (int) $entry['at'] ) ) . '</th>';
            $html  .= '<td data-label="Persona">' . esc_html( (string) $entry['by'] ) . '</td>';
            $html  .= '<td data-label="Origen">' . esc_html( (string) $entry['origin_label'] ) . '</td>';
            $html  .= '<td data-label="Resultado">' . self::result_badge( (array) $entry ) . '</td>';
            foreach ( $labels as $key => $label ) {
                $html .= '<td class="text-end dot-num" data-label="' . esc_attr( $label ) . '">' . esc_html( isset( $counts[ $key ] ) ? (string) $counts[ $key ] : '—' ) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div></details>';
    }








    private static function result_notice( array $entry, string $prefix ): string {
        $extra    = '';
        $counts   = (array) ( $entry['counts'] ?? array() );
        $warnings = (array) ( $entry['warnings'] ?? array() );
        if ( isset( $counts['centres'] ) ) {
            $extra .= '<p class="mb-1">' . esc_html( $counts['centres'] . ' centros y ' . ( $counts['lines'] ?? 0 ) . ' líneas leídas' . ( isset( $counts['added'] ) ? '; ' . $counts['added'] . ' añadidos, ' . $counts['changed'] . ' con cambios, ' . $counts['removed'] . ' eliminados' : '' ) . '.' ) . '</p>';
        }
        if ( $warnings ) {
            $extra .= '<details><summary>' . esc_html( count( $warnings ) . ' aviso(s)' ) . '</summary><ul class="mb-0">';
            foreach ( $warnings as $warning ) {
                $extra .= '<li>' . esc_html( (string) $warning ) . '</li>';
            }
            $extra .= '</ul></details>';
        }
        $type = SyncPanel::result_type( (string) $entry['result'] );
        return Views::notice( $type, $prefix . $entry['result_label'] . '. ' . $entry['message'], $extra, 'error' === $type ? 'alert' : 'status' );
    }







    private static function result_badge( array $entry ): string {
        $classes = array(
            'success' => 'dot-state-ok',
            'warning' => 'dot-state-wait',
            'error'   => 'dot-state-bad',
        );
        $class   = $classes[ SyncPanel::result_type( (string) $entry['result'] ) ] ?? 'dot-state-none';
        return '<span class="dot-state ' . esc_attr( $class ) . '">' . esc_html( (string) $entry['result_label'] ) . '</span>';
    }













    private static function action_form( array $s, string $action, string $fields, string $label, string $busy, string $modifier = '', string $confirm = '' ): string {
        $html  = '<form class="d-inline-block me-2 mb-2" method="post" action="' . esc_url( (string) $s['action_url'] ) . '" data-dot-busy="' . esc_attr( $busy ) . '"' . ( '' !== $confirm ? ' data-dot-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
        $html .= self::hidden( $s, $action ) . $fields;
        $html .= '<button type="submit" class="btn ' . esc_attr( '' !== $modifier ? $modifier : 'btn-primary' ) . ' dot-btn">' . esc_html( $label ) . '</button>';
        return $html . '</form>';
    }








    private static function hidden( array $s, string $action ): string {
        return '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">'
            . wp_nonce_field( SyncActions::NONCE, '_wpnonce', false, false )
            . '<input type="hidden" name="dot_back" value="' . esc_attr( remove_query_arg( 'dot_sync', (string) $s['back'] ) ) . '">';
    }










    private static function figure( string $value, string $label, string $icon, bool $small = false ): string {
        return '<div class="dot-figure"><i class="bi bi-' . esc_attr( $icon ) . '" aria-hidden="true"></i><strong' . ( $small ? ' class="is-text"' : '' ) . '>' . esc_html( $value ) . '</strong> <span>' . esc_html( $label ) . '</span></div>';
    }
}
}








namespace Dot\PublicFront;

use Dot\Access\Guard;
use Dot\Domain\Codes;
use Dot\Repository\Store;
use Dot\Sync\Settings;











if ( ! class_exists( 'Dot\PublicFront\Page', false ) ) {
final class Page {

    public const SHORTCODE = 'dot_allocations';






    public static function register(): void {
        add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
        Screen::register();
        add_action( 'template_redirect', array( self::class, 'protect' ) );
        add_action( 'wp_enqueue_scripts', array( self::class, 'maybe_enqueue' ) );
    }






    public static function is_app_page(): bool {
        $post = get_queried_object();
        return $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE );
    }










    public static function protect(): void {
        if ( ! self::is_app_page() ) {
            return;
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        if ( ! headers_sent() ) {
            nocache_headers();
            header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
        }
        add_filter( 'wp_robots', 'wp_robots_no_robots' );
    }






    public static function maybe_enqueue(): void {
        if ( self::is_app_page() ) {
            Assets::enqueue();
        }
    }






    public static function render(): string {
        Assets::enqueue();
        $base = get_permalink();

        $query = wp_unslash( $_GET );
        return Views::page( self::model( get_current_user_id(), is_array( $query ) ? $query : array(), is_string( $base ) ? $base : home_url( '/' ) ) );
    }










    public static function model( int $user_id, array $query, string $base, bool $sync = true ): array {
        $snapshot = Store::snapshot();
        $model    = array(
            'base'      => $base,
            'label'     => Settings::get( 'label' ),
            'synced_at' => (int) ( $snapshot['synced_at'] ?? 0 ),
            'lines'     => (array) ( $snapshot['lines'] ?? array() ),
            'state'     => 'empty',
            'message'   => '',
            'notices'   => array(),
            'can_sync'  => Guard::can_sync( $user_id ),
            'login_url' => wp_login_url( $base ),
        );

        if ( $sync && $model['can_sync'] ) {
            $model['sync'] = SyncPanel::model( $user_id, $base );
        }

        $scope = Guard::scope( $user_id );
        if ( '' !== $scope['reason'] ) {
            $model['state']   = 'login' === $scope['reason'] ? 'login' : 'empty';
            $model['message'] = Guard::reason_message( $scope['reason'] );
            return $model;
        }

        $centres = array_intersect_key( (array) $snapshot['centres'], array_flip( $scope['codes'] ) );

        $requested = self::arg( $query, 'centro' );
        if ( '' !== $requested ) {
            $code = Codes::centre( $requested );
            if ( '' !== $code && isset( $centres[ $code ] ) ) {
                return array_merge( $model, self::centre_model( $centres[ $code ], count( $centres ) > 1 ) );
            }
            $model['notices'][] = array(
                'type' => 'warning',
                'text' => 'No se puede mostrar ese centro: no existe en las dotaciones o no está en su ámbito.',
            );
        } elseif ( 1 === count( $centres ) ) {
            return array_merge( $model, self::centre_model( reset( $centres ), false ) );
        }

        return array_merge( $model, self::list_model( $centres, $query, $model['lines'] ) );
    }












    private static function list_model( array $centres, array $query, array $lines ): array {


        $chain   = array(
            'isla'      => array( 'island', 'island' ),
            'cep'       => array( 'cep', 'cep_name' ),
            'municipio' => array( 'municipality', 'municipality' ),
        );
        $filters = array();
        $options = array();
        $fixed   = array();
        $area    = $centres;
        foreach ( $chain as $name => $field ) {
            $options[ $name ] = self::options( $area, $field[0], $field[1] );
            $filters[ $name ] = self::among( $query, $name, $options[ $name ] );

            if ( 1 === count( $options[ $name ] ) && count( self::having( $area, $field[0], (string) key( $options[ $name ] ) ) ) === count( $area ) ) {
                $fixed[]          = $name;
                $filters[ $name ] = '';
            }
            $area = self::having( $area, $field[0], $filters[ $name ] );
        }
        $filters['material'] = self::among( $query, 'material', $lines );
        $filters['dotados']  = '1' === self::arg( $query, 'dotados' ) ? '1' : '';
        $filters['q']        = mb_substr( self::arg( $query, 'q' ), 0, 80 );

        $sort = self::sort_order( $query, $lines );
        $rows = self::matching( $area, $filters, $sort );


        $with    = array_filter(
            $rows,
            static function ( $row ) {
                return $row['lines'] > 0;
            }
        );
        $without = count( $rows ) - count( $with );
        if ( '' !== $filters['dotados'] ) {
            $rows = $with;
        }

        $totals = array_fill_keys( array_keys( $lines ), 0 );
        foreach ( $rows as $row ) {
            foreach ( array_intersect_key( $row['quantities'], $totals ) as $key => $quantity ) {
                $totals[ $key ] += (int) $quantity;
            }
        }

        return array(
            'state'          => 'list',
            'filters'        => $filters,
            'islands'        => $options['isla'],
            'ceps'           => $options['cep'],
            'municipalities' => $options['municipio'],
            'fixed'          => $fixed,
            'rows'           => $rows,
            'total'          => count( $rows ),
            'totals'         => $totals,
            'sort'           => $sort,
            'without'        => $without,
        );
    }











    private static function sort_order( array $query, array $lines ): array {
        $by  = self::among( $query, 'orden', $lines );
        $dir = self::arg( $query, 'dir' );
        if ( '' === $by ) {
            return array(
                'by'  => 'nombre',
                'dir' => 'desc' === $dir ? 'desc' : 'asc',
            );
        }
        return array(
            'by'  => $by,
            'dir' => 'asc' === $dir ? 'asc' : 'desc',
        );
    }









    private static function among( array $query, string $key, array $options ): string {
        $value = self::arg( $query, $key );
        return isset( $options[ $value ] ) ? $value : '';
    }









    private static function options( array $centres, string $field, string $label ): array {
        $options = array();
        foreach ( $centres as $centre ) {
            if ( '' !== $centre[ $field ] ) {
                $options[ $centre[ $field ] ] = '' !== $centre[ $label ] ? $centre[ $label ] : $centre[ $field ];
            }
        }
        asort( $options );
        return $options;
    }









    private static function having( array $centres, string $field, string $value ): array {
        if ( '' === $value ) {
            return $centres;
        }
        return array_filter(
            $centres,
            static function ( $centre ) use ( $field, $value ) {
                return (string) $centre[ $field ] === $value;
            }
        );
    }









    private static function matching( array $centres, array $filters, array $sort ): array {
        $needle = Codes::fold( $filters['q'] );
        $rows   = array();
        foreach ( $centres as $code => $centre ) {
            $haystack = Codes::fold( $code . ' ' . $centre['name'] . ' ' . $centre['municipality'] );
            if ( ( '' !== $filters['material'] && (int) ( $centre['quantities'][ $filters['material'] ] ?? 0 ) <= 0 )
                || ( '' !== $needle && false === strpos( $haystack, $needle ) ) ) {
                continue;
            }
            $rows[ $code ] = self::row( $centre );
        }
        $sign = 'desc' === $sort['dir'] ? -1 : 1;
        uasort(
            $rows,
            static function ( $a, $b ) use ( $sort, $sign ) {
                $by_name = strcmp( Codes::fold( $a['name'] ), Codes::fold( $b['name'] ) );
                if ( 'nombre' === $sort['by'] ) {
                    return $sign * $by_name;
                }

                $diff = (int) ( $a['quantities'][ $sort['by'] ] ?? -1 ) <=> (int) ( $b['quantities'][ $sort['by'] ] ?? -1 );
                return 0 !== $diff ? $sign * $diff : $by_name;
            }
        );
        return $rows;
    }







    private static function row( array $centre ): array {
        $quantities = (array) $centre['quantities'];
        return array(
            'code'         => $centre['code'],
            'name'         => $centre['name'],
            'municipality' => $centre['municipality'],
            'cep_name'     => $centre['cep_name'],
            'quantities'   => $quantities,
            'lines'        => count( array_filter( $quantities ) ),
            'has_data'     => array() !== $quantities,
        );
    }








    private static function centre_model( array $centre, bool $can_back ): array {
        $snapshot = Store::snapshot();
        $items    = array();
        foreach ( (array) $snapshot['lines'] as $key => $line ) {
            $items[] = array_merge(
                $line,
                array( 'quantity' => array_key_exists( $key, (array) $centre['quantities'] ) ? (int) $centre['quantities'][ $key ] : null )
            );
        }
        return array(
            'state'    => 'centre',
            'centre'   => $centre,
            'items'    => $items,
            'can_back' => $can_back,
        );
    }








    private static function arg( array $query, string $key ): string {
        $value = $query[ $key ] ?? '';
        return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
    }
}
}








namespace Dot\PublicFront;

use Dot\Access\Capabilities;
use Dot\Access\Guard;
use Dot\Access\Roster;
use Dot\Repository\Store;
use Dot\Sync\Settings;


















if ( ! class_exists( 'Dot\PublicFront\Screen', false ) ) {
final class Screen {

    public const ARG_TAB = 'dot_tab';

    public const APP_NAME = 'Consulta de dotaciones';




    public const BOOTSTRAP = array(
        'css'     => 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css',
        'css_sri' => 'sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB',
    );




    public const BOOTSTRAP_ICONS = array(
        'css'     => 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css',
        'css_sri' => 'sha384-nWN3KqaaVcbEsCjLSV+2jMjh62Iny/+mN3srM8TZeM8N6aj7eDl5wwYggjAJ4/sJ',
    );






    public static function register(): void {
        add_action( 'template_redirect', array( self::class, 'route' ), 1 );
        add_filter( 'show_admin_bar', array( self::class, 'show_admin_bar' ), 100 );
    }






    public static function standalone(): bool {





        return (bool) apply_filters( 'dot_standalone_page', true );
    }







    public static function tabs( int $user_id ): array {
        $tabs = array();
        if ( Guard::can_view( $user_id ) ) {
            $tabs['consulta'] = self::consultation_label( $user_id );
        }
        if ( Guard::can_sync( $user_id ) ) {
            $tabs['sincronizacion'] = 'Sincronización';
        }
        if ( Guard::can_manage_roster( $user_id ) ) {
            $tabs['mentorias'] = 'Mentorías';
        }
        return $tabs;
    }







    public static function consultation_label( int $user_id ): string {
        if ( user_can( $user_id, Capabilities::VIEW_ALL ) ) {
            return 'Todos los centros';
        }
        if ( user_can( $user_id, Capabilities::VIEW_CEP ) ) {
            return null !== Roster::assigned_centres( $user_id ) ? 'Mis centros' : 'Centros de mi CEP';
        }
        return 'Mi centro';
    }








    public static function tab( int $user_id, string $requested ): string {
        $tabs = self::tabs( $user_id );
        return isset( $tabs[ $requested ] ) ? $requested : (string) array_key_first( $tabs );
    }









    public static function url( string $base, string $tab = '', array $args = array() ): string {
        $args = array_merge( '' !== $tab && 'consulta' !== $tab ? array( self::ARG_TAB => $tab ) : array(), $args );
        return add_query_arg(
            array_filter(
                $args,
                static function ( $value ) {
                    return '' !== $value && null !== $value;
                }
            ),
            $base
        );
    }






    public static function route(): void {
        if ( ! Page::is_app_page() || ! self::standalone() ) {
            return;
        }
        $base = (string) get_permalink( get_queried_object() );
        if ( ! is_user_logged_in() ) {
            wp_safe_redirect( wp_login_url( $base ) );
            exit;
        }
        Page::protect();


        $query = wp_unslash( $_GET );

        echo self::document( self::screen( get_current_user_id(), is_array( $query ) ? $query : array(), $base ), $base );
        exit;
    }









    public static function screen( int $user_id, array $query, string $base ): array {
        $requested = isset( $query[ self::ARG_TAB ] ) && is_scalar( $query[ self::ARG_TAB ] ) ? sanitize_key( (string) $query[ self::ARG_TAB ] ) : '';
        $tab       = self::tab( $user_id, $requested );
        $label     = Settings::get( 'label' );
        $synced    = (int) ( Store::snapshot()['synced_at'] ?? 0 );
        $updated   = $synced ? 'Datos actualizados el ' . wp_date( 'd/m/Y \a \l\a\s H:i', $synced ) : 'Todavía no hay datos sincronizados';

        if ( 'sincronizacion' === $tab ) {
            return array(
                'tab'      => $tab,
                'title'    => 'Sincronización',
                'subtitle' => 'La hoja de cálculo es la fuente de los datos. Aquí se trae su última versión, se comprueba y se publica.',
                'body'     => SyncViews::panel( SyncPanel::model( $user_id, self::url( $base, $tab ) ), false ),
            );
        }

        if ( 'mentorias' === $tab ) {
            return array(
                'tab'      => $tab,
                'title'    => 'Mentorías y asesorías',
                'subtitle' => 'Quién consulta los centros de un CEP o los que tiene asignados. Quien está en una lista recibe el perfil la próxima vez que entra.',
                'body'     => \Dot\Admin\AdminPage::roster_form( self::url( $base, $tab ) ),
            );
        }

        $model = Page::model( $user_id, $query, $base, false );

        $title = Guard::can_view( $user_id ) ? self::consultation_label( $user_id ) : self::APP_NAME;
        $about = 'Dotación de la actuación ' . $label;
        if ( 'centre' === $model['state'] ) {
            $title = (string) $model['centre']['name'];
            $about = Views::centre_line( (array) $model['centre'] );
        }
        return array(
            'tab'      => $tab,
            'title'    => $title,
            'subtitle' => $about . ' · ' . $updated . '.',
            'body'     => Views::consultation( $model ),
        );
    }












    public static function show_admin_bar( $show = false ): bool {
        if ( ! is_user_logged_in() ) {
            return false;
        }
        if ( ! Page::is_app_page() || ! self::standalone() ) {
            return (bool) $show;
        }
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        return self::switched_by_admin();
    }






    private static function switched_by_admin(): bool {
        $key = 'wpfront_ure_user_switching_stack_' . COOKIEHASH;
        if ( ! class_exists( '\\WPFront\\URE\\WPFront_User_Role_Editor_Utils' ) || ! isset( $_COOKIE[ $key ] ) || ! is_string( $_COOKIE[ $key ] ) ) {
            return false;
        }

        $stack = explode( '-', (string) \WPFront\URE\WPFront_User_Role_Editor_Utils::decrypt( sanitize_text_field( wp_unslash( $_COOKIE[ $key ] ) ) ), 4 );
        if ( count( $stack ) < 3 || COOKIEHASH !== $stack[0] || ! ctype_digit( $stack[1] ) ) {
            return false;
        }
        $age   = time() - (int) $stack[1];
        $users = explode( ',', $stack[2] );
        return $age >= 0 && $age <= 12 * HOUR_IN_SECONDS && ctype_digit( $users[0] ) && user_can( (int) $users[0], 'manage_options' );
    }










    public static function deployment_chrome(): array {
        $chrome = (array) apply_filters(
            'dot_chrome',
            array(
                'head'   => '',
                'brand'  => '',
                'footer' => '',
            )
        );
        return array(
            'head'   => (string) ( $chrome['head'] ?? '' ),
            'brand'  => (string) ( $chrome['brand'] ?? '' ),
            'footer' => (string) ( $chrome['footer'] ?? '' ),
        );
    }








    public static function document( array $screen, string $base ): string {
        $chrome = self::deployment_chrome();
        $bar    = self::admin_bar();
        $out    = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">';
        $out   .= '<title>' . esc_html( $screen['title'] . ' · ' . self::APP_NAME ) . '</title>';

        $out .= '<link rel="stylesheet" href="' . esc_url( self::BOOTSTRAP['css'] ) . '" integrity="' . esc_attr( self::BOOTSTRAP['css_sri'] ) . '" crossorigin="anonymous">';

        $out .= '<link rel="stylesheet" href="' . esc_url( self::BOOTSTRAP_ICONS['css'] ) . '" integrity="' . esc_attr( self::BOOTSTRAP_ICONS['css_sri'] ) . '" crossorigin="anonymous">';
        $out .= '<style>' . Assets::contents( 'css/dot-app.css' ) . '</style>' . $bar['head'] . $chrome['head'] . '</head>';
        $out .= '<body class="dot' . ( '' !== $bar['body'] ? ' admin-bar' : '' ) . '">' . $bar['body'];
        $out .= self::chrome( $screen['tab'], $base, $chrome['brand'] );

        $out .= '<div class="dot-head"><div class="container">';
        $out .= '<h1 class="dot-h1">' . esc_html( $screen['title'] ) . '</h1>';
        if ( '' !== $screen['subtitle'] ) {
            $out .= '<p class="dot-sub">' . esc_html( $screen['subtitle'] ) . '</p>';
        }
        $out .= '</div></div>';

        $out .= '<main class="container py-4 dot-app" id="dot-app">' . $screen['body'] . '</main>';
        $out .= '<footer class="dot-foot"><div class="container">' . $chrome['footer'] . '</div></footer>';
        $out .= '<script>' . Assets::contents( 'js/dot-app.js' ) . '</script>';
        return $out . $bar['foot'] . '</body></html>';
    }







    private static function admin_bar(): array {
        global $wp_admin_bar;
        $none = array(
            'head' => '',
            'body' => '',
            'foot' => '',
        );
        if ( ! is_admin_bar_showing() || ! is_object( $wp_admin_bar ) ) {
            return $none;
        }
        ob_start();
        wp_print_styles( array( 'admin-bar', 'dashicons' ) );
        $head = (string) ob_get_clean() . '<style>html{margin-top:32px!important}@media screen and (max-width:782px){html{margin-top:46px!important}}</style>';
        ob_start();
        wp_admin_bar_render();
        $body = (string) ob_get_clean();
        ob_start();
        wp_print_scripts( array( 'admin-bar' ) );
        return array(
            'head' => $head,
            'body' => $body,
            'foot' => (string) ob_get_clean(),
        );
    }












    private static function chrome( string $current, string $base, string $brand = '' ): string {
        $user = wp_get_current_user();
        $name = (string) $user->display_name;
        $out  = '<header class="dot-top"><div class="container dot-top-in">' . $brand;
        $out .= '<a class="dot-brand" href="' . esc_url( $base ) . '"><i class="bi bi-box-seam" aria-hidden="true"></i> ' . esc_html( self::APP_NAME ) . ' <span class="dot-brand-tag">' . esc_html( Settings::get( 'label' ) ) . '</span></a>';
        $out .= '<details class="dot-yo"><summary><span class="dot-avatar" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>';
        $out .= '<span class="dot-yo-txt"><strong>' . esc_html( $name ) . '</strong><small>' . esc_html( self::role_label( $user ) ) . '</small></span></summary><div class="dot-yo-menu">';
        if ( current_user_can( 'manage_options' ) ) {
            $out .= '<a href="' . esc_url( admin_url() ) . '"><i class="bi bi-speedometer2" aria-hidden="true"></i> Escritorio</a>';
        }
        if ( Guard::can_sync( (int) $user->ID ) ) {
            $out .= '<a href="' . esc_url( admin_url( 'tools.php?page=' . \Dot\Admin\AdminPage::SLUG ) ) . '"><i class="bi bi-gear" aria-hidden="true"></i> Herramientas → Dotaciones</a>';
        }

        if ( current_user_can( 'switch_users' ) ) {
            $out .= '<a href="' . esc_url( admin_url( 'users.php' ) ) . '"><i class="bi bi-people" aria-hidden="true"></i> Ver como otro usuario</a>';
        }
        $out .= '<a href="' . esc_url( wp_logout_url( $base ) ) . '"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Salir</a></div></details>';
        $out .= '</div></header>';


        $tabs = self::tabs( (int) $user->ID );
        if ( count( $tabs ) < 2 ) {
            return $out;
        }
        $out .= '<nav class="dot-nav" aria-label="Secciones"><div class="container"><ul class="nav">';
        foreach ( $tabs as $key => $label ) {
            $active = $key === $current;
            $out   .= '<li class="nav-item"><a class="nav-link' . ( $active ? ' active' : '' ) . '"' . ( $active ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $base, $key ) ) . '">' . esc_html( $label ) . '</a></li>';
        }
        return $out . '</ul></div></nav>';
    }







    public static function role_label( \WP_User $user ): string {
        if ( in_array( 'administrator', (array) $user->roles, true ) || is_super_admin( $user->ID ) ) {
            return 'Administración';
        }

        if ( null !== Roster::assigned_centres( (int) $user->ID ) ) {
            return 'Centros asignados';
        }
        $names = wp_roles()->role_names;
        foreach ( array( 'dot_programme_manager', 'dot_cep_adviser', 'dot_mentor', 'dot_school_head' ) as $role ) {
            if ( in_array( $role, (array) $user->roles, true ) ) {
                $label = (string) preg_replace( '/^Dotaciones:\s*/u', '', translate_user_role( $names[ $role ] ?? $role ) );
                return mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 );
            }
        }
        $by_cap = array(
            Capabilities::VIEW_ALL => 'Responsable del programa',
            Capabilities::VIEW_CEP => 'Mentoría o asesoría',
            Capabilities::VIEW_OWN => 'Equipo directivo',
        );
        foreach ( $by_cap as $cap => $label ) {
            if ( user_can( $user, $cap ) ) {
                return $label;
            }
        }
        return 'Sin perfil en el aplicativo';
    }
}
}








namespace Dot\Admin;

use Dot\Access\Capabilities;
use Dot\Access\Guard;
use Dot\Access\Roster;
use Dot\Access\UserScope;
use Dot\PublicFront\Assets;
use Dot\PublicFront\SyncPanel;
use Dot\PublicFront\SyncViews;
use Dot\PublicFront\Views;
use Dot\Sync\Settings;









if ( ! class_exists( 'Dot\Admin\AdminPage', false ) ) {
final class AdminPage {

    public const SLUG         = 'dot-dotaciones';
    public const NONCE        = 'dot_save_settings';
    public const ROSTER_NONCE = 'dot_save_roster';






    public static function register(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ) );
        add_action( 'admin_post_' . self::NONCE, array( self::class, 'save' ) );
        add_action( 'admin_post_' . self::ROSTER_NONCE, array( self::class, 'save_roster' ) );
    }






    public static function menu(): void {
        $hook = add_management_page( 'Dotaciones', 'Dotaciones', Capabilities::SYNC, self::SLUG, array( self::class, 'render' ) );
        if ( $hook ) {
            add_action( 'load-' . $hook, array( Assets::class, 'enqueue' ) );
        }

        if ( ! current_user_can( Capabilities::SYNC ) && current_user_can( Capabilities::MANAGE ) ) {
            add_management_page( 'Dotaciones', 'Dotaciones', Capabilities::MANAGE, self::SLUG, array( self::class, 'render' ) );
        }
    }






    public static function render(): void {
        $user_id = get_current_user_id();
        if ( ! Guard::can_sync( $user_id ) ) {
            wp_die( esc_html( 'Su cuenta no puede gestionar las dotaciones.' ), '', array( 'response' => 403 ) );
        }
        $back = admin_url( 'tools.php?page=' . self::SLUG );
        echo '<div class="wrap"><h1>Dotaciones</h1><div class="dot-app dot-admin">';
        echo SyncViews::panel( SyncPanel::model( $user_id, $back ), false ); 
        if ( Guard::can_manage( $user_id ) ) {
            echo self::settings_form( $back ); 
        }
        if ( Guard::can_manage_roster( $user_id ) ) {
            echo self::roster_form( $back ); 
        }
        echo '</div></div>';
    }







    public static function settings_form( string $back ): string {
        $settings = Settings::all();
        $email    = Settings::service_account_email();
        $errors   = get_transient( 'dot_settings_errors_' . get_current_user_id() );
        delete_transient( 'dot_settings_errors_' . get_current_user_id() );

        $html = '<section class="dot-manage" aria-labelledby="dot-settings-title"><h2 id="dot-settings-title">Conexión con la hoja</h2>';
        if ( is_array( $errors ) && $errors ) {
            $list = '<ul>';
            foreach ( $errors as $error ) {
                $list .= '<li>' . esc_html( (string) $error ) . '</li>';
            }
            $html .= Views::notice( 'error', 'Algunos ajustes no se han guardado:', $list . '</ul>', 'alert' );
        } elseif ( false !== $errors ) {
            $html .= Views::notice( 'success', 'Ajustes guardados.' );
        }
        $html .= '<p>La lectura es de solo lectura, con una cuenta de servicio de Google. Comparta la hoja con la dirección de la cuenta como <strong>lectora</strong>. La credencial no se vuelve a mostrar una vez guardada.</p>';
        $html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        $html .= '<input type="hidden" name="action" value="' . esc_attr( self::NONCE ) . '">' . wp_nonce_field( self::NONCE, '_wpnonce', false, false );
        $html .= '<input type="hidden" name="dot_back" value="' . esc_attr( $back ) . '">';
        $html .= '<table class="form-table" role="presentation"><tbody>';
        $html .= self::row( 'dot-sheet-id', 'Identificador de la hoja', '<input class="regular-text" type="text" id="dot-sheet-id" name="spreadsheet_id" value="' . esc_attr( $settings['spreadsheet_id'] ) . '"' . ( Settings::locked( 'spreadsheet_id' ) ? ' readonly' : '' ) . ' autocomplete="off"><p class="description">La parte de la dirección de la hoja entre <code>/d/</code> y <code>/edit</code>.' . ( Settings::locked( 'spreadsheet_id' ) ? ' Fijado en la configuración del servidor.' : '' ) . '</p>' );
        $html .= self::row( 'dot-sheet', 'Pestaña', '<input class="regular-text" type="text" id="dot-sheet" name="sheet" value="' . esc_attr( $settings['sheet'] ) . '" required>' );
        $html .= self::row( 'dot-programme', 'Programa que se importa', '<input class="regular-text" type="text" id="dot-programme" name="programme" value="' . esc_attr( $settings['programme'] ) . '" required><p class="description">Valor de la fila «Proyecto/Programa de inversión» de las columnas de la actuación.</p>' );
        $html .= self::row( 'dot-label', 'Nombre de la actuación en pantalla', '<input class="regular-text" type="text" id="dot-label" name="label" value="' . esc_attr( $settings['label'] ) . '" required>' );
        if ( Settings::locked( 'credentials' ) ) {
            $cred = '<p>Fijada en la configuración del servidor.</p>';
        } else {
            $cred  = '<textarea class="large-text code" rows="4" id="dot-credentials" name="credentials" autocomplete="off" spellcheck="false" placeholder="' . esc_attr( '' !== $email ? 'Guardada. Pegue otra para sustituirla.' : 'Pegue aquí el JSON de la cuenta de servicio.' ) . '"></textarea>';
            $cred .= '' !== $email ? '<p><label><input type="checkbox" name="forget_credentials" value="1"> Borrar la credencial guardada</label></p>' : '';
        }
        $cred .= '<p class="description">' . ( '' !== $email ? 'Cuenta de servicio: <code>' . esc_html( $email ) . '</code>' : 'Sin credencial.' ) . '</p>';
        $html .= self::row( 'dot-credentials', 'Credencial de la cuenta de servicio', $cred );
        $html .= '</tbody></table><p><button type="submit" class="button button-primary">Guardar ajustes</button></p></form></section>';
        return $html;
    }






    public static function save(): void {

        $post = wp_unslash( $_POST );
        wp_safe_redirect( self::handle_save( is_array( $post ) ? $post : array(), get_current_user_id() ) );
        exit;
    }








    public static function handle_save( array $post, int $user_id ): string {
        if ( ! wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::NONCE ) || ! Guard::can_manage( $user_id ) ) {
            wp_die( esc_html( 'No tiene permiso para cambiar estos ajustes.' ), '', array( 'response' => 403 ) );
        }
        set_transient( 'dot_settings_errors_' . $user_id, Settings::save( $post ), 300 );
        return wp_validate_redirect( esc_url_raw( (string) ( $post['dot_back'] ?? '' ) ), admin_url( 'tools.php?page=' . self::SLUG ) );
    }







    public static function roster_form( string $back ): string {
        $result = get_transient( 'dot_roster_result_' . get_current_user_id() );
        delete_transient( 'dot_roster_result_' . get_current_user_id() );

        $html = '<section class="dot-manage" aria-labelledby="dot-roster-title"><h2 id="dot-roster-title">Mentorías y asesorías</h2>';
        if ( is_array( $result ) ) {
            $discarded = (int) $result['discarded'];
            $text      = 'Listas guardadas: ' . (int) $result['kept'] . ' personas.';
            if ( $discarded ) {
                $text .= ' ' . ( 1 === $discarded ? '1 línea descartada' : $discarded . ' líneas descartadas' ) . ' por no tener la forma «usuario» o «usuario;código de ocho cifras» (el usuario puede ser el correo), o por repetir usuario.';
            }
            $html .= Views::notice( $discarded ? 'warning' : 'success', $text );
        }
        $html .= '<p><strong>Las listas son opcionales.</strong> Solo verán las dotaciones las personas que estén en alguna (o a quienes se dé el perfil a mano en Usuarios). Quien entra en una lista recibe el perfil la próxima vez que inicia sesión, aunque todavía no tenga cuenta en este sitio; quien sale, lo pierde.</p>';
        $html .= '<p>Una línea por persona, con el usuario con el que inicia sesión o el correo de su cuenta. Lo que va tras <code>#</code> es un comentario y se conserva: sirve para agrupar por CEP o anotar el tipo de mentoría (<code># CEP Norte — programa A</code>).</p>';
        $html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        $html .= '<input type="hidden" name="action" value="' . esc_attr( self::ROSTER_NONCE ) . '">' . wp_nonce_field( self::ROSTER_NONCE, '_wpnonce', false, false );
        $html .= '<input type="hidden" name="dot_back" value="' . esc_attr( $back ) . '">';
        foreach ( array(
            'roster_mentor'  => array( 'Mentorías (por CEP)', 'Ven los centros de su CEP. Cada línea: <code>usuario;código del CEP</code>. Sin código vale el CEP de su cuenta.' ),
            'roster_centres' => array( 'Personas con centros asignados', 'Ven solo sus centros, no los de su CEP. Cada línea: <code>usuario;</code> y los códigos de sus centros separados por espacios (<code>usuario;90000001 90000002 90000003</code>).' ),
            'roster_adviser' => array( 'Asesorías de CEP', 'Ven los centros de su CEP. Cada línea: <code>usuario;código del CEP</code>. Sin código vale el CEP de su cuenta.' ),
        ) as $field => $text ) {
            $id    = 'dot-' . $field;
            $html .= '<div class="dot-roster-list mb-4" style="margin:1.5em 0">';
            $html .= '<label class="form-label fw-semibold" style="display:block;font-weight:600;font-size:1.05em" for="' . esc_attr( $id ) . '">' . esc_html( $text[0] ) . '</label>';

            $html .= '<p class="form-text description" style="margin:.25em 0 .5em" id="' . esc_attr( $id ) . '-help">' . wp_kses( $text[1], array( 'code' => array() ) ) . '</p>';
            $html .= '<textarea class="large-text code form-control font-monospace" style="width:100%;box-sizing:border-box" rows="12" wrap="off" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" aria-describedby="' . esc_attr( $id ) . '-help" autocomplete="off" spellcheck="false">' . esc_textarea( Roster::text( $field ) ) . '</textarea>';
            $html .= '</div>';
        }
        $ceps = UserScope::known_ceps();
        if ( $ceps ) {
            $html .= '<details><summary>Códigos de los CEP de la hoja</summary><ul>';
            foreach ( $ceps as $code => $name ) {
                $html .= '<li><code>' . esc_html( (string) $code ) . '</code> ' . esc_html( $name ) . '</li>';
            }
            $html .= '</ul></details>';
        }
        return $html . '<p><button type="submit" class="button button-primary btn btn-primary">Guardar listas</button></p></form></section>';
    }






    public static function save_roster(): void {

        $post = wp_unslash( $_POST );
        wp_safe_redirect( self::handle_roster( is_array( $post ) ? $post : array(), get_current_user_id() ) );
        exit;
    }








    public static function handle_roster( array $post, int $user_id ): string {
        if ( ! wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::ROSTER_NONCE ) || ! Guard::can_manage_roster( $user_id ) ) {
            wp_die( esc_html( 'No tiene permiso para cambiar estas listas.' ), '', array( 'response' => 403 ) );
        }
        set_transient( 'dot_roster_result_' . $user_id, Roster::save( $post ), 300 );
        return wp_validate_redirect( esc_url_raw( (string) ( $post['dot_back'] ?? '' ) ), admin_url( 'tools.php?page=' . self::SLUG ) );
    }









    private static function row( string $id, string $label, string $field ): string {
        return '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>' . $field . '</td></tr>';
    }
}
}








namespace Dot\Admin;

use Dot\Access\Capabilities;
use Dot\Access\UserScope;
use Dot\Domain\Codes;






if ( ! class_exists( 'Dot\Admin\UserFields', false ) ) {
final class UserFields {

    public const NONCE = 'dot_user_cep';






    public static function register(): void {
        add_action( 'show_user_profile', array( self::class, 'render' ) );
        add_action( 'edit_user_profile', array( self::class, 'render' ) );
        add_action( 'personal_options_update', array( self::class, 'save' ) );
        add_action( 'edit_user_profile_update', array( self::class, 'save' ) );
    }







    public static function render( $user ): void {
        if ( ! $user instanceof \WP_User || ! current_user_can( Capabilities::MANAGE ) ) {
            return;
        }
        $current = UserScope::assigned_cep( $user->ID );
        $ceps    = UserScope::known_ceps();
        $derived = UserScope::cep_code( $user->ID );

        echo '<h2>Dotaciones</h2><table class="form-table" role="presentation"><tbody><tr>';
        echo '<th scope="row"><label for="dot-cep-code">CEP de referencia</label></th><td>';
        wp_nonce_field( self::NONCE, 'dot_user_cep_nonce' );
        echo '<select id="dot-cep-code" name="dot_cep_code"><option value="">El de su cuenta (si es un CEP)</option>';
        if ( '' !== $current && ! isset( $ceps[ $current ] ) ) {
            $ceps[ $current ] = $current;
        }
        foreach ( $ceps as $code => $name ) {
            echo '<option value="' . esc_attr( (string) $code ) . '"' . selected( $current, (string) $code, false ) . '>' . esc_html( $code . ' — ' . $name ) . '</option>';
        }
        echo '</select><p class="description">Para mentorías y asesorías: ven los centros de este CEP. ';
        echo esc_html( '' !== $derived ? 'Ahora mismo se usa el ' . $derived . '.' : 'Ahora mismo no tiene ninguno: no ve ningún centro.' );
        echo '</p></td></tr></tbody></table>';
    }







    public static function save( $user_id ): void {
        $user_id = (int) $user_id;
        if ( ! current_user_can( Capabilities::MANAGE ) || ! current_user_can( 'edit_user', $user_id ) ) {
            return;
        }
        if ( ! isset( $_POST['dot_user_cep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dot_user_cep_nonce'] ) ), self::NONCE ) ) {
            return;
        }
        $code = isset( $_POST['dot_cep_code'] ) ? sanitize_text_field( wp_unslash( $_POST['dot_cep_code'] ) ) : '';
        UserScope::set_assigned_cep( $user_id, Codes::is_centre( $code ) ? $code : '' );
    }
}
}








namespace Dot\Admin;

use Dot\Sync\Settings;








if ( ! class_exists( 'Dot\Admin\Backup', false ) ) {
final class Backup {

    public const ROUTE_NAMESPACE = 'dot/v1';






    public static function register(): void {
        add_action( 'rest_api_init', array( self::class, 'routes' ) );
    }






    public static function routes(): void {
        register_rest_route(
            self::ROUTE_NAMESPACE,
            '/backup',
            array(
                'methods'             => 'GET',
                'callback'            => array( self::class, 'export' ),
                'permission_callback' => static function () {
                    return current_user_can( 'manage_options' );
                },
            )
        );
    }






    public static function export(): \WP_REST_Response {
        global $wpdb;

        $options = array();

        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM ' . $wpdb->options . ' WHERE option_name LIKE %s ORDER BY option_name', $wpdb->esc_like( 'dot_' ) . '%' ) );
        foreach ( $rows as $row ) {

            if ( 'dot_sync_lock' !== $row->option_name ) {
                $options[ $row->option_name ] = maybe_unserialize( $row->option_value );
            }
        }


        if ( ! empty( $options[ Settings::OPTION ]['credentials'] ) ) {
            $options[ Settings::OPTION ]['credentials'] = 'omitida';
        }



        $user_options = array();

        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_key, meta_value FROM ' . $wpdb->usermeta . ' WHERE meta_key LIKE %s ORDER BY user_id, meta_key', $wpdb->esc_like( $wpdb->get_blog_prefix() . 'dot_' ) . '%' ) );
        foreach ( $rows as $row ) {
            $user_options[] = array(
                'user_id' => (int) $row->user_id,
                'key'     => $row->meta_key,
                'value'   => maybe_unserialize( $row->meta_value ),
            );
        }

        return new \WP_REST_Response(
            array(
                'version'      => \defined( 'DOT_VERSION' ) ? DOT_VERSION : 'dev',
                'generated'    => gmdate( 'c' ),
                'site'         => home_url( '/' ),
                'options'      => $options,
                'user_options' => $user_options,
            )
        );
    }
}
}








namespace Dot;

use Dot\Access\Capabilities;
use Dot\Access\CentreLock;
use Dot\Access\Roster;
use Dot\Admin\AdminPage;
use Dot\Admin\Backup;
use Dot\Admin\UserFields;
use Dot\PublicFront\Page;
use Dot\PublicFront\SyncActions;
use Dot\Repository\Store;





if ( ! class_exists( 'Dot\App', false ) ) {
final class App {






    private static $booted = false;






    public static function boot(): void {
        if ( self::$booted ) {
            return;
        }
        self::$booted = true;

        add_action( 'init', array( Capabilities::class, 'grant_caps_to_roles' ), 11 );
        add_action( 'init', array( Page::class, 'register' ) );
        foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
            add_action( $hook . Store::SNAPSHOT, array( Store::class, 'forget' ) );
        }
        CentreLock::register();
        Roster::register();
        SyncActions::register();
        AdminPage::register();
        UserFields::register();
        Backup::register();
    }
}
}


\Dot\PublicFront\Assets::set_inline( array (
  'css/dot-app.css' => '/* La piel de los aplicativos hermanos: los mismos colores, cabecera, menú de
   la cuenta, pestañas, título, tarjetas, cifras y pie (ADR-0013). */

.dot,
.dot-app {
    --dot-brand: #1b4f8a;
    --dot-brand-dark: #123a68;
    --dot-brand-cont: #e3ecf7;
    --dot-line: #e4e7eb;
    --dot-soft: #f7f8fa;
    --dot-sup-2: #f4f6f9;
    --dot-text: #1c2024;
    --dot-text-2: #5a6672;
    --dot-foot-bg: #05395c;
    --dot-ok: #1f6b45;
    --dot-ok-cont: #e4f0e8;
    --dot-wait: #8a5a12;
    --dot-wait-cont: #f9efe0;
    --dot-bad: #a8342c;
    --dot-bad-cont: #fae9e7;
    --dot-e1: 0 1px 2px rgba(16, 24, 40, .05), 0 1px 3px rgba(16, 24, 40, .07);
    --dot-e2: 0 2px 4px rgba(16, 24, 40, .05), 0 4px 12px rgba(16, 24, 40, .09);
    --dot-r: 12px;
    --dot-width: 1200px;
    --bs-primary: #1b4f8a;
    --bs-primary-rgb: 27, 79, 138;
    --bs-link-color: #1b4f8a;
    --bs-link-color-rgb: 27, 79, 138;
    --bs-link-hover-color: #123a68;
}

/* El documento propio */
body.dot {
    background: var(--dot-soft);
    color: var(--dot-text);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}
body.dot main { flex: 1 0 auto; }
.dot .container { max-width: var(--dot-width); }

/* Cabecera: marca del despliegue (si la hay), nombre del aplicativo y la cuenta */
.dot-top { background: #fff; border-bottom: 1px solid var(--dot-line); }
.dot-top-in { display: flex; align-items: center; gap: 14px; min-height: 72px; flex-wrap: wrap; padding-top: 10px; padding-bottom: 10px; }
.dot-brand { color: var(--dot-brand); font-weight: 700; font-size: 18px; letter-spacing: -.02em; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
.dot-brand:hover { color: var(--dot-brand-dark); }
.dot-brand-tag { padding: 2px 9px; border-radius: 999px; background: var(--dot-brand-cont); font-size: 12px; font-weight: 700; letter-spacing: 0; }
.dot-yo { margin-left: auto; position: relative; }
.dot-yo > summary { list-style: none; display: flex; align-items: center; gap: 10px; cursor: pointer; border-radius: 12px; padding: 4px 6px; }
.dot-yo > summary::-webkit-details-marker { display: none; }
.dot-yo > summary:hover,
.dot-yo[open] > summary { background: var(--dot-sup-2); }
.dot-avatar { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 50%; background: var(--dot-brand-cont); color: var(--dot-brand); font-size: 13px; font-weight: 700; }
.dot-yo-txt { display: flex; flex-direction: column; line-height: 1.25; }
.dot-yo-txt strong { font-size: 14px; font-weight: 600; }
.dot-yo-txt small { font-size: 12.5px; color: var(--dot-text-2); }
.dot-yo-menu { position: absolute; right: 0; top: calc(100% + 6px); min-width: 15rem; padding: 6px; background: #fff; border: 1px solid var(--dot-line); border-radius: 12px; box-shadow: var(--dot-e2); z-index: 1050; display: grid; }
.dot-yo-menu a { padding: 10px 12px; border-radius: 8px; color: var(--dot-text); text-decoration: none; font-size: 14px; display: flex; gap: 8px; align-items: center; }
.dot-yo-menu a:hover { background: var(--dot-sup-2); color: var(--dot-brand); }

/* Pestañas */
.dot-nav { background: #fff; border-bottom: 1px solid var(--dot-line); }
.dot-nav .nav { flex-wrap: nowrap; overflow-x: auto; gap: 4px; }
.dot-nav .nav-link { display: flex; align-items: center; min-height: 48px; padding: 0 16px; font-size: 14.5px; color: var(--dot-text-2); border-bottom: 3px solid transparent; white-space: nowrap; }
.dot-nav .nav-link:hover { color: var(--dot-brand); }
.dot-nav .nav-link.active { color: var(--dot-brand); font-weight: 700; border-bottom-color: var(--dot-brand); }

/* Título de la pantalla */
.dot-head { padding: 28px 0 4px; }
.dot-h1 { font-size: 27px; font-weight: 700; letter-spacing: -.02em; margin: 0 0 4px; }
.dot-sub { color: var(--dot-text-2); margin: 0; }

/* Pie: solo lo que pone quien despliega */
.dot-foot { background: var(--dot-foot-bg); color: #fff; font-size: 13px; padding: 18px 0; }
.dot-foot .container { display: flex; flex-wrap: wrap; gap: 8px 24px; align-items: baseline; min-height: 1em; }
.dot-foot a { color: #fff; text-decoration: underline; }

/* Contenido */
.dot-app .dot-card { background: #fff; border: 1px solid var(--dot-line); border-radius: var(--dot-r); padding: 22px; margin-bottom: 18px; }
.dot-app .dot-card-title { font-size: 15px; font-weight: 700; margin: 0 0 14px; display: flex; gap: 8px; align-items: center; }
.dot-app summary.dot-card-title { cursor: pointer; margin: 0; }
.dot-app .dot-section { font-size: 20px; font-weight: 700; margin: 28px 0 14px; }
.dot-app .dot-note { color: var(--dot-text-2); font-size: 14px; }
.dot-app .dot-empty { padding: 24px; background: #fff; border: 1px solid var(--dot-line); border-radius: var(--dot-r); color: var(--dot-text-2); }
.dot-app .dot-btn { border-radius: 999px; padding: .5rem 1.4rem; font-weight: 700; }
.dot-app .dot-alert { border-radius: var(--dot-r); }
.dot-app .dot-link { color: var(--dot-brand); font-weight: 600; text-decoration: none; }
.dot-app .dot-link:hover { text-decoration: underline; }
.dot-app .dot-back { margin: 0 0 14px; }

/* Cifras */
.dot-app .dot-figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-bottom: 18px; }
.dot-app .dot-figure { background: #fff; border-radius: var(--dot-r); box-shadow: var(--dot-e1); padding: 16px 18px; position: relative; }
.dot-app .dot-figure .bi { position: absolute; right: 16px; top: 14px; color: var(--dot-brand); opacity: .35; font-size: 22px; }
.dot-app .dot-figure strong { display: block; font-size: 32px; line-height: 1.1; letter-spacing: -.03em; }
.dot-app .dot-figure strong.is-text { font-size: 19px; line-height: 1.5; letter-spacing: 0; }
.dot-app .dot-figure span { font-size: 12.5px; color: var(--dot-text-2); }

/* Filtros */
.dot-app .dot-filters { display: flex; flex-wrap: wrap; gap: 10px 12px; margin-bottom: 14px; align-items: flex-end; }
.dot-app .dot-filters .form-label { display: block; margin-bottom: 4px; font-size: 13px; font-weight: 600; color: var(--dot-text-2); }
.dot-app .dot-filter-q { flex: 2 1 18rem; }
.dot-app .dot-filter-select { flex: 1 1 13.5rem; }
.dot-app .dot-filter-check { padding-bottom: 7px; white-space: nowrap; }

/* Los materiales, para quedarse con los centros que reciben uno */
.dot-app .dot-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
.dot-app .dot-chips > span { flex-basis: 100%; font-size: 13px; font-weight: 600; color: var(--dot-text-2); }
.dot-app .dot-chip { padding: 6px 14px; border: 1px solid #b9c1ca; border-radius: 999px; background: #fff; color: var(--dot-text); font-size: 14px; font-weight: 600; text-decoration: none; }
.dot-app .dot-chip:hover { border-color: var(--dot-brand); color: var(--dot-brand); }
.dot-app .dot-chip.is-on { background: var(--dot-brand); border-color: var(--dot-brand); color: #fff; }
.dot-app .dot-count { margin: 0 0 12px; font-weight: 600; }

/* Estados */
.dot-app .dot-state { display: inline-block; padding: .25em .7em; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.dot-app .dot-state-ok { background: var(--dot-ok-cont); color: var(--dot-ok); }
.dot-app .dot-state-wait { background: var(--dot-wait-cont); color: var(--dot-wait); }
.dot-app .dot-state-bad { background: var(--dot-bad-cont); color: var(--dot-bad); }
.dot-app .dot-state-plan { background: var(--dot-brand-cont); color: var(--dot-brand); }
.dot-app .dot-state-none { background: var(--dot-sup-2); color: var(--dot-text-2); }

/* Ficha: una tarjeta por material que el centro recibe, y aparte lo que no */
.dot-app .dot-lead { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 24px; }
.dot-app .dot-lead p { margin: 0; }
.dot-app .dot-lead-text { font-size: 18px; }
.dot-app .dot-lead-states { display: flex; flex-wrap: wrap; gap: 8px; }
.dot-app .dot-items { list-style: none; margin: 0 0 18px; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(18rem, 100%), 1fr)); gap: 16px; }
.dot-app .dot-item { background: #fff; border: 1px solid var(--dot-line); border-radius: var(--dot-r); padding: 20px; }
.dot-app .dot-item-top { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
.dot-app .dot-item-top .dot-state { margin-left: auto; }
.dot-app .dot-item-icon { display: grid; place-items: center; flex: 0 0 auto; width: 44px; height: 44px; border-radius: 10px; background: var(--dot-brand-cont); color: var(--dot-brand); font-size: 22px; }
.dot-embedded .dot-item-icon { display: none; }
.dot-app .dot-item-qty { margin: 0; font-size: 14px; color: var(--dot-text-2); }
.dot-app .dot-item-qty strong { font-size: 34px; line-height: 1; letter-spacing: -.03em; color: var(--dot-text); font-variant-numeric: tabular-nums; }
.dot-app .dot-item-name { margin: 0; font-size: 17px; font-weight: 700; }
.dot-app .dot-item-desc { margin: 0; font-size: 14px; color: var(--dot-text-2); }
/* `dot-card-title` es flex y se come el triángulo: aquí hace falta para que se vea que se abre. */
.dot-app .dot-rest > summary { display: list-item; }
.dot-app .dot-rest ul { list-style: none; margin: 12px 0 0; padding: 0; display: grid; gap: 8px; font-size: 14px; }
.dot-app .dot-rest span { color: var(--dot-text-2); }

/* Tablas */
.dot-app .dot-table { background: #fff; font-size: 14px; }
.dot-app .dot-table caption { caption-side: top; color: var(--dot-text-2); font-size: 13px; padding-top: 12px; }
.dot-app .dot-table thead th { font-size: 12.5px; color: var(--dot-text-2); font-weight: 600; white-space: nowrap; background: var(--dot-sup-2); }
.dot-app .dot-table td,
.dot-app .dot-table th { padding: 12px 10px; vertical-align: middle; }
.dot-app .dot-table .dot-num { font-variant-numeric: tabular-nums; font-size: 15px; }

/* Centros por materiales: una fila por centro y una columna por material */
.dot-app .dot-matrix tbody th { position: sticky; left: 0; z-index: 1; min-width: 15rem; font-weight: 400; }
.dot-app .dot-matrix .dot-row-meta { display: block; font-size: 12.5px; color: var(--dot-text-2); }
.dot-app .dot-matrix .dot-row-sum { display: none; font-size: 13px; font-weight: 600; }
.dot-app .dot-matrix .dot-qty { min-width: 4.5rem; text-align: center; font-size: 15px; font-weight: 600; font-variant-numeric: tabular-nums; }
.dot-app .dot-matrix thead .dot-qty { font-size: 12.5px; white-space: normal; vertical-align: bottom; }
/* Las cabeceras ordenan: son enlaces, y la columna por la que se ordena lleva su flecha. */
.dot-app .dot-matrix thead a { color: inherit; text-decoration: none; }
.dot-app .dot-matrix thead a:hover { color: var(--dot-brand); text-decoration: underline; }
.dot-app .dot-matrix th[aria-sort="ascending"] a::after { content: " ▲"; font-size: 9px; }
.dot-app .dot-matrix th[aria-sort="descending"] a::after { content: " ▼"; font-size: 9px; }
.dot-app .dot-matrix .is-zero { color: var(--dot-text-2); font-weight: 400; }
.dot-app .dot-matrix .is-on { background: #eef3fa; }
.dot-app .dot-matrix thead .is-on { background: var(--dot-brand-cont); color: var(--dot-brand-dark); }
.dot-app .dot-matrix tfoot th,
.dot-app .dot-matrix tfoot td { background: var(--dot-sup-2); font-weight: 700; border-top: 2px solid #cfd5dc; }
.dot-app .dot-matrix abbr { text-decoration: none; cursor: help; }

/* Al sincronizar, el botón avisa de que está trabajando. */
.dot-is-busy::before { content: ""; display: inline-block; width: 1em; height: 1em; margin-right: .5em; vertical-align: -.15em; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: dot-spin .8s linear infinite; }
@keyframes dot-spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .dot-is-busy::before { animation: none; } }

/* Los botones, del color del aplicativo y no del azul de Bootstrap */
.dot-app .btn-primary { --bs-btn-bg: var(--dot-brand); --bs-btn-border-color: var(--dot-brand); --bs-btn-hover-bg: var(--dot-brand-dark); --bs-btn-hover-border-color: var(--dot-brand-dark); --bs-btn-active-bg: var(--dot-brand-dark); --bs-btn-active-border-color: var(--dot-brand-dark); }
.dot-app .btn-outline-primary { --bs-btn-color: var(--dot-brand); --bs-btn-border-color: var(--dot-brand); --bs-btn-hover-bg: var(--dot-brand); --bs-btn-hover-border-color: var(--dot-brand); --bs-btn-active-bg: var(--dot-brand); --bs-btn-active-border-color: var(--dot-brand); }

/* Móvil: cada fila de tabla se convierte en una tarjeta con sus rótulos. */
@media (max-width: 640px) {
    .dot-yo-txt { display: none; }
    /* Las cantidades no caben: cada centro enseña su resumen y se abre su ficha. */
    .dot-app .dot-matrix thead,
    .dot-app .dot-matrix tfoot,
    .dot-app .dot-matrix .dot-qty,
    .dot-app .dot-matrix-note { display: none; }
    .dot-app .dot-matrix .dot-row-sum { display: block; }
    .dot-app .dot-matrix tbody th { display: block; min-width: 0; }
    .dot-app .dot-table--stack thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); }
    .dot-app .dot-table--stack tr { display: block; border-bottom: 1px solid var(--dot-line); padding: 6px 0; }
    .dot-app .dot-table--stack td { display: flex; justify-content: space-between; gap: 1rem; border: 0; padding: 5px 14px; text-align: right; }
    .dot-app .dot-table--stack th[scope="row"] { display: block; border: 0; padding: 8px 14px; font-size: 15px; }
    .dot-app .dot-table--stack td::before { content: attr(data-label); font-weight: 600; color: var(--dot-text-2); text-align: left; }
}

/*
 * Sin Bootstrap —en el escritorio de WordPress o con el shortcode dentro del
 * tema—, lo imprescindible para que el panel se vea bien igual.
 */
.dot-admin .alert,
.dot-embedded .alert { padding: 12px 16px; margin-bottom: 16px; border: 1px solid var(--dot-line); border-left: 5px solid var(--dot-brand); background: #fff; }
.dot-admin .alert-warning,
.dot-embedded .alert-warning { border-left-color: var(--dot-wait); background: var(--dot-wait-cont); }
.dot-admin .alert-danger,
.dot-embedded .alert-danger { border-left-color: var(--dot-bad); background: var(--dot-bad-cont); }
.dot-admin .alert-success,
.dot-embedded .alert-success { border-left-color: var(--dot-ok); background: var(--dot-ok-cont); }
.dot-admin .btn,
.dot-embedded .btn { display: inline-block; border: 1px solid var(--dot-brand); background: var(--dot-brand); color: #fff; cursor: pointer; text-decoration: none; }
.dot-admin .btn-outline-primary,
.dot-admin .btn-outline-danger,
.dot-embedded .btn-outline-primary,
.dot-embedded .btn-outline-danger { background: #fff; color: var(--dot-brand); }
.dot-admin .btn-outline-danger,
.dot-embedded .btn-outline-danger { border-color: var(--dot-bad); color: var(--dot-bad); }
.dot-admin .row,
.dot-embedded .row { display: grid; grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr)); gap: 16px; }
.dot-admin .visually-hidden,
.dot-embedded .visually-hidden { position: absolute !important; width: 1px !important; height: 1px !important; overflow: hidden !important; clip: rect(0, 0, 0, 0) !important; white-space: nowrap !important; }
.dot-embedded .table { width: 100%; border-collapse: collapse; }
.dot-embedded .table td,
.dot-embedded .table th { border-bottom: 1px solid var(--dot-line); text-align: left; }
.dot-embedded .text-end { text-align: right !important; }
.dot-embedded .form-control,
.dot-embedded .form-select { min-height: 2.5rem; padding: .4rem .6rem; border: 1px solid #8c8f94; border-radius: 6px; width: 100%; }
.dot-embedded .pagination { display: flex; gap: 6px; list-style: none; padding: 0; }
.dot-embedded .page-link { display: inline-block; padding: 6px 12px; border: 1px solid var(--dot-line); border-radius: 6px; text-decoration: none; }
.dot-embedded .page-item.active .page-link { background: var(--dot-brand); color: #fff; }
',
  'js/dot-app.js' => '/*
 * Mejoras para quien tiene JavaScript; sin él, todo funciona igual.
 *
 * - Filtra en vivo la lista de centros mientras se escribe. La lista que hay
 *   en la página ya es solo la del ámbito de quien consulta: el servidor no
 *   manda nada más, así que filtrar aquí no enseña nada nuevo.
 * - Los filtros van encadenados: al cambiar un desplegable, los que dependen
 *   de él vuelven a empezar y se busca, sin tener que pulsar el botón.
 * - Al sincronizar, desactiva el botón y avisa de que se está trabajando,
 *   para que nadie lo pulse dos veces.
 * - Pide confirmación antes de las acciones marcadas con data-dot-confirm.
 */
( function () {
    function fold( text ) {
        return String( text || \'\' )
            .normalize( \'NFD\' )
            .replace( /[\\u0300-\\u036f]/g, \'\' )
            .toLowerCase()
            .trim();
    }

    function filterRows( input ) {
        const table = document.getElementById( input.getAttribute( \'data-dot-live-filter\' ) );
        if ( ! table ) {
            return 0;
        }
        const needle = fold( input.value );
        let visible = 0;
        table.querySelectorAll( \'tbody tr[data-dot-search]\' ).forEach( function ( row ) {
            const match = \'\' === needle || fold( row.getAttribute( \'data-dot-search\' ) ).indexOf( needle ) !== -1;
            row.hidden = ! match;
            if ( match ) {
                visible++;
            }
        } );
        // El total que pinta el servidor no cuenta con lo que se escribe aquí.
        if ( table.tFoot ) {
            table.tFoot.hidden = \'\' !== needle;
        }
        const status = document.getElementById( input.getAttribute( \'data-dot-live-status\' ) );
        if ( status ) {
            status.textContent = 1 === visible ? \'Se muestra 1 centro.\' : \'Se muestran \' + visible + \' centros.\';
        }
        return visible;
    }

    function onInput( event ) {
        const input = event.target;
        if ( input && input.matches && input.matches( \'input[data-dot-live-filter]\' ) ) {
            filterRows( input );
        }
    }

    function onChange( event ) {
        const select = event.target;
        if ( ! select || ! select.matches || ! select.matches( \'form.dot-filters select\' ) ) {
            return;
        }
        let after = false;
        select.form.querySelectorAll( \'select\' ).forEach( function ( other ) {
            if ( after && ! other.disabled ) {
                other.value = \'\';
            }
            after = after || other === select;
        } );
        ( select.form.requestSubmit || select.form.submit ).call( select.form );
    }

    function onSubmit( event ) {
        const form = event.target;
        if ( ! form || ! form.matches || ! form.matches( \'form\' ) ) {
            return;
        }
        const question = form.getAttribute( \'data-dot-confirm\' );
        if ( question && ! window.confirm( question ) ) {
            event.preventDefault();
            return;
        }
        if ( ! form.hasAttribute( \'data-dot-busy\' ) ) {
            return;
        }
        if ( \'true\' === form.getAttribute( \'aria-busy\' ) ) {
            event.preventDefault();
            return;
        }
        form.setAttribute( \'aria-busy\', \'true\' );
        const button = form.querySelector( \'button[type="submit"]\' );
        if ( button ) {
            button.disabled = true;
            button.classList.add( \'dot-is-busy\' );
            button.textContent = form.getAttribute( \'data-dot-busy\' ) || \'Trabajando…\';
        }
    }

    document.addEventListener( \'input\', onInput );
    document.addEventListener( \'submit\', onSubmit );
    document.addEventListener( \'change\', onChange );
    window.dotApp = { fold, filterRows, onInput, onSubmit, onChange };
}() );
',
) );

if ( \class_exists( \Dot\App::class ) ) {
	\Dot\App::boot();
}

// phpcs:enable
