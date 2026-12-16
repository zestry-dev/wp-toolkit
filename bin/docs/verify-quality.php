<?php

/**
 * DevTools: published documentation quality checks
 */

declare( strict_types=1 );

/**
 * Check the rendered pages, not the source they came from.
 *
 * The two existing verifiers check that the docs are *correct* -- that an
 * example's method calls resolve, that a hand-written module list matches the
 * registry. Nothing checked that a page is *readable*, and a docs build can
 * pass every correctness guard while publishing a dead link, a raw `--` where
 * an em dash was meant, or a paragraph written to the toolkit's maintainer
 * rather than to the person reading it.
 *
 * Run against `docs/` after generation, so it sees exactly what a reader sees:
 * a defect introduced by a template is caught the same way as one typed into a
 * docblock, and neither needs a rule of its own here.
 *
 * @param string $root Absolute path to the repository root.
 * @return string[] Human-readable problems, empty when the set is clean.
 */
function zestry_verify_quality( string $root ): array {
	$problems = array();

	foreach ( zestry_documentation_pages( $root . '/docs' ) as $relative => $path ) {
		$lines = explode( "\n", (string) file_get_contents( $path ) );

		$problems = array_merge(
			$problems,
			zestry_check_links( $root, $relative, $path, $lines ),
			zestry_check_prose( $relative, $lines )
		);
	}

	return $problems;
}

/**
 * Every markdown page under a directory, keyed by its path relative to the root.
 *
 * @param string $directory Absolute path to search.
 * @return array<string, string> Repo-relative path => absolute path.
 */
function zestry_documentation_pages( string $directory ): array {
	if ( ! is_dir( $directory ) ) {
		return array();
	}

	$pages = array();
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory ) );

	foreach ( $files as $file ) {
		if ( $file->isFile() && 'md' === $file->getExtension() ) {
			$pages[ 'docs/' . substr( $file->getPathname(), strlen( $directory ) + 1 ) ] = $file->getPathname();
		}
	}

	ksort( $pages );

	return $pages;
}

/**
 * Every heading anchor a page offers, read once per page and remembered.
 *
 * @param string $path Absolute path to the page.
 * @return string[] The anchors, without their leading `#`.
 */
function zestry_page_anchors( string $path ): array {
	static $cache = array();

	if ( isset( $cache[ $path ] ) ) {
		return $cache[ $path ];
	}

	$anchors = array();
	$fenced  = false;

	foreach ( explode( "\n", (string) file_get_contents( $path ) ) as $line ) {
		if ( preg_match( '/^\s*```/', $line ) ) {
			$fenced = ! $fenced;
			continue;
		}

		if ( ! $fenced && preg_match( '/^#+\s+(.*)$/', $line, $heading ) ) {
			$anchors[] = zestry_heading_anchor( $heading[1] );
		}
	}

	$cache[ $path ] = $anchors;

	return $anchors;
}

/**
 * Report every relative link on a page whose target does not exist.
 *
 * A dead link is the defect a reader hits hardest and an author never sees:
 * nine module pages shipped a `../path/` that resolved nowhere, because `path`
 * is a service and lives in the other tree. GitHub renders a directory link as
 * that directory's README, so `services/` is resolved the same way here.
 *
 * @param string   $root     Absolute path to the repository root.
 * @param string   $relative The page's repo-relative path, for the message.
 * @param string   $path     The page's absolute path.
 * @param string[] $lines    The page's lines.
 * @return string[] Problems found.
 */
