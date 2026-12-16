<?php

/**
 * DevTools: a unified diff between two texts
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
 * Compares two versions of a file and returns the changes in the format `git
 * diff` prints: `---`/`+++` file headers, then `@@ -a,b +c,d @@` hunks with
 * three lines of context.
 *
 * The comparison is WordPress's own -- the Text_Diff library behind the post
 * revisions screen, with its pure-PHP engine -- so it works wherever `wp zt`
 * does, with no `diff` or `git` binary. {@see UnifiedDiffRenderer} prints it.
 */
class Diff extends Module {

	/**
	 * The unified diff from one text to another.
	 *
	 * @param string $before       The text before.
	 * @param string $after        The text after.
	 * @param string $before_label What the `---` header names the text before as.
	 * @param string $after_label  What the `+++` header names the text after as.
	 * @return string[] One line per entry, without line endings. Empty when the two are the same.
	 */
	public function get_unified( string $before, string $after, string $before_label, string $after_label ): array {
		if ( $before === $after ) {
			return array();
		}

		// The renderer first: loading its class is what loads Text_Diff.
		$renderer = new UnifiedDiffRenderer();
		$body     = $renderer->render( new \Text_Diff( 'native', array( $this->split( $before ), $this->split( $after ) ) ) );

		if ( '' === $body ) {
			return array();
		}

		return \array_merge( array( '--- ' . $before_label, '+++ ' . $after_label ), \explode( "\n", \rtrim( $body, "\n" ) ) );
	}

	/**
	 * A text as lines, without their endings.
	 *
	 * The final line break ends the last line rather than starting an empty one,
	 * so two files differing only in content do not also differ by a phantom
	 * blank line at the end. An empty text has no lines.
	 *
	 * @param string $text The text to split.
	 * @return string[]
	 */
	private function split( string $text ): array {
		if ( '' === $text ) {
			return array();
		}

		$lines = \preg_split( '/\r\n|\n/', $text );
		$lines = false === $lines ? array( $text ) : $lines;

		if ( '' === \end( $lines ) ) {
			\array_pop( $lines );
		}

		return $lines;
	}
}
