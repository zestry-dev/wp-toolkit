<?php

/**
 * DevTools: bootstrap.php reader/writer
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

/**
 * Declares modules in your plugin's `bootstrap.php`.
 *
 * `Plugin::bootstrap()` reads that file to learn which modules the plugin uses.
 * `wp zt add` and `wp zt make module` both write to it. A module is active
 * as soon as it is created and needs no manual edit.
 *
 * The file is real PHP holding real closures, so the class appends and does not rewrite.
 * A new entry goes immediately before the closing `);`, and everything already
 * there stays. The class skips a module that is already declared and keeps its configuration.
 */
class BootstrapFile extends Module {

	/**
	 * Declare a module, unless it is already in the file.
	 *
	 * @param string      $plugin_root Absolute path to the consuming plugin's root.
	 * @param string      $class_name  Fully qualified module class name, without a leading separator.
	 * @param string|null $config      A commented lead-in written above the entry, or null for none.
	 * @param string|null $hook        The hook key it goes under, or null for the top level.
	 * @param int         $priority    The priority that hook key binds at.
	 * @return DeclarationResult What was written, or why nothing was.
	 */
	public function declare_module( string $plugin_root, string $class_name, ?string $config = null, ?string $hook = null, int $priority = 10 ): DeclarationResult {
		return $this->declare_modules(
			$plugin_root,
			array(
				$class_name => array(
					'config'   => $config,
					'hook'     => $hook,
					'priority' => $priority,
				),
			)
		);
	}

	/**
	 * Declare several modules in one pass.
	 *
	 * The method groups entries by the hook key they go under and writes one
	 * group at a time. Each insertion moves every offset after it. The method
	 * re-reads the file between groups and does not adjust offsets.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<class-string, array{config: string|null, hook: string|null, priority: int}> $classes How to write each entry, keyed by class name.
	 * @return DeclarationResult What was written, or why nothing was.
	 */
	public function declare_modules( string $plugin_root, array $classes ): DeclarationResult {
		$path = $this->get_path( $plugin_root );

		if ( ! \is_file( $path ) ) {
			return DeclarationResult::NoFile;
		}

		$contents = (string) \file_get_contents( $path );
		$imports  = $this->get_imports( $contents );
		$new_uses = array();
		$groups   = array();

		foreach ( $classes as $class_name => $entry ) {
			if ( $this->has_module( $contents, $imports, $class_name ) ) {
				continue;
			}

			$reference = $this->resolve_reference( $class_name, $imports, $new_uses );
			$hook      = $entry['hook'] ?? null;
			$hook_key  = null === $hook ? '' : $this->get_hook_key( $hook, $entry['priority'] ?? 10 );
			$indent    = '' === $hook_key ? "\t" : "\t\t";
			$config    = $entry['config'] ?? null;

			$groups[ $hook_key ] ??= '';
			$groups[ $hook_key ]  .= ( null === $config || '' === $config ? '' : $config )
				. $indent . $reference . "::class,\n";
		}

		if ( array() === $groups ) {
			return DeclarationResult::AlreadyDeclared;
		}

		foreach ( $groups as $hook_key => $body ) {
			$updated = '' === $hook_key
				? $this->insert_at( $contents, $this->find_array_end( $contents ), $body )
				: $this->insert_into_group( $contents, $hook_key, $body );

			if ( null === $updated ) {
				return DeclarationResult::Unrecognized;
			}

			$contents = $updated;
		}

		$updated = $this->add_imports( $contents, $new_uses );

		if ( ! $this->parses( $updated ) ) {
			return DeclarationResult::Unrecognized;
		}

		if ( false === \file_put_contents( $path, $updated ) ) {
			return DeclarationResult::NotWritable;
		}

		return DeclarationResult::Declared;
	}

	/**
	 * Whether a plugin has a `bootstrap.php`.
	 *
	 * A missing file is a choice and not a mistake. A plugin may declare its
	 * modules in its entry file by hand.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return bool
	 */
	public function exists( string $plugin_root ): bool {
		return \is_file( $this->get_path( $plugin_root ) );
	}

