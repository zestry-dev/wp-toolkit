<?php

/**
 * DevTools: stub rendering engine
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
 * Renders a `wp zt make` stub file into a new, ready-to-edit PHP file.
 *
 * Unlike {@see Copier}, which rewrites valid PHP source with `token_get_all()`,
 * a stub is not valid PHP on its own. It contains `{{placeholder}}` tokens that
 * a PHP tokenizer cannot parse. This class renders by plain string substitution
 * instead.
 *
 * It shares no code with Copier. A stub is authored content being filled in,
 * not existing source being namespace-rewritten.
 */
class StubRenderer extends Module {

	/**
	 * Render a stub's contents, substituting every `{{key}}` placeholder.
	 *
	 * @param string                $stub_path Absolute path to the `.stub` file.
	 * @param array<string, string> $values    Replacement values, keyed by placeholder name (without the `{{ }}`).
	 * @return string The rendered PHP source.
	 * @throws \InvalidArgumentException When the stub file does not exist.
	 */
	public function render( string $stub_path, array $values ): string {
		if ( ! \is_file( $stub_path ) ) {
			throw new \InvalidArgumentException( 'Stub file does not exist: ' . \esc_html( $stub_path ) );
		}

		$contents = (string) \file_get_contents( $stub_path );

		foreach ( $values as $key => $value ) {
			$contents = $this->replace_placeholder( $contents, (string) $key, (string) $value );
		}

		return $contents;
	}

	/**
	 * Convert a kebab-case or snake_case name into a human-readable title.
	 *
	 * Used to fill a stub's `{{title}}` placeholder from the same local name
	 * used for the filename, e.g. `send-welcome-email` -> `Send Welcome Email`.
	 *
	 * @param string $name The local name, e.g. `send-welcome-email`.
	 * @return string The title-cased form.
	 */
	public function to_title( string $name ): string {
		return Str::headline( $name );
	}

	/**
	 * Normalize a name into the lowercase, hyphenated form a slug has to take.
	 *
	 * An npm scope, a block namespace and an ability name accept the same narrow
	 * character set. A plugin slug or a name typed on the command line may not
	 * satisfy it. {@see \Zestry\WPToolkit\Kernel\Helpers\Str::slug()} does the
	 * work, so a name reduced for a stub and a name reduced anywhere else
	 * agree.
	 *
	 * @param string $name The name to normalize.
	 * @return string The slug form.
	 */
	public function to_slug( string $name ): string {
		return Str::slug( $name );
	}

	/**
	 * Convert a kebab-case or snake_case name into a camelCase identifier.
	 *
	 * A JavaScript global has to be a valid identifier. A hyphen is not valid,
	 * so `acme-plugin` becomes `acmePlugin`. A leading digit is not valid
	 * either.
	 *
	 * Anything else outside `[A-Za-z0-9_$]` is dropped, not escaped. A name
	 * that needed escaping would be a poor global in any form.
	 *
	 * @param string $name The local name, e.g. `acme-plugin`.
	 * @return string The camelCase form.
	 */
	public function to_camel( string $name ): string {
		return Str::camel( $name );
	}

	/**
	 * Replace one placeholder everywhere, escaping the value for the slot it lands in.
	 *
	 * The slot is read from the text before the placeholder on its line:
	 *
	 * - Inside a single-quoted string, quotes and backslashes are escaped.
	 * - Inside a comment, line breaks go and `*` + `/` cannot close it.
	 * - Anywhere else the value is code and is written as given.
	 *
	 * @param string $contents The stub text.
	 * @param string $key      The placeholder name.
	 * @param string $value    The value to write.
	 * @return string
	 */
	private function replace_placeholder( string $contents, string $key, string $value ): string {
		$token  = '{{' . $key . '}}';
		$result = '';
		$offset = 0;

		$found = \strpos( $contents, $token, $offset );

		while ( false !== $found ) {
			$line_start = \strrpos( \substr( $contents, 0, $found ), "\n" );
			$prefix     = \substr( $contents, false === $line_start ? 0 : $line_start + 1, $found - ( false === $line_start ? 0 : $line_start + 1 ) );
			$insert     = $value;

			if ( 1 === \preg_match( '~^\s*(?://|\*|/\*|#)~', $prefix ) || \str_contains( $prefix, '/*' ) ) {
				$insert = \str_replace( array( '*/', "\r", "\n" ), array( '* /', ' ', ' ' ), $insert );
			}

			if ( $this->is_in_single_quotes( $prefix ) ) {
				$insert = \str_replace( array( "\r", "\n" ), ' ', $insert );
				$insert = (string) \preg_replace( '~\\\\(?=[\\\\\']|$)~', '\\\\\\\\', $insert );
				$insert = \str_replace( "'", "\\'", $insert );
			}

			$result .= \substr( $contents, $offset, $found - $offset ) . $insert;
			$offset  = $found + \strlen( $token );
			$found   = \strpos( $contents, $token, $offset );
		}

		return $result . \substr( $contents, $offset );
	}

	/**
	 * Whether the end of a line's text sits inside a single-quoted string.
	 *
	 * @param string $prefix The text of the line before the placeholder.
	 * @return bool
	 */
	private function is_in_single_quotes( string $prefix ): bool {
		$open = false;

		for ( $index = 0, $length = \strlen( $prefix ); $index < $length; $index++ ) {
			if ( $open && '\\' === $prefix[ $index ] ) {
				++$index;
			} elseif ( "'" === $prefix[ $index ] ) {
				$open = ! $open;
			}
		}

		return $open;
	}
}
