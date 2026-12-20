<?php

/**
 * Admin Pages API: AdminPages module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\AdminPages;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Modules\AdminPages\Contracts\RendersCriticalStyles;
use Zestry\WPToolkit\Modules\Cookie;

/**
 * Discovers plugin admin pages and registers them in the WordPress admin menu.
 *
 * The pages directory holds PHP files named after the page, such as
 * `resources/admin-pages/settings.php`. Each file returns an AdminPage
 * instance. On an admin request the module wires each page and registers it
 * with the WordPress menu function that fits:
 *
 * - top-level,
 * - a core submenu, when the page's `parent()` returns a ParentMenu case, or
 * - a custom parent, when `parent()` returns a page slug or a menu slug.
 *
 * When the page is viewed, the module checks the page capability and then calls
 * the page's render(). `handle_submit()` runs before any output, so a page can
 * still redirect after saving.
 *
 * @example A minimal page file
 * You mostly write the page files this module discovers, not this class. A page
 * such as `resources/admin-pages/settings.php` only has to return an AdminPage
 * subclass instance. The module then:
 *
 * - assigns the plugin, so `with()` reaches every module,
 * - derives the slug from the file path (`settings.php` becomes
 *   `acme-plugin_settings`), and
 * - wires up the menu entry.
 *
 * ```
 * <?php
 * use Acme\Plugin\Core\Modules\AdminPages\AdminPage;
 *
 * return new class() extends AdminPage {
 *     public function title(): string {
 *         return __( 'Settings', 'acme-plugin' );
 *     }
 *     public function capability(): string {
 *         return 'manage_options';
 *     }
 *     public function render(): void {
 *         $this->view(
 *             'admin-pages/settings',
 *             array(
 *                 'title'      => $this->title(),
 *                 'action'     => $this->get_page_url(),            // the form's target
 *                 'nonce'      => $this->get_nonce_action(),        // the nonce's action
 *                 'nonce_name' => $this->get_nonce_field_name(),    // the nonce field's name
 *                 'notice'     => $this->get_flash( '' ),           // a message saved by the last request
 *             )
 *         );
 *     }
 * };
 * ```
 *
 * @example Where the markup goes
 * Put a page's markup in a template. `wp zt make page` writes one next to the
 * class. {@see AdminPage::view()} renders it through the
 * {@see \Zestry\WPToolkit\Modules\Views} module.
 *
 * Only the keys you pass in the `render()` call are available in the template.
 *
 * ```
 * <?php // resources/views/admin-pages/settings.php
 * ?>
 * <div class="wrap">
 *     <h1><?php echo esc_html( $title ); ?></h1>
 *     <?php if ( '' !== $notice ) : ?>
 *         <div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
 *     <?php endif; ?>
 *     <form method="post" action="<?php echo esc_url( $action ); ?>">
 *         <?php wp_nonce_field( $nonce, $nonce_name ); ?>
 *         <?php $this->render( 'admin-pages/-fields' ); // views/admin-pages/-fields.php ?>
 *         <?php submit_button(); ?>
 *     </form>
 * </div>
 * ```
 *
 * To use a new name in the template, add a key to the `render()` call above.
 * Inside a template, `$this->render()` renders another template.
 *
 * @example A form on another screen that posts to your page
 * The form's POST runs the page's `handle_submit()`, after the module checks the
 * nonce and the capability. `get_form_target()` gives the form what it needs:
 *
 * ```
 * $report = $this->with( AdminPages::class )->get_page( 'report' );
 *
 * if ( null !== $report && current_user_can( $report->capability() ) ) {
 *     $target = $report->get_form_target();
 *
 *     printf(
 *         '<form method="post" action="%s"><input type="hidden" name="%s" value="%s"><button>%s</button></form>',
 *         esc_url( $target['action'] ),
 *         esc_attr( $target['nonce_name'] ),
 *         esc_attr( $target['nonce_value'] ),
 *         esc_html__( 'New report', 'acme-plugin' )
 *     );
 * }
 * ```
 *
 * Print the form on `admin_notices` or later: before `admin_menu`, `get_page()`
 * returns null.
 */
