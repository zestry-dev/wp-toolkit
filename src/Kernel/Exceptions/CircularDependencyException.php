<?php

/**
 * Core API: Circular-dependency exception class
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
 * Thrown when two modules reach for each other while building.
 *
 * Only `make()` throws it. The plugin tracks the classes it is building and
 * throws this exception when one is requested again.
 *
 * - `get()` stores the shared instance before the module boots. A module that
 *   asks for it during that boot receives the instance still being built.
 * - `make()` stores nothing, so two modules that make each other would recurse
 *   until the stack runs out.
 */
class CircularDependencyException extends ModuleException {
}
