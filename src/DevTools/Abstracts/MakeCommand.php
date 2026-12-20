<?php

/**
 * DevTools API: MakeCommand base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Abstracts;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\Kernel\Layers;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\DevTools\BootstrapFile;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\DeclarationResult;
use Zestry\WPToolkit\DevTools\Formatter;
use Zestry\WPToolkit\DevTools\ParentClass;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\DevTools\StubRenderer;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Path;

/**
 * MakeCommand class.
 *
 * The flow shared by every `wp zt make <type> <name>` subcommand. The
 * toolkit's own are in `src/DevTools/Make/`. A module's DevTools class lists
 * the ones it adds, in `get_make_commands()`.
 *
 * The command does these steps:
 *
 * - Read the project's zestry.json for its namespace.
 * - Render the type's stub with the name and title, plus the values {@see get_extra_values()} adds.
 * - Write the file into the type's conventional directory.
 * - Ask before it overwrites an existing file.
 *
 * A concrete subcommand supplies what makes it different:
 *
 * - Its stub filename.
 * - Its default destination directory.
 * - Optionally, extra placeholder values from flags or prompts.
 * Unlike `wp zt add`, the command does not touch the
 * module registry or copy toolkit source. It writes one new file with your
 * namespace filled in.
 */
abstract class MakeCommand extends Command {

	use WithFolderWalker;

	/**
	 * Parse errors in the files the command wrote, keyed by absolute path.
	 *
	 * @var array<string, string>
	 */
	private array $parse_errors = array();

	/**
	 * The layer the file goes into, from `--layer`, or null for the plugin itself.
	 *
	 * @var string|null
	 */
	private ?string $layer = null;

	/**
	 * Generate a new file from this type's stub.
	 *
	 * Run `wp zt init` in this plugin first. The command reads zestry.json for the
	 * namespace to fill into the generated file.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'send-welcome-email'. Becomes the filename
	 * (`{name}.php`) under the type's conventional directory.
	 *
	 *
	 * [--extends=<class>]
	 * : Extend your own intermediate abstract instead of the toolkit's base.
	 * The generated file then stubs the methods *that* class leaves abstract.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		if ( \count( $args ) < 1 ) {
			$this->error(
				'Usage: wp zt make ' . static::get_type() . ' <name>'
			);
			return;
		}

		// Accept a trailing ".php" on the command line and do not double it.
		$given = (string) \preg_replace( '/\.php$/', '', (string) $args[0] );
		$name  = $this->normalize_name( $given );

		// The name becomes a file path and is written into the generated code.
		if ( ! self::is_plain_name( $name ) ) {
			$this->error(
				\sprintf(
					'"%s" is not a name this command writes. Use letters, digits, - and _, with / between folders.',
					$this->plain( $given )
				)
			);

			return;
		}

		// The command warns with the reason, because the file that lands is not the
		// one that was asked for. Only the few types whose destination refuses a
		// name outright reach this. Everywhere else the name is written as given.
		if ( $name !== $given ) {
			$this->warning(
				\sprintf(
					'Writing "%s" rather than "%s": %s',
					$name,
					$given,
					$this->get_name_constraint()
				)
			);
		}

		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();

		try {
			$config = $this->with( ZestryConfig::class )->read( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		$problem = $this->set_layer( $assoc_args, $plugin_root );

		if ( null !== $problem ) {
			$this->error( $problem );
			return;
		}

		/*
		 * A stub imports from two namespaces. `namespace` is the plugin's own, and `copied`
		 * adds the `Core/` segment where toolkit source landed. `Copier` owns that segment,
		 * so no stub spells it out.
		 */
		$namespace = \rtrim( $config['namespace'], '\\' );

		// Checked before any prompt, and before a base module is added for the file.
		$own_stub = $this->get_stub();
		$own_stub = \path_is_absolute( $own_stub ) ? $own_stub : $this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/' . $own_stub );

		if ( ! \file_exists( $own_stub ) ) {
			$this->error( \sprintf( 'The stub of `make %1$s` is missing: %2$s.', static::get_type(), $own_stub ) );
			return;
		}

		$values = array(
			'namespace'        => $namespace,
			'copied_namespace' => Copier::get_target_namespace( $namespace ),
			'name'             => $name,
			'title'            => $this->with( StubRenderer::class )->to_title( $name ),
			'text_domain'      => self::get_text_domain( $config, $plugin_root ),
		);

