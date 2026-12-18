<?php
/**
 * Ordered load list for the modular DOT application.
 *
 * Single source of truth: `bootstrap.php` requires these files for tests and
 * the dev environment, and `build/pack-snippet.php` inlines them in this same
 * order into the Code Snippets bundle. A new file under `src/Dot/` must be
 * added here or the bundler fails.
 *
 * Paths are relative to this directory. Order matters: a class must come after
 * everything it extends or uses at load time, and `App.php` goes last. The
 * first entry has to start with its `namespace` statement: the bundler injects
 * the DOT_BUNDLE_LOADED guard right after it.
 *
 * @package Dot
 */

return array(
    'Domain/Codes.php',
    'Sync/SyncException.php',
    'Sync/Settings.php',
    'Sync/GridParser.php',
    'Source/CsvSource.php',
    'Source/DemoSource.php',
    'Source/GoogleSheetsSource.php',
    'Repository/Store.php',
    'Sync/Synchronizer.php',
    'Access/Capabilities.php',
    'Access/UserScope.php',
    'Access/Roster.php',
    'Access/Guard.php',
    'Access/CentreLock.php',
    'PublicFront/Assets.php',
    'PublicFront/SyncPanel.php',
    'PublicFront/SyncActions.php',
    'PublicFront/Views.php',
    'PublicFront/SyncViews.php',
    'PublicFront/Page.php',
    'PublicFront/Screen.php',
    'Admin/AdminPage.php',
    'Admin/UserFields.php',
    'Admin/Backup.php',
    'App.php',
);
