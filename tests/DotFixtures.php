<?php
/**
 * Shared helpers for the test suite.
 *
 * @package Dot
 */

use Dot\Access\Capabilities;
use Dot\Access\UserScope;
use Dot\Repository\Store;
use Dot\Source\DemoSource;
use Dot\Sync\GridParser;
use Dot\Sync\Settings;

/**
 * Usuarios de cada perfil, la instantánea de demostración publicada y el
 * estado del aplicativo limpio entre tests. Todo inventado.
 */
trait Dot_Fixtures {

    /**
     * Reset the application state.
     *
     * @return void
     */
    protected function reset_dot(): void {
        foreach ( array( Store::SNAPSHOT, Store::PENDING, Store::STATUS, Store::LOCK, Settings::OPTION ) as $option ) {
            delete_option( $option );
        }
        // El programa y la pestaña son configuración de quien despliega: en
        // los tests, los de la demostración.
        update_option(
            Settings::OPTION,
            array(
                'sheet'     => 'Hoja de ejemplo',
                'programme' => DemoSource::PROGRAMME,
            ),
            false
        );
        Store::forget();
        dot_register_roles();
        Capabilities::grant_caps_to_roles();
    }

    /**
     * Parse the demo grid (or another) and publish it.
     *
     * @param array<int, array<int, mixed>>|null $grid Grid, or null for the demo one.
     * @return array<string, mixed> The published snapshot.
     */
    protected function publish_grid( ?array $grid = null ): array {
        $parsed = GridParser::parse( $grid ?? DemoSource::grid(), DemoSource::PROGRAMME );
        $this->assertTrue( $parsed['ok'], implode( ' ', $parsed['errors'] ) );
        $snapshot              = $parsed['snapshot'];
        $snapshot['synced_at'] = 1764500000;
        Store::publish( $snapshot );
        return $snapshot;
    }

    /**
     * A user with a role, a centre code and a CEP.
     *
     * @param string $role   Role slug.
     * @param string $centre Centre code in the login meta, or ''.
     * @param string $cep    CEP set on this site, or ''.
     * @return int
     */
    protected function person( string $role, string $centre = '', string $cep = '' ): int {
        $id = self::factory()->user->create( array( 'role' => $role ) );
        // Sin sesión, como el inicio de sesión corporativo: con la de otra
        // persona, el bloqueo de CentreLock no dejaría escribirlo.
        $previous = get_current_user_id();
        wp_set_current_user( 0 );
        if ( '' !== $centre ) {
            update_user_meta( $id, UserScope::centre_meta_key(), $centre );
        }
        if ( '' !== $cep ) {
            UserScope::set_assigned_cep( $id, $cep );
        }
        wp_set_current_user( $previous );
        return $id;
    }

    /**
     * Codes of the invented centres of a CEP.
     *
     * @param string $cep CEP code.
     * @return string[]
     */
    protected function demo_codes_of( string $cep ): array {
        $codes = array();
        foreach ( DemoSource::centres() as $code => $centre ) {
            if ( $centre[2] === $cep ) {
                $codes[] = (string) $code;
            }
        }
        sort( $codes, SORT_STRING );
        return $codes;
    }

    /**
     * A small hand-made grid with the sheet's shape.
     *
     * @param array<string, array<int, mixed>> $centres Code => [name, cep label, island, quantity A, quantity B].
     * @param string[]                         $lots    Lots of the two programme columns.
     * @return array<int, array<int, mixed>>
     */
    protected function grid( array $centres, array $lots = array( 'L1', 'L2' ) ): array {
        $grid = array(
            array( '', '', '', '', '', 11, 12 ),
            array( 'Actuación', '', '', '', '', 'Material uno', 'Material dos' ),
            array( 'Estado', '', '', '', '', 'Previsto', 'Previsto' ),
            array( 'Proyecto/Programa de inversión', '', '', '', '', 'PROG-DEMO', 'PROG-DEMO' ),
            array( 'Lote', '', '', '', '', $lots[0], $lots[1] ),
            array( 'CodCentro', 'Isla', 'Municipio', 'Ámbito de CEP', 'Denominación completa', '', '' ),
        );
        foreach ( $centres as $code => $centre ) {
            $grid[] = array( $code, $centre[2], 'MUNICIPIO', $centre[1], $centre[0], $centre[3], $centre[4] );
        }
        return $grid;
    }
}
