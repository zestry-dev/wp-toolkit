<?php

/**
 * DevTools API: LayerApi class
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

/**
 * Finds where a layer inside the plugin still uses a name the plugin dropped.
 *
 * Each of these breaks without an error, so `wp zt doctor` reports them:
 *
 * - a PHP hook of the plugin's that a layer listens to, which the plugin no longer names;
 * - a layer method marked `#[\Override]` that nothing it extends has any more;
 * - a `HOOKS.*` key a layer's script uses, which the plugin's `HOOKS` no longer has.
 *
 * Only layers inside the plugin are checked. An add-on's author keeps their own in step.
 *
 * @internal
 */
final class LayerApi {

	/**
	 * The functions that listen to a hook, by the argument that names it.
	 *
	 * @var string[]
	 */
	private const LISTENERS = array( 'add_filter', 'add_action', 'remove_filter', 'remove_action', 'has_filter', 'has_action' );

	/**
	 * Folders never read: what a build or Composer writes.
	 *
	 * @var string[]
	 */
	private const SKIPPED_FOLDERS = array( 'vendor', 'node_modules', 'build' );

	/**
	 * Every problem in the plugin's own layers.
	 *
	 * @param object $plugin The running plugin, as it built itself.
	 * @return array<int, array{title: string, detail: string, where: string}>
	 */
	public static function get_problems( object $plugin ): array {
		$applied = $plugin->get_layers()->get_applied();
		$base    = \untrailingslashit( \wp_normalize_path( $applied['base']->get_dir() ) );
		$own     = array();

		foreach ( $applied as $name => $layer ) {
			if ( 'base' !== $name && $layer->is_inside() ) {
				$own[ (string) $name ] = \untrailingslashit( \wp_normalize_path( $layer->get_dir() ) );
			}
		}

		if ( array() === $own ) {
			return array();
		}

		// The toolkit builds some hook names itself, such as `{slug}_loaded`, wherever it is installed.
		$toolkit = \dirname( (string) ( new \ReflectionClass( $plugin ) )->getFileName(), 2 );
		$strings = self::get_php_strings( \array_merge( self::get_files( $base, array( 'php' ), $own ), self::get_files( $toolkit, array( 'php' ), array() ) ) );

		// A layer may fire a hook another layer listens to, so every layer's code counts, but never a listener's own name.
		foreach ( $own as $dir ) {
			$strings += self::get_php_strings( self::get_files( $dir, array( 'php' ), array() ), true );
		}

		// The toolkit names some hooks after a file, such as a schedule's, and core builds some from a registered name.
		$names = array();

		foreach ( \array_merge( array( $base ), $own ) as $dir ) {
			foreach ( self::get_files( Str::join_path( $dir, 'resources' ), array( 'php', 'json' ), array() ) as $file ) {
				$names[ \basename( $file, '.' . \pathinfo( $file, \PATHINFO_EXTENSION ) ) ] = true;
			}
		}

		$problems = array();

		foreach ( $own as $name => $dir ) {
			$files    = self::get_files( $dir, array( 'php' ), array() );
			$problems = \array_merge(
				$problems,
				self::check_php_hooks( $name, $dir, $files, $base, (string) $plugin->get_slug(), $strings, $names ),
				self::check_overrides( $name, $dir, $files, $base ),
				self::check_script_hooks( $name, $dir, $base, $own )
			);
		}

		return $problems;
	}

