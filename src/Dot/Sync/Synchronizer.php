<?php
/**
 * Synchronise the local copy with the allocation sheet.
 *
 * @package Dot
 */

namespace Dot\Sync;

use Dot\Repository\Store;
use Dot\Source\CsvSource;
use Dot\Source\DemoSource;
use Dot\Source\GoogleSheetsSource;

/**
 * La sincronización manual (ADR-0006, ADR-0007).
 *
 * Una sola regla de fondo: **lo publicado no se toca hasta tener algo mejor
 * del todo**. La instantánea nueva se construye y se valida entera antes de
 * publicarla, y cualquier fallo —Google no responde, la hoja ha cambiado de
 * forma, faltan columnas— deja la anterior como estaba. Si la nueva quitaría
 * muchos centros o alguna línea, se aparta y espera a que alguien la
 * confirme: una pestaña filtrada o vaciada por error no puede borrar las
 * dotaciones de medio archipiélago.
 *
 * Es idempotente: sincronizar dos veces la misma hoja da «sin cambios» y no
 * reescribe nada.
 */
final class Synchronizer {

    public const ORIGIN_GOOGLE = 'google';
    public const ORIGIN_CSV    = 'csv';
    public const ORIGIN_DEMO   = 'demo';

    /**
     * Removing more than this share of the published centres needs confirmation.
     */
    public const CONFIRM_RATIO = 0.10;

    /**
     * And always when more than this many centres would go.
     */
    public const CONFIRM_MIN = 5;

    /**
     * How long a pending snapshot can wait, in seconds.
     */
    public const PENDING_TTL = 86400;

    /**
     * Synchronise from Google Sheets.
     *
     * @param int $user_id Who asked.
     * @return array<string, mixed> Result.
     */
    public static function from_google( int $user_id ): array {
        return self::run(
            self::ORIGIN_GOOGLE,
            static function () {
                return GoogleSheetsSource::grid();
            },
            $user_id
        );
    }

    /**
     * Synchronise from an uploaded CSV export.
     *
     * @param string $contents CSV text.
     * @param int    $user_id  Who asked.
     * @return array<string, mixed> Result.
     */
    public static function from_csv( string $contents, int $user_id ): array {
        return self::run(
            self::ORIGIN_CSV,
            static function () use ( $contents ) {
                return CsvSource::grid( $contents );
            },
            $user_id
        );
    }

    /**
     * Synchronise the invented demo data (development only).
     *
     * @param int $user_id Who asked.
     * @return array<string, mixed> Result.
     */
    public static function from_demo( int $user_id ): array {
        return self::run(
            self::ORIGIN_DEMO,
            static function () {
                if ( ! DemoSource::enabled() ) {
                    throw new SyncException( 'Los datos de demostración no están disponibles en este sitio.' );
                }
                return DemoSource::grid();
            },
            $user_id
        );
    }

