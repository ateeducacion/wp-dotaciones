<?php
/**
 * Tests for the synchronisation.
 *
 * @package Dot
 */

use Dot\Repository\Store;
use Dot\Source\DemoSource;
use Dot\Sync\SyncException;
use Dot\Sync\Synchronizer;

/**
 * La sincronización: lo publicado no se toca hasta tener algo mejor del todo.
 */
class Test_Synchronizer extends WP_UnitTestCase {

    use Dot_Fixtures;

    /**
     * Clean state.
     */
    public function set_up() {
        parent::set_up();
        $this->reset_dot();
    }

    /**
     * Run a sync from a fixed grid.
     *
     * @param array<int, array<int, mixed>> $grid Grid.
     * @param int                           $user User.
     * @return array<string, mixed>
     */
    private function sync( array $grid, int $user = 1 ): array {
        return Synchronizer::run(
            Synchronizer::ORIGIN_CSV,
            static function () use ( $grid ) {
                return $grid;
            },
            $user
        );
    }

    /**
     * A grid with many invented centres.
     *
     * @param int $count  Number of centres.
     * @param int $offset Quantity offset, to make changes.
     * @return array<int, array<int, mixed>>
     */
    private function big_grid( int $count, int $offset = 0 ): array {
        $centres = array();
        for ( $i = 1; $i <= $count; $i++ ) {
            $centres[ sprintf( '9%07d', $i ) ] = array( 'CENTRO ' . $i, '90700001 - CEP', 'ISLA', $i + $offset, 1 );
        }
        return $this->grid( $centres );
    }

    /**
     * La primera sincronización publica y deja constancia.
     */
    public function test_first_sync_publishes() {
        $user   = self::factory()->user->create();
        $result = $this->sync( DemoSource::grid(), $user );

        $this->assertSame( 'ok', $result['result'] );
        $snapshot = Store::snapshot();
        $this->assertNotNull( $snapshot );
        $this->assertSame( $user, $snapshot['synced_by'] );
        $this->assertSame( 'csv', $snapshot['origin'] );
        $this->assertSame( count( DemoSource::centres() ), $result['counts']['centres'] );
        $this->assertSame( count( DemoSource::centres() ), $result['counts']['added'] );

        $status = Store::status();
        $this->assertSame( 'ok', $status['last_success']['result'] );
        $this->assertSame( $user, $status['last_success']['user_id'] );
        $this->assertCount( 1, $status['history'] );
        $this->assertArrayNotHasKey( Store::SNAPSHOT, wp_load_alloptions(), 'la instantánea no se autocarga' );
        $this->assertFalse( get_option( Store::LOCK ), 'el candado se suelta' );
    }

    /**
     * Sincronizar dos veces lo mismo no reescribe nada.
     */
    public function test_sync_is_idempotent() {
        $this->sync( DemoSource::grid() );
        $before = Store::snapshot();

        $result = $this->sync( DemoSource::grid() );

        $this->assertSame( 'unchanged', $result['result'] );
        $this->assertSame( $before, Store::snapshot() );
        $this->assertSame( 'unchanged', Store::status()['last_success']['result'], 'sin cambios también es un éxito' );
    }

    /**
     * Un cambio de cantidades se publica y se cuenta.
     */
    public function test_changes_are_published_and_counted() {
        $this->sync( $this->big_grid( 30 ) );
        $result = $this->sync( $this->big_grid( 30, 5 ) );

        $this->assertSame( 'ok', $result['result'] );
        $this->assertSame( 30, $result['counts']['changed'] );
        $this->assertSame( 0, $result['counts']['removed'] );
        $this->assertSame( 6, Store::snapshot()['centres']['90000001']['quantities']['L1'] );
    }

