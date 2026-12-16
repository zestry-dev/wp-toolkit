<?php

/**
 * Path API: Path module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Helpers\Str;

/**
 * Provides utilities for accessing plugin files, directories, and URLs.
 *
 * It derives all locations from the entry file held by the plugin.
 *
 * Resource paths are contained within the plugin root: a leading separator is
 * trimmed, any parent-directory (`..`) segment and any NUL byte is rejected,
 * and for a file that exists the real (symlink-resolved) target must still sit
 * inside the plugin -- so you cannot resolve a path outside the plugin, even
 * through a symlink. A rejected path throws rather than answering falsy; pass
 * `$allow_escape = true` to opt out of containment for a deliberate case, on
 * the methods that offer it.
 *
 * @example Resolving paths and URLs
 * ```
 * $path = $plugin->get( Path::class );
 *
 * // Absolute filesystem path to a file inside the plugin:
 * require $path->get_plugin_path( 'resources/views/email.php' );
 *
 * // Browser URL for the same plugin:
 * wp_enqueue_script( 'app', $path->get_plugin_url( 'assets/app.js' ) );
 *
 * // The plugin's own directory inside wp-content/uploads:
 * $dir = $path->get_plugin_uploads_dir();
 * ```
 */
class Path extends Module {

	/**
	 * Cached plugin directory path.
	 *
	 * @var string|null
	 */
	private ?string $plugin_dir = null;

	/**
	 * Cached plugin URL.
	 *
	 * @var string|null
	 */
	private ?string $url = null;

	/**
	 * Cached real (symlink-resolved) plugin base directory.
	 *
	 * @var string|false|null
	 */
	private string|false|null $real_base_dir = null;

	/**
	 * Get a plugin resource URL.
	 *
	 * Constructs a full URL to a plugin resource with optional query arguments.
	 * Path components are automatically URL-encoded. The resource path is
	 * contained within the plugin root unless containment is explicitly waived. The
	 * returned URL must still pass through esc_url()/esc_url_raw() at output time.
	 *
	 * @param string $path         The resource path relative to the plugin directory.
	 * @param array  $query_args   Optional query arguments to append to the URL.
	 * @param bool   $allow_escape When true, skip the containment checks.
	 * @return string The full resource URL.
	 * @throws \InvalidArgumentException When the path escapes the plugin root and escape is not allowed.
	 */
	public function get_plugin_url( string $path = '', array $query_args = array(), bool $allow_escape = false ): string {
		$path = \ltrim( $path, '/\\' );

		if ( $path === '' ) {
			$url = $this->get_plugin_base_url();
		} else {
			if ( ! $allow_escape && $this->is_escaping_root( $path ) ) {
				throw new \InvalidArgumentException( 'Resource path must stay within the plugin directory.' );
			}

			$path_parts = \explode( '/', $path );
			$path_parts = \array_map( 'rawurlencode', $path_parts );
			$url        = $this->get_plugin_base_url() . '/' . \implode( '/', $path_parts );
		}

		return \add_query_arg( $query_args, $url );
	}

	/**
	 * Get a plugin resource file path.
	 *
	 * Constructs a full file system path to a plugin resource. The resource path
	 * is contained within the plugin root unless containment is explicitly waived.
	 *
	 * @param string $path         The resource path relative to the plugin directory.
	 * @param bool   $allow_escape When true, skip the containment checks.
	 * @return string The full file system path.
	 * @throws \InvalidArgumentException When the path escapes the plugin root and escape is not allowed.
	 */
	public function get_plugin_path( string $path = '', bool $allow_escape = false ): string {
		$path = \ltrim( $path, '/\\' );

		if ( $path === '' ) {
			return $this->get_plugin_base_dir();
		}

		$full = $this->get_plugin_base_dir() . '/' . $path;

		if ( ! $allow_escape ) {
			if ( $this->is_escaping_root( $path ) ) {
				// A parent-directory segment would resolve outside the plugin root.
				throw new \InvalidArgumentException( 'Resource path must stay within the plugin directory.' );
			}

			if ( $this->is_resolved_escaping_root( $full ) ) {
				// The path exists but its real target (via a symlink) is outside the root.
				throw new \InvalidArgumentException( 'Resource path must stay within the plugin directory.' );
			}
		}

		return $full;
	}

