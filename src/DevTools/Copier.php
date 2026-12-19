<?php

/**
 * DevTools: copy-and-rewrite engine
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * Copies toolkit source into your project, rewriting its namespace and text domain.
 *
 * This is the mechanism the whole DevTools package exists for. Your plugin does
 * not require `wp-toolkit` as a runtime dependency. `wp zt init` and
 * `wp zt add` (see the `resources/commands/` directory next to devtool.php)
 * copy the toolkit's PHP source into your project.
 *
 * The copy rewrites every `namespace Zestry\WPToolkit\...;` declaration and
 * `use Zestry\WPToolkit\...;` import to your namespace. It rewrites every
 * `'zestry-toolkit'` text-domain string literal to your text domain. The copied
 * code becomes your plugin's own code, not a dependency it imports.
 *
 * Both rewrites parse each file with `token_get_all()`, not a blind `str_replace()`.
 * The namespace rewrite never touches a string literal or comment that contains
 * the text `Zestry\WPToolkit`. The text-domain rewrite changes only a standalone
 * string token whose content is exactly `wp-toolkit`, not a substring of another string.
 */
class Copier extends Module {

	/**
	 * The segment that separates copied source from your own code.
	 *
	 * Every file this class writes lands under it, for example
	 * `lib/Core/Kernel/` and `lib/Core/Modules/Ajax/`. `wp zt make` writes
	 * beside it, in `lib/Modules/` and `lib/Abstracts/`.
	 *
	 * The path therefore answers whether `wp zt update` may replace a file.
	 * PSR-4 puts the same segment in the namespace, so every use site shows the
	 * answer.
	 *
	 * The segment exists only in your plugin, where the two kinds of code meet.
	 * The copy adds it on the way out, and the source does not carry it.
	 * {@see get_target_namespace()} and {@see get_target_root()} are the only two
	 * places that know the word.
	 */
	public const COPIED_SEGMENT = 'Core';

	/**
	 * The namespace prefix every copied file is written under before rewriting.
	 */
	private const SOURCE_NAMESPACE = 'Zestry\\WPToolkit';

	/**
	 * The text domain every copied file's translation calls use before rewriting.
	 */
	private const SOURCE_TEXT_DOMAIN = 'zestry-toolkit';

	/**
	 * Copy a directory recursively, rewriting the namespace and text domain of every `.php` file.
	 *
	 * @param string      $source              Absolute path to the source directory.
	 * @param string      $destination         Absolute path to the destination directory.
	 * @param string      $target_namespace    The namespace to rewrite `Zestry\WPToolkit` to in every copied PHP file.
	 * @param string|null $target_text_domain  The text domain to rewrite `wp-toolkit` to, or null to leave text-domain strings untouched.
	 * @return array<string, string> Every file written, as destination path => sha256 of what was written.
	 * @throws \InvalidArgumentException When the source directory does not exist.
	 * @throws \RuntimeException When the destination directory cannot be created.
	 */
	public function copy_directory( string $source, string $destination, string $target_namespace, ?string $target_text_domain = null ): array {
		if ( ! \is_dir( $source ) ) {
			throw new \InvalidArgumentException( 'Source directory does not exist: ' . \esc_html( $source ) );
		}

		if ( ! \is_dir( $destination ) && ! \wp_mkdir_p( $destination ) ) {
			// An I/O failure, not a bad argument: copy_file() reports the
			// byte-identical condition as \RuntimeException, as does
			// Path::get_upload_path().
			throw new \RuntimeException( 'Could not create destination directory: ' . \esc_html( $destination ) );
		}

		$written = array();

		foreach ( $this->collect_files( $source, $destination ) as $source_path => $destination_path ) {
			$written += $this->copy_file( $source_path, $destination_path, $target_namespace, $target_text_domain );
		}

		return $written;
	}

