<?php
/**
 * The single access guard.
 *
 * @package Dot
 */

namespace Dot\Access;

use Dot\Repository\Store;

/**
 * La única guarda (ADR-0009): todo lo que se pinta o se cambia pregunta aquí.
 *
 * El ámbito de una persona es la **unión** de lo que le da cada capacidad que
 * tiene: su centro si es equipo directivo, los centros de su CEP si es
 * mentoría o asesoría, todos si es responsable. Cada parte falla en cerrado
 * por su cuenta: sin centro identificado no suma nada, sin CEP tampoco, y
 * la ausencia de un dato nunca se convierte en «todos».
 *
 * El ámbito se resuelve en el servidor contra la copia local antes de leer
 * ningún dato, y lo que no está en el ámbito no llega a la página: ni oculto,
 * ni en un atributo, ni en el JavaScript.
 */
final class Guard {

    /**
     * Scope of a person over the published data.
     *
     * @param int $user_id User ID.
     * @return array{all:bool, codes:string[], reason:string}
     */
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

    /**
     * The person's own centre, when they may see it.
     *
     * @param int                                 $user_id User ID.
     * @param array<string, array<string, mixed>> $centres Published centres.
     * @param string[]                            $reasons Why something is missing, by reference.
     * @return array<string, true>
     */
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

    /**
     * The centres of the person's CEP, when they may see them.
     *
     * @param int                                 $user_id User ID.
     * @param array<string, array<string, mixed>> $centres Published centres.
     * @param string[]                            $reasons Why something is missing, by reference.
     * @return array<string, true>
     */
    private static function cep_centres( int $user_id, array $centres, array &$reasons ): array {
        if ( ! user_can( $user_id, Capabilities::VIEW_CEP ) ) {
            return array();
        }
        // Quien está en la lista de centros ve esos centros y no los de su CEP (ADR-0017).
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

    /**
     * Whether a person may see one centre.
     *
     * @param int    $user_id User ID.
     * @param string $code    Centre code.
     * @return bool
     */
    public static function can_view_centre( int $user_id, string $code ): bool {
        return '' !== $code && in_array( $code, self::scope( $user_id )['codes'], true );
    }

    /**
     * Whether a person holds any consultation capability.
     *
     * @param int $user_id User ID.
     * @return bool
     */
    public static function can_view( int $user_id ): bool {
        foreach ( array( Capabilities::VIEW_OWN, Capabilities::VIEW_CEP, Capabilities::VIEW_ALL ) as $cap ) {
            if ( user_can( $user_id, $cap ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a person may synchronise.
     *
     * @param int $user_id User ID.
     * @return bool
     */
    public static function can_sync( int $user_id ): bool {
        return $user_id > 0 && ( user_can( $user_id, Capabilities::SYNC ) || user_can( $user_id, Capabilities::MANAGE ) );
    }

    /**
     * Whether a person may configure the data source.
     *
     * @param int $user_id User ID.
     * @return bool
     */
    public static function can_manage_roster( int $user_id ): bool {
        return $user_id > 0 && ( user_can( $user_id, Capabilities::ROSTER ) || user_can( $user_id, Capabilities::MANAGE ) );
    }

    /**
     * Whether a user configures the source.
     *
     * @param int $user_id User ID.
     * @return bool
     */
    public static function can_manage( int $user_id ): bool {
        return $user_id > 0 && user_can( $user_id, Capabilities::MANAGE );
    }

    /**
     * Message for an empty scope.
     *
     * @param string $reason Reason key.
     * @return string
     */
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

    /**
     * An empty scope.
     *
     * @param string $reason Reason key.
     * @return array{all:bool, codes:string[], reason:string}
     */
    private static function empty_scope( string $reason ): array {
        return array(
            'all'    => false,
            'codes'  => array(),
            'reason' => $reason,
        );
    }
}
