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
 * A page describes itself (title, capability, placement) and renders its markup.
 * A page file returns an AdminPage subclass instance. The AdminPages module
 * assigns the plugin to it, so `with()` reaches every module.
 *
 * The module registers the page in the admin menu and calls render() when the
 * page is viewed. The slug comes from the page's path in the pages directory.
 * It joins the plugin slug and the file name with `_`:
 *
 * - `resources/admin-pages/settings.php` becomes `{plugin-slug}_settings`.
 * - `resources/admin-pages/reports/index.php` becomes `{plugin-slug}_reports`.
 * - The root `resources/admin-pages/index.php` becomes the bare
 *   `{plugin-slug}`.
 *
 * The module checks authorization before render(). The current user needs the
 * capability() the page returns, and a POST needs a valid nonce.
 *
 * **A page reads `$_POST` and `$_FILES` itself.** A route, an ability and an
 * AJAX action declare what they accept with `#[Property]`. A page does not:
 *
 * - A page is reached by two requests, the GET that draws the form and the POST
 *   that submits it.
 * - One declaration cannot describe both.
 * - A field required on the POST is absent on the GET.
 *
 * With the `validation` module, you can check a submission against a class of
 * your own, here called `Form`:
 * `$this->with( Validation::class )->parse( Form::class, wp_unslash( $_POST ) )`.
 *
 * Return a ParentMenu case from `parent()` to nest a page under a core
 * WordPress menu, such as `ParentMenu::Settings`. Reach any declared module
 * with `$this->with( Path::class )`.
 *
 * A page also has {@see views()}, {@see cookies()} and {@see admin_pages()}, which
 * return the `Views`, `Cookie` and `AdminPages` modules. `wp zt make page <name>`
 * generates a starting point.
 *
 * For a React or custom UI that fills the screen, extend {@see ModernAdminPage}.
 * It is this class plus a CSS reset of wp-admin's default layout.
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
	 * The label of this page's own first entry in its submenu.
	 *
	 * Defaults to the menu label. WordPress lists a top-level page again as the
	 * first item of its own submenu, under the menu's label. A menu called
	 * "Acme" opens onto an "Acme" item above "Settings".
	 *
	 * Return what that item should say instead:
	 *
	 * ```php
	 * public function submenu_title(): string {
	 *     return __( 'Dashboard', 'acme' );
	 * }
	 * ```
	 *
	 * Only a top-level page reads this label. It shows only when other pages are
	 * nested under this one.
	 *
	 * @return string
	 */
	public function submenu_title(): string {
		return $this->menu_title();
	}

	/**
	 * Where the page is placed in the admin menu.
	 *
	 * Return one of these:
	 *
	 * - A ParentMenu case, to nest the page under a core WordPress menu.
	 * - A fully-qualified page slug, or an existing WordPress menu slug such as
	 *   `edit.php`, to nest the page under that. Build a sibling's slug with
	 *   `$this->get_page_slug( 'dashboard' )`.
	 * - Null, to use the folder-based placement. A nested file nests under the
	 *   page of its top-level folder. A file at the root becomes a top-level
	 *   menu.
	 *
	 * Admin menus are two levels deep, so `dashboard/adv/tuning.php` lands
	 * under `dashboard`.
	 *
	 * A page nested by its folder needs the folder's own page: an `index.php`
	 * inside the folder, or `<folder>.php` beside it.
	 *
	 * - Without one, discovery throws, unless the page returns a `parent()` of
	 *   its own.
	 * - A non-null return here always overrides the folder-based placement.
	 *
	 * @return ParentMenu|string|null
	 */
	public function parent(): ParentMenu|string|null {
		return null;
	}

	/**
	 * Whether this page is reachable by URL but absent from every menu.
	 *
	 * Return true and the page registers like any other. {@see get_page_url()}
	 * builds its address, {@see capability()} is enforced and `handle_submit()`
	 * runs. Only the menu listing is missing.
	 *
	 * A confirmation step, a per-item editor reached from a row action, and the
	 * far side of a redirect are examples.
	 *
	 * ```
	 * public function is_hidden(): bool {
	 *     return true;
	 * }
	 * ```
	 *
	 * {@see parent()} and {@see position()} have no effect, and no other page
	 * may nest under this one.
	 *
	 * @rationale
	 * WordPress registers such a page with `add_submenu_page()` and an empty
	 * parent. The hook lands in `$_registered_pages`, which `admin.php` checks
	 * before it serves `?page=`. The menu entry goes into `$submenu['']`, which
	 * no top-level menu claims.
	 *
	 * The parent is `''` and not `null`. `plugin_basename()` converts one into
	 * the other with `str_replace()` calls, and a null argument is deprecated
	 * on PHP 8.1.
	 *
	 * A `ParentMenu` case does not fit, because that enum names a core menu
	 * file and a hidden page has none. A value of `parent()` does not fit
	 * either, because `parent()` already uses null for folder placement.
	 *
	 * @return bool
	 */
	public function is_hidden(): bool {
		return false;
	}

	/**
	 * Which admin menu the page appears in.
	 *
	 * The default is the ordinary per-site admin. Return `AdminMenu::Network`
	 * for a page of the network administrator on a multisite install. A setting
	 * that applies to every site is an example:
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
	 * Pick a matching capability. `manage_options` belongs to a site
	 * administrator, and every site has one. A network page does nothing on a
	 * single-site install.
	 *
	 * The {@see parent()} of a network page is limited to the sections the
	 * network menu has.
	 *
	 * @return AdminMenu
	 */
	public function menu(): AdminMenu {
		return AdminMenu::Site;
	}

	/**
	 * The menu position, or null for the default ordering.
	 *
	 * The module passes this value unchanged as the `$position` argument of
	 * `add_menu_page()` and `add_submenu_page()`. It registers on `admin_menu`
	 * at WordPress's default priority and offers no hook priority setting.
	 *
	 * @rationale
	 * Shifting when registration runs is a less predictable way to place a page
	 * than declaring the position per page.
	 *
	 * @return int|null
	 */
	public function position(): ?int {
		return null;
	}

	/**
	 * The top-level menu icon (a dashicon class or image URL). Ignored for
	 * submenus.
	 *
	 * @return string
	 */
	public function icon(): string {
		return 'dashicons-admin-generic';
	}

	/**
	 * Enqueue CSS/JS for this page. Called only when the page is being
	 * displayed.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {}

	/**
	 * Handle a POST submission, once its nonce and capability have passed.
	 *
	 * Runs on `load-{$hook}`, before WordPress outputs anything, so a redirect
	 * works here. Redirect after saving.
	 *
	 * If the handler falls through to `render()`, the current request is still
	 * the POST. A refresh then submits the form again.
	 *
	 * @return void
	 */
	public function handle_submit(): void {}

	/**
	 * Render one of this plugin's templates as this page's markup.
	 *
	 * Put the markup in `resources/views/`, not in a PHP string. Markup built
	 * by concatenation becomes hard to review long before it stops growing.
	 * `wp zt make page` writes the template next to the class.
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
	 * The template gets what this call passes and nothing else, so the call is
	 * the list of the template's inputs. {@see \Zestry\WPToolkit\Modules\Views}
	 * adds one variable: `$this`, the module itself. A subview is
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
	 * Keep a value for the page you are about to redirect to.
	 *
	 * `handle_submit()` redirects, because a refresh of the POST would submit
	 * it again, and the redirect discards what the handler knew. A flash value
	 * survives it without going in the URL, where a bookmark would replay it:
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
	 * An array or object comes back as itself. Anything else comes back as
	 * text: `5` as `'5'`, `true` as `'1'`, and `null` or `false` as `''`.
	 * {@see \Zestry\WPToolkit\Modules\Cookie} encrypts the value, so the
	 * browser cannot read it.
	 *
	 * @param mixed $value What the next request should be told.
	 * @return bool Whether it was stored; false once output has begun.
	 */
	final public function set_flash( mixed $value ): bool {
		return $this->cookies()->set_flash( $value );
	}

	/**
	 * Return the value the previous request flashed.
	 *
	 * The value is gone from the next request on, and can be read again within
	 * this one. A refresh shows no notice for a save that already happened.
	 * `?updated=1` in the URL cannot do that.
	 *
	 * Call it from {@see render()}. The module took the value on
	 * `load-{$hook}`, while a cookie could still be sent to clear it.
	 *
	 * @param mixed $fallback Returned when nothing was flashed.
	 * @return mixed
	 */
	final public function get_flash( mixed $fallback = null ): mixed {
		return $this->admin_pages()->get_flash( $fallback );
	}

	/**
	 * The nonce action string for this page's forms.
	 *
	 * @return string
	 */
	final public function get_nonce_action(): string {
		return $this->get_page_slug() . '-action';
	}

	/**
	 * The name of the field this page's nonce travels in.
	 *
	 * This is not WordPress's `_wpnonce`. A list table on the page posts its
	 * own nonce under that name. The two nonces would refuse each other.
	 *
	 * In a form you write yourself, pass the name as the second argument of
	 * `wp_nonce_field()`.
	 *
	 * @return string `{plugin-slug}_page_nonce`, the same for every page of the plugin.
	 */
	final public function get_nonce_field_name(): string {
		return $this->admin_pages()->get_nonce_field_name();
	}

	/**
	 * What a form on another screen needs to post to this page.
	 *
	 * `action` is the page's URL; `nonce_name` and `nonce_value` are the hidden
	 * nonce field, for the current user. The AdminPages page has an example.
	 *
	 * @return array{action: string, nonce_name: string, nonce_value: string}
	 */
	final public function get_form_target(): array {
		return array(
			'action'      => $this->get_page_url(),
			'nonce_name'  => $this->get_nonce_field_name(),
			'nonce_value' => \wp_create_nonce( $this->get_nonce_action() ),
		);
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
	 * The slug, with the plugin prefix, of a page identified by its short name.
	 *
	 * The AdminPages module adds the prefix, so a page never writes it. Pass no
	 * argument for this page's own slug. It comes from the page's path in the
	 * pages directory: `dashboard/settings.php` becomes
	 * `{plugin-slug}_dashboard-settings` and `dashboard/index.php` becomes
	 * `{plugin-slug}_dashboard`.
	 *
	 * @param string|null $page A page's own short slug (e.g. `settings`), or
	 *      null for this page.
	 * @return string The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier.
	 */
	final public function get_page_slug( ?string $page = null ): string {
		return null === $page
			? $this->admin_pages()->get_slug_of( $this )
			: $this->admin_pages()->get_page_slug( $page );
	}

	/**
	 * The admin URL of a page identified by its short name.
	 *
	 * Pass no page for this page's own URL.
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
	 * This is an accessor and not a public property, like {@see admin_pages()}.
	 * A public property would be part of every page's own interface, and
	 * {@see view()} is the method to call.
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
	 * The BEM modifier class that scopes a rule to one page.
	 *
	 * The module adds this class to `<body>` on that page.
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
