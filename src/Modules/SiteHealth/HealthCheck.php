<?php

/**
 * SiteHealth API: HealthCheck base class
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
 * One check on the Site Health screen.
 *
 * A file in `resources/health-checks/` returns one of these. Its filename is the check's
 * identifier, so `api-key.php` becomes `{plugin-slug}_api-key` on the screen.
 *
 * @stub health-check.php.stub
 *
 * @example A check
 * `run()` returns one of {@see good()}, {@see recommended()} or
 * {@see critical()}. Reach any declared module with `$this->with( … )`, so the
 * check reads real state rather than guessing.
 *
 * The sentence and the actions are printed as HTML on the administrator's
 * Site Health screen. Escape with `esc_html()` anything you did not write
 * yourself: a stored setting, a remote response or an error message. Escape a
 * link's address with `esc_url()`, as the example does.
 *
 * ```
 * use Acme\Plugin\Core\Modules\SiteHealth\HealthCheck;
 * use Acme\Plugin\Core\Modules\Options;
 *
 * return new class extends HealthCheck {
 *
 *     public function label(): string {
 *         return __( 'Acme API key', 'acme-plugin' );
 *     }
 *
 *     public function run(): array {
 *         $options = $this->with( Options::class );
 *
 *         if ( '' !== (string) $options->get( 'api_key', '' ) ) {
 *             return $this->good( __( 'Your API key is set.', 'acme-plugin' ) );
 *         }
 *
 *         return $this->critical(
 *             __( 'Acme cannot reach its API without a key, so nothing will sync.', 'acme-plugin' ),
 *             sprintf(
 *                 '<a href="%s">%s</a>',
 *                 esc_url( admin_url( 'admin.php?page=acme-settings' ) ),
 *                 esc_html__( 'Add your API key', 'acme-plugin' )
 *             )
 *         );
 *     }
 * };
 * ```
 */
abstract class HealthCheck implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Everything is as it should be.
	 */
	public const STATUS_GOOD = 'good';

	/**
	 * Worth improving, but nothing is broken.
	 */
	public const STATUS_RECOMMENDED = 'recommended';

	/**
	 * Something is broken and the user should act.
	 */
	public const STATUS_CRITICAL = 'critical';

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The name shown for this check on the Site Health screen.
	 *
	 * @return string A short, translated label.
	 */
	abstract public function label(): string;

	/**
	 * Run the check.
	 *
	 * Runs on the Site Health screen and on the weekly cron behind it. Keep it
	 * fast and free of side effects. Return {@see good()}, {@see recommended()}
	 * or {@see critical()}.
	 *
	 * @return array<string, mixed> The result, as WordPress expects it.
	 */
	abstract public function run(): array;

	/**
	 * The identifier this check is registered under.
	 *
	 * Your filename with the plugin slug prefixed: `api-key.php` gives
	 * `{plugin-slug}_api-key`. The report shows this name.
	 *
	 * @return string
	 */
	final public function get_id(): string {
		return $this->site_health()->get_id_of( $this );
	}

	/**
	 * The category this check is filed under on the screen.
	 *
	 * Defaults to your plugin's name, which groups your checks and tells a reader
	 * whose check failed. Override it to use a WordPress category such as
	 * `Performance` or `Security`.
	 *
	 * @return string A short, translated badge label.
	 */
	public function badge_label(): string {
		return (string) $this->get_plugin()->get_header( 'Plugin Name' );
	}

	/**
	 * The colour of the badge beside the category.
	 *
	 * @return BadgeColor
	 */
	public function badge_color(): BadgeColor {
		return BadgeColor::Blue;
	}

	/**
	 * The module that discovered this check.
	 *
	 * @return SiteHealth
	 */
	final protected function site_health(): SiteHealth {
		return $this->with( SiteHealth::class );
	}

	/**
	 * Nothing to do.
	 *
	 * @param string $description What is fine, in a sentence. Printed as HTML: escape what you did not write.
	 * @param string $actions     Optional HTML, usually a link. Escaped by you.
	 * @return array<string, mixed>
	 */
	protected function good( string $description, string $actions = '' ): array {
		return $this->result( self::STATUS_GOOD, $description, $actions );
	}

	/**
	 * Worth improving, but nothing is broken.
	 *
	 * @param string $description What could be better, in a sentence. Printed as HTML: escape what you did not write.
	 * @param string $actions     Optional HTML, usually a link to where to fix it. Escaped by you.
	 * @return array<string, mixed>
	 */
	protected function recommended( string $description, string $actions = '' ): array {
		return $this->result( self::STATUS_RECOMMENDED, $description, $actions );
	}

	/**
	 * Something is broken and the user should act.
	 *
	 * @param string $description What is wrong and what it costs, in a sentence. Printed as HTML: escape what you did not write.
	 * @param string $actions     Optional HTML, usually a link to where to fix it. Escaped by you.
	 * @return array<string, mixed>
	 */
	protected function critical( string $description, string $actions = '' ): array {
		return $this->result( self::STATUS_CRITICAL, $description, $actions );
	}

	/**
	 * Assemble a result in the shape WordPress reads.
	 *
	 * {@see SiteHealth} fills in the `test` key. It must match the identifier
	 * the check registered under, which comes from the filename.
	 *
	 * @param string $status      One of this class's STATUS_ constants.
	 * @param string $description The sentence shown under the label.
	 * @param string $actions     Optional HTML.
	 * @return array<string, mixed>
	 */
	private function result( string $status, string $description, string $actions ): array {
		return array(
			'label'       => $this->label(),
			'status'      => $status,
			'badge'       => array(
				'label' => $this->badge_label(),
				'color' => $this->badge_color()->value,
			),
			'description' => \wpautop( $description ),
			'actions'     => $actions,
		);
	}
}
