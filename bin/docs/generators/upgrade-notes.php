<?php

/**
 * DevTools: the Upgrading page's sections, one per release
 */

declare( strict_types=1 );

/**
 * The release the Upgrading page starts at. Older notes have a page of their own.
 *
 * Read from `UpgradeNotes::OLDER_THAN` by name, since the docs build loads no autoloader.
 */
const ZESTRY_UPGRADE_NOTES_SPLIT = '0.5.0';

/**
 * The upgrade notes of 0.5.0 and later, newest first, as markdown.
 *
 * Read from `src/DevTools/upgrade-notes.php`, the list `wp zt update` prints
 * from, so the page and the command say the same thing. Each release is a
 * section: a table with one row per note, then a subsection for each note.
 *
 * @param string $root Absolute path to the repository root.
 * @return string
 */
function zestry_generate_upgrade_notes( string $root ): string {
	return zestry_render_upgrade_notes( $root, false );
}

/**
 * Render the releases on one side of the split.
 *
 * @param string $root  Absolute path to the repository root.
 * @param bool   $older True for the releases before the split, false for the rest.
 * @return string
 */
function zestry_render_upgrade_notes( string $root, bool $older ): string {
	$notes    = require $root . '/src/DevTools/upgrade-notes.php';
	$sections = array();
	$anchors  = array();

	foreach ( $notes as $release => $list ) {
		if ( $older !== version_compare( (string) $release, ZESTRY_UPGRADE_NOTES_SPLIT, '<' ) ) {
			continue;
		}

		$rows    = array( '| Change | Affects you if | Do |', '| --- | --- | --- |' );
		$details = array();

		foreach ( $list as $note ) {
			$anchor = zestry_upgrade_note_anchor( $note['title'], (string) $release );

			if ( isset( $anchors[ $anchor ] ) ) {
				fwrite( STDERR, sprintf( "Two upgrade notes anchor to #%s: %s\n", $anchor, $note['title'] ) );
				exit( 1 );
			}

			$anchors[ $anchor ] = true;

			$rows[] = sprintf(
				'| [%s](#%s) | %s | %s |',
				$note['title'],
				$anchor,
				zestry_upgrade_cell( $note['affects'] ?? zestry_upgrade_note_affects( $note['modules'] ?? array() ) ),
				zestry_upgrade_cell( $note['do'] ?? $note['summary'] )
			);

			$details[] = '### ' . $note['title'];

			if ( ! isset( $note['do'] ) ) {
				$details[] = $note['summary'];
			}

			$details[] = $note['body'];
		}

		$sections[] = implode( "\n\n", array_merge( array( '## ' . $release, implode( "\n", $rows ) ), $details ) );
	}

	return implode( "\n\n", $sections );
}

/**
 * The "Affects you if" cell of a note that states none.
 *
 * @param string[] $modules The modules the note concerns, by `wp zt add` name.
 * @return string
 */
function zestry_upgrade_note_affects( array $modules ): string {
	if ( array() === $modules ) {
		return 'always';
	}

	$names = array();

	foreach ( $modules as $module ) {
		$names[] = '`' . $module . '`';
	}

	return sprintf( 'you have the %s %s', implode( ' or ', $names ), 1 === count( $names ) ? 'module' : 'modules' );
}

/**
 * Make text safe for a table cell.
 *
 * @param string $text One line of markdown.
 * @return string
 */
function zestry_upgrade_cell( string $text ): string {
	return str_replace( '|', '\\|', $text );
}

/**
 * The anchor of a note's heading, which both GitHub and the docs site agree on.
 *
 * The two slug a heading differently when it has punctuation: GitHub keeps an
 * underscore and drops an apostrophe, the docs site turns both into a hyphen.
 * A title is held to what they slug alike, so a link to it cannot break.
 *
 * @param string $title   The note's title.
 * @param string $release The release it belongs to, for the message.
 * @return string
 */
function zestry_upgrade_note_anchor( string $title, string $release ): string {
	$text = str_replace( '`', '', $title );

	if ( 1 !== preg_match( '/^[A-Za-z0-9-]+(?: [A-Za-z0-9-]+)*$/', $text ) || str_contains( $text, '--' ) ) {
		fwrite(
			STDERR,
			sprintf( "Upgrade note title \"%s\" (%s) has punctuation GitHub and the docs site slug differently.\nUse letters, digits, spaces and single hyphens only.\n", $title, $release )
		);
		exit( 1 );
	}

	return zestry_anchor( $text );
}
