<?php

/**
 * DevTools: the sections of the page for the older releases' upgrade notes
 */

declare( strict_types=1 );

require_once __DIR__ . '/upgrade-notes.php';

/**
 * The upgrade notes before 0.5.0, newest first, as markdown.
 *
 * The same rendering as the Upgrading page, for the releases that sit on a
 * page of their own.
 *
 * @param string $root Absolute path to the repository root.
 * @return string
 */
function zestry_generate_upgrade_notes_older( string $root ): string {
	return zestry_render_upgrade_notes( $root, true );
}
