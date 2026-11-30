<?php
/**
 * Local copy of the allocations and the synchronisation log.
 *
 * @package Dot
 */

namespace Dot\Repository;

/**
 * La copia local (ADR-0007): una instantánea normalizada en una opción del
 * sitio **sin autocarga**. La hoja tiene del orden de un millar de centros y
 * una decena de líneas, así que la instantánea entera cabe holgada en una
 * opción, se publica de una vez —`update_option` es atómico para quien lee— y
 * no hay tabla ni tipo de contenido que migrar.
 *
 * Cuatro opciones, todas sin autocarga:
 *
 * - `dot_snapshot`: lo publicado, lo único que leen las pantallas.
 * - `dot_pending_snapshot`: lo que espera confirmación porque quitaría
 *   demasiados centros o líneas.
 * - `dot_sync_status`: el último intento, el último éxito y un historial corto.
 * - `dot_sync_lock`: el candado que impide dos sincronizaciones a la vez.
 */
final class Store {

    public const SNAPSHOT = 'dot_snapshot';
    public const PENDING  = 'dot_pending_snapshot';
    public const STATUS   = 'dot_sync_status';
    public const LOCK     = 'dot_sync_lock';

    public const LOCK_TTL = 300;
    public const HISTORY  = 10;

    /**
     * Per-request memo of the published snapshot.
     *
     * @var array<string, mixed>|null|false False when not read yet.
     */
    private static $memo = false;

    /**
     * The published snapshot, or null when nothing was ever published.
     *
     * @return array<string, mixed>|null
     */
    public static function snapshot(): ?array {
        if ( false === self::$memo ) {
            $value      = get_option( self::SNAPSHOT, null );
            self::$memo = is_array( $value ) && isset( $value['centres'], $value['lines'] ) ? $value : null;
        }
        return self::$memo;
    }

    /**
     * Forget the memo (after a write, or between tests).
     *
     * @return void
     */
    public static function forget(): void {
        self::$memo = false;
    }

    /**
     * Publish a snapshot, replacing the previous one in a single write.
     *
     * @param array<string, mixed> $snapshot Snapshot.
     * @return void
     */
    public static function publish( array $snapshot ): void {
        update_option( self::SNAPSHOT, $snapshot, false );
        self::forget();
        /**
         * Fires after a new allocation snapshot is published.
         *
         * @param array<string, mixed> $snapshot The snapshot.
         */
        do_action( 'dot_snapshot_published', $snapshot );
    }

    /**
     * The snapshot waiting for confirmation, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function pending(): ?array {
        $value = get_option( self::PENDING, null );
        return is_array( $value ) && isset( $value['snapshot'], $value['token'] ) ? $value : null;
    }

    /**
     * Keep a snapshot aside until someone confirms it.
     *
     * @param array<string, mixed> $pending Snapshot, diff, token and who asked.
     * @return void
     */
    public static function set_pending( array $pending ): void {
        update_option( self::PENDING, $pending, false );
    }

    /**
     * Drop the pending snapshot.
     *
     * @return void
     */
    public static function clear_pending(): void {
        delete_option( self::PENDING );
    }

    /**
     * The synchronisation status.
     *
     * @return array{last_attempt:array<string,mixed>|null, last_success:array<string,mixed>|null, history:array<int,array<string,mixed>>}
     */
    public static function status(): array {
        $value = get_option( self::STATUS, array() );
        $value = is_array( $value ) ? $value : array();
        return array(
            'last_attempt' => is_array( $value['last_attempt'] ?? null ) ? $value['last_attempt'] : null,
            'last_success' => is_array( $value['last_success'] ?? null ) ? $value['last_success'] : null,
            'history'      => is_array( $value['history'] ?? null ) ? array_values( $value['history'] ) : array(),
        );
    }

    /**
     * Record one synchronisation attempt.
     *
     * @param array<string, mixed> $entry   Entry: at, user_id, origin, result, message, counts, warnings.
     * @param bool                 $success Whether it published (or confirmed nothing changed).
     * @return void
     */
    public static function record( array $entry, bool $success ): void {
        $status                 = self::status();
        $status['last_attempt'] = $entry;
        if ( $success ) {
            $status['last_success'] = $entry;
        }
        array_unshift( $status['history'], $entry );
        $status['history'] = array_slice( $status['history'], 0, self::HISTORY );
        update_option( self::STATUS, $status, false );
    }

    /**
     * Take the synchronisation lock.
     *
     * `add_option()` solo escribe si la opción no existe, y la base de datos
     * lo garantiza con su clave única: de dos peticiones simultáneas, solo una
     * lo consigue. Un candado de más de cinco minutos es de una petición que
     * murió a medias, y se rompe.
     *
     * @return string Token to release it, or '' when someone else holds it.
     */
    public static function lock(): string {
        $token = wp_generate_password( 20, false );
        $value = time() . ':' . $token;
        if ( add_option( self::LOCK, $value, '', false ) ) {
            return $token;
        }
        $current = (string) get_option( self::LOCK, '' );
        $since   = (int) strtok( $current, ':' );
        if ( $since > 0 && time() - $since < self::LOCK_TTL ) {
            return '';
        }
        // Candado caducado: se borra solo si sigue siendo el mismo que se leyó.
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-delete atómico; la caché se limpia justo después.
        $deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->options . ' WHERE option_name = %s AND option_value = %s', self::LOCK, $current ) );
        wp_cache_delete( self::LOCK, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        if ( 1 !== (int) $deleted ) {
            return '';
        }
        return add_option( self::LOCK, $value, '', false ) ? $token : '';
    }

    /**
     * Release the lock if it is still ours.
     *
     * @param string $token Token returned by lock().
     * @return void
     */
    public static function unlock( string $token ): void {
        $current = (string) get_option( self::LOCK, '' );
        if ( '' !== $token && substr( $current, (int) strpos( $current, ':' ) + 1 ) === $token ) {
            delete_option( self::LOCK );
        }
    }
}
