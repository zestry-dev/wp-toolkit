<?php
/**
 * Show what `wp zt update --diff` prints, on a plugin made for the purpose.
 *
 * Builds a throwaway plugin, `zt-diff-demo`, in the test site's plugins
 * directory, copies two modules into it with `wp zt add`, then makes each look
 * like something an update would find:
 *
 * - Globals.php, an upstream change: the copy on disk and in the lock is an
 *   "older release", with a line changed and has() missing.
 * - Path.php, a conflict: the same kind of older copy, plus an edit of yours.
 *
 * and runs `wp zt update --dry-run --diff` on it. Nothing outside that plugin is
 * touched, and each run starts it over.
 *
 *     npm run demo:update-diff
 *
 * @package Zestry\WPToolkit
 */

declare( strict_types=1 );

use Zestry\WPToolkit\Modules\CLI\Command;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// The autoloader loads the DevTools only from inside a plugin that has this
// package under vendor/, which the demo plugin does not.
require_once dirname( __DIR__ ) . '/devtool.php';

$zestry_demo_dir = trailingslashit( WP_PLUGIN_DIR ) . 'zt-diff-demo';

/**
 * Run one of this package's `wp zt` commands from inside the demo plugin.
 *
 * @param string               $file       Path under `resources/commands/`.
 * @param string[]             $args       Positional arguments.
 * @param array<string, mixed> $assoc_args Flags.
 * @param string               $dir        The demo plugin's directory.
 * @return void
 */
function zestry_demo_run( string $file, array $args, array $assoc_args, string $dir ): void {
	/** @var Command $command */
	$command = require dirname( __DIR__ ) . '/resources/commands/' . $file;
	zestry_devtool()->wire( $command );
	$command->set_arguments( $args, $assoc_args );

	$previous = (string) getcwd();
	chdir( $dir );

	try {
		$command->handle( $args, $assoc_args );
	} finally {
		chdir( $previous );
	}
}

/**
 * Make a copied file look like an older release wrote it.
 *
 * Rewrites the file and its lock entry together, as a release that wrote
 * these bytes would have, so the update finds the toolkit has moved on since.
 *
 * @param string   $dir      The demo plugin's directory.
 * @param string   $relative Plugin-relative path of a copied file.
 * @param callable $age      Turns the current file into the older one.
 * @return string The older file.
 */
function zestry_demo_make_older( string $dir, string $relative, callable $age ): string {
	$older = $age( (string) file_get_contents( $dir . '/' . $relative ) );
	$lock  = json_decode( (string) file_get_contents( $dir . '/zestry.lock.json' ), true );

	$lock['files'][ $relative ] = array(
		'hash' => hash( 'sha256', $older ),
		'from' => '0.0.9',
	);

	file_put_contents( $dir . '/zestry.lock.json', (string) wp_json_encode( $lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	file_put_contents( $dir . '/' . $relative, $older );

	return $older;
}

// Start over: a previous run's plugin goes first.
if ( is_dir( $zestry_demo_dir ) ) {
	WP_CLI::launch( 'rm -rf ' . escapeshellarg( $zestry_demo_dir ) );
}

wp_mkdir_p( $zestry_demo_dir );

file_put_contents(
	$zestry_demo_dir . '/zestry.json',
	(string) wp_json_encode(
		array(
			'namespace'   => 'Acme\\Demo',
			'root'        => 'lib',
			'text_domain' => 'acme-demo',
		),
		JSON_PRETTY_PRINT
	)
);

WP_CLI::log( WP_CLI::colorize( '%Y$ wp zt add path globals%n' ) );
zestry_demo_run( 'add.php', array( 'path', 'globals' ), array(), $zestry_demo_dir );

// An upstream change: the older release said something else on one line and
// had no has() yet.
zestry_demo_make_older(
	$zestry_demo_dir,
	'lib/Core/Modules/Globals.php',
	static function ( string $code ): string {
		$code = (string) preg_replace( '/^(\s*\*\s*)(\S.*)$/m', '$1(older wording) $2', $code, 1 );

		return (string) preg_replace( '/\n\t\/\*\*(?:(?!\n\t\/\*\*).)*?public function has\(.*?\n\t\}\n/s', "\n", $code, 1 );
	}
);

// A conflict: an older release, then an edit of yours on top of it.
$zestry_demo_older = zestry_demo_make_older(
	$zestry_demo_dir,
	'lib/Core/Modules/Path.php',
	static function ( string $code ): string {
		return (string) preg_replace( '/^(\s*\*\s*)(\S.*)$/m', '$1(older wording) $2', $code, 1 );
	}
);

file_put_contents(
	$zestry_demo_dir . '/lib/Core/Modules/Path.php',
	(string) preg_replace( '/^namespace .*;$/m', "$0\n\n// Your own edit: a note you added to the copied file.", $zestry_demo_older, 1 )
);

WP_CLI::log( '' );
WP_CLI::log( WP_CLI::colorize( '%Y$ wp zt update --dry-run --diff%n' ) );
zestry_demo_run(
	'update.php',
	array(),
	array(
		'dry-run' => true,
		'diff'    => true,
	),
	$zestry_demo_dir
);