function zestry_check_links( string $root, string $relative, string $path, array $lines ): array {
	$problems = array();
	$fenced   = false;
	$headings = array();

	foreach ( $lines as $line ) {
		if ( preg_match( '/^\s*```/', $line ) ) {
			$fenced = ! $fenced;
			continue;
		}

		if ( ! $fenced && preg_match( '/^#+\s+(.*)$/', $line, $heading ) ) {
			$headings[] = zestry_heading_anchor( $heading[1] );
		}
	}

	$fenced = false;

	foreach ( $lines as $number => $line ) {
		if ( preg_match( '/^\s*```/', $line ) ) {
			$fenced = ! $fenced;
			continue;
		}

		if ( $fenced ) {
			continue;
		}

		if ( ! preg_match_all( '/\[[^\]]*\]\(([^)\s]+)\)/', $line, $links ) ) {
			continue;
		}

		foreach ( $links[1] as $target ) {
			if ( str_starts_with( $target, 'http' ) || str_starts_with( $target, 'mailto:' ) ) {
				continue;
			}

			// A bare `#anchor` points within this page.
			if ( str_starts_with( $target, '#' ) ) {
				if ( ! in_array( substr( $target, 1 ), $headings, true ) ) {
					$problems[] = sprintf(
						'%s:%d — links to %s, which is not a heading on this page',
						$relative,
						$number + 1,
						$target
					);
				}

				continue;
			}

			$file     = strtok( $target, '#' );
			$fragment = substr( (string) strstr( $target, '#' ), 1 );
			$full     = realpath( dirname( $path ) . '/' . $file );

			if ( false !== $full && is_dir( $full ) ) {
				$full = realpath( $full . '/README.md' );
			}

			if ( false === $full || ! is_file( $full ) ) {
				$problems[] = sprintf(
					'%s:%d — links to %s, which does not exist',
					$relative,
					$number + 1,
					$target
				);

				continue;
			}

			/*
			 * A cross-page `#anchor` was checked as far as the filename and no
			 * further, so every one of the inherited-member links landed at the
			 * top of the right page and nothing said so. A fragment that names
			 * no heading is the same defect as a missing file, one scroll later.
			 */
			if ( '' !== $fragment && ! in_array( $fragment, zestry_page_anchors( $full ), true ) ) {
				$problems[] = sprintf(
					'%s:%d — links to %s, but #%s is not a heading on that page',
					$relative,
					$number + 1,
					$target,
					$fragment
				);
			}
		}
	}

	return $problems;
}

/**
 * GitHub's anchor for a heading: lowercased, punctuation dropped, spaces hyphenated.
 *
 * @param string $heading The heading text, without its leading hashes.
 * @return string The anchor, without its leading `#`.
 */
function zestry_heading_anchor( string $heading ): string {
	// Inline markup is not part of the anchor: `` `run()` `` anchors as `run`,
	// and a linked heading anchors as its label. `_` is deliberately not in
	// that set: it is a word character GitHub keeps, so stripping it as an
	// emphasis marker slugged `get_plugin()` to `getplugin` and made every
	// underscore heading unreachable by the check below.
	$text = (string) preg_replace( '/[`*]/', '', $heading );
	$text = (string) preg_replace( '/\[([^\]]*)\]\([^)]*\)/', '$1', $text );

	// The generator's own rule, so a link it writes and the check that reads it
	// back cannot disagree about what a heading anchors to.
	return zestry_anchor( rtrim( $text ) );
}

/**
 * Report published prose that reads as a note to the toolkit's own maintainer.
 *
 * A docblock is read both by someone working on this package and by whoever
 * reads the page generated from it, and the second audience is easy to forget
 * while writing for the first. These are the phrases that gave it away: design
 * history the reader did not live through, a decision defended against an
 * objection nobody raised, and the reader referred to in the third person.
 *
 * Checked against the rendered page rather than the docblock, so a phrase
 * hardcoded in a page template is caught the same way as one typed into source.
 *
 * @param string   $relative The page's repo-relative path, for the message.
 * @param string[] $lines    The page's lines.
 * @return string[] Problems found.
 */
