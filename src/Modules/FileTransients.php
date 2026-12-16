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
 * Keeps big, read-often values in encrypted files, outside the database.
 *
 * The same four verbs as {@see Transients} — `get`, `set`, `has`, `delete` —
 * for a value too large to keep in an option, such as an index of a remote
 * catalog. Each value is one file in a folder of the plugin's own, so it costs
 * no database row, is never loaded with the site's options, and is read only
 * when you ask for it.
 *
 * **Files or nothing.** The files are used when the folder can be created and
 * written, and otherwise nothing is stored at all: {@see set()} does nothing,
 * {@see get()} returns your fallback, and {@see has()} is false. Rebuild the
 * value, as for any cache miss. {@see is_available()} says which case you are
 * in, and {@see get_unavailable_reason()} says why, in a sentence you can show
 * an administrator. The `{slug}_file_transients_enabled` filter (with the
 * slug's dashes as underscores) gets that answer and can change it: `false`
 * turns the files off. It is asked once per request.
 *
 * **Values:** arrays, strings, numbers, booleans and null, nested. They come
 * back exactly as stored, `false` and `null` included, and {@see has()} tells
 * a stored `null` from a missing key. An object, a closure or a resource is
 * refused with a `_doing_it_wrong()` notice and not stored, and so is text that
 * is not valid UTF-8 and a `NAN` or `INF`, which JSON cannot write. An empty
 * key throws, as it does for {@see Transients}.
 *
 * **Encrypted.** Each file is sealed with the site's `secure_auth` salt and the
 * plugin's slug, through {@see Path::put_private_file()}, so a file somebody
 * downloads is ciphertext. A file this module did not write, or one changed
 * since it was written, does not open: it reads as missing and is deleted, as
 * is a file copied over another key's name. Changing the salts therefore empties
 * the cache, which is a cache's only cost. Reading costs one decryption per
 * {@see get()}, which is fast with PHP's sodium extension and much slower for
 * a large value where only WordPress's fallback library exists.
 *
 * **No transient hooks.** {@see Transients} goes through `set_transient()`, so
 * WordPress's own `pre_transient_{$key}`, `set_transient_{$key}` and the rest
 * fire, and an object-cache plugin sees every call. These never reach that
 * API, so none of those hooks fire and no object cache is involved.
 *
 * **Where:** a `cache` folder inside {@see Path::get_plugin_private_dir()},
 * the plugin's private folder in uploads, which is where wordpress.org lets a
 * plugin write. Each site of a multisite network has its own. The folder's own
 * guards keep requests away from the files, and the encryption covers a server
 * where they fail.
 *
 * **Keys come from a set you control**, such as a catalog name or a locale,
 * never from what a request sent. A site keeps at most
 * {@see FileTransients::MAX_FILES} values; past that, a new key is not stored
 * and, with `WP_DEBUG` on, `_doing_it_wrong()` says so.
 *
 * **Treat every value as optional**, as with any transient: {@see flush()} or
 * a deploy can remove it. Expired files are deleted by {@see prune()}, which
 * runs with WordPress's own daily cleanup of expired transients.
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
 * @rationale The first version stored each value as a PHP file that OPcache
 * kept in shared memory, which made a read nearly free. It was dropped because
 * a file that is `include`d runs whatever it holds, and uploads is a folder
 * another plugin, a bad permission or an upload hole can write into: a cache
 * file became a way to run code. A sealed file runs nothing and, unlike plain
 * JSON, shows nothing when downloaded. The price is a decryption and a
 * `json_decode()` per read, so a value is parsed again on every request, as a
 * transient is. The sealed text is the JSON of the key, the expiry and the
 * value. The key is inside because the seal does not cover the file name: a
 * sealed file copied over another key's name would otherwise be read as that
 * key's value. prune() decrypts each file to read its expiry, once a day;
 * a clear-text expiry line was dropped with the plain files. Not the file's
 * mtime, which a copy or a backup restore changes. The file is written by
 * {@see Path::put_private_file()}: a temp file renamed into place, so a reader
 * never sees half of one. `json_encode()` is called directly rather than
 * `wp_json_encode()`, which repairs invalid UTF-8 and would store text that is
 * not what was given. Anything JSON would change on the way back is refused
 * rather than stored: objects and non-finite floats. A map with integer keys,
 * an empty array and `1.0` all return as they went in
 * (`JSON_PRESERVE_ZERO_FRACTION`). Files left by the PHP-file version are
 * deleted by prune() and flush().
 */
class FileTransients extends Module implements Bootable {

	/**
	 * The folder inside the plugin's private folder that holds the files.
	 */
	public const CACHE_FOLDER = 'cache';

	/**
	 * The most values one site keeps. A new key past it is not stored.
	 *
	 * A key built from what a request sent would otherwise fill the disk.
	 * Raise it here if your keys are many and still bounded.
	 */
	public const MAX_FILES = 1000;

	/**
	 * The longest readable part of a file name, before its hash.
	 */
	private const NAME_LENGTH = 40;

	/**
	 * The extension of a value's file.
	 */
	private const EXTENSION = '.bin';

	/**
	 * How old a temp file has to be before prune() takes it for one a crashed write left behind.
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
	 * @param string $key   Your own key.
	 * @param mixed  $value Arrays, strings, numbers, booleans and null, nested.
	 * @param int    $ttl   Seconds to keep it. 0 means no expiry; a negative number is already expired.
	 *
	 * Nothing is stored where the files are off ({@see is_available()}) or the
	 * file system refuses the write: a cache write is advisory, as for
	 * {@see Transients}.
	 *
	 * @return void
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	public function set( string $key, mixed $value, int $ttl ): void {
		$this->check_key( $key );

		if ( ! $this->is_storable( $value ) ) {
			$this->warn_not_storable( __METHOD__ );

			return;
		}

		if ( $this->is_available() ) {
			$this->write( $key, $value, $ttl );
		}
	}

	/**
	 * Whether a value is stored under this key.
	 *
	 * Distinct from `null !== get()`, which cannot tell a stored `null` from a
	 * missing key.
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
	 * The callback runs only on a miss, and whatever it returns is stored, `null`
	 * and `false` included, so "there was nothing" is remembered too.
	 *
	 * Where the files are off it runs every time and stores nothing: the value
	 * is still right, only the saving is lost. A value the files cannot hold, a
	 * `WP_Error` among them, is returned and not stored, with the
	 * `_doing_it_wrong()` notice {@see set()} gives. To skip storing on failure,
	 * throw from the callback.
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
	 * Unlike {@see Transients}, this one can: the files are in a folder of
	 * their own, so nothing of another plugin's is anywhere near them.
	 *
	 * @return void
	 */
	public function flush(): void {
		foreach ( \array_merge( $this->get_stored_files(), $this->get_legacy_files() ) as $file ) {
			$this->remove( $file );
		}
	}

	/**
	 * Delete the expired values of the current site, and any file that is not one of them.
	 *
	 * Opens each file to read its expiry, so a file that does not open is deleted
	 * too. Also deletes a temp file an interrupted write left behind, once it is an
	 * hour old, and any PHP value file an earlier version of this module wrote.
	 *
	 * @return int How many files were deleted.
	 */
	public function prune(): int {
		$deleted = 0;
		$now     = \time();

		foreach ( $this->get_stored_files() as $file ) {
			$entry = $this->read_entry( $file, null );

			if ( null === $entry || ( 0 !== $entry['expires'] && $entry['expires'] <= $now ) ) {
				$this->remove( $file );
				++$deleted;
			}
		}

		foreach ( $this->get_legacy_files() as $file ) {
			$this->remove( $file );
			++$deleted;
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
	 * True when the folder can be created and written, unless the
	 * `{slug}_file_transients_enabled` filter changed the answer. Decided once,
	 * on the first call.
	 *
	 * @return bool True when values can be stored.
	 */
	public function is_available(): bool {
		if ( null === $this->available ) {
			$this->available = (bool) \apply_filters(
				$this->get_filter_name(),
				$this->prepare_folder()
			);
		}

		return $this->available;
	}

	/**
	 * Why the files are off, as a sentence for an administrator; empty when they are on.
	 *
	 * @return string The reason, or an empty string.
	 */
	public function get_unavailable_reason(): string {
		if ( $this->is_available() ) {
			return '';
		}

		if ( ! $this->prepare_folder() ) {
			try {
				$folder = $this->get_folder();
			} catch ( \RuntimeException $error ) {
				return \__( 'The cache folder could not be created. Give the web server write access to the uploads folder.', 'zestry-toolkit' );
			}

			return \sprintf(
				/* translators: %s: a folder path, such as /var/www/wp-content/uploads/acme-plugin/private-x7k2/cache. */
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
			// Per blog, since switch_to_blog() changes the uploads folder.
			$this->folders[ $blog ] = Str::join_path(
				$this->with( Path::class )->get_plugin_private_dir(),
				self::CACHE_FOLDER
			);
		}

		return $this->folders[ $blog ];
	}

	/**
	 * The file a key is stored in.
	 *
	 * A readable part of the key, then a short hash of all of it, so keys that
	 * read alike (`a b` and `a-b`) stay two files.
	 *
	 * @param string $key Your own key.
	 * @return string Absolute path.
	 * @throws \InvalidArgumentException When the key is empty.
	 * @throws \RuntimeException When the plugin's cache folder cannot be created.
	 */
	public function get_file( string $key ): string {
		$this->check_key( $key );

		$readable = \trim( (string) \preg_replace( '/[^a-z0-9_-]+/', '-', \strtolower( $key ) ), '-' );
		$readable = \substr( $readable, 0, self::NAME_LENGTH );
		$hash     = \substr( \md5( $key ), 0, 16 );

		return Str::join_path( $this->get_folder(), ( '' === $readable ? '' : $readable . '-' ) . $hash . self::EXTENSION );
	}

	/**
	 * Whether a value is stored, handing it back through `$value` when it is.
	 *
	 * The answer and the value are kept apart so a stored `null` is a hit like
	 * any other, and the file is read once for both.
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

		$entry = $this->read_entry( $file, $key );

		if ( null === $entry ) {
			return false;
		}

		if ( 0 !== $entry['expires'] && $entry['expires'] <= \time() ) {
			$this->remove( $file );

			return false;
		}

		$value = $entry['value'];

		return true;
	}

	/**
	 * Read a file and check that this module wrote it, for this key.
	 *
	 * A file that is missing counts as missing. One that does not open, is not
	 * valid JSON, has the wrong shape or belongs to another key is not ours or
	 * is corrupt: it counts as missing and is deleted.
	 *
	 * @param string $file Absolute path.
	 * @param string $key  The key asked for; null to accept any.
	 * @return array{expires: int, value: mixed}|null The entry, or null.
	 */
	private function read_entry( string $file, ?string $key ): ?array {
		if ( ! \is_file( $file ) ) {
			return null;
		}

		try {
			$json  = $this->with( Path::class )->get_private_file( self::CACHE_FOLDER . '/' . \basename( $file ) );
			$entry = null === $json ? null : \json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $error ) {
			$entry = null;
		}

		if (
			! \is_array( $entry )
			|| ! isset( $entry['key'], $entry['expires'] )
			|| ! \is_string( $entry['key'] )
			|| ! \is_int( $entry['expires'] )
			|| ! \array_key_exists( 'value', $entry )
			|| ( null !== $key && ! \hash_equals( $key, $entry['key'] ) )
		) {
			$this->remove( $file );

			return null;
		}

		return array(
			'expires' => $entry['expires'],
			'value'   => $entry['value'],
		);
	}

	/**
	 * Write a value's file: a temp file in the same folder, then a rename over the real one.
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

		try {
			$json = \json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
				array(
					'key'     => $key,
					'expires' => $expires,
					'value'   => $value,
				),
				JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
			);
		} catch ( \JsonException $error ) {
			$this->warn_not_storable( __CLASS__ . '::set' );

			return;
		}

		$file = $this->get_file( $key );

		if ( ! \is_file( $file ) && ! $this->has_room() ) {
			\_doing_it_wrong(
				__CLASS__ . '::set',
				\esc_html(
					\sprintf(
						/* translators: %d: the most values a site keeps. */
						\__( 'File transients already hold %d values, so a new key was not stored. Build keys from a set you control, not from what a request sent.', 'zestry-toolkit' ),
						self::MAX_FILES
					)
				),
				'1.0.0'
			);

			return;
		}

		try {
			$this->with( Path::class )->put_private_file( self::CACHE_FOLDER . '/' . \basename( $file ), $json );
		} catch ( \RuntimeException $error ) {
			// Advisory, like the rest: nothing stored.
			return;
		}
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
	 * Delete a file.
	 *
	 * @param string $file Absolute path.
	 * @return void
	 */
	private function remove( string $file ): void {
		if ( \is_file( $file ) ) {
			\wp_delete_file( $file );
		}
	}

	/**
	 * Every value file of the current site.
	 *
	 * @return string[] Absolute paths.
	 */
	private function get_stored_files(): array {
		try {
			$files = \glob( Str::join_path( $this->get_folder(), '*' . self::EXTENSION ) );
		} catch ( \RuntimeException $error ) {
			return array();
		}

		return false === $files ? array() : $files;
	}

	/**
	 * The PHP value files an earlier version of this module wrote, without the `index.php` guard.
	 *
	 * @return string[] Absolute paths.
	 */
	private function get_legacy_files(): array {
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
	 * Create the folder with a comment-only `index.php` in it and its parent, and say whether it is writable.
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
	 * Whether a value is the kind JSON writes back as it was.
	 *
	 * Text that is not valid UTF-8 is caught by the encoding itself.
	 *
	 * @param mixed $value Any value.
	 * @return bool True for arrays, strings, finite numbers, booleans and null, nested.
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

		if ( \is_float( $value ) ) {
			return \is_finite( $value );
		}

		return null === $value || \is_scalar( $value );
	}

	/**
	 * Say a value was refused.
	 *
	 * @param string $method The method that was called.
	 * @return void
	 */
	private function warn_not_storable( string $method ): void {
		\_doing_it_wrong(
			\esc_html( $method ),
			\esc_html__( 'File transients hold arrays, text, finite numbers, booleans and null only. The value was not stored.', 'zestry-toolkit' ),
			'1.0.0'
		);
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
