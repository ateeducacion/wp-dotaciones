<?php
/**
 * Tests for the read-only data export taken before each deployment.
 *
 * @package Dot
 */

use Dot\Access\UserScope;
use Dot\Sync\Settings;

/**
 * `GET /dot/v1/backup`: solo para la administración, con los datos del
 * aplicativo y nada ajeno.
 */
class Test_Backup extends WP_UnitTestCase {

    /**
     * A fresh REST server, so the route is registered.
     */
    public function set_up() {
        parent::set_up();
        global $wp_rest_server;
        $wp_rest_server = null;
        rest_get_server();
    }

    /**
     * Call the endpoint as a user.
     *
     * @param int $user_id User.
     * @return WP_REST_Response
     */
    private function call_as( int $user_id ): WP_REST_Response {
        wp_set_current_user( $user_id );
        return rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/dot/v1/backup' ) );
    }

    /**
     * Nobody but an administrator reads it.
     */
    public function test_refuses_non_administrators() {
        $this->assertSame( 401, $this->call_as( 0 )->get_status() );
        foreach ( array( 'subscriber', 'editor', 'dot_programme_manager' ) as $role ) {
            $user = self::factory()->user->create( array( 'role' => $role ) );
            $this->assertSame( 403, $this->call_as( $user )->get_status(), $role );
        }
    }

    /**
     * An administrator gets the application data, and nothing else.
     */
    public function test_administrator_gets_own_data_only() {
        update_option( 'dot_roster_text', "ana\nbea", false );
        update_option( 'dot_sync_lock', 'x', false );
        update_option( 'other_setting', 'no', false );
        set_transient( 'dot_notice_1', 'no' );
        update_option(
            Settings::OPTION,
            array(
                'sheet'       => 'ACT1',
                'credentials' => '{"private_key":"secret"}',
            ),
            false
        );
        $person = self::factory()->user->create();
        update_user_option( $person, UserScope::CEP_OPTION, '99000001' );
        update_user_meta( $person, 'other_meta', 'no' );

        $response = $this->call_as( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
        $this->assertSame( 200, $response->get_status() );
        $data = $response->get_data();

        $this->assertSame( "ana\nbea", $data['options']['dot_roster_text'] );
        $this->assertSame( 'ACT1', $data['options'][ Settings::OPTION ]['sheet'] );
        $this->assertSame( 'omitida', $data['options'][ Settings::OPTION ]['credentials'] );
        $this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $data ) );
        $this->assertArrayNotHasKey( 'dot_sync_lock', $data['options'] );
        $this->assertArrayNotHasKey( 'other_setting', $data['options'] );
        foreach ( array_keys( $data['options'] ) as $name ) {
            $this->assertStringStartsWith( 'dot_', $name );
        }
        $this->assertContains(
            array(
                'user_id' => $person,
                'key'     => $GLOBALS['wpdb']->get_blog_prefix() . UserScope::CEP_OPTION,
                'value'   => '99000001',
            ),
            $data['user_options']
        );
        $this->assertNotContains( 'other_meta', wp_list_pluck( $data['user_options'], 'key' ) );
        $this->assertArrayHasKey( 'version', $data );
        $this->assertArrayHasKey( 'generated', $data );
    }
}