function zestry_check_prose( string $relative, array $lines ): array {
	$banned = array(
		// Bare stems, so no article can slip one past: "a consumer's own hook"
		// and "a consuming plugin's subclass" are the same third person as
		// "the consumer", and the reader of every page here is that consumer.
		'consumer'              => 'address the reader as "you"',
		'consuming plugin'      => 'address the reader as "your plugin"',
		'used to be'            => 'a reader did not see the old behaviour; state the current one',
		'used to return'        => 'a reader did not see the old behaviour; state the current one',
		'deliberately does not' => 'say what it does, not what it was decided against',
		'was removed'           => 'design history; the reader did not see it',
		'the reasoning is'      => 'design history; say what the reader should do',
		'worth knowing'         => 'if it is worth knowing, state it without the preamble',
		'proves the line'       => 'internal argument; state the rule instead',
	);

	$problems = array();
	$fenced   = false;

	foreach ( $lines as $number => $line ) {
		if ( preg_match( '/^\s*```/', $line ) ) {
			$fenced = ! $fenced;
			continue;
		}

		// Code, and the generated banner, are not prose a reader is asked to read.
		if ( $fenced || preg_match( '/^(?: {4}|\t|<!--|    )/', $line ) ) {
			continue;
		}

		foreach ( $banned as $phrase => $instead ) {
			if ( stripos( $line, $phrase ) !== false ) {
				$problems[] = sprintf(
					'%s:%d — "%s" reads as a note to this toolkit\'s maintainer; %s',
					$relative,
					$number + 1,
					$phrase,
					$instead
				);
			}
		}

		if ( preg_match( '/(?<=\S) -- (?=\S)/', zestry_strip_code_spans( $line ) ) ) {
			$problems[] = sprintf(
				'%s:%d — a literal `--` reached the page; prose is normalised by zestry_write_page()',
				$relative,
				$number + 1
			);
		}
	}

	return $problems;
}

/**
 * A line with its inline code spans removed.
 *
 * @param string $line One line of markdown.
 * @return string The line, without anything between backticks.
 */
function zestry_strip_code_spans( string $line ): string {
	return (string) preg_replace( '/`[^`]*`/', '', $line );
}

/**
 * The source files whose text follows `.claude/references/docs-writing-rules.md`.
 *
 * The rule checks run only on these, so a module is added here when its text is
 * rewritten and the build never fails on text nobody has reached yet. A path
 * ending in `/` covers every PHP file under it.
 *
 * @return string[] Repo-relative paths.
 */
function zestry_writing_rules_scope(): array {
	return array(
		'src/Kernel/',
		'src/Modules/',
		'src/DevTools/',
		'resources/commands/',
	);
}

/**
 * Check the rewritten source files against the writing rules that can be counted.
 *
 * Errors fail the docs build; warnings are printed and do not. Every rule
 * counted here is an error.
 *
 * @param string        $root  Absolute path to the repository root.
 * @param string[]|null $scope Repo-relative paths to check; null for {@see zestry_writing_rules_scope()}.
 * @return array{errors: string[], warnings: string[]}
 */
function zestry_verify_writing( string $root, ?array $scope = null ): array {
	$result = array(
		'errors'   => array(),
		'warnings' => array(),
	);

	foreach ( zestry_writing_rules_files( $root, $scope ?? zestry_writing_rules_scope() ) as $relative ) {
		$found = zestry_check_writing_file( $relative, (string) file_get_contents( $root . '/' . $relative ) );

		$result['errors']   = array_merge( $result['errors'], $found['errors'] );
		$result['warnings'] = array_merge( $result['warnings'], $found['warnings'] );
	}

	$result['errors'] = array_merge( $result['errors'], zestry_verify_license_headers( $root ) );

	return $result;
}

/**
 * Report a file under src/ whose header lost one of its three license lines.
 *
 * The header is copied into every plugin as written, so a rewrap that joins
 * the lines changes the license notice. Each line must stand on its own.
 *
 * @param string $root Absolute path to the repository root.
 * @return string[]
 */