	/**
	 * Check if a plugin resource exists.
	 *
	 * A path that escapes the plugin root throws rather than answering false,
	 * and there is no `$allow_escape` opt-out here -- so validate anything that
	 * came from request input before passing it in.
	 *
	 * @param string $path The resource path relative to the plugin directory.
	 * @return bool True if the resource exists, false otherwise.
	 * @throws \InvalidArgumentException When the path escapes the plugin root.
	 */
	public function plugin_file_exists( string $path = '' ): bool {
		return \file_exists( $this->get_plugin_path( $path ) );
	}

	/**
	 * Check if a plugin resource is a directory.
	 *
	 * @param string $path The resource path relative to the plugin directory.
	 * @return bool True if the resource exists and is a directory, false otherwise.
	 * @throws \InvalidArgumentException When the path escapes the plugin root.
	 */
	public function is_plugin_dir( string $path = '' ): bool {
		$dir = $this->get_plugin_path( $path );
		return \is_dir( $dir );
	}

	/**
	 * Get the WordPress uploads directory.
	 *
	 * @return string The uploads directory path without trailing slash.
	 */
	public function get_uploads_dir(): string {
		$upload_dir = \wp_upload_dir();
		return \untrailingslashit( $upload_dir['basedir'] );
	}

	/**
	 * Get the plugin-specific uploads directory.
	 *
	 * Creates the directory if it does not exist.
	 *
	 * @return string The plugin uploads directory path.
	 * @throws \RuntimeException When the directory cannot be created.
	 */
	public function get_plugin_uploads_dir(): string {
		$base_dir = $this->get_uploads_dir() . '/' . $this->get_plugin()->get_slug();

		if ( ! \wp_mkdir_p( $base_dir ) ) {
			// Do not return a path that callers cannot safely write to.
			throw new \RuntimeException( 'Could not create upload directory: ' . \esc_html( $base_dir ) );
		}

		return $base_dir;
	}

	/**
	 * Get a plugin-specific upload URL.
	 *
	 * Constructs a URL to a resource in the plugin uploads directory. Path
	 * components are URL-encoded, matching get_plugin_url(). The resource path is
	 * contained within that directory unless containment is explicitly waived. The
	 * returned URL must still pass through esc_url()/esc_url_raw() at output time.
	 *
	 * @param string $path         The resource path relative to the plugin uploads directory.
	 * @param array  $query_args   Optional query arguments to append to the URL.
	 * @param bool   $allow_escape When true, skip the containment checks.
	 * @return string The full upload resource URL.
	 * @throws \InvalidArgumentException When the path escapes the uploads directory and escape is not allowed.
	 */
	public function get_plugin_upload_url( string $path = '', array $query_args = array(), bool $allow_escape = false ): string {
		$path = \ltrim( $path, '/\\' );

		if ( ! $allow_escape && $this->is_escaping_root( $path ) ) {
			throw new \InvalidArgumentException( 'Resource path must stay within the plugin uploads directory.' );
		}

		$upload_dir = \wp_upload_dir();
		$base_url   = \untrailingslashit( $upload_dir['baseurl'] ) . '/' . $this->get_plugin()->get_slug();

		if ( $path !== '' ) {
			// Encode each segment like get_plugin_url() so spaces or reserved
			// characters in a (possibly user-derived) name cannot break the URL.
			$path      = \implode( '/', \array_map( 'rawurlencode', \explode( '/', $path ) ) );
			$base_url .= '/' . $path;
		}

		return \add_query_arg( $query_args, $base_url );
	}

