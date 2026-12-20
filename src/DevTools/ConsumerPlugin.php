<?php

/**
 * DevTools: consuming-plugin path resolution
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\Kernel\Layers;

/**
 * Locates the plugin `wp zt` should operate on.
 *
 * `wp zt init` and `wp zt add` run inside the DevTools plugin's own,
 * independent Plugin instance (see devtool.php). That instance is installed in
 * this package's directory, which is not necessarily the plugin the developer
 * works on. This class resolves the target from the working directory WP-CLI
 * was started in.
 *
 * A developer runs `wp zt init` or `wp zt add` from inside (or below) their
 * plugin, as they would run `composer require` there. The target is the nearest
 * ancestor directory of the working directory that sits directly under
 * `WP_PLUGIN_DIR`.
 *
 * This also makes `wp zt` work when more than one active
 * plugin has installed `wp-toolkit`. {@see devtool-autoload.php} already
 * resolves and requires the `devtool.php` of the plugin the CWD is inside.
 * This class therefore only runs in the DevTools instance of that one plugin.
 */
class ConsumerPlugin extends Module {

	/**
	 * Folder names a layer cannot take: the plugin's own folders, and the copied toolkit's segment.
	 *
	 * @var string[]
	 */
	public const RESERVED_LAYER_NAMES = array( 'assets', 'build', 'core', 'dev-tools', 'languages', 'lib', 'node_modules', 'resources', 'src', 'tests', 'vendor' );

	/**
	 * Resolve the absolute root directory of the plugin to operate on.
	 *
	 * @return string Absolute path to the target plugin's root directory.
	 * @throws \RuntimeException When the current working directory is not inside WP_PLUGIN_DIR.
	 */
	public function get_plugin_root(): string {
		return $this->get_plugin_root_for( (string) \getcwd() );
	}

	/**
	 * Resolve the absolute root directory of the plugin a given path is inside.
	 *
	 * The CWD-dependent part stays a one-line call in get_plugin_root().
	 * A test passes any path here instead of calling chdir() for the whole test process.
	 *
	 * @param string $cwd The directory to resolve a plugin root from.
	 * @return string Absolute path to the target plugin's root directory.
	 * @throws \RuntimeException When $cwd is not inside WP_PLUGIN_DIR.
	 */
	public function get_plugin_root_for( string $cwd ): string {
		$cwd         = \wp_normalize_path( $cwd );
		$plugins_dir = \trailingslashit( \wp_normalize_path( WP_PLUGIN_DIR ) );

		$relative      = \str_starts_with( \trailingslashit( $cwd ), $plugins_dir )
			? \substr( \trailingslashit( $cwd ), \strlen( $plugins_dir ) )
			: '';
		$plugin_folder = \explode( '/', $relative )[0];

		// $cwd is either outside the plugins directory or the plugins directory
		// itself (empty $relative). Neither is inside one plugin, so there is
		// nothing valid to resolve.
		if ( '' === $plugin_folder ) {
			throw new \RuntimeException(
				\sprintf(
					'The current directory ("%s") is not inside a plugin directory under "%s". Run `wp zt` from inside the plugin you want to set up.',
					\esc_html( $cwd ),
					\esc_html( $plugins_dir )
				)
			);
		}

		return $plugins_dir . $plugin_folder;
	}

	/**
	 * Return the plugin's entry file, the one carrying its `Plugin Name:` header.
	 *
	 * The method finds it the way WordPress does. It reads each top-level PHP file in turn,
	 * and the first file declaring a name is the plugin. It does not search
	 * subdirectories, because WordPress does not either.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root directory.
	 * @return string|null Absolute path, or null when nothing there declares a plugin.
	 */
	public function get_entry_file( string $plugin_root ): ?string {
		foreach ( (array) \glob( \rtrim( $plugin_root, '/\\' ) . '/*.php' ) as $file ) {
			$data = \get_file_data( (string) $file, array( 'Name' => 'Plugin Name' ) );

			if ( '' !== $data['Name'] ) {
				return (string) $file;
			}
		}

		return null;
	}

	/**
	 * The oldest WordPress this plugin says it runs on.
	 *
	 * This is the plugin's `Requires at least:` header. WordPress enforces it:
	 * it refuses to activate the plugin on an older site and shows the reason.
	 *
	 * The toolkit trusts this number over the WordPress version on the
	 * developer's machine. The header is a promise the plugin makes to every
	 * site it reaches.
	 *
	 * Returns null when no version is declared. WordPress then activates the plugin
	 * on any version.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root directory.
	 * @return string|null The declared version, or null when none is declared.
	 */
	public function get_required_wordpress( string $plugin_root ): ?string {
		$entry_file = $this->get_entry_file( $plugin_root );

		if ( null === $entry_file ) {
			return null;
		}

		$data = \get_file_data( $entry_file, array( 'RequiresWP' => 'Requires at least' ) );

		return '' === $data['RequiresWP'] ? null : $data['RequiresWP'];
	}

	/**
	 * Says why a layer cannot take files, or returns null.
	 *
	 * `--layer` names a folder inside the plugin, as `wp zt make layer` writes it.
	 *
	 * @param string $layer       The name given to `--layer`.
	 * @param string $plugin_root Absolute path to the plugin's root directory.
	 * @return string|null The problem, or null when the layer can take files.
	 */
	public function get_layer_problem( string $layer, string $plugin_root ): ?string {
		if ( 1 !== \preg_match( Layers::NAME_PATTERN, $layer ) ) {
			return \sprintf( '"%s" is not a layer name. Use lowercase letters and digits, with single dashes.', $layer );
		}

		if ( \in_array( $layer, self::RESERVED_LAYER_NAMES, true ) ) {
			return \sprintf( '%s/ is a folder the plugin uses already, not a layer.', $layer );
		}

		if ( ! \is_dir( Str::join_path( $plugin_root, $layer ) ) ) {
			return \sprintf( 'No %1$s/ folder here. Run `wp zt make layer %1$s` first.', $layer );
		}

		return null;
	}

	/**
	 * Returns the namespace of a layer's own classes: the plugin's, then the layer's name.
	 *
	 * @param string $plugin_namespace The plugin's namespace, from zestry.json.
	 * @param string $layer            The layer's name.
	 * @return string Such as `Acme\Plugin\Extras`.
	 */
	public function get_layer_namespace( string $plugin_namespace, string $layer ): string {
		return \rtrim( $plugin_namespace, '\\' ) . '\\' . Str::pascal( $layer );
	}
}