	/**
	 * Every class the file declares, and whether it carries an initializer.
	 *
	 * The method `require`s the file and does not tokenize it, as {@see
	 * \Zestry\WPToolkit\Kernel\Plugin::bootstrap()} does. A value built from a
	 * constant or a ternary is reported as the plugin sees it.
	 *
	 * It is not reported as it is spelled. `Foo::class` resolves at compile
	 * time without autoloading, so none of your classes needs to be loadable.
	 *
	 * The method reports what is *written* and nothing more. It flattens a
	 * hook key, because a class under a hook key is declared as surely as one
	 * above it.
	 *
	 * The caller asks the class, not the file, whether it is a {@see
	 * \Zestry\WPToolkit\Kernel\Abstracts\Module}. The caller also decides
	 * whether a declaration is *correct*.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return array<string, array{initialize: bool}> Keyed by class name, without a leading separator.
	 * @throws \RuntimeException When the file does not parse, or does not return an array.
	 */
	public function read_declarations( string $plugin_root ): array {
		$path = $this->get_path( $plugin_root );

		if ( ! \is_file( $path ) ) {
			return array();
		}

		/*
		 * A parse error in a `require`d file is a fatal error PHP cannot recover from,
		 * and this command runs when something is wrong. TOKEN_PARSE raises a catchable
		 * ParseError for the same input, so the method checks the file before executing it.
		 */
		try {
			\token_get_all( (string) \file_get_contents( $path ), TOKEN_PARSE );
		} catch ( \ParseError $error ) {
			throw new \RuntimeException(
				\sprintf( '%s does not parse: %s', \esc_html( $path ), \esc_html( $error->getMessage() ) ),
				0,
				$error // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the previous exception, chained for its trace, is never printed.
			);
		}

		$declared = require $path;

		if ( ! \is_array( $declared ) ) {
			throw new \RuntimeException( 'Bootstrap file must return an array: ' . \esc_html( $path ) );
		}

		return $this->read_entries( $declared );
	}

	/**
	 * The lines a module would be declared with.
	 *
	 * The command prints the lines for you to paste when there is no file to append to.
	 * A module under a hook key is printed with the hook key around it. The hook key says
	 * when the module boots, and a bare line would declare something else.
	 *
	 * The names are fully qualified and not imported, unlike what the method
	 * writes into the file. You paste the lines where this class cannot see the
	 * imports. A short name would depend on an import that may be missing.
	 *
	 * @param string      $class_name Fully qualified module class name.
	 * @param string|null $config     A commented lead-in written above the entry, or null for none.
	 * @param string|null $hook       The hook key it goes under, or null for the top level.
	 * @param int         $priority   The priority that hook key binds at.
	 * @return string
	 */
	public function get_entry_line( string $class_name, ?string $config = null, ?string $hook = null, int $priority = 10 ): string {
		$lead = null === $config || '' === $config ? '' : $config;

		if ( null === $hook ) {
			return $lead . "\t\\" . $class_name . '::class,';
		}

		return $lead . \implode(
			"\n",
			array(
				"\t'" . $this->get_hook_key( $hook, $priority ) . "' => array(",
				"\t\t\\" . $class_name . '::class,',
				"\t),",
			)
		);
	}

	/**
	 * That file's path, written the way a reader recognizes it.
	 *
	 * The path is relative to the plugin when it is inside the plugin, which is the usual
	 * case. Otherwise it is absolute, because a path outside the plugin shortened
	 * against it would be wrong.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string
	 */
	public function get_display_path( string $plugin_root ): string {
		$path = $this->get_path( $plugin_root );
		$root = \rtrim( $plugin_root, '/\\' ) . '/';

		return \str_starts_with( $path, $root ) ? \substr( $path, \strlen( $root ) ) : $path;
	}

