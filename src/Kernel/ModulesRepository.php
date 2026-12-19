<?php

/**
 * Core API: ModulesRepository resolution engine
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Exceptions\CircularDependencyException;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleNotFoundException;

/**
 * Builds and holds the modules a `bootstrap.php` declares.
 *
 * The plugin declares every module it has, and the repository builds nothing
 * else. Three methods do the work:
 *
 * - `declare_module()` stores a class name and its configuration, from
 *   `bootstrap.php`.
 * - `run()` builds each declared class in order and boots it as it goes.
 * - `get()` returns a built instance and builds it first when nothing has built
 *   it yet. It refuses a class that nobody declared.
 *
 * A module that another module's boot reaches is built at that moment. The
 * declaration order does not have to be right.
 *
 * The order does decide when `on_boot()` runs relative to its neighbours. When
 * that matters, the hook a module is listed under decides it.
 */
class ModulesRepository {

	/**
	 * Plugin supplied to every module.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Module instances indexed by fully qualified class name.
	 *
	 * @var array<class-string, Module>
	 */
	private array $built = array();

	/**
	 * Every class name `bootstrap.php` declared, in the order it declared them.
	 *
	 * @var array<class-string, true>
	 */
	private array $declared = array();

	/**
	 * Configuration callbacks indexed by the module class they configure.
	 *
	 * @var array<class-string, callable(Module $instance, Plugin $plugin): void>
	 */
	private array $configurators = array();

	/**
	 * Class names currently being built, used to detect circular dependencies.
	 *
	 * @var array<class-string, true>
	 */
	private array $building = array();

	/**
	 * Boot hooks the bootstrap entries named, keyed by class.
	 *
	 * Each entry lists the hooks the module can be built on, with their priorities.
	 * An empty list means the entry named no hook.
	 *
	 * @var array<class-string, list<array{0: string, 1: int}>>
	 */
	private array $boot_hooks = array();

	/**
	 * Modules waiting for their hook, and the hooks each is waiting for.
	 *
	 * {@see get()} reads it. Asking for such a module too early throws an exception
	 * that names the hooks. The module is not built ahead of time.
	 *
	 * @var array<class-string, string>
	 */
	private array $deferred = array();

	/**
	 * Module classes a layer redirects, each to the class replacing it.
	 *
	 * @var array<class-string, class-string>
	 */
	private array $redirects = array();

	/**
	 * Redirected classes whose chain has been checked, so the check runs once.
	 *
	 * @var array<class-string, true>
	 */
	private array $checked_redirects = array();

	/**
	 * Constructs the repository for a single plugin.
	 *
	 * @param Plugin $plugin The plugin this repository builds modules for.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Declares a module, so the plugin may build it.
	 *
	 * {@see get()} refuses a class that was not declared here. A second declaration
	 * of the same class adds nothing, except that a hook it names replaces the
	 * earlier hook.
	 *
	 * `$hook` is the hook the plugin builds the module on. It may carry a priority,
	 * as in `init:20`. When `$hook` is null, the plugin builds the module as
	 * {@see run()} reaches it.
	 *
	 * `$hook` may name several hooks joined by `|`, as in `admin_init|cli_init`. The
	 * plugin builds the module on whichever of them fires first.
	 *
	 * @param class-string $name     Module class name.
	 * @param string|null  $hook     The hook to build it on, optionally `hook:priority`, or several joined by `|`.
	 * @param int          $priority The priority, when a hook does not carry one.
	 * @return $this
	 */
	public function declare_module( string $name, ?string $hook = null, int $priority = 10 ): self {
		$this->declared[ $name ] ??= true;

		if ( null !== $hook ) {
			$this->set_boot_hook( $name, $hook, $priority );
		}

		return $this;
	}

