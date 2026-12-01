<?php
/**
 * Tests for the Google Sheets source and the source settings.
 *
 * @package Dot
 */

use Dot\Source\GoogleSheetsSource;
use Dot\Sync\Settings;
use Dot\Sync\SyncException;

/**
 * La lectura directa de la hoja, con las peticiones HTTP simuladas: aquí no
 * se habla con Google.
 */
class Test_Google_Source extends WP_UnitTestCase {

    use Dot_Fixtures;

    /**
     * Private key PEM generated for the test.
     *
     * @var string
     */
    private static $pem = '';

    /**
     * Public key PEM.
     *
     * @var string
     */
    private static $public = '';

    /**
     * Requests seen by the fake transport.
     *
     * @var array<int, array{url:string, args:array}>
     */
    private $requests = array();

    /**
     * Generate one key pair for the whole class.
     */
    public static function wpSetUpBeforeClass() {
        $key = openssl_pkey_new(
            array(
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            )
        );
        openssl_pkey_export( $key, self::$pem );
        self::$public = openssl_pkey_get_details( $key )['key'];
    }

    /**
     * Clean state and a configured source.
     */
    public function set_up() {
        parent::set_up();
        $this->reset_dot();
        $this->requests = array();
        $this->assertSame(
            array(),
            Settings::save(
                array(
                    'spreadsheet_id' => 'ABCdef0123456789_-ABCdef0123',
                    'sheet'          => 'Hoja de ejemplo',
                    'programme'      => 'PROG-DEMO',
                    'label'          => 'ACT1',
                    'credentials'    => $this->credentials_json(),
                )
            )
        );
    }

    /**
     * Remove the fake transport.
     */
    public function tear_down() {
        remove_all_filters( 'pre_http_request' );
        parent::tear_down();
    }

    /**
     * A service account JSON as Google issues it.
     *
     * @return string
     */
    private function credentials_json(): string {
        return (string) wp_json_encode(
            array(
                'type'           => 'service_account',
                'project_id'     => 'proyecto-inventado',
                'private_key_id' => 'clave-1',
                'private_key'    => self::$pem,
                'client_email'   => 'lectora@proyecto-inventado.iam.gserviceaccount.com',
                'client_id'      => '123',
                'token_uri'      => 'https://evil.example.org/token',
            )
        );
    }

    /**
     * Answer HTTP requests with canned responses.
     *
     * @param array<string, mixed>|WP_Error $token  Response for the token request.
     * @param array<string, mixed>|WP_Error $values Response for the values request.
     * @return void
     */
    private function fake( $token, $values ): void {
        add_filter(
            'pre_http_request',
            function ( $pre, $args, $url ) use ( $token, $values ) {
                $this->requests[] = array(
                    'url'  => $url,
                    'args' => $args,
                );
                return 0 === strpos( $url, GoogleSheetsSource::TOKEN_URL ) ? $token : $values;
            },
            10,
            3
        );
    }

    /**
     * A canned response.
     *
     * @param int   $status Status code.
     * @param mixed $body   Body, encoded as JSON unless it is a string.
     * @return array<string, mixed>
     */
    private function response( int $status, $body ): array {
        return array(
            'headers'  => array(),
            'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
            'response' => array(
                'code'    => $status,
                'message' => '',
            ),
            'cookies'  => array(),
        );
    }