	/**
	 * Get the plugin's private directory, for files no browser should load.
	 *
	 * `uploads/<slug>/<private folder>`, without a trailing slash: logs, exports,
	 * caches, anything a visitor must not be able to download. Creates the
	 * directory if it does not exist, and guards it four ways, since no single
	 * guard works on every server:
	 *
	 * - an `.htaccess` refusing every request, which Apache obeys;
	 * - an `index.php` holding only a comment, so a server listing directories lists nothing;
	 * - a folder name nobody can guess, made once per site and kept in the
	 *   `<slug>_private_folder` option. On nginx, which ignores `.htaccess`, this
	 *   is the protection;
	 * - permissions for its owner only (`0700`), set when a web request creates
	 *   it. That stops a web server running as another user than PHP, as on
	 *   cPanel, and does nothing where both are one user.
	 *
	 * Nothing here can stop a server that serves the folder anyway. When a file
	 * must be unreadable even then, write it with {@see put_private_file()},
	 * which encrypts it.
	 *
	 * Inside uploads, like {@see get_plugin_uploads_dir()}, because that is the
	 * one place wordpress.org lets a plugin write files, and the place hosts
	 * keep writable. On multisite each site has its own uploads directory, so
	 * each gets its own private folder.
	 *
	 * @return string The plugin private directory path.
	 * @throws \RuntimeException When the directory cannot be created.
	 */
	public function get_plugin_private_dir(): string {
		$dir     = Str::join_path( $this->get_plugin_uploads_dir(), $this->get_private_folder_name() );
		$created = ! \is_dir( $dir );

		if ( ! \wp_mkdir_p( $dir ) ) {
			// Do not return a path that callers cannot safely write to.
			throw new \RuntimeException( 'Could not create private directory: ' . \esc_html( $dir ) );
		}

		// Owner only, so a web server running as another user than PHP cannot
		// enter it. Not from WP-CLI, which may run as root or a deploy user and
		// would lock the site's own PHP out of the folder it just made.
		if ( $created && ! $this->get_plugin()->is_wp_cli() ) {
			$this->restrict_to_owner( $dir );
		}

		$this->write_guards( $dir );

		return $dir;
	}