    /**
     * Run one synchronisation.
     *
     * @param string   $origin  Origin key.
     * @param callable $read    Returns the grid or throws SyncException.
     * @param int      $user_id Who asked.
     * @return array<string, mixed> Result.
     */
    public static function run( string $origin, callable $read, int $user_id ): array {
        $lock = Store::lock();
        if ( '' === $lock ) {
            return self::finish( $origin, $user_id, 'busy', 'Ya hay una sincronización en curso. Espere un par de minutos y vuelva a intentarlo.' );
        }

        try {
            try {
                $grid = $read();
            } catch ( SyncException $e ) {
                return self::finish( $origin, $user_id, 'error', $e->getMessage() );
            }

            $programme = self::ORIGIN_DEMO === $origin ? DemoSource::PROGRAMME : Settings::get( 'programme' );
            if ( '' === $programme ) {
                return self::finish( $origin, $user_id, 'error', 'Falta indicar qué programa se importa: la administración del sitio lo configura en Herramientas → Dotaciones.' );
            }
            $parsed = GridParser::parse( $grid, $programme );
            if ( ! $parsed['ok'] ) {
                return self::finish( $origin, $user_id, 'error', 'La hoja no se ha importado: ' . implode( ' ', $parsed['errors'] ), array( 'warnings' => $parsed['warnings'] ) );
            }

            $snapshot = $parsed['snapshot'];
            $current  = Store::snapshot();
            $extra    = array(
                'warnings' => $parsed['warnings'],
                'counts'   => $snapshot['stats'],
            );

            if ( null !== $current && ( $current['hash'] ?? '' ) === $snapshot['hash'] ) {
                Store::clear_pending();
                return self::finish( $origin, $user_id, 'unchanged', 'La hoja no ha cambiado desde la última sincronización.', $extra );
            }

            $diff            = self::diff( $current, $snapshot );
            $extra['counts'] = array_merge( $extra['counts'], self::diff_counts( $diff ) );

            $snapshot['synced_at'] = time();
            $snapshot['synced_by'] = $user_id;
            $snapshot['origin']    = $origin;

            if ( self::needs_confirmation( $current, $diff ) ) {
                Store::set_pending(
                    array(
                        'snapshot'   => $snapshot,
                        'token'      => $snapshot['hash'],
                        'base_hash'  => (string) ( $current['hash'] ?? '' ),
                        'created_at' => time(),
                        'user_id'    => $user_id,
                        'diff'       => $diff,
                    )
                );
                return self::finish( $origin, $user_id, 'needs_confirmation', self::confirmation_message( $diff ), $extra );
            }

            Store::publish( $snapshot );
            Store::clear_pending();
            return self::finish( $origin, $user_id, 'ok', 'Dotaciones sincronizadas.', $extra );
        } finally {
            Store::unlock( $lock );
        }
    }

    /**
     * Publish the pending snapshot.
     *
     * @param string $token   Content hash of the pending snapshot, as shown in the confirmation form.
     * @param int    $user_id Who confirms.
     * @return array<string, mixed> Result.
     */
    public static function confirm( string $token, int $user_id ): array {
        $lock = Store::lock();
        if ( '' === $lock ) {
            return self::finish( 'confirm', $user_id, 'busy', 'Ya hay una sincronización en curso. Espere un par de minutos y vuelva a intentarlo.' );
        }
        try {
            $pending = Store::pending();
            if ( null === $pending || '' === $token || ! hash_equals( (string) $pending['token'], $token ) ) {
                return self::finish( 'confirm', $user_id, 'error', 'No hay ninguna sincronización pendiente de confirmar, o ya se confirmó.' );
            }
            $origin = (string) ( $pending['snapshot']['origin'] ?? 'confirm' );
            if ( time() - (int) $pending['created_at'] > self::PENDING_TTL ) {
                Store::clear_pending();
                return self::finish( $origin, $user_id, 'error', 'La sincronización pendiente ha caducado. Vuelva a sincronizar.' );
            }
            $current = Store::snapshot();
            if ( (string) ( $current['hash'] ?? '' ) !== (string) $pending['base_hash'] ) {
                Store::clear_pending();
                return self::finish( $origin, $user_id, 'error', 'Los datos publicados han cambiado desde que se preparó esta sincronización. Vuelva a sincronizar.' );
            }

            $snapshot                 = $pending['snapshot'];
            $snapshot['confirmed_by'] = $user_id;
            Store::publish( $snapshot );
            Store::clear_pending();
            return self::finish(
                $origin,
                $user_id,
                'confirmed',
                'Sincronización confirmada y publicada.',
                array( 'counts' => array_merge( (array) $snapshot['stats'], self::diff_counts( (array) $pending['diff'] ) ) )
            );
        } finally {
            Store::unlock( $lock );
        }
    }

    /**
     * Discard the pending snapshot.
     *
     * @param int $user_id Who discards.
     * @return array<string, mixed> Result.
     */
    public static function discard( int $user_id ): array {
        $had = null !== Store::pending();
        Store::clear_pending();
        return self::finish( 'confirm', $user_id, 'discarded', $had ? 'Sincronización descartada: siguen publicados los datos anteriores.' : 'No había nada pendiente.' );
    }

