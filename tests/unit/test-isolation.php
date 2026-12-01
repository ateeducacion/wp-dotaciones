<?php
/**
 * A centre can never see another centre's data.
 *
 * @package Dot
 */

use Dot\Access\CentreLock;
use Dot\Access\Guard;
use Dot\Access\UserScope;
use Dot\PublicFront\Screen;
use Dot\Source\DemoSource;

/**
 * El requisito más importante del aplicativo: un centro no puede consultar la
 * información de otro (ADR-0009, ADR-0010, ADR-0014).
 *
 * Se prueba por fuerza bruta sobre el documento entero que recibe el
 * navegador: cada equipo directivo y cada mentoría, contra cada centro que no
 * es suyo, en cada pestaña y pidiéndolo por la URL. Y se prueba que nadie puede
 * cambiar el dato que decide su ámbito.
 */
class Test_Isolation extends WP_UnitTestCase {

    use Dot_Fixtures;

    private const BASE = 'http://example.org/dotaciones/';

    /**
     * Clean state with the demo data published.
     */
    public function set_up() {
        parent::set_up();
        $this->reset_dot();
        $this->publish_grid();
    }

    /**
     * Everything the browser receives for a user and a query, every tab.
     *
     * @param int                  $user  User.
     * @param array<string, mixed> $query Query.
     * @return string
     */
    private function everything( int $user, array $query ): string {
        wp_set_current_user( $user );
        $html = '';
        foreach ( array( '', 'consulta', 'sincronizacion', 'ayuda', 'otra' ) as $tab ) {
            $html .= Screen::document( Screen::screen( $user, array_merge( $query, array( Screen::ARG_TAB => $tab ) ), self::BASE ), self::BASE );
        }
        return $html;
    }

    /**
     * Assert that no centre outside a scope shows up, by name or by code.
     *
     * @param string   $html    HTML.
     * @param string[] $allowed Codes in scope.
     * @param string   $who     Who is looking, for the message.
     * @return void
     */
    private function assert_only( string $html, array $allowed, string $who ): void {
        foreach ( DemoSource::centres() as $code => $centre ) {
            $code = (string) $code;
            if ( in_array( $code, $allowed, true ) ) {
                continue;
            }
            $this->assertStringNotContainsString( $centre[4], $html, $who . ' ve el nombre de ' . $code );
            $this->assertDoesNotMatchRegularExpression( '/\b' . $code . '\b/', $html, $who . ' ve el código de ' . $code );
        }
    }

    /**
     * Cada equipo directivo, contra cada centro ajeno, en cada pestaña.
     */
    public function test_every_school_head_sees_only_their_own_centre() {
        foreach ( DemoSource::centres() as $own => $centre ) {
            $own  = (string) $own;
            $user = $this->person( 'dot_school_head', $own );
            $this->assertSame( array( $own ), Guard::scope( $user )['codes'] );

            $html = $this->everything( $user, array() );
            $this->assertStringContainsString( $centre[4], $html, 've su propio centro' );
            $this->assert_only( $html, array( $own ), 'La dirección de ' . $own );

            foreach ( array_keys( DemoSource::centres() ) as $foreign ) {
                if ( (string) $foreign === $own ) {
                    continue;
                }
                $queries = array(
                    array( 'centro' => (string) $foreign ),
                    array( 'q' => (string) $foreign ),
                    array( 'cep' => DemoSource::centres()[ $foreign ][2] ),
                    array( 'isla' => DemoSource::centres()[ $foreign ][0] ),
                    array( 'municipio' => DemoSource::centres()[ $foreign ][1] ),
                    array( 'material' => 'L1P1' ),
                    array( 'orden' => 'L1P1' ),
                    array( 'dotados' => '1' ),
                );
                foreach ( $queries as $query ) {
                    $this->assert_only( $this->everything( $user, $query ), array( $own ), 'La dirección de ' . $own . ' con ' . wp_json_encode( $query ) );
                }
            }
        }
    }

    /**
     * Cada mentoría, contra los centros de los otros CEP.
     */
    public function test_every_mentor_sees_only_their_cep() {
        foreach ( array_keys( DemoSource::ceps() ) as $cep ) {
            $user    = $this->person( 'dot_mentor', '', (string) $cep );
            $allowed = $this->demo_codes_of( (string) $cep );
            $this->assertSame( $allowed, Guard::scope( $user )['codes'] );

            foreach ( array_keys( DemoSource::centres() ) as $foreign ) {
                $this->assert_only( $this->everything( $user, array( 'centro' => (string) $foreign ) ), $allowed, 'La mentoría del ' . $cep );
            }
        }
    }

