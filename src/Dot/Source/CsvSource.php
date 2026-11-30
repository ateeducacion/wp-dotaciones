<?php
/**
 * Read a CSV export of the allocation map into a grid.
 *
 * @package Dot
 */

namespace Dot\Source;

use Dot\Sync\SyncException;

/**
 * La alternativa a la conexión con Google (ADR-0006): quien responde del
 * programa descarga la pestaña de la hoja como CSV («Archivo → Descargar →
 * Valores separados por comas») y la sube. Pasa por el mismo analizador y por
 * las mismas comprobaciones que la lectura directa.
 */
final class CsvSource {

    public const MAX_BYTES = 10485760;
    public const MAX_ROWS  = 5000;
    public const MAX_CELLS = 1000;

    /**
     * Parse CSV text into rows of string cells.
     *
     * @param string $contents CSV text.
     * @return array<int, array<int, string>>
     * @throws SyncException When the text is empty, too big or not a CSV.
     */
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

        // phpcs:disable WordPress.WP.AlternativeFunctions -- memoria temporal, no el sistema de ficheros.
        $handle = fopen( 'php://temp', 'r+' );
        if ( false === $handle ) {
            throw new SyncException( 'No se pudo leer el fichero.' );
        }
        fwrite( $handle, $contents );
        rewind( $handle );

        $delimiter = self::delimiter( $contents );
        $grid      = array();
        while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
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
        // phpcs:enable

        if ( count( $grid ) < 2 ) {
            throw new SyncException( 'El fichero no parece un CSV de la hoja de dotaciones.' );
        }
        return $grid;
    }

    /**
     * Comma or semicolon, whichever the first line uses more.
     *
     * Google exporta con comas; LibreOffice o Excel en castellano, con punto
     * y coma.
     *
     * @param string $contents CSV text.
     * @return string
     */
    private static function delimiter( string $contents ): string {
        $first = strtok( $contents, "\n" );
        $first = false === $first ? '' : $first;
        return substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';
    }
}
