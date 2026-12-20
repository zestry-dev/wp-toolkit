<?php

/**
 * Core API: the layers added to a plugin
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;

/**
 * Holds the layers of one plugin, and finds files across them.
 *
 * {@see Plugin::get_layers()} returns it, and {@see Plugin::add_layer()} adds
 * to it. The plugin's own folder is the first layer, named {@see BASE}.
 *
 * A module that reads a folder of files asks for them here, with
 * `find_files()`. Each layer's files then add to the plugin's own. A layer
 * replaces or hides one of them only when its config lists the path under
 * `paths.override` or `paths.remove`.
 *
 * ## The order the layers apply in
 *
 * The layers apply when the plugin starts, in priority order, lower first:
 *
 * - Layers with the same priority keep the order they were added in.
 * - A layer whose folder does not exist is skipped, such as one not deployed.
 * - A name is added once. A second layer with that name is skipped.
 * - The constant `{SLUG}_SKIP_LAYERS` switches layers off by name, such as
 *   `define( 'ACME_PLUGIN_SKIP_LAYERS', 'extras' );`.
 *
 * ## A layer that cannot apply
 *
 * A layer inside the plugin's folder throws a {@see ModuleException}. An add-on
 * is skipped with an admin notice, and throws in plugin debug mode. So is an
 * add-on whose config or `bootstrap.php` throws.
 *
 * An add-on is also skipped whole when a later layer of the plugin contradicts
 * one of its entries. One example is a module the add-on replaces and that layer removes.
 *
 * ## A part of an add-on that conflicts
 *
 * Outside plugin debug mode, a part of an add-on that conflicts is left out with
 * an admin notice. The rest of the add-on loads. These parts can be left out:
 *
 * - a file the plugin or an earlier layer also has;
 * - a name, such as a block or a command, that an earlier layer registers;
 * - a `paths.override` or `paths.remove` entry that names a path it cannot act on;
 * - a file a module cannot use, such as one that returns the wrong value;
 * - its migrations, when one throws.
 *
 * Some conflicts show only when a module reads its folder. In plugin debug mode
 * a conflict throws, and in a layer inside the plugin it always throws.
 * {@see get_conflicts()} lists what was left out.
 *
 * @example Finding files in every layer
 * ```
 * $layers = $this->get_plugin()->get_layers();
 *
 * // Every report file, from the plugin and each layer:
 * foreach ( $layers->find_files( 'resources/reports' ) as $name => $file ) {
 *     $reports[ $name ] = require $file;
 * }
 *
 * // One template, from whichever layer has it:
 * $template = $layers->locate( 'resources/emails/receipt.php' );
 * ```
 */
final class Layers {

	use WithFolderWalker;

	/**
	 * The name of the layer that is the plugin's own folder.
	 *
	 * @var string
	 */
	public const BASE = 'base';

	/**
	 * What a layer name may be: lowercase letters and digits, with single dashes.
	 *
	 * It starts with a letter.
	 *
	 * @var string
	 */
	public const NAME_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/';

	/**
	 * The plugin these layers belong to.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * The plugin's modules, which the layers add to, redirect and remove.
	 *
	 * @var ModulesRepository
	 */
	private ModulesRepository $modules;

	/**
	 * Every layer added, in the order `add()` received them.
	 *
	 * @var Layer[]
	 */
	private array $added = array();

	/**
	 * Whether `apply()` has run, so a lookup sees every layer that applies.
	 *
	 * @var bool
	 */
	private bool $has_applied = false;

	/**
	 * The applied layers by name, in layer order, the base layer first.
	 *
	 * @var array<string, Layer>
	 */
	private array $applied = array();

	/**
	 * The layers that were not applied, with the reason for each.
	 *
	 * @var array<int, array{name: string, dir: string, reason: string}>
	 */
	private array $skipped = array();

	/**
	 * The parts of applied add-ons left out: by layer name, each kind and its values.
	 *
	 * @var array<string, array<string, array{0: string, 1: string[]}>>
	 */
	private array $conflicts = array();

	/**
	 * While layers are applied: the names that pass the first checks.
	 *
	 * @var array<string, true>
	 */
	private array $selected = array();

	/**
	 * Creates the list, with the plugin's own folder as the base layer.
	 *
	 * @param Plugin            $plugin  The plugin.
	 * @param ModulesRepository $modules The plugin's modules.
	 *
	 * @internal
	 */
	public function __construct( Plugin $plugin, ModulesRepository $modules ) {
		$this->plugin  = $plugin;
		$this->modules = $modules;

		$this->applied[ self::BASE ] = new Layer( self::BASE, \dirname( $plugin->get_entry_file() ), null, null, \PHP_INT_MIN, -1, true );
	}

	/**
	 * Records a layer, to be applied when the plugin starts.
	 *
	 * @param string        $name     The layer's name.
	 * @param string        $dir      The layer's folder, absolute.
	 * @param \Closure|null $config   The closure returning the layer's config.
	 * @param string|null   $requires The oldest plugin version the layer works with.
	 * @param int           $priority The layer's place among the others.
	 * @return void
	 * @throws \InvalidArgumentException When the name is not a valid layer name, or is `base`,
	 *      or the folder is not an absolute path.
	 *
	 * @internal
	 */
	public function add( string $name, string $dir, ?\Closure $config, ?string $requires, int $priority ): void {
		if ( ! \preg_match( self::NAME_PATTERN, $name ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The layer name "%s" is not valid. Use lowercase letters and digits, with single dashes between them, starting with a letter.',
					\esc_html( $name )
				)
			);
		}

		if ( self::BASE === $name ) {
			throw new \InvalidArgumentException( 'The layer name "base" is the plugin\'s own folder. Give the layer another name.' );
		}