function zestry_verify_license_headers( string $root ): array {
	$errors = array();
	$lines  = array(
		' * SPDX-License-Identifier: GPL-2.0-or-later',
		' * Copyright (c) Zestry',
		' * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit',
	);

	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src' ) );

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
			continue;
		}

		$header = explode( "\n", (string) file_get_contents( $file->getPathname(), false, null, 0, 2048 ) );

		foreach ( $lines as $expected ) {
			if ( ! in_array( $expected, $header, true ) ) {
				$errors[] = sprintf( '%s — the header must keep the line "%s" as it is (license header)', substr( $file->getPathname(), strlen( $root ) + 1 ), trim( $expected, ' *' ) );
			}
		}
	}

	return $errors;
}

/**
 * Expand a scope list into the PHP files it names.
 *
 * @param string   $root  Absolute path to the repository root.
 * @param string[] $scope Repo-relative files, or folders ending in `/`.
 * @return string[] Repo-relative PHP files, sorted.
 */
function zestry_writing_rules_files( string $root, array $scope ): array {
	$files = array();

	foreach ( $scope as $path ) {
		if ( ! str_ends_with( $path, '/' ) ) {
			$files[] = $path;
			continue;
		}

		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $path ) );

		foreach ( $iterator as $file ) {
			if ( $file->isFile() && ( 'php' === $file->getExtension() || str_ends_with( $file->getFilename(), '.php.stub' ) ) ) {
				$files[] = substr( $file->getPathname(), strlen( $root ) + 1 );
			}
		}
	}

	$files = array_values( array_unique( $files ) );
	sort( $files );

	return $files;
}

/**
 * Check one source file's docblocks and comments against the countable rules.
 *
 * Docblocks: the body, the text under @rationale and each example's
 * description, with code fences, tables and other tags left out. Comments: those inside a method body, told by their indent of two tabs
 * or more. Rule numbers refer to the writing rules.
 *
 * @param string $relative The file's repo-relative path, for the messages.
 * @param string $source   The file's contents.
 * @return array{errors: string[], warnings: string[]}
 */
function zestry_check_writing_file( string $relative, string $source ): array {
	$errors   = array();
	$warnings = array();
	$tokens   = token_get_all( $source );
	$count    = count( $tokens );
	$comment  = null;

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];

		if ( ! is_array( $token ) ) {
			continue;
		}

		if ( T_DOC_COMMENT === $token[0] ) {
			$kind  = zestry_docblock_kind( $tokens, $i );
			$found = 'file' === $kind ? array(
				'errors'   => array(),
				'warnings' => array(),
			) : zestry_check_docblock( $relative, $token[2], $token[1], 'class' === $kind );

			$errors   = array_merge( $errors, $found['errors'] );
			$warnings = array_merge( $warnings, $found['warnings'] );
			continue;
		}

		if ( T_COMMENT !== $token[0] || str_contains( $token[1], 'phpcs:' ) ) {
			continue;
		}

		$indent = zestry_line_indent( $source, $token[2] );

		if ( $indent < 2 ) {
			continue;
		}

		// Consecutive `//` lines are one comment.
		if ( null !== $comment && $token[2] === $comment['end'] + 1 && str_starts_with( $token[1], '//' ) ) {
			$comment['text'] .= "\n" . $token[1];
			$comment['end']   = $token[2] + substr_count( rtrim( $token[1] ), "\n" );
			continue;
		}

		if ( null !== $comment ) {
			$errors = array_merge( $errors, zestry_check_method_comment( $relative, $comment ) );
		}

		$comment = array(
			'line' => $token[2],
			'end'  => $token[2] + substr_count( rtrim( $token[1] ), "\n" ),
			'text' => $token[1],
		);
	}

	if ( null !== $comment ) {
		$errors = array_merge( $errors, zestry_check_method_comment( $relative, $comment ) );
	}

	return array(
		'errors'   => $errors,
		'warnings' => $warnings,
	);
}

