<?php

/**
 * Admin Pages API: AdminMenu enum
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\AdminPages;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Which of WordPress's admin menus a page belongs to.
 *
 * A multisite network has two admin menus: the ordinary one each site gets, and
 * the network administrator's at `/wp-admin/network/`. They are built from
 * separate hooks and hold separate menus, so a page appears in one of them.
 *
 * - Put network-wide settings of a network-activated plugin in `Network`.
 * - Put anything a single site configures for itself in `Site`.
 *
 * `Network` does nothing on a single-site install. The hook never fires, so the
 * page is not registered.
 */
enum AdminMenu: string {

	case Site    = 'site';
	case Network = 'network';

	/**
	 * The menu the current request belongs to.
	 *
	 * @return self
	 *
	 * @internal
	 */
	public static function get_current(): self {
		return \is_network_admin() ? self::Network : self::Site;
	}

	/**
	 * The hook WordPress builds this menu on.
	 *
	 * @return string
	 *
	 * @internal
	 */
	public function get_menu_hook(): string {
		return match ( $this ) {
			self::Site    => 'admin_menu',
			self::Network => 'network_admin_menu',
		};
	}

	/**
	 * An absolute URL to a file in this menu's admin directory.
	 *
	 * @param string $path Path relative to the admin directory.
	 * @return string
	 *
	 * @internal
	 */
	public function get_url( string $path = '' ): string {
		return match ( $this ) {
			self::Site    => \admin_url( $path ),
			self::Network => \network_admin_url( $path ),
		};
	}
}