	/**
	 * Every class one entry list declares, reading through its hook keys.
	 *
	 * The shapes are the ones `declare_modules()` takes:
	 *
	 * - A bare class name.
	 * - A class name keyed to its configurator.
	 * - A hook key keyed to a list of either.
	 *
	 * The method flattens a hook key. Callers ask what the plugin declares, and a
	 * class under a hook key counts as surely as one above it.
	 *
	 * @param array<array-key, mixed> $entries The entries as the file returned them.
	 * @return array<string, array{initialize: bool}> Keyed by class name, without a leading separator.
	 */
	private function read_entries( array $entries ): array {
		$declarations = array();

		foreach ( $entries as $key => $value ) {
			// A hook key is told from a class as `declare_modules()` does it: a hook
			// name never contains a backslash and `Foo::class` always does.
			if ( \is_string( $key ) && \is_array( $value ) && ! \str_contains( $key, '\\' ) ) {
				$declarations += $this->read_entries( $value );

				continue;
			}

			$class_name = \is_string( $key ) ? $key : $value;

			if ( ! \is_string( $class_name ) || '' === $class_name ) {
				continue;
			}

			$declarations[ \ltrim( $class_name, '\\' ) ] = array(
				'initialize' => \is_string( $key ) && \is_callable( $value ),
			);
		}

		return $declarations;
	}

	/**
	 * The hook key a hook and priority are written as.
	 *
	 * The hook key is `init` at WordPress's default priority and `init:20` at any other.
	 * Writing out 10 would repeat what leaving it out already says.
	 *
	 * @param string $hook     The hook the group boots on.
	 * @param int    $priority The priority it binds at.
	 * @return string
	 */
	private function get_hook_key( string $hook, int $priority ): string {
		return 10 === $priority ? $hook : $hook . ':' . $priority;
	}

	/**
	 * Put a block of entries at a byte offset, on a new line if needed.
	 *
	 * @param string   $contents The file's contents.
	 * @param int|null $offset   Where the entries go, or null when there is nowhere.
	 * @param string   $body     The entry lines to insert.
	 * @return string|null The updated contents, or null when there was nowhere to put them.
	 */
	private function insert_at( string $contents, ?int $offset, string $body ): ?string {
		if ( null === $offset ) {
			return null;
		}

		$before = $this->close_last_entry( \substr( $contents, 0, $offset ) );

		// An empty `array()` closes on the line it opened on, so the first entry
		// needs its own line. A list with entries already ends its last entry with a newline.
		if ( ! \str_ends_with( $before, "\n" ) ) {
			$before .= "\n";
		}

		return $before . $body . \substr( $contents, $offset );
	}

	/**
	 * Add the comma a last entry written without one needs before another follows.
	 *
	 * @param string $before The file's contents up to the insertion point.
	 * @return string
	 */
	private function close_last_entry( string $before ): string {
		$offset = 0;
		$last   = null;

		foreach ( \token_get_all( $before ) as $token ) {
			$text = \is_array( $token ) ? $token[1] : $token;

			if ( ! \is_array( $token ) || ! \in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$last = array( $offset + \strlen( $text ), $text );
			}

			$offset += \strlen( $text );
		}

		if ( null === $last || \in_array( $last[1], array( '(', '[', ',' ), true ) ) {
			return $before;
		}

		return \substr( $before, 0, $last[0] ) . ',' . \substr( $before, $last[0] );
	}

	/**
	 * Whether a PHP source parses.
	 *
	 * @param string $contents The source to parse.
	 * @return bool
	 */
	private function parses( string $contents ): bool {
		try {
			\token_get_all( $contents, TOKEN_PARSE );
		} catch ( \ParseError ) {
			return false;
		}

		return true;
	}