class AdminPages extends Module implements Bootable {

	/**
	 * The plugin-relative directory of page files.
	 */
	const PAGES_ROOT = 'resources/admin-pages';

	/**
	 * Discovered pages, indexed by full plugin page slug.
	 *
	 * @var array<string, AdminPage>
	 */
	private array $pages = array();

	/**
	 * Whether the pages folders have been read into {@see $pages}.
	 *
	 * @var bool
	 */
	private bool $is_discovered = false;

	/**
	 * Pages successfully added to the menu, indexed by full plugin page slug.
	 *
	 * @var array<string, AdminPage>
	 */
	private array $registered = array();

	/**
	 * Folder-derived parent slug per page, indexed by full plugin page slug.
	 *
	 * A value is the full plugin slug of the containing folder's page, or null
	 * for a top-level page. Used only when a page does not declare its own
	 * parent().
	 *
	 * @var array<string, string|null>
	 */
	private array $folder_parent = array();

	/**
	 * Pages added as a top-level menu, indexed by full plugin page slug.
	 *
	 * The ones whose `submenu_title()` can apply: only a top-level page heads a
	 * submenu of its own.
	 *
	 * @var array<string, AdminPage>
	 */
	private array $top_level = array();

	/**
	 * What the request before this one flashed, read before any output.
	 *
	 * @var mixed
	 */
	private mixed $flash = null;

	/**
	 * Whether {@see consume_flash()} found one.
	 *
	 * Kept apart from the value. A page that flashed an empty string differs
	 * from a page that flashed nothing. `null` comes back as an empty string.
	 *
	 * @var bool
	 */
	private bool $has_flash = false;

	/**
	 * Whether {@see consume_flash()} has run for this request.
	 *
	 * @var bool
	 */
	private bool $flash_consumed = false;

	/**
	 * Build the full slug of a page, with the plugin prefix.
	 *
	 * The name in the URL is the name you gave the file, joined to the plugin
	 * slug. An empty name (the root index page) gives the bare plugin slug.
	 *
	 * Inside a page, `$this->get_page_url()` is shorter. Use these methods from
	 * another module.
	 *
	 * Discovery throws a `DiscoveryException` for a slug that a URL could not
	 * carry, and this method does not repair it.
	 *
	 * @param string $name The page's own name.
	 * @return string The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier.
	 */
	public function get_page_slug( string $name ): string {
		return '' === $name
			? $this->get_plugin()->get_slug()
			: $this->get_plugin()->get_namespaced_name( $name );
	}

	/**
	 * Build the admin URL for a page identified by its short slug.
	 *
	 * @param string              $name The page's own name.
	 * @param array<string,mixed> $args Optional query arguments.
	 * @return string The page URL.
	 */
	public function get_page_url( string $name, array $args = array() ): string {
		return $this->get_page_url_for( $this->get_page_slug( $name ), $args );
	}

	/**
	 * Build the admin URL for a page identified by its full, plugin-prefixed
	 * slug.
	 *
	 * @param string              $full_slug The full `{plugin-slug}_{page-slug}` slug.
	 * @param array<string,mixed> $args      Optional query arguments.
	 * @return string The page URL.
	 */
	public function get_page_url_for( string $full_slug, array $args = array() ): string {
		// This mirrors WordPress's own menu_page_url(), which cannot be used
		// directly: it always builds a site-admin URL, so a network page would be
		// linked to an address where it is not registered.
		$page = $this->pages[ $full_slug ] ?? null;
		$menu = null !== $page ? $page->menu() : AdminMenu::get_current();

		$parents = $GLOBALS['_parent_pages'] ?? array();
		$parent  = $parents[ $full_slug ] ?? null;

		// A page is reached through its parent's admin file. If the parent is one of
		// our own pages, admin.php serves it. An unregistered slug uses admin.php too,
		// and so does the empty parent a hidden page records, because
		// `/wp-admin/?page=x` reaches index.php, which dispatches nothing.
		$file = \is_string( $parent ) && '' !== $parent && ! isset( $parents[ $parent ] ) ? $parent : 'admin.php';

		return \add_query_arg( $args, $menu->get_url( \add_query_arg( 'page', $full_slug, $file ) ) );
	}

