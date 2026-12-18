<?php
/**
 * PHPUnit bootstrap file.
 *
 * This repo is not a plugin: the modular sources under src/Dot/ and the loose
 * snippet files under snippets/ are the code under test, and the kit's
 * bootstrap requires them at muplugins_loaded, as snippet-app.json says.
 * Here it is required first, and then the fixtures of this suite; the
 * WordPress test environment starts inside it.
 *
 * @package Dot
 */

( static function (): void {
    require_once dirname( __DIR__ ) . '/vendor/ateeducacion/wp-snippet-app-kit/config/bootstrap.php';
    require_once __DIR__ . '/DotFixtures.php';
} )();
