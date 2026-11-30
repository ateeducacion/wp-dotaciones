<?php
/**
 * Tests for the synchronisation forms and the admin screen.
 *
 * @package Dot
 */

use Dot\Access\UserScope;
use Dot\Admin\AdminPage;
use Dot\Admin\UserFields;
use Dot\PublicFront\SyncActions;
use Dot\PublicFront\SyncPanel;
use Dot\PublicFront\SyncViews;
use Dot\Repository\Store;
use Dot\Source\DemoSource;
use Dot\Sync\Settings;

/**
 * Los formularios que cambian algo: nonce, capacidad y vuelta segura.
 */
class Test_Sync_Actions extends WP_UnitTestCase {

    use Dot_Fixtures;

    /**
     * Clean state.
     */
    public function set_up() {
        parent::set_up();
        $this->reset_dot();
        add_filter( 'dot_demo_source', '__return_true' );
        add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
    }

    /**
     * Remove filters.
     */
    public function tear_down() {
        remove_all_filters( 'dot_demo_source' );
        remove_all_filters( 'dot_is_uploaded_file' );
        remove_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
        parent::tear_down();
    }

    /**
     * Turn wp_die() into an exception.
     *
     * @return callable
     */
    public function die_handler() {
        return static function ( $message ) {
            throw new WPDieException( is_string( $message ) ? $message : 'wp_die' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- excepción del test, no se pinta.
        };
    }

    /**
     * POST data of a form.
     *
     * @param string               $action Action.
     * @param array<string, mixed> $extra  Extra fields.
     * @return array<string, mixed>
     */
    private function post( string $action, array $extra = array() ): array {
        return array_merge(
            array(
                'action'   => $action,
                '_wpnonce' => wp_create_nonce( SyncActions::NONCE ),
                'dot_back' => home_url( '/dotaciones/' ),
            ),
            $extra
        );
    }

    /**
     * El responsable sincroniza y vuelve a la página con el resultado.
     */
    public function test_a_manager_syncs_and_comes_back() {
        $user = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $user );

        $url = SyncActions::handle( $this->post( 'dot_sync', array( 'dot_origin' => 'demo' ) ), array(), $user );

        $this->assertStringStartsWith( home_url( '/dotaciones/' ), $url );
        $this->assertStringContainsString( '#dot-gestion', $url );
        $this->assertNotNull( Store::snapshot() );
        $notice = SyncPanel::take_notice( $user );
        $this->assertSame( 'ok', $notice['result'] );
        $this->assertNull( SyncPanel::take_notice( $user ), 'el aviso se enseña una vez' );
    }

    /**
     * Sin permiso de sincronizar, no se sincroniza.
     */
    public function test_users_without_permission_cannot_sync() {
        foreach ( array( 'subscriber', 'dot_school_head', 'dot_mentor', 'dot_cep_adviser' ) as $role ) {
            $user = $this->person( $role );
            wp_set_current_user( $user );
            try {
                SyncActions::handle( $this->post( 'dot_sync', array( 'dot_origin' => 'demo' ) ), array(), $user );
                $this->fail( $role . ' ha podido sincronizar' );
            } catch ( WPDieException $e ) {
                $this->assertStringContainsString( 'no puede sincronizar', $e->getMessage() );
            }
        }
        $this->assertNull( Store::snapshot() );
    }