	/**
	 * Put entries inside a hook key, creating the hook key when the file has none.
	 *
	 * @param string $contents The file's contents.
	 * @param string $hook_key  The hook key to write under, `hook` or `hook:priority`.
	 * @param string $body     The entry lines to insert.
	 * @return string|null The updated contents, or null when the file has no returned array.
	 */
	private function insert_into_group( string $contents, string $hook_key, string $body ): ?string {
		$offset = $this->find_group_end( $contents, $hook_key );

		if ( null !== $offset ) {
			return $this->insert_at( $contents, $offset, $body );
		}

		// No such hook key yet, so the method writes one. A blank line goes above it,
		// because a hook key is a section and not another entry.
		$group = "\n\t'" . $hook_key . "' => array(\n" . $body . "\t),\n";

		return $this->insert_at( $contents, $this->find_array_end( $contents ), $group );
	}

	/**
	 * The byte offset of the closing bracket of one hook key's array.
	 *
	 * The method tokenizes the file for the reason {@see find_array_end()} does.
	 * A hook key's name may appear in a comment or a string. Its closing bracket
	 * can only be found by counting from where it opened.
	 *
	 * @param string $contents The file's contents.
	 * @param string $hook_key  The hook key to find, `hook` or `hook:priority`.
	 * @return int|null Null when the file does not already hold that hook key.
	 */
	private function find_group_end( string $contents, string $hook_key ): ?int {
		$tokens = \token_get_all( $contents );
		$count  = \count( $tokens );
		$offset = 0;

		$offsets = array();

		foreach ( $tokens as $index => $token ) {
			$offsets[ $index ] = $offset;
			$offset           += \strlen( \is_array( $token ) ? $token[1] : $token );
		}

		foreach ( $tokens as $index => $token ) {
			if ( ! \is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
				continue;
			}

			// The token carries its quotes; the hook key does not.
			if ( \trim( $token[1], "'\"" ) !== $hook_key ) {
				continue;
			}

			$opened = $this->find_array_open( $tokens, $index, $count );

			if ( null === $opened ) {
				continue;
			}

			$depth = 0;

			for ( $position = $opened; $position < $count; $position++ ) {
				$text = \is_array( $tokens[ $position ] ) ? $tokens[ $position ][1] : $tokens[ $position ];

				if ( '(' === $text || '[' === $text ) {
					++$depth;
				} elseif ( ')' === $text || ']' === $text ) {
					--$depth;

					if ( 0 === $depth ) {
						return $offsets[ $position ];
					}
				}
			}
		}

		return null;
	}

	/**
	 * The index of the bracket opening the array a hook key points at.
	 *
	 * The method returns null when what follows the string is not `=> array(` or
	 * `=> [`. A string that only looks like a hook key gives null. Examples are a
	 * string inside a comparison and a string used as a value, not as a key.
	 *
	 * @param array<int, array{0: int, 1: string}|string> $tokens The tokenized file.
	 * @param int                                         $index  Index of the string token.
	 * @param int                                         $count  How many tokens there are.
	 * @return int|null Index of the opening bracket.
	 */
	private function find_array_open( array $tokens, int $index, int $count ): ?int {
		$arrow = false;

		for ( $position = $index + 1; $position < $count; $position++ ) {
			$token = $tokens[ $position ];
			$text  = \is_array( $token ) ? $token[1] : $token;

			if ( \is_array( $token ) && T_WHITESPACE === $token[0] ) {
				continue;
			}

			if ( ! $arrow ) {
				if ( \is_array( $token ) && T_DOUBLE_ARROW === $token[0] ) {
					$arrow = true;
					continue;
				}

				return null;
			}

			if ( \is_array( $token ) && T_ARRAY === $token[0] ) {
				continue;
			}

			return '(' === $text || '[' === $text ? $position : null;
		}

		return null;
	}

	/**
	 * The file this project reads its module declarations from.
	 *
	 * `bootstrap.php` beside the entry file is the default and almost always
	 * the answer. `Plugin::bootstrap()` takes any path, though, and nothing on
	 * disk records which path the plugin used.
	 *
	 * Assuming the default has two effects:
	 *
	 * - `wp zt doctor` reports every module as undeclared.
	 * - `wp zt add` appends a declaration to a file the plugin never reads. The
	 *   module is copied in and inert, with no message.
	 *
	 * The method therefore asks the running plugin first, because the plugin called `bootstrap()`.
	 * A plugin that is not running, or that declares its modules in the entry file,
	 * gets the default. That is where a declaration belongs for a plugin with no other answer.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string
	 */
	private function get_path( string $plugin_root ): string {
		$declared = $this->with( RuntimePlugin::class )->get( $plugin_root )?->get_bootstrap_file();

		return null === $declared
			? \rtrim( $plugin_root, '/\\' ) . '/bootstrap.php'
			: $declared;
	}