    /**
     * Si la fuente falla, lo publicado sigue igual y se registra el error.
     */
    public function test_a_failing_source_keeps_the_published_data() {
        $this->sync( DemoSource::grid() );
        $before = Store::snapshot();

        $result = Synchronizer::run(
            Synchronizer::ORIGIN_GOOGLE,
            static function () {
                throw new SyncException( 'Google no responde.' );
            },
            1
        );

        $this->assertSame( 'error', $result['result'] );
        $this->assertSame( 'Google no responde.', $result['message'] );
        $this->assertSame( $before, Store::snapshot() );
        $this->assertSame( 'error', Store::status()['last_attempt']['result'] );
        $this->assertSame( 'ok', Store::status()['last_success']['result'] );
        $this->assertFalse( get_option( Store::LOCK ), 'el candado se suelta también al fallar' );
    }

    /**
     * Una hoja con otra forma no se importa y no vacía nada.
     */
    public function test_a_changed_sheet_keeps_the_published_data() {
        $this->sync( DemoSource::grid() );
        $before = Store::snapshot();

        $result = $this->sync( array( array( 'Hoja', 'equivocada' ), array( 1, 2 ) ) );

        $this->assertSame( 'error', $result['result'] );
        $this->assertStringContainsString( 'CodCentro', $result['message'] );
        $this->assertSame( $before, Store::snapshot() );
    }

    /**
     * Una respuesta vacía no vacía las dotaciones.
     */
    public function test_an_empty_sheet_never_empties_the_data() {
        $this->sync( DemoSource::grid() );
        $before = Store::snapshot();

        $result = $this->sync( $this->grid( array() ) );

        $this->assertSame( 'error', $result['result'] );
        $this->assertSame( $before, Store::snapshot() );
    }

    /**
     * Quitar muchos centros pide confirmación; hasta entonces nada cambia.
     */
    public function test_a_big_removal_waits_for_confirmation() {
        $this->sync( $this->big_grid( 100 ) );
        $before = Store::snapshot();

        $result = $this->sync( $this->big_grid( 80 ) );

        $this->assertSame( 'needs_confirmation', $result['result'] );
        $this->assertSame( 20, $result['counts']['removed'] );
        $this->assertSame( $before, Store::snapshot(), 'no se publica nada' );
        $pending = Store::pending();
        $this->assertNotNull( $pending );

        $wrong = Synchronizer::confirm( 'otro', 1 );
        $this->assertSame( 'error', $wrong['result'] );
        $this->assertSame( $before, Store::snapshot() );

        $confirmed = Synchronizer::confirm( $pending['token'], 2 );
        $this->assertSame( 'confirmed', $confirmed['result'] );
        $this->assertCount( 80, Store::snapshot()['centres'] );
        $this->assertSame( 2, Store::snapshot()['confirmed_by'] );
        $this->assertNull( Store::pending() );
    }

    /**
     * Unas pocas bajas no piden confirmación.
     */
    public function test_a_small_removal_publishes_directly() {
        $this->sync( $this->big_grid( 100 ) );
        $result = $this->sync( $this->big_grid( 95 ) );
        $this->assertSame( 'ok', $result['result'] );
        $this->assertSame( 5, $result['counts']['removed'] );
    }

    /**
     * Si desaparece una línea de material, también se pregunta.
     */
    public function test_a_removed_line_waits_for_confirmation() {
        $this->sync( $this->big_grid( 10 ) );
        $grid       = $this->big_grid( 10 );
        $grid[4][6] = 'L1';
        $grid[4][5] = 'L0';

        $result = $this->sync( $grid );

        $this->assertSame( 'needs_confirmation', $result['result'] );
        $this->assertStringContainsString( 'L2', $result['message'] );
    }

    /**
     * Descartar deja lo publicado.
     */
    public function test_discarding_keeps_the_published_data() {
        $this->sync( $this->big_grid( 100 ) );
        $before = Store::snapshot();
        $this->sync( $this->big_grid( 10 ) );

        $result = Synchronizer::discard( 1 );

        $this->assertSame( 'discarded', $result['result'] );
        $this->assertNull( Store::pending() );
        $this->assertSame( $before, Store::snapshot() );
    }