    /**
     * Sin perfil, ni un centro, se pida lo que se pida.
     */
    public function test_without_profile_no_centre_at_all() {
        $user = $this->person( 'subscriber', '90000001', '90700001' );
        foreach ( array_keys( DemoSource::centres() ) as $code ) {
            $this->assert_only( $this->everything( $user, array( 'centro' => (string) $code ) ), array(), 'Una cuenta sin perfil' );
        }
    }

    /**
     * Nadie puede cambiarse de centro desde su perfil ni con un formulario.
     */
    public function test_nobody_can_change_their_own_centre() {
        $head = $this->person( 'dot_school_head', '90000001' );
        wp_set_current_user( $head );

        $this->assertFalse( update_user_meta( $head, 'codigo', '90000008' ) );
        $this->assertFalse( delete_user_meta( $head, 'codigo' ) );
        $this->assertFalse( add_user_meta( $head, 'codigo', '90000008' ) );
        $this->assertSame( '90000001', get_user_meta( $head, 'codigo', true ) );
        $this->assertSame( array( '90000001' ), Guard::scope( $head )['codes'] );

        // Ni a través de los guardados del perfil (el campo ACF va por aquí).
        add_action(
            'profile_update',
            static function ( $user_id ) {
                update_user_meta( $user_id, 'codigo', '90000008' );
            }
        );
        do_action( 'profile_update', $head, get_userdata( $head ), array() );
        remove_all_actions( 'profile_update' );
        $this->assertSame( '90000001', get_user_meta( $head, 'codigo', true ) );
    }

    /**
     * Ni de CEP de referencia, ni con su propia opción ni con la de otro sitio.
     */
    public function test_nobody_can_change_their_own_cep() {
        global $wpdb;
        $mentor = $this->person( 'dot_mentor', '', '90700001' );
        wp_set_current_user( $mentor );

        $this->assertFalse( update_user_option( $mentor, UserScope::CEP_OPTION, '90700003' ) );
        $this->assertFalse( update_user_meta( $mentor, $wpdb->get_blog_prefix() . UserScope::CEP_OPTION, '90700003' ) );
        $this->assertFalse( update_user_meta( $mentor, UserScope::CEP_OPTION, '90700003' ), 'tampoco la copia global' );
        $this->assertFalse( update_user_meta( $mentor, 'codigo', '90700003' ), 'ni el centro de la cuenta, del que también sale su CEP' );
        $this->assertSame( $this->demo_codes_of( '90700001' ), Guard::scope( $mentor )['codes'] );
    }

    /**
     * Una persona sin permisos tampoco cambia el de otra.
     */
    public function test_nobody_can_change_someone_else() {
        $head  = $this->person( 'dot_school_head', '90000001' );
        $other = $this->person( 'dot_programme_manager' );
        wp_set_current_user( $other );
        $this->assertFalse( update_user_meta( $head, 'codigo', '90000008' ), 'ni un responsable del programa' );
        $this->assertSame( '90000001', get_user_meta( $head, 'codigo', true ) );
    }

    /**
     * Quien sí puede: la administración, el inicio de sesión y lo que no tiene sesión.
     */
    public function test_who_may_change_a_centre() {
        $head = $this->person( 'dot_school_head', '90000001' );

        wp_set_current_user( 0 );
        $this->assertTrue( (bool) update_user_meta( $head, 'codigo', '90000002' ), 'sin sesión: WP-CLI, cron' );

        wp_set_current_user( $head );
        $login = static function ( $login, $user ) {
            update_user_meta( $user->ID, 'codigo', '90000003' );
        };
        add_action( 'wp_login', $login, 10, 2 );
        do_action( 'wp_login', 'direccion', get_userdata( $head ) );
        remove_action( 'wp_login', $login, 10 );
        $this->assertSame( '90000003', get_user_meta( $head, 'codigo', true ), 'el inicio de sesión corporativo' );

        wp_set_current_user( $this->person( 'administrator' ) );
        $this->assertTrue( (bool) update_user_meta( $head, 'codigo', '90000004' ), 'la administración' );

        wp_set_current_user( $head );
        add_filter( 'dot_allow_centre_change', '__return_true' );
        $this->assertTrue( (bool) update_user_meta( $head, 'codigo', '90000005' ), 'un snippet que lo permita expresamente' );
        remove_filter( 'dot_allow_centre_change', '__return_true' );

        $this->assertFalse( update_user_meta( $head, 'codigo', '90000006' ) );
        $this->assertSame( '90000005', get_user_meta( $head, 'codigo', true ) );
    }

    /**
     * Las demás metas de la persona no se tocan.
     */
    public function test_other_meta_is_untouched() {
        $head = $this->person( 'dot_school_head', '90000001' );
        wp_set_current_user( $head );
        $this->assertTrue( (bool) update_user_meta( $head, 'description', 'Hola' ) );
        $this->assertContains( 'codigo', CentreLock::keys() );
    }
}