	/**
	 * What copying a directory would write, without writing any of it.
	 *
	 * This is the read-only twin of {@see copy_directory()} and uses the same
	 * keys. `wp zt update` compares the output of the current toolkit with the
	 * manifest's record of the last copy, without touching your files.
	 *
	 * Both methods share {@see collect_files()}, so their keys cannot drift. A
	 * traversal difference would report files as new or missing.
	 *
	 * @param string      $source             Absolute path to the source directory.
	 * @param string      $destination        Absolute path a copy would write to.
	 * @param string      $target_namespace   The namespace to rewrite `Zestry\WPToolkit` to.
	 * @param string|null $target_text_domain The text domain to rewrite `wp-toolkit` to, or null to leave them untouched.
	 * @return array<string, string> Destination path => sha256 of what a copy would write there.
	 * @throws \InvalidArgumentException When the source directory does not exist.
	 */
	public function render_directory( string $source, string $destination, string $target_namespace, ?string $target_text_domain = null ): array {
		if ( ! \is_dir( $source ) ) {
			throw new \InvalidArgumentException( 'Source directory does not exist: ' . \esc_html( $source ) );
		}

		return \array_map(
			static function ( string $contents ): string {
				return \hash( 'sha256', $contents );
			},
			$this->render_contents( $source, $destination, $target_namespace, $target_text_domain )
		);
	}

	/**
	 * What copying a file or a directory would write, file by file.
	 *
	 * These are the contents behind the hashes of {@see render_directory()}. A caller
	 * uses them to show what would change, not only that something would.
	 *
	 * @param string      $source             Absolute path to the source file or directory.
	 * @param string      $destination        Absolute path a copy would write to.
	 * @param string      $target_namespace   The namespace to rewrite `Zestry\WPToolkit` to.
	 * @param string|null $target_text_domain The text domain to rewrite `wp-toolkit` to, or null to leave them untouched.
	 * @return array<string, string> Destination path => what a copy would write there.
	 * @throws \InvalidArgumentException When the source does not exist.
	 */
	public function render_contents( string $source, string $destination, string $target_namespace, ?string $target_text_domain = null ): array {
		if ( ! \is_dir( $source ) ) {
			return array( $destination => $this->render( $source, $target_namespace, $target_text_domain ) );
		}

		$rendered = array();

		foreach ( $this->collect_files( $source, $destination ) as $source_path => $destination_path ) {
			$rendered[ $destination_path ] = $this->render( $source_path, $target_namespace, $target_text_domain );
		}

		return $rendered;
	}

	/**
	 * Copy one file, rewriting the namespace and text domain when it is a `.php` file.
	 *
	 * @param string      $source             Absolute path to the source file.
	 * @param string      $destination        Absolute path to the destination file.
	 * @param string      $target_namespace   The namespace to rewrite `Zestry\WPToolkit` to, if this is a PHP file.
	 * @param string|null $target_text_domain The text domain to rewrite `wp-toolkit` to, or null to leave text-domain strings untouched.
	 * @return array<string, string> The one file written, as destination path => sha256 of what was written.
	 * @throws \InvalidArgumentException When the source file does not exist.
	 * @throws \RuntimeException When the file cannot be copied.
	 */
	public function copy_file( string $source, string $destination, string $target_namespace, ?string $target_text_domain = null ): array {
		$rendered = $this->render( $source, $target_namespace, $target_text_domain );

		$destination_dir = \dirname( $destination );
		if ( ! \is_dir( $destination_dir ) && ! \wp_mkdir_p( $destination_dir ) ) {
			throw new \RuntimeException( 'Could not create destination directory: ' . \esc_html( $destination_dir ) );
		}

		if ( false === \file_put_contents( $destination, $rendered ) ) {
			throw new \RuntimeException( \sprintf( 'Failed to copy "%s" to "%s".', \esc_html( $source ), \esc_html( $destination ) ) );
		}

		return array( $destination => \hash( 'sha256', $rendered ) );
	}

	/**
	 * Return what copying one source file would write, without writing it.
	 *
	 * The rewrites make a copied file differ from its source. Comparing your
	 * file with this package's own would report every file as changed.
	 * Rendering first lets `wp zt update` ask two separate questions.
	 *
	 * Did the file on disk drift from what was copied? Then you edited it. Did
	 * this rendering drift from what was recorded?
	 *
	 * Then upstream changed it.
	 *
	 * The method returns a non-PHP file byte for byte. Neither rewrite applies, and a
	 * stub or a JSON file must not go through `token_get_all()`.
	 *
	 * @param string      $source             Absolute path to the source file.
	 * @param string      $target_namespace   The namespace to rewrite `Zestry\WPToolkit` to, if this is a PHP file.
	 * @param string|null $target_text_domain The text domain to rewrite `wp-toolkit` to, or null to leave text-domain strings untouched.
	 * @return string The bytes a copy would write.
	 * @throws \InvalidArgumentException When the source file does not exist or cannot be read.
	 */
	public function render( string $source, string $target_namespace, ?string $target_text_domain = null ): string {
		if ( ! \is_file( $source ) ) {
			throw new \InvalidArgumentException( 'Source file does not exist: ' . \esc_html( $source ) );
		}

		$code = \file_get_contents( $source );

		if ( false === $code ) {
			throw new \InvalidArgumentException( 'Source file could not be read: ' . \esc_html( $source ) );
		}

		if ( 'php' !== \pathinfo( $source, PATHINFO_EXTENSION ) ) {
			return $code;
		}

		$code = $this->rewrite_namespace( $code, $target_namespace );

		return null === $target_text_domain ? $code : $this->rewrite_text_domain( $code, $target_text_domain );
	}