	/**
	 * Stores a callback to run when a module is built.
	 *
	 * The callback runs after the module is constructed and before `on_boot()`, so
	 * it can set what boot depends on. A module that is already built would never
	 * run it, so configuring one throws.
	 *
	 * @template T of object
	 * @param class-string<T> $name         The class name to configure.
	 * @param callable(T $instance, Plugin $plugin): void $configurator Callback receiving the instance and plugin.
	 * @return void
	 * @throws \LogicException When the module is already built.
	 */
	public function configure( string $name, callable $configurator ): void {
		if ( isset( $this->built[ $name ] ) ) {
			throw new \LogicException(
				\sprintf(
					'%s is already built, so a configurator given now would never run. Configure it before anything asks for it, in bootstrap.php or before run().',
					\esc_html( $name )
				)
			);
		}

		$this->configurators[ $name ] = $configurator;
	}

	/**
	 * Sets the hook that a declared module boots on.
	 *
	 * {@see declare_module()} calls it for an entry listed under a hook key. The
	 * hook takes the same forms as there: `init`, `init:20` or `admin_init|cli_init`.
	 *
	 * @param class-string $name     Module class name.
	 * @param string|null  $hook     The hook to boot on, or null to build it as run() reaches it.
	 * @param int|null     $priority The priority when a hook does not carry one, or null for WordPress's default.
	 * @return $this
	 */
	public function set_boot_hook( string $name, ?string $hook, ?int $priority = null ): self {
		$this->boot_hooks[ $name ] = array();

		if ( null === $hook ) {
			return $this;
		}

		foreach ( \explode( '|', $hook ) as $alternative ) {
			$this->boot_hooks[ $name ][] = self::parse_hook( \trim( $alternative ), $priority ?? 10 );
		}

		return $this;
	}

	/**
	 * Returns a declared module, and builds it on the first request.
	 *
	 * @template T of object
	 * @param class-string<T> $name The class name to resolve.
	 * @return T The shared instance.
	 * @throws ModuleException If the class was never declared, or has not booted yet.
	 * @throws ModuleNotFoundException If the class does not exist or does not extend Module.
	 * @throws CircularDependencyException If the dependency graph re-enters itself.
	 */
	public function get( string $name ): object {
		$name = $this->resolve_redirect( $name );

		if ( isset( $this->built[ $name ] ) ) {
			return $this->built[ $name ];
		}

		// Check the class before the declaration. A name that can never be a module then gets
		// its own exception, not a "not declared" message that sends you to add the name to `bootstrap.php`.
		$this->validate_module_class( $name );

		if ( ! isset( $this->declared[ $name ] ) ) {
			// esc_html( null ) is '', which would leave the message naming no file.
			$file = $this->plugin->get_bootstrap_file();

			throw ModuleException::not_declared( \esc_html( $name ), null === $file ? null : \esc_html( $file ) );
		}

		/*
		 * The module waits for a hook that has not fired. Building it now would boot it before that hook, so throw and name the hook.
		 * `run()` clears the entry as the hook fires, and a module reached during its own boot is already built above.
		 */
		if ( isset( $this->deferred[ $name ] ) ) {
			throw ModuleException::not_booted_yet( \esc_html( $name ), \esc_html( $this->deferred[ $name ] ) );
		}

		return $this->build( $name, null, true );
	}

	/**
	 * Builds a fresh, uncached instance of a module class.
	 *
	 * Unlike {@see get()}, it never shares the instance: every call returns a new
	 * one. For example, it builds a second instance of a module, such as a dedicated
	 * Options group.
	 *
	 * - The configurator runs after construction and before boot().
	 * - It accepts any module class, declared or not. {@see get()} guards the
	 *   shared instance that every other caller sees, and this instance belongs to
	 *   the caller alone.
	 *
	 * @template T of object
	 * @param class-string<T> $name The class name to construct.
	 * @param callable(T $instance, Plugin $plugin): void|null $configurator Optional callback run before boot.
	 * @return T A new instance.
	 * @throws ModuleNotFoundException If the class does not exist or does not extend Module.
	 * @throws CircularDependencyException If the dependency graph re-enters itself.
	 */
	public function make( string $name, ?callable $configurator = null ): object {
		return $this->build( $this->resolve_redirect( $name ), $configurator, false );
	}