    /**
     * What a new snapshot changes against the published one.
     *
     * @param array<string, mixed>|null $previous Published snapshot.
     * @param array<string, mixed>      $next New snapshot.
     * @return array{added:string[], removed:string[], changed:string[], added_lines:string[], removed_lines:string[]}
     */
    public static function diff( ?array $previous, array $next ): array {
        $old_centres = (array) ( $previous['centres'] ?? array() );
        $new_centres = (array) $next['centres'];
        $changed     = array();
        foreach ( array_intersect_key( $new_centres, $old_centres ) as $code => $centre ) {
            if ( $centre !== $old_centres[ $code ] ) {
                $changed[] = (string) $code;
            }
        }
        return array(
            'added'         => array_map( 'strval', array_keys( array_diff_key( $new_centres, $old_centres ) ) ),
            'removed'       => array_map( 'strval', array_keys( array_diff_key( $old_centres, $new_centres ) ) ),
            'changed'       => $changed,
            'added_lines'   => array_map( 'strval', array_keys( array_diff_key( (array) $next['lines'], (array) ( $previous['lines'] ?? array() ) ) ) ),
            'removed_lines' => array_map( 'strval', array_keys( array_diff_key( (array) ( $previous['lines'] ?? array() ), (array) $next['lines'] ) ) ),
        );
    }

    /**
     * Whether a diff is big enough to ask before publishing.
     *
     * @param array<string, mixed>|null $previous  Published snapshot.
     * @param array<string, mixed>      $diff Diff.
     * @return bool
     */
    public static function needs_confirmation( ?array $previous, array $diff ): bool {
        if ( null === $previous ) {
            return false;
        }
        $total = count( (array) $previous['centres'] );
        return count( $diff['removed'] ) > max( self::CONFIRM_MIN, (int) floor( $total * self::CONFIRM_RATIO ) )
            || array() !== $diff['removed_lines'];
    }

    /**
     * Counters of a diff.
     *
     * @param array<string, mixed> $diff Diff.
     * @return array{added:int, removed:int, changed:int}
     */
    private static function diff_counts( array $diff ): array {
        return array(
            'added'   => count( (array) ( $diff['added'] ?? array() ) ),
            'removed' => count( (array) ( $diff['removed'] ?? array() ) ),
            'changed' => count( (array) ( $diff['changed'] ?? array() ) ),
        );
    }

    /**
     * Why a sync needs confirmation.
     *
     * @param array<string, mixed> $diff Diff.
     * @return string
     */
    private static function confirmation_message( array $diff ): string {
        $parts = array();
        if ( $diff['removed'] ) {
            $parts[] = 'desaparecerían ' . count( $diff['removed'] ) . ' centro(s)';
        }
        if ( $diff['removed_lines'] ) {
            $parts[] = 'desaparecerían las líneas ' . implode( ', ', $diff['removed_lines'] );
        }
        return 'La sincronización está preparada pero no publicada: ' . implode( ' y ', $parts ) . '. Revise la hoja y confirme solo si es correcto.';
    }

    /**
     * Record and return a result.
     *
     * @param string               $origin  Origin key.
     * @param int                  $user_id Who asked.
     * @param string               $result  Result key.
     * @param string               $message Message for the person.
     * @param array<string, mixed> $extra   Warnings and counts.
     * @return array<string, mixed>
     */
    private static function finish( string $origin, int $user_id, string $result, string $message, array $extra = array() ): array {
        $entry = array(
            'at'       => time(),
            'user_id'  => $user_id,
            'origin'   => $origin,
            'result'   => $result,
            'message'  => $message,
            'counts'   => (array) ( $extra['counts'] ?? array() ),
            'warnings' => array_values( (array) ( $extra['warnings'] ?? array() ) ),
        );
        Store::record( $entry, in_array( $result, array( 'ok', 'unchanged', 'confirmed' ), true ) );
        return $entry;
    }
}