		$values = \array_merge( $values, $this->get_extra_values( $name, $assoc_args ) );

		// Before --extends, which resolves against the base this may install.
		$this->ensure_base_installed( $namespace );

		$extends = $this->takes_shared_extends() ? $this->get_flag( $assoc_args, 'extends', null ) : null;
		$parent  = null;

		if ( null !== $extends ) {
			$parent = $this->get_parent_values( $extends, $namespace );

			// get_parent_values() reports the problem and stops. A bad parent is refused
			// before a file exists, because every way it is wrong shows up only at boot.
			if ( null === $parent ) {
				return;
			}

			$values = \array_merge( $values, $parent );
		}

		// A layer's composer.json maps its classes to its own lib/, whatever root the plugin's zestry.json names.
		$dir = $this->get_default_dir( null === $this->layer ? $config : \array_merge( $config, array( 'root' => ZestryConfig::ROOT ) ) );

		/*
		 * Once a parent is named, every type uses one shared stub. The type's own
		 * stub explains the base class it extends: which methods to override and what
		 * each default means. None of that is true of your own abstract class, which
		 * has already settled those.
		 */
		$stub = null === $parent ? $this->get_stub() : 'extends.php.stub';
		$stub = \path_is_absolute( $stub ) ? $stub : $this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/' . $stub );

		if ( ! \file_exists( $stub ) ) {
			$this->error( \sprintf( 'The stub of `make %1$s` is missing: %2$s.', static::get_type(), $stub ) );
			return;
		}

		$relative_path = ( null === $this->layer ? '' : $this->layer . '/' ) . $this->get_destination_path( $dir, $name );
		$destination   = Str::join_path( $plugin_root, $relative_path );

		try {
			$this->detect_collision( $plugin_root, $relative_path, $destination );
		} catch ( \InvalidArgumentException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		/*
		 * A stub is one file or a directory of files. Every type but `block` has one file,
		 * which resolves to an empty relative path, so the loop below writes the one destination.
		 */
		$files = \is_dir( $stub ) ? $this->get_stub_files( $stub, $assoc_args ) : array( '' );

		foreach ( $files as $relative_stub ) {
			$target = '' === $relative_stub ? $destination : $destination . '/' . $this->get_written_name( $relative_stub );

			if ( \is_file( $target ) && ! $this->confirm( 'File "' . $target . '" already exists. Overwrite it?', false ) ) {
				$this->log( 'Cancelled.' );
				return;
			}
		}

		$written = array();

		foreach ( $files as $relative_stub ) {
			$source = '' === $relative_stub ? $stub : $stub . '/' . $relative_stub;
			$target = '' === $relative_stub ? $destination : $destination . '/' . $this->get_written_name( $relative_stub );

			if ( ! \is_dir( \dirname( $target ) ) ) {
				\wp_mkdir_p( \dirname( $target ) );
			}

			if ( false === \file_put_contents( $target, $this->with( StubRenderer::class )->render( $source, $values ) ) ) {
				$this->error( 'Failed to write ' . $target );
				return;
			}

			$this->lint( $target );

			$written[] = $target;
		}

		/*
		 * This runs before after_write(), so a generated module is formatted before it is
		 * declared. declare_generated_module() can then format bootstrap.php knowing
		 * nothing else will touch it afterwards.
		 */
		$this->with( Formatter::class )->format( $plugin_root, $written );

		$this->after_write( $name, $plugin_root, $config );

		// A type that keeps existing files, such as `layer`, may have had nothing left to write.
		if ( array() === $written ) {
			$this->success( 'Nothing to write: every file of ' . $relative_path . ' exists.' );
			return;
		}

		$this->success(
			\count( $written ) > 1
				? \sprintf( 'Created %s (%d files)', $relative_path, \count( $written ) )
				: 'Created ' . $relative_path
		);
	}

	/**
	 * The toolkit base class a file of this type extends, or null.
	 *
	 * The class name is relative to the copied namespace, as a stub's own import
	 * writes it, for example `Modules\Fields\Field`. A generated file extends your copy,
	 * and your own abstract class extends it in turn.
	 *
	 * **Returning null makes `--extends` unavailable.** Three types return null:
	 *
	 * - `route`, which `Route::get()` builds and which extends nothing.
	 * - `view`, a template.
	 * - `page-view`, a template.
	 *
	 * @return string|null
	 */
	public function get_base_class(): ?string {
		return null;
	}

