<?php

/**
 * DevTools: the upgrade notes a plugin needs
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * Picks, from `upgrade-notes.php`, the changes a plugin has to make by hand to
 * catch up with the toolkit installed.
 *
 * A note belongs to the release that introduced it. It applies when both
 * conditions hold:
 *
 * - Some file the plugin copied came from before that release.
 * - The installed toolkit is that release or later.
 *
 * `zestry.lock.json` records which release wrote each file.
 */
class UpgradeNotes extends Module {

	/**
	 * Where the docs are published. A release's own are under `v{major}.{minor}/`.
	 *
	 * @var string
	 */
	public const DOCS_URL = 'https://zestry-dev.github.io/wp-toolkit/';

	/**
	 * The first release whose notes are on the Upgrading page. Older ones are on {@see OLDER_PAGE}.
	 *
	 * @var string
	 */
	public const OLDER_THAN = '0.5.0';

	/**
	 * The page holding the notes of every release before {@see OLDER_THAN}.
	 *
	 * @var string
	 */
	public const OLDER_PAGE = 'upgrading-0.4-and-older';

	/**
	 * Every note, keyed by the release that introduced it, newest first.
	 *
	 * @return array<string, array<int, array{title: string, summary: string, body: string, modules: string[]}>>
	 */
	public function get_all(): array {
		$notes = require __DIR__ . '/upgrade-notes.php';

		foreach ( $notes as $release => $list ) {
			foreach ( $list as $index => $note ) {
				$notes[ $release ][ $index ]['modules'] = $note['modules'] ?? array();
			}
		}

		return $notes;
	}

	/**
	 * The notes a plugin needs, keyed by release, oldest first.
	 *
	 * Oldest first because that is the order to work through them in.
	 *
	 * @param array<int, string|null> $froms     The release each copied file came from, as the lock records it. Null for a file copied before the lock recorded one.
	 * @param string|null             $installed The toolkit installed now. Null or a branch such as `dev-main` counts as newer than every release.
	 * @param string[]                $modules   The modules the plugin has, by `wp zt add` name.
	 * @param array<string, array<int, array{title: string, summary: string, body: string, modules: string[]}>>|null $notes The notes to choose from. Defaults to {@see get_all()}.
	 * @return array<string, array<int, array{title: string, summary: string, body: string, modules: string[]}>>
	 */
	public function get_applicable( array $froms, ?string $installed, array $modules, ?array $notes = null ): array {
		$applicable = array();

		foreach ( $notes ?? $this->get_all() as $release => $list ) {
			$release = (string) $release;

			if ( ! $this->is_installed( $release, $installed ) || ! $this->is_crossed( $release, $froms, $installed ) ) {
				continue;
			}

			$list = \array_values(
				\array_filter(
					$list,
					static function ( array $note ) use ( $modules ): bool {
						return array() === $note['modules'] || array() !== \array_intersect( $note['modules'], $modules );
					}
				)
			);

			if ( array() !== $list ) {
				$applicable[ $release ] = $list;
			}
		}

		\uksort( $applicable, 'version_compare' );

		return $applicable;
	}

	/**
	 * The Upgrading page for the toolkit installed.
	 *
	 * A release links to its own version of the docs, which stays put. Anything
	 * else links to the latest.
	 *
	 * A note from before 0.5.0 is on its own page. Docs from before that split
	 * have every note on `upgrading`, so those link there.
	 *
	 * @param string|null $installed The toolkit installed now.
	 * @param string|null $note_release The release of the note to link to, or null for the page of the newest.
	 * @return string
	 */
	public function get_page_url( ?string $installed, ?string $note_release = null ): string {
		$release = null === $installed ? null : $this->get_release( $installed );
		$page    = 'upgrading';

		if ( null !== $note_release && \version_compare( $note_release, self::OLDER_THAN, '<' ) && ( null === $release || \version_compare( $release, self::OLDER_THAN, '>=' ) ) ) {
			$page = self::OLDER_PAGE;
		}

		if ( null === $release ) {
			return self::DOCS_URL . $page;
		}

		return self::DOCS_URL . 'v' . \implode( '.', \array_slice( \explode( '.', $release ), 0, 2 ) ) . '/' . $page;
	}

	/**
	 * Whether the installed toolkit is this release or later.
	 *
	 * @param string      $release   The release a note belongs to.
	 * @param string|null $installed The toolkit installed now.
	 * @return bool
	 */
	private function is_installed( string $release, ?string $installed ): bool {
		$current = null === $installed ? null : $this->get_release( $installed );

		return null === $current || \version_compare( $current, $release, '>=' );
	}

	/**
	 * Whether any copied file came from before this release.
	 *
	 * A file from an unrecorded release might be from any of them, so it counts.
	 * So does one from a branch other than the one installed. A file from the
	 * branch installed now is as new as anything.
	 *
	 * @param string                  $release   The release a note belongs to.
	 * @param array<int, string|null> $froms     The release each copied file came from.
	 * @param string|null             $installed The toolkit installed now.
	 * @return bool
	 */
	private function is_crossed( string $release, array $froms, ?string $installed ): bool {
		foreach ( $froms as $from ) {
			if ( null === $from ) {
				return true;
			}

			$from_release = $this->get_release( $from );

			if ( null !== $from_release ? \version_compare( $from_release, $release, '<' ) : $from !== $installed ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The release a version names, without its leading `v`, or null for a branch.
	 *
	 * @param string $version A version as Composer reports it, e.g. `v0.3.0`, `0.3.0-beta.1` or `dev-main`.
	 * @return string|null
	 */
	private function get_release( string $version ): ?string {
		return 1 === \preg_match( '/^v?(\d+\.\d+\.\d+(?:-[\w.]+)?)$/', $version, $match ) ? $match[1] : null;
	}
}