	/**
	 * The byte offset of the closing bracket of the array the file returns.
	 *
	 * The method tokenizes the file, as {@see Copier} does, and does not use a
	 * pattern. This is real PHP, and patterns get ordinary shapes wrong:
	 *
	 * - A `);` inside a closure or a trailing comment ends a line the way an
	 *   array does.
	 * - An empty `return array();` closes on the line it opened on.
	 *
	 * The method returns null when the file does not end in a returned array. There is
	 * then no unambiguous place to append, and the caller reports it and does not guess.
	 *
	 * @param string $contents The file's contents.
	 * @return int|null Byte offset of the closing bracket, or null when there is no returned array.
	 */
	private function find_array_end( string $contents ): ?int {
		$tokens  = \token_get_all( $contents );
		$offsets = array();
		$offset  = 0;

		// Token positions are lines, so the method accumulates byte offsets here.
		// An insertion point has to be a position in the file.
		foreach ( $tokens as $index => $token ) {
			$offsets[ $index ] = $offset;
			$offset           += \strlen( \is_array( $token ) ? $token[1] : $token );
		}

		// The last `return` written outside any braces. A configuration closure
		// or a helper function declared above may contain its own `return`.
		// Both sit inside braces, and neither is the returned array.
		$return_index = null;
		$braces       = 0;

		foreach ( $tokens as $index => $token ) {
			$text = \is_array( $token ) ? $token[1] : $token;

			// T_CURLY_OPEN and T_DOLLAR_OPEN_CURLY_BRACES are the interpolation
			// forms inside a double-quoted string. Each closes with a plain `}`,
			// so both have to count or the depth goes negative.
			if ( '{' === $text || '${' === $text ) {
				++$braces;
			} elseif ( '}' === $text ) {
				--$braces;
			} elseif ( 0 === $braces && \is_array( $token ) && T_RETURN === $token[0] ) {
				$return_index = $index;
			}
		}

		if ( null === $return_index ) {
			return null;
		}

		$depth = 0;
		$count = \count( $tokens );

		for ( $index = $return_index; $index < $count; $index++ ) {
			$text = \is_array( $tokens[ $index ] ) ? $tokens[ $index ][1] : $tokens[ $index ];

			// Both syntaxes: `array(` opens with a paren, `[` with a bracket.
			if ( '(' === $text || '[' === $text ) {
				++$depth;
			} elseif ( ')' === $text || ']' === $text ) {
				--$depth;

				if ( 0 === $depth ) {
					return $offsets[ $index ];
				}
			}
		}

		return null;
	}

	/**
	 * The `use` imports already in the file, keyed by the name they bind.
	 *
	 * The method tokenizes the file. The word "use" inside a comment or a string
	 * is not taken for an import. An aliased `use X as Y` is recorded
	 * under the name in scope, `Y`, and not under `X`.
	 *
	 * @param string $contents The file's contents.
	 * @return array<string, string> Bound name to fully qualified class name.
	 */
	private function get_imports( string $contents ): array {
		$tokens  = \token_get_all( $contents );
		$imports = array();
		$braces  = 0;

		foreach ( $tokens as $index => $token ) {
			$text = \is_array( $token ) ? $token[1] : $token;

			if ( '{' === $text || '${' === $text ) {
				++$braces;
				continue;
			}

			if ( '}' === $text ) {
				--$braces;
				continue;
			}

			// A `use` inside braces is a closure's inherited-variable list or a
			// trait import, neither of which binds a class name here.
			if ( 0 !== $braces || ! \is_array( $token ) || T_USE !== $token[0] ) {
				continue;
			}

			[ $name, $alias ] = $this->read_use_statement( $tokens, $index );

			if ( '' !== $name ) {
				$imports[ '' !== $alias ? $alias : $this->get_short_name( $name ) ] = $name;
			}
		}

		return $imports;
	}

