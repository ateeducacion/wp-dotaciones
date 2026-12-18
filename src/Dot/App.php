<?php
/**
 * Application bootstrap: wire every module once.
 *
 * @package Dot
 */

namespace Dot;

use Dot\Access\Capabilities;
use Dot\Access\CentreLock;
use Dot\Access\Roster;
use Dot\Admin\AdminPage;
use Dot\Admin\Backup;
use Dot\Admin\UserFields;
use Dot\PublicFront\Page;
use Dot\PublicFront\SyncActions;
use Dot\Repository\Store;

/**
 * Engancha cada módulo una sola vez. Se llama `App` y no `Plugin` porque esto
 * no es un plugin: es un bundle de Code Snippets (ADR-0001).
 */
final class App {

    /**
     * Whether boot() already ran.
     *
     * @var bool
     */
    private static $booted = false;

    /**
     * Hook everything. Idempotent.
     *
     * @return void
     */
    public static function boot(): void {
        if ( self::$booted ) {
            return;
        }
        self::$booted = true;

        add_action( 'init', array( Capabilities::class, 'grant_caps_to_roles' ), 11 );
        add_action( 'init', array( Page::class, 'register' ) );
        foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
            add_action( $hook . Store::SNAPSHOT, array( Store::class, 'forget' ) );
        }
        CentreLock::register();
        Roster::register();
        SyncActions::register();
        AdminPage::register();
        UserFields::register();
        Backup::register();
    }
}