	/**
	 * Do anything the generated file needs beyond existing.
	 *
	 * The method runs once, after every file is written and before the success
	 * message. By default it does nothing.
	 *
	 * The module finds a discovered file as soon as it exists. Examples are an
	 * action, a route and a schedule.
	 *
	 * Only `module` overrides this. Nothing discovers a plain module, so it has
	 * to be declared.
	 *
	 * @param string                                                          $name        The local name given on the command line.
	 * @param string                                                          $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
	}

	/**
	 * Declare a generated class in your bootstrap.php.
	 *
	 * The `make` types that produce a Module call this: `module`, `activation` and
	 * `update-handler`. Only a declaration builds a module, so a generated file
	 * that is not declared never runs.
	 *
	 * @param string      $name        The name given on the command line.
	 * @param string      $plugin_root Absolute path to the consuming plugin's root.
	 * @param string|null $hook        The hook key to declare the class under, or null for a bare entry.
	 * @return void
	 */
	protected function declare_generated_module( string $name, string $plugin_root, ?string $hook = null ): void {
		$segments   = $this->get_name_segments( $name );
		$class_name = (string) \array_pop( $segments );

		// The class name uses the same split as the file's namespace, so a nested
		// module is declared under the namespace it declares.
		$class = $this->get_generated_namespace( $segments ) . '\\' . $class_name;

		// A layer's modules are declared in the layer's own bootstrap.php.
		$target = $this->get_target_root( $plugin_root );
		$file   = null === $this->layer ? 'bootstrap.php' : $this->layer . '/bootstrap.php';

		if ( ! $this->with( BootstrapFile::class )->exists( $target ) ) {
			$this->log( \sprintf( 'No %1$s found. Declare `%2$s` in %1$s so the plugin builds it.', $file, $class ) );

			return;
		}

		/*
		 * The plugin builds a declared module on every request, so a file that does not
		 * compile would take the site down. The method writes nothing to bootstrap.php
		 * and logs the reason. Declaring the class is one edit once the file parses.
		 */
		if ( array() !== $this->get_parse_errors() ) {
			$this->log( \sprintf( '`%1$s` is not declared: the generated file does not parse yet. Fix the file, then declare the class in %2$s.', $class, $file ) );

			return;
		}

		/*
		 * A module with no hook key is written bare, with the hook key shape commented
		 * above it, because nothing else shows that a hook key is where timing goes.
		 * A module that names a hook is written under its hook key, which is the only
		 * place the timing lives.
		 */
		$hint = null === $hook
			? "\t// '" . $this->with( RuntimePlugin::class )->get_loaded_hook( $plugin_root ) . "' => array( " . $class_name . "::class ),\n"
			: null;

		$result = $this->with( BootstrapFile::class )->declare_module( $target, $class, $hint, $hook );

		if ( DeclarationResult::Declared !== $result ) {
			return;
		}

		// Format the edited file for the reason a generated file is formatted. The
		// appended entry lands in your file and must not make your lint fail.
		$this->with( Formatter::class )->format( $plugin_root, array( \rtrim( $target, '/\\' ) . '/bootstrap.php' ) );

		$this->log(
			null === $hook
				? \sprintf( 'Declared `%1$s` in %2$s, so the plugin builds it.', $class, $file )
				: \sprintf( 'Declared `%1$s` in %2$s under `%3$s`.', $class, $file, $hook )
		);
	}

	/**
	 * Split a name into its namespace segments and class name.
	 *
	 * The method accepts either separator. You type a path, a namespace is what it means,
	 * and both name the same thing here.
	 *
	 * @param string $name The name given on the command line.
	 * @return string[] Namespace segments, the class name last.
	 */
	protected function get_name_segments( string $name ): array {
		$segments = \preg_split( '#[/\\\\]+#', \trim( $name, '/\\\\' ) );

		return false === $segments ? array() : \array_values( \array_filter( $segments, 'strlen' ) );
	}