/**
 * What a docblock documents: the file, a class, or a member.
 *
 * @param array<int, mixed> $tokens The file's tokens.
 * @param int               $index  The docblock's index.
 * @return string `file`, `class` or `member`.
 */
function zestry_docblock_kind( array $tokens, int $index ): string {
	$count = count( $tokens );

	for ( $i = $index + 1; $i < $count; $i++ ) {
		$token = $tokens[ $i ];

		if ( ! is_array( $token ) ) {
			return 'member';
		}

		if ( in_array( $token[0], array( T_WHITESPACE, T_ABSTRACT, T_FINAL, T_READONLY ), true ) ) {
			continue;
		}

		if ( in_array( $token[0], array( T_DECLARE, T_NAMESPACE, T_USE, T_DOC_COMMENT ), true ) ) {
			return 'file';
		}

		if ( in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) ) {
			return 'class';
		}

		return 'member';
	}

	return 'member';
}

/**
 * Check one docblock's published prose.
 *
 * @param string $relative The file's repo-relative path.
 * @param int    $line     The docblock's first line.
 * @param string $text     The docblock, delimiters included.
 * @param bool   $is_class Whether it documents a class, which may hold two callouts.
 * @return array{errors: string[], warnings: string[]}
 */
function zestry_check_docblock( string $relative, int $line, string $text, bool $is_class ): array {
	$errors     = array();
	$warnings   = array();
	$lines      = zestry_docblock_prose_lines( $text, $line );
	$paragraphs = zestry_prose_paragraphs( $lines );
	$callouts   = 0;

	foreach ( $paragraphs as $index => $paragraph ) {
		$where = sprintf( '%s:%d', $relative, $paragraph['line'] );

		if ( str_starts_with( $paragraph['text'], '> [!' ) ) {
			++$callouts;

			$sentences = zestry_sentences( (string) preg_replace( '/^> \[![A-Z]+\]\s*/', '', $paragraph['text'] ) );

			if ( count( $sentences ) > 3 ) {
				$errors[] = $where . ' — a callout of ' . count( $sentences ) . ' sentences; keep the rule and at most two more (rule 11)';
			}
		}

		if ( 0 === $index && ! $is_class && zestry_word_count( $paragraph['text'] ) > 15 && count( zestry_sentences( $paragraph['text'] ) ) === 1 ) {
			$errors[] = $where . ' — a summary of ' . zestry_word_count( $paragraph['text'] ) . ' words; keep it to 15 (docblock shape)';
		}

		$prose = zestry_strip_code_spans( $paragraph['text'] );

		if ( preg_match( '/(?<=\S) (?:--|—) (?=\S)/u', $prose ) ) {
			$errors[] = $where . ' — an aside set off with a dash; make it its own sentence (rule 2)';
		}

		if ( preg_match_all( '/\b(' . implode( '|', zestry_avoided_words() ) . ')\b/i', $prose, $words ) ) {
			$errors[] = $where . ' — avoid "' . implode( '", "', array_unique( array_map( 'strtolower', $words[1] ) ) ) . '" (rule 9)';
		}

		$sentences = zestry_sentences( $paragraph['text'] );

		if ( count( $sentences ) > 3 && ! str_starts_with( $paragraph['text'], '> [!' ) ) {
			$errors[] = $where . ' — a paragraph of ' . count( $sentences ) . ' sentences; split it, or make the facts a list (rule 1)';
		}

		foreach ( $sentences as $sentence ) {
			$length = zestry_word_count( $sentence );

			// The module list is one sentence by design: the docs build checks it against the registry.
			if ( $length > 20 && ! str_starts_with( $sentence, 'Available modules:' ) ) {
				$errors[] = sprintf( '%s — a sentence of %d words: "%s…" (rule 1)', $where, $length, mb_substr( $sentence, 0, 60 ) );
			}
		}
	}

	$raw = explode( "\n", $text );

	foreach ( $lines as $number => $content ) {
		$width = strlen( str_replace( "\t", '    ', $raw[ $number - $line ] ?? '' ) );

		// A URL cannot be broken, so a line holding one may run wide.
		if ( $width > 100 && ! str_contains( $content, '://' ) ) {
			$errors[] = sprintf( '%s:%d — a line of %d columns; refill the paragraph to 80 (layout)', $relative, $number, $width );
		}

		$previous = $lines[ $number - 1 ] ?? '';
		$next     = $lines[ $number + 1 ] ?? '';
		$words    = str_word_count( $content );

		// A line of one or two words with its paragraph going on below is left over from a rewrap.
		if ( $words > 0 && $words <= 2 && '' !== trim( $previous ) && '' !== trim( $next ) && ! preg_match( '/^\s*(?:[-*>]|\d+\.)\s/', $next ) && ! preg_match( '/^\s*(?:[-*>]|\d+\.)\s/', $content ) ) {
			$errors[] = sprintf( '%s:%d — a line of %d word(s) inside a paragraph; refill it (layout)', $relative, $number, $words );
		}
	}

	$allowed = $is_class ? 2 : 1;

	if ( $callouts > $allowed ) {
		$errors[] = sprintf( '%s:%d — %d callouts; a %s docblock holds at most %d (rule 10)', $relative, $line, $callouts, $is_class ? 'class' : 'member', $allowed );
	}

	return array(
		'errors'   => $errors,
		'warnings' => $warnings,
	);
}

