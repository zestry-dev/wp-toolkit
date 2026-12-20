<?php

/**
 * Core API: Plugin coordinator class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Exceptions\CircularDependencyException;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleNotFoundException;
use Zestry\WPToolkit\Kernel\Helpers\Str;

/**
 * The one object your plugin builds, in its entry file.
 *
 * It holds every module the plugin is made of and builds each one. It also
 * answers what the plugin knows about itself: its slug, its directory and the
 * headers of its entry file. A module reaches another module with
 * `$this->with( Path::class )`.
 *
 * Most plugins call only {@see bootstrap()} and {@see run()}. The other methods
 * are for special cases.
 *
 * `bootstrap.php` declares every module. {@see bootstrap()} reads it and
 * {@see run()} builds the modules. `wp zt init` creates the file and `wp zt add`
 * appends to it, so the entry file never changes.
 *
 * The plugin builds nothing that `bootstrap.php` does not list, and asking for an
 * undeclared class throws. To reach a module your plugin may not have declared,
 * emit a hook instead of asking for the module. Compose the name with
 * {@see get_namespaced_name()}, check `has_action()`, and fall back when nothing
 * is listening.
 *
 * @example The entry file
 * Constructs the plugin and runs it. The number of modules does not change this
 * file, because the declarations live in `bootstrap.php`.
 *
 * The function `acme_plugin()` stores the plugin before it runs it. Code that
 * asks for the plugin while it starts receives this one. Code outside the module
 * system calls it too: a test, a template or a hand-registered callback.
 *
 * ```
 * // acme-plugin.php
 * use Acme\Plugin\Core\Kernel\Plugin;
 *
 * require_once __DIR__ . '/vendor/autoload.php';
 *
 * function acme_plugin(): Plugin {
 *     static $plugin = null;
 *
 *     if ( null === $plugin ) {
 *         // Stored first, so a call during run() gets this same plugin.
 *         $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
 *         $plugin->run();
 *     }
 *
 *     return $plugin;
 * }
 *
 * acme_plugin();
 * ```
 *
 * @example The bootstrap file
 * Declares every module the plugin uses, with the configuration each one needs.
 *
 * With this file in place, a file in a discovery folder registers itself:
 *
 * - `resources/actions/save-profile.php` becomes an AJAX action (see
 *   {@see \Zestry\WPToolkit\Modules\Ajax\AjaxAction}).
 * - `resources/commands/greet.php` becomes the WP-CLI command `wp acme-plugin greet`
 *   (see {@see \Zestry\WPToolkit\Modules\CLI\Command}).
 * - `resources/admin-pages/settings.php` becomes an admin menu page (see
 *   {@see \Zestry\WPToolkit\Modules\AdminPages\AdminPage}).
 *
 * None of them needs a registration call.
 *
 * ```
 * // bootstrap.php
 * use Acme\Plugin\Core\Modules\AdminPages\AdminPages;
 * use Acme\Plugin\Core\Modules\Ajax\Ajax;
 * use Acme\Plugin\Core\Modules\Cookie;
 * use Acme\Plugin\Core\Modules\Cron\Cron;
 * use Acme\Plugin\Core\Modules\Path;
 * use Acme\Plugin\Core\Modules\Request\Request;
 * use Acme\Plugin\Core\Modules\Transients;
 * use Acme\Plugin\Core\Modules\Validation\Validation;
 * use Acme\Plugin\Core\Modules\Views;
 *
 * return array(
 *     // What the modules below ask for with `with()`: a module that is not
 *     // listed cannot be reached, so `wp zt add` lists these for you.
 *     Path::class,
 *     Views::class,
 *     Transients::class,
 *     Cookie::class,
 *     Validation::class,
 *     Request::class,
 *
 *     'acme-plugin_loaded' => array(
 *         AdminPages::class,
 *     ),
 *
 *     'init' => array(
 *         Ajax::class,
 *         Cron::class => static function ( Cron $cron ): void {
 *             $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
 *         },
 *     ),
 * );
 * ```
 *
 * @example Declaring modules in the entry file instead
 * `bootstrap.php` is the recommended way, and it is optional. {@see bootstrap()}
 * passes what it read to {@see declare_multiple()}, which is public and takes the
 * same entries. A plugin that prefers one file calls `declare_multiple()` directly.
 *
 * ```
 * // acme-plugin.php
 * function acme_plugin(): Plugin {
 *     static $plugin = null;
 *
 *     if ( null === $plugin ) {
 *         $plugin = ( new Plugin( __FILE__ ) )->declare_multiple(
 *             array(
 *                 Path::class,
 *                 'init' => array(
 *                     Cron::class => static function ( Cron $cron ): void {
 *                         $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
 *                     },
 *                 ),
 *             )
 *         );
 *         $plugin->run();
 *     }
 *
 *     return $plugin;
 * }
 *
 * acme_plugin();
 * ```
 */
class Plugin {

	/**
	 * The longest slug a registered name can carry.
	 *
	 * A table name is `{wpdb->prefix}{slug}_{name}`, inside MySQL's 64-character
	 * identifier limit. This value leaves the plugin about as much room as the
	 * slug takes.
	 *
	 * @var int
	 */
	public const MAX_SLUG_LENGTH = 32;

