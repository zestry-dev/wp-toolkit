<?php

/**
 * Plugin Check env: loads `wp zt` for the fixture plugin.
 *
 * Mounted as a must-use plugin by `.wp-env.plugin-check.json`. The fixture
 * reaches this package where a consumer that Composer-requires it does, under
 * its own `vendor/zestry-dev/wp-toolkit/`, but it has no Composer install of
 * its own, so this loads the package's autoloader, whose `devtool-autoload.php`
 * then finds `devtool.php` exactly as it would in a consumer.
 */

declare( strict_types=1 );

$zestry_check_autoload = WP_PLUGIN_DIR . '/zt-check/vendor/zestry-dev/wp-toolkit/vendor/autoload.php';

if ( is_file( $zestry_check_autoload ) ) {
	require_once $zestry_check_autoload;
}
