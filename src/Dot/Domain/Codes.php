<?php
/**
 * Centre and CEP code normalisation.
 *
 * @package Dot
 */

namespace Dot\Domain;

/**
 * Los códigos de centro son el identificador de todo el aplicativo, y se
 * guardan siempre como cadena de ocho cifras (ADR-0004).
 *
 * Una hoja de cálculo devuelve el código como número cuando la celda es
 * numérica, y un número pierde los ceros a la izquierda: `03500001` llega
 * como `3500001`. Por eso un valor **numérico** de siete cifras se completa
 * con un cero; una **cadena** de siete cifras no se toca y se rechaza, porque
 * no hay forma de saber qué cifra le falta.
 */
final class Codes {

    /**
     * Normalise a raw centre code into eight digits, or '' when it is not one.
     *
     * @param mixed $raw Cell value: string, int or float.
     * @return string
     */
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

    /**
     * Whether a string is a well-formed centre code.
     *
     * @param string $code Candidate.
     * @return bool
     */
    public static function is_centre( string $code ): bool {
        return 1 === preg_match( '/^\d{8}$/D', $code );
    }

    /**
     * Split a CEP label such as «90700001 - CEP NOMBRE» into code and name.
     *
     * La hoja escribe el ámbito de CEP como el código, un guion y el nombre,
     * con espacios irregulares. «Sin ámbito» o una celda vacía no son un CEP:
     * el centro se queda sin él y ninguna mentoría ni asesoría lo ve.
     *
     * @param mixed $label Cell value.
     * @return array{code:string, name:string}
     */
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

    /**
     * Collapse runs of whitespace into one space and trim.
     *
     * @param mixed $text Text.
     * @return string
     */
    public static function squash( $text ): string {
        return is_scalar( $text ) ? trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) ) : '';
    }

    /**
     * Lower-case, accent-free and space-squashed form used to compare labels.
     *
     * @param mixed $text Label.
     * @return string
     */
    public static function fold( $text ): string {
        $text = remove_accents( self::squash( $text ) );
        return strtolower( self::squash( preg_replace( '/\(.*?\)/u', ' ', $text ) ) );
    }
}