/**
 * The prose lines of a docblock: its body, @rationale and example descriptions, outside code.
 *
 * @param string $text The docblock, delimiters included.
 * @param int    $line The docblock's first line.
 * @return array<int, string> Line number => text, without the leading `*`.
 */
function zestry_docblock_prose_lines( string $text, int $line ): array {
	$prose  = array();
	$fenced = false;
	$in_tag = false;

	foreach ( explode( "\n", $text ) as $offset => $raw ) {
		$content = (string) preg_replace( '#^\s*(?:/\*\*|\*/|\*)\s?#', '', $raw );
		$content = (string) preg_replace( '#\s*\*/$#', '', $content );

		// WP-CLI reads an option's defaults and choices from between two `---` lines.
		if ( str_starts_with( ltrim( $content ), '```' ) || '---' === trim( $content ) ) {
			$fenced = ! $fenced;
			continue;
		}

		if ( $fenced ) {
			continue;
		}

		// A tag's own text is not checked. The prose under @rationale is, and so
		// is an example's description; its code is fenced and skipped above.
		if ( str_starts_with( ltrim( $content ), '@' ) ) {
			$in_tag = ! preg_match( '/^@(?:rationale|example|setup)\b/', ltrim( $content ) );
			continue;
		}

		if ( $in_tag ) {
			continue;
		}

		// A table row, or a line indented as code: a WP-CLI synopsis writes its examples that way.
		if ( str_starts_with( ltrim( $content ), '|' ) || str_starts_with( $content, '    ' ) ) {
			continue;
		}

		$prose[ $line + $offset ] = $content;
	}

	return $prose;
}

/**
 * Join prose lines into paragraphs and list items.
 *
 * @param array<int, string> $lines Line number => text.
 * @return array<int, array{line: int, text: string}>
 */
function zestry_prose_paragraphs( array $lines ): array {
	$paragraphs = array();
	$current    = null;

	foreach ( $lines as $number => $content ) {
		$trimmed = trim( $content );
		$starts  = '' === $trimmed || (bool) preg_match( '/^(?:[-*] |\d+\. |> \[!)/', $trimmed );

		if ( null !== $current && ( $starts || ( str_starts_with( $current['text'], '> ' ) && ! str_starts_with( $trimmed, '>' ) ) ) ) {
			$paragraphs[] = $current;
			$current      = null;
		}

		if ( '' === $trimmed ) {
			continue;
		}

		$text = str_starts_with( $trimmed, '> ' ) && null !== $current ? substr( $trimmed, 2 ) : $trimmed;

		if ( null === $current ) {
			$current = array(
				'line' => $number,
				'text' => $text,
			);
			continue;
		}

		$current['text'] .= ' ' . $text;
	}

	if ( null !== $current ) {
		$paragraphs[] = $current;
	}

	return $paragraphs;
}