	/**
	 * Read one `use` statement, returning the class it names and its alias.
	 *
	 * @param array<int, array{0: int, 1: string}|string> $tokens The tokenized file.
	 * @param int                                         $index  Index of the T_USE token.
	 * @return array{0: string, 1: string} The class name and its alias, either possibly empty.
	 */
	private function read_use_statement( array $tokens, int $index ): array {
		$name  = '';
		$alias = '';
		$after = false;
		$count = \count( $tokens );

		for ( $position = $index + 1; $position < $count; $position++ ) {
			$token = $tokens[ $position ];
			$text  = \is_array( $token ) ? $token[1] : $token;

			if ( ';' === $text ) {
				break;
			}

			// A grouped or function/const import is not a plain class import,
			// and nothing here needs to resolve one.
			if ( '{' === $text || ( \is_array( $token ) && \in_array( $token[0], array( T_FUNCTION, T_CONST ), true ) ) ) {
				return array( '', '' );
			}

			if ( \is_array( $token ) && T_AS === $token[0] ) {
				$after = true;
				continue;
			}

			if ( ! \is_array( $token ) || T_WHITESPACE === $token[0] ) {
				continue;
			}

			if ( $after ) {
				$alias .= $text;
				continue;
			}

			$name .= $text;
		}

		return array( \ltrim( $name, '\\' ), $alias );
	}

	/**
	 * How a class should be written in an entry, importing it when it can be.
	 *
	 * The method imports the class under its short name. The name may already be
	 * bound to a different class, such as your own `Path` module beside the
	 * toolkit's. The entry then stays fully qualified and cannot point at the
	 * wrong class.
	 *
	 * @param string                $class_name Fully qualified module class name.
	 * @param array<string, string> $imports    Names already bound, added to when one is claimed.
	 * @param string[]              $new_uses   Classes needing an import, appended to.
	 * @return string The name to write in the entry.
	 */
	private function resolve_reference( string $class_name, array &$imports, array &$new_uses ): string {
		$short = $this->get_short_name( $class_name );

		if ( isset( $imports[ $short ] ) ) {
			return $imports[ $short ] === $class_name ? $short : '\\' . $class_name;
		}

		$imports[ $short ] = $class_name;
		$new_uses[]        = $class_name;

		return $short;
	}

	/**
	 * Add `use` statements for classes the new entries reference.
	 *
	 * The method places the imports immediately above the returned array and not at the top
	 * of the file. They then sit directly above their only use, and the file's
	 * header comment and `declare` keep the first lines.
	 *
	 * @param string   $contents The file's contents, entries already added.
	 * @param string[] $new_uses Fully qualified class names to import.
	 * @return string
	 */
	private function add_imports( string $contents, array $new_uses ): string {
		if ( array() === $new_uses ) {
			return $contents;
		}

		$statements = '';

		foreach ( $new_uses as $class_name ) {
			$statements .= 'use ' . $class_name . ";\n";
		}

		/*
		 * The method joins the new imports onto the existing block when there is one.
		 * Inserting above the `return` put a blank line between every import, because each
		 * `add` command brought its own separator.
		 */
		$offset = $this->find_imports_end( $contents );

		if ( null !== $offset ) {
			return \substr( $contents, 0, $offset ) . "\n" . \rtrim( $statements, "\n" ) . \substr( $contents, $offset );
		}

		$offset = $this->find_return_start( $contents );

		if ( null === $offset ) {
			return $contents;
		}

		// No block yet, so this one opens it and needs the blank line after.
		return \substr( $contents, 0, $offset ) . $statements . "\n" . \substr( $contents, $offset );
	}