	/**
	 * Gives an object the plugin, so it can reach modules through `with()`.
	 *
	 * A class that the plugin did not build joins the plugin this way, without being
	 * a module. Examples are a command, an action and a page.
	 *
	 * @template T of PluginAware
	 * @param T $instance The object to wire.
	 * @return T The same instance, now wired.
	 */
	public function wire( PluginAware $instance ): PluginAware {
		$instance->set_plugin( $this->plugin );

		return $instance;
	}

	/**
	 * Builds every declared module, in the order they were declared.
	 *
	 * The plugin calls it as it starts, on `plugins_loaded`, or at once when
	 * WordPress activates the plugin. A module listed under a hook key waits for
	 * that hook instead.
	 *
	 * @return void
	 */
	public function run(): void {
		foreach ( \array_keys( $this->declared ) as $name ) {
			// A redirected class is never built. The class it points to is declared under the same hook key.
			// The chain is checked now, as nothing may ever ask for the redirected class by name.
			if ( isset( $this->redirects[ $name ] ) ) {
				$this->resolve_redirect( $name );
				continue;
			}

			$this->assert_boot_timing_declared( $name );

			$hooks = $this->boot_hooks[ $name ] ?? array();

			if ( array() === $hooks || $this->has_any_fired( $hooks ) ) {
				/*
				 * There is no hook, or a hook has already fired, as when an entry file runs
				 * from a late hook or a test. Waiting for a hook that has fired waits forever,
				 * so build the module now. The declaration then means "not before".
				 */
				$this->get( $name );
				continue;
			}

			$this->deferred[ $name ] = \implode( '` or `', \array_column( $hooks, 0 ) );

			// Bind every hook. The first one to fire builds the module, and the others find it built.
			foreach ( $hooks as [ $hook, $priority ] ) {
				\add_action(
					$hook,
					function () use ( $name ): void {
						unset( $this->deferred[ $name ] );
						$this->get( $name );
					},
					$priority
				);
			}
		}
	}

	/**
	 * Returns each declared module with the hooks it is built on.
	 *
	 * A module declared at the top level has an empty list.
	 *
	 * @return array<class-string, array<int, array{0: string, 1: int}>>
	 *
	 * @internal
	 */
	public function get_declarations(): array {
		$declarations = array();

		foreach ( \array_keys( $this->declared ) as $name ) {
			$declarations[ $name ] = $this->boot_hooks[ $name ] ?? array();
		}

		return $declarations;
	}

	/**
	 * Returns whether a class has a configurator.
	 *
	 * @param class-string $name The class name.
	 * @return bool
	 *
	 * @internal
	 */
	public function has_configurator( string $name ): bool {
		return isset( $this->configurators[ $name ] );
	}

	/**
	 * Returns each redirected class with the class it redirects to.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @internal
	 */
	public function get_redirects(): array {
		return $this->redirects;
	}

	/**
	 * Returns whether a class has been built and shared.
	 *
	 * Layers ask before they remove or override a module, since an instance
	 * already handed out cannot be taken back.
	 *
	 * @param class-string $name The class name.
	 * @return bool
	 *
	 * @internal
	 */
	public function is_built( string $name ): bool {
		return isset( $this->built[ $name ] );
	}