	/**
	 * WordPress's standard plugin headers, keyed as `get_plugin_data()` returns them.
	 *
	 * Each value is the text an entry file writes.
	 *
	 * The first {@see get_header()} call reads all of them, and either form
	 * names one. It is the list `get_plugin_data()` keeps to itself.
	 *
	 * @var array<string, string>
	 */
	private const HEADERS = array(
		'Name'            => 'Plugin Name',
		'PluginURI'       => 'Plugin URI',
		'Version'         => 'Version',
		'Description'     => 'Description',
		'Author'          => 'Author',
		'AuthorURI'       => 'Author URI',
		'TextDomain'      => 'Text Domain',
		'DomainPath'      => 'Domain Path',
		'Network'         => 'Network',
		'RequiresWP'      => 'Requires at least',
		'RequiresPHP'     => 'Requires PHP',
		'UpdateURI'       => 'Update URI',
		'RequiresPlugins' => 'Requires Plugins',
	);

	/**
	 * Whether this install is a development site, once something has asked.
	 *
	 * @var bool|null
	 */
	private ?bool $is_development_site = null;

	/**
	 * Whether {@see run()} has been called.
	 *
	 * @var bool
	 */
	private bool $has_run = false;

	/**
	 * Whether the work {@see run()} schedules has started building modules.
	 *
	 * @var bool
	 */
	private bool $has_started = false;

	/**
	 * Whether the before-run action is firing.
	 *
	 * It is the one time {@see add_layer()} works after {@see run()}.
	 *
	 * @var bool
	 */
	private bool $in_before_run = false;

	/**
	 * Plugin identifier used to namespace settings, hooks, and debug constants.
	 *
	 * @var string
	 */
	private string $slug = '';

	/**
	 * Absolute path to the main plugin file used for lifecycle hook registration.
	 *
	 * @var string
	 */
	private string $entry_file = '';

	/**
	 * The absolute languages directory, once set_languages_path() named one.
	 */
	private ?string $languages_path = null;

	/**
	 * Repository that builds and holds this plugin's modules.
	 *
	 * @var ModulesRepository
	 */
	private ModulesRepository $modules;

	/**
	 * The layers added to this plugin, the plugin's own folder first.
	 *
	 * @var Layers
	 */
	private Layers $layers;

	/**
	 * The file {@see bootstrap()} was pointed at, or null until it is called.
	 *
	 * @var string|null
	 */
	private ?string $bootstrap_file = null;

	/**
	 * Header values already read from the entry file, by header name.
	 *
	 * @var array<string, string|null>
	 */
	private array $headers = array();

	/**
	 * Constructs the plugin and its module repository.
	 *
	 * Pass `__FILE__` from your entry file. The plugin reads its own directory and
	 * its headers from that path.
	 *
	 * The slug is your plugin's namespace, and every name a module registers
	 * carries it:
	 *
	 * - option names, hook names and script handles
	 * - AJAX action names, REST namespaces and admin page slugs
	 * - WP-CLI commands (`wp {slug} greet`) and the default table prefix
	 *
	 * {@see is_plugin_debug()} reads the `{SLUG}_DEBUG` constant.
	 *
	 * Without a slug, the plugin uses the name of the directory that holds the
	 * entry file: `plugins/acme-crm/plugin.php` gives `acme-crm`.
	 *
	 * Choose the slug once. Changing it renames everything registered under the
	 * old slug. That orphans stored options and the schedules that point at the
	 * old hook names.
	 *
	 * **Spell the slug `acme`, `acme-crm` or `acme-crm2`.** Any other slug throws.
	 *
	 * - Start with a lowercase letter.
	 * - Continue with lowercase letters and digits, with single dashes between them.
	 * - Use up to {@see MAX_SLUG_LENGTH} characters.
	 *
	 * Pass the slug as the second argument when the directory name does not fit.
	 *
	 * @rationale
	 * The constructor checks the slug because every registered name is composed from
	 * it. Each rule answers a destination that cannot take the alternative:
	 *
	 * - WordPress matches an ability name and a block namespace against `^[a-z0-9-]+$`.
	 * - An admin page slug has to survive a URL.
	 * - `wp {slug} greet` reads a leading dash as a flag.
	 * - A CSS class cannot begin with a digit.
	 * - Every composed name puts a separator after the slug, so a trailing dash
	 *   would register `acme--greet`.
	 *
	 * @param string      $entry The absolute path to your plugin's entry file.
	 * @param string|null $slug  The plugin slug; defaults to the entry file's directory name.
	 * @throws \InvalidArgumentException When the slug is not one a registered name can carry.
	 */
	public function __construct(
		string $entry,
		?string $slug = null
	) {
		$this->entry_file = $entry;
		$this->slug       = $slug ? $slug : \basename( \dirname( $entry ) );

		// One expression holds four rules: a letter first, then alphanumeric runs joined by single dashes.
		// A slug therefore cannot lead with a dash, end with a dash or double a dash.
		if ( ! \preg_match( '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $this->slug ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The plugin slug "%s" is not valid: it must start with a lowercase letter, then hold'
						. ' lowercase letters and digits, with single dashes between them. It came from %s,'
						. ' so pass the slug you want as the second argument to %s.',
					\esc_html( $this->slug ),
					null === $slug ? 'the directory "' . \esc_html( \basename( \dirname( $entry ) ) ) . '"' : 'the argument given',
					\esc_html( self::class )
				)
			);
		}