	/**
	 * Hooks of the plugin's a layer listens to, which the plugin never names.
	 *
	 * A hook counts as named when any of these holds:
	 *
	 * - code holds the whole name, or the part after the slug;
	 * - a literal ends the name after the slug, as in `$slug . '_saved'`;
	 * - a file under `resources/` is named for it, as a schedule's hook is;
	 * - a file named with the slug starts it, as a taxonomy's core hooks do.
	 *
	 * A name built any other way is reported, and a layer then fires it itself.
	 *
	 * @param string              $layer   The layer's name.
	 * @param string              $dir     The layer's folder.
	 * @param string[]            $files   The layer's PHP files.
	 * @param string              $base    The plugin's folder.
	 * @param string              $slug    The plugin's slug.
	 * @param array<string, bool> $strings Every string literal in the plugin's code, the layers' and the toolkit's.
	 * @param array<string, bool> $names   The names of the files under each `resources/` folder.
	 * @return array<int, array{title: string, detail: string, where: string}>
	 */
	private static function check_php_hooks( string $layer, string $dir, array $files, string $base, string $slug, array $strings, array $names ): array {
		$problems = array();
		$prefix   = $slug . '_';

		foreach ( $files as $file ) {
			foreach ( self::get_listened_hooks( $file ) as $hook ) {
				if ( ! \str_starts_with( $hook, $prefix ) || self::is_named( $hook, \substr( $hook, \strlen( $prefix ) ), $strings, $names ) ) {
					continue;
				}

				// A hook the layer fires itself is its own.
				if ( self::is_fired_in( $hook, $dir ) ) {
					continue;
				}

				$problems[] = array(
					'title'  => \sprintf( 'The %1$s layer listens to %2$s, which the plugin never names.', $layer, $hook ),
					'detail' => 'The callback never runs, with no notice or error. Use the hook\'s new name in the layer, or fire the old one again.',
					'where'  => self::relative( $file, $base ),
				);
			}
		}

		return $problems;
	}

	/**
	 * Layer methods marked `#[\Override]` that nothing they extend has.
	 *
	 * PHP refuses such a class from 8.3. Before that, the method silently stops
	 * being called once the plugin renames its own.
	 *
	 * @param string   $layer The layer's name.
	 * @param string   $dir   The layer's folder.
	 * @param string[] $files The layer's PHP files.
	 * @param string   $base  The plugin's folder.
	 * @return array<int, array{title: string, detail: string, where: string}>
	 */
	private static function check_overrides( string $layer, string $dir, array $files, string $base ): array {
		// Load the layer's named classes, so a class no request has needed yet is checked too. From PHP 8.3 PHP checks
		// the attribute itself, with an error no try catches, so only classes already loaded are read there.
		foreach ( \PHP_VERSION_ID >= 80300 ? array() : $files as $file ) {
			if ( \str_starts_with( $file, $dir . '/lib/' ) ) {
				foreach ( self::get_declared_classes( $file ) as $class_name ) {
					try {
						\class_exists( $class_name );
					} catch ( \Throwable $exception ) {
						unset( $exception );
					}
				}
			}
		}

		$problems = array();

		foreach ( \get_declared_classes() as $class_name ) {
			$class = new \ReflectionClass( $class_name );
			$file  = \wp_normalize_path( (string) $class->getFileName() );

			if ( ! \str_starts_with( $file, $dir . '/' ) || \str_starts_with( $file, $dir . '/vendor/' ) ) {
				continue;
			}

			foreach ( $class->getMethods() as $method ) {
				if ( $method->getDeclaringClass()->getName() !== $class_name || array() === $method->getAttributes( 'Override' ) ) {
					continue;
				}

				if ( self::is_inherited( $class, $method->getName() ) ) {
					continue;
				}

				$problems[] = array(
					'title'  => \sprintf( 'The %1$s layer\'s %2$s() is marked #[\\Override], but nothing it extends has it.', $layer, ( $class->isAnonymous() ? '' : $class_name . '::' ) . $method->getName() ),
					'detail' => 'The plugin renamed or removed the method, so nothing calls this one. Rename it to match, or remove the attribute.',
					'where'  => self::relative( $file, $base ),
				);
			}
		}

		return $problems;
	}