	/**
	 * List every module to copy for the requested names, including transitive dependencies.
	 *
	 * @param string[]                                       $requested Registry keys the caller asked for.
	 * @param array<string, array{source: string, depends: string[]}> $registry As returned by requiring registry.php.
	 * @return string[] Every registry key to copy, each appearing once, dependencies before dependents.
	 * @throws \InvalidArgumentException When a requested or depended-on name is not in the registry.
	 */
	public function resolve_dependencies( array $requested, array $registry ): array {
		$resolved = array();

		foreach ( $requested as $name ) {
			$this->resolve_one( $name, $registry, $resolved );
		}

		return \array_keys( $resolved );
	}

	/**
	 * Add one module and its dependencies to the resolved set, depth first.
	 *
	 * @param string                                                $name     Registry key to resolve.
	 * @param array<string, array{source: string, depends: string[]}>  $registry As returned by requiring registry.php.
	 * @param array<string, true>                                   $resolved Accumulator; mutated in place, keyed by name to de-duplicate and preserve dependency-first order.
	 * @return void
	 * @throws \InvalidArgumentException When $name is not in the registry.
	 */
	private function resolve_one( string $name, array $registry, array &$resolved ): void {
		if ( isset( $resolved[ $name ] ) ) {
			return;
		}

		if ( ! isset( $registry[ $name ] ) ) {
			throw new \InvalidArgumentException( 'Unknown module: ' . \esc_html( $name ) );
		}

		foreach ( $registry[ $name ]['depends'] as $dependency ) {
			$this->resolve_one( $dependency, $registry, $resolved );
		}

		$resolved[ $name ] = true;
	}

	/**
	 * Every file under a source directory, paired with where it would land.
	 *
	 * The result is a flat list. `copy_file()` creates the intermediate directories
	 * a path needs, so this method does not.
	 *
	 * @param string $source      Absolute path to the source directory.
	 * @param string $destination Absolute path the directory maps to.
	 * @return array<string, string> Source file path => destination file path.
	 */
	private function collect_files( string $source, string $destination ): array {
		$files   = array();
		$entries = \array_diff( (array) \scandir( $source ), array( '.', '..' ) );

		foreach ( $entries as $entry ) {
			$source_path      = $source . '/' . $entry;
			$destination_path = $destination . '/' . $entry;

			if ( \is_dir( $source_path ) ) {
				$files += $this->collect_files( $source_path, $destination_path );
				continue;
			}

			$files[ $source_path ] = $destination_path;
		}

		return $files;
	}