/**
 * Check one comment inside a method body (rule 14).
 *
 * @param string                                  $relative The file's repo-relative path.
 * @param array{line: int, end: int, text: string} $comment  The comment.
 * @return string[] Problems found.
 */
function zestry_check_method_comment( string $relative, array $comment ): array {
	$problems = array();
	$text     = trim( (string) preg_replace( '#^\s*(?://|/\*+|\*/|\*)\s?#m', '', $comment['text'] ) );
	$where    = sprintf( '%s:%d', $relative, $comment['line'] );

	// Commented-out code is not prose: a line ending as a statement or a block does is left out.
	$text  = implode( "\n", preg_grep( '/[;{}(,]\s*$|^\s*[)}\]]/', explode( "\n", $text ), PREG_GREP_INVERT ) );
	$lines = count( array_filter( array_map( 'trim', explode( "\n", $text ) ) ) );
	$count = count( zestry_sentences( $text ) );

	if ( $lines > 5 || $count > 3 ) {
		$problems[] = sprintf( '%s — a comment of %d lines and %d sentences; keep three short sentences, and move a longer reason to @rationale (rule 14)', $where, $lines, $count );
	}

	if ( preg_match( '/(?<=\S) (?:--|—) (?=\S)/u', zestry_strip_code_spans( $text ) ) ) {
		$problems[] = $where . ' — an aside set off with a dash in a comment; make it its own sentence (rule 2)';
	}

	return $problems;
}

/**
 * Split prose into sentences.
 *
 * @param string $text One paragraph.
 * @return string[]
 */
function zestry_sentences( string $text ): array {
	$text = trim( zestry_strip_code_spans_keeping_words( (string) preg_replace( '/^> \[![A-Z]+\]\s*/', '', $text ) ) );

	if ( '' === $text ) {
		return array();
	}

	return preg_split( '/(?:(?<=[.!?])|(?<=[.!?]\*\*))\s+(?=[A-Z`*\[({])/', $text ) ?: array( $text );
}

/**
 * Count the words of a piece of prose; a code span counts as one.
 *
 * @param string $text Prose.
 * @return int
 */
function zestry_word_count( string $text ): int {
	return count( preg_split( '/\s+/', trim( zestry_strip_code_spans_keeping_words( $text ) ) ) ?: array() );
}

/**
 * Replace each inline code span by one placeholder word.
 *
 * @param string $text Prose.
 * @return string
 */
function zestry_strip_code_spans_keeping_words( string $text ): string {
	return (string) preg_replace( '/`[^`]*`/', 'CODE', $text );
}

/**
 * The words rule 9 asks a text to avoid.
 *
 * @return string[] Regex-safe alternatives.
 */
function zestry_avoided_words(): array {
	return array( 'basically', 'clearly', 'easy', 'easily', 'just', 'logically', 'merely', 'obviously', 'of course', 'quick', 'quickly', 'simply', 'trivial', 'really', 'very', 'actually', 'in fact', 'at all', 'whatsoever' );
}

/**
 * How many tabs indent a line.
 *
 * @param string $source The file's contents.
 * @param int    $line   1-based line number.
 * @return int
 */
function zestry_line_indent( string $source, int $line ): int {
	static $cache = array();

	$key = md5( $source );

	if ( ! isset( $cache[ $key ] ) ) {
		$cache = array( $key => explode( "\n", $source ) );
	}

	$text = $cache[ $key ][ $line - 1 ] ?? '';

	return strlen( $text ) - strlen( ltrim( $text, "\t" ) );
}