    /**
     * Sin nonce válido, tampoco.
     */
    public function test_a_bad_nonce_is_refused() {
        $user = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $user );
        foreach ( array( 'malo', '' ) as $nonce ) {
            try {
                SyncActions::handle( $this->post( 'dot_sync', array( '_wpnonce' => $nonce ) ), array(), $user );
                $this->fail( 'nonce aceptado: ' . $nonce );
            } catch ( WPDieException $e ) {
                $this->assertStringContainsString( 'caducado', $e->getMessage() );
            }
        }
        $this->assertNull( Store::snapshot() );
    }

    /**
     * La vuelta nunca sale del sitio.
     */
    public function test_the_redirect_stays_on_the_site() {
        $user = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $user );

        $url = SyncActions::handle( $this->post( 'dot_sync_discard', array( 'dot_back' => 'https://evil.example.com/' ) ), array(), $user );

        $this->assertStringStartsWith( admin_url( 'tools.php?page=' . AdminPage::SLUG ), $url );
    }

    /**
     * Confirmar y descartar pasan por aquí también.
     */
    public function test_confirm_and_discard() {
        $user = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $user );
        $centres = array();
        for ( $i = 1; $i <= 50; $i++ ) {
            $centres[ sprintf( '9%07d', $i ) ] = array( 'CENTRO ' . $i, '90700001 - CEP', 'ISLA', 1, 1 );
        }
        $this->publish_grid( $this->grid( $centres ) );
        SyncActions::handle( $this->post( 'dot_sync', array( 'dot_origin' => 'demo' ) ), array(), $user );
        $pending = Store::pending();
        $this->assertNotNull( $pending, 'la demostración quita casi todos: pide confirmación' );

        $html = SyncViews::panel( SyncPanel::model( $user, home_url( '/dotaciones/' ) ), true );
        $this->assertStringContainsString( 'Confirmar y publicar', $html );
        $this->assertStringContainsString( 'value="' . $pending['token'] . '"', $html );

        SyncActions::handle( $this->post( 'dot_sync_confirm', array( 'dot_token' => $pending['token'] ) ), array(), $user );
        $this->assertCount( count( DemoSource::centres() ), Store::snapshot()['centres'] );
        $this->assertNull( Store::pending() );
    }

    /**
     * Subir un CSV válido sincroniza; uno que no lo es, no.
     */
    public function test_csv_upload() {
        $user = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $user );
        $tmp = wp_tempnam( 'dot.csv' );
        $csv = '';
        foreach ( DemoSource::grid() as $row ) {
            $csv .= implode( ',', array_map( 'strval', $row ) ) . "\n";
        }
        file_put_contents( $tmp, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- fichero temporal del test.
        $file = array(
            'name'     => 'mapa.csv',
            'tmp_name' => $tmp,
            'error'    => UPLOAD_ERR_OK,
            'size'     => strlen( $csv ),
        );

        SyncActions::handle( $this->post( 'dot_sync_csv' ), array( 'dot_csv' => $file ), $user );
        $this->assertSame( 'error', SyncPanel::take_notice( $user )['result'], 'sin is_uploaded_file() no se lee' );
        $this->assertNull( Store::snapshot() );

        add_filter( 'dot_is_uploaded_file', '__return_true' );
        SyncActions::handle( $this->post( 'dot_sync_csv' ), array( 'dot_csv' => array_merge( $file, array( 'name' => 'mapa.xlsx' ) ) ), $user );
        $this->assertStringContainsString( 'CSV', SyncPanel::take_notice( $user )['message'] );

        SyncActions::handle( $this->post( 'dot_sync_csv' ), array( 'dot_csv' => array_merge( $file, array( 'error' => UPLOAD_ERR_NO_FILE ) ) ), $user );
        $this->assertSame( 'error', SyncPanel::take_notice( $user )['result'] );

        SyncActions::handle( $this->post( 'dot_sync_csv' ), array( 'dot_csv' => $file ), $user );
        $this->assertSame( 'ok', SyncPanel::take_notice( $user )['result'] );
        $this->assertSame( 'csv', Store::snapshot()['origin'] );
        wp_delete_file( $tmp );
    }

    /**
     * Los ajustes de la fuente son de la administración; la credencial no
     * vuelve a salir nunca.
     */
    public function test_settings_are_for_administrators_and_hide_the_credential() {
        $key = openssl_pkey_new(
            array(
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            )
        );
        openssl_pkey_export( $key, $pem );
        $post = array(
            'action'         => AdminPage::NONCE,
            'spreadsheet_id' => 'ABCdef0123456789_-ABCdef0123',
            'sheet'          => 'Hoja',
            'programme'      => 'PROG-DEMO',
            'label'          => 'ACT1',
            'credentials'    => wp_json_encode(
                array(
                    'client_email' => 'lectora@example.org',
                    'private_key'  => $pem,
                )
            ),
        );

        $manager = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $manager );
        try {
            AdminPage::handle_save( array_merge( $post, array( '_wpnonce' => wp_create_nonce( AdminPage::NONCE ) ) ), $manager );
            $this->fail( 'un responsable ha cambiado los ajustes' );
        } catch ( WPDieException $e ) {
            $this->assertFalse( Settings::google_ready() );
        }

        $admin = $this->person( 'administrator' );
        wp_set_current_user( $admin );
        AdminPage::handle_save( array_merge( $post, array( '_wpnonce' => wp_create_nonce( AdminPage::NONCE ) ) ), $admin );
        $this->assertTrue( Settings::google_ready() );

        $form = AdminPage::settings_form( admin_url() );
        $this->assertStringContainsString( 'lectora@example.org', $form );
        $this->assertStringContainsString( 'Ajustes guardados', $form );
        $this->assertStringNotContainsString( 'PRIVATE KEY', $form );
        $this->assertStringNotContainsString( substr( preg_replace( '/-----[^-]+-----|\s/', '', $pem ), 10, 40 ), $form );

        $panel = SyncViews::panel( SyncPanel::model( $manager, home_url() ), true );
        $this->assertStringContainsString( 'Sincronizar dotaciones', $panel, 'con la conexión lista sale el botón' );
        $this->assertStringNotContainsString( 'PRIVATE KEY', $panel );
    }

    /**
     * El CEP de referencia lo fija la administración en el perfil.
     */
    public function test_the_profile_field_is_for_administrators() {
        $this->publish_grid();
        $mentor = $this->person( 'dot_mentor' );

        $manager = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $manager );
        $_POST['dot_user_cep_nonce'] = wp_create_nonce( UserFields::NONCE );
        $_POST['dot_cep_code']       = '90700002';
        UserFields::save( $mentor );
        $this->assertSame( '', UserScope::assigned_cep( $mentor ), 'un responsable no lo cambia' );

        $admin = $this->person( 'administrator' );
        wp_set_current_user( $admin );
        ob_start();
        UserFields::render( get_user_by( 'id', $mentor ) );
        $field = (string) ob_get_clean();
        $this->assertStringContainsString( 'CEP EJEMPLO SUR', $field );

        $_POST['dot_user_cep_nonce'] = 'malo';
        UserFields::save( $mentor );
        $this->assertSame( '', UserScope::assigned_cep( $mentor ), 'sin nonce no se guarda' );

        $_POST['dot_user_cep_nonce'] = wp_create_nonce( UserFields::NONCE );
        UserFields::save( $mentor );
        $this->assertSame( '90700002', UserScope::assigned_cep( $mentor ) );

        $_POST['dot_cep_code'] = 'todos';
        UserFields::save( $mentor );
        $this->assertSame( '', UserScope::assigned_cep( $mentor ), 'basura: se queda sin CEP, no con todos' );
        unset( $_POST['dot_user_cep_nonce'], $_POST['dot_cep_code'] );
    }

    /**
     * El escritorio enseña el panel a quien sincroniza y lo niega a los demás.
     */
    public function test_the_admin_screen() {
        $manager = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $manager );
        ob_start();
        AdminPage::render();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString( 'Sincronización de las dotaciones', $html );
        $this->assertStringNotContainsString( 'Conexión con la hoja', $html, 'los ajustes no son suyos' );
        $this->assertStringContainsString( 'no está configurada', $html );

        wp_set_current_user( $this->person( 'dot_mentor' ) );
        $this->expectException( WPDieException::class );
        AdminPage::render();
    }
}
