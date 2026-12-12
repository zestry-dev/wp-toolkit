<?php

/**
 * DevTools: the Upgrading page's sections, one per release
 */

declare( strict_types=1 );

/**
 * Every release's upgrade notes, newest first, as markdown.
 *
 * Read from `src/DevTools/upgrade-notes.php`, the list `wp zt update` prints
 * from, so the page and the command say the same thing. Each release is a
 * section and each note a subsection: its summary, then its body.
 *
 * @param string $root Absolute path to the repository root.
 * @return string
 */
function zestry_generate_upgrade_notes( string $root ): string {
	$notes    = require $root . '/src/DevTools/upgrade-notes.php';
	$sections = array();

	foreach ( $notes as $release => $list ) {
		$section = array( '## ' . $release );

		foreach ( $list as $note ) {
			$section[] = '### ' . $note['title'];
			$section[] = $note['summary'];
			$section[] = $note['body'];
		}

		$sections[] = implode( "\n\n", $section );
	}

	return implode( "\n\n", $sections );
}