	/**
	 * The namespace a generated module belongs to, given its leading segments.
	 *
	 * With `--layer`, `{namespace}` is the layer's, such as `Acme\Plugin\Extras`.
	 *
	 * The namespace is always under `{namespace}\Modules`, because PSR-4 ties a namespace to one
	 * directory and every module lives in one. `make module Services/Mailer`
	 * writes `{root}/Modules/Services/Mailer.php` declaring `{namespace}\Modules\Services`.
	 * Both come from the same name, so they cannot disagree.
	 *
	 * @param string[] $segments Leading segments of the given name, without the class name.
	 * @return string
	 */
	protected function get_generated_namespace( array $segments ): string {
		$namespace = $this->get_own_namespace() . '\\Modules';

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

	/**
	 * The namespace a generated class starts with: the plugin's, or its layer's.
	 *
	 * A layer's classes live in its own `lib/`, under the plugin's namespace and
	 * the layer's name, as `wp zt make layer` maps them.
	 *
	 * @return string Such as `Acme\Plugin` or `Acme\Plugin\Extras`.
	 */
	protected function get_own_namespace(): string {
		$config    = $this->with( ZestryConfig::class )->read( $this->with( ConsumerPlugin::class )->get_plugin_root() );
		$namespace = \rtrim( $config['namespace'], '\\' );

		return null === $this->layer ? $namespace : $this->with( ConsumerPlugin::class )->get_layer_namespace( $namespace, $this->layer );
	}

	/**
	 * The folder the file goes into: the plugin's, or its layer's.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string
	 */
	protected function get_target_root( string $plugin_root ): string {
		return null === $this->layer ? $plugin_root : Str::join_path( $plugin_root, $this->layer );
	}

	/**
	 * Whether this type can write into a layer with `--layer`.
	 *
	 * @return bool
	 */
	protected function supports_layers(): bool {
		return true;
	}

	/**
	 * Parse errors in the files this command wrote, keyed by path.
	 *
	 * {@see after_write()} reads them once every file is on disk. A type that registers
	 * what it generated can then decline, and the next request does not run a broken file.
	 *
	 * @return array<string, string>
	 */
	protected function get_parse_errors(): array {
		return $this->parse_errors;
	}

	/**
	 * The stub: a file, or a folder of files for a type that writes several.
	 *
	 * A relative path names one of this package's stubs, in `src/DevTools/stubs/`.
	 * A type of a plugin's own returns an absolute path to a stub of its own,
	 * such as `__DIR__ . '/stubs/report.php.stub'`.
	 *
	 * A stub is the file to write, with `{{placeholder}}` tokens. Every type
	 * gets these:
	 *
	 * - `{{namespace}}`: the plugin's namespace, from `zestry.json`;
	 * - `{{copied_namespace}}`: where the toolkit's classes were copied;
	 * - `{{name}}`: the name given on the command line;
	 * - `{{title}}`: that name as a label;
	 * - `{{text_domain}}`: the plugin's text domain.
	 *
	 * `get_extra_values()` adds the type's own.
	 *
	 * @return string
	 */
	abstract protected function get_stub(): string;

	/**
	 * The plugin-relative directory this type writes into by default.
	 *
	 * `$config` is the already-read zestry.json. Only the `module` type uses it, because
	 * its destination is `{$config['root']}/Modules`. Every other type ignores it,
	 * because zestry.json does not track per-module discovery roots.
	 *
	 * @param array{namespace: string, root: string} $config The project's zestry.json.
	 * @return string
	 */
	abstract protected function get_default_dir( array $config ): string;

	/**
	 * The name this type writes, given the name asked for.
	 *
	 * By default the name is the name as typed. For most types the filename *is* the
	 * identifier, and respelling it would register something other than what you asked for.
	 * A `post_type`, a taxonomy and a `meta_key` are database columns and stay as typed.
	 *
	 * Four types override this, because their destination refuses a name outright:
	 *
	 * - An ability and a block name are matched against `^[a-z0-9-]+$` by WordPress.
	 * - An admin page slug has to survive a URL.
	 * - A shared package is an npm workspace.
	 *
	 * A file written under the name as given fails at boot or at install. These
	 * types canonicalise the name and warn.
	 *
	 * @param string $name The local name given on the command line.
	 * @return string The name to write.
	 */
	protected function normalize_name( string $name ): string {
		return $name;
	}

	/**
	 * Why this type respelled the name, for the warning.
	 *
	 * {@see normalize_name()} calls this only when it changed the name, so only a type
	 * that overrides it needs one.
	 *
	 * @return string One clause, naming what refuses the original.
	 */
	protected function get_name_constraint(): string {
		return '';
	}

	/**
	 * Build the plugin-relative destination path for the generated file.
	 *
	 * The default is `{$dir}/{$name}.php`. Only `migration` overrides it, to
	 * prefix the filename with a timestamp so migrations run in authoring
	 * order.
	 *
	 * The stub placeholders still use the plain `$name`. A type whose stub is a
	 * directory returns a directory here.
	 *
	 * @param string $dir  The type's own destination directory.
	 * @param string $name The local name given on the command line.
	 * @return string The plugin-relative path, e.g. `resources/schedules/cleanup.php`.
	 */
	protected function get_destination_path( string $dir, string $name ): string {
		return \trim( $dir, '/\\' ) . '/' . $name . '.php';
	}

	/**
	 * Whether one file of a directory stub should be written.
	 *
	 * The method is called once per file, with its path relative to the stub
	 * directory. It returns true for everything by default.
	 *
	 * An override skips the files its flags did not ask for. `block` leaves out
	 * `render.php.stub` unless `--dynamic` was given, so a block never declares
	 * a file that was not written.
	 *
	 * @param string $relative_stub The stub file's path relative to the stub directory, e.g. `render.php.stub`.
	 * @param array  $assoc_args    WP-CLI's named arguments.
	 * @return bool
	 */
	protected function should_write( string $relative_stub, array $assoc_args ): bool {
		return true;
	}

	/**
	 * The filename a stub is written under, with its `.stub` suffix removed.
	 *
	 * Stubs carry the extension so tools in your toolchain skip them. Anything walking
	 * this package would type-check and lint a bare `index.tsx` under `stubs/`.
	 * `{{placeholder}}` tokens are not valid in most languages a stub is written in.
	 *
	 * @param string $relative_stub The stub file's path relative to the stub directory.
	 * @return string The path to write it to, relative to the destination.
	 */
	protected function get_written_name( string $relative_stub ): string {
		return (string) \preg_replace( '/\.stub$/', '', $relative_stub );
	}

	/**
	 * Gather any placeholder values beyond `namespace`/`name`/`title`.
	 *
	 * The method runs after the destination is resolved and before the stub is
	 * rendered. An override can prompt with `$this->ask()` only when the
	 * matching flag was not given.
	 *
	 * By default it adds nothing. See `MakeRoute`.
	 *
	 * @param string $name       The local name given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		return array();
	}

	/**
	 * Read a WP-CLI `--flag=value` argument, or a fallback when it was not given.
	 *
	 * A value is written into generated PHP and JavaScript. The method refuses a value
	 * holding a character that could end a string or a comment.
	 *
	 * @param array       $assoc_args WP-CLI's named arguments.
	 * @param string      $flag       The flag name, without the leading `--`.
	 * @param string|null $fallback   The value to use when the flag was not given.
	 * @return string|null
	 */
	protected function get_flag( array $assoc_args, string $flag, ?string $fallback ): ?string {
		if ( ! isset( $assoc_args[ $flag ] ) ) {
			return $fallback;
		}

		$value = (string) $assoc_args[ $flag ];

		// --extends names a class, so its backslashes are the one exception.
		if ( 'extends' === $flag ) {
			if ( 1 !== \preg_match( '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $value ) ) {
				$this->error( '--extends is not a class name. Give the class as Acme\\Plugin\\Fields\\Base, or its short name.' );

				return $fallback;
			}

			return $value;
		}

		if ( ! self::is_plain_value( $value ) ) {
			$this->error(
				\sprintf(
					'--%s holds a double quote, $, <, >, `, */ or control character, which would end the generated code. Give it without them, then edit the generated file.',
					$flag
				)
			);

			return $fallback;
		}

		return $value;
	}

	/**
	 * Prompt for a value that lands in the generated code, checked like a flag.
	 *
	 * An answer is typed like a flag and reaches the same stubs, so it gets the same check.
	 *
	 * @param string $label    The name the answer is reported under, as a flag would be.
	 * @param string $message  The prompt.
	 * @param string $fallback The value used when nothing is typed.
	 * @return string
	 */
	protected function ask_value( string $label, string $message, string $fallback ): string {
		$answer = $this->ask( $message, $fallback );

		if ( self::is_plain_value( $answer ) ) {
			return $answer;
		}

		$this->error( \sprintf( 'The answer for %s holds a double quote, $, <, >, `, */ or control character, which would end the generated code. Give it without them, then edit the generated file.', $label ) );

		return $fallback;
	}

	/**
	 * Check the destination for a conflict that would prevent writing to it.
	 *
	 * The check covers filesystem conflicts only: the destination exists as a directory, or
	 * an ancestor exists as a file. An existing destination *file* is not a
	 * collision, because the overwrite prompt handles it.
	 *
	 * A subcommand with more naming rules overrides this and checks them. It then
	 * calls the parent implementation.
	 *
	 * `MakeCliCommand` adds the leaf/namespace rule for command names.
	 * {@see \Zestry\WPToolkit\Modules\CLI\CLI} enforces that rule.
	 *
	 * @param string $plugin_root   Absolute path to the consuming plugin's root.
	 * @param string $relative_path The plugin-relative destination path, for error messages.
	 * @param string $destination   Absolute path the new file would be written to.
	 * @return void
	 * @throws \InvalidArgumentException When the destination conflicts with an existing directory or file.
	 */
	protected function detect_collision( string $plugin_root, string $relative_path, string $destination ): void {
		if ( \is_dir( $destination ) ) {
			throw new \InvalidArgumentException( 'Cannot create "' . \esc_html( $relative_path ) . '" -- a directory already exists at that path.' );
		}

		$directory = \dirname( $destination );

		while ( ! \is_dir( $directory ) ) {
			if ( \is_file( $directory ) ) {
				throw new \InvalidArgumentException( 'Cannot create "' . \esc_html( $relative_path ) . '" -- "' . \esc_html( $directory ) . '" already exists as a file, not a directory.' );
			}

			$parent = \dirname( $directory );
			if ( $parent === $directory ) {
				break;
			}

			$directory = $parent;
		}
	}

	/**
	 * Whether `--extends` is this command's to interpret, or the base's.
	 *
	 * True everywhere but `abstract`, which uses the same flag for something of
	 * its own. A discovered file extends its type's base or a subclass of it.
	 *
	 * An abstract may extend anything and writes a named class, not the shared
	 * anonymous one. Returning false leaves the flag for {@see
	 * get_extra_values()} to read.
	 *
	 * @return bool
	 */
	protected function takes_shared_extends(): bool {
		return true;
	}

	/**
	 * Make sure the module whose base class this file will extend is here.
	 *
	 * A generated file names its base class in a `use` line. Without this check,
	 * `make page` in a plugin without `add admin-pages` wrote a file importing
	 * three classes that do not exist.
	 *
	 * PHP imports are lazy, so the file parses, lints clean, and lands in a
	 * directory no module walks. It does nothing until you add the module.
	 *
	 * The method offers the install and does not force it. `--yes` answers the offer, as it
	 * answers the overwrite prompt, so an unattended run installs what the file needs.
	 *
	 * @param string $root The plugin's namespace root.
	 * @return void
	 */
	private function ensure_base_installed( string $root ): void {
		$base = $this->get_base_class();

		if ( null === $base ) {
			return;
		}

		$class = Copier::get_target_namespace( $root ) . '\\' . $base;

		if ( \class_exists( $class ) ) {
			return;
		}

		$module = $this->get_module_providing( $base );

		if ( null === $module ) {
			$this->warning(
				\sprintf( 'This plugin has no %s, which the file about to be written extends.', $class )
			);

			return;
		}

		$confirmed = $this->confirm(
			\sprintf(
				'This plugin has no %s, which the file about to be written extends. Add the "%s" module first?',
				$class,
				$module
			),
			false
		);

		if ( ! $confirmed ) {
			// The message names the class again. The prompt above scrolls away, and
			// this is the line you come back to when the file does nothing.
			$this->warning(
				\sprintf(
					'Writing it anyway, but this plugin has no %s. Run `wp zt add %s` before it can do anything.',
					$class,
					$module
				)
			);

			return;
		}

		$this->add_module( $module );
	}

	/**
	 * The registry name of the module that owns a base class.
	 *
	 * The method matches the namespace the two share. `Modules\Fields\Field` is the
	 * base and `Modules\Fields\Fields` is the module, so `Modules\Fields` answers for both.
	 * The registry is the one source, so a module that moves takes its answer with it.
	 *
	 * @param string $base The base class, relative to the copied namespace.
	 * @return string|null The module's registry name, or null when nothing owns it.
	 */
	private function get_module_providing( string $base ): ?string {
		$registry = Copier::normalize_registry(
			require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' )
		);

		$wanted = $this->get_declaring_namespace( $base );

		foreach ( $registry as $name => $entry ) {
			if ( $this->get_declaring_namespace( Copier::get_relative_class( $entry['source'] ) ) === $wanted ) {
				return $name;
			}
		}

		return null;
	}

	/**
	 * Everything before a class name's last segment.
	 *
	 * @param string $class_name The class name.
	 * @return string
	 */
	private function get_declaring_namespace( string $class_name ): string {
		$position = \strrpos( $class_name, '\\' );

		return false === $position ? '' : \substr( $class_name, 0, $position );
	}

	/**
	 * Run `wp zt add <name>` from inside this command.
	 *
	 * The method runs the real command and does not copy what it does. The
	 * command does four things:
	 *
	 * - Resolves the module's dependencies.
	 * - Rewrites every namespace.
	 * - Declares the module in bootstrap.php.
	 * - Records the hashes `update` reads later.
	 *
	 * @param string $module The module's registry name.
	 * @return void
	 */
	private function add_module( string $module ): void {
		$command = require $this->with( Path::class )->get_plugin_path( 'resources/commands/add.php' );

		$this->get_plugin()->wire( $command );

		// The method answers the prompt and does not ask it again. You already answered
		// the question that led here, and a dependency is not a second decision.
		// With --layer, the module is declared in the layer, as `wp zt add --layer` declares it.
		$assoc_args = null === $this->layer ? array( 'yes' => true ) : array(
			'yes'   => true,
			'layer' => $this->layer,
		);

		$command->set_arguments( array( $module ), $assoc_args );
		$command->handle( array( $module ), $assoc_args );
	}

	/**
	 * Resolve `--extends`, refuse it if it cannot work, and describe it to the stub.
	 *
	 * The method settles everything before a file is written. Each way `--extends`
	 * can be wrong surfaces at boot and not here:
	 *
	 * - A wrong base throws a DiscoveryException on every request.
	 * - A final class is a fatal error as soon as the file is read.
	 *
	 * @param string $requested The value given for --extends.
	 * @param string $root      The plugin's namespace root.
	 * @return array<string, string>|null The stub's parent values, or null once the reason has been reported.
	 */
	private function get_parent_values( string $requested, string $root ): ?array {
		$base = $this->get_base_class();

		if ( null === $base ) {
			$this->error(
				\sprintf( '`%s` does not take --extends: it does not generate a class that extends anything.', static::get_type() )
			);

			return null;
		}

		try {
			$parent = $this->resolve_parent( $requested, $root );

			$this->with( ParentClass::class )->assert_usable( $parent, Copier::get_target_namespace( $root ) . '\\' . $base );
		} catch ( \InvalidArgumentException $exception ) {
			$this->error( $exception->getMessage() );

			return null;
		}

		$methods = $this->with( ParentClass::class )->get_abstract_methods( $parent );

		if ( '' === $methods ) {
			// This is not a failure, but the command says so. A parent leaving nothing
			// abstract generates an empty class, which is correct and rarely expected.
			$this->log( \sprintf( '"%s" leaves no methods abstract, so the generated file overrides nothing.', $parent ) );
		}

		return array(
			'parent_fqn'       => $parent,
			'parent'           => ( new \ReflectionClass( $parent ) )->getShortName(),
			'abstract_methods' => $methods,
			'type'             => static::get_type(),
		);
	}

	/**
	 * Read `--layer`, and say why it cannot be used.
	 *
	 * The layer is a folder inside the plugin, as `wp zt make layer` writes it.
	 * `base` names the plugin itself.
	 *
	 * @param array  $assoc_args  WP-CLI's named arguments.
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string|null The problem, or null when the flag is usable or absent.
	 */
	private function set_layer( array $assoc_args, string $plugin_root ): ?string {
		$this->layer = null;

		if ( ! isset( $assoc_args['layer'] ) || Layers::BASE === $assoc_args['layer'] ) {
			return null;
		}

		$layer = (string) $assoc_args['layer'];

		if ( ! $this->supports_layers() ) {
			return \sprintf( '`make %s` writes nothing a layer holds, so it takes no --layer.', static::get_type() );
		}

		$problem = $this->with( ConsumerPlugin::class )->get_layer_problem( $layer, $plugin_root );

		if ( null === $problem ) {
			$this->layer = $layer;
		}

		return $problem;
	}

	/**
	 * Find the class `--extends` names, in the layer's namespace first.
	 *
	 * @param string $requested The value given for --extends.
	 * @param string $root      The plugin's namespace root.
	 * @return string The class name.
	 * @throws \InvalidArgumentException When no class answers to the name.
	 */
	private function resolve_parent( string $requested, string $root ): string {
		if ( null !== $this->layer ) {
			try {
				return $this->with( ParentClass::class )->resolve( $requested, $this->get_own_namespace() );
			} catch ( \InvalidArgumentException $exception ) {
				unset( $exception );
			}
		}

		return $this->with( ParentClass::class )->resolve( $requested, $root );
	}

	/**
	 * Check that a generated file parses, and report when it does not.
	 *
	 * A stub is a template, and an edit can turn it into something PHP refuses to compile.
	 * That happened when the module stub grew an `ABSPATH` guard above its `namespace`.
	 * Every test that asserted on the file's *contents* passed, and the fatal error
	 * appeared when a plugin loaded the file.
	 *
	 * The method runs `php -l` and does not tokenize in-process.
	 * `token_get_all( ..., TOKEN_PARSE )` raises only on a parse error and
	 * accepts a misplaced `namespace`, which is a compile error.
	 *
	 * @param string $file Absolute path to a just-written file.
	 * @return void
	 */
	private function lint( string $file ): void {
		if ( 'php' !== \strtolower( (string) \pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
			return;
		}

		// Many shared hosts disable `exec()`. Nothing else here can compile a
		// file, so the check is skipped and not faked.
		if ( ! \function_exists( 'exec' ) || \in_array( 'exec', \array_map( 'trim', \explode( ',', (string) \ini_get( 'disable_functions' ) ) ), true ) ) {
			return;
		}

		$output = array();
		$status = 0;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		\exec( \escapeshellcmd( PHP_BINARY ) . ' -l ' . \escapeshellarg( $file ) . ' 2>&1', $output, $status );

		if ( 0 === $status ) {
			return;
		}

		$message = \trim( \implode( ' ', $output ) );

		$this->parse_errors[ $file ] = $message;

		$this->warning( 'Generated file does not parse: ' . $file );
		$this->warning( $message );
	}

	/**
	 * Every `.stub` file in a stub directory, in a deterministic order.
	 *
	 * The method walks the directory, so adding a file to a stub directory is all it takes
	 * to generate it. Nesting is kept, and the walker's own pruning applies. A `_notes.stub`
	 * can sit beside real stubs without being written.
	 *
	 * @param string $stub_dir   Absolute path to the stub directory.
	 * @param array  $assoc_args WP-CLI's named arguments, for should_write().
	 * @return string[] Stub paths relative to $stub_dir.
	 */
	private function get_stub_files( string $stub_dir, array $assoc_args ): array {
		$files = array();

		foreach ( $this->walk_folder( $stub_dir, array( 'stub' ), 0 ) as $relative_stub ) {
			if ( $this->should_write( $relative_stub, $assoc_args ) ) {
				$files[] = $relative_stub;
			}
		}

		return $files;
	}

	/**
	 * The `wp zt make <type>` word this subcommand registers under.
	 *
	 * The DevTools register the subcommand as `wp zt make` followed by this word.
	 * Two types with one word are refused.
	 *
	 * @return string
	 */
	abstract public static function get_type(): string;

	/**
	 * The text domain a generated file's translatable strings carry.
	 *
	 * The domain is the plugin's directory name when `zestry.json` records
	 * none. WordPress loads a plugin's translations under that name, and the
	 * slug defaults to it.
	 *
	 * The domain is never the generated file's own name. A page called
	 * `settings` would get strings translated under a `settings` domain, which
	 * nothing loads.
	 *
	 * @param array{namespace: string, root: string, text_domain?: string} $config      The project's zestry.json.
	 * @param string                                                       $plugin_root Absolute path to the plugin root.
	 * @return string
	 */
	protected static function get_text_domain( array $config, string $plugin_root ): string {
		return $config['text_domain'] ?? \basename( \rtrim( $plugin_root, '/\\' ) );
	}

	/**
	 * Whether a name is plain: letters, digits, `-` and `_`, joined by `/` or `\`.
	 *
	 * @param string $name A name given on the command line.
	 * @return bool
	 */
	private static function is_plain_name( string $name ): bool {
		return 1 === \preg_match( '#^[A-Za-z0-9_][A-Za-z0-9_-]*(?:[/\\\\][A-Za-z0-9_][A-Za-z0-9_-]*)*$#', $name );
	}

	/**
	 * Whether a flag's value can sit inside a string or a comment of generated code.
	 *
	 * @param string $value A flag's value.
	 * @return bool
	 */
	private static function is_plain_value( string $value ): bool {
		return 1 !== \preg_match( '#["$<>`\x00-\x1f\x7f]|\*/#', $value );
	}
}
