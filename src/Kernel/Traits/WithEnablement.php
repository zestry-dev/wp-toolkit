<?php

/**
 * Core API: WithEnablement trait
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Traits;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Lets a discovered file decide whether it registers.
 *
 * The toolkit registers every file it discovers, such as an action, a route or a
 * post type.
 *
 * A file on disk is registered, so you cannot ship a file without switching it
 * on. These cases show the gap:
 *
 * - a post type behind a feature flag
 * - a route that needs a plugin that may not be installed
 * - a page that only makes sense on multisite
 *
 * Override {@see is_enabled()} to decide. Delete the override to register the
 * file again.
 *
 * @example Registering only when something else is present
 * The toolkit checks once per request, before it registers anything. When the
 * answer is false, no hook is bound and WordPress never hears of the file.
 *
 * ```
 * return new class() extends PostType {
 *
 *     public function is_enabled(): bool {
 *         return class_exists( 'WooCommerce' );
 *     }
 *
 *     // ...
 * };
 * ```
 *
 * @example Behind one of your own settings
 * The instance is wired before the toolkit asks it, so it can reach the whole
 * plugin here. That makes a stored setting usable as the switch. The plugin's
 * own options autoload, so reading one costs no query.
 *
 * ```
 * return new class() extends RestRoute {
 *
 *     public function is_enabled(): bool {
 *         return (bool) $this->with( Options::class )->get( 'expose_public_api' );
 *     }
 *
 *     // ...
 * };
 * ```
 *
 * @rationale
 * A trait serves twelve base classes with one default.
 *
 * - It is not on `WithPlugin`, which all twelve already use. A `Module` uses
 *   `WithPlugin` too and would gain an `is_enabled()` that nothing reads.
 * - No interface exists. Every caller reaches an instance through its own
 *   discovery guard, which has already established the base class.
 *
 * `Migration` does not use this trait. Migrations run at most once, in filename
 * order, and a skipped migration leaves a permanent gap. Enabling it later runs it
 * after migrations that assumed it had already run.
 *
 * A migration that should not always act checks that inside `up()`. The
 * migration is still recorded as run.
 */
trait WithEnablement {

	/**
	 * Returns whether this file registers.
	 *
	 * The toolkit calls it once per request, after it wires the instance and before
	 * it registers anything. Return false to register nothing: no hook is bound and
	 * no WordPress registration is made.
	 *
	 * **Keep it cheap.** A post type, a field or a schedule registers on every page
	 * view. It calls this method on every page view.
	 *
	 * - A constant, `class_exists()` or an autoloaded option is cheap.
	 * - A database query or a remote request runs on every request of the site.
	 *
	 * The default is true, so a file that does not override it registers.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return true;
	}
}