	/**
	 * All discovered pages, indexed by full plugin page slug.
	 *
	 * @return array<string, AdminPage>
	 */
	public function get_pages(): array {
		return $this->pages;
	}

	/**
	 * One of this plugin's pages, by the name of its file.
	 *
	 * `settings` for `settings.php`, `dashboard-settings` for
	 * `dashboard/settings.php`, `''` for the root `index.php`.
	 *
	 * Pages are discovered on `admin_menu`, on admin requests only. Before that,
	 * and on other requests, it returns null.
	 *
	 * @param string $name The page's own name.
	 * @return AdminPage|null The page, or null when no page of that name was discovered.
	 */
	public function get_page( string $name ): ?AdminPage {
		return $this->pages[ $this->get_page_slug( $name ) ] ?? null;
	}

	/**
	 * The full plugin slug of a given page.
	 *
	 * A page that is not discovered, such as one built in a test, uses its
	 * file's own name.
	 *
	 * @param AdminPage $page The page to identify.
	 * @return string The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier.
	 */
	public function get_slug_of( AdminPage $page ): string {
		$full = \array_search( $page, $this->pages, true );

		if ( false !== $full ) {
			return (string) $full;
		}

		// Not discovered: derive from the file's own name (no folder context).
		$file = ( new \ReflectionClass( $page ) )->getFileName();

		return $this->get_page_slug( \pathinfo( (string) $file, PATHINFO_FILENAME ) );
	}

	/**
	 * The name of the field every page's nonce travels in.
	 *
	 * This is not WordPress's `_wpnonce`, because a `WP_List_Table` on the page
	 * posts its own nonce under that name.
	 *
	 * @return string `{plugin-slug}_page_nonce`.
	 */
	public function get_nonce_field_name(): string {
		return $this->get_plugin()->get_namespaced_name( 'page_nonce' );
	}

	/**
	 * Discover page files, wire them, and add them to the admin menu.
	 *
	 * @return void
	 * @throws DiscoveryException When a file returns the wrong value.
	 *
	 * @internal
	 */
	public function register_pages(): void {
		// The pages are read once per request. A page listed earlier, such as by
		// get_discovered_pages(), is then the instance its menu entry renders.
		if ( ! $this->is_discovered ) {
			$this->discover_pages();
		}

		// register_pages() is a hook callback and can be called again. Starting the
		// menu state over stops add_menu_page() running twice for one page.
		$this->registered = array();
		$this->top_level  = array();

		// Every page is discovered, so render() and get_slug_of() can find any of
		// them. Only the pages of the menu being built are added to it.
		$current = AdminMenu::get_current();

		$this->add_to_menu(
			\array_filter(
				$this->pages,
				static function ( AdminPage $page ) use ( $current ): bool {
					return $current === $page->menu();
				}
			)
		);
	}