	/**
	 * Drops a module's declaration, and every redirect to or from it, so nothing builds it.
	 *
	 * @param class-string $name The declared class name.
	 * @return void
	 * @throws \LogicException When the module is already built.
	 *
	 * @internal
	 */
	public function remove_module( string $name ): void {
		if ( isset( $this->built[ $name ] ) ) {
			throw new \LogicException( \sprintf( '%s is already built, so it cannot be removed.', \esc_html( $name ) ) );
		}

		unset( $this->declared[ $name ], $this->boot_hooks[ $name ], $this->configurators[ $name ], $this->redirects[ $name ] );

		$this->redirects         = \array_filter(
			$this->redirects,
			static function ( string $to ) use ( $name ): bool {
				return $to !== $name;
			}
		);
		$this->checked_redirects = array();
	}

	/**
	 * Adds a configurator that runs after the module's existing one.
	 *
	 * A layer's `bootstrap.php` configures a module the plugin already declared this
	 * way. The plugin's own configurator runs first.
	 *
	 * @param class-string $name         The declared class name.
	 * @param callable     $configurator The configurator to add.
	 * @return void
	 *
	 * @internal
	 */
	public function add_configurator( string $name, callable $configurator ): void {
		$existing = $this->configurators[ $name ] ?? null;

		$this->configure(
			$name,
			null === $existing ? $configurator : static function ( object $instance, Plugin $plugin ) use ( $existing, $configurator ): void {
				$existing( $instance, $plugin );
				$configurator( $instance, $plugin );
			}
		);
	}

	/**
	 * Makes a module class resolve to another, from now on.
	 *
	 * The redirect starts where the class resolves today, so a second layer builds
	 * on the first. Redirecting `X` to `Y`, then `X` to `Z`, resolves both to `Z`.
	 *
	 * Redirecting `X` to `Y` twice changes nothing the second time.
	 * The chain is checked when the class is first asked for: each class must extend
	 * the one before it.
	 *
	 * @param class-string $from The class asked for.
	 * @param class-string $to   The class to build instead.
	 * @return void
	 *
	 * @internal
	 */
	public function redirect( string $from, string $to ): void {
		$current = $this->resolve( $from );

		// Two layers can name one override. The second then has nothing left to do.
		if ( $current === $to ) {
			return;
		}

		$this->redirects[ $current ] = $to;
		$this->checked_redirects     = array();
	}

	/**
	 * Returns the class a module class resolves to, after every redirect.
	 *
	 * @param class-string $name The class asked for.
	 * @return class-string
	 *
	 * @internal
	 */
	public function resolve( string $name ): string {
		$seen = array();

		while ( isset( $this->redirects[ $name ] ) && ! isset( $seen[ $name ] ) ) {
			$seen[ $name ] = true;
			$name          = $this->redirects[ $name ];
		}

		return $name;
	}

	/**
	 * Resolves a redirected class, and checks the chain the first time.
	 *
	 * @param class-string $name The class asked for.
	 * @return class-string The class to build.
	 * @throws ModuleException When a class in the chain does not extend the one it replaces.
	 */
	private function resolve_redirect( string $name ): string {
		if ( ! isset( $this->redirects[ $name ] ) ) {
			return $name;
		}

		if ( ! isset( $this->checked_redirects[ $name ] ) ) {
			$current = $name;

			while ( isset( $this->redirects[ $current ] ) ) {
				$next = $this->redirects[ $current ];

				if ( ! \is_subclass_of( $next, $current ) ) {
					throw ModuleException::override_not_subclass( \esc_html( $next ), \esc_html( $current ) );
				}

				$current = $next;
			}

			$this->checked_redirects[ $name ] = true;
		}

		return $this->resolve( $name );
	}