	/**
	 * Write a file to the private directory, encrypted.
	 *
	 * The one protection that holds on any server: even where the folder's
	 * guards fail and somebody downloads the file, what they get is ciphertext.
	 * {@see get_private_file()} reads it back. The key comes from the site's
	 * salts and this plugin's slug, so nothing is stored to protect, and another
	 * plugin cannot read your files.
	 *
	 * > [!WARNING]
	 * > **Changing the site's secure-auth key (`SECURE_AUTH_KEY`) makes every file written before unreadable.**
	 * > Good for caches, exports and anything you can make again; for a record
	 * > you must keep, such as an audit log, use the database.
	 *
	 * The file is written to a temporary name and renamed into place, so a
	 * reader never sees half of it. A name with a slash nests, creating the
	 * folders it needs.
	 *
	 * @param string $name     The file's path inside the private directory, e.g. `exports/2026-12.csv`.
	 * @param string $contents What to store.
	 * @return void
	 * @throws \InvalidArgumentException When the name is empty or leaves the private directory.
	 * @throws \RuntimeException When the file cannot be written.
	 */
	public function put_private_file( string $name, string $contents ): void {
		$file = $this->get_private_file_path( $name );

		if ( ! \wp_mkdir_p( \dirname( $file ) ) ) {
			throw new \RuntimeException( 'Could not create private directory: ' . \esc_html( \dirname( $file ) ) );
		}

		$temp = \dirname( $file ) . '/.tmp-' . \bin2hex( \random_bytes( 8 ) );

		// A plain rename() because it replaces the file in one step, so a reader
		// sees the old contents or the new, never half; WP_Filesystem::move()
		// promises no such thing over FTP or SSH.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( false === \file_put_contents( $temp, $this->seal( $contents ) ) || ! \rename( $temp, $file ) ) {
			if ( \is_file( $temp ) ) {
				\wp_delete_file( $temp );
			}

			throw new \RuntimeException( 'Could not write private file: ' . \esc_html( $file ) );
		}
	}

	/**
	 * Read a file written by {@see put_private_file()}.
	 *
	 * Null for a file that is missing, and equally for one that does not decrypt:
	 * edited, cut short, written before the salts changed, or not written by
	 * this plugin. From here those are one event.
	 *
	 * @param string $name The file's path inside the private directory.
	 * @return string|null The stored contents, or null.
	 * @throws \InvalidArgumentException When the name is empty or leaves the private directory.
	 */
	public function get_private_file( string $name ): ?string {
		$file = $this->get_private_file_path( $name );

		if ( ! \is_file( $file ) ) {
			return null;
		}

		$sealed = \file_get_contents( $file );

		return false === $sealed ? null : $this->open( $sealed );
	}

	/**
	 * Get the plugin-specific directory inside wp-content.
	 *
	 * Returns `WP_CONTENT_DIR[/<parent>]/<slug>` without a trailing slash, e.g.
	 * `get_plugin_content_dir( 'cache' )` is `wp-content/cache/<slug>`. Creates the
	 * directory if it does not exist.
	 *
	 * Unlike the uploads directory this is not per-site on multisite: every site
	 * gets the same folder, so a caller that needs one per site adds a blog-id
	 * folder itself.
	 *
	 * > [!WARNING]
	 * > **wordpress.org accepts this only from a plugin that needs it,** such as
	 * > a caching, backup or migration plugin. Any other plugin there writes
	 * > files to {@see get_plugin_uploads_dir()}, or to
	 * > {@see get_plugin_private_dir()} for files no browser should load.
	 *
	 * `$folder` must stay inside wp-content: an absolute path (a leading separator
	 * or a drive letter), a parent-directory (`..`) segment and a NUL byte are
	 * rejected, there is no `$allow_escape` opt-out.
	 *
	 * @param string $folder Optional folder inside wp-content to nest the plugin folder in, such as `cache`.
	 * @return string The plugin content directory path.
	 * @throws \InvalidArgumentException When the parent is absolute or escapes wp-content.
	 * @throws \RuntimeException When the directory cannot be created.
	 */
	public function get_plugin_content_dir( string $folder = '' ): string {
		$dir = Str::join_path( WP_CONTENT_DIR, $this->normalize_content_parent( $folder ), $this->get_plugin()->get_slug() );

		if ( ! \wp_mkdir_p( $dir ) ) {
			// Do not return a path that callers cannot safely write to.
			throw new \RuntimeException( 'Could not create content directory: ' . \esc_html( $dir ) );
		}

		return $dir;
	}

	/**
	 * Get a plugin-specific wp-content URL.
	 *
	 * Constructs a URL to a resource in the plugin wp-content directory (see
	 * get_plugin_content_dir()), built from content_url(). Path components are
	 * URL-encoded, matching get_plugin_url(). The resource path is contained within
	 * that directory unless containment is explicitly waived; `$folder` is always
	 * contained in wp-content. Not per-site on multisite. Does not create the
	 * directory. The returned URL must still pass through esc_url()/esc_url_raw() at
	 * output time.
	 *
	 * @param string $folder       Optional folder inside wp-content the plugin folder sits in, such as `cache`.
	 * @param string $path         The resource path relative to the plugin content directory.
	 * @param array  $query_args   Optional query arguments to append to the URL.
	 * @param bool   $allow_escape When true, skip the containment checks on `$path` (never on `$folder`).
	 * @return string The full content resource URL.
	 * @throws \InvalidArgumentException When the parent is absolute or escapes wp-content, or the path escapes the plugin content directory and escape is not allowed.
	 */
	public function get_plugin_content_url( string $folder = '', string $path = '', array $query_args = array(), bool $allow_escape = false ): string {
		$folder = $this->normalize_content_parent( $folder );
		$path   = \ltrim( $path, '/\\' );

		if ( ! $allow_escape && $this->is_escaping_root( $path ) ) {
			throw new \InvalidArgumentException( 'Resource path must stay within the plugin content directory.' );
		}

		$base_url = \untrailingslashit( \content_url() );

		if ( $folder !== '' ) {
			$base_url .= '/' . \implode( '/', \array_map( 'rawurlencode', \explode( '/', $folder ) ) );
		}

		$base_url .= '/' . $this->get_plugin()->get_slug();

		if ( $path !== '' ) {
			$base_url .= '/' . \implode( '/', \array_map( 'rawurlencode', \explode( '/', $path ) ) );
		}

		return \add_query_arg( $query_args, $base_url );
	}

	/**
	 * Read one header from a file's opening comment, the way WordPress reads a plugin's or a theme's.
	 *
	 * A header is a `Name: value` line near the top of the file: in a PHP
	 * file's opening comment (`<?php // Expires: 1763380000`), a docblock, or
	 * a stylesheet's first comment. This is `get_file_data()`, the function
	 * behind `Version:` in your entry file and `Theme Name:` in a `style.css`,
	 * so it reads only the first 8 KB and never runs the file.
	 *
	 * The name is matched without regard to case, and the first line naming it
	 * wins.
	 *
	 * ```
	 * $version = $path->read_file_header( $path->get_plugin_path( 'blocks/hero/style.css' ), 'Version' );
	 * ```
	 *
	 * The path is used as given and is not resolved against the plugin root,
	 * as for {@see include_file()}.
	 *
	 * @param string $file   Absolute path to the file.
	 * @param string $header The header's name, e.g. `Version`.
	 * @return string|null The header's value, trimmed; null when the file does not exist or does not declare it.
	 */
	public function read_file_header( string $file, string $header ): ?string {
		if ( ! \is_file( $file ) ) {
			return null;
		}

		$value = \get_file_data( $file, array( 'value' => $header ) )['value'];

		return '' === $value ? null : $value;
	}

	/**
	 * Include a PHP file, keeping both halves of what it produced.
	 *
	 * A PHP file that is data rather than a class produces two things and PHP
	 * throws one of them away depending on how you call it: `include` hands back
	 * what the file returned and lets its output escape to the page, while output
	 * buffering keeps the output and discards the return. This keeps both --
	 * `returned` is the value, `buffer` is the output, exactly as written and not
	 * trimmed.
	 *
	 * That pairing is what lets one file be a picture *and* say what it is called:
	 * a template echoes its markup and returns `array( 'label' => __( … ) )`, so
	 * the label is translated in the file it describes rather than derived from a
	 * filename, which cannot be translated at all.
	 *
	 * `returned` is exactly what PHP reports, which for a file that returns
	 * nothing is the integer `1` -- so check the type you expected before reading
	 * anything out of it.
	 *
	 * Inside the file, `$this` is `$scope`, or this module when none is given.
	 * {@see \Zestry\WPToolkit\Modules\Views} passes itself, which is what makes a
	 * subview `$this->render( … )` from inside a template.
	 *
	 * Each key in `$data` becomes a local variable. Only names beginning
	 * `__include_` are reserved -- the scope holds two of them and nothing else --
	 * so every ordinary key arrives, `file` and `data` included.
	 *
	 * The path is used as given and is not resolved against the plugin root: a
	 * caller that took the name from anything but its own source should resolve
	 * and contain it first, the way `Views` does before calling here.
	 *
	 * @rationale
	 * Rendered inside a closure rather than in this method's own body, and every
	 * local in it `__include_` prefixed, because `EXTR_SKIP` skips any key naming
	 * a local already in scope -- so extracting in a method whose parameters are
	 * `$file` and `$data` silently dropped a data key by either name. Both are
	 * ordinary names for a template author to reach for. Keep the reserved set
	 * exactly this small.
	 *
	 * The buffer is discarded on a throw rather than left open, or a file that
	 * fails swallows the message into it and the fatal reaching the screen has
	 * nothing in it to read.
	 *
	 * @param string               $file  Absolute path to an existing PHP file.
	 * @param array<string, mixed> $data  Variables to make available to it.
	 * @param object|null          $scope What `$this` is inside the file. Defaults to this module.
	 * @return array{returned: mixed, buffer: string} What it returned, and what it printed.
	 */
	public function include_file( string $file, array $data = array(), ?object $scope = null ): array {
		$include = function ( string $__include_file, array $__include_data ): array {
			\extract( $__include_data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

			\ob_start();

			try {
				$__include_returned = include $__include_file;
			} catch ( \Throwable $__include_error ) {
				\ob_end_clean();

				throw $__include_error;
			}

			return array(
				'returned' => $__include_returned,
				'buffer'   => (string) \ob_get_clean(),
			);
		};

		/*
		 * Two arguments, not three: naming the scope as well would rebind what
		 * counts as private inside the closure, and PHP refuses to do that for an
		 * internal class -- `Closure::bind( $c, new \ArrayObject() )` works while
		 * the three-argument form is a fatal. Nothing here needs private access;
		 * it needs `$this` to be the caller's object.
		 */
		return \Closure::bind( $include, $scope ?? $this )( $file, $data );
	}

	/**
	 * Validate and normalize a wp-content parent folder.
	 *
	 * Separators become `/` and surrounding ones are trimmed. An absolute path (a
	 * leading separator or a drive letter) is refused rather than trimmed, since
	 * `/tmp` quietly becoming `wp-content/tmp` hides a mistake.
	 *
	 * @param string $folder The parent folder, relative to wp-content.
	 * @return string The normalized parent, empty for none.
	 * @throws \InvalidArgumentException When the parent is absolute or escapes wp-content.
	 */
	private function normalize_content_parent( string $folder ): string {
		if ( $folder === '' ) {
			return '';
		}

		if ( \preg_match( '#^([/\\\\]|[A-Za-z]:)#', $folder ) === 1 || $this->is_escaping_root( $folder ) ) {
			throw new \InvalidArgumentException( 'Parent folder must stay within wp-content.' );
		}

		return \trim( \str_replace( '\\', '/', $folder ), '/' );
	}

	/**
	 * Determine whether a plugin-relative path contains a NUL byte or a
	 * parent-directory segment.
	 *
	 * A NUL byte is rejected outright, since it truncates the path for every
	 * filesystem call underneath. Otherwise this splits on both separators and
	 * checks each segment, so `..`, `a/../b`, and `a\..\b` are all detected
	 * regardless of platform, while a name that merely contains dots (such as
	 * `a..b`) is allowed. This is a lexical check, so it works for paths that do
	 * not exist on disk yet.
	 *
	 * @param string $path The plugin-relative path to inspect.
	 * @return bool True when the path would escape the plugin root.
	 */
	private function is_escaping_root( string $path ): bool {
		if ( \strpos( $path, "\0" ) !== false ) {
			return true;
		}

		foreach ( \preg_split( '#[/\\\\]#', $path ) as $segment ) {
			if ( $segment === '..' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determine whether an existing absolute path resolves outside the plugin root.
	 *
	 * Complements the lexical check by resolving symlinks: a link inside the plugin
	 * that points elsewhere is caught here. A path that does not exist yet cannot be
	 * resolved and is treated as contained, since the lexical check already covered
	 * its textual form.
	 *
	 * Note: the `$root === false` branch below is defensive and marked uncoverable.
	 * An existing `$real` located under the plugin already implies the plugin base
	 * itself resolves, so that branch only guards the edge case of a plugin whose
	 * base directory vanished mid-request (e.g. deleted from disk while running).
	 *
	 * @param string $full_path The absolute candidate path.
	 * @return bool True when the resolved path lies outside the plugin root.
	 */
	private function is_resolved_escaping_root( string $full_path ): bool {
		$real = \realpath( $full_path );
		if ( $real === false ) {
			// Does not exist yet: nothing to resolve, lexical check already applied.
			return false;
		}

		$root = $this->get_real_base_dir();
		// @codeCoverageIgnoreStart
		if ( $root === false ) {
			return false;
		}
		// @codeCoverageIgnoreEnd

		return $real !== $root && \strpos( $real, $root . DIRECTORY_SEPARATOR ) !== 0;
	}

	/**
	 * Resolve and cache the real (symlink-resolved) plugin base directory.
	 *
	 * Note: the `false` branch below is defensive and marked uncoverable. The
	 * plugin base directory always exists for a plugin that WordPress has
	 * successfully loaded, so `realpath()` failing here would indicate the
	 * directory was removed from disk after the plugin was already running.
	 *
	 * @return string|false The resolved base directory, or false if it cannot be resolved.
	 */
	private function get_real_base_dir() {
		if ( $this->real_base_dir === null ) {
			$resolved = \realpath( $this->get_plugin_base_dir() );
			// @codeCoverageIgnoreStart
			if ( $resolved === false ) {
				return false;
			}
			// @codeCoverageIgnoreEnd
			$this->real_base_dir = $resolved;
		}

		return $this->real_base_dir;
	}

	/**
	 * Get the plugin directory path.
	 *
	 * Retrieves and caches the plugin directory path without trailing slash.
	 *
	 * @return string The plugin directory path.
	 */
	private function get_plugin_base_dir(): string {
		if ( $this->plugin_dir === null ) {
			// Cache this immutable value because many modules request it per request.
			$this->plugin_dir = \untrailingslashit(
				\plugin_dir_path( $this->get_plugin()->get_entry_file() )
			);
		}

		return $this->plugin_dir;
	}

	/**
	 * Get the plugin URL.
	 *
	 * Retrieves and caches the plugin URL without trailing slash.
	 *
	 * @return string The plugin URL.
	 */
	private function get_plugin_base_url(): string {
		if ( $this->url === null ) {
			$this->url = \untrailingslashit(
				\plugin_dir_url( $this->get_plugin()->get_entry_file() )
			);
		}

		return $this->url;
	}

	/**
	 * The private folder's name on this site, made the first time it is asked for.
	 *
	 * @return string A folder name: `private-` and 24 random lowercase letters and digits.
	 */
	private function get_private_folder_name(): string {
		$option = $this->get_plugin()->get_namespaced_name( 'private_folder', '_' );
		$stored = \get_option( $option );

		if ( \is_string( $stored ) && 1 === \preg_match( '/^private-[a-z0-9]+$/', $stored ) ) {
			return $stored;
		}

		$name = 'private-' . \strtolower( \wp_generate_password( 24, false ) );

		if ( false === $stored ) {
			// Two first requests can race here. add_option() lets only one of
			// them store a name, so the other reads back the winner's.
			if ( \add_option( $option, $name ) ) {
				return $name;
			}

			$stored = \get_option( $option );

			return \is_string( $stored ) && '' !== $stored ? $stored : $name;
		}

		// A value that is not a name this method made: replace it.
		\update_option( $option, $name );

		return $name;
	}

	/**
	 * Write the private folder's `.htaccess` and `index.php`, each only if missing.
	 *
	 * The `.htaccess` covers both Apache 2.4 and 2.2, since a host may run either.
	 *
	 * @param string $dir Absolute path to the private folder.
	 * @return void
	 */
	private function write_guards( string $dir ): void {
		$guards = array(
			'.htaccess' => \implode(
				"\n",
				array(
					'<IfModule mod_authz_core.c>',
					'	Require all denied',
					'</IfModule>',
					'<IfModule !mod_authz_core.c>',
					'	Deny from all',
					'</IfModule>',
					'',
				)
			),
			'index.php' => "<?php\n// Silence is golden.\n",
		);

		foreach ( $guards as $file => $content ) {
			$path = Str::join_path( $dir, $file );

			if ( ! \is_file( $path ) ) {
				\file_put_contents( $path, $content );
			}
		}
	}

	/**
	 * The absolute path of a file in the private directory.
	 *
	 * @param string $name The file's path inside the private directory.
	 * @return string
	 * @throws \InvalidArgumentException When the name is empty or leaves the private directory.
	 */
	private function get_private_file_path( string $name ): string {
		$name = \trim( $name, '/\\' );

		if ( '' === $name || $this->is_escaping_root( $name ) ) {
			throw new \InvalidArgumentException( 'A private file needs a name inside the private directory.' );
		}

		return Str::join_path( $this->get_plugin_private_dir(), $name );
	}

	/**
	 * Encrypt a private file's contents.
	 *
	 * `sodium_crypto_secretbox()`, as {@see Cookie} uses: authenticated, so a
	 * changed byte fails to open rather than opening wrong. The nonce is not a
	 * secret and rides in front of the ciphertext.
	 *
	 * @param string $plain What to encrypt.
	 * @return string The nonce and ciphertext, raw bytes.
	 *
	 * @rationale No `sodium_memzero()` on the key, as WordPress core uses none: the
	 * salts it is derived from stay in memory for the whole request anyway, and
	 * sodium_compat's version, loaded where the extension is missing, throws.
	 */
	private function seal( string $plain ): string {
		$key    = $this->get_private_file_key();
		$nonce  = \random_bytes( \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$sealed = $nonce . \sodium_crypto_secretbox( $plain, $nonce, $key );

		return $sealed;
	}

	/**
	 * Decrypt what {@see seal()} wrote.
	 *
	 * @param string $sealed The nonce and ciphertext.
	 * @return string|null The plaintext, or null when it does not authenticate.
	 */
	private function open( string $sealed ): ?string {
		if ( \strlen( $sealed ) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$key   = $this->get_private_file_key();
		$plain = \sodium_crypto_secretbox_open(
			\substr( $sealed, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			\substr( $sealed, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$key
		);

		return false === $plain ? null : $plain;
	}

	/**
	 * The key for this plugin's private files.
	 *
	 * From the site's salts and the plugin's slug, as {@see Cookie}'s key is, but
	 * with its own context, so a cookie value and a file are never sealed with
	 * one key.
	 *
	 * @return string A 32-byte key.
	 */
	private function get_private_file_key(): string {
		return \sodium_crypto_generichash(
			$this->get_plugin()->get_slug() . ':private-files',
			// Hashed first: generichash wants a key of 16 to 64 bytes, and a salt of
			// any length gives one of 32.
			\hash( 'sha256', \wp_salt( 'secure_auth' ), true ),
			\SODIUM_CRYPTO_SECRETBOX_KEYBYTES
		);
	}

	/**
	 * Make a folder readable and writable by its owner only.
	 *
	 * Through the direct filesystem rather than `WP_Filesystem()`: the folder was
	 * made by this PHP process, and an FTP or SSH filesystem would change it as
	 * another user, the very one the permission is meant to keep out.
	 *
	 * @param string $dir Absolute path to the folder.
	 * @return void
	 */
	private function restrict_to_owner( string $dir ): void {
		if ( ! \class_exists( 'WP_Filesystem_Direct', false ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}

		( new \WP_Filesystem_Direct( null ) )->chmod( $dir, 0700 );
	}
}