	/**
	 * Every enabled page, keyed by its full slug, without touching the menu.
	 *
	 * The pages folder of every layer is read the first time a request needs
	 * it. On an admin screen that is when the menu is built. Anywhere else,
	 * such as WP-CLI, it is the first call to this method.
	 *
	 * @return array<string, AdminPage>
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function get_discovered_pages(): array {
		if ( ! $this->is_discovered ) {
			$this->discover_pages();
		}

		return $this->pages;
	}

	/**
	 * Check a page's POST and pass it to the page's own `handle_submit()`.
	 *
	 * {@see bind_before_output()} binds this to `load-{$hook}`, so it runs
	 * before WordPress has output a byte. That lets a page redirect after
	 * saving.
	 *
	 * This method checks the capability as well as {@see render()}. It is the
	 * earlier entry point, so a POST reaching it has not passed the check in
	 * render() yet.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function handle_submit(): void {
		if ( array() === $_POST ) {
			return;
		}

		$page = $this->get_current_page();

		if ( null === $page ) {
			return;
		}

		if ( ! \current_user_can( $page->capability() ) ) {
			\wp_die( \esc_html__( 'You are not allowed to access this page.', 'zestry-toolkit' ), '', array( 'response' => 403 ) );
		}

		$field = $this->get_nonce_field_name();
		$nonce = isset( $_REQUEST[ $field ] ) ? \sanitize_text_field( \wp_unslash( $_REQUEST[ $field ] ) ) : '';

		if ( ! \wp_verify_nonce( $nonce, $page->get_nonce_action() ) ) {
			\wp_nonce_ays( $page->get_nonce_action() );
		}

		$page->handle_submit();
	}

	/**
	 * Read the flashed value from the cookie while a header can still be sent.
	 *
	 * Reading a flash deletes it, and deleting a cookie sends a header. The
	 * read must happen before output, but a page calls its own `get_flash()`
	 * from `render()`, after output starts.
	 *
	 * {@see bind_before_output()} binds this method to `load-{$hook}`, and it
	 * does the reading. {@see get_flash()} returns the value every time the
	 * page asks.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function consume_flash(): void {
		if ( $this->flash_consumed ) {
			return;
		}

		$this->flash_consumed = true;

		// A sentinel rather than null, so an empty flash is not mistaken for
		// nothing flashed.
		$absent = new \stdClass();
		$value  = $this->with( Cookie::class )->get_flash( $absent );

		$this->has_flash = $value !== $absent;
		$this->flash     = $this->has_flash ? $value : null;
	}

	/**
	 * What the request before this one flashed.
	 *
	 * @param mixed $fallback Returned when nothing was flashed.
	 * @return mixed
	 */
	public function get_flash( mixed $fallback = null ): mixed {
		// Nothing bound `load-{$hook}` for this request. The page was reached
		// outside the admin dispatch, or in a test, and headers are open anyway.
		if ( ! $this->flash_consumed ) {
			$this->consume_flash();
		}

		return $this->has_flash ? $this->flash : $fallback;
	}

	/**
	 * Check the capability of the current admin page, then render it.
	 *
	 * {@see handle_submit()} already handled a POST on `load-{$hook}`, before
	 * any output.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function render(): void {
		$page = $this->get_current_page();

		if ( null === $page ) {
			\wp_die( \esc_html__( 'Invalid page.', 'zestry-toolkit' ), '', array( 'response' => 404 ) );
		}

		if ( ! \current_user_can( $page->capability() ) ) {
			\wp_die( \esc_html__( 'You are not allowed to access this page.', 'zestry-toolkit' ), '', array( 'response' => 403 ) );
		}

		$page_content_class = \implode(
			' ',
			array(
				$this->get_page_css_classname( $page ) . '-content',
				$this->get_base_css_classname() . '-content',
			)
		);

		/*
		 * The page prints straight into the wrapper, with no buffering. Its markup
		 * is the page itself, forms included, which no escaping function would leave
		 * intact. The page escapes what it prints.
		 */
		\printf( '<div class="%s">', \esc_attr( $page_content_class ) );

		$page->render();

