<?php

/**
 * SiteHealth API: DebugSection base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\SiteHealth;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * One panel on the Site Health *Info* tab.
 *
 * A file in `resources/debug-sections/` returns one of these. Its filename is
 * the section's identifier: for plugin `acme-plugin`, `status.php` becomes
 * `acme-plugin_status`. This page calls a section a panel.
 *
 * A {@see HealthCheck} has a verdict (good, recommended or critical). A panel
 * has none. It lists your plugin's current state.
 *
 * The tab's "Copy site info to clipboard" button copies every panel. The user
 * pastes the result into a support ticket.
 *
 * @stub debug-section.php.stub
 *
 * @example A section
 * `fields()` is keyed by field id, any string you choose. Each field needs a
 * translated `label` and a `value`. The `debug` key is what the copied text
 * says instead of the value.
 *
 * Reach any module with `$this->with( … )`, so the section reports real state.
 *
 * ```
 * use Acme\Plugin\Core\Modules\Options;
 * use Acme\Plugin\Core\Modules\SiteHealth\DebugSection;
 *
 * return new class extends DebugSection {
 *
 *     public function label(): string {
 *         return __( 'Acme', 'acme-plugin' );
 *     }
 *
 *     public function fields(): array {
 *         $options = $this->with( Options::class );
 *         $has_key = '' !== (string) $options->get( 'api_key', '' );
 *
 *         return array(
 *             'api_key' => array(
 *                 'label' => __( 'API key', 'acme-plugin' ),
 *                 'value' => $has_key ? __( 'Set', 'acme-plugin' ) : __( 'Missing', 'acme-plugin' ),
 *                 'debug' => $has_key ? 'set' : 'missing',
 *             ),
 *             'last_sync' => array(
 *                 'label' => __( 'Last sync', 'acme-plugin' ),
 *                 'value' => (string) $options->get( 'last_sync', __( 'Never', 'acme-plugin' ) ),
 *             ),
 *         );
 *     }
 * };
 * ```
 */
abstract class DebugSection implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The heading shown above this panel.
	 *
	 * @return string A short, translated label — usually your plugin's name.
	 */
	abstract public function label(): string;

	/**
	 * The values this panel lists.
	 *
	 * Keyed by field id, in the shape WordPress reads:
	 *
	 * ```
	 * return array(
	 *     'api_key' => array(
	 *         'label'   => __( 'API key', 'acme-plugin' ),
	 *         'value'   => __( 'Set', 'acme-plugin' ),
	 *         'debug'   => 'set',  // optional: what the copied text says
	 *         'private' => false,  // optional: true keeps it out of the copy
	 *     ),
	 * );
	 * ```
	 *
	 * - `label` and `value` are required. A `value` may be an array of
	 *   `name => value` pairs, which is rendered as a list of pairs.
	 * - `debug` replaces the value in the copied text. Use a short English value,
	 *   because support reads the pasted text and the user may use another
	 *   language.
	 *
	 * > [!CAUTION]
	 * > **`private` does not hide a value.** The administrator still sees it on
	 * > screen, and `private` only leaves it out of the copied text. Never put a
	 * > credential in a field.
	 *
	 * To keep a whole panel out of the copy, see {@see is_private()}.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	abstract public function fields(): array;

	/**
	 * The identifier this section is registered under.
	 *
	 * Your filename with the plugin slug prefixed, as in the class description.
	 * Code that filters WordPress's `debug_information` can find the panel by
	 * this key. Users do not see it.
	 *
	 * @return string
	 */
	final public function get_id(): string {
		return $this->site_health()->get_id_of( $this );
	}

	/**
	 * A sentence under the heading, explaining what the panel is.
	 *
	 * Rendered inside a paragraph, so inline HTML only. Empty by default.
	 *
	 * @return string
	 */
	public function description(): string {
		return '';
	}

	/**
	 * Whether to show the number of fields beside the heading. Default false.
	 *
	 * @return bool
	 */
	public function show_count(): bool {
		return false;
	}

	/**
	 * Whether to leave the whole panel out of the copied text.
	 *
	 * The panel stays on screen. Default false.
	 *
	 * @return bool
	 */
	public function is_private(): bool {
		return false;
	}

	/**
	 * The module that discovered this section.
	 *
	 * @return SiteHealth
	 */
	final protected function site_health(): SiteHealth {
		return $this->with( SiteHealth::class );
	}
}
