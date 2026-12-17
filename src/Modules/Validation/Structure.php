<?php

/**
 * Validation API: Structure base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Validation;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * A value with properties of its own, built from an array by {@see Validation}.
 * A booking, an address or a guest is an example.
 *
 * ```
 * final class Booking extends Structure {
 *
 *     #[Property( 'Guest email.' ), Email]
 *     public string $email;
 *
 *     #[Property( 'Anything we should know.' )]
 *     public ?string $note = null;
 * }
 * ```
 *
 * Type a property as a Structure class. A route, an ability or an AJAX action
 * builds it from what was sent.
 *
 * Anywhere else, call `$validation->parse( Booking::class, $data )`. Every
 * property of the result has been checked.
 *
 * **That is the only way to get one.** The constructor is private, so `new
 * Booking()` is an error, and a subclass cannot declare a constructor. Give a
 * property a default value instead.
 *
 * Where to put things:
 *
 * - A check goes in a rule on the class.
 * - A cleanup goes in a rule's `sanitize()`.
 * - A value worked out from others goes in a method.
 *
 * @rationale
 * A class built without its constructor would skip the constructor body
 * silently, so a check there would never run. Calling the constructor would
 * mean mapping its parameters onto properties. A final, private, empty
 * constructor leaves nothing to skip.
 */
abstract class Structure {

	/**
	 * Built by {@see Validation} only.
	 */
	final private function __construct() {}
}