		echo '</div>';
	}

	/**
	 * The BEM block class shared by every page of this plugin.
	 *
	 * @return string The `{plugin-slug}-admin-page` class name.
	 */
	final public function get_base_css_classname(): string {
		return \sanitize_key( $this->get_plugin()->get_slug() ) . '-admin-page';
	}

	/**
	 * A BEM modifier class scoping a rule to one page.
	 *
	 * An AdminPage instance is identified by its full slug. A plain string is
	 * used as given. It is sanitized and not plugin-prefixed.
	 *
	 * A caller may pass any identifier, even one that is not a registered page
	 * of this plugin.
	 *
	 * @param AdminPage|string $slug A page instance, or a slug to use verbatim.
	 * @return string The `{base}--{slug}` class name.
	 */
	final public function get_page_css_classname( AdminPage|string $slug ): string {
		if ( $slug instanceof AdminPage ) {
			$slug = $this->get_slug_of( $slug );
		} else {
			$slug = \sanitize_key( $slug );
		}

		$base = $this->get_base_css_classname();
		return $base . '--' . \sanitize_key( $slug );
	}

	/**
	 * Hook the menu registration and the page-scoped admin behaviors.
	 *
	 * Discovery and registration wait for `admin_menu`, and run on admin
	 * requests only, because WordPress builds the menu then.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( ! \is_admin() ) {
			return;
		}

		// One hook per menu, and only one of them fires on a request. WordPress
		// builds the network menu from network_admin_menu instead of admin_menu.
		foreach ( AdminMenu::cases() as $menu ) {
			\add_action( $menu->get_menu_hook(), array( $this, 'register_pages' ) );

			// Last, so anything else that nests under a page has been added already,
			// such as a post type's `show_in_menu` or another plugin.
			\add_action( $menu->get_menu_hook(), array( $this, 'label_first_submenu_items' ), PHP_INT_MAX );
		}

		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_page_assets' ) );
		\add_filter( 'admin_body_class', array( $this, 'filter_admin_body_class' ) );
	}

	/**
	 * Give each top-level page's own submenu entry its `submenu_title()`.
	 *
	 * WordPress adds that entry when something is first nested under the page.
	 * It copies the menu label into it. This method relabels the entry where it
	 * is.
	 *
	 * Registering it ahead of time would put a one-item submenu on a page with
	 * nothing nested under it.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function label_first_submenu_items(): void {
		foreach ( $this->top_level as $slug => $page ) {
			$label = $page->submenu_title();

			if ( $label === $page->menu_title() || empty( $GLOBALS['submenu'][ $slug ] ) ) {
				continue;
			}

			foreach ( $GLOBALS['submenu'][ $slug ] as $index => $item ) {
				if ( $slug === ( $item[2] ?? null ) ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- relabelling the entry WordPress added for this page, which no API reaches.
					$GLOBALS['submenu'][ $slug ][ $index ][0] = $label;
					break;
				}
			}
		}
	}

	/**
	 * Enqueue the assets of whichever page is being displayed.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function enqueue_page_assets(): void {
		$page = $this->get_current_page();

		if ( null === $page ) {
			return;
		}

		// These run before the page's own assets and apart from them. A page whose
		// styles must arrive before first paint implements the contract, so it needs
		// no `parent::` call inside an enqueue_assets() it overrides.
		if ( $page instanceof RendersCriticalStyles ) {
			$page->enqueue_critical_styles();
		}

		$page->enqueue_assets();
	}

	/**
	 * Add this plugin's own classes to the admin body on one of its pages.
	 *
	 * @param string $classes The classes WordPress has so far.
	 * @return string
	 *
	 * @internal
	 */
	public function filter_admin_body_class( string $classes ): string {
		$page = $this->get_current_page();

		if ( null === $page ) {
			return $classes;
		}

		return \implode(
			' ',
			array(
				$classes,
				$this->get_base_css_classname(),
				$this->get_page_css_classname( $page ),
			)
		);
	}

	/**
	 * Read every layer's pages folder into the page list, from scratch.
	 *
	 * @return void
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	private function discover_pages(): void {
		$this->pages         = array();
		$this->folder_parent = array();

		// Every layer's pages in one list, so a layer's page nests and sorts among the plugin's own.
		// A folder no layer has gives none, which is not an error.
		$files = $this->get_plugin()->get_layers()->find_files( self::PAGES_ROOT, array( 'php' ), 0 );
		$seen  = array();

		foreach ( $files as $file => $page_file ) {
			$file     = (string) $file;
			$instance = require $page_file;

			if ( ! $instance instanceof AdminPage ) {
				// An add-on's broken file is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $page_file ) ) {
					continue;
				}

				throw new DiscoveryException(
					\sprintf(
						'The file "%s" must return an instance of %s. Got: %s',
						\esc_html( $page_file ),
						AdminPage::class,
						\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
					)
				);
			}

			$this->get_plugin()->wire( $instance );

			// A page that is switched off is wired first, so is_enabled() can read a
			// module reached with `with()`. Nothing else about it is registered.
			if ( ! $instance->is_enabled() ) {
				continue;
			}

			// Derive the slug from the file's path within the pages directory (see
			// get_slug_from_path()), then add the plugin prefix. Neither half is
			// rewritten.
			$path = $file;
			$full = $this->get_page_slug( $this->get_slug_from_path( $path ) );

			// The slug goes into `?page=` and onto a hook name, so a character a URL
			// must encode would break the page without an error. The check uses
			// rawurlencode() and not sanitize_key(): a capital letter and a dot both
			// survive in a query argument, and refusing them would be stricter than
			// the destination.
			if ( \rawurlencode( $full ) !== $full ) {
				if ( $this->get_plugin()->get_layers()->give_way( $page_file ) ) {
					continue;
				}

				throw DiscoveryException::unsafe_page_slug( \esc_html( $file ), \esc_html( $full ) );
			}

			// The check is on the slug and not the path, because two paths can give
			// one slug. `dashboard.php` and `dashboard/index.php` both mean the
			// dashboard page, and only one of them can be it.
			if ( isset( $seen[ $full ] ) ) {
				// Outside debug, an add-on's page is left out rather than taking the site down.
				$keep = $this->get_plugin()->get_layers()->settle_name_clash( $seen[ $full ][1], $page_file, $full );

				if ( null === $keep ) {
					throw DiscoveryException::name_collision( 'admin pages', \esc_html( $full ), \esc_html( $seen[ $full ][0] ), \esc_html( $file ) );
				}

				if ( $keep !== $page_file ) {
					continue;
				}
			}

			$seen[ $full ]                = array( $file, $page_file );
			$this->pages[ $full ]         = $instance;
			$this->folder_parent[ $full ] = $this->get_folder_parent_from_path( $path );
		}

		$this->is_discovered = true;
	}

	/**
	 * Derive a page slug from its path within the pages directory.
	 *
	 * - `index.php` gives an empty slug, because the root landing page is the
	 *   bare plugin slug.
	 * - `dashboard.php` gives `dashboard`.
	 * - `dashboard/index.php` gives `dashboard`, because the landing page of a
	 *   folder takes the folder's name.
	 * - `dashboard/settings.php` gives `dashboard-settings`.
	 * - Deeper paths join their segments with `-`.
	 *
	 * @param string $relative_path The page file path relative to the pages root.
	 * @return string The local slug (empty for the root index page).
	 */
	private function get_slug_from_path( string $relative_path ): string {
		$segments = \explode( '/', (string) \preg_replace( '/\.php$/', '', $relative_path ) );

		// An index.php represents its folder, so drop the "index" leaf; at the root
		// this leaves an empty slug, so the landing page is the bare plugin slug.
		if ( 'index' === \end( $segments ) ) {
			\array_pop( $segments );
		}

		return \implode( '-', $segments );
	}

	/**
	 * Derive a page's folder-based parent from its path.
	 *
	 * A file in the root, or a folder's own index.php, has no folder parent
	 * (null). Any other nested file has the page of its top-level folder as
	 * parent. `dashboard/settings.php` and `dashboard/adv/tuning.php` both nest
	 * under `dashboard`, because WordPress admin menus are two levels deep.
	 *
	 * @param string $relative_path The page file path relative to the pages root.
	 * @return string|null The full plugin slug of the parent page, or null.
	 */
	private function get_folder_parent_from_path( string $relative_path ): ?string {
		$segments = \explode( '/', $relative_path );

		// Root file (no folder), or the folder's own index.php: top-level.
		if ( \count( $segments ) < 2 || 'index.php' === \end( $segments ) ) {
			return null;
		}

		return $this->get_page_slug( $segments[0] );
	}

	/**
	 * Add pages to the admin menu, deferring a page whose parent is not
	 * registered.
	 *
	 * @param array<string, AdminPage> $pages Pages to add.
	 * @return void
	 */
	private function add_to_menu( array $pages ): void {
		$deferred = array();

		foreach ( $pages as $slug => $page ) {
			if ( $page->is_hidden() ) {
				// The page sits in no menu, so there is no placement to resolve or wait for.
				$this->add_single( $slug, $page, null );
				$this->registered[ $slug ] = $page;
				continue;
			}

			// An explicit parent() wins; otherwise the folder structure decides.
			$placement = $page->parent() ?? $this->folder_parent[ $slug ] ?? null;

			// A folder with no page of its own leaves nothing to nest under. WordPress
			// would register this page as a submenu of a slug no menu has, so the page
			// is reachable by URL and listed nowhere. A parent() that names a slug of
			// another plugin is left alone, because it may be that plugin's menu.
			if ( null === $page->parent() && \is_string( $placement ) && ! isset( $this->pages[ $placement ] ) ) {
				// An add-on's page placed where it cannot be listed is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( (string) ( new \ReflectionObject( $page ) )->getFileName() ) ) {
					continue;
				}

				throw new DiscoveryException(
					\sprintf(
						'The page "%1$s" is nested by its folder under "%2$s", but no page has that slug. Add the folder\'s own page as index.php inside it, or return a parent() from "%1$s".',
						\esc_html( $slug ),
						\esc_html( $placement )
					)
				);
			}

			if ( \is_string( $placement ) && isset( $this->pages[ $placement ] ) ) {
				// A hidden parent is on no menu. WordPress would register this page as a
				// submenu of nothing, reachable by URL and listed nowhere, which is the
				// failure of the cross-menu case below.
				if ( $this->pages[ $placement ]->is_hidden() ) {
					// An add-on's page placed where it cannot be listed is left out, outside plugin debug mode.
					if ( $this->get_plugin()->get_layers()->give_way( (string) ( new \ReflectionObject( $page ) )->getFileName() ) ) {
						continue;
					}

					throw new DiscoveryException(
						\sprintf(
							'The page "%s" is nested under "%s", which is hidden and therefore on no menu for it to appear in.',
							\esc_html( $slug ),
							\esc_html( $placement )
						)
					);
				}

				// A parent in the other admin menu can never appear above this page.
				// WordPress would register the page under a menu file that is not
				// there, so the page is reachable by URL and listed nowhere.
				if ( $this->pages[ $placement ]->menu() !== $page->menu() ) {
					// An add-on's page placed where it cannot be listed is left out, outside plugin debug mode.
					if ( $this->get_plugin()->get_layers()->give_way( (string) ( new \ReflectionObject( $page ) )->getFileName() ) ) {
						continue;
					}

					throw new DiscoveryException(
						\sprintf(
							'The page "%s" is nested under "%s", which is in the %s admin menu instead of the %s one.',
							\esc_html( $slug ),
							\esc_html( $placement ),
							\esc_html( $this->pages[ $placement ]->menu()->value ),
							\esc_html( $page->menu()->value )
						)
					);
				}

				// The parent is a page of this plugin that is not on the menu yet. Defer
				// this page until a later pass has registered the parent.
				if ( ! isset( $this->registered[ $placement ] ) ) {
					$deferred[ $slug ] = $page;
					continue;
				}
			}

			$this->add_single( $slug, $page, $placement );
			$this->registered[ $slug ] = $page;
		}

		// Retry the deferred pages only if this pass registered a new page. Without
		// that condition an unresolvable parent would loop forever.
		if ( array() !== $deferred && \count( $deferred ) < \count( $pages ) ) {
			$this->add_to_menu( $deferred );
		}
	}

	/**
	 * Register one page with the WordPress menu function that fits.
	 *
	 * @rationale
	 * A hidden page has an empty parent and is registered in `$submenu['']`. No
	 * top-level menu claims that bucket, so nothing renders it. The placement
	 * worked out before this call is discarded, because there is no menu to
	 * describe.
	 *
	 * @param string                 $slug   The full plugin page slug.
	 * @param AdminPage              $page   The page instance.
	 * @param ParentMenu|string|null $placement The page's declared parent.
	 * @return void
	 */
	private function add_single( string $slug, AdminPage $page, ParentMenu|string|null $placement ): void {
		$render = array( $this, 'render' );

		if ( $page->is_hidden() ) {
			/*
			 * An empty parent registers a page that no menu lists. The hook lands in
			 * $_registered_pages, which admin.php checks before it serves `?page=`, and
			 * the menu entry goes into $submenu[''], which no top-level menu claims.
			 * The parent is '' and not null: plugin_basename() converts one into the
			 * other with str_replace(), and a null argument is deprecated on PHP 8.1.
			 */
			$hook = \add_submenu_page(
				'',
				$page->title(),
				$page->menu_title(),
				$page->capability(),
				$slug,
				$render
			);

			$this->bind_before_output( $hook, $page );

			return;
		}

		if ( null === $placement ) {
			$this->top_level[ $slug ] = $page;

			$hook = \add_menu_page(
				$page->title(),
				$page->menu_title(),
				$page->capability(),
				$slug,
				$render,
				$page->icon(),
				$page->position()
			);

			$this->bind_before_output( $hook, $page );

			return;
		}

		// A ParentMenu names a core section, whose admin file differs between the
		// two menus. A string is a custom parent slug, used as given: a page slug of
		// this plugin or an existing WordPress menu slug.
		$hook = \add_submenu_page(
			$placement instanceof ParentMenu ? $placement->get_parent_file( $page->menu() ) : $placement,
			$page->title(),
			$page->menu_title(),
			$page->capability(),
			$slug,
			$render,
			$page->position()
		);

		$this->bind_before_output( $hook, $page );
	}

	/**
	 * Bind what a page needs done before any output.
	 *
	 * WordPress calls a page's own callback from `wp-admin/admin.php` after it
	 * requires `admin-header.php`. By the time {@see render()} runs, the
	 * response body has begun, and a header can no longer be written.
	 *
	 * `admin.php` fires `load-{$hook}` immediately before it includes the
	 * header. That is the last moment for three things:
	 *
	 * - **The submit pass.** A `handle_submit()` that redirects reaches
	 *   `wp_safe_redirect()` with headers still open. After the header is
	 *   included, the redirect gives two PHP warnings and no `Location` header,
	 *   and `exit` truncates the page.
	 * - **The flash.** Reading it deletes a cookie, and a cookie is a header.
	 * - **The screen title of a hidden page,** which core cannot find for
	 *   itself.
	 *
	 * A page needs no knowledge of any of this. The hook suffix comes from the
	 * `add_*_page()` call that registered the page.
	 *
	 * @param string|false $hook_suffix Whatever `add_menu_page()`/`add_submenu_page()` returned.
	 * @param AdminPage    $page        The page it registered.
	 * @return void
	 */
	private function bind_before_output( string|false $hook_suffix, AdminPage $page ): void {
		// False when the current user lacks the capability. WordPress then
		// registered no page, so there is nothing to prepare.
		if ( ! \is_string( $hook_suffix ) || '' === $hook_suffix ) {
			return;
		}

		$hook = 'load-' . $hook_suffix;

		\add_action( $hook, array( $this, 'handle_submit' ) );
		\add_action( $hook, array( $this, 'consume_flash' ) );

		if ( ! $page->is_hidden() ) {
			return;
		}

		/*
		 * `get_admin_page_title()` searches $menu for a page with an empty parent, and
		 * a hidden page has one. The hidden page is in $submenu[''], which that branch
		 * never reads, so the global stays null. wp-admin/admin-header.php passes it to
		 * strip_tags().
		 */
		\add_action(
			$hook,
			static function () use ( $page ): void {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screen title, which nothing else sets for a page on no menu.
				$GLOBALS['title'] = $page->title();
			}
		);
	}

	/**
	 * The registered page for the current `?page=` request, or null.
	 *
	 * @return AdminPage|null
	 */
	private function get_current_page(): ?AdminPage {
		// Reading the page id to route the request is not form processing; POST is
		// nonce-verified in handle_submit() before any handler runs.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset( $_GET['page'] ) ? \sanitize_text_field( \wp_unslash( $_GET['page'] ) ) : '';

		return $this->registered[ $slug ] ?? null;
	}
}