    /**
     * Lectura correcta: dos peticiones, a las dos direcciones fijas.
     */
    public function test_reads_the_sheet_with_a_read_only_token() {
        $this->fake( $this->response( 200, array( 'access_token' => 'TOKEN-SECRETO' ) ), $this->response( 200, array( 'values' => array( array( 'a' ) ) ) ) );

        $this->assertSame( array( array( 'a' ) ), GoogleSheetsSource::grid() );

        $this->assertCount( 2, $this->requests );
        $token = $this->requests[0];
        $this->assertSame( GoogleSheetsSource::TOKEN_URL, $token['url'], 'el token_uri del JSON no se usa: el destino es fijo' );
        $this->assertSame( 0, $token['args']['redirection'] );

        $parts  = explode( '.', $token['args']['body']['assertion'] );
        $decode = static function ( $part ) {
            return base64_decode( strtr( $part, '-_', '+/' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- se comprueba el JWT.
        };
        $this->assertCount( 3, $parts );
        $header = json_decode( $decode( $parts[0] ), true );
        $claims = json_decode( $decode( $parts[1] ), true );
        $this->assertSame( 'RS256', $header['alg'] );
        $this->assertSame( GoogleSheetsSource::SCOPE, $claims['scope'] );
        $this->assertStringEndsWith( '.readonly', $claims['scope'], 'solo lectura' );
        $this->assertSame( 'lectora@proyecto-inventado.iam.gserviceaccount.com', $claims['iss'] );
        $this->assertSame( GoogleSheetsSource::TOKEN_URL, $claims['aud'] );
        $this->assertSame( 1, openssl_verify( $parts[0] . '.' . $parts[1], $decode( $parts[2] ), self::$public, OPENSSL_ALGO_SHA256 ), 'firmado con la clave de la cuenta' );

        $values = $this->requests[1];
        $this->assertStringStartsWith( GoogleSheetsSource::VALUES_URL . 'ABCdef0123456789_-ABCdef0123/values/', $values['url'] );
        $this->assertStringContainsString( rawurlencode( "'Hoja de ejemplo'!A1:ZZ3000" ), $values['url'] );
        $this->assertStringContainsString( 'valueRenderOption=UNFORMATTED_VALUE', $values['url'] );
        $this->assertSame( 'Bearer TOKEN-SECRETO', $values['args']['headers']['Authorization'] );
        $this->assertSame( 0, $values['args']['redirection'] );
        $this->assertSame( GoogleSheetsSource::MAX_BYTES, $values['args']['limit_response_size'] );
    }

    /**
     * Los errores se explican sin enseñar tokens ni respuestas de Google.
     */
    public function test_errors_never_leak_tokens_or_responses() {
        $cases = array(
            array( new WP_Error( 'http_request_failed', 'cURL error 28: secreto de red' ), null, 'conectar' ),
            array( $this->response( 400, array( 'error' => 'invalid_grant: detalle interno' ) ), null, '400' ),
            array( $this->response( 200, array( 'access_token' => 'TOKEN-SECRETO' ) ), $this->response( 403, array( 'error' => array( 'message' => 'detalle interno' ) ) ), 'compartida' ),
            array( $this->response( 200, array( 'access_token' => 'TOKEN-SECRETO' ) ), $this->response( 404, 'Not found' ), '404' ),
            array( $this->response( 200, array( 'access_token' => 'TOKEN-SECRETO' ) ), $this->response( 500, 'detalle interno' ), '500' ),
            array( $this->response( 200, array( 'access_token' => 'TOKEN-SECRETO' ) ), $this->response( 200, '<html>detalle interno' ), 'JSON' ),
            array( $this->response( 200, array( 'access_token' => 'TOKEN-SECRETO' ) ), $this->response( 200, array( 'range' => 'x' ) ), 'sin datos' ),
            array( $this->response( 200, array( 'nothing' => 1 ) ), null, 'token' ),
        );
        foreach ( $cases as $case ) {
            remove_all_filters( 'pre_http_request' );
            $this->fake( $case[0], $case[1] ?? $this->response( 200, array() ) );
            try {
                GoogleSheetsSource::grid();
                $this->fail( 'se esperaba un error: ' . $case[2] );
            } catch ( SyncException $e ) {
                $this->assertStringContainsString( $case[2], $e->getMessage() );
                $this->assertStringNotContainsString( 'TOKEN-SECRETO', $e->getMessage() );
                $this->assertStringNotContainsString( 'detalle interno', $e->getMessage() );
                $this->assertStringNotContainsString( 'secreto de red', $e->getMessage() );
            }
        }
    }

    /**
     * Un acceso denegado dice cuál de sus dos causas es y con qué dirección compartir la hoja.
     */
    public function test_a_denied_access_says_what_to_fix() {
        $token  = $this->response( 200, array( 'access_token' => 'TOKEN-SECRETO' ) );
        $denied = array(
            'error' => array(
                'status'  => 'PERMISSION_DENIED',
                'message' => 'The caller does not have permission: detalle interno',
            ),
        );
        $this->fake( $token, $this->response( 403, $denied ) );
        try {
            GoogleSheetsSource::grid();
            $this->fail( 'se esperaba un error' );
        } catch ( SyncException $e ) {
            $this->assertStringContainsString( 'lectora@proyecto-inventado.iam.gserviceaccount.com', $e->getMessage(), 'la dirección con la que hay que compartir la hoja' );
            $this->assertStringContainsString( 'no basta', $e->getMessage(), 'la cuenta de servicio no hereda el acceso de quien la creó' );
            $this->assertStringNotContainsString( 'API de Google Sheets', $e->getMessage() );
            $this->assertStringNotContainsString( 'detalle interno', $e->getMessage() );
        }

        $denied['error']['details'] = array( array( 'reason' => 'SERVICE_DISABLED' ) );
        remove_all_filters( 'pre_http_request' );
        $this->fake( $token, $this->response( 403, $denied ) );
        try {
            GoogleSheetsSource::grid();
            $this->fail( 'se esperaba un error' );
        } catch ( SyncException $e ) {
            $this->assertStringContainsString( 'la API de Google Sheets no está habilitada', $e->getMessage() );
            $this->assertStringNotContainsString( 'lectora@proyecto-inventado.iam.gserviceaccount.com', $e->getMessage(), 'compartir la hoja no lo arreglaría' );
            $this->assertStringNotContainsString( 'detalle interno', $e->getMessage() );
        }
    }

    /**
     * Sin configurar no se hace ninguna petición.
     */
    public function test_without_configuration_nothing_is_requested() {
        delete_option( Settings::OPTION );
        $this->fake( $this->response( 200, array() ), $this->response( 200, array() ) );
        try {
            GoogleSheetsSource::grid();
            $this->fail( 'se esperaba un error' );
        } catch ( SyncException $e ) {
            $this->assertStringContainsString( 'no está configurada', $e->getMessage() );
        }
        $this->assertSame( array(), $this->requests );
        $this->assertFalse( Settings::google_ready() );
    }

    /**
     * Del JSON de la cuenta solo se guarda lo necesario; lo malo se rechaza.
     */
    public function test_settings_keep_only_what_is_needed() {
        $stored = get_option( Settings::OPTION );
        $saved  = json_decode( $stored['credentials'], true );
        $this->assertSame( array( 'client_email', 'private_key', 'private_key_id' ), array_keys( $saved ) );
        $this->assertArrayNotHasKey( Settings::OPTION, wp_load_alloptions(), 'sin autocarga' );
        $this->assertTrue( Settings::google_ready() );
        $this->assertSame( 'lectora@proyecto-inventado.iam.gserviceaccount.com', Settings::service_account_email() );

        $errors = Settings::save(
            array(
                'spreadsheet_id' => 'no vale; DROP',
                'sheet'          => '',
                'programme'      => '',
                'label'          => '',
                'credentials'    => '{"client_email":"x@y.z","private_key":"no es una clave"}',
            )
        );
        $this->assertCount( 5, $errors );
        $this->assertSame( 'ABCdef0123456789_-ABCdef0123', Settings::get( 'spreadsheet_id' ), 'lo inválido no pisa lo guardado' );
        $this->assertTrue( Settings::google_ready(), 'una credencial mala no borra la buena' );

        Settings::save(
            array(
                'spreadsheet_id'     => 'ABCdef0123456789_-ABCdef0123',
                'sheet'              => 'Hoja',
                'programme'          => 'PROG-DEMO',
                'label'              => 'ACT1',
                'credentials'        => '',
                'forget_credentials' => '1',
            )
        );
        $this->assertFalse( Settings::google_ready() );
        $this->assertSame( '', Settings::service_account_email() );
    }
}
