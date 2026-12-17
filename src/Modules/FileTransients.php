<?php

/**
 * Transients API: FileTransients module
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
use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Helpers\Str;

/**
 * Stores values in PHP files that OPcache holds in memory.
 *
 * It has the same four methods as {@see Transients}: `get`, `set`, `has` and
 * `delete`. Each value is a PHP file that returns an array:
 *
 * - With OPcache, the array already sits in shared memory.
 * - A transient of the same size is read from the database and unserialized
 *   every time.
 * - An example is an index of a remote catalog: large, and read often.
 *
 * **Files or nothing.** Without OPcache, each file is compiled again on every
 * request. That is slower than the transient it replaces.
 *
 * The files are used only when OPcache is on and the folder is writable.
 * Otherwise nothing is stored:
 *
 * - {@see set()} does nothing.
 * - {@see get()} returns your fallback.
 * - {@see has()} is false.
 *
 * Rebuild the value, as for any cache miss.
 *
 * {@see is_available()} says which case you are in. {@see get_unavailable_reason()}
 * says why, in a sentence you can show an administrator.
 *
 * The `{slug}_file_transients_enabled` filter (with the slug's dashes as
 * underscores) receives that answer and can change it:
 *
 * - `false` turns the files off.
 * - `true` uses them even without OPcache, which is slower than a transient.
 *
 * The module asks once per request.
 *
 * **Values:** arrays, strings, numbers, booleans and null, nested.
 *
 * - They come back exactly as stored, `false` and `null` included. {@see has()}
 *   tells a stored `null` from a missing key.
 * - An object, a closure or a resource is not stored, because a file can only
 *   hold what `var_export()` writes. `_doing_it_wrong()` reports it.
 * - An empty key throws, as it does for {@see Transients}.
 *
 * **No transient hooks.** {@see Transients} calls `set_transient()`.
 * WordPress's own `pre_transient_{$key}`, `set_transient_{$key}` and the other
 * hooks fire, and an object-cache plugin sees every call.
 *
 * This module never calls that API. None of those hooks fire, and no object
 * cache is involved.
 *
 * **Where:** the files are in a `cache` folder inside
 * {@see Path::get_plugin_protected_dir()}, which is `wp-content/<slug>/protected`.
 * Each site of a multisite network has its own folder. A direct request for a
 * file gets nothing, because each file exits before its value unless WordPress
 * loaded it.
 *
 * > [!CAUTION]
 * > **Keep secrets out of the FileTransients cache folder.** The values are not
 * > encrypted, so anyone who can read the server's files can read them.
 * > Anything that can write to the folder can run code through it, so never let
 * > another tool write there.
 *
 * **A write from another process may not be seen at once.** It may come from
 * WP-CLI, another server, or a host whose `opcache.restrict_api` blocks
 * invalidation. PHP-FPM then keeps its cached copy until OPcache revalidates
 * (`opcache.validate_timestamps`, `opcache.revalidate_freq`) or restarts.
 *
 * > [!IMPORTANT]
 * > **wordpress.org accepts writes to wp-content outside uploads only from
 * > plugins that need them.** Caching, backup and migration plugins qualify, and
 * > its review may refuse any other plugin that uses this module.
 *
 * **Keys come from a set you control**, such as a catalog name or a locale.
 * Never build a key from what a request sent.
 *
 * A site keeps at most {@see FileTransients::MAX_FILES} values. A new key past
 * that is not stored, and with `WP_DEBUG` on, `_doing_it_wrong()` reports it.
 *
 * **Treat every value as optional**, as with any transient: {@see flush()} or a
 * deploy can remove it. {@see prune()} deletes expired files, and runs with
 * WordPress's daily cleanup of expired transients.
 *
 * @example Caching a large index
 * ```
 * // Built on a miss and kept for a day. Where the files are off it is built every time.
 * $index = $this->with( FileTransients::class )->remember(
 *     'catalog',
 *     fn () => $this->build_index(),
 *     DAY_IN_SECONDS
 * );
 * ```
 *
 * @rationale
 * Measured on PHP 8.3 and Apache with a 1,000-item array:
 *
 * - With OPcache warm, a read costs 0.07 to 0.17 ms and 0 MB per request.
 * - A regular transient costs 2 to 6 ms and 2.1 MB.
 * - Without OPcache, the same file costs about 17 ms to compile.
 *
 * That is why there is no fallback to files without OPcache, and none to the
 * database. A caller that wanted a transient has one.
 *
 * A full `opcache.interned_strings_buffer` makes OPcache copy the array on
 * every request (+2 MB, about 7 ms). That is still no worse than a transient.
 *
 * A file's source is only ever `var_export()` of the value. It is written to a
 * temp file and renamed into place, so a reader never sees half a file. A lock
 * would not help: `include` ignores `flock()`, and OPcache may not open the
 * file.
 *
 * The expiry is repeated in the first line so `prune()` never includes a file.
 * From WP-CLI, where OPcache is usually off, including every file would compile
 * and build every value in one process.
 *
 * The file's mtime is not used. OPcache refuses to cache a file modified within
 * `opcache.file_update_protection` seconds of now. A future mtime would never
 * leave that window.
 *
 * The values are not encrypted. Encryption would tie every value to the site's
 * salts, and decrypting gives up the OPcache speed this module exists for. A
 * protected folder in wp-content, holding included PHP, depends on neither.
 */