	/**
	 * The byte offset after the semicolon of the last top-level `use` statement.
	 *
	 * @param string $contents The file's contents.
	 * @return int|null Null when the file imports nothing.
	 */
	private function find_imports_end( string $contents ): ?int {
		$tokens = \token_get_all( $contents );
		$offset = 0;
		$braces = 0;
		$end    = null;
		$in_use = false;

		foreach ( $tokens as $index => $token ) {
			$text = \is_array( $token ) ? $token[1] : $token;

			if ( '{' === $text || '${' === $text ) {
				++$braces;
			} elseif ( '}' === $text ) {
				--$braces;
			} elseif ( 0 === $braces && \is_array( $token ) && T_USE === $token[0] && '(' !== $this->get_next_significant( $tokens, $index ) ) {
				$in_use = true;
			} elseif ( $in_use && ';' === $text ) {
				$in_use = false;
				$end    = $offset + 1;
			}

			$offset += \strlen( $text );
		}

		return $end;
	}

	/**
	 * The text of the first token after an index, skipping whitespace and comments.
	 *
	 * @param array<int, array{0: int, 1: string}|string> $tokens The tokenized file.
	 * @param int                                         $index  Where to start after.
	 * @return string
	 */
	private function get_next_significant( array $tokens, int $index ): string {
		for ( $position = $index + 1, $count = \count( $tokens ); $position < $count; $position++ ) {
			$token = $tokens[ $position ];

			if ( \is_array( $token ) && \in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}

			return \is_array( $token ) ? $token[1] : $token;
		}

		return '';
	}

	/**
	 * The byte offset of the `return` that yields the file's array.
	 *
	 * @param string $contents The file's contents.
	 * @return int|null
	 */
	private function find_return_start( string $contents ): ?int {
		$tokens = \token_get_all( $contents );
		$offset = 0;
		$braces = 0;
		$found  = null;

		foreach ( $tokens as $token ) {
			$text = \is_array( $token ) ? $token[1] : $token;

			if ( '{' === $text || '${' === $text ) {
				++$braces;
			} elseif ( '}' === $text ) {
				--$braces;
			} elseif ( 0 === $braces && \is_array( $token ) && T_RETURN === $token[0] ) {
				$found = $offset;
			}

			$offset += \strlen( $text );
		}

		return $found;
	}

	/**
	 * The last segment of a fully qualified class name.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return string
	 */
	private function get_short_name( string $class_name ): string {
		$position = \strrpos( $class_name, '\\' );

		return false === $position ? $class_name : \substr( $class_name, $position + 1 );
	}

	/**
	 * Whether a class is already declared in the file's contents.
	 *
	 * The method reads the file's tokens. A `Foo::class` in a comment is not a
	 * declaration, and `ImagePath::class` is not `Path::class`.
	 *
	 * A name counts in two cases:
	 *
	 * - It is fully qualified, with or without a leading separator.
	 * - It is a short name that an import binds to this class.
	 *
	 * @param string                $contents   The file's contents.
	 * @param array<string, string> $imports    Names bound by the file's `use` statements.
	 * @param string                $class_name Fully qualified module class name.
	 * @return bool
	 */
	private function has_module( string $contents, array $imports, string $class_name ): bool {
		$tokens = \token_get_all( $contents );
		$count  = \count( $tokens );

		for ( $index = 0; $index < $count; $index++ ) {
			$token = $tokens[ $index ];

			if ( ! \is_array( $token ) || ! \in_array( $token[0], array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED ), true ) ) {
				continue;
			}

			$next  = $tokens[ $index + 1 ] ?? null;
			$after = $tokens[ $index + 2 ] ?? null;

			if ( ! \is_array( $next ) || T_DOUBLE_COLON !== $next[0] || ! \is_array( $after ) || T_CLASS !== $after[0] ) {
				continue;
			}

			$name = \ltrim( $token[1], '\\' );

			if ( $name === $class_name || ( ( $imports[ $name ] ?? null ) === $class_name ) ) {
				return true;
			}
		}

		return false;
	}
}
