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
 * Resolves paths and URLs for your plugin's files and directories.
 *
 * Every location derives from the plugin's entry file.
 *
 * Resource paths are contained in the plugin root:
 *
 * - A leading separator is trimmed.
 * - A parent-directory (`..`) segment or a NUL byte is refused.
 * - For a file that exists, the real target, after symlinks are resolved, must
 *   still sit inside the plugin.
 *
 * So a path cannot resolve outside the plugin, even through a symlink. A
 * refused path throws and does not return a falsy value. On the methods that
 * offer it, pass `$allow_escape = true` to waive containment for a deliberate
 * case.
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
 *
 * // A value kept as a PHP file OPcache holds in memory, in wp-content/<slug>/protected:
 * $path->put_protected_file( 'catalog', $catalog );
 * $catalog = $path->get_protected_file( 'catalog', array() );
 * ```
 */
class Path extends Module {

	/**
	 * The folder inside the plugin's wp-content folder that holds protected files.
	 */
	private const PROTECTED_FOLDER = 'protected';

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
	 * Builds the URL of a plugin resource, with optional query arguments:
	 *
	 * - Each path segment is URL-encoded.
	 * - The path must stay inside the plugin root unless you pass
	 *   `$allow_escape`.
	 *
	 * Pass the returned URL through `esc_url()` or `esc_url_raw()` at output
	 * time.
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
	 * Builds the full file system path of a plugin resource. The path must stay
	 * inside the plugin root unless you pass `$allow_escape`.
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
	 * A path that escapes the plugin root throws and does not return false. This
	 * method has no `$allow_escape` option. Validate anything that came from
	 * request input before you pass it in.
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
	 * Builds the URL of a resource in the plugin uploads directory:
	 *
	 * - Each path segment is URL-encoded, as in get_plugin_url().
	 * - The path must stay inside that directory unless you pass
	 *   `$allow_escape`.
	 *
	 * Pass the returned URL through `esc_url()` or `esc_url_raw()` at output
	 * time.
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
	 * Get the directory for files WordPress includes and no browser should load.
	 *
	 * The path is `wp-content/<slug>/protected`, without a trailing slash. On
	 * multisite it adds a folder per site (`protected/<blog id>`), because every
	 * site of a network shares wp-content. The method creates the directory if
	 * it does not exist, with two guards:
	 *
	 * - An `.htaccess` in `protected` that refuses every request. Apache obeys
	 *   it.
	 * - An `index.php` holding only a comment, in each folder down to the
	 *   site's own. A server that lists directories then lists nothing.
	 *
	 * nginx ignores `.htaccess`. There, each file exits unless WordPress loaded
	 * it, and that keeps its value from a visitor.
	 * {@see put_protected_file()} writes every file that way.
	 *
	 * > [!IMPORTANT]
	 * > **wordpress.org accepts writes to wp-content outside uploads only from
	 * > plugins that need them.** Caching, backup and migration plugins qualify,
	 * > and its review may refuse any other plugin. Use the protected directory
	 * > only if you accept that.
	 *
	 * @return string The plugin protected directory path.
	 * @throws \RuntimeException When the directory cannot be created.
	 */
	public function get_plugin_protected_dir(): string {
		$dir = $this->get_protected_dir_path();

		if ( ! \wp_mkdir_p( $dir ) ) {
			// Do not return a path that callers cannot safely write to.
			throw new \RuntimeException( 'Could not create protected directory: ' . \esc_html( $dir ) );
		}

		$protected = Str::join_path( WP_CONTENT_DIR, $this->get_plugin()->get_slug(), self::PROTECTED_FOLDER );

		$this->write_guards( \dirname( $protected ), false );
		$this->write_guards( $protected, true );

		if ( $dir !== $protected ) {
			$this->write_guards( $dir, false );
		}

		return $dir;
	}

	/**
	 * Store a value in a protected file.
	 *
	 * The file is PHP that returns the value:
	 *
	 * - OPcache keeps it in memory, and {@see get_protected_file()} reads it
	 *   back without unserializing.
	 * - Arrays, strings, numbers, booleans and null, nested, come back exactly
	 *   as stored.
	 * - A value reaches the file only through `var_export()`, so it is always
	 *   data.
	 * - The file is written to a temporary name and renamed into place. A reader
	 *   never sees half of it.
	 * - Where OPcache is off, each read compiles the file again. For a large
	 *   value that costs more than an option would.
	 *
	 * The name is hashed into the file name, so it can hold anything. Every new
	 * name is a new file, so build names from a set you control.
	 *
	 * Each read loads the whole value, so bound its size. Store what your plugin
	 * built, and not what a request sent as it arrived.
	 *
	 * The values are not encrypted, so keep secrets such as API keys elsewhere.
	 *
	 * > [!CAUTION]
	 * > **Treat the protected directory as code.** Anything that can write there
	 * > can run PHP on the site, so never let another tool write files there.
	 *
	 * **A write from another process may not be seen at once.** It may come from
	 * WP-CLI, another server, or a host whose `opcache.restrict_api` blocks
	 * invalidation. PHP-FPM then keeps its cached copy until OPcache revalidates
	 * (`opcache.validate_timestamps`, `opcache.revalidate_freq`) or restarts.
	 *
	 * @param string $name  Your own name for the value. Anything goes; it is hashed.
	 * @param mixed  $value Arrays, strings, numbers, booleans and null, nested.
	 * @return void
	 * @throws \InvalidArgumentException When the name is empty, or the value holds an object, a closure or a resource.
	 * @throws \RuntimeException When the directory or the file cannot be written.
	 */
	public function put_protected_file( string $name, mixed $value ): void {
		$this->check_protected_name( $name );
		$this->check_exportable( $value, '' );

		$dir  = $this->get_plugin_protected_dir();
		$file = Str::join_path( $dir, \md5( $name ) . '.php' );
		$temp = Str::join_path( $dir, '.tmp-' . \bin2hex( \random_bytes( 8 ) ) );

		$source = "<?php\ndefined( 'ABSPATH' ) || exit;\nreturn array( 'value' => "
			. \var_export( $value, true ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
			. " );\n";

		$written = false !== \file_put_contents( $temp, $source );

		if ( $written ) {
			// File permissions only: the web server's PHP can open it. This says nothing of OPcache.
			\chmod( $temp, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}

		// A plain rename() because it replaces the file in one step, so a reader
		// sees the old contents or the new, never half; WP_Filesystem::move()
		// promises no such thing over FTP or SSH.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( ! $written || ! \rename( $temp, $file ) ) {
			if ( \is_file( $temp ) ) {
				\wp_delete_file( $temp );
			}

			throw new \RuntimeException( 'Could not write protected file: ' . \esc_html( $file ) );
		}

		$this->invalidate_compiled( $file );
	}

	/**
	 * Read a value written by {@see put_protected_file()}.
	 *
	 * Returns `$fallback` when the file is missing, does not parse, or does not
	 * hold a value written by this module.
	 *
	 * @param string $name     The name the value was stored under.
	 * @param mixed  $fallback Returned when there is no value.
	 * @return mixed The stored value, or `$fallback`.
	 * @throws \InvalidArgumentException When the name is empty.
	 */
	public function get_protected_file( string $name, mixed $fallback = null ): mixed {
		$value = null;

		return $this->read_protected_file( $name, $value ) ? $value : $fallback;
	}

	/**
	 * Whether a value is stored under this name.
	 *
	 * Unlike `null !== get_protected_file()`, it tells a stored `null` from a
	 * missing file.
	 *
	 * @param string $name The name the value was stored under.
	 * @return bool True when a readable value is stored, whatever it is.
	 * @throws \InvalidArgumentException When the name is empty.
	 */
	public function has_protected_file( string $name ): bool {
		return $this->read_protected_file( $name );
	}

	/**
	 * Delete a protected file. Deleting what was never there is not an error.
	 *
	 * @param string $name The name the value was stored under.
	 * @return void
	 * @throws \InvalidArgumentException When the name is empty.
	 */
	public function delete_protected_file( string $name ): void {
		$file = $this->get_protected_file_path( $name );

		if ( \is_file( $file ) ) {
			\wp_delete_file( $file );
		}

		$this->invalidate_compiled( $file );
	}

	/**
	 * Get the plugin-specific directory inside wp-content.
	 *
	 * Returns `WP_CONTENT_DIR[/<parent>]/<slug>` without a trailing slash, e.g.
	 * `get_plugin_content_dir( 'cache' )` is `wp-content/cache/<slug>`. Creates the
	 * directory if it does not exist.
	 *
	 * On multisite, unlike the uploads directory, this folder is shared by every
	 * site. If you need one per site, add a blog-id folder yourself.
	 *
	 * > [!IMPORTANT]
	 * > **wordpress.org accepts writes to wp-content outside uploads only from
	 * > plugins that need them.** Caching, backup and migration plugins qualify.
	 * > Any other plugin should write files to {@see get_plugin_uploads_dir()}.
	 *
	 * **Without a `$folder`, this is the directory that holds `protected/`.** It is
	 * `wp-content/<slug>`. Pass a subfolder name, such as `cache`, for your own
	 * files, so they stay clear of `protected/`.
	 *
	 * `$folder` must stay inside wp-content. The method throws for these, and
	 * there is no `$allow_escape` option:
	 *
	 * - An absolute path (a leading separator or a drive letter).
	 * - A parent-directory (`..`) segment.
	 * - A NUL byte.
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
	 * Builds the URL of a resource in the plugin's wp-content directory (see
	 * get_plugin_content_dir()), from `content_url()`:
	 *
	 * - Each path segment is URL-encoded.
	 * - The path must stay inside that directory unless you pass
	 *   `$allow_escape`.
	 * - `$folder` must always stay inside wp-content.
	 * - The method does not create the directory.
	 *
	 * Pass the returned URL through `esc_url()` or `esc_url_raw()` at output
	 * time.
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
	 * Read one header from a file's opening comment.
	 *
	 * A header is a `Name: value` line near the top of the file. It can sit in a
	 * PHP file's opening comment (`<?php // Expires: 1763380000`), a docblock, or
	 * a stylesheet's first comment.
	 *
	 * This method calls `get_file_data()`, the function WordPress uses for
	 * `Version:` in your entry file and `Theme Name:` in a `style.css`. It reads
	 * only the first 8 KB and never runs the file.
	 *
	 * The name match ignores case, and the first line naming it wins.
	 *
	 * ```
	 * $version = $path->read_file_header( $path->get_plugin_path( 'blocks/hero/style.css' ), 'Version' );
	 * ```
	 *
	 * The path is used as given and is not resolved against the plugin root, like
	 * {@see include_file()}.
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
	 * Include a PHP file, keeping both its return value and its output.
	 *
	 * A PHP file that is data and not a class produces two things. PHP discards
	 * one of them, depending on how you call it:
	 *
	 * - `include` returns what the file returned and lets its output escape to
	 *   the page.
	 * - Output buffering keeps the output and discards the return value.
	 *
	 * This method keeps both. `returned` is the value, and `buffer` is the
	 * output, exactly as written and not trimmed.
	 *
	 * So one file can be a template and also say what it is called. It echoes its
	 * markup and returns `array( 'label' => __( … ) )`, a label that is
	 * translated in the file it describes.
	 *
	 * `returned` is exactly what PHP reports. A file that returns nothing gives
	 * the integer `1`, so check the type before you read it.
	 *
	 * Inside the file, `$this` is `$scope`, or this module when you pass none.
	 * {@see \Zestry\WPToolkit\Modules\Views} passes itself, which makes
	 * `$this->render( … )` a subview call from inside a template.
	 *
	 * Each key in `$data` becomes a local variable. The scope holds two names,
	 * both beginning `__include_`. Every other key arrives, `file` and `data`
	 * included.
	 *
	 * The path is used as given and is not resolved against the plugin root. If
	 * the name came from anything but your own source, resolve and contain it
	 * first, as `Views` does.
	 *
	 * @rationale
	 * Rendering runs in a closure whose locals all start with `__include_`.
	 * `EXTR_SKIP` skips any key that names a local already in scope. In a method
	 * with the parameters `$file` and `$data`, a data key by either name would be
	 * dropped.
	 *
	 * Keep the reserved set this small.
	 *
	 * The buffer is discarded on a throw. Otherwise the open buffer swallows a
	 * failing file's message, and the fatal on screen is empty.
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
		 * Bind with two arguments. A third, naming the scope, would rebind what
		 * counts as private inside the closure, and PHP refuses that for an
		 * internal class: `Closure::bind( $c, new \ArrayObject() )` works, and the
		 * three-argument form is a fatal. Nothing here needs private access, only
		 * `$this` as the caller's object.
		 */
		return \Closure::bind( $include, $scope ?? $this )( $file, $data );
	}

	/**
	 * Validate and normalize a wp-content parent folder.
	 *
	 * Separators become `/` and surrounding ones are trimmed. An absolute path (a
	 * leading separator or a drive letter) throws. Trimming it would turn `/tmp`
	 * into `wp-content/tmp` and hide a mistake.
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
	 * - A NUL byte always counts as escaping, since it truncates the path for
	 *   every filesystem call underneath.
	 * - Otherwise the method splits on both separators and checks each segment.
	 * - `..`, `a/../b` and `a\..\b` are detected on any platform.
	 * - A name that only contains dots, such as `a..b`, is allowed.
	 *
	 * The check is lexical, so it works for paths that do not exist on disk yet.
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
	 * This check resolves symlinks, so a link inside the plugin that points
	 * elsewhere is caught here. A path that does not exist yet cannot be
	 * resolved. It counts as contained, because the lexical check already
	 * covered it.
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
		// Reached only if the plugin's directory was deleted while the request runs.
		if ( $root === false ) {
			return false;
		}
		// @codeCoverageIgnoreEnd

		return $real !== $root && \strpos( $real, $root . DIRECTORY_SEPARATOR ) !== 0;
	}

	/**
	 * Resolve and cache the real (symlink-resolved) plugin base directory.
	 *
	 * @return string|false The resolved base directory, or false if it cannot be resolved.
	 */
	private function get_real_base_dir() {
		if ( $this->real_base_dir === null ) {
			$resolved = \realpath( $this->get_plugin_base_dir() );
			// @codeCoverageIgnoreStart
			// Reached only if the plugin's directory was deleted while the request runs.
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
	 * Write a folder's `index.php`, and its `.htaccess` when asked, each only if missing.
	 *
	 * The `.htaccess` covers both Apache 2.4 and 2.2, since a host may run either.
	 *
	 * @param string $dir  Absolute path to the folder.
	 * @param bool   $deny Whether to write the `.htaccess` refusing every request.
	 * @return void
	 */
	private function write_guards( string $dir, bool $deny ): void {
		$guards = array( 'index.php' => "<?php\n// Silence is golden.\n" );

		if ( $deny ) {
			$guards['.htaccess'] = \implode(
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
			);
		}

		foreach ( $guards as $file => $content ) {
			$path = Str::join_path( $dir, $file );

			if ( ! \is_file( $path ) ) {
				\file_put_contents( $path, $content );
			}
		}
	}

	/**
	 * The protected directory of the current site, without creating it.
	 *
	 * @return string Absolute path, without a trailing slash.
	 */
	private function get_protected_dir_path(): string {
		$dir = Str::join_path( WP_CONTENT_DIR, $this->get_plugin()->get_slug(), self::PROTECTED_FOLDER );

		// wp-content is shared by every site of a network; uploads is not.
		return \is_multisite() ? Str::join_path( $dir, (string) \get_current_blog_id() ) : $dir;
	}

	/**
	 * The absolute path of the file a protected value is stored in.
	 *
	 * @param string $name The value's name.
	 * @return string
	 * @throws \InvalidArgumentException When the name is empty.
	 */
	private function get_protected_file_path( string $name ): string {
		$this->check_protected_name( $name );

		return Str::join_path( $this->get_protected_dir_path(), \md5( $name ) . '.php' );
	}

	/**
	 * Whether a protected value is stored, and the value through `$value` when it is.
	 *
	 * The answer and the value are kept apart so a stored `null` is a hit like
	 * any other.
	 *
	 * @param string $name  The value's name.
	 * @param mixed  $value Set to the stored value on a hit; left alone on a miss.
	 * @return bool False when the file is missing, does not parse or is not one of ours.
	 * @throws \InvalidArgumentException When the name is empty.
	 */
	private function read_protected_file( string $name, mixed &$value = null ): bool {
		$file = $this->get_protected_file_path( $name );

		if ( ! \is_file( $file ) ) {
			return false;
		}

		try {
			// A static closure, so the file sees none of this object.
			$entry = ( static function ( string $__file ): mixed {
				return include $__file;
			} )( $file );
		} catch ( \Throwable $error ) {
			return false;
		}

		if ( ! \is_array( $entry ) || array( 'value' ) !== \array_keys( $entry ) ) {
			return false;
		}

		$value = $entry['value'];

		return true;
	}

	/**
	 * Refuse an empty name.
	 *
	 * @param string $name The value's name.
	 * @return void
	 * @throws \InvalidArgumentException When the name is empty or only whitespace.
	 */
	private function check_protected_name( string $name ): void {
		if ( '' === \trim( $name ) ) {
			throw new \InvalidArgumentException( 'A protected file name cannot be empty.' );
		}
	}

	/**
	 * Refuse a value `var_export()` cannot write back as it was.
	 *
	 * @param mixed  $value The value, or a part of it.
	 * @param string $at    Where in the value this part sits, such as `[items][2]`; empty for the whole.
	 * @return void
	 * @throws \InvalidArgumentException When the value holds an object, a closure or a resource.
	 */
	private function check_exportable( mixed $value, string $at ): void {
		if ( \is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$this->check_exportable( $item, $at . '[' . $key . ']' );
			}

			return;
		}

		if ( null !== $value && ! \is_scalar( $value ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'A protected file holds arrays, strings, numbers, booleans and null only, not %1$s%2$s.',
					\esc_html( \get_debug_type( $value ) ),
					'' === $at ? '' : ' (at ' . \esc_html( $at ) . ')'
				)
			);
		}
	}

	/**
	 * Tell OPcache a file changed, so the next include reads it again.
	 *
	 * @param string $file Absolute path.
	 * @return void
	 */
	private function invalidate_compiled( string $file ): void {
		if ( \function_exists( 'opcache_invalidate' ) && $this->can_call_opcache() ) {
			\opcache_invalidate( $file, true );
		}
	}

	/**
	 * Whether this script may call OPcache's functions.
	 *
	 * `opcache.restrict_api` limits them to scripts under one path, and any
	 * other script that calls one gets a warning. That is the same test PHP
	 * makes, asked first so the warning never happens.
	 *
	 * @return bool True when the API is unrestricted, or this script is under the allowed path.
	 */
	private function can_call_opcache(): bool {
		$allowed = (string) \ini_get( 'opcache.restrict_api' );

		if ( '' === $allowed ) {
			return true;
		}

		$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) : '';

		return '' !== $script && \str_starts_with( $script, $allowed );
	}
}