class FileTransients extends Module implements Bootable {

	/**
	 * The folder inside the plugin's protected folder that holds the files.
	 */
	public const CACHE_FOLDER = 'cache';

	/**
	 * The most values one site keeps. A new key past it is not stored.
	 *
	 * Every file takes space in OPcache's shared memory. Without a limit, keys
	 * built from request input would fill the disk and that memory. Raise the
	 * constant if your keys are many and still bounded.
	 */
	public const MAX_FILES = 1000;

	/**
	 * The header on a file's first line that repeats its expiry.
	 *
	 * The header repeats the expiry in the file's array, so prune() can read it
	 * without loading the value.
	 */
	private const EXPIRES_HEADER = 'Expires';

	/**
	 * The age after which prune() deletes a temp file.
	 *
	 * An older temp file is taken for one that a crashed write left behind.
	 */
	private const STALE_TEMP_SECONDS = HOUR_IN_SECONDS;

	/**
	 * Whether the files are used on this request; null until asked.
	 */
	private ?bool $available = null;

	/**
	 * The folder of each site, by blog id, since switch_to_blog() changes it.
	 *
	 * @var array<int, string>
	 */
	private array $folders = array();

	/**
	 * Delete expired files with WordPress's daily cleanup of expired transients.
	 *
	 * @return void
	 */
	public function on_boot(): void {
		\add_action( 'delete_expired_transients', array( $this, 'prune' ) );
	}

