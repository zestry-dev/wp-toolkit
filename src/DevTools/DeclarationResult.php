<?php

/**
 * DevTools: bootstrap.php declaration outcome
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

/**
 * Why {@see BootstrapFile::declare_modules()} did or did not write.
 *
 * A boolean cannot carry this. Two results both mean nothing was written:
 *
 * - Every module was already declared. This is the ordinary result of
 *   re-running a command.
 * - The file could not be parsed. This is a failure you have to act on.
 *
 * One value reports both, so a caller stays silent for the first and speaks up
 * for the second.
 */
enum DeclarationResult {

	/**
	 * Entries were appended and the file was written.
	 */
	case Declared;

	/**
	 * Every class was already declared, so there was nothing to write.
	 */
	case AlreadyDeclared;

	/**
	 * There is no `bootstrap.php` to append to.
	 */
	case NoFile;

	/**
	 * The file does not end in the returned array that every generated file ends
	 * with. Appending would have to guess where an entry belongs.
	 */
	case Unrecognized;

	/**
	 * The file matched but could not be written back.
	 */
	case NotWritable;
}