		if ( \strlen( $this->slug ) > self::MAX_SLUG_LENGTH ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The plugin slug "%s" is %d characters long, and the most allowed is %d.'
						. ' Pass a shorter slug as the second argument to %s.',
					\esc_html( $this->slug ),
					(int) \strlen( $this->slug ),
					(int) self::MAX_SLUG_LENGTH,
					\esc_html( self::class )
				)
			);
		}

		$this->modules = new ModulesRepository( $this );
		$this->layers  = new Layers( $this, $this->modules );
	}

	/**
	 * Configures a module before the plugin builds it.
	 *
	 * The callback runs after the module has the plugin and before `on_boot()`. It is
	 * the same callback as a `bootstrap.php` class entry's value.
	 *
	 * ```
	 * $plugin->configure( Cron::class, function ( Cron $cron ) {
	 *     $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
	 * } );
	 * ```
	 *
	 * **This does not declare the module.** List the module in `bootstrap.php` or
	 * pass it to {@see declare_multiple()}, or nothing builds it.
	 *
	 * Configuring a module that is already built throws, because the callback would
	 * never run.
	 *
	 * @template T of object
	 * @param class-string<T> $name         The class name to configure.
	 * @param callable(T $instance, self $plugin): void $configurator Callback receiving the module and plugin.
	 * @return $this Fluent interface for method chaining.
	 * @throws \LogicException When the module is already built.
	 */
	public function configure( string $name, callable $configurator ): self {
		$this->modules->configure( $name, $configurator );
		return $this;
	}

	/**
	 * Declares one module and sets when the plugin builds it.
	 *
	 * ```
	 * $plugin->declare( Path::class );                  // built as run() reaches it
	 * $plugin->declare( PostTypes::class, 'init' );     // built on init
	 * $plugin->declare( Dashboard::class, 'init:20' );  // ordered behind the default 10
	 * $plugin->declare( Update::class, 'admin_init|cli_init' );  // whichever fires first
	 * ```
	 *
	 * A {@see Contracts\Bootable} module must name a hook, or it throws. Its
	 * `on_boot()` runs when that hook fires.
	 *
	 * {@see get_loaded_hook()} is the earliest hook that has the whole plugin behind
	 * it. It fires on `plugins_loaded`, after every plugin's file has loaded. List a
	 * module under `'init'` when WordPress does not accept its work that early.
	 *
	 * Declare every module before {@see run()}. A declaration after it throws,
	 * because `run()` has already scheduled every module it knows.
	 *
	 * @param class-string $name     The module class to declare.
	 * @param string|null  $hook     The hook to build it on, optionally `hook:priority`, or several joined by `|`.
	 * @param int          $priority The priority, when a hook does not carry one.
	 * @return $this
	 * @throws \LogicException When the plugin has already run.
	 */
	public function declare( string $name, ?string $hook = null, int $priority = 10 ): self {
		$this->assert_not_run( $name );

		$this->modules->declare_module( $name, $hook, $priority );

		return $this;
	}

	/**
	 * Declares everything a `bootstrap.php` returns.
	 *
	 * {@see bootstrap()} calls it with the entries it read. Your entry file can call
	 * it directly to keep declarations in one file.
	 *
	 * **List a `Bootable` module under the hook that should run its `on_boot()`.** The
	 * hook key groups the modules that share it:
	 *
	 * ```
	 * return array(
	 *     // Built with the plugin. Nothing happens until something asks.
	 *     Path::class,
	 *     Views::class,
	 *     Options::class => static function ( Options $options ): void {
	 *         $options->add_autoloaded_groups( array( 'reports' ) );
	 *     },
	 *
	 *     // These act. The key is when.
	 *     'acme-plugin_loaded' => array(
	 *         Log::class,          // binds its hook before anything can log through it
	 *         AdminPages::class,
	 *     ),
	 *
	 *     'init' => array(
	 *         PostTypes::class,
	 *         Assets::class,
	 *     ),
	 *
	 *     // Behind Assets at 10: an inline script attached to a handle Assets
	 *     // registers has to come after the handle exists.
	 *     'init:20' => array(
	 *         Dashboard::class,
	 *     ),
	 * );
	 * ```
	 *
	 * An entry has one of four shapes, and its key says which. A hook key names
	 * one hook or several joined with `|`, and `:20` after a hook sets its priority:
	 *
	 * | Written | Means |
	 * |---|---|
	 * | `Path::class,` | Declared, built as `run()` reaches it. |
	 * | `Options::class => $callable` | The same, with a configurator run before it boots. |
	 * | `'init' => array( … )` | Everything in the list is built on `init`. |
	 * | `'admin_init\|cli_init' => array( … )` | Built on whichever of the hooks fires first. |
	 *
	 * A hook key takes the same two class shapes: `'init' => array( Assets::class => $callable )`
	 * builds `Assets` on `init` with a configurator.
	 *
	 * @param array<array-key, mixed> $entries The entries `bootstrap.php` would hold.
	 * @param string|null             $hook    The hook this list is listed under, when it is a group.
	 * @return $this
	 * @throws ModuleException When an entry names no class, or has a shape this method does not accept.
	 * @throws \LogicException When the plugin has already run.
	 */
	public function declare_multiple( array $entries = array(), ?string $hook = null ): self {
		// Check before the loop, so a list declared too late configures nothing either.
		$this->assert_not_run( 'declare_multiple()' );

		foreach ( ModulesRepository::parse_entries( $entries, $hook ) as [ $name, $entry_hook, $configurator ] ) {
			if ( null !== $configurator ) {
				$this->configure( $name, $configurator );
			}

			$this->declare( $name, $entry_hook );
		}

		return $this;
	}

	/**
	 * Declares every module that a `bootstrap.php` lists.
	 *
	 * `wp zt add` registers each module it copies in this file, so the module works
	 * as soon as it arrives:
	 *
	 * ```
	 * // bootstrap.php
	 * return array(
	 *     Path::class,
	 *     Options::class => static function ( Options $options ): void {
	 *         $options->add_autoloaded_groups( array( 'reports' ) );
	 *     },
	 *
	 *     'init' => array(
	 *         Cron::class,
	 *     ),
	 * );
	 * ```
	 *
	 * {@see declare_multiple()} describes every entry shape.
	 *
	 * A missing file is not an error: the method returns the plugin unchanged. You
	 * can call it unconditionally and declare everything in the entry file instead,
	 * or mix both approaches.
	 *
	 * @param string|null $file Absolute path to the bootstrap file; defaults to `bootstrap.php` beside the entry file.
	 * @return $this
	 * @throws ModuleException When the file does not return an array, or an entry is malformed.
	 */
	public function bootstrap( ?string $file = null ): self {
		$file ??= \dirname( $this->entry_file ) . '/bootstrap.php';

		// Record the file before the existence check. This is the file the plugin reads declarations from,
		// whether or not it exists yet, and `wp zt add` asks for it when it needs a file to append to.
		$this->bootstrap_file = $file;

		// A missing file is not an error: a plugin may configure everything in its entry file.
		if ( ! \is_file( $file ) ) {
			return $this;
		}

		$declared = require $file;

		if ( ! \is_array( $declared ) ) {
			throw new ModuleException( 'Bootstrap file must return an array: ' . \esc_html( $file ) );
		}

		$this->declare_multiple( $declared );

		return $this;
	}

	/**
	 * Adds a layer: a folder that adds to, replaces or removes parts of the plugin.
	 *
	 * A layer's folder mirrors the plugin's own layout. Its `bootstrap.php` declares
	 * more modules, with the same entry shapes as the plugin's own file. A folder
	 * inside the plugin can be a layer, and an add-on adds one from its own folder.
	 *
	 * ```
	 * $plugin = ( new Plugin( __FILE__ ) )
	 *     ->add_layer(
	 *         'extras',
	 *         __DIR__ . '/extras',
	 *         static fn (): array => array(
	 *             'modules' => array(
	 *                 'override' => array( CssCompiler::class => CustomCssCompiler::class ),
	 *                 'remove'   => array( WelcomeNotices::class ),
	 *             ),
	 *         )
	 *     )
	 *     ->bootstrap();
	 *
	 * $plugin->run();
	 * ```
	 *
	 * The config closure returns what the layer replaces or removes:
	 *
	 * - `modules.override` maps a declared class to a class the layer declares under
	 *   the same hook key. Asking for the first class returns the second, which must
	 *   extend it. Only the second class's configurator runs.
	 * - `modules.remove` lists declared classes the layer drops, so nothing builds them.
	 * - `paths.override` lists plugin-relative paths the layer has its own file for.
	 * - `paths.remove` lists plugin-relative paths the layer hides.
	 *
	 * [`Layer`](kernel/layer.md) has the rules for each list.
	 *
	 * **Call it in the entry file before {@see run()}, or on {@see get_before_run_hook()}.**
	 * Another plugin adds its layer from that action. A call anywhere else throws.
	 *
	 * [`Layers`](kernel/layers.md) gives the order the layers apply in. It also
	 * says what happens to a layer, or a part of one, that cannot apply.
	 *
	 * @param string        $name     The layer's name: lowercase letters and digits, starting with a letter, with single dashes. `base` is the plugin's own folder.
	 * @param string        $dir      The layer's folder, absolute.
	 * @param \Closure|null $config   A closure returning the layer's config.
	 * @param string|null   $requires The oldest version of this plugin the layer works with. Older, and an add-on is skipped with an admin notice. A layer inside the plugin throws.
	 * @param int           $priority The layer's place among the others. Lower comes first.
	 * @return $this
	 * @throws \LogicException When called after the plugin started, or after run() outside the before-run action. Another plugin's late call skips its layer instead, outside plugin debug mode.
	 * @throws \InvalidArgumentException When the name is not valid or is `base`, or the folder is not an absolute path.
	 */
	public function add_layer( string $name, string $dir, ?\Closure $config = null, ?string $requires = null, int $priority = 10 ): self {
		if ( $this->has_started || ( $this->has_run && ! $this->in_before_run ) ) {
			$message = \sprintf(
				'%1$s: the layer `%2$s` was added too late. Add a layer in the entry file before run(), or from the `%3$s` action.',
				$this->slug,
				$name,
				$this->get_before_run_hook()
			);

			// Another plugin's late call skips its layer outside debug, as its other mistakes do.
			if ( ! $this->is_plugin_debug() && ! \str_starts_with( \wp_normalize_path( $dir ) . '/', \wp_normalize_path( \dirname( $this->entry_file ) ) . '/' ) ) {
				$this->layers->refuse_addition( $name, $dir, $message );

				return $this;
			}

			throw new \LogicException( \esc_html( $message ) );
		}

		try {
			$this->layers->add( $name, $dir, $config, $requires, $priority );
		} catch ( \InvalidArgumentException $exception ) {
			// Only another plugin adds a layer from the before-run action. Outside debug,
			// its mistake skips its layer rather than taking the site down.
			if ( ! $this->in_before_run || $this->is_plugin_debug() ) {
				throw $exception;
			}

			$this->layers->refuse_addition( $name, $dir, $exception->getMessage() );
		}

		return $this;
	}

	/**
	 * Returns whether a layer is applied.
	 *
	 * The plugin's own folder is the layer `base`, so `has_layer( 'base' )` is always
	 * true. Inside a layer's config closure, it is true for every layer about to be applied.
	 *
	 * @param string $name The layer's name.
	 * @return bool
	 */
	public function has_layer( string $name ): bool {
		return $this->layers->has( $name );
	}

	/**
	 * Returns the plugin's layers, to find files across them.
	 *
	 * `get_applied()` lists the layers that apply, and `get_skipped()` the ones
	 * that do not, with the reason. A layer whose folder does not exist is in
	 * neither list, as it was not deployed with the plugin.
	 *
	 * @return Layers
	 */
	public function get_layers(): Layers {
		return $this->layers;
	}

	/**
	 * Tells WordPress where this plugin keeps its own translations.
	 *
	 * Call it only for a plugin that ships its own `languages/` directory. WordPress
	 * already looks in `wp-content/languages/plugins`, where translations of a
	 * wordpress.org plugin are installed.
	 *
	 * The files load under get_text_domain(): the `Text Domain:` header of the entry
	 * file, else the plugin slug. `wp zt init` writes the same domain into every
	 * copied file, so the strings and the `.mo` files use one domain.
	 *
	 * ```
	 * // acme-plugin.php, inside the accessor that builds the plugin.
	 * $plugin = ( new Plugin( __FILE__ ) )
	 *     ->set_languages_path( 'languages' )
	 *     ->bootstrap();
	 * $plugin->run();
	 * ```
	 *
	 * The method registers a path and loads nothing, so calling it as the plugin file
	 * loads is early enough. WordPress warns about using a translation before
	 * `init`, not about registering where translations live.
	 *
	 * @param string $path Plugin-relative directory holding the `.mo` files.
	 * @return $this
	 */
	public function set_languages_path( string $path ): self {
		$this->languages_path = Str::join_path( \dirname( $this->entry_file ), $path );

		\load_plugin_textdomain(
			$this->get_text_domain(),
			false,
			// load_plugin_textdomain() resolves this path against WP_PLUGIN_DIR,
			// so it needs the plugin's directory name in front, not an absolute path.
			Str::join_path( \basename( \dirname( $this->entry_file ) ), $path )
		);

		return $this;
	}

	/**
	 * Returns a module the plugin declared.
	 *
	 * Use `get()` from an entry file, a template or anywhere else that holds the
	 * plugin. Inside a module, `$this->with( X::class )` is shorter. Asking for a
	 * module that is not declared throws.
	 *
	 * @template T of object
	 * @param class-string<T> $name The class name to get.
	 * @return T The shared instance.
	 * @throws ModuleException If the class was never declared, has not reached the hook it is listed under, or the plugin has not started.
	 * @throws ModuleNotFoundException If the class does not exist or does not extend Module.
	 * @throws CircularDependencyException If the dependency graph re-enters itself.
	 */
	public function get( string $name ): object {
		// Between run() and the start it schedules, a module built on request would skip its hook.
		if ( $this->has_run && ! $this->has_started ) {
			throw ModuleException::not_started_yet( \esc_html( $name ), \esc_html( $this->get_loaded_hook() ) );
		}

		return $this->modules->get( $name );
	}

	/**
	 * Builds a fresh, unshared instance of a module class.
	 *
	 * Every call returns a new instance, unlike get(). The configurator runs before
	 * boot(). For example, it builds a second instance of a module, such as a
	 * dedicated Options group:
	 *
	 * ```
	 * $api_options = $plugin->make( Options::class, function ( Options $o ) {
	 *     $o->set_group_name( 'api' );
	 * } );
	 * ```
	 *
	 * @template T of object
	 * @param class-string<T> $name The class name to construct.
	 * @param callable(T $instance, self $plugin): void|null $configurator Optional callback run before boot.
	 * @return T A new instance.
	 * @throws ModuleNotFoundException If the class does not exist or does not extend Module.
	 * @throws CircularDependencyException If the dependency graph re-enters itself.
	 */
	public function make( string $name, ?callable $configurator = null ): object {
		return $this->modules->make( $name, $configurator );
	}

	/**
	 * Gives an object the plugin, so it can reach modules through `with()`.
	 *
	 * It serves an object that the plugin did not build, for example a CLI command
	 * or an AJAX action. The object must implement
	 * {@see PluginAware}, which the {@see \Zestry\WPToolkit\Kernel\Traits\WithPlugin}
	 * trait does.
	 *
	 * @template T of PluginAware
	 * @param T $instance The object to wire.
	 * @return T The same instance, now holding the plugin.
	 */
	public function wire( PluginAware $instance ): PluginAware {
		return $this->modules->wire( $instance );
	}

	/**
	 * Returns the plugin slug, which namespaces every module's registered names.
	 *
	 * @return string The plugin slug.
	 */
	public function get_slug(): string {
		return $this->slug;
	}

	/**
	 * Returns a local name, namespaced to this plugin.
	 *
	 * Every global name that the plugin registers comes through this method. Each
	 * name in a namespace that all plugins share gets the same prefix.
	 *
	 * The method joins the two halves with `_` by default, and a slug never holds
	 * `_`. The slug `acme` and the name `import-finished` give
	 * `acme_import-finished`, so a plugin and its add-on cannot build the same name.
	 *
	 * ```
	 * do_action( $plugin->get_namespaced_name( 'import-finished' ), $count );
	 * ```
	 *
	 * Both halves appear in the result as you spelled them. A REST namespace joins
	 * with `/` and a WP-CLI command with a space, so pass that as `$glue`.
	 *
	 * @param string $name The local name, without the plugin prefix.
	 * @param string $glue What to join the two halves with.
	 * @return string The namespaced name.
	 */
	public function get_namespaced_name( string $name, string $glue = '_' ): string {
		// Rewrite nothing. You spell the same name elsewhere, such as in a filename, a `fetch()` call
		// or a `wp_next_scheduled()` lookup, and a respelled name would disagree with those.
		return $this->slug . $glue . $name;
	}

	/**
	 * Runs a callback only while no other request runs it under the same name.
	 *
	 * When two requests arrive together, one runs the
	 * callback. The other gets `false` at once and runs nothing.
	 *
	 * ```
	 * $ran = $plugin->with_lock(
	 *     'rebuild-index',
	 *     function ( Lock $lock ): void {
	 *         $this->rebuild();
	 *     },
	 *     5 * MINUTE_IN_SECONDS
	 * );
	 * ```
	 *
	 * The method releases the lock when the callback returns or throws, and the
	 * exception still reaches you.
	 *
	 * `$ttl` is how long other requests trust a lock that is never released, for
	 * example when the request was killed. Choose a time longer than the work takes,
	 * or call {@see Lock::renew()} between steps.
	 *
	 * A lock does not record that the work was done. A callback that must run once
	 * ever checks inside whether it is still needed.
	 *
	 * Check against the database, not against a value read before the lock was
	 * taken. `Options::reload()` reads an option group again.
	 *
	 * The lock is the option `{slug}_lock_{name}`, and an option name holds at
	 * most 191 characters. A longer name throws.
	 *
	 * @param string   $name     A name for the work, unique within this plugin.
	 * @param callable $callback Called with the {@see Lock}.
	 * @param int      $ttl      Seconds the lock is trusted without being renewed.
	 * @return bool Whether the callback ran.
	 * @throws \InvalidArgumentException When the lock's option name is longer than 191 characters.
	 */
	public function with_lock( string $name, callable $callback, int $ttl = 5 * MINUTE_IN_SECONDS ): bool {
		$lock = new Lock( $this->get_namespaced_name( 'lock_' . $name, '_' ), $ttl );

		if ( ! $lock->acquire() ) {
			return false;
		}

		try {
			$callback( $lock );
		} finally {
			$lock->release();
		}

		return true;
	}

	/**
	 * Returns the file this plugin reads its module declarations from.
	 *
	 * It is the path `bootstrap()` read: `bootstrap.php` beside your entry file,
	 * unless you passed another. It is null until `bootstrap()` is called. It is
	 * also null for a plugin that declares its modules in the entry file.
	 *
	 * @rationale
	 * Nothing on disk records which file the plugin used. `wp zt doctor` and
	 * `wp zt make module` call this method, so they need not guess.
	 *
	 * @return string|null The path, or null when `bootstrap()` has not run.
	 */
	public function get_bootstrap_file(): ?string {
		return $this->bootstrap_file;
	}

	/**
	 * Returns the plugin's entry file, as passed to the constructor.
	 *
	 * @return string
	 */
	public function get_entry_file(): string {
		return $this->entry_file;
	}

	/**
	 * Returns the plugin's text domain: the `Text Domain:` header, else the slug.
	 *
	 * @return string The text domain.
	 */
	public function get_text_domain(): string {
		return $this->get_header( 'Text Domain' ) ?? $this->slug;
	}

	/**
	 * Returns the absolute languages directory that set_languages_path() registered.
	 *
	 * @return string|null The directory, or null when the plugin never set one.
	 *                     WordPress then looks in `wp-content/languages/plugins`.
	 */
	public function get_languages_path(): ?string {
		return $this->languages_path;
	}

	/**
	 * Returns one header of the plugin, read from the entry file's docblock.
	 *
	 * Name a standard header as the file writes it, or by its `get_plugin_data()` key.
	 * `Plugin Name` and `Name` are the same header, and so are `Text Domain` and
	 * `TextDomain`. Name any other header as the file writes it.
	 *
	 * The first call reads the standard headers and the headers that your plugin
	 * registers through the `extra_plugin_headers` filter. The plugin remembers each
	 * value for the rest of the request. A header outside both is read on its own
	 * the first time you ask for it.
	 *
	 * @param string $header The header as the entry file writes it, e.g. 'Text Domain', or its `get_plugin_data()` key, e.g. 'TextDomain'.
	 * @return string|null The header's value, or null if absent or blank.
	 *
	 * @rationale
	 * `Assets` asks for the text domain and the version many times per request, and
	 * each uncached read would call `get_file_data()`.
	 *
	 * During an upgrade the remembered value is the right one. It describes the code
	 * in memory, which `UpdateHandler` compares. The file on disk is already the
	 * next release.
	 */
	public function get_header( string $header ): ?string {
		$header = self::HEADERS[ $header ] ?? $header;

		if ( ! \array_key_exists( $header, $this->headers ) ) {
			$names = \array_unique( array() === $this->headers ? \array_merge( \array_values( self::HEADERS ), array( $header ) ) : array( $header ) );

			// Add with `+=` and do not assign: the filtered headers come back on every read,
			// and a header already remembered keeps the value it was read with.
			foreach ( \get_file_data( $this->entry_file, \array_combine( $names, $names ), 'plugin' ) as $name => $value ) {
				$this->headers += array( $name => '' === $value ? null : $value );
			}
		}

		return $this->headers[ $header ];
	}

	/**
	 * Returns the plugin's declared version, the same as `get_header( 'Version' )`.
	 *
	 * @return string|null The plugin's `Version:` header value, or null if absent.
	 */
	public function get_version(): ?string {
		return $this->get_header( 'Version' );
	}

	/**
	 * Returns whether WordPress debug mode is enabled.
	 *
	 * The method reads the constant on every call, so a late `define( 'WP_DEBUG' )`
	 * counts.
	 *
	 * @return bool True if the WP_DEBUG constant is defined and set to true.
	 */
	public function is_wp_debug(): bool {
		return \defined( 'WP_DEBUG' ) && WP_DEBUG === true;
	}

	/**
	 * Returns whether WP-CLI is active.
	 *
	 * @return bool True if the WP_CLI constant is defined and set to true.
	 */
	public function is_wp_cli(): bool {
		return \defined( 'WP_CLI' ) && WP_CLI === true;
	}

	/**
	 * Returns whether plugin debug mode is enabled.
	 *
	 * The plugin's own constant `{SLUG}_DEBUG` decides when it is defined. The
	 * constant for a plugin slugged `acme-plugin` is `ACME_PLUGIN_DEBUG`.
	 *
	 * - Debug mode is on only when the constant is exactly `true`.
	 * - Without the constant, debug mode is on for a development site (see
	 *   {@see is_development_site()}) and off everywhere else.
	 * - Define the constant as `false` to turn debug mode off on a development
	 *   site.
	 *
	 * The method reads the constant on every call, so a late `define()` counts.
	 *
	 * @return bool
	 */
	public function is_plugin_debug(): bool {
		$constant_name = self::get_debug_constant( $this->get_slug() );

		if ( \defined( $constant_name ) ) {
			return \constant( $constant_name ) === true;
		}

		return $this->is_development_site();
	}

	/**
	 * Returns whether this install belongs only to its developer.
	 *
	 * It is true when `wp_get_environment_type()` is `local` or `development`.
	 * wp-env and Local set those values. `WP_ENVIRONMENT_TYPE` sets them
	 * anywhere else.
	 *
	 * The method does not look at the site's address. Where `WP_HOME` is built from
	 * the request, the visitor would choose the answer.
	 *
	 * The method works the answer out once per request.
	 *
	 * @return bool
	 */
	public function is_development_site(): bool {
		$this->is_development_site ??= \in_array( \wp_get_environment_type(), array( 'local', 'development' ), true );

		return $this->is_development_site;
	}

	/**
	 * Starts the plugin on `plugins_loaded`, or at once when that has already fired.
	 *
	 * Call it from your entry file, as the file loads, after you declare the
	 * modules. It waits for `plugins_loaded` at priority 0, so every other plugin
	 * has loaded when your modules are built. It then does this, in order:
	 *
	 * 1. fires {@see get_before_run_hook()}, with this plugin;
	 * 2. builds every declared module that no hook key holds back;
	 * 3. fires {@see get_loaded_hook()}.
	 *
	 * **It does the work at once in two cases:**
	 *
	 * - `plugins_loaded` has already fired.
	 * - WordPress is including the file to activate it (`WP_SANDBOX_SCRAPING`).
	 *
	 * An {@see \Zestry\WPToolkit\Kernel\Abstracts\ActivationHandler} then registers
	 * its callback before `activate_{plugin}` fires.
	 *
	 * Do not hook `run()` to `plugins_loaded` yourself. On the activation request
	 * that hook has passed, and `activate()` never runs.
	 *
	 * Until the plugin starts, {@see get()} throws. Ask for a module from
	 * {@see get_loaded_hook()} or later.
	 *
	 * **Modules boot in the order they are listed.**
	 *
	 * - A module that throws stops the modules after it.
	 * - The plugin wraps nothing. The toolkit's own failures are
	 *   {@see \Zestry\WPToolkit\Kernel\Exceptions\ModuleException}s, and whatever your
	 *   `on_boot()` throws arrives as it was.
	 * - A second call to `run()` throws.
	 *
	 * @return $this
	 * @throws ModuleException When a declared class cannot be built, or a discovery module cannot read its root.
	 * @throws \LogicException When the plugin has already been run.
	 * @throws \Throwable Whatever a module's own `on_boot()` raises, unchanged.
	 */
	public function run(): self {
		if ( $this->has_run ) {
			throw new \LogicException(
				\sprintf(
					'%s: run() was called a second time. Run the plugin once, from its entry file, and reach it afterwards through the function that keeps it.',
					\esc_html( $this->slug )
				)
			);
		}

		$this->has_run = true;

		// WordPress includes a plugin it activates after plugins_loaded, or defines WP_SANDBOX_SCRAPING first
		// when activation comes earlier. Starting at once in both cases registers the activation callback in time.
		if ( \did_action( 'plugins_loaded' ) || \defined( 'WP_SANDBOX_SCRAPING' ) ) {
			$this->start();
		} else {
			\add_action( 'plugins_loaded', $this->start( ... ), 0 );
		}

		return $this;
	}

	/**
	 * Returns the action that this plugin fires once every module is built.
	 *
	 * The action is `{slug}_loaded`, such as `acme-plugin_loaded` for a plugin
	 * slugged `acme-plugin`. It passes this plugin and fires once every declared
	 * module is built, so a listener can reach any of them:
	 *
	 * ```
	 * add_action( 'acme-plugin_loaded', function ( $plugin ) {
	 *     $plugin->get( Options::class )->get( 'api_key' );
	 * } );
	 * ```
	 *
	 * **A module can be listed under this hook, as a hook key.** The plugin builds it
	 * when the hook fires and not in declaration order. That is how a module says
	 * "after everything else this plugin has":
	 *
	 * ```
	 * // bootstrap.php
	 * 'acme-plugin_loaded' => array(
	 *     Reports::class,
	 * ),
	 * ```
	 *
	 * The hook fires on `plugins_loaded`, before `init`. On the request that
	 * activates the plugin, and when `plugins_loaded` has passed, it fires inside
	 * {@see run()}. List a module whose work WordPress does not accept that early
	 * under `'init'`.
	 *
	 * {@see get_namespaced_name()} builds the name, like every other hook the
	 * plugin fires. The slug keeps its dashes.
	 *
	 * @return string The action name.
	 */
	public function get_loaded_hook(): string {
		return $this->get_namespaced_name( 'loaded' );
	}

	/**
	 * Returns the action that this plugin fires when it starts, before any module is built.
	 *
	 * The action is `{slug}_before_run`, such as `acme-plugin_before_run`, and it
	 * passes this plugin.
	 *
	 * It fires on `plugins_loaded`, after the files of every active plugin have
	 * loaded. A plugin activated on this request loads later, so its listener first
	 * runs on the next request. On the request that activates this plugin, and when
	 * `plugins_loaded` has passed, it fires inside {@see run()}.
	 *
	 * Modules are not built yet, so {@see get()} throws inside a listener.
	 *
	 * @return string The action name.
	 */
	public function get_before_run_hook(): string {
		return $this->get_namespaced_name( 'before_run' );
	}

	/**
	 * Builds the modules and announces the plugin: the work {@see run()} schedules.
	 *
	 * @return void
	 */
	private function start(): void {
		// Fired before the modules can be reached, so get() inside a listener throws like any early call.
		// It is the one time add_layer() works after run().
		$this->in_before_run = true;

		try {
			\do_action( $this->get_before_run_hook(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed with the plugin slug at runtime.
		} finally {
			$this->in_before_run = false;
		}

		$this->layers->apply();

		$this->has_started = true;
		$this->modules->run();

		// Expose the plugin before the announcement, so a listener that resolves it from the devtool registry finds it.
		$this->expose_to_devtool();

		/*
		 * Fire this last, after every module is built. Anything that should run once everything is up
		 * listens to this hook, whether it belongs to this plugin or to another plugin.
		 */
		\do_action( $this->get_loaded_hook(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed with the plugin slug at runtime.
	}

	/**
	 * Makes this plugin reachable by `wp zt` and by nothing else.
	 *
	 * The devtool commands read a plugin from `zestry.json`, `bootstrap.php` and
	 * what is on disk. Those files say what the plugin is declared to be.
	 *
	 * They do not say what it became, such as a slug that the entry file passed.
	 * Only the instance that WordPress built knows that. This method publishes that
	 * instance and does not rebuild it.
	 *
	 * The `ZESTRY_DEVTOOL` constant guards it. The package's autoload shim defines it
	 * only for a `wp` run from inside a plugin that requires the package. Nothing here
	 * runs on a page load.
	 *
	 * @rationale
	 * The registry is a plain global. A static on this class would exist once per
	 * copy, because every plugin owns its own rewritten `Plugin`.
	 *
	 * A devtool would find whichever namespace it was compiled against. The key is
	 * the plugin's directory, which `ConsumerPlugin` also resolves from the working
	 * directory.
	 *
	 * @return void
	 */
	private function expose_to_devtool(): void {
		if ( ! \defined( 'ZESTRY_DEVTOOL' ) ) {
			return;
		}

		if ( ! isset( $GLOBALS['zestry_runtime_plugins'] ) || ! \is_array( $GLOBALS['zestry_runtime_plugins'] ) ) {
			$GLOBALS['zestry_runtime_plugins'] = array();
		}

		$GLOBALS['zestry_runtime_plugins'][ \dirname( $this->entry_file ) ] = $this;
	}

	/**
	 * Refuses a declaration that comes after {@see run()}.
	 *
	 * `run()` schedules each module once, so a later declaration would never boot.
	 * A later `get()` would also build it at once, ahead of its hook.
	 *
	 * @param string $declared What was declared: a class name, or the method called.
	 * @return void
	 * @throws \LogicException When the plugin has already run.
	 */
	private function assert_not_run( string $declared ): void {
		if ( ! $this->has_run ) {
			return;
		}

		throw new \LogicException(
			\sprintf(
				'%1$s: %2$s was declared after run(). Declare every module before the entry file calls run(), in bootstrap.php or with declare().',
				\esc_html( $this->slug ),
				\esc_html( $declared )
			)
		);
	}

	/**
	 * Returns the name of a plugin's own debug constant.
	 *
	 * The name is `{SLUG}_DEBUG`, upper-cased with dashes turned into underscores. A
	 * plugin slugged `acme-crm` reads `ACME_CRM_DEBUG`. {@see is_plugin_debug()} asks
	 * whether the constant is set.
	 *
	 * The method is static and takes the slug. Tooling can name the constant for a
	 * plugin that is not running. `wp zt debug` writes this name into
	 * `wp-config.php`.
	 *
	 * @param string $slug The plugin slug.
	 * @return string
	 */
	public static function get_debug_constant( string $slug ): string {
		return \str_replace( '-', '_', \strtoupper( $slug ) ) . '_DEBUG';
	}

	/**
	 * Returns the name of the constant that switches a plugin's layers off by name.
	 *
	 * The name is `{SLUG}_SKIP_LAYERS`, upper-cased with dashes turned into
	 * underscores. Its value is a comma-separated list of layer names:
	 * `define( 'ACME_CRM_SKIP_LAYERS', 'extras' );`.
	 *
	 * @param string $slug The plugin slug.
	 * @return string
	 */
	public static function get_skip_layers_constant( string $slug ): string {
		return \str_replace( '-', '_', \strtoupper( $slug ) ) . '_SKIP_LAYERS';
	}

	/**
	 * Returns the name of the action a plugin fires once it has run.
	 *
	 * It gives the same answer as {@see get_loaded_hook()}, for a plugin that is not
	 * running. The method is static and takes the slug, so tooling can name the hook.
	 * The generated test case heads its acting modules with it.
	 *
	 * @param string $slug The plugin slug.
	 * @return string
	 */
	public static function get_loaded_hook_of( string $slug ): string {
		// The rule of get_namespaced_name(): the slug as written, `_`, then the name.
		return $slug . '_loaded';
	}
}
