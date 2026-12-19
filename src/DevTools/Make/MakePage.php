<?php

/**
 * DevTools command: `wp zt make page`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\Formatter;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\DevTools\StubRenderer;

/**
 * `wp zt make page <name>`: generates an admin page and its template.
 */
final class MakePage extends MakeCommand {

	/**
	 * Whether a template is being written alongside the page class.
	 *
	 * @var bool
	 */
	private bool $write_view = true;

	/**
	 * The plugin-relative views root the template goes under.
	 *
	 * @var string
	 */
	private string $views_dir = 'resources/views';

	/**
	 * Generate a new admin page.
	 *
	 * The AdminPages module discovers it. On an admin request it walks your
	 * `resources/admin-pages/` directory at any depth and requires every file in
	 * it. Writing the file is the whole registration.
	 *
	 * The module registers the `AdminPage` each file returns through
	 * `add_menu_page()` or `add_submenu_page()`:
	 *
	 * - A file in a folder goes under the page of that folder.
	 * - WordPress menus are two levels deep, so deeper folders land under the
	 *   top-level page.
	 *
	 * The page's slug becomes `?page={plugin-slug}_{name}`. It can hold only
	 * letters, numbers, dashes and underscores. The command writes any other name as one that
	 * survives and says what it wrote.
	 *
	 * The command writes two files: the page class and the template it renders.
	 *
	 * Requires the `admin-pages` module (`wp zt add admin-pages`), which brings
	 * `views` with it. `views` renders the template.
	 *
	 * The page opens and draws as it stands. `handle_submit()` throws until you
	 * write it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'settings'. Becomes the filename (`{name}.php`)
	 * under `resources/admin-pages/`.
	 *
	 *
	 * [--no-view]
	 * : Skip the template, and generate a `render()` that echoes its own markup
	 * instead of rendering one. The page class is written either way.
	 *
	 * [--views-dir=<dir>]
	 * : Write the template under this plugin-relative directory instead of
	 * `resources/views`. Pass it when you have changed `VIEWS_ROOT` in your copy
	 * of the `views` module. `wp zt update` keeps that edit and reports the file
	 * as edited.
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--layer=<name>]
	 * : Write the page and its template into a layer's folder instead, such as
	 * `extras/resources/admin-pages/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate an admin page and the template it renders.
	 *     $ wp zt make page settings
	 *     Created resources/views/admin-pages/settings.php
	 *     Success: Created resources/admin-pages/settings.php
	 *
	 *     # Only the class, for a page that renders almost nothing.
	 *     $ wp zt make page ping --no-view
	 *     Success: Created resources/admin-pages/ping.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\AdminPages\AdminPage';
	}

	/**
	 * Write the template the generated page renders.
	 *
	 * `make block` writes its files from a stub directory. That does not work
	 * here. The class goes under `resources/admin-pages/`, the template under the
	 * views root, and a stub directory writes into one destination.
	 *
	 * The method skips the write, with no message, when the file exists. A
	 * regenerated page then keeps the markup someone wrote.
	 *
	 * @param string                                                          $name        The local name given on the command line.
	 * @param string                                                          $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string, text_domain?: string}    $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		if ( ! $this->write_view ) {
			return;
		}

		// The template goes beside the page, into its layer when it has one.
		$root     = \rtrim( $this->get_target_root( $plugin_root ), '/\\' );
		$relative = $this->views_dir . '/admin-pages/' . $name . '.php';
		$target   = $root . '/' . $relative;
		$relative = \ltrim( \substr( $root, \strlen( \rtrim( $plugin_root, '/\\' ) ) ) . '/' . $relative, '/' );

		if ( \file_exists( $target ) ) {
			$this->log( $relative . ' already exists -- left as it is.' );

			return;
		}

		if ( ! \is_dir( \dirname( $target ) ) ) {
			\wp_mkdir_p( \dirname( $target ) );
		}

		$contents = $this->with( StubRenderer::class )->render(
			$this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/page-view.php.stub' ),
			array(
				'name'             => $name,
				'title'            => $this->with( StubRenderer::class )->to_title( $name ),
				'copied_namespace' => Copier::get_target_namespace( $config['namespace'] ),
				// The same domain the page class itself is stamped with: the two
				// files are one feature, and a template translated under another
				// domain is one nothing loads.
				'text_domain'      => self::get_text_domain( $config, $plugin_root ),
			)
		);

		if ( false === \file_put_contents( $target, $contents ) ) {
			$this->warning( 'Failed to write ' . $relative );

			return;
		}

		$this->with( Formatter::class )->format( $plugin_root, array( $target ) );

		$this->log( 'Created ' . $relative );
	}

	/**
	 * Capture the answers `after_write()` needs, and pick the `render()` body.
	 *
	 * `after_write()` receives none of the arguments, so this method reads the
	 * two flags. `--no-view` has to reach the stub as well as the template
	 * writer. A `render()` that calls a template nobody wrote throws the first
	 * time anyone opens the page.
	 *
	 * @param string $name       The local name given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		// WP-CLI negates a declared `[--view]` flag to exactly false.
		$this->write_view = false !== ( $assoc_args['view'] ?? null );
		$this->views_dir  = \trim( (string) $this->get_flag( $assoc_args, 'views-dir', 'resources/views' ), '/\\' );

		return array(
			'render_note' => $this->get_render_note( $name ),
			'render_body' => $this->get_render_body( $name ),
		);
	}

	protected function get_stub(): string {
		return 'page.php.stub';
	}

	/**
	 * The name WordPress will accept, which is not always the one given.
	 *
	 * @param string $name The local name given on the command line.
	 * @return string
	 */
	protected function normalize_name( string $name ): string {
		return $this->with( StubRenderer::class )->to_slug( $name );
	}

