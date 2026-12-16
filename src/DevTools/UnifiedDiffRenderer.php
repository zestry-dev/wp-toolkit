<?php

/**
 * DevTools: the unified format for WordPress's Text_Diff
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

// The parent class is loaded on demand by WordPress, never autoloaded, so it
// has to be here before this class can be declared -- including when a test
// harness only asks whether the class exists.
require_once ABSPATH . WPINC . '/wp-diff.php';

// phpcs:disable PSR2.Classes.PropertyDeclaration.Underscore, PSR2.Methods.MethodDeclaration.Underscore, SlevomatCodingStandard.TypeHints.ParameterTypeHint, SlevomatCodingStandard.TypeHints.ReturnTypeHint, SlevomatCodingStandard.TypeHints.PropertyTypeHint -- the names and untyped signatures are the parent's, which WordPress ships unchanged from PEAR.

/**
 * Prints a `Text_Diff` the way `diff -u` and `git diff` do.
 *
 * WordPress ships PEAR's Text_Diff with only its classic and HTML renderers.
 * The parent class does the work -- grouping changes into hunks with their
 * context -- and this only says how a hunk's header and lines are written. It
 * follows PEAR's own `Text_Diff_Renderer_unified`, which WordPress leaves out.
 *
 * @rationale One difference from `diff -u` comes with the parent: a change
 * within the first three lines of a file gets less leading context, because
 * `render()` slices it as `count( $context ) - 3`, which goes negative for a
 * shorter block. Line numbers stay right, so the diff is still valid; fixing
 * it would mean copying `render()` whole. `DiffTest` pins it.
 */
class UnifiedDiffRenderer extends \Text_Diff_Renderer {

	/**
	 * Unchanged lines kept before each change.
	 *
	 * @var int
	 */
	public $_leading_context_lines = 3;

	/**
	 * Unchanged lines kept after each change.
	 *
	 * @var int
	 */
	public $_trailing_context_lines = 3;

	/**
	 * The `@@ -a,b +c,d @@` line opening a hunk.
	 *
	 * A side with no lines is numbered from the line before it, as `diff -u`
	 * does: `-0,0` for a file that did not exist.
	 *
	 * @param int $xbeg First line of the hunk in the text before.
	 * @param int $xlen Lines of the hunk in the text before.
	 * @param int $ybeg First line of the hunk in the text after.
	 * @param int $ylen Lines of the hunk in the text after.
	 * @return string
	 */
	public function _blockHeader( $xbeg, $xlen, $ybeg, $ylen ) {
		return \sprintf(
			'@@ -%d,%d +%d,%d @@',
			0 === $xlen ? $xbeg - 1 : $xbeg,
			$xlen,
			0 === $ylen ? $ybeg - 1 : $ybeg,
			$ylen
		);
	}

	/**
	 * Lines in both texts.
	 *
	 * @param string[] $lines The lines.
	 * @return string
	 */
	public function _context( $lines ) {
		return $this->_lines( $lines, ' ' );
	}

	/**
	 * Lines only in the text after.
	 *
	 * @param string[] $lines The lines.
	 * @return string
	 */
	public function _added( $lines ) {
		return $this->_lines( $lines, '+' );
	}

	/**
	 * Lines only in the text before.
	 *
	 * @param string[] $lines The lines.
	 * @return string
	 */
	public function _deleted( $lines ) {
		return $this->_lines( $lines, '-' );
	}

	/**
	 * Lines replaced: the old ones, then the new.
	 *
	 * @param string[] $before The lines before.
	 * @param string[] $after  The lines after.
	 * @return string
	 */
	public function _changed( $before, $after ) {
		return $this->_deleted( $before ) . $this->_added( $after );
	}
}
