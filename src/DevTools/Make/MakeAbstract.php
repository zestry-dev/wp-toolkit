<?php

/**
 * DevTools command: `wp zt make abstract`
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
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\DevToolsMap;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\ParentClass;
use Zestry\WPToolkit\DevTools\ZestryConfig;

/**
 * `wp zt make abstract <name>`: generates an abstract class that files of one kind extend.
 */
final class MakeAbstract extends MakeCommand {

	/**
	 * Generate an intermediate abstract of your own.
	 *
	 * Requires `wp zt init` to have already run in this plugin. The file lands in
	 * `lib/Abstracts/`, the first place `--extends=` looks. Afterwards
	 * `make field acme-rating --extends=EntityField` finds the abstract by its
	 * bare name.
	 *
	 * ## WHAT TO EXTEND
	 *
	 * `--for=<type>` extends the base class of that `make` type. An abstract for
	 * fields is `--for=field`.
	 *
	 * `--extends=<class>` extends one of your own classes, which layers a second
	 * abstract onto the first.
	 *
	 * With neither flag, the abstract extends nothing and is a plain abstract
	 * class. It can hold something shared that is not a discovered file.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The class name, e.g. 'EntityField'. It becomes the filename
	 * (`{name}.php`) and the class name, so give it exactly as it should appear
	 * after `abstract class`. Qualify it to group: `Fields/EntityField` writes
	 * `Abstracts/Fields/EntityField.php`.
	 *
	 * [--for=<type>]
	 * : Extend the base class files of this `make` type return, e.g. `field`,
	 * `post-type`, `ability`.
	 *
	 * [--extends=<class>]
	 * : Extend one of your own abstracts instead. A bare name is looked for in your
	 * `Abstracts` namespace.
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--layer=<name>]
	 * : Write the class into a layer's `lib/Abstracts/`, under the layer's
	 * namespace, such as `Acme\Plugin\Extras\Abstracts`. `wp zt make layer` sets
	 * the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # An abstract every post type file will extend.
	 *     $ wp zt make abstract EntityPostType --for=post-type
	 *     Success: Created lib/Abstracts/EntityPostType.php
	 *
	 *     # Layered onto that one.
	 *     $ wp zt make abstract CuratedPostType --extends=EntityPostType
	 *     Success: Created lib/Abstracts/CuratedPostType.php
	 *
	 *     # Shared by something that is not a discovered file.
	 *     $ wp zt make abstract Importer
	 *     Success: Created lib/Abstracts/Importer.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	/**
	 * An abstract extends whatever it is told to, so there is no fixed base.
	 *
	 * Null also keeps `ensure_base_installed()` quiet. What this file needs
	 * installed depends on `--for`, and the command checks that there instead.
	 *
	 * @return string|null
	 */
	public function get_base_class(): ?string {
		return null;
	}

	/**
	 * Fill in the class name, and whatever it is being told to extend.
	 *
	 * @param string $name       The class name given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$segments = $this->get_name_segments( $name );

		$values = array(
			'class_name'      => (string) \array_pop( $segments ),
			'class_namespace' => $this->get_abstract_namespace( $segments ),
			'type'            => (string) $this->get_flag( $assoc_args, 'for', '<type>' ),
			'parent_import'   => '',
			'extends'         => '',
		);

		return \array_merge( $values, $this->get_inheritance( $assoc_args ) );
	}

	protected function get_stub(): string {
		return 'abstract.php.stub';
	}

	/**
	 * The project's own `Abstracts` directory, read from zestry.json.
	 *
	 * This is the first place `--extends=` looks. A generated abstract is
	 * found by its bare name without anyone being told where to put it.
	 *
	 * @param array{namespace: string, root: string} $config The project's zestry.json.
	 * @return string
	 */
	protected function get_default_dir( array $config ): string {
		return \trim( $config['root'], '/\\' ) . '/Abstracts';
	}

	/**
	 * `--extends` means something of this command's own here.
	 *
	 * Everywhere else, `--extends` points a discovered file at a subclass of its
	 * type's base, and the shared `extends.php.stub` renders it. An abstract may
	 * extend anything and is a named class. It reads the flag itself in
	 * {@see get_extra_values()}.
	 *
	 * @return bool
	 */
	protected function takes_shared_extends(): bool {
		return false;
	}