	/**
	 * @return string
	 */
	protected function get_name_constraint(): string {
		return 'a page slug becomes `?page={plugin-slug}_{name}`, so it can hold only what a URL does not have to encode.';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/admin-pages';
	}

	/**
	 * The comment above the generated `render()`, which `--no-view` changes.
	 *
	 * @return string
	 */
	private function get_render_note( string $name ): string {
		if ( ! $this->write_view ) {
			return \implode(
				"\n",
				array(
					"\t// No template: --no-view was given, so this method echoes its own markup.",
					"\t// Markup echoed from here gets hard to review as the page grows a table,",
					"\t// a notice and a second form.",
					"\t// `wp zt make view admin-pages/" . $name . '` writes one, and',
					"\t// `\$this->view( 'admin-pages/" . $name . "', array( ... ) )` renders it.",
				)
			);
		}

		return \implode(
			"\n",
			array(
				"\t// The markup lives in resources/views/admin-pages/" . $name . '.php, generated beside',
				"\t// this file. The template gets exactly the values named here and nothing else",
				"\t// of this page, so you can read its inputs without opening it. Add your own",
				"\t// values beside these.",
				"\t//",
				"\t// Markup echoed from here gets hard to review as the page grows a table,",
				"\t// a notice and a second form.",
			)
		);
	}

	/**
	 * The body of the generated `render()`, which `--no-view` changes.
	 *
	 * With a template, the body is one `view()` call naming what the template
	 * gets. Without one, the body echoes markup, because the command did not
	 * write the template. `--no-view` asks for that second shape.
	 *
	 * @param string $name The local name given on the command line.
	 * @return string
	 */
	private function get_render_body( string $name ): string {
		if ( ! $this->write_view ) {
			return \implode(
				"\n",
				array(
					"\t\tprintf(",
					"\t\t\t'<div class=\"wrap\"><h1>%s</h1></div>',",
					"\t\t\tesc_html( \$this->title() )",
					"\t\t);",
				)
			);
		}

		return \implode(
			"\n",
			array(
				"\t\t\$this->view(",
				"\t\t\t'admin-pages/" . $name . "',",
				"\t\t\tarray(",
				"\t\t\t\t'title'      => \$this->title(),",
				"\t\t\t\t'action'     => \$this->get_page_url(),",
				"\t\t\t\t'nonce'      => \$this->get_nonce_action(),",
				"\t\t\t\t'nonce_name' => \$this->get_nonce_field_name(),",
				"\t\t\t\t// Left by handle_submit() before it redirected. Reads once,",
				"\t\t\t\t// so a refresh shows no notice for a save that already",
				"\t\t\t\t// happened.",
				"\t\t\t\t'notice'     => \$this->get_flash( '' ),",
				"\t\t\t)",
				"\t\t);",
			)
		);
	}

	public static function get_type(): string {
		return 'page';
	}
}