		// A relative folder would be read from whatever directory the request runs in.
		if ( ! \path_is_absolute( $dir ) ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The folder "%1$s" of the layer "%2$s" is not an absolute path. Build it from `__DIR__`.', \esc_html( $dir ), \esc_html( $name ) )
			);
		}

		$this->added[] = new Layer( $name, $dir, $config, $requires, $priority, \count( $this->added ), $this->is_inside_plugin( $dir ) );
	}

	/**
	 * Records an add-on that could not be added, and warns about it.
	 *
	 * The plugin calls it when another plugin's `add_layer()` call fails outside
	 * plugin debug mode. The site keeps working without that layer.
	 *
	 * @param string $name   The name it was given.
	 * @param string $dir    The folder it was given.
	 * @param string $reason Why it could not be added.
	 * @return void
	 *
	 * @internal
	 */
	public function refuse_addition( string $name, string $dir, string $reason ): void {
		$this->skipped[] = array(
			'name'   => $name,
			'dir'    => $dir,
			'reason' => $reason,
		);

		$this->notify_refused( $name, $reason );
	}

	/**
	 * Returns whether a layer is applied.
	 *
	 * Inside a layer's config closure, it is true for every layer about to be applied.
	 *
	 * @param string $name The layer's name.
	 * @return bool
	 */
	public function has( string $name ): bool {
		return isset( $this->applied[ $name ] ) || isset( $this->selected[ $name ] );
	}

	/**
	 * Returns the applied layers by name, in layer order, the base layer first.
	 *
	 * @return array<string, Layer>
	 */
	public function get_applied(): array {
		return $this->applied;
	}

	/**
	 * Returns the layers that were not applied, with the reason for each.
	 *
	 * @return array<int, array{name: string, dir: string, reason: string}>
	 */
	public function get_skipped(): array {
		return $this->skipped;
	}

	/**
	 * Returns what each applied add-on lost to a conflict, by layer name.
	 *
	 * Outside plugin debug mode, a part of an add-on that conflicts is left out.
	 * The class description lists those parts. The rest of the add-on still loads.
	 *
	 * In plugin debug mode, the conflict throws.
	 *
	 * The reasons are translated, so ask on `init` or later.
	 *
	 * @return array<string, string[]> The reasons, by layer name.
	 */
	public function get_conflicts(): array {
		return \array_map(
			fn ( array $left_out ): array => \array_values(
				\array_map( fn ( array $entry ): string => $this->describe_left_out( $entry[0], $entry[1] ), $left_out )
			),
			$this->conflicts
		);
	}

	/**
	 * Returns where a path sits in each layer, keyed by layer name.
	 *
	 * The plugin's own folder comes first, then each layer in the order they
	 * apply. A returned path may not exist.
	 *
	 * @param string $path A path relative to the plugin, or empty for each layer's folder.
	 * @return array<string, string> Absolute paths, by layer name.
	 * @throws \InvalidArgumentException When the path leaves the plugin's folder.
	 * @throws \LogicException When layers were added and have not applied yet.
	 */
	public function get_paths( string $path = '' ): array {
		// Before the layers apply, a lookup would see the plugin's own folder only, and miss the rest without a word.
		if ( ! $this->has_applied && array() !== $this->added ) {
			throw new \LogicException(
				'A file was looked up before the layers applied, so the lookup would miss files. Look files up after `plugins_loaded`.'
			);
		}

		$path  = $this->get_relative_path( $path );
		$paths = array();

		foreach ( $this->applied as $name => $layer ) {
			$paths[ $name ] = '' === $path ? $layer->get_dir() : $layer->get_dir() . '/' . $path;
		}

		return $paths;
	}

	/**
	 * Returns the URL of a path in one layer.
	 *
	 * The plugin's own layer gives the plugin's URL. Another layer's URL comes
	 * from its own folder, so an add-on's files are served from the add-on.
	 *
	 * A folder outside the plugins and must-use plugins folders gets a wrong URL.
	 * `plugins_url()` cannot point at it.
	 *
	 * @param string $layer The layer's name.
	 * @param string $path  A path relative to the layer's folder, or empty for the folder.
	 * @return string The URL, each path segment encoded.
	 * @throws \InvalidArgumentException When the layer is not applied, or the path leaves its folder.
	 */
	public function get_url( string $layer, string $path = '' ): string {
		if ( ! isset( $this->applied[ $layer ] ) ) {
			throw new \InvalidArgumentException( \sprintf( 'No layer named "%s" applies.', \esc_html( $layer ) ) );
		}

		$path = $this->get_relative_path( $path );

		// plugins_url() takes a file and uses its folder, so any name inside the folder will do.
		$url = \untrailingslashit( \plugins_url( '', $this->applied[ $layer ]->get_dir() . '/index.php' ) );

		if ( '' === $path ) {
			return $url;
		}

		return $url . '/' . \implode( '/', \array_map( 'rawurlencode', \explode( '/', $path ) ) );
	}

	/**
	 * Returns the files below a folder, combined across every layer.
	 *
	 * Each key is the file's path relative to `$dir`, and each value is the
	 * absolute path to load. The keys are sorted, so a leaf comes before its
	 * own folder (`a.php` before `a/b.php`).
	 *
	 * Files and folders whose names start with `.` or `-` are private and
	 * skipped. A folder that no layer has gives an empty array.
	 *
	 * @param string   $dir        The folder, relative to the plugin.
	 * @param string[] $extensions The extensions to find, without the dot.
	 * @param int      $depth      How many folder levels to read: `1` reads `$dir`
	 *                             only, and `0` reads every level.
	 * @return array<string, string> Absolute paths, by path relative to `$dir`.
	 * @throws \InvalidArgumentException When the folder leaves the plugin's folder.
	 * @throws DiscoveryException When two layers have a file that no override
	 *      lists, or a layer lists a path it cannot override or remove. An add-on
	 *      outside plugin debug mode does not throw: its part is left out.
	 * @throws \LogicException When layers were added and have not applied yet.
	 * @throws \UnexpectedValueException When a folder cannot be read.
	 */
	public function find_files( string $dir, array $extensions = array( 'php' ), int $depth = 0 ): array {
		$dir    = $this->get_relative_path( $dir );
		$prefix = '' === $dir ? '' : $dir . '/';
		$copies = array();

		foreach ( $this->get_paths( $dir ) as $name => $root ) {
			if ( ! \is_dir( $root ) ) {
				continue;
			}

			foreach ( $this->walk_folder( $root, $extensions, $depth ) as $file ) {
				$copies[ $file ][ $name ] = $root . '/' . $file;
			}
		}

		// A listed path this walk would find, but that no layer has, is checked: it throws, or an add-on's entry is left out.
		foreach ( $this->applied as $layer ) {
			foreach ( \array_merge( $layer->get_overridden_paths(), $layer->get_removed_paths() ) as $listed ) {
				$file = \substr( $listed, \strlen( $prefix ) );

				if ( \str_starts_with( $listed, $prefix ) && $this->is_found_by( $file, $extensions, $depth ) ) {
					$copies[ $file ] ??= array();
				}
			}
		}

		$files = array();
		$hits  = array();

		foreach ( $copies as $file => $found ) {
			$kept = $this->combine_copies( $prefix . $file, $found, false, $hits );

			if ( array() !== $kept ) {
				$files[ (string) $file ] = \reset( $kept );
			}
		}

		// An entry for a folder around this one is seen only in part here, so only entries inside it are judged.
		$this->check_entries( $hits, static fn ( string $entry ): bool => '' === $prefix || \str_starts_with( $entry, $prefix ) );

		// The same order walk_folder() gives one folder.
		\uksort( $files, static fn ( string $a, string $b ): int => $a <=> $b );

		return $files;
	}

	/**
	 * Returns the file a path names, from whichever layer has it.
	 *
	 * A layer that lists the path under `paths.override` replaces an earlier
	 * layer's file. One that lists it under `paths.remove` hides it, and this
	 * method returns null.
	 *
	 * @param string $path A file, relative to the plugin.
	 * @return string|null The absolute path, or null when no layer has the file.
	 * @throws \InvalidArgumentException When the path leaves the plugin's folder.
	 * @throws DiscoveryException When two layers have the file and no override
	 *      lists it, or a layer lists it but cannot override or remove it. An
	 *      add-on outside plugin debug mode does not throw: its part is left out.
	 */
	public function locate( string $path ): ?string {
		$path = $this->get_relative_path( $path );
		$kept = $this->combine_one( $path, $this->get_existing_copies( $path ), false );

		return array() === $kept ? null : \reset( $kept );
	}

	/**
	 * Returns every layer's copy of a file, in layer order, keyed by layer name.
	 *
	 * The copies of one file of many entries, such as defaults, can be merged.
	 * Merge them in the returned order, so a later layer's values win.
	 * `Arr::replace_recursive()` does that.
	 *
	 * Two layers may have the file without `paths.override`. A layer that
	 * lists it under `paths.override` drops the earlier copies. One that lists
	 * it under `paths.remove` drops them and adds none.
	 *
	 * @param string $path A file, relative to the plugin.
	 * @return array<string, string> Absolute paths, by layer name.
	 * @throws \InvalidArgumentException When the path leaves the plugin's folder.
	 * @throws DiscoveryException When a layer lists the path but cannot override
	 *      or remove it. An add-on outside plugin debug mode does not throw: its
	 *      entry is left out.
	 */
	public function locate_all( string $path ): array {
		$path = $this->get_relative_path( $path );

		return $this->combine_one( $path, $this->get_existing_copies( $path ), true );
	}

	/**
	 * Returns which layer's copy of a path is used, given the layers that have one.
	 *
	 * The path can name a thing that is not a file, such as a row of a build
	 * manifest. `Assets` asks it about `build/shared/{name}`, once for
	 * each package that two layers build.
	 *
	 * @param string                $path   A file or folder, relative to the plugin.
	 * @param array<string, string> $copies What each layer has there, by layer name.
	 *                                      The value names it in an error message.
	 * @return string|null The layer whose copy is used, or null when one removed it.
	 * @throws DiscoveryException When two layers have it and no override lists it,
	 *      or a layer lists it but cannot override or remove it.
	 */
	public function choose_layer( string $path, array $copies ): ?string {
		$kept = $this->combine_one( $this->get_relative_path( $path ), $copies, false );

		return array() === $kept ? null : (string) \array_key_first( $kept );
	}

	/**
	 * Picks the file to keep when two files of different layers reach one name.
	 *
	 * A module asks this before it throws for two files with one name. One
	 * example is `reports.php` and `reports/index.php` for one admin page.
	 *
	 * Outside plugin debug mode, an add-on's file is left out for the plugin's. A
	 * later add-on's is left out for an earlier one's. The add-on's other files still load.
	 *
	 * @param string $kept  The file found first, absolute.
	 * @param string $other The file reaching the same name, absolute.
	 * @param string $name  The name both reach, for the warning.
	 * @return string|null The file to keep, or null when the module should throw.
	 */
	public function settle_name_clash( string $kept, string $other, string $name ): ?string {
		$kept_layer  = $this->get_layer_of_file( $kept );
		$other_layer = $this->get_layer_of_file( $other );
		$kept_gives  = null !== $kept_layer && $this->is_left_out_on_conflict( $kept_layer );
		$other_gives = null !== $other_layer && $this->is_left_out_on_conflict( $other_layer );

		// Two add-ons: the later one is left out, whichever file was found first.
		if ( $kept_gives && $other_gives ) {
			$names       = \array_keys( $this->applied );
			$kept_gives  = \array_search( $kept_layer->get_name(), $names, true ) > \array_search( $other_layer->get_name(), $names, true );
			$other_gives = ! $kept_gives;
		}

		if ( $other_gives ) {
			$this->leave_out( $other_layer, 'name_taken', array( $this->get_shown_path( $other ), $name, $this->get_shown_path( $kept ) ) );
			return $kept;
		}

		if ( $kept_gives ) {
			$this->leave_out( $kept_layer, 'name_lost', array( $this->get_shown_path( $kept ), $name, $this->get_shown_path( $other ) ) );
			return $other;
		}

		return null;
	}

	/**
	 * Returns whether an add-on's file is left out, and records it.
	 *
	 * A module asks this before it throws for a file it cannot use, such as a
	 * build manifest. Only an add-on outside plugin debug mode is left out.
	 *
	 * @param string $file The file, absolute.
	 * @return bool True when the module should leave the file out and carry on.
	 */
	public function give_way( string $file ): bool {
		$layer = $this->get_layer_of_file( $file );

		if ( null === $layer || ! $this->is_left_out_on_conflict( $layer ) ) {
			return false;
		}

		$this->leave_out( $layer, 'unusable', array( $this->get_shown_path( $file ) ) );

		return true;
	}

	/**
	 * Returns whether an add-on's failed step is passed over, and records it.
	 *
	 * A module asks this before it throws for work a whole layer does, such as
	 * running its migrations. Only an add-on outside plugin debug mode is passed
	 * over.
	 *
	 * @param string $name   The layer's name.
	 * @param string $reason What failed, for the add-on's developer.
	 * @return bool True when the module should carry on without that layer's step.
	 */
	public function give_way_layer( string $name, string $reason ): bool {
		$layer = $this->applied[ $name ] ?? null;

		if ( null === $layer || ! $this->is_left_out_on_conflict( $layer ) ) {
			return false;
		}

		$this->leave_out( $layer, 'failed', array( $reason ) );

		return true;
	}

	/**
	 * Applies every added layer: checks it, then merges its declarations, removals and redirects.
	 *
	 * @return void
	 * @throws ModuleException When a layer inside the plugin cannot apply, or any layer in plugin debug mode.
	 *
	 * @internal
	 */
	public function apply(): void {
		$candidates     = $this->select();
		$this->selected = \array_fill_keys( \array_map( static fn ( Layer $layer ): string => $layer->get_name(), $candidates ), true );

		\usort(
			$candidates,
			static fn ( Layer $a, Layer $b ): int => array( $a->get_priority(), $a->get_order() ) <=> array( $b->get_priority(), $b->get_order() )
		);

		try {
			$entries = $this->read_layers( $candidates );

			foreach ( $candidates as $index => $layer ) {
				if ( ! isset( $entries[ $layer->get_name() ] ) ) {
					continue;
				}

				$problems = $this->check( $layer, $entries[ $layer->get_name() ], \array_slice( $candidates, $index + 1 ) );

				if ( array() !== $problems ) {
					$this->refuse( $layer, $problems );
					continue;
				}

				$this->commit( $layer, $entries[ $layer->get_name() ] );
				$this->applied[ $layer->get_name() ] = $layer;
			}
		} finally {
			$this->selected    = array();
			$this->has_applied = true;
		}
	}

	/**
	 * Returns whether the walk checks that each name taken for a file is one.
	 *
	 * @return bool True in plugin debug mode.
	 *
	 * @internal
	 */
	protected function is_checking_walked_names(): bool {
		return $this->plugin->is_plugin_debug();
	}

	/**
	 * Picks the layers to apply, in the order they were added.
	 *
	 * A layer is picked when all of these hold:
	 *
	 * - The skip constant does not name it.
	 * - Its folder exists.
	 * - No earlier layer has its name.
	 * - It fits this plugin version.
	 *
	 * @return Layer[] In the order they were added.
	 */
	private function select(): array {
		$switched_off = $this->get_switched_off();
		$candidates   = array();

		foreach ( $this->added as $layer ) {
			$name = $layer->get_name();

			if ( \in_array( $name, $switched_off, true ) ) {
				$this->skip( $layer, \sprintf( 'The constant %s switches it off.', Plugin::get_skip_layers_constant( $this->plugin->get_slug() ) ) );
				continue;
			}

			// A missing folder is a layer not deployed with the plugin.
			if ( ! \is_dir( $layer->get_dir() ) ) {
				continue;
			}

			if ( isset( $candidates[ $name ] ) ) {
				$reason = \sprintf( 'A layer named `%s` was added before it, from %s.', $name, $candidates[ $name ]->get_dir() );

				$this->skip( $layer, $reason );

				if ( $this->plugin->is_plugin_debug() ) {
					\wp_trigger_error( '', \esc_html( \sprintf( 'The layer `%s` in %s was skipped. %s', $name, $layer->get_dir(), $reason ) ), \E_USER_NOTICE );
				}

				continue;
			}

			$problem = $this->get_version_problem( $layer );

			// Two layers in one folder collide on every file anyway, so production skips the realpath() calls.
			if ( null === $problem && $this->plugin->is_plugin_debug() ) {
				$problem = $this->get_folder_problem( $layer, $candidates );
			}

			if ( null !== $problem ) {
				$this->refuse( $layer, array( $problem ) );
				continue;
			}

			$candidates[ $name ] = $layer;
		}

		return \array_values( $candidates );
	}

	/**
	 * Calls each layer's config closure and reads its `bootstrap.php`.
	 *
	 * Every layer is read before any is checked. An add-on's check compares it with
	 * the plugin's own layers that come after it.
	 *
	 * @param Layer[] $layers The layers, in layer order.
	 * @return array<string, array<int, array{0: string, 1: string|null, 2: callable|null}>> Each readable layer's bootstrap entries.
	 */
	private function read_layers( array $layers ): array {
		$entries = array();

		foreach ( $layers as $layer ) {
			try {
				[ $problems, $declared ] = $this->read_layer( $layer );
			} catch ( \Throwable $exception ) {
				// An add-on's own code failing skips the add-on, outside plugin debug mode.
				if ( ! $this->is_left_out_on_conflict( $layer ) ) {
					throw $exception;
				}

				$this->refuse( $layer, array( \sprintf( 'Its config or bootstrap.php threw: %s', $exception->getMessage() ) ) );
				continue;
			}

			$read = array();

			if ( \is_file( $layer->get_bootstrap_file() ) ) {
				if ( ! \is_array( $declared ) ) {
					$problems[] = 'Its bootstrap.php does not return an array.';
				} else {
					try {
						$read = ModulesRepository::parse_entries( $declared );
					} catch ( ModuleException $e ) {
						$problems[] = 'Its bootstrap.php: ' . $e->getMessage();
					}
				}
			}

			if ( array() !== $problems ) {
				$this->refuse( $layer, $problems );
				continue;
			}

			$entries[ $layer->get_name() ] = $read;
		}

		return $entries;
	}

	/**
	 * Calls a layer's config closure and requires its `bootstrap.php`.
	 *
	 * @param Layer $layer The layer.
	 * @return array{0: string[], 1: mixed} The config's problems, and what the bootstrap returned, if it has one.
	 */
	private function read_layer( Layer $layer ): array {
		$problems = $layer->resolve_config();

		return array( $problems, \is_file( $layer->get_bootstrap_file() ) ? require $layer->get_bootstrap_file() : null );
	}

	/**
	 * Checks one layer against the modules as the layers before it left them.
	 *
	 * The check works on a copy of the declarations, so nothing changes until
	 * {@see commit()}.
	 *
	 * @param Layer                                                          $layer   The layer.
	 * @param array<int, array{0: string, 1: string|null, 2: callable|null}> $entries The layer's bootstrap entries.
	 * @param Layer[]                                                        $later   The layers after it.
	 * @return string[] What is wrong, or an empty list.
	 */
	private function check( Layer $layer, array $entries, array $later ): array {
		$declared = $this->modules->get_declarations();
		$problems = array();

		$removed = \array_flip( $layer->get_removed_modules() );

		foreach ( $layer->get_removed_modules() as $name ) {
			if ( ! isset( $declared[ $name ] ) ) {
				$problems[] = \sprintf( 'The config key `modules.remove` names %s, which no bootstrap file declares.', $name );
				continue;
			}

			// Something already holds the instance, so removing it would change nothing.
			if ( $this->modules->is_built( $name ) ) {
				$problems[] = \sprintf( 'The config key `modules.remove` names %s, which is already built. Ask for it only after `run()`.', $name );
				continue;
			}

			unset( $declared[ $name ] );
		}

		// Removing one side of an override would leave the other pointing at nothing.
		foreach ( $this->modules->get_redirects() as $from => $to ) {
			if ( isset( $removed[ $from ] ) !== isset( $removed[ $to ] ) ) {
				$problems[] = \sprintf(
					'%1$s replaces %2$s, through an earlier layer\'s `modules.override`. List both under `modules.remove`, or neither.',
					$to,
					$from
				);
			}
		}

		foreach ( $entries as [ $name, $hook, $configurator ] ) {
			$hooks = ModulesRepository::parse_hook_key( $hook );

			// The instance is out already, so a configurator added now would never run.
			if ( null !== $configurator && $this->modules->is_built( $name ) ) {
				$problems[] = \sprintf( 'Its bootstrap.php configures %s, which is already built. Ask for it only after `run()`.', $name );
				continue;
			}

			if ( isset( $declared[ $name ] ) && $declared[ $name ] !== $hooks ) {
				$problems[] = \sprintf(
					'Its bootstrap.php lists %1$s under %2$s, but it is declared under %3$s. A module has one hook key.',
					$name,
					self::describe_hooks( $hooks ),
					self::describe_hooks( $declared[ $name ] )
				);
				continue;
			}

			$declared[ $name ] = $hooks;
		}

		foreach ( $layer->get_overridden_modules() as $from => $to ) {
			$problems = \array_merge( $problems, $this->check_override( $layer, $from, $to, $declared ) );
		}

		if ( ! $layer->is_inside() ) {
			$problems = \array_merge( $problems, $this->check_against_own_layers( $layer, $later ) );
		}

		return $problems;
	}

	/**
	 * Checks one entry of a layer's `modules.override`.
	 *
	 * @param Layer                                                  $layer    The layer.
	 * @param string                                                 $from     The class it redirects.
	 * @param string                                                 $to       The class it redirects to.
	 * @param array<string, array<int, array{0: string, 1: int}>> $declared The declarations as this layer leaves them.
	 * @return string[] What is wrong, or an empty list.
	 */
	private function check_override( Layer $layer, string $from, string $to, array $declared ): array {
		if ( ! isset( $declared[ $from ] ) ) {
			return array( \sprintf( 'The config key `modules.override` names %s, which no bootstrap file declares.', $from ) );
		}

		if ( ! isset( $declared[ $to ] ) ) {
			return array( \sprintf( 'The config key `modules.override` points %1$s at %2$s, which no bootstrap file declares. Declare %2$s in the bootstrap.php of the layer.', $from, $to ) );
		}

		if ( $declared[ $from ] !== $declared[ $to ] ) {
			return array(
				\sprintf(
					'%1$s is declared under %2$s, and %3$s under %4$s. Declare %1$s under the same hook key as %3$s.',
					$to,
					self::describe_hooks( $declared[ $to ] ),
					$from,
					self::describe_hooks( $declared[ $from ] )
				),
			);
		}

		$current = $this->modules->resolve( $from );

		// An earlier layer made the same override, so there is nothing left to do.
		if ( $current === $to ) {
			return array();
		}

		// The instance already handed out would stay, beside a second one of the new class.
		if ( $this->modules->is_built( $current ) ) {
			return array( \sprintf( 'The config key `modules.override` names %s, which is already built. Ask for it only after `run()`.', $from ) );
		}

		// Inside the plugin, the chain is checked when the module is first asked for, so applying loads no class.
		// An add-on is checked now, because a layer applied halfway cannot be undone.

		if ( ! $layer->is_inside() && ! \is_subclass_of( $to, $current ) ) {
			return array( \sprintf( '%1$s does not extend %2$s, which %3$s resolves to now.', $to, $current, $from ) );
		}

		return array();
	}

	/**
	 * Refuses an add-on that changes what a later layer of the plugin overrides or removes.
	 *
	 * @param Layer   $layer The add-on's layer.
	 * @param Layer[] $later The layers after it.
	 * @return string[] What is wrong, or an empty list.
	 */
	private function check_against_own_layers( Layer $layer, array $later ): array {
		$changed  = \array_merge( \array_keys( $layer->get_overridden_modules() ), $layer->get_removed_modules() );
		$problems = array();

		foreach ( $later as $own ) {
			if ( ! $own->is_inside() ) {
				continue;
			}

			// A path the add-on removes leaves the plugin's own entry for it nothing to act on, which throws.
			// So does a folder it overrides without the file the plugin's layer lists.
			foreach ( \array_merge( $layer->get_removed_paths(), $layer->get_overridden_paths() ) as $removed ) {
				$is_override = \in_array( $removed, $layer->get_overridden_paths(), true );

				foreach ( \array_merge( $own->get_overridden_paths(), $own->get_removed_paths() ) as $listed ) {
					$meets = $removed === $listed || \str_starts_with( $listed, $removed . '/' ) || \str_starts_with( $removed, $listed . '/' );

					if ( $meets && $is_override && \file_exists( $layer->get_dir() . '/' . $listed ) ) {
						continue;
					}

					// An entry inside the plugin's listed folder leaves it the plugin's other files to act on.
					if ( $meets && \str_starts_with( $removed, $listed . '/' ) && $this->has_file_outside( $listed, $removed ) ) {
						continue;
					}

					if ( $meets ) {
						$problems[] = \sprintf(
							$is_override
								? 'It overrides %1$s, which the layer `%2$s` of the plugin itself lists after it. Give the add-on a priority after %3$d.'
								: 'It removes %1$s, which the layer `%2$s` of the plugin itself lists after it. Give the add-on a priority after %3$d.',
							$removed,
							$own->get_name(),
							$own->get_priority()
						);
					}
				}
			}

			foreach ( \array_intersect( $changed, \array_merge( \array_keys( $own->get_overridden_modules() ), $own->get_removed_modules() ) ) as $name ) {
				$problems[] = \sprintf(
					'It changes %1$s, which the layer `%2$s` of the plugin itself overrides after it. Give the add-on a priority after %3$d.',
					$name,
					$own->get_name(),
					$own->get_priority()
				);
			}
		}

		return $problems;
	}

	/**
	 * Returns whether the plugin has a file under a folder, outside a narrower path.
	 *
	 * @param string $path   A folder, relative to the plugin.
	 * @param string $narrow A path inside it.
	 * @return bool
	 */
	private function has_file_outside( string $path, string $narrow ): bool {
		$dir = $this->applied[ self::BASE ]->get_dir() . '/' . $path;

		if ( ! \is_dir( $dir ) ) {
			return false;
		}

		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $files as $file ) {
			$relative = $path . '/' . \substr( \wp_normalize_path( (string) $file ), \strlen( \wp_normalize_path( $dir ) ) + 1 );

			if ( $relative !== $narrow && ! \str_starts_with( $relative, $narrow . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Applies a checked layer to the modules.
	 *
	 * @param Layer                                                          $layer   The layer.
	 * @param array<int, array{0: string, 1: string|null, 2: callable|null}> $entries The layer's bootstrap entries.
	 * @return void
	 */
	private function commit( Layer $layer, array $entries ): void {
		foreach ( $layer->get_removed_modules() as $name ) {
			$this->modules->remove_module( $name );
		}

		foreach ( $entries as [ $name, $hook, $configurator ] ) {
			if ( isset( $this->modules->get_declarations()[ $name ] ) ) {
				if ( null !== $configurator ) {
					$this->warn_unused_configurator( $name, $layer );
					$this->modules->add_configurator( $name, $configurator );
				}

				continue;
			}

			if ( null !== $configurator ) {
				$this->modules->configure( $name, $configurator );
			}

			$this->modules->declare_module( $name, $hook );
		}

		foreach ( $layer->get_overridden_modules() as $from => $to ) {
			$current = $this->modules->resolve( $from );

			if ( $current !== $to && $this->modules->has_configurator( $current ) ) {
				$this->warn_unused_configurator( $current, $layer, $to );
			}

			$this->modules->redirect( $from, $to );
		}
	}

	/**
	 * Tells the developer, in plugin debug mode, that a configurator will not run.
	 *
	 * Only the class that is built is configured. A configurator for a class
	 * another class replaces never runs.
	 *
	 * @param string      $name  The class whose configurator is lost.
	 * @param Layer       $layer The layer making the change.
	 * @param string|null $to    The class replacing it, or null when it is already replaced.
	 * @return void
	 */
	private function warn_unused_configurator( string $name, Layer $layer, ?string $to = null ): void {
		$to ??= $this->modules->resolve( $name );

		if ( $to === $name || ! $this->plugin->is_plugin_debug() ) {
			return;
		}

		\wp_trigger_error(
			'',
			\esc_html( \sprintf( 'The layer `%1$s`: %2$s is replaced by %3$s, so its configurator does not run. Configure %3$s instead.', $layer->get_name(), $name, $to ) ),
			\E_USER_NOTICE
		);
	}

	/**
	 * Handles a layer that cannot apply.
	 *
	 * A layer inside the plugin throws, because a release carries the mistake. An
	 * add-on is skipped with an admin notice, so the site keeps working without it.
	 * In plugin debug mode, every layer throws.
	 *
	 * @param Layer    $layer    The layer.
	 * @param string[] $problems What is wrong.
	 * @return void
	 * @throws ModuleException When the layer is inside the plugin, or in plugin debug mode.
	 */
	private function refuse( Layer $layer, array $problems ): void {
		$reason = \implode( ' ', $problems );

		if ( $layer->is_inside() || $this->plugin->is_plugin_debug() ) {
			throw ModuleException::layer_refused( \esc_html( $layer->get_name() ), \esc_html( $reason ) );
		}

		$this->skip( $layer, $reason );

		$this->notify_refused( $layer->get_name(), $reason );
	}

	/**
	 * Warns that an add-on was not loaded.
	 *
	 * The reason names paths and config keys for the add-on's developer, so it
	 * stays as written.
	 *
	 * @param string $layer  The add-on's layer name.
	 * @param string $reason Why it was not loaded.
	 * @return void
	 */
	private function notify_refused( string $layer, string $reason ): void {
		$name = $this->plugin->get_header( 'Name' ) ?? $this->plugin->get_slug();

		$this->notify(
			static fn (): string => \sprintf(
				/* translators: 1: the plugin's name, 2: the add-on layer's name, 3: why it was not loaded, for its developer. */
				\__( '%1$s: the add-on layer "%2$s" was not loaded. For its developer: %3$s', 'zestry-toolkit' ),
				$name,
				$layer,
				$reason
			)
		);
	}

	/**
	 * Shows a warning to the users who can manage plugins.
	 *
	 * The message is written when the notice prints, after `init`. A translation
	 * asked for on `plugins_loaded` makes WordPress report it as loaded too early.
	 *
	 * @param \Closure(): string $message Returns the message, not escaped.
	 * @return void
	 */
	private function notify( \Closure $message ): void {
		\add_action(
			'admin_notices',
			static function () use ( $message ): void {
				if ( \current_user_can( 'activate_plugins' ) ) {
					\printf( '<div class="notice notice-warning"><p>%s</p></div>', \esc_html( $message() ) );
				}
			}
		);
	}

	/**
	 * Returns the applied layer a file is in, the deepest folder first.
	 *
	 * @param string $file An absolute path.
	 * @return Layer|null
	 */
	private function get_layer_of_file( string $file ): ?Layer {
		$file  = \wp_normalize_path( $file );
		$found = null;
		$depth = -1;

		foreach ( $this->applied as $layer ) {
			$dir = \rtrim( \wp_normalize_path( $layer->get_dir() ), '/' ) . '/';

			if ( \str_starts_with( $file, $dir ) && \strlen( $dir ) > $depth ) {
				$found = $layer;
				$depth = \strlen( $dir );
			}
		}

		return $found;
	}

	/**
	 * Returns a file as a notice shows it: relative to its layer's folder.
	 *
	 * @param string $file An absolute path, or a class name.
	 * @return string
	 */
	private function get_shown_path( string $file ): string {
		$layer = $this->get_layer_of_file( $file );

		if ( null === $layer ) {
			return $file;
		}

		return \substr( \wp_normalize_path( $file ), \strlen( \rtrim( \wp_normalize_path( $layer->get_dir() ), '/' ) ) + 1 );
	}

	/**
	 * Returns whether a layer's mistake leaves out its part, rather than throwing.
	 *
	 * Only an add-on outside plugin debug mode does. A layer inside the plugin
	 * throws, because a release carries the mistake.
	 *
	 * @param Layer $layer The layer.
	 * @return bool
	 */
	private function is_left_out_on_conflict( Layer $layer ): bool {
		return ! $layer->is_inside() && ! $this->plugin->is_plugin_debug();
	}

	/**
	 * Records the part of an add-on left out, and warns about it once.
	 *
	 * @param Layer    $layer  The add-on.
	 * @param string   $kind   What happened, as {@see describe_left_out()} reads it.
	 * @param string[] $values The paths and names the reason gives.
	 * @return void
	 */
	private function leave_out( Layer $layer, string $kind, array $values ): void {
		$key = $kind . "\0" . \implode( "\0", $values );

		if ( isset( $this->conflicts[ $layer->get_name() ][ $key ] ) ) {
			return;
		}

		$this->conflicts[ $layer->get_name() ][ $key ] = array( $kind, $values );

		$name = $this->plugin->get_header( 'Name' ) ?? $this->plugin->get_slug();

		$this->notify(
			fn (): string => \sprintf(
				/* translators: 1: the plugin's name, 2: the add-on layer's name, 3: what was left out, and why. */
				\__( '%1$s: part of the add-on layer "%2$s" was not loaded. %3$s', 'zestry-toolkit' ),
				$name,
				$layer->get_name(),
				$this->describe_left_out( $kind, $values )
			)
		);
	}

	/**
	 * Says, translated, what part of an add-on was left out and why.
	 *
	 * @param string   $kind   What happened.
	 * @param string[] $values The paths and names the reason gives.
	 * @return string
	 */
	private function describe_left_out( string $kind, array $values ): string {
		switch ( $kind ) {
			case 'clash':
				/* translators: %s: a file path, relative to the plugin. */
				$format = \__( 'Its file %s is also in the plugin or an earlier add-on, which is used. List the path under `paths.override` to replace it.', 'zestry-toolkit' );
				break;
			case 'clash_plugin':
				/* translators: %s: a file path, relative to the plugin. */
				$format = \__( 'Its file %s is also in the plugin, which is used.', 'zestry-toolkit' );
				break;
			case 'remove_own':
				/* translators: 1: a path listed in the add-on's config, 2: the add-on's own file there. */
				$format = \__( 'It lists %1$s under `paths.remove`, but has its own file %2$s there. List it under `paths.override` instead.', 'zestry-toolkit' );
				break;
			case 'override_empty':
				/* translators: %s: a path listed in the add-on's config. */
				$format = \__( 'It lists %s under `paths.override`, but has no file there.', 'zestry-toolkit' );
				break;
			case 'nothing_earlier':
				/* translators: 1: a path listed in the add-on's config, 2: `override` or `remove`. */
				$format = \__( 'It lists %1$s under `paths.%2$s`, but no earlier layer has a file there.', 'zestry-toolkit' );
				break;
			case 'unusable':
				/* translators: %s: a file path, relative to the add-on's folder. */
				$format = \__( 'Its file %s cannot be read by this version of the plugin.', 'zestry-toolkit' );
				break;
			case 'failed':
				/* translators: %s: what failed, for the add-on's developer. */
				$format = \__( 'It failed, and the plugin carried on without it: %s', 'zestry-toolkit' );
				break;
			case 'name_taken':
				/* translators: 1: the add-on's file, 2: a name, such as an admin page slug, 3: the file that has the name. */
				$format = \__( 'Its file %1$s reaches the name %2$s, which %3$s already has.', 'zestry-toolkit' );
				break;
			default:
				/* translators: 1: the add-on's file, 2: a name, such as an admin page slug, 3: the plugin's file with that name. */
				$format = \__( 'Its file %1$s reaches the name %2$s, which the plugin\'s %3$s has.', 'zestry-toolkit' );
		}

		return \vsprintf( $format, $values );
	}

	/**
	 * Records a layer as skipped.
	 *
	 * @param Layer  $layer  The layer.
	 * @param string $reason Why.
	 * @return void
	 */
	private function skip( Layer $layer, string $reason ): void {
		$this->skipped[] = array(
			'name'   => $layer->get_name(),
			'dir'    => $layer->get_dir(),
			'reason' => $reason,
		);
	}

	/**
	 * Says why a layer does not fit this version of the plugin, or returns null.
	 *
	 * A version that does not start with a digit, such as a build placeholder,
	 * fits every layer.
	 *
	 * @param Layer $layer The layer.
	 * @return string|null
	 */
	private function get_version_problem( Layer $layer ): ?string {
		$requires = $layer->get_requires();
		$version  = $this->plugin->get_version();

		if ( null === $requires || null === $version || ! \preg_match( '/^\d/', $version ) ) {
			return null;
		}

		if ( \version_compare( $version, $requires, '>=' ) ) {
			return null;
		}

		return \sprintf( 'It requires version %1$s of the plugin, and this is %2$s.', $requires, $version );
	}

	/**
	 * Returns the layer names the skip constant switches off.
	 *
	 * @return string[]
	 */
	private function get_switched_off(): array {
		$constant = Plugin::get_skip_layers_constant( $this->plugin->get_slug() );

		if ( ! \defined( $constant ) ) {
			return array();
		}

		return \array_values( \array_filter( \array_map( 'trim', \explode( ',', (string) \constant( $constant ) ) ) ) );
	}

	/**
	 * Returns whether a folder is inside the plugin's own folder.
	 *
	 * @param string $dir The folder.
	 * @return bool
	 */
	private function is_inside_plugin( string $dir ): bool {
		$plugin_dir = \dirname( $this->plugin->get_entry_file() );
		$dir        = \realpath( $dir ) ? \realpath( $dir ) : $dir;
		$plugin_dir = \realpath( $plugin_dir ) ? \realpath( $plugin_dir ) : $plugin_dir;

		// Normalized, as realpath() and __DIR__ give backslashes on Windows.
		return \str_starts_with( \rtrim( \wp_normalize_path( $dir ), '/' ) . '/', \rtrim( \wp_normalize_path( $plugin_dir ), '/' ) . '/' );
	}

	/**
	 * Says whether a layer's folder is already another layer's, or returns null.
	 *
	 * Two layers in one folder would find every file twice.
	 *
	 * @param Layer                $layer      The layer.
	 * @param array<string, Layer> $candidates The layers picked before it.
	 * @return string|null The problem, or null.
	 */
	private function get_folder_problem( Layer $layer, array $candidates ): ?string {
		$real = \realpath( $layer->get_dir() );

		foreach ( array( $this->applied[ self::BASE ] ) + $candidates as $other ) {
			if ( $real === \realpath( $other->get_dir() ) ) {
				return \sprintf( 'Its folder is the folder of the layer `%s` too. Give each layer a folder of its own.', $other->get_name() );
			}
		}

		return null;
	}

	/**
	 * Returns a path relative to the plugin in one spelling, refusing one that leaves it.
	 *
	 * @param string $path The path as the caller gave it.
	 * @return string The path with `/` separators, no `.` or empty segment, and no slash at either end.
	 * @throws \InvalidArgumentException When the path holds a `..` segment or a NUL byte.
	 */
	private function get_relative_path( string $path ): string {
		$segments = \explode( '/', \str_replace( '\\', '/', $path ) );

		if ( \str_contains( $path, "\0" ) || \in_array( '..', $segments, true ) ) {
			throw new \InvalidArgumentException( 'Resource path must stay within the plugin directory.' );
		}

		// One spelling per file, so `admin/./page` meets what a layer lists as `admin/page`.
		return \implode(
			'/',
			\array_filter(
				$segments,
				static function ( string $segment ): bool {
					return '' !== $segment && '.' !== $segment;
				}
			)
		);
	}

	/**
	 * Returns each layer's copy of a file that exists, keyed by layer name.
	 *
	 * @param string $path A file, relative to the plugin.
	 * @return array<string, string>
	 */
	private function get_existing_copies( string $path ): array {
		return \array_filter( $this->get_paths( $path ), 'is_file' );
	}

	/**
	 * Returns whether find_files() would list a file, by its name and depth.
	 *
	 * @param string   $file       The file, relative to the folder walked.
	 * @param string[] $extensions The extensions walked, without the dot.
	 * @param int      $depth      The levels walked, `0` for all.
	 * @return bool
	 */
	private function is_found_by( string $file, array $extensions, int $depth ): bool {
		if ( 0 !== $depth && \substr_count( $file, '/' ) >= $depth ) {
			return false;
		}

		foreach ( $extensions as $extension ) {
			if ( \str_ends_with( $file, '.' . $extension ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Applies every layer's `paths` lists to one path, and checks the entries naming it.
	 *
	 * Only an entry naming the path itself is checked. A folder entry around it
	 * is judged by every file in the folder, which one path cannot show.
	 *
	 * @param string                $path  The file, relative to the plugin.
	 * @param array<string, string> $found Each layer's copy, by layer name.
	 * @param bool                  $merge Whether several copies may be kept.
	 * @return array<string, string> The copies kept, by layer name.
	 * @throws DiscoveryException When a copy collides, or a layer lists the path wrongly.
	 */
	private function combine_one( string $path, array $found, bool $merge ): array {
		$hits = array();
		$kept = $this->combine_copies( $path, $found, $merge, $hits );

		$this->check_entries( $hits, static fn ( string $entry ): bool => $entry === $path );

		return $kept;
	}

	/**
	 * Applies every layer's `paths` lists to the copies of one file.
	 *
	 * An entry names a file, or a folder holding it. The layers are read in order:
	 *
	 * - `paths.remove` drops the copies kept so far.
	 * - `paths.override` puts the layer's copy in their place. A layer without
	 *   one, overriding a folder, drops them: its folder replaces the earlier one.
	 * - Any other copy is added. Without `$merge`, a copy added to another
	 *   one throws.
	 *
	 * What each entry met is added to `$hits`, for {@see check_entries()}.
	 *
	 * @param string                                                                  $path  The file, relative to the plugin.
	 * @param array<string, string>                                                   $found Each layer's copy, by layer name.
	 * @param bool                                                                    $merge Whether several copies may be kept.
	 * @param array<string, array<string, array<string, array<string, bool>>>> $hits  By layer, intent and entry: what the entry met.
	 * @return array<string, string> The copies kept, by layer name.
	 * @throws DiscoveryException When a copy collides, or a layer removes a path it has a file at.
	 */
	private function combine_copies( string $path, array $found, bool $merge, array &$hits ): array {
		$kept = array();

		foreach ( $this->applied as $name => $layer ) {
			$own     = $found[ $name ] ?? null;
			$removed = $this->get_matching_entries( $layer->get_removed_paths(), $path );

			if ( array() !== $removed ) {
				if ( null !== $own ) {
					$reason = $removed[0] === $path
						? 'the layer has its own file there. List it under `paths.override` instead.'
						: \sprintf( 'the layer has its own file %s in it. List the folder under `paths.override` instead.', $path );

					// The add-on contradicts itself here, so none of it applies to this path.
					if ( $this->is_left_out_on_conflict( $layer ) ) {
						$this->leave_out( $layer, 'remove_own', array( $removed[0], $path ) );
						continue;
					}

					throw DiscoveryException::layer_path_refused( \esc_html( $name ), 'remove', \esc_html( $removed[0] ), \esc_html( $reason ) );
				}

				$this->record_hits( $hits, $name, 'remove', $removed, $path, array() !== $kept, false );

				$kept = array();
				continue;
			}

			$overridden = $this->get_matching_entries( $layer->get_overridden_paths(), $path );

			// An add-on overriding a file it does not have would delete the file, so the earlier copy stays.
			if ( null === $own && \in_array( $path, $overridden, true ) && $this->is_left_out_on_conflict( $layer ) ) {
				$this->leave_out( $layer, 'override_empty', array( $path ) );
				continue;
			}

			if ( array() !== $overridden ) {
				$this->record_hits( $hits, $name, 'override', $overridden, $path, array() !== $kept, null !== $own );

				$kept = null === $own ? array() : array( $name => $own );
				continue;
			}

			if ( null === $own ) {
				continue;
			}

			if ( ! $merge && array() !== $kept ) {
				$other = $this->applied[ (string) \array_key_first( $kept ) ];
				// The add-on's copy is left out: the later one's, or the one meeting a file of the plugin's own.
				if ( $this->is_left_out_on_conflict( $layer ) ) {
					$this->leave_out( $layer, 'clash', array( $path ) );
					continue;
				}

				if ( $this->is_left_out_on_conflict( $other ) ) {
					$this->leave_out( $other, 'clash_plugin', array( $path ) );
					$kept = array( $name => $own );
					continue;
				}

				throw DiscoveryException::layer_collision( \esc_html( $path ), \esc_html( (string) \reset( $kept ) ), \esc_html( $own ), \esc_html( $name ) );
			}

			$kept[ $name ] = $own;
		}

		return $kept;
	}

	/**
	 * Returns the entries of a list that name a path, or a folder holding it.
	 *
	 * @param string[] $entries The list.
	 * @param string   $path    The path, relative to the plugin.
	 * @return string[]
	 */
	private function get_matching_entries( array $entries, string $path ): array {
		$matching = array();

		foreach ( $entries as $entry ) {
			if ( $entry === $path || \str_starts_with( $path, $entry . '/' ) ) {
				$matching[] = $entry;
			}
		}

		return $matching;
	}

	/**
	 * Notes what some entries met at one path.
	 *
	 * @param array<string, array<string, array<string, array<string, bool>>>> $hits    By layer, intent and entry.
	 * @param string                                                            $layer   The layer listing them.
	 * @param string                                                            $intent  `override` or `remove`.
	 * @param string[]                                                          $entries The entries naming the path.
	 * @param string                                                            $path    The path.
	 * @param bool                                                              $earlier Whether an earlier layer's copy was kept there.
	 * @param bool                                                              $own     Whether the layer has a copy there.
	 * @return void
	 */
	private function record_hits( array &$hits, string $layer, string $intent, array $entries, string $path, bool $earlier, bool $own ): void {
		foreach ( $entries as $entry ) {
			$hit = $hits[ $layer ][ $intent ][ $entry ] ?? array(
				'earlier' => false,
				'own'     => false,
				'folder'  => false,
			);

			$hits[ $layer ][ $intent ][ $entry ] = array(
				'earlier' => $hit['earlier'] || $earlier,
				'own'     => $hit['own'] || $own,
				'folder'  => $hit['folder'] || $entry !== $path,
			);
		}
	}

	/**
	 * Throws for an entry that met nothing to act on.
	 *
	 * - A removed path needs an earlier layer's file.
	 * - An overridden path needs one too, and a file of the layer's own.
	 *
	 * @param array<string, array<string, array<string, array<string, bool>>>> $hits     What each entry met.
	 * @param \Closure                                                          $in_scope Whether an entry can be judged from these hits.
	 * @return void
	 * @throws DiscoveryException When an entry met nothing to act on.
	 */
	private function check_entries( array $hits, \Closure $in_scope ): void {
		foreach ( $hits as $layer => $intents ) {
			foreach ( $intents as $intent => $entries ) {
				foreach ( $entries as $entry => $hit ) {
					if ( ! $in_scope( (string) $entry ) ) {
						continue;
					}

					$reason = null;

					if ( 'override' === $intent && ! $hit['own'] ) {
						$reason = $hit['folder']
							? 'the layer has no file in that folder. Add one, or list the folder under `paths.remove`.'
							: 'the layer has no file there. Add one, or list the path under `paths.remove`.';
					} elseif ( ! $hit['earlier'] ) {
						$reason = $hit['folder'] ? 'no earlier layer has a file in that folder.' : 'no earlier layer has that file.';
					}

					if ( null === $reason ) {
						continue;
					}

					// An add-on's entry that met nothing is left out with an admin notice, and the site keeps running.
					if ( $this->is_left_out_on_conflict( $this->applied[ $layer ] ) ) {
						// The add-on's own file is used, so nothing of it was left out.
						if ( 'override' === $intent && $hit['own'] ) {
							continue;
						}

						$kind = 'override' === $intent ? 'override_empty' : 'nothing_earlier';

						$this->leave_out( $this->applied[ $layer ], $kind, array( (string) $entry, (string) $intent ) );
						continue;
					}

					throw DiscoveryException::layer_path_refused( \esc_html( (string) $layer ), \esc_html( (string) $intent ), \esc_html( (string) $entry ), \esc_html( $reason ) );
				}
			}
		}
	}

	/**
	 * Describes a module's hooks for a message: `init`, `init:20`, or the top level.
	 *
	 * @param array<int, array{0: string, 1: int}> $hooks The hooks, as {@see ModulesRepository::parse_hook_key()} returns them.
	 * @return string
	 */
	private static function describe_hooks( array $hooks ): string {
		if ( array() === $hooks ) {
			return 'the top level';
		}

		return '`' . \implode( '|', \array_map( static fn ( array $hook ): string => 10 === $hook[1] ? $hook[0] : $hook[0] . ':' . $hook[1], $hooks ) ) . '`';
	}
}
