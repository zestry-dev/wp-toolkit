<?php

/**
 * Admin Pages API: AdminPage base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\AdminPages;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Modules\Cookie;
use Zestry\WPToolkit\Modules\Views;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * Base class for a file-based WordPress admin page.
 *
 * A page file returns an AdminPage subclass instance; the AdminPages module
 * wires it (assigning the plugin, so `with()` reaches every module), registers
 * it in the admin menu using the typed accessors below, and dispatches to
 * render() when the page is viewed. The page's slug is derived from its path
 * within the pages directory, so `resources/admin-pages/settings.php` becomes
 * `{plugin-slug}_settings` and `resources/admin-pages/reports/index.php`
 * becomes `{plugin-slug}_reports`. The root `resources/admin-pages/index.php`,
 * if present, becomes the bare `{plugin-slug}` itself.
 *
 * Authorization is enforced by the module before render(): the current user must
 * satisfy capability(), and a nonce is verified on POST. A page therefore only
 * has to describe itself (title, capability, placement) and render its markup.
 *
 * **A page reads `$_POST` and `$_FILES` itself**, unlike a route, an ability
 * or an AJAX action, which declare what they accept with `#[Property]`. A page is reached
 * twice by two methods -- the GET that draws the form and the POST that submits
 * it -- and one declaration cannot describe both: a field that is required on
 * the second is absent on the first. The nonce and the capability are still
 * checked for you, so what is left is reading the values and sanitising them.
 * If you added `validation`, a submission can still be checked against a class:
 * `$this->with( Validation::class )->parse( Form::class, wp_unslash( $_POST ) )`.
 *
 * A file at `resources/admin-pages/settings.php` registers as a top-level menu page with
 * the slug `{plugin}-settings` (see {@see get_page_slug()}). Return a ParentMenu
 * case from `parent()` to nest it under a core WordPress menu instead, such as
 * `ParentMenu::Settings`. Reach any declared module with
 * `$this->with( Path::class )`; a page also has {@see views()}, {@see cookies()}
 * and {@see admin_pages()} as typed accessors.
 * `wp zt make page <name>` generates a starting point.
 *
 * A page rendering its own full-width application shell rather than the usual
 * WordPress "wrap" layout should extend {@see ModernAdminPage} instead, which
 * is this class plus a critical-CSS reset of wp-admin's default chrome. It
 * satisfies the same discovery guard, so it is a drop-in swap for the
 * `extends AdminPage` a generated file starts with.
 *
 * @stub page.php.stub
 */