	/**
	 * `HOOKS.*` keys a layer's script uses, which the plugin's `HOOKS` has not.
	 *
	 * The keys are read from `export const HOOKS = { ... }` in the plugin's
	 * `src/`. A layer that exports a `HOOKS` of its own is left alone.
	 *
	 * @param string                $layer The layer's name.
	 * @param string                $dir   The layer's folder.
	 * @param string                $base  The plugin's folder.
	 * @param array<string, string> $own   Every layer inside the plugin, by name.
	 * @return array<int, array{title: string, detail: string, where: string}>
	 */
	private static function check_script_hooks( string $layer, string $dir, string $base, array $own ): array {
		$extensions = array( 'js', 'jsx', 'ts', 'tsx', 'mjs' );
		$keys       = null;

		foreach ( self::get_files( Str::join_path( $base, 'src' ), $extensions, $own ) as $file ) {
			$found = self::get_hooks_keys( (string) \file_get_contents( $file ) );
			$keys  = null === $found ? $keys : \array_merge( $keys ?? array(), $found );
		}

		$problems = array();
		$files    = self::get_files( Str::join_path( $dir, 'src' ), $extensions, array() );

		if ( null === $keys ) {
			return $problems;
		}

		foreach ( $files as $file ) {
			if ( null !== self::get_hooks_keys( (string) \file_get_contents( $file ) ) ) {
				return $problems;
			}
		}

		foreach ( $files as $file ) {
			\preg_match_all( '/\bHOOKS\.([A-Za-z_$][\w$]*)/', (string) \file_get_contents( $file ), $matches );

			foreach ( \array_unique( $matches[1] ) as $key ) {
				if ( \in_array( $key, $keys, true ) ) {
					continue;
				}

				$problems[] = array(
					'title'  => \sprintf( 'The %1$s layer uses HOOKS.%2$s, which the plugin\'s HOOKS does not have.', $layer, $key ),
					'detail' => '`addFilter()` gets `undefined`, so the filter is never added. Use the new key, or add it back to HOOKS.',
					'where'  => self::relative( $file, $base ),
				);
			}
		}

		return $problems;
	}

	/**
	 * The keys of `export const HOOKS = { ... }` in a script, or null when it exports none.
	 *
	 * @param string $source The script.
	 * @return string[]|null
	 */
	private static function get_hooks_keys( string $source ): ?array {
		// A TypeScript type may sit between the name and `=`.
		if ( 1 !== \preg_match( '/export\s+const\s+HOOKS\s*(?::[^=]+)?=\s*(?:Object\.freeze\(\s*)?\{/', $source, $match, \PREG_OFFSET_CAPTURE ) ) {
			return null;
		}

		// Only the top level holds the keys, so the body is read to its own closing brace.
		$start = $match[0][1] + \strlen( $match[0][0] );
		$depth = 1;
		$top   = '';

		for ( $index = $start, $length = \strlen( $source ); $index < $length && $depth > 0; $index++ ) {
			$char   = $source[ $index ];
			$depth += '{' === $char ? 1 : ( '}' === $char ? -1 : 0 );

			if ( 1 === $depth && '{' !== $char ) {
				$top .= $char;
			} elseif ( 1 === $depth ) {
				$top .= ' ';
			}
		}

		// A spread brings in keys this cannot read, so the check stays quiet rather than guess.
		if ( \str_contains( $top, '...' ) ) {
			return null;
		}

		\preg_match_all( '/(?:^|[,\s])[\'"]?([A-Za-z_$][\w$]*)[\'"]?\s*:/', $top, $keys );

		return $keys[1];
	}