	/**
	 * Rewrite every `Zestry\WPToolkit\...` name in a PHP file to a target namespace.
	 *
	 * The method rewrites the three ways executable code can name a class:
	 *
	 * - The file's own `namespace` declaration.
	 * - Each `use` import.
	 * - A name written in full where it is used, such as
	 *   `\Zestry\WPToolkit\Modules\Request\Request::class`, a return type or an enum case.
	 *
	 * The third kind needs the rewrite too. A copied file that names
	 * `\Zestry\WPToolkit\...` inline names a class your plugin does not have.
	 * The failure waits until that line runs.
	 *
	 * The method parses the file with `token_get_all()`, not a blind `str_replace()`.
	 * It rewrites real name tokens only. `Zestry\WPToolkit` in a string literal,
	 * a comment or a docblock example stays.
	 *
	 * @param string $code             The PHP source to rewrite.
	 * @param string $target_namespace The namespace to rewrite `Zestry\WPToolkit` to.
	 * @return string The rewritten source.
	 */
	private function rewrite_namespace( string $code, string $target_namespace ): string {
		$tokens = \token_get_all( $code );
		$result = '';

		for ( $i = 0, $count = \count( $tokens ); $i < $count; $i++ ) {
			$token = $tokens[ $i ];

			if ( \is_array( $token ) && T_NAMESPACE === $token[0] ) {
				$result .= $token[1];
				++$i;

				$namespace_name = '';
				while ( $i < $count ) {
					$next = $tokens[ $i ];
					if ( \is_array( $next ) && T_WHITESPACE === $next[0] ) {
						$result .= $next[1];
					} elseif ( \is_array( $next ) && \in_array( $next[0], array( T_STRING, T_NS_SEPARATOR, T_NAME_QUALIFIED ), true ) ) {
						$namespace_name .= $next[1];
					} else {
						break;
					}
					++$i;
				}

				$result .= $this->rewrite_namespace_name( $namespace_name, $target_namespace );
				--$i;
				continue;
			}

			if ( \is_array( $token ) && T_USE === $token[0] ) {
				$result .= $token[1];
				++$i;

				$use_segment = '';
				while ( $i < $count && ';' !== $tokens[ $i ] ) {
					$use_segment .= \is_array( $tokens[ $i ] ) ? $tokens[ $i ][1] : $tokens[ $i ];
					++$i;
				}

				$use_segment = \str_replace(
					array( '\\' . self::SOURCE_NAMESPACE . '\\', self::SOURCE_NAMESPACE . '\\' ),
					array( '\\' . $target_namespace . '\\', $target_namespace . '\\' ),
					$use_segment
				);

				$result .= $use_segment . ';';
				continue;
			}

			/*
			 * A name written out where it is used, rather than imported. One
			 * token whatever its length, and never a comment or a string --
			 * those are their own token types and fall through below.
			 */
			if ( \is_array( $token ) && \in_array( $token[0], array( T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED ), true ) ) {
				// The leading separator is part of the token and not part of the
				// name, so it is set aside and put back rather than rewritten.
				$leading = \str_starts_with( $token[1], '\\' ) ? '\\' : '';

				$result .= $leading . $this->rewrite_namespace_name( \ltrim( $token[1], '\\' ), $target_namespace );
				continue;
			}

			$result .= \is_array( $token ) ? $token[1] : $token;
		}

		return $result;
	}

	/**
	 * Rewrite a single parsed namespace name if it is (or starts with) the
	 * source namespace.
	 *
	 * @param string $name             The namespace name as written in the source file.
	 * @param string $target_namespace The namespace to rewrite it to.
	 * @return string The rewritten namespace name.
	 */
	private function rewrite_namespace_name( string $name, string $target_namespace ): string {
		$source_prefix = self::SOURCE_NAMESPACE . '\\';

		if ( \str_starts_with( $name, $source_prefix ) ) {
			return $target_namespace . \substr( $name, \strlen( self::SOURCE_NAMESPACE ) );
		}

		if ( self::SOURCE_NAMESPACE === $name ) {
			return $target_namespace;
		}

		return $name;
	}

	/**
	 * Rewrite every `'zestry-toolkit'` text-domain string literal in a PHP file.
	 *
	 * A text domain must be a static string literal at the call site.
	 * `wp i18n make-pot`, `make-json` and `load_plugin_textdomain()` scan
	 * source statically.
	 *
	 * The method therefore rewrites the calls in a copied module, such as
	 * `__( '...', 'zestry-toolkit' )`, the way it rewrites the namespace. A
	 * Plugin-level setting read at runtime would not work.
	 *
	 * The method parses with `token_get_all()`, not a blind `str_replace()`. It
	 * rewrites only a standalone `T_CONSTANT_ENCAPSED_STRING` token whose
	 * content (quotes stripped) is exactly `wp-toolkit`. A comment or an
	 * unrelated string that contains the substring stays.
	 *
	 * @param string $code               The PHP source to rewrite.
	 * @param string $target_text_domain The text domain to rewrite `wp-toolkit` to.
	 * @return string The rewritten source.
	 */
	private function rewrite_text_domain( string $code, string $target_text_domain ): string {
		$tokens        = \token_get_all( $code );
		$result        = '';
		$source_quoted = array( "'" . self::SOURCE_TEXT_DOMAIN . "'", '"' . self::SOURCE_TEXT_DOMAIN . '"' );

		foreach ( $tokens as $token ) {
			if ( \is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && \in_array( $token[1], $source_quoted, true ) ) {
				$result .= $token[1][0] . $target_text_domain . $token[1][0];
				continue;
			}

			$result .= \is_array( $token ) ? $token[1] : $token;
		}

		return $result;
	}