abstract class AdminPage implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The page title, used for the browser tab and as the default menu label.
	 *
	 * The module prints no heading of its own: show it in your markup, as the
	 * generated template does.
	 *
	 * @return string
	 */
	abstract public function title(): string;

	/**
	 * The capability a user must have to see and open the page.
	 *
	 * @return string
	 */
	abstract public function capability(): string;

	/**
	 * Render the page markup. Output is echoed inside the admin wrapper.
	 *
	 * @return void
	 */
	abstract public function render(): void;

	/**
	 * The menu label. Defaults to the page title.
	 *
	 * @return string
	 */
	public function menu_title(): string {
		return $this->title();
	}

	/**
	 * The label of this page's own entry at the top of its submenu. Defaults to
	 * the menu label.
	 *
	 * WordPress lists a top-level page again as the first item of its own
	 * submenu, under the menu's label -- so a menu called "Acme" opens onto an
	 * "Acme" item above "Settings". Return what that item should say instead:
	 *
	 * ```php
	 * public function submenu_title(): string {
	 *     return __( 'Dashboard', 'acme' );
	 * }
	 * ```
	 *
	 * Read only for a top-level page, and shown only once something is nested
	 * under it: a page of yours, a post type whose `show_in_menu` names this
	 * page, or another plugin's.
	 *
	 * @return string
	 */
	public function submenu_title(): string {
		return $this->menu_title();
	}

	/**
	 * Where the page is placed in the admin menu.
	 *
	 * Return a ParentMenu case to nest under a core WordPress menu; a fully-qualified
	 * page slug — build a sibling's with `$this->get_page_slug( 'dashboard' )` rather
	 * than writing the prefix — or an existing WordPress menu slug such as `edit.php`,
	 * to nest under that; or null to use the folder-based placement (a nested file
	 * nests under its top-level folder's page -- WordPress admin menus are only two
	 * levels deep, so `dashboard/adv/tuning.php` still lands under `dashboard`) or a
	 * top-level menu at the root.
	 *
	 * A page nested by its folder needs the folder's own page to exist: an
	 * `index.php` inside the folder, or `<folder>.php` beside it. Without one,
	 * discovery throws, unless the page returns a `parent()` of its own.
	 *
	 * An explicit non-null return here always overrides the folder-based placement.
	 *
	 * @return ParentMenu|string|null
	 */
	public function parent(): ParentMenu|string|null {
		return null;
	}

	/**
	 * Whether this page is reachable by URL but absent from every menu.
	 *
	 * For a screen nobody browses to: a confirmation step, a per-item editor
	 * reached from a row action, the far side of a redirect. Return true and the
	 * page registers exactly as any other -- {@see get_page_url()} still builds
	 * its address, {@see capability()} is still enforced, `handle_submit()` still
	 * runs -- but nothing lists it.
	 *
	 * ```
	 * public function is_hidden(): bool {
	 *     return true;
	 * }
	 * ```
	 *
	 * {@see parent()} and {@see position()} stop meaning anything, since there is
	 * no menu to sit in, and no other page may nest under this one.
	 *
	 * @rationale
	 * WordPress's mechanism is `add_submenu_page()` with an empty parent, which
	 * registers the hook in `$_registered_pages` -- the thing `admin.php` checks
	 * before serving `?page=` -- while the menu entry goes into `$submenu['']`,
	 * a bucket no top-level menu claims, so nothing lists it. It is `''` rather
	 * than `null`, which `plugin_basename()` turns into `''` through
	 * `str_replace()` calls a null argument deprecates on PHP 8.1.
	 *
	 * Not a `ParentMenu` case, and not a sentinel from `parent()`: that enum
	 * answers "which core menu is above me" with a file, and a hidden page has no
	 * file to name. `parent()` has also already spent `null` on "decide by
	 * folder".
	 *
	 * @return bool
	 */
	public function is_hidden(): bool {
		return false;
	}

	/**
	 * Which admin menu the page appears in.
	 *
	 * The default is the ordinary per-site admin. Return `AdminMenu::Network` for
	 * a page that belongs to the network administrator on a multisite install —
	 * settings that apply to every site, and are not a single site's to change:
	 *
	 * ```
	 * public function menu(): AdminMenu {
	 *     return AdminMenu::Network;
	 * }
	 *
	 * public function capability(): string {
	 *     return 'manage_network_options';
	 * }
	 * ```
	 *
	 * Pick the capability to match — `manage_options` is a site administrator's,
	 * and every site has one. A network page is inert on a single-site install.
	 *
	 * The two menus hold different sections, so a network page's {@see parent()}
	 * is limited to those the network menu has.
	 *
	 * @return AdminMenu
	 */
	public function menu(): AdminMenu {
		return AdminMenu::Site;
	}

	/**
	 * The menu position, or null for the default ordering.
	 *
	 * This is the mechanism for controlling where this page sits in the admin
	 * menu: the value is passed straight through as WordPress's own `$position`
	 * argument to `add_menu_page()`/`add_submenu_page()`. The module registers
	 * on `admin_menu` at WordPress's default priority and exposes no
	 * hook-priority knob, because shifting *when* registration runs is a far
	 * blunter and less predictable way to reach the same goal than declaring
	 * the position outright, per page, here.
	 *
	 * @return int|null
	 */
	public function position(): ?int {
		return null;
	}

	/**
	 * The top-level menu icon (a dashicon class or image URL). Ignored for submenus.
	 *
	 * @return string
	 */
	public function icon(): string {
		return 'dashicons-admin-generic';
	}

	/**
	 * Enqueue CSS/JS for this page. Called only when the page is being displayed.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {}

	/**
	 * Handle a POST submission, once its nonce and capability have passed.
	 *
	 * Runs on `load-{$hook}`, before WordPress has emitted anything, so a redirect
	 * from here works -- which is what it is for. Falling through to `render()`
	 * instead leaves the browser's current request a POST, so a refresh resubmits.
	 *
	 * @return void
	 */
	public function handle_submit(): void {}

	/**
	 * Render one of this plugin's templates as this page's markup.
	 *
	 * The markup belongs in `resources/views/`, not in a PHP string. An admin page is
	 * mostly a form -- tables, fields, notices, a second form further down --
	 * and markup assembled by concatenation stops being reviewable long before
	 * it stops growing. `wp zt make page` writes the template alongside the
	 * class, so there is one to render from the start.
	 *
	 * ```
	 * public function render(): void {
	 *     $this->view(
	 *         'admin-pages/settings',
	 *         array(
	 *             'title'      => $this->title(),
	 *             'action'     => $this->get_page_url(),
	 *             'nonce'      => $this->get_nonce_action(),
	 *             'nonce_name' => $this->get_nonce_field_name(),
	 *             'items'      => $this->items,
	 *         )
	 *     );
	 * }
	 * ```
	 *
	 * The template gets what this call passes and nothing else -- it cannot
	 * reach the page for anything the call left out. So this call *is* the list
	 * of the template's inputs, and you can read it without opening the
	 * template.
	 *
	 * {@see \Zestry\WPToolkit\Modules\Views} puts one thing of its own in
	 * scope: `$this`, the module itself, so a subview is
	 * `$this->render( 'admin-pages/-fields', array( ... ) )`.
	 *
	 * @param string               $view A view name, relative to the views root.
	 * @param array<string, mixed> $data Variables for the template.
	 * @return void
	 * @throws \InvalidArgumentException When the views root or the view is missing.
	 */
	public function view( string $view, array $data = array() ): void {
		$this->views()->render( $view, $data );
	}

	/**
	 * Keep something for the page you are about to redirect to.
	 *
	 * `handle_submit()` redirects, because the browser's current request is still
	 * the POST and a refresh would resubmit it -- and the redirect throws away
	 * everything the handler knew. This is what survives it, without going in the
	 * URL where a bookmark would replay it:
	 *
	 * ```
	 * public function handle_submit(): void {
	 *     $this->with( Options::class )->set( 'threshold', $this->threshold );
	 *     $this->set_flash( __( 'Settings saved.', 'acme-plugin' ) );
	 *
	 *     wp_safe_redirect( $this->get_page_url() );
	 *     exit;
	 * }
	 *
	 * public function render(): void {
	 *     $this->view( 'admin-pages/settings', array( 'notice' => $this->get_flash( '' ) ) );
	 * }
	 * ```
	 *
	 * An array or object comes back as itself, so one carries a notice and a
	 * count together. Anything else comes back as text: `5` as `'5'`, `true` as
	 * `'1'`, and `null` or `false` as `''`. Encrypted on the way out by
	 * {@see \Zestry\WPToolkit\Modules\Cookie}, so nothing of it is readable in
	 * the browser.
	 *
	 * @param mixed $value What the next request should be told.
	 * @return bool Whether it was stored; false once output has begun.
	 */
	final public function set_flash( mixed $value ): bool {
		return $this->cookies()->set_flash( $value );
	}

	/**
	 * Take what the request before this one left, which reads only once.
	 *
	 * A refresh shows no notice for a save that already happened -- the thing
	 * `?updated=1` in the URL gets wrong. The value is gone from the next
	 * request on; within this one it can be read again.
	 *
	 * Safe to call from {@see render()}, which is where a page wants it: the
	 * module took the value on `load-{$hook}`, while a cookie could still be sent
	 * to clear it.
	 *
	 * @param mixed $fallback Returned when nothing was flashed.
	 * @return mixed
	 */
	final public function get_flash( mixed $fallback = null ): mixed {
		return $this->admin_pages()->get_flash( $fallback );
	}

	/**
	 * The nonce action string scoping this page's forms.
	 *
	 * @return string
	 */
	final public function get_nonce_action(): string {
		return $this->get_page_slug() . '-action';
	}

	/**
	 * The name of the field this page's nonce travels in.
	 *
	 * Not WordPress's `_wpnonce`: a list table on the page posts its own nonce
	 * under that name, and the two would refuse each other. A form you write
	 * yourself passes it as `wp_nonce_field()`'s second argument.
	 *
	 * @return string `{slug}_page_nonce`.
	 */
	final public function get_nonce_field_name(): string {
		return $this->admin_pages()->get_nonce_field_name();
	}

	/**
	 * Output a hidden nonce field for this page's forms.
	 *
	 * @return void
	 */
	final public function nonce_field(): void {
		\wp_nonce_field( $this->get_nonce_action(), $this->get_nonce_field_name() );
	}

	/**
	 * Full, plugin-prefixed slug for a page identified by its short name.
	 *
	 * Delegates to the AdminPages module so a page never writes the plugin prefix.
	 * Pass no argument for this page's own (already-prefixed) slug, which the
	 * module resolves from its registry by deriving it from the page's path
	 * within the pages directory -- `dashboard/settings.php` becomes
	 * `{plugin}-dashboard-settings` and `dashboard/index.php` becomes
	 * `{plugin}-dashboard`. The page itself stores no slug state.
	 *
	 * This is the single spelling for a page's own identity, matching
	 * `PostType::get_post_type()` and `Taxonomy::get_taxonomy()` for the same
	 * concept.
	 *
	 * @param string|null $page A page's own short slug (e.g. `settings`), or null for this page.
	 * @return string The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier.
	 */
	final public function get_page_slug( ?string $page = null ): string {
		return null === $page
			? $this->admin_pages()->get_slug_of( $this )
			: $this->admin_pages()->get_page_slug( $page );
	}

	/**
	 * Admin URL for a page identified by its short name.
	 *
	 * Delegates to the AdminPages module. Pass no page for this page's own URL.
	 *
	 * @param string|null         $page A page's own short slug, or null for this page.
	 * @param array<string,mixed> $args Optional query arguments.
	 * @return string The page URL.
	 */
	final public function get_page_url( ?string $page = null, array $args = array() ): string {
		return $this->admin_pages()->get_page_url_for( $this->get_page_slug( $page ), $args );
	}

	/**
	 * The AdminPages module that manages this page.
	 *
	 * @return AdminPages
	 */
	final protected function admin_pages(): AdminPages {
		return $this->with( AdminPages::class );
	}

	/**
	 * The `views` module this page renders through.
	 *
	 * An accessor rather than a public property, matching {@see admin_pages()}:
	 * a property would put it on every page's own surface, which is not where it
	 * belongs when {@see view()} is the thing to call.
	 *
	 * @return Views
	 */
	final protected function views(): Views {
		return $this->with( Views::class );
	}

	/**
	 * The `cookie` module this page's flash values travel in.
	 *
	 * @return Cookie
	 */
	final protected function cookies(): Cookie {
		return $this->with( Cookie::class );
	}

	/**
	 * A BEM modifier class scoping a rule to one page: the class the module adds
	 * to `<body>` on that page.
	 *
	 * @param string|null $page A page's own short slug (e.g. `settings`), or null for this page.
	 * @return string The `{base}--{plugin-slug}_{page-slug}` class name.
	 */
	final protected function get_page_css_classname( ?string $page = null ): string {
		return $this->admin_pages()->get_page_css_classname( $this->get_page_slug( $page ) );
	}

	/**
	 * The BEM block class shared by every page of this plugin.
	 *
	 * @return string The `{plugin-slug}-admin-page` class name.
	 */
	final protected function get_base_css_classname(): string {
		return $this->admin_pages()->get_base_css_classname();
	}
}
