<?php
/**
 * The synchronisation panel, shared by the page and the admin screen.
 *
 * @package Dot
 */

namespace Dot\PublicFront;

use Dot\Access\Guard;
use Dot\Repository\Store;
use Dot\Source\DemoSource;
use Dot\Sync\Settings;

/**
 * Lo que ve quien responde del programa (REQ-0001, §5): cuándo y quién
 * sincronizó por última vez, qué pasó en el último intento, si hay algo
 * esperando confirmación, y los botones para sincronizar desde la hoja o
 * subir un CSV. Sale en la página del aplicativo y en el escritorio, para
 * quien sincroniza sin entrar nunca en wp-admin.
 */
final class SyncPanel {

    public const NOTICE_TTL = 300;

    /**
     * Everything the panel needs.
     *
     * @param int    $user_id User ID.
     * @param string $back    Where the forms return to.
     * @return array<string, mixed>
     */
    public static function model( int $user_id, string $back ): array {
        $status  = Store::status();
        $pending = Store::pending();
        $model   = array(
            'back'         => $back,
            'action_url'   => admin_url( 'admin-post.php' ),
            'google_ready' => Settings::google_ready(),
            'demo'         => DemoSource::enabled(),
            'can_manage'   => Guard::can_manage( $user_id ),
            'settings_url' => admin_url( 'tools.php?page=' . \Dot\Admin\AdminPage::SLUG ),
            'last_success' => self::entry( $status['last_success'] ),
            'last_attempt' => self::entry( $status['last_attempt'] ),
            'history'      => array_map( array( self::class, 'entry' ), $status['history'] ),
            'pending'      => null,
            'notice'       => self::take_notice( $user_id ),
            'published'    => (array) ( Store::snapshot()['stats'] ?? array() ),
        );
        if ( null !== $pending ) {
            $diff             = (array) $pending['diff'];
            $model['pending'] = array(
                'token'         => (string) $pending['token'],
                'created_at'    => (int) $pending['created_at'],
                'by'            => self::user_name( (int) $pending['user_id'] ),
                'stats'         => (array) ( $pending['snapshot']['stats'] ?? array() ),
                'added'         => count( (array) $diff['added'] ),
                'changed'       => count( (array) $diff['changed'] ),
                'removed'       => self::removed( (array) $diff['removed'] ),
                'removed_count' => count( (array) $diff['removed'] ),
                'removed_lines' => (array) $diff['removed_lines'],
            );
        }
        return $model;
    }

    /**
     * A log entry ready to show.
     *
     * @param array<string, mixed>|null $entry Log entry.
     * @return array<string, mixed>|null
     */
    public static function entry( ?array $entry ): ?array {
        if ( null === $entry ) {
            return null;
        }
        $entry['by']           = self::user_name( (int) ( $entry['user_id'] ?? 0 ) );
        $entry['origin_label'] = self::origin_label( (string) ( $entry['origin'] ?? '' ) );
        $entry['result_label'] = self::result_label( (string) ( $entry['result'] ?? '' ) );
        return $entry;
    }

    /**
     * Keep a result to show after the redirect.
     *
     * Se guarda por persona y caduca enseguida: es el aviso de lo que acaba de
     * hacer, no un registro.
     *
     * @param int                  $user_id User ID.
     * @param array<string, mixed> $result  Synchronisation result.
     * @return void
     */
    public static function put_notice( int $user_id, array $result ): void {
        set_transient( 'dot_notice_' . $user_id, $result, self::NOTICE_TTL );
    }

    /**
     * Take (and forget) the pending notice of a person.
     *
     * @param int $user_id User ID.
     * @return array<string, mixed>|null
     */
    public static function take_notice( int $user_id ): ?array {
        $notice = get_transient( 'dot_notice_' . $user_id );
        if ( ! is_array( $notice ) ) {
            return null;
        }
        delete_transient( 'dot_notice_' . $user_id );
        return self::entry( $notice );
    }

    /**
     * Display name of a user, or a neutral label.
     *
     * @param int $user_id User ID.
     * @return string
     */
    public static function user_name( int $user_id ): string {
        $user = $user_id > 0 ? get_userdata( $user_id ) : false;
        return $user ? (string) $user->display_name : 'Sistema';
    }

    /**
     * Label of an origin.
     *
     * @param string $origin Origin key.
     * @return string
     */
    public static function origin_label( string $origin ): string {
        $labels = array(
            'google'  => 'Hoja de cálculo',
            'csv'     => 'Fichero CSV',
            'demo'    => 'Datos de demostración',
            'confirm' => 'Confirmación',
        );
        return $labels[ $origin ] ?? $origin;
    }

    /**
     * Label of a result.
     *
     * @param string $result Result key.
     * @return string
     */
    public static function result_label( string $result ): string {
        $labels = array(
            'ok'                 => 'Correcta',
            'unchanged'          => 'Sin cambios',
            'confirmed'          => 'Confirmada',
            'needs_confirmation' => 'Pendiente de confirmar',
            'discarded'          => 'Descartada',
            'busy'               => 'En curso',
            'error'              => 'Error',
        );
        return $labels[ $result ] ?? $result;
    }

    /**
     * Notice type of a result.
     *
     * @param string $result Result key.
     * @return string
     */
    public static function result_type( string $result ): string {
        if ( in_array( $result, array( 'ok', 'unchanged', 'confirmed' ), true ) ) {
            return 'success';
        }
        return in_array( $result, array( 'error', 'busy' ), true ) ? 'error' : 'warning';
    }

    /**
     * The first removed centres, with their names, for the confirmation.
     *
     * @param string[] $codes Removed codes.
     * @return array<int, array{code:string, name:string}>
     */
    private static function removed( array $codes ): array {
        $centres = (array) ( Store::snapshot()['centres'] ?? array() );
        $out     = array();
        foreach ( array_slice( $codes, 0, 20 ) as $code ) {
            $out[] = array(
                'code' => (string) $code,
                'name' => (string) ( $centres[ $code ]['name'] ?? '' ),
            );
        }
        return $out;
    }
}