	/**
	 * Read a stored value.
	 *
	 * @param string $key      Your own key. Anything goes; it is hashed into the file name.
	 * @param mixed  $fallback Returned when nothing is stored, it expired, or the files are off.
	 * @return mixed The stored value, or `$fallback`.
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	public function get( string $key, mixed $fallback = null ): mixed {
		$value = null;

		return $this->is_stored( $key, $value ) ? $value : $fallback;
	}

	/**
	 * Store a value.
	 *
	 * Nothing is stored where the files are off ({@see is_available()}). When the
	 * file system refuses a write, PHP raises its own warning.
	 *
	 * @param string $key   Your own key.
	 * @param mixed  $value Arrays, strings, numbers, booleans and null, nested.
	 * @param int    $ttl   Seconds to keep it. 0 means no expiry; a negative number is already expired.
	 * @return void
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	public function set( string $key, mixed $value, int $ttl ): void {
		$this->check_key( $key );

		if ( ! $this->is_storable( $value ) ) {
			\_doing_it_wrong(
				__METHOD__,
				\esc_html(
					\sprintf(
						/* translators: %s: the key of the value. */
						\__( 'The file transient "%s" was not stored, because its value contains an object, a closure or a resource. Store only arrays, strings, numbers, booleans and null.', 'zestry-toolkit' ),
						$key
					)
				),
				'1.0.0'
			);

			return;
		}

		if ( $this->is_available() ) {
			$this->write( $key, $value, $ttl );
		}
	}

	/**
	 * Whether a value is stored under this key.
	 *
	 * Unlike `null !== get()`, it tells a stored `null` from a missing key.
	 *
	 * @param string $key Your own key.
	 * @return bool True when something is stored and has not expired, whatever its value.
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	public function has( string $key ): bool {
		return $this->is_stored( $key );
	}

	/**
	 * Delete a stored value. Deleting what was never there is not an error.
	 *
	 * @param string $key Your own key.
	 * @return void
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	public function delete( string $key ): void {
		$this->check_key( $key );

		try {
			$this->remove( $this->get_file( $key ) );
		} catch ( \RuntimeException $error ) {
			// No folder, so no file to delete.
			return;
		}
	}

	/**
	 * Read a value, or work it out, store it and return it.
	 *
	 * The callback runs only on a miss. Whatever it returns is stored, `null` and
	 * `false` included, so "there was nothing" is remembered too.
	 *
	 * Where the files are off, the callback runs every time and nothing is
	 * stored. The returned value is still correct.
	 *
	 * A value the files cannot hold, a `WP_Error` among them, is returned and not
	 * stored. {@see set()} gives its `_doing_it_wrong()` notice. To skip storing
	 * on failure, throw from the callback.
	 *
	 * @param string   $key      Your own key.
	 * @param callable $callback Works the value out. Called with no arguments.
	 * @param int      $ttl      Seconds to keep it. 0 means no expiry.
	 * @return mixed The stored value, or what the callback returned.
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	public function remember( string $key, callable $callback, int $ttl ): mixed {
		$value = null;

		if ( $this->is_stored( $key, $value ) ) {
			return $value;
		}

		$value = $callback();

		$this->set( $key, $value, $ttl );

		return $value;
	}

	/**
	 * Delete every value of the current site.
	 *
	 * Unlike {@see Transients}, this class can delete everything. Its files are
	 * in a folder of their own that holds no other plugin's data.
	 *
	 * @return void
	 */
	public function flush(): void {
		foreach ( $this->get_stored_files() as $file ) {
			$this->remove( $file );
		}
	}

	/**
	 * Delete the expired values of the current site.
	 *
	 * It also deletes any other `.php` file in the folder whose first line holds
	 * no expiry. `index.php` is kept. A `.tmp-` file that an interrupted write
	 * left behind is deleted once it is an hour old.
	 *
	 * It reads only the first line of each file, where the expiry is. A large
	 * value is never loaded to find out that it can be deleted.
	 *
	 * @return int How many files were deleted.
	 */
	public function prune(): int {
		$deleted = 0;
		$now     = \time();

		foreach ( $this->get_stored_files() as $file ) {
			$expires = $this->read_expiry( $file );

			if ( null === $expires || ( 0 !== $expires && $expires <= $now ) ) {
				$this->remove( $file );
				++$deleted;
			}
		}

		foreach ( $this->get_temp_files() as $file ) {
			$modified = \filemtime( $file );

			if ( false !== $modified && $modified <= $now - self::STALE_TEMP_SECONDS ) {
				\wp_delete_file( $file );
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Whether the files are used on this request.
	 *
	 * True when OPcache is on and the folder is writable. The
	 * `{slug}_file_transients_enabled` filter can change the answer by turning the
	 * files off or forcing them on. The first call decides.
	 *
	 * @return bool True when values can be stored.
	 */
	public function is_available(): bool {
		if ( null === $this->available ) {
			$this->available = (bool) \apply_filters(
				$this->get_filter_name(), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed with the plugin slug at runtime.
				$this->is_opcache_enabled() && $this->prepare_folder()
			);
		}

		return $this->available;
	}

	/**
	 * Why the files are off, as a sentence for an administrator.
	 *
	 * The string is empty when the files are on.
	 *
	 * @return string The reason, or an empty string.
	 */
	public function get_unavailable_reason(): string {
		if ( $this->is_available() ) {
			return '';
		}

		if ( ! $this->is_opcache_enabled() ) {
			return \__( 'OPcache is turned off for this PHP. Turn on opcache.enable, then reload the page.', 'zestry-toolkit' );
		}

		if ( ! $this->prepare_folder() ) {
			try {
				$folder = $this->get_folder();
			} catch ( \RuntimeException $error ) {
				return \__( 'The cache folder could not be created. Give the web server write access to the wp-content folder.', 'zestry-toolkit' );
			}

			return \sprintf(
				/* translators: %s: a folder path, such as /var/www/wp-content/acme-plugin/protected/cache. */
				\__( 'The cache folder is not writable: %s. Give the web server write access to it.', 'zestry-toolkit' ),
				$folder
			);
		}

		return \sprintf(
			/* translators: %s: a filter name, such as acme_plugin_file_transients_enabled. */
			\__( 'The %s filter turned the files off.', 'zestry-toolkit' ),
			$this->get_filter_name()
		);
	}

	/**
	 * The folder of the current site's files.
	 *
	 * @return string Absolute path, without a trailing slash.
	 * @throws \RuntimeException When the plugin's cache folder cannot be created.
	 */
	public function get_folder(): string {
		$blog = \get_current_blog_id();

		if ( ! isset( $this->folders[ $blog ] ) ) {
			// Per blog, since switch_to_blog() changes the protected folder on multisite.
			$this->folders[ $blog ] = Str::join_path(
				$this->with( Path::class )->get_plugin_protected_dir(),
				self::CACHE_FOLDER
			);
		}

		return $this->folders[ $blog ];
	}

	/**
	 * The file a key is stored in, named by the MD5 of the key.
	 *
	 * The hash makes any key a safe file name.
	 *
	 * @param string $key Your own key.
	 * @return string Absolute path.
	 * @throws \InvalidArgumentException When the key is empty.
	 * @throws \RuntimeException When the plugin's cache folder cannot be created.
	 */
	public function get_file( string $key ): string {
		$this->check_key( $key );

		return Str::join_path( $this->get_folder(), \md5( $key ) . '.php' );
	}

	/**
	 * Whether a value is stored, handing it back through `$value` when it is.
	 *
	 * The answer and the value are kept apart, so a stored `null` is a hit like
	 * any other. The file is included once for both.
	 *
	 * @param string $key   Your own key.
	 * @param mixed  $value Set to the stored value on a hit; left alone on a miss.
	 * @return bool False when the files are off, or the value is missing or expired.
	 */
	private function is_stored( string $key, mixed &$value = null ): bool {
		$this->check_key( $key );

		if ( ! $this->is_available() ) {
			return false;
		}

		try {
			$file = $this->get_file( $key );
		} catch ( \RuntimeException $error ) {
			// The filter turned the files on, but there is no folder to hold them.
			return false;
		}

		$entry = $this->include_entry( $file );

		if ( null === $entry ) {
			return false;
		}

		if ( $this->is_expired( $entry, \time() ) ) {
			$this->remove( $file );

			return false;
		}

		$value = $entry['value'];

		return true;
	}

	/**
	 * Include a file and check it is one of ours.
	 *
	 * A file that is missing, does not parse, or returns anything else counts
	 * as missing.
	 *
	 * @param string $file Absolute path.
	 * @return array{expires: int, value: mixed}|null The entry, or null.
	 */
	private function include_entry( string $file ): ?array {
		if ( ! \is_file( $file ) ) {
			return null;
		}

		try {
			$entry = include $file;
		} catch ( \Throwable $error ) {
			return null;
		}

		if ( ! \is_array( $entry ) || ! isset( $entry['expires'] ) || ! \is_int( $entry['expires'] ) || ! \array_key_exists( 'value', $entry ) ) {
			return null;
		}

		return $entry;
	}

	/**
	 * The expiry in a file's header, without including the file.
	 *
	 * @param string $file Absolute path.
	 * @return int|null The timestamp, 0 for never, or null when the file is not one of ours.
	 */
	private function read_expiry( string $file ): ?int {
		$expires = $this->with( Path::class )->read_file_header( $file, self::EXPIRES_HEADER );

		return null !== $expires && \ctype_digit( $expires ) ? (int) $expires : null;
	}

	/**
	 * Whether an entry is past its expiry.
	 *
	 * @param array{expires: int, value: mixed} $entry An included file's array.
	 * @param int                               $now   The current time.
	 * @return bool True when it has expired.
	 */
	private function is_expired( array $entry, int $now ): bool {
		return 0 !== $entry['expires'] && $entry['expires'] <= $now;
	}

	/**
	 * Write a value's file through a temp file and a rename.
	 *
	 * The temp file is in the same folder, and the rename replaces the real file.
	 *
	 * @param string $key   Your own key.
	 * @param mixed  $value A storable value.
	 * @param int    $ttl   Seconds to keep it.
	 * @return void
	 */
	private function write( string $key, mixed $value, int $ttl ): void {
		if ( ! $this->prepare_folder() ) {
			return;
		}

		$expires = 0 === $ttl ? 0 : \time() + $ttl;

		$template = \implode(
			"\n",
			array(
				'<?php // %1$s: %2$d',
				"defined( 'ABSPATH' ) || exit;",
				'return array( \'expires\' => %2$d, \'value\' => %3$s );',
				'',
			)
		);

		// The expiry is an int printed by %2$d; the value reaches the source only through var_export().
		$source = \sprintf(
			$template,
			self::EXPIRES_HEADER,
			$expires,
			\var_export( $value, true ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		);

		$file = $this->get_file( $key );

		if ( ! \is_file( $file ) && ! $this->has_room() ) {
			\_doing_it_wrong(
				__CLASS__ . '::set',
				\esc_html(
					\sprintf(
						/* translators: 1: the most values a site keeps, 2: the key of the value. */
						\__( 'File transients already hold %1$d values, so the key "%2$s" was not stored. Build keys from a set you control, not from what a request sent.', 'zestry-toolkit' ),
						self::MAX_FILES,
						$key
					)
				),
				'1.0.0'
			);

			return;
		}

		$temp = Str::join_path( $this->get_folder(), '.tmp-' . \bin2hex( \random_bytes( 6 ) ) );

		if ( false === \file_put_contents( $temp, $source, LOCK_EX ) ) {
			return;
		}

		\chmod( $temp, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		if ( ! \rename( $temp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			\wp_delete_file( $temp );

			return;
		}

		$this->invalidate( $file );
	}

	/**
	 * Whether one more value fits, once expired ones are deleted.
	 *
	 * @return bool
	 */
	private function has_room(): bool {
		if ( \count( $this->get_stored_files() ) < self::MAX_FILES ) {
			return true;
		}

		return 0 < $this->prune() && \count( $this->get_stored_files() ) < self::MAX_FILES;
	}

	/**
	 * Delete a file and drop it from OPcache.
	 *
	 * @param string $file Absolute path.
	 * @return void
	 */
	private function remove( string $file ): void {
		if ( \is_file( $file ) ) {
			\wp_delete_file( $file );
		}

		$this->invalidate( $file );
	}

	/**
	 * Tell OPcache a file changed.
	 *
	 * @param string $file Absolute path.
	 * @return void
	 */
	private function invalidate( string $file ): void {
		if ( \function_exists( 'opcache_invalidate' ) && $this->can_call_opcache() ) {
			\opcache_invalidate( $file, true );
		}
	}

	/**
	 * Every value file of the current site, without the `index.php` guard.
	 *
	 * @return string[] Absolute paths.
	 */
	private function get_stored_files(): array {
		try {
			$files = \glob( Str::join_path( $this->get_folder(), '*.php' ) );
		} catch ( \RuntimeException $error ) {
			return array();
		}

		$stored = array();

		foreach ( false === $files ? array() : $files as $file ) {
			if ( 'index.php' !== \basename( $file ) ) {
				$stored[] = $file;
			}
		}

		return $stored;
	}

	/**
	 * The temp files of the current site's folder, finished or not.
	 *
	 * @return string[] Absolute paths.
	 */
	private function get_temp_files(): array {
		try {
			$files = \glob( Str::join_path( $this->get_folder(), '.tmp-*' ) );
		} catch ( \RuntimeException $error ) {
			return array();
		}

		return false === $files ? array() : $files;
	}

	/**
	 * Create the cache folder and its guards, and say whether it is writable.
	 *
	 * The guards are a comment-only `index.php` in the folder and in its parent.
	 *
	 * @return bool True when the folder exists and can be written to.
	 */
	private function prepare_folder(): bool {
		try {
			$folder = $this->get_folder();
		} catch ( \RuntimeException $error ) {
			return false;
		}

		if ( ! \wp_mkdir_p( $folder ) || ! \wp_is_writable( $folder ) ) {
			return false;
		}

		foreach ( array( \dirname( $folder ), $folder ) as $dir ) {
			$guard = Str::join_path( $dir, 'index.php' );

			if ( ! \is_file( $guard ) ) {
				\file_put_contents( $guard, "<?php\n// Silence is golden.\n" );
			}
		}

		return true;
	}

	/**
	 * Whether OPcache is on for this PHP. The function can be missing or restricted.
	 *
	 * @return bool True when OPcache is enabled.
	 */
	private function is_opcache_enabled(): bool {
		if ( ! \function_exists( 'opcache_get_status' ) || ! $this->can_call_opcache() ) {
			return false;
		}

		$status = \opcache_get_status( false );

		return \is_array( $status ) && ! empty( $status['opcache_enabled'] );
	}

	/**
	 * Whether this script may call OPcache's functions.
	 *
	 * `opcache.restrict_api` limits them to scripts under one path, and any other
	 * script that calls one gets a warning. This method makes PHP's own test
	 * first, so the warning never happens.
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

	/**
	 * Whether `var_export()` can write a value back as it was.
	 *
	 * @param mixed $value Any value.
	 * @return bool True for arrays, strings, numbers, booleans and null, nested.
	 */
	private function is_storable( mixed $value ): bool {
		if ( \is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( ! $this->is_storable( $item ) ) {
					return false;
				}
			}

			return true;
		}

		return null === $value || \is_scalar( $value );
	}

	/**
	 * Refuse an empty key, as Transients does.
	 *
	 * @param string $key Your own key.
	 * @return void
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	private function check_key( string $key ): void {
		if ( '' === \trim( $key ) ) {
			throw new \InvalidArgumentException( 'A file transient key cannot be empty.' );
		}
	}

	/**
	 * The filter that can turn the files off or on: `{slug}_file_transients_enabled`.
	 *
	 * @return string The filter name.
	 */
	private function get_filter_name(): string {
		// The same conversion as Plugin::get_loaded_hook(): a slug's only
		// separator is a single dash.
		return \str_replace( '-', '_', $this->get_plugin()->get_slug() ) . '_file_transients_enabled';
	}
}