	/**
	 * Nothing to declare: an abstract is reached by being extended.
	 *
	 * @param string                                                          $name        The class name given on the command line.
	 * @param string                                                          $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		$this->log(
			\sprintf( 'Point a file at it with `wp zt make <type> <name> --extends=%s`.', \basename( \str_replace( '\\', '/', $name ) ) )
		);
	}

	/**
	 * What this abstract extends, as the import line and the `extends` clause.
	 *
	 * `--for` names a `make` type and asks that command for its own base. The
	 * type-to-base map stays where it is and is not copied here. `--extends`
	 * names a class directly and goes through the resolution that every other
	 * type's `--extends` uses.
	 *
	 * @param array $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	private function get_inheritance( array $assoc_args ): array {
		$for     = $this->get_flag( $assoc_args, 'for', null );
		$extends = $this->get_flag( $assoc_args, 'extends', null );

		if ( null !== $for && null !== $extends ) {
			$this->error( 'Give --for or --extends, not both: they are two ways of naming one parent.' );

			return array();
		}

		if ( null === $for && null === $extends ) {
			// A plain abstract class. Nothing to import, nothing to extend.
			return array();
		}

		$root = \rtrim( $this->with( ZestryConfig::class )->read( $this->with( ConsumerPlugin::class )->get_plugin_root() )['namespace'], '\\' );

		$parent = null !== $for
			? $this->get_base_of_type( $for, $root )
			: $this->resolve_own_class( (string) $extends, $root );

		if ( null === $parent ) {
			return array();
		}

		return array(
			'parent_import' => "\nuse " . $parent . ";\n",
			'extends'       => ' extends ' . \substr( (string) \strrchr( '\\' . $parent, '\\' ), 1 ),
		);
	}

	/**
	 * The copied base class files of a `make` type return.
	 *
	 * @param string $type The `make` type, e.g. `field`.
	 * @param string $root The plugin's namespace root.
	 * @return string|null The class name, or null once the reason has been reported.
	 */
	private function get_base_of_type( string $type, string $root ): ?string {
		try {
			$commands = $this->with( DevToolsMap::class )->get_make_commands( $this->with( ConsumerPlugin::class )->get_plugin_root() );
		} catch ( \RuntimeException $exception ) {
			$this->warning( $exception->getMessage() . ' Only the toolkit\'s own `make` types are read.' );
			$commands = $this->with( DevToolsMap::class )->get_make_commands( null );
		}

		if ( ! isset( $commands[ $type ] ) ) {
			$this->error( \sprintf( 'There is no `make %s`, so it has no base class to extend.', $type ) );

			return null;
		}

		$base = ( new $commands[ $type ]() )->get_base_class();

		if ( null === $base ) {
			$this->error(
				\sprintf( '`make %s` does not generate a class that extends anything, so there is nothing to extend.', $type )
			);

			return null;
		}

		return Copier::get_target_namespace( $root ) . '\\' . $base;
	}

	/**
	 * One of the plugin's own classes, named by `--extends`.
	 *
	 * @param string $requested The value given for --extends.
	 * @param string $root    The plugin's namespace root.
	 * @return string|null The class name, or null once the reason has been reported.
	 */
	private function resolve_own_class( string $requested, string $root ): ?string {
		try {
			$parent = $this->with( ParentClass::class )->resolve( $requested, $root );

			// An abstract may extend anything, so there is no base to hold it to.
			// This checks only what would be a fatal in the file about to be written.
			$this->with( ParentClass::class )->assert_usable( $parent, $parent );
		} catch ( \InvalidArgumentException $exception ) {
			$this->error( $exception->getMessage() );

			return null;
		}

		return $parent;
	}

	/**
	 * The namespace an abstract belongs to, given its leading name segments.
	 *
	 * @param string[] $segments Leading segments of the given name, without the class name.
	 * @return string
	 */
	private function get_abstract_namespace( array $segments ): string {
		$namespace = $this->get_own_namespace() . '\\Abstracts';

		foreach ( $segments as $segment ) {
			if ( 1 !== \preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $segment ) ) {
				$this->error(
					\sprintf( '"%s" is not a valid namespace segment, so PSR-4 cannot map it to a directory.', $segment )
				);
			}

			$namespace .= '\\' . $segment;
		}

		return $namespace;
	}

	public static function get_type(): string {
		return 'abstract';
	}
}