	/**
	 * Refuses a {@see Bootable} module whose entry does not say when it boots.
	 *
	 * The plugin calls a `Bootable` module's `on_boot()` when the hook it is listed
	 * under fires. The top level names no hook. A plugin that registers post
	 * types before `init` looks correct until another plugin needs to filter them.
	 *
	 * The hook key gives the build time:
	 *
	 * ```
	 * 'acme-plugin_loaded' => array( Shortcodes::class ),
	 * 'init'               => array( PostTypes::class ),
	 * ```
	 *
	 * A module that is not `Bootable` needs no build time, and a bare top-level
	 * entry is enough.
	 *
	 * @param class-string $name The declared class name.
	 * @return void
	 * @throws ModuleException When a Bootable module is not listed under a hook key.
	 */
	private function assert_boot_timing_declared( string $name ): void {
		// The entry states a hook key, even a null one, so there is nothing to enforce.
		if ( \array_key_exists( $name, $this->boot_hooks ) ) {
			return;
		}

		// This check autoloads the class, so it runs here and not in `Plugin::declare_multiple()`.
		// Reading `bootstrap.php` compiles none of the classes it names, and `run()` builds every one of them anyway.
		$this->validate_module_class( $name );

		if ( ! \is_a( $name, Bootable::class, true ) ) {
			return;
		}

		// esc_html( null ) is '', which would leave the message naming no file.
		$file = $this->plugin->get_bootstrap_file();

		throw ModuleException::boot_timing_undeclared(
			\esc_html( $name ),
			\esc_html( $this->plugin->get_loaded_hook() ),
			null === $file ? null : \esc_html( $file )
		);
	}

