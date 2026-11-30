<?php
/**
 * Which centre and which CEP a person belongs to.
 *
 * @package Dot
 */

namespace Dot\Access;

use Dot\Domain\Codes;
use Dot\Repository\Store;

/**
 * Los dos datos de una cuenta que deciden lo que ve (ADR-0010).
 *
 * **El centro** es el de la persona y vale en toda la red: lo escribe el
 * inicio de sesión corporativo en una meta de usuario. Qué meta es lo dice el
 * filtro `dot_centre_code_meta_key`.
 *
 * **El CEP de referencia** es el de una mentoría o una asesoría, que tiene
 * uno solo. Se busca así:
 *
 * 1. El que la administración haya fijado en su perfil, guardado **por
 *    sitio** con `update_user_option()`: es un dato de este aplicativo, no de
 *    la persona en toda la red.
 * 2. Si no hay ninguno, su propio centro **cuando ese centro es un CEP** de
 *    la hoja. A una mentoría o una asesoría el inicio de sesión le pone como
 *    centro el CEP donde tiene la sede.
 *
 * Todo falla en cerrado: si no hay un código de ocho cifras, el resultado es
 * la cadena vacía, y la cadena vacía no da acceso a nada.
 */
final class UserScope {

    public const CEP_OPTION = 'dot_cep_code';

    public const DEFAULT_CENTRE_META_KEY = 'codigo';

    /**
     * User meta key that holds the person's centre code.
     *
     * @return string
     */
    public static function centre_meta_key(): string {
        /**
         * Filters the user meta key that holds the centre code of a person.
         *
         * @param string $key Meta key. «codigo» by default.
         */
        $key = apply_filters( 'dot_centre_code_meta_key', self::DEFAULT_CENTRE_META_KEY );
        return is_string( $key ) ? trim( $key ) : '';
    }

    /**
     * Centre code of a person, or ''.
     *
     * @param int $user_id User ID.
     * @return string
     */
    public static function centre_code( int $user_id ): string {
        $key = self::centre_meta_key();
        if ( $user_id <= 0 || '' === $key ) {
            return '';
        }
        $value = get_user_meta( $user_id, $key, true );
        return is_scalar( $value ) ? Codes::centre( is_string( $value ) ? $value : (string) $value ) : '';
    }

    /**
     * CEP code a mentor or adviser answers to, or ''.
     *
     * @param int $user_id User ID.
     * @return string
     */
    public static function cep_code( int $user_id ): string {
        if ( $user_id <= 0 ) {
            return '';
        }
        $code = self::assigned_cep( $user_id );
        if ( '' === $code ) {
            $centre = self::centre_code( $user_id );
            $code   = isset( self::known_ceps()[ $centre ] ) ? $centre : '';
        }

        /**
         * Filters the CEP code of a mentor or adviser.
         *
         * @param string $code    Eight-digit CEP code, or '' when unknown.
         * @param int    $user_id User ID.
         */
        $code = apply_filters( 'dot_user_cep_code', $code, $user_id );
        return is_string( $code ) && Codes::is_centre( $code ) ? $code : '';
    }

    /**
     * CEP code set by hand for this site, or ''.
     *
     * @param int $user_id User ID.
     * @return string
     */
    public static function assigned_cep( int $user_id ): string {
        $value = get_user_option( self::CEP_OPTION, $user_id );
        return is_string( $value ) && Codes::is_centre( $value ) ? $value : '';
    }

    /**
     * Set (or clear with '') the CEP of a person on this site.
     *
     * @param int    $user_id User ID.
     * @param string $code    Eight-digit code, or '' to clear.
     * @return void
     */
    public static function set_assigned_cep( int $user_id, string $code ): void {
        if ( '' === $code ) {
            delete_user_option( $user_id, self::CEP_OPTION );
            return;
        }
        if ( Codes::is_centre( $code ) ) {
            update_user_option( $user_id, self::CEP_OPTION, $code );
        }
    }

    /**
     * CEP that appear in the published data: code => name.
     *
     * @return array<string, string>
     */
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
