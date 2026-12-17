<?php

/**
 * Core API: Module-not-found exception class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Exceptions;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a requested module class cannot be built.
 *
 * The class does not exist, or it is not a
 * {@see \Zestry\WPToolkit\Kernel\Abstracts\Module}, so no instance can be created.
 *
 * The plugin checks this first, before it looks up the declaration.
 */
class ModuleNotFoundException extends ModuleException {
}