	/**
	 * Whether a method comes from a parent class or an interface.
	 *
	 * @param \ReflectionClass<object> $reflection The class declaring the method.
	 * @param string                   $name  The method's name.
	 * @return bool
	 */
	private static function is_inherited( \ReflectionClass $reflection, string $name ): bool {
		$parent = $reflection->getParentClass();

		// PHP refuses #[\Override] over a private method, which a child cannot override.
		if ( false !== $parent && $parent->hasMethod( $name ) && ! $parent->getMethod( $name )->isPrivate() ) {
			return true;
		}

		foreach ( $reflection->getInterfaces() as $interface ) {
			if ( $interface->hasMethod( $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The hook names a file listens to, where the name is written out.
	 *
	 * @param string $file A PHP file.
	 * @return string[]
	 */
	private static function get_listened_hooks( string $file ): array {
		return self::get_first_arguments( $file, self::LISTENERS );
	}

	/**
	 * Whether any PHP file in a folder fires a hook by its written name.
	 *
	 * @param string $hook The hook's name.
	 * @param string $dir  The folder.
	 * @return bool
	 */
	private static function is_fired_in( string $hook, string $dir ): bool {
		$firing = array( 'apply_filters', 'do_action', 'apply_filters_ref_array', 'do_action_ref_array', 'apply_filters_deprecated', 'do_action_deprecated' );

		foreach ( self::get_files( $dir, array( 'php' ), array() ) as $file ) {
			if ( \in_array( $hook, self::get_first_arguments( $file, $firing ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The string literal each call to one of the functions starts with.
	 *
	 * @param string   $file      A PHP file.
	 * @param string[] $functions The function names.
	 * @return string[]
	 */
	private static function get_first_arguments( string $file, array $functions ): array {
		$tokens = self::get_tokens( $file );
		$found  = array();

		foreach ( $tokens as $index => $token ) {
			if ( ! \is_array( $token ) || ! \in_array( \ltrim( \strtolower( $token[1] ), '\\' ), $functions, true ) ) {
				continue;
			}

			$next = self::get_next( $tokens, $index );

			if ( '(' !== ( $tokens[ $next ] ?? null ) ) {
				continue;
			}

			$argument = $tokens[ self::get_next( $tokens, $next ) ] ?? null;

			if ( \is_array( $argument ) && T_CONSTANT_ENCAPSED_STRING === $argument[0] ) {
				$found[] = \stripslashes( \substr( $argument[1], 1, -1 ) );
			}
		}

		return $found;
	}

	/**
	 * Every string literal in the files, as keys.
	 *
	 * @param string[] $files PHP files.
	 * @return array<string, bool>
	 */
	private static function get_php_strings( array $files, bool $skip_listened = false ): array {
		$strings = array();

		foreach ( $files as $file ) {
			$tokens  = self::get_tokens( $file );
			$skipped = array();

			if ( $skip_listened ) {
				foreach ( $tokens as $index => $token ) {
					if ( \is_array( $token ) && \in_array( \ltrim( \strtolower( $token[1] ), '\\' ), self::LISTENERS, true ) && '(' === ( $tokens[ self::get_next( $tokens, $index ) ] ?? null ) ) {
						$skipped[ self::get_next( $tokens, self::get_next( $tokens, $index ) ) ] = true;
					}
				}
			}

			foreach ( $tokens as $index => $token ) {
				if ( ! \is_array( $token ) || isset( $skipped[ $index ] ) ) {
					continue;
				}

				if ( T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
					$strings[ \stripslashes( \substr( $token[1], 1, -1 ) ) ] = true;
				} elseif ( T_ENCAPSED_AND_WHITESPACE === $token[0] ) {
					// The literal part of "{$slug}_saved".
					$strings[ $token[1] ] = true;
				}
			}
		}

		return $strings;
	}

	/**
	 * Returns whether a hook of the plugin is named in code or by a file.
	 *
	 * @param string              $hook    The hook.
	 * @param string              $suffix  The part after the slug.
	 * @param array<string, bool> $strings Every string literal read.
	 * @param array<string, bool> $names   The names of the resource files.
	 * @return bool
	 */
	private static function is_named( string $hook, string $suffix, array $strings, array $names ): bool {
		foreach ( array( $hook, $suffix, '_' . $suffix, '%s_' . $suffix ) as $literal ) {
			if ( isset( $strings[ $literal ] ) ) {
				return true;
			}
		}

		$prefix = \substr( $hook, 0, -\strlen( $suffix ) );

		// A start counts only for a name that carries the slug, such as a taxonomy's, so `settings.php` hides no `{slug}_settings_saved`.
		foreach ( \array_keys( $names ) as $name ) {
			if ( $name === $suffix || $name === $hook || ( \str_starts_with( $name, $prefix ) && \str_starts_with( $hook, $name . '_' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The classes a file declares, by full name.
	 *
	 * @param string $file A PHP file.
	 * @return string[]
	 */
	private static function get_declared_classes( string $file ): array {
		$tokens    = self::get_tokens( $file );
		$namespace = '';
		$classes   = array();

		foreach ( $tokens as $index => $token ) {
			if ( ! \is_array( $token ) ) {
				continue;
			}

			if ( T_NAMESPACE === $token[0] ) {
				$name      = $tokens[ self::get_next( $tokens, $index ) ] ?? null;
				$namespace = \is_array( $name ) ? $name[1] . '\\' : '';
			} elseif ( T_CLASS === $token[0] ) {
				$name = $tokens[ self::get_next( $tokens, $index ) ] ?? null;

				if ( \is_array( $name ) && T_STRING === $name[0] ) {
					$classes[] = $namespace . $name[1];
				}
			}
		}

		return $classes;
	}

	/**
	 * A file's tokens, or none when it does not parse.
	 *
	 * @param string $file A PHP file.
	 * @return array<int, array{0: int, 1: string, 2: int}|string>
	 */
	private static function get_tokens( string $file ): array {
		try {
			return \token_get_all( (string) \file_get_contents( $file ), TOKEN_PARSE );
		} catch ( \ParseError $error ) {
			unset( $error );
			return array();
		}
	}

	/**
	 * The index of the next token that is not whitespace or a comment.
	 *
	 * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens The tokens.
	 * @param int                                                 $index  Where to start after.
	 * @return int
	 */
	private static function get_next( array $tokens, int $index ): int {
		do {
			++$index;
		} while ( isset( $tokens[ $index ] ) && \is_array( $tokens[ $index ] ) && \in_array( $tokens[ $index ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) );

		return $index;
	}

	/**
	 * Every file with one of the extensions below a folder.
	 *
	 * @param string                $dir        The folder.
	 * @param string[]              $extensions The extensions, without the dot.
	 * @param array<string, string> $skip       Folders left out, such as the layers inside the plugin.
	 * @return string[] Absolute paths.
	 */
	private static function get_files( string $dir, array $extensions, array $skip ): array {
		if ( ! \is_dir( $dir ) ) {
			return array();
		}

		$dir   = \wp_normalize_path( $dir );
		$files = array();
		$walk  = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
				static function ( \SplFileInfo $entry ) use ( $skip ): bool {
					if ( ! $entry->isDir() ) {
						return true;
					}

					$path = \wp_normalize_path( $entry->getPathname() );

					return ! \in_array( $entry->getFilename(), self::SKIPPED_FOLDERS, true ) && ! \in_array( $path, $skip, true );
				}
			)
		);

		foreach ( $walk as $entry ) {
			if ( \in_array( \strtolower( $entry->getExtension() ), $extensions, true ) ) {
				$files[] = \wp_normalize_path( $entry->getPathname() );
			}
		}

		return $files;
	}

	/**
	 * A path inside the plugin, relative to it.
	 *
	 * @param string $file An absolute path.
	 * @param string $base The plugin's folder.
	 * @return string
	 */
	private static function relative( string $file, string $base ): string {
		$base = \rtrim( \wp_normalize_path( $base ), '/' ) . '/';

		return \str_starts_with( $file, $base ) ? \substr( $file, \strlen( $base ) ) : $file;
	}
}
