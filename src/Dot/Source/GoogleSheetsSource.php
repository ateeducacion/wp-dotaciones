<?php
/**
 * Read the allocation map from Google Sheets with a read-only service account.
 *
 * @package Dot
 */

namespace Dot\Source;

use Dot\Sync\Settings;
use Dot\Sync\SyncException;

/**
 * Lectura directa de la hoja (ADR-0006).
 *
 * Una cuenta de servicio de Google con el ámbito
 * `spreadsheets.readonly`, con la que se comparte la hoja como **lectora**. El
 * token se pide firmando un JWT con OpenSSL, que trae cualquier PHP: no hace
 * falta ninguna librería ni Composer en el servidor.
 *
 * Solo se habla con dos direcciones, escritas aquí y no configurables, así que
 * no hay forma de convertir la sincronización en una petición a cualquier
 * sitio. Las respuestas tienen tamaño y tiempo máximos y no se siguen
 * redirecciones. Los errores se traducen a un mensaje propio: ni el token, ni
 * la respuesta de Google, ni el contenido de la hoja llegan a la pantalla.
 */
final class GoogleSheetsSource {

    public const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
    public const VALUES_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';
    public const SCOPE      = 'https://www.googleapis.com/auth/spreadsheets.readonly';
    public const RANGE      = 'A1:ZZ3000';
    public const MAX_BYTES  = 20971520;

    /**
     * Read the configured sheet.
     *
     * @return array<int, array<int, mixed>>
     * @throws SyncException When the sheet cannot be read.
     */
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

    /**
     * Exchange a signed JWT for an access token.
     *
     * @param array{client_email:string, private_key:string, private_key_id:string} $credentials Service account.
     * @return string
     * @throws SyncException When Google does not issue a token.
     */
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

    /**
     * Signed JWT assertion for the token request.
     *
     * @param array{client_email:string, private_key:string, private_key_id:string} $credentials Service account.
     * @param int                                                                   $now         Issue time.
     * @return string
     * @throws SyncException When the key cannot sign.
     */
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

    /**
     * Decoded JSON body of a successful response.
     *
     * @param array|\WP_Error $response HTTP response.
     * @param string          $doing    What was being attempted, for the message.
     * @param string          $account  Service account address, to say whom the sheet must be shared with.
     * @return array<string, mixed>
     * @throws SyncException On transport errors, HTTP errors or invalid JSON.
     */
    private static function body( $response, string $doing, string $account = '' ): array {
        if ( is_wp_error( $response ) ) {
            throw new SyncException( 'No se pudo conectar con Google para ' . esc_html( $doing ) . '. Puede que el servidor no tenga salida a Internet o que Google no esté disponible; los datos publicados no se han tocado.' );
        }
        $status = (int) wp_remote_retrieve_response_code( $response );
        if ( 401 === $status || 403 === $status ) {
            // De la respuesta de Google solo se mira el motivo; no se enseña nunca.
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

    /**
     * URL-safe base64 without padding.
     *
     * @param string $data Bytes.
     * @return string
     */
    private static function base64url( string $data ): string {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- codificación del JWT.
    }
}
