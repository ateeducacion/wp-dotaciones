<?php
/**
 * Data source settings.
 *
 * @package Dot
 */

namespace Dot\Sync;

/**
 * Dónde está la hoja y con qué credencial se lee (ADR-0006).
 *
 * Todo se guarda en una opción del sitio sin autocarga. Si quien despliega
 * puede tocar `wp-config.php`, las constantes `DOT_GOOGLE_SPREADSHEET_ID` y
 * `DOT_GOOGLE_SERVICE_ACCOUNT` mandan sobre la opción, y la credencial ya no
 * vive en la base de datos.
 *
 * La credencial es de **escritura sola**: se guarda, se usa y nunca se
 * devuelve a la pantalla, ni entera ni en parte. Lo único que se enseña es la
 * dirección de la cuenta de servicio, porque es justo lo que hay que escribir
 * al compartir la hoja con ella.
 */
final class Settings {

    public const OPTION = 'dot_source_settings';

    public const DEFAULT_SHEET     = '';
    public const DEFAULT_PROGRAMME = '';
    public const DEFAULT_LABEL     = 'ACT1';

    /**
     * Stored settings merged with the defaults.
     *
     * @return array{spreadsheet_id:string, sheet:string, programme:string, label:string, credentials:string}
     */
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

    /**
     * One setting.
     *
     * @param string $key Setting key.
     * @return string
     */
    public static function get( string $key ): string {
        return self::all()[ $key ] ?? '';
    }

    /**
     * Whether the credential comes from a constant (and cannot be edited here).
     *
     * @param string $key `spreadsheet_id` or `credentials`.
     * @return bool
     */
    public static function locked( string $key ): bool {
        $constant = 'credentials' === $key ? 'DOT_GOOGLE_SERVICE_ACCOUNT' : 'DOT_GOOGLE_SPREADSHEET_ID';
        return defined( $constant ) && '' !== (string) constant( $constant );
    }

    /**
     * Save settings from the admin form.
     *
     * Una credencial vacía no borra la guardada —el campo no la enseña—; para
     * quitarla hay una casilla aparte.
     *
     * @param array<string, mixed> $input Raw form input.
     * @return string[] Errors, in Spanish; empty when saved.
     */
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

    /**
     * Whether a value looks like a Google spreadsheet ID.
     *
     * @param string $id Candidate.
     * @return bool
     */
    public static function is_spreadsheet_id( string $id ): bool {
        return 1 === preg_match( '/^[A-Za-z0-9_-]{20,100}$/D', $id );
    }

    /**
     * Keep only what the service account JSON needs, or null when unusable.
     *
     * Del JSON que descarga Google solo se guardan la dirección, la clave
     * privada y el identificador de la clave: lo demás no hace falta y no se
     * guarda.
     *
     * @param string $json Service account JSON.
     * @return array{client_email:string, private_key:string, private_key_id:string}|null
     */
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

    /**
     * The usable credential, or null.
     *
     * @return array{client_email:string, private_key:string, private_key_id:string}|null
     */
    public static function credentials(): ?array {
        $raw = self::get( 'credentials' );
        return '' === $raw ? null : self::parse_credentials( $raw );
    }

    /**
     * Address of the configured service account, or ''.
     *
     * @return string
     */
    public static function service_account_email(): string {
        $credentials = self::credentials();
        return null === $credentials ? '' : $credentials['client_email'];
    }

    /**
     * Whether a direct read from Google is possible.
     *
     * @return bool
     */
    public static function google_ready(): bool {
        return self::is_spreadsheet_id( self::get( 'spreadsheet_id' ) ) && '' !== self::get( 'sheet' ) && '' !== self::get( 'programme' ) && null !== self::credentials();
    }
}
