<?php

/**
 * DevTools command: `wp zt make module`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\DevTools\ZestryConfig;

/**
 * `wp zt make module <name>`: generates a module of the plugin's own.
 */
final class MakeModule extends MakeCommand {

	/**
	 * Whether `--bootable` was given, read by {@see after_write()}.
	 *
	 * @var bool
	 */
	private bool $bootable = false;

	/**
	 * The flags `make devtools` is run with, or null without `--with-devtools`.
	 *
	 * @var array<string, bool>|null
	 */
	private ?array $devtools_flags = null;

	/**
	 * Generate a new plain Module subclass.
	 *
	 * Every other `make` type writes into a directory that a module already
	 * walks. Those cover what the toolkit has a convention for, such as a post
	 * type, a route or a cron event.
	 *
	 * For any other hook, write a module of your own. Put each `add_filter()` or
	 * `add_action()` in its `on_boot()`:
	 *
	 *     final class Editor extends Module implements Bootable {
	 *
	 *         public function on_boot(): void {
	 *             // Restrict which blocks a form post can hold.
	 *             \add_filter( 'allowed_block_types_all', array( $this, 'filter_allowed' ), 10, 2 );
	 *         }
	 *     }
	 *
	 * When `on_boot()` runs depends on the module:
	 *
	 * | The module | `on_boot()` runs |
	 * | --- | --- |
	 * | Has no `implements Bootable` | Never. Your code calls the module. |
	 * | Is under `'acme-plugin_loaded'` in `bootstrap.php` | When the plugin has loaded. |
	 * | Is under `'init'` in `bootstrap.php` | On `init`. |
	 *
	 * The keys are [hook keys](../glossary.md#hook-key). Instead of listing the module
	 * under `init`, call
	 * {@see \Zestry\WPToolkit\Kernel\Abstracts\Module::on_wp_init()} from
	 * `on_boot()`. It works on either side of `init`.
	 *
	 * Requires `wp zt init` to have run in this plugin. A plain module is not
	 * discovered by anything, so it has no conventional directory.
	 *
	 * The command writes the module to your own `lib/Modules/` directory, which
	 * `wp zt update` never touches. Nothing discovers a plain module, so the
	 * command also appends the new class to your `bootstrap.php`. Being listed is
	 * the only thing that builds a module.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The class name, e.g. 'RequestLog'. It becomes the filename (`{name}.php`)
	 * and the class name. Give it exactly as it should appear after `class`.
	 *
	 * Unlike most types, it is not a kebab-case name. The same holds for
	 * `abstract`, `activation`, `rule` and `update-handler`.
	 *
	 * Group related modules by qualifying the name: `Services/Mailer` writes
	 * `Modules/Services/Mailer.php` in the `Modules\Services` namespace.
	 *
	 * [--bootable]
	 * : Give the module an `on_boot()` that the plugin calls when its hook
	 * fires. The command declares the module in `bootstrap.php` against the
	 * plugin's own `{slug}_loaded` action.
	 *
	 * The module then boots after every other module the plugin has. Leave the
	 * flag off for a module that your code calls itself.
	 *
	 * [--with-devtools]
	 * : Also write the module's development tooling, the way `wp zt make devtools`
	 * does for the same name.
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--layer=<name>]
	 * : Write the module into a layer's `lib/Modules/`, under the layer's
	 * namespace. The layer's `bootstrap.php` declares it. `wp zt make layer`
	 * sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate a new module at lib/Modules/RequestLog.php (given a
	 *     # project initialized with root "lib").
	 *     $ wp zt make module RequestLog
	 *     Declared in bootstrap.php, so the plugin builds it.
	 *     Success: Created lib/Modules/RequestLog.php
	 *
	 *     # Grouped: the directory and the namespace come from the same name.
	 *     $ wp zt make module Services/Mailer
	 *     Declared in bootstrap.php, so the plugin builds it.
	 *     Success: Created lib/Modules/Services/Mailer.php
	 *
	 *     # One whose on_boot() runs after every other module.
	 *     $ wp zt make module Shortcodes --bootable
	 *     Declared in bootstrap.php under `acme-plugin_loaded`.
	 *     Success: Created lib/Modules/Shortcodes.php
	 *
	 *     # With its tooling, for describe, doctor and make.
	 *     $ wp zt make module Reports --with-devtools
	 *     Declared in bootstrap.php, so the plugin builds it.
	 *     Success: Created dev-tools/Modules/ReportsDevTools.php
	 *     Success: Created lib/Modules/Reports.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		// Checked before anything is written, so a refused name leaves no module behind.
		$problem = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'with-devtools', false )
			? MakeDevTools::get_name_problem( (string) ( $args[0] ?? '' ) )
			: null;

		if ( null !== $problem ) {
			$this->error( $this->plain( $problem ) );
			return;
		}

		parent::handle( $args, $assoc_args );
	}

	/**
	 * Supply the class name placeholder in place of the usual kebab-case name/title.
	 *
	 * @param string $name       The class name given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array{class_name: string, class_namespace: string}
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$segments = $this->get_name_segments( $name );
		$bootable = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'bootable', false );

		// Remembered for after_write(), which decides the bootstrap.php entry
		// and is handed no flags of its own.
		$this->bootable       = $bootable;
		$this->devtools_flags = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'with-devtools', false )
			? array( 'yes' => (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false ) )
			: null;

		return array(
			'class_name'      => (string) \array_pop( $segments ),
			'class_namespace' => $this->get_generated_namespace( $segments ),
			'bootable_import' => $bootable ? 'use ' . $this->get_copied_namespace() . "\\Kernel\\Contracts\\Bootable;\n" : '',
			'bootable_clause' => $bootable ? ' implements Bootable' : '',
			'bootable_body'   => $bootable ? $this->get_boot_method() : '',
		);
	}

	protected function get_stub(): string {
		return 'module.php.stub';
	}

	/**
	 * The project's own `Modules` directory, read from zestry.json.
	 *
	 * Every other type has a literal default directory. A plain module has no
	 * folder of its own, so the command reads the directory from the project's
	 * root. The `$config` parameter of
	 * {@see \Zestry\WPToolkit\DevTools\Abstracts\MakeCommand::get_default_dir()}
	 * exists for this case.
	 *
	 * The directory sits beside the copied `Core/` tree, never inside it,
	 * because `wp zt update` may replace that tree.
	 *
	 * @param array{namespace: string, root: string} $config The project's zestry.json.
	 * @return string
	 */
	protected function get_default_dir( array $config ): string {
		return \trim( $config['root'], '/\\' ) . '/Modules';
	}

