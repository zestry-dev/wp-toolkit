<?php

/**
 * DevTools class loader: the classes come from this copy of the package.
 *
 * Required by `devtool.php` before it builds anything. Composer hands out the
 * first active plugin's `Zestry\WPToolkit` classes, and `devtool-autoload.php`
 * runs from whichever plugin's autoloader Composer initialized first. With two
 * plugins on different releases, the commands of one ran on the classes of the
 * other. A shim from 0.5.1 on puts this same loader in front itself; an older
 * one does not, so this file does it for the copy the commands come from.
 *
 * Put in front now, and in front again once every plugin has registered its
 * own autoloader on `plugins_loaded`. A second require for the same copy does
 * nothing.
 */

declare( strict_types=1 );

if ( ! in_array( __DIR__, $GLOBALS['zestry_devtool_sources'] ?? array(), true ) ) {
	$GLOBALS['zestry_devtool_sources'][] = __DIR__;

	$zestry_devtool_own_src    = __DIR__ . '/src/';
	$zestry_devtool_own_loader = static function ( string $class_name ) use ( $zestry_devtool_own_src ): void {
		$prefix = 'Zestry\\WPToolkit\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$file = $zestry_devtool_own_src . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';

		if ( is_file( $file ) ) {
			require $file;
		}
	};

	spl_autoload_register( $zestry_devtool_own_loader, true, true );

	if ( function_exists( 'add_action' ) ) {
		add_action(
			'plugins_loaded',
			static function () use ( $zestry_devtool_own_loader ): void {
				spl_autoload_unregister( $zestry_devtool_own_loader );
				spl_autoload_register( $zestry_devtool_own_loader, true, true );
			},
			PHP_INT_MIN
		);
	}
}