    /**
     * Si lo publicado cambió mientras esperaba, la confirmación caduca.
     */
    public function test_a_stale_confirmation_is_refused() {
        $this->sync( $this->big_grid( 100 ) );
        $this->sync( $this->big_grid( 10 ) );
        $token = Store::pending()['token'];

        $this->publish_grid( $this->big_grid( 100, 3 ) );
        $result = Synchronizer::confirm( $token, 1 );

        $this->assertSame( 'error', $result['result'] );
        $this->assertStringContainsString( 'han cambiado', $result['message'] );
        $this->assertCount( 100, Store::snapshot()['centres'] );
    }

    /**
     * Y caduca también con el tiempo.
     */
    public function test_an_old_confirmation_expires() {
        $this->sync( $this->big_grid( 100 ) );
        $this->sync( $this->big_grid( 10 ) );
        $pending               = Store::pending();
        $pending['created_at'] = time() - Synchronizer::PENDING_TTL - 1;
        Store::set_pending( $pending );

        $result = Synchronizer::confirm( $pending['token'], 1 );

        $this->assertSame( 'error', $result['result'] );
        $this->assertStringContainsString( 'caducado', $result['message'] );
        $this->assertCount( 100, Store::snapshot()['centres'] );
    }

    /**
     * Dos sincronizaciones a la vez: la segunda espera.
     */
    public function test_concurrent_syncs_are_refused() {
        $token = Store::lock();
        $this->assertNotSame( '', $token );
        $this->assertSame( '', Store::lock(), 'el candado no se toma dos veces' );

        $result = $this->sync( DemoSource::grid() );
        $this->assertSame( 'busy', $result['result'] );
        $this->assertNull( Store::snapshot() );

        Store::unlock( 'no-es-el-mio' );
        $this->assertNotFalse( get_option( Store::LOCK ), 'solo lo suelta quien lo tiene' );
        Store::unlock( $token );
        $this->assertSame( 'ok', $this->sync( DemoSource::grid() )['result'] );
    }

    /**
     * Un candado de una petición que murió caduca.
     */
    public function test_a_stale_lock_is_broken() {
        add_option( Store::LOCK, ( time() - Store::LOCK_TTL - 10 ) . ':muerto', '', false );
        $this->assertNotSame( '', Store::lock() );
    }

    /**
     * La demostración solo se sincroniza donde el filtro la permite.
     */
    public function test_the_demo_source_is_off_by_default() {
        // El mu-plugin de desarrollo la enciende también en el entorno de tests.
        remove_all_filters( 'dot_demo_source' );
        $result = Synchronizer::from_demo( 1 );
        $this->assertSame( 'error', $result['result'] );

        add_filter( 'dot_demo_source', '__return_true' );
        $this->assertSame( 'ok', Synchronizer::from_demo( 1 )['result'] );
        remove_filter( 'dot_demo_source', '__return_true' );
    }

    /**
     * El historial guarda las diez últimas.
     */
    public function test_the_history_is_capped() {
        for ( $i = 0; $i < 12; $i++ ) {
            $this->sync( array() );
        }
        $this->assertCount( Store::HISTORY, Store::status()['history'] );
        $this->assertNull( Store::status()['last_success'] );
    }

    /**
     * Publicar avisa y refresca la copia en memoria.
     */
    public function test_publishing_fires_the_action() {
        $fired = 0;
        $spy   = static function () use ( &$fired ) {
            ++$fired;
        };
        add_action( 'dot_snapshot_published', $spy );
        $this->sync( DemoSource::grid() );
        remove_action( 'dot_snapshot_published', $spy );

        $this->assertSame( 1, $fired );
        update_option( Store::SNAPSHOT, array() );
        $this->assertNull( Store::snapshot(), 'la memoria se invalida al cambiar la opción' );
    }
}