	/**
	 * Declare the new module in the plugin's `bootstrap.php`.
	 *
	 * No other `make` type requires this. Every other type writes a file that its
	 * module discovers, so it takes effect immediately. Nothing discovers a plain
	 * module, so the plugin builds it only once it is declared.
	 *
	 * The entry is written bare, because there is nothing to configure on a
	 * class generated a moment ago. A `Bootable` module runs its `on_boot()` as
	 * soon as the plugin builds it.
	 *
	 * @param string                                                          $name        The class name given on the command line.
	 * @param string                                                          $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		// A Bootable module needs a boot timing. The plugin's loaded action
		// suits a new module: it fires once every module is built, so the module boots
		// after everything else. A module that only works when called has no timing.
		$hook = $this->bootable
			? $this->with( RuntimePlugin::class )->get_loaded_hook( $plugin_root )
			: null;

		$this->declare_generated_module( $name, $plugin_root, $hook );

		if ( null === $this->devtools_flags ) {
			return;
		}

		// `make devtools` itself writes it, so the two cannot write different tooling.
		$devtools = $this->get_plugin()->wire( new MakeDevTools() );
		$flags    = \array_filter( $this->devtools_flags );

		// The full class, so a layer's module keeps its layer's namespace.
		$segments = $this->get_name_segments( $name );
		$class    = (string) \array_pop( $segments );
		$class    = $this->get_generated_namespace( $segments ) . '\\' . $class;

		$devtools->set_arguments( array( $class ), $flags );
		$devtools->handle( array( $class ), $flags );
	}

	/**
	 * The `Core\` namespace the copied kernel landed under.
	 *
	 * The method reads it here, not from the shared values.
	 * {@see get_extra_values()} receives only the name and the flags, and
	 * {@see Copier} is the one place that knows the segment.
	 *
	 * @return string
	 */
	private function get_copied_namespace(): string {
		$config = $this->with( ZestryConfig::class )->read( $this->with( ConsumerPlugin::class )->get_plugin_root() );

		return Copier::get_target_namespace( \rtrim( $config['namespace'], '\\' ) );
	}

	/**
	 * The `on_boot()` a `--bootable` module is generated with.
	 *
	 * @return string
	 */
	private function get_boot_method(): string {
		return \implode(
			"\n",
			array(
				"\t/**",
				"\t * Runs once, when the hook this module is listed under in bootstrap.php fires.",
				"\t *",
				"\t * Under the plugin's loaded hook it runs before init when the entry file calls",
				"\t * run() as it loads, except on the activation request. Bind hooks here, and",
				"\t * register post types and the like under init or with on_wp_init().",
				"\t *",
				"\t * @return void",
				"\t */",
				"\tpublic function on_boot(): void {",
				"\t\t// add_shortcode( 'example', array( \$this, 'render' ) );",
				"\t}",
			)
		);
	}

	public static function get_type(): string {
		return 'module';
	}
}