	/**
	 * Returns whether any of a module's boot hooks has already fired.
	 *
	 * @param list<array{0: string, 1: int}> $hooks The hooks and their priorities.
	 * @return bool
	 */
	private function has_any_fired( array $hooks ): bool {
		foreach ( $hooks as [ $hook ] ) {
			if ( \did_action( $hook ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks that a class exists and extends Module.
	 *
	 * @param string $name The class name to validate.
	 * @return void
	 * @throws ModuleNotFoundException If the class does not exist or does not extend Module.
	 */
	private function validate_module_class( string $name ): void {
		if ( ! \class_exists( $name ) ) {
			throw new ModuleNotFoundException( 'Class ' . \esc_html( $name ) . ' does not exist.' );
		}

		if ( ! \is_subclass_of( $name, Module::class ) ) {
			throw new ModuleNotFoundException(
				\sprintf(
					'Class %s must extend %s.',
					\esc_html( $name ),
					\esc_html( Module::class )
				)
			);
		}
	}

	/**
	 * Constructs a module, configures it, and boots it if it is {@see Bootable}.
	 *
	 * The steps run in this order: construct, wire, share (when `$share` is true),
	 * run the configurator, boot. `$share` is true on the {@see get()} path and
	 * false for {@see make()}, which never shares.
	 *
	 * @template T of object
	 * @param class-string<T> $name The class name to instantiate.
	 * @param callable(T $instance, Plugin $plugin): void|null $configurator Optional callback run before boot.
	 * @param bool $share Whether to publish the instance as the shared one before booting.
	 * @return T The built module.
	 * @throws CircularDependencyException If a circular dependency is detected.
	 */
	private function build( string $name, ?callable $configurator, bool $share ): object {
		$this->validate_module_class( $name );

		// Cycle detection uses the PHP call stack, and no dependency graph is built.
		// A module's boot may call with(), which re-enters here. $building marks a class while its call runs,
		// so a re-entry throws a cycle exception and does not overflow the stack.
		if ( isset( $this->building[ $name ] ) ) {
			throw new CircularDependencyException(
				\sprintf(
					'Circular module dependency detected: %s -> %s.',
					\esc_html( \implode( ' -> ', \array_keys( $this->building ) ) ),
					\esc_html( $name )
				)
			);
		}

		$this->building[ $name ] = true;

		try {
			// Modules have final, no-argument constructors.
			$instance = $this->wire( new $name() );

			if ( $share ) {
				// Store the instance before boot, so a module reached during this boot
				// receives the instance in progress and not a false cycle.
				$this->built[ $name ] = $instance;
			}

			// A configurator passed to make() takes precedence over the one bootstrap.php declared.
			// A one-off instance can then be set up differently from the shared one.
			$callback = $configurator ?? $this->configurators[ $name ] ?? null;

			if ( null !== $callback ) {
				$callback( $instance, $this->plugin );
			}

			/*
			 * Boot the module once, after it is fully configured. The shared instance is stored
			 * before this runs, so get() never reaches here twice for one class.
			 * No booted flag is needed: the repository already knows.
			 */
			if ( $instance instanceof Bootable ) {
				$instance->on_boot();
			}
		} catch ( \Throwable $e ) {
			if ( $share ) {
				// Remove the stored instance, so a failed build can be retried.
				unset( $this->built[ $name ] );
			}
			throw $e;
		} finally {
			// Always clear the guard, so a failed build does not affect later calls.
			unset( $this->building[ $name ] );
		}

		return $instance;
	}

	/**
	 * Reads the entries of a `bootstrap.php` into one list, without declaring them.
	 *
	 * {@see Plugin::declare_multiple()} describes the entry shapes.
	 *
	 * @param array<array-key, mixed> $entries The entries.
	 * @param string|null             $hook    The hook key the entries are listed under.
	 * @return array<int, array{0: string, 1: string|null, 2: callable|null}> Class name, hook key, configurator.
	 * @throws ModuleException When an entry names no class, or has a shape the file does not accept.
	 *
	 * @internal
	 */
	public static function parse_entries( array $entries, ?string $hook = null ): array {
		$parsed = array();

		foreach ( $entries as $key => $value ) {
			// A hook key looks like `'init' => array( ... )`. A hook name never contains a backslash,
			// and a class name written `Foo::class` always does, so the two cannot be confused.
			if ( \is_string( $key ) && \is_array( $value ) && ! \str_contains( $key, '\\' ) ) {
				\array_push( $parsed, ...self::parse_entries( $value, $key ) );

				continue;
			}

			$name         = \is_string( $key ) ? $key : $value;
			$configurator = \is_string( $key ) ? $value : null;

			if ( ! \is_string( $name ) || '' === $name ) {
				throw new ModuleException( 'Bootstrap entries must name a class.' );
			}

			if ( null !== $configurator && ! \is_callable( $configurator ) ) {
				throw ModuleException::bootstrap_entry_shape( \esc_html( $name ), \esc_html( \get_debug_type( $configurator ) ) );
			}

			$parsed[] = array( $name, $hook, $configurator );
		}

		return $parsed;
	}

	/**
	 * Returns the hooks a hook key names, each with its priority.
	 *
	 * @param string|null $hook     The hook key: `hook`, `hook:priority`, or several joined by `|`. Null for the top level.
	 * @param int         $priority The priority to use when a hook does not carry one.
	 * @return array<int, array{0: string, 1: int}> An empty list for the top level.
	 *
	 * @internal
	 */
	public static function parse_hook_key( ?string $hook, int $priority = 10 ): array {
		if ( null === $hook ) {
			return array();
		}

		return \array_map(
			static fn ( string $alternative ): array => self::parse_hook( \trim( $alternative ), $priority ),
			\explode( '|', $hook )
		);
	}

	/**
	 * Splits a hook that carries its own priority.
	 *
	 * `init:20` is the `init` hook ordered behind everything at priority 10. A hook
	 * name cannot contain a colon, so the colon can carry the priority. A
	 * `bootstrap.php` hook key and a {@see \Zestry\WPToolkit\Kernel\Plugin::declare()}
	 * call then write the timing the same way.
	 *
	 * @param string $hook     The hook, `hook` or `hook:priority`.
	 * @param int    $priority The priority to use when the hook does not carry one.
	 * @return array{0: string, 1: int}
	 */
	public static function parse_hook( string $hook, int $priority = 10 ): array {
		if ( ! \str_contains( $hook, ':' ) ) {
			return array( $hook, $priority );
		}

		[ $name, $carried ] = \explode( ':', $hook, 2 );

		return array( $name, (int) $carried );
	}
}