	/**
	 * The registry, normalized for a caller.
	 *
	 * `registry.php` is one flat list keyed by name. The commands take a bare name
	 * (`wp zt add path`), and dependency resolution walks the same keys.
	 * This method fills in the optional keys, so no caller checks whether a key is there.
	 *
	 * @param array<string, array{source: class-string, requires?: string, depends?: string[]}> $registry The registry as declared.
	 * @return array<string, array{source: class-string, depends: string[], requires: string|null}> Keyed by entry name.
	 */
	public static function normalize_registry( array $registry ): array {
		$normalized = array();

		foreach ( $registry as $name => $entry ) {
			$normalized[ $name ] = array(
				'source'   => $entry['source'],
				'depends'  => $entry['depends'] ?? array(),
				// Null, not absent, so a reader never checks that the key exists.
				'requires' => $entry['requires'] ?? null,
			);
		}

		return $normalized;
	}

	/**
	 * A registry class name with this package's own root namespace removed.
	 *
	 * `Zestry\WPToolkit\Modules\Ajax\Ajax` becomes `Modules\Ajax\Ajax`. Your
	 * `{namespace}\Core\` is joined to this name. The copied file keeps everything
	 * below the root and nothing above it.
	 *
	 * @param string $class_name Fully qualified class name from the registry.
	 * @return string The name below the root namespace.
	 */
	public static function get_relative_class( string $class_name ): string {
		$prefix = self::SOURCE_NAMESPACE . '\\';

		return \str_starts_with( $class_name, $prefix )
			? \substr( $class_name, \strlen( $prefix ) )
			: $class_name;
	}

	/**
	 * This package's name for a class below its root namespace.
	 *
	 * The reverse of {@see get_relative_class()}: `Modules\Cron\Cron` becomes
	 * `Zestry\WPToolkit\Modules\Cron\Cron`.
	 *
	 * @param string $relative_class A class name below the root namespace.
	 * @return string
	 */
	public static function get_source_class( string $relative_class ): string {
		return self::SOURCE_NAMESPACE . '\\' . \ltrim( $relative_class, '\\' );
	}

	/**
	 * Where a registry class lives, relative to a source or destination root.
	 *
	 * One string serves both ends. With this package's `src/` prefixed it is
	 * the source to copy.
	 *
	 * With your {@see get_target_root()} prefixed it is the destination. Moving
	 * a class needs no registry edit, because source and destination are the
	 * same path.
	 *
	 * A module with a directory of its own has its class inside it under the
	 * same name (`Modules\Ajax\Ajax`). The method copies the whole directory.
	 * Any other module is one file (`Modules\Path`).
	 *
	 * @param string $class_name Fully qualified class name from the registry.
	 * @return string A path relative to a root, e.g. `Modules/Ajax` or `Modules/Path.php`.
	 */
	public static function get_relative_source( string $class_name ): string {
		// Remove the whole root namespace, not only up to the first backslash.
		// The root has two segments, and the first backslash leaves a path one segment too deep.
		$relative = self::get_relative_class( $class_name );

		$segments = \explode( '\\', $relative );
		$short    = (string) \array_pop( $segments );

		if ( array() !== $segments && \end( $segments ) === $short ) {
			return \implode( '/', $segments );
		}

		return \implode( '/', \array_merge( $segments, array( $short ) ) ) . '.php';
	}

	/**
	 * The namespace copied source is rewritten to, given a project's own.
	 *
	 * `Acme\Plugin` becomes `Acme\Plugin\Core`. `Zestry\WPToolkit\Modules\Ajax\Ajax`
	 * then becomes `Acme\Plugin\Core\Modules\Ajax\Ajax`, and your own
	 * `Acme\Plugin\Modules\Shortcode` cannot collide with it.
	 *
	 * @param string $target_namespace The project's own namespace, from zestry.json.
	 * @return string The namespace to rewrite `Zestry\WPToolkit` to.
	 */
	public static function get_target_namespace( string $target_namespace ): string {
		return \rtrim( $target_namespace, '\\' ) . '\\' . self::COPIED_SEGMENT;
	}

	/**
	 * The directory copied source is written into, given a project's own root.
	 *
	 * PSR-4 keeps this in step with {@see get_target_namespace()}. One appends the
	 * segment to the namespace and the other to the path. The two must agree for the
	 * copied files to autoload.
	 *
	 * @param string $root Absolute path to the project's source root, e.g. `/…/acme-plugin/lib`.
	 * @return string Absolute path to the directory copied source belongs in.
	 */
	public static function get_target_root( string $root ): string {
		return Str::join_path( $root, self::COPIED_SEGMENT );
	}
}
