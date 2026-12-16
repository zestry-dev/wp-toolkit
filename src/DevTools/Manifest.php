<?php

/**
 * DevTools: record of what was copied, and what has changed since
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
 * Records the exact bytes `init` and `add` wrote, so an update can say what it
 * would destroy.
 *
 * Copying is one-way: nothing upstream reaches a plugin that has already run
 * `wp zt init`. That is the trade the copy model makes, and it is a good one
 * -- but only if taking a later release is possible at all, and it is not while
 * the only question anyone can answer is "does this file differ from the current
 * toolkit?". That single comparison conflates the two things a consumer needs
 * kept apart:
 *
 * - **you edited it** -- the file on disk differs from what was copied
 * - **upstream changed it** -- what the toolkit would write now differs from
 *   what it wrote then
 *
 * A file in the first state is work that an overwrite destroys. A file in the
 * second is the update you actually came for. A file in both is the only one
 * that needs a decision, and it is the one a blind re-copy silently resolves
 * against you.
 *
 * Recording a hash per file is what separates them, because it remembers the
 * third value the comparison needs: not the source and not the disk, but what
 * was written between them.
 *
 * ## Why a second file
 *
 * `zestry.json` holds three answers a human typed and may edit again. This holds
 * one line per copied file, generated, and would bury them. Composer draws the
 * same line for the same reason, and the resemblance is worth leaning on: this
 * is committed, like `composer.lock`, since a manifest that is not in the
 * repository cannot tell a colleague's checkout anything.
 *
 * Hashes are of the file **as written**, after the namespace and text-domain
 * rewrites. Hashing this package's own source instead would report every file
 * as changed, since rewriting is precisely what makes a copy differ from it.
 *
 * ## What each entry says
 *
 * ```json
 * {
 *     "version": 2,
 *     "files": {
 *         "lib/Core/Modules/Path.php": { "hash": "…", "from": "0.1.2" }
 *     }
 * }
 * ```
 *
 * `version` is the format of this file, not a toolkit release. `from` is the
 * toolkit release that wrote the bytes `hash` describes, which is not always
 * what is on disk: a file you edited keeps the hash and the release it started
 * from, because that is the base both comparisons are made against. Null means
 * nobody recorded it, which is every entry of a lock written before the format
 * had the field.
 *
 * @see \Zestry\WPToolkit\DevTools\Copier::render() The rewrite these hashes are taken over.
 */
class Manifest extends Module {

	/**
	 * A file on disk matching the hash recorded when it was copied.
	 */
	public const UNCHANGED = 'unchanged';

	/**
	 * A file on disk differing from what was copied: edited since.
	 */
	public const EDITED = 'edited';

	/**
	 * A file the current toolkit would write differently than it did.
	 */
	public const UPSTREAM = 'upstream';

	/**
	 * Both at once -- edited locally, and changed upstream.
	 */
	public const CONFLICT = 'conflict';

	/**
	 * A recorded file that is no longer on disk.
	 */
	public const MISSING = 'missing';

	/**
	 * The format this class writes. An older lock is read through
	 * `migrate()` and written back in this one.
	 */
	public const FORMAT = 2;

	/**
	 * Whether a project has a manifest at all.
	 *
	 * Absent is not an error: every command that reads one has to keep working
	 * without it, degrading to a plain difference report.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return bool
	 */
	public function exists( string $plugin_root ): bool {
		return \is_file( $this->get_path( $plugin_root ) );
	}

	/**
	 * Read a project's manifest.
	 *
	 * A lock in the previous format is read as this one, each entry with no
	 * `from`. `format` says which was on disk, so a caller can tell a lock that
	 * needs writing back.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return array{format: int, files: array<string, array{hash: string, from: string|null}>} Empty `files` when there is no manifest.
	 * @throws \RuntimeException When the file exists but does not decode to an array, was written in a newer format, or records a path outside the plugin.
	 */
	public function read( string $plugin_root ): array {
		$path = $this->get_path( $plugin_root );

		if ( ! \is_file( $path ) ) {
			return array(
				'format' => self::FORMAT,
				'files'  => array(),
			);
		}

		$content = \file_get_contents( $path );
		$data    = false === $content ? null : \json_decode( $content, true );

		if ( ! \is_array( $data ) ) {
			throw new \RuntimeException( 'zestry.lock.json is malformed: ' . \esc_html( $path ) );
		}

		$format = self::get_format( $data );

		if ( $format > self::FORMAT ) {
			throw new \RuntimeException(
				\sprintf(
					'zestry.lock.json is format %d, and this toolkit reads up to %d. Update zestry-dev/wp-toolkit: %s',
					(int) $format,
					(int) self::FORMAT,
					\esc_html( $path )
				)
			);
		}

		$files = array();

		foreach ( self::migrate( $data )['files'] as $relative => $entry ) {
			// `update` deletes a recorded file the toolkit no longer ships, so a
			// path that leaves the plugin would delete a file outside it.
			if ( ! self::is_plain_relative_path( (string) $relative ) ) {
				throw new \RuntimeException(
					\sprintf(
						'zestry.lock.json records a path that is not inside the plugin: %s. Remove that entry, then run the command again.',
						\esc_html( (string) $relative )
					)
				);
			}

			if ( \is_array( $entry ) && \is_string( $entry['hash'] ?? null ) ) {
				$files[ (string) $relative ] = array(
					'hash' => $entry['hash'],
					'from' => \is_string( $entry['from'] ?? null ) ? $entry['from'] : null,
				);
			}
		}

		return array(
			'format' => $format,
			'files'  => $files,
		);
	}

	/**
	 * Drop files from the record.
	 *
	 * For work the plugin has undone. A module deleted from disk stays in the
	 * lock otherwise, and `update` reports it as missing on every run from then
	 * on -- while refusing to write it back, since an update copies what the
	 * plugin has rather than reintroducing what it removed.
	 *
	 * Nothing is deleted from disk here. The files are already gone; this is the
	 * record catching up.
	 *
	 * @param string   $plugin_root Absolute path to the consuming plugin's root.
	 * @param string[] $paths       Plugin-relative paths to forget.
	 * @return void
	 * @throws \RuntimeException When the manifest cannot be written.
	 */
	public function forget( string $plugin_root, array $paths ): void {
		if ( array() === $paths || ! $this->exists( $plugin_root ) ) {
			return;
		}

		$manifest = $this->read( $plugin_root );
		$files    = \array_diff_key( $manifest['files'], \array_flip( $paths ) );

		if ( \count( $files ) === \count( $manifest['files'] ) ) {
			return;
		}

		$this->write( $plugin_root, $files );
	}

	/**
	 * Merge newly copied files into a project's manifest.
	 *
	 * Additive, because `add` copies one module at a time: a run that recorded
	 * only what it just wrote would drop every module added before it, and the
	 * next `update` would report those as never copied.
	 *
	 * Each file is recorded as written by the installed toolkit. Leave out a
	 * file that was put back afterwards, such as one `update` kept: its entry
	 * still describes what it was copied as, which is what tells the next run
	 * it was edited.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<string, string> $written     Absolute destination path => sha256, as the Copier returns it.
	 * @return void
	 * @throws \RuntimeException When the manifest cannot be written.
	 */
	public function record( string $plugin_root, array $written ): void {
		$manifest = $this->read( $plugin_root );
		$from     = $this->get_toolkit_version();

		foreach ( $written as $absolute => $hash ) {
			$manifest['files'][ $this->get_relative_path( $plugin_root, $absolute ) ] = array(
				'hash' => $hash,
				'from' => $from,
			);
		}

		$this->write( $plugin_root, $manifest['files'] );
	}

	/**
	 * Record that the installed toolkit writes these files exactly as they are.
	 *
	 * For files an update found unchanged: their bytes are what this release
	 * writes, so they are as current as a file it has just copied, and saying
	 * so keeps `from` meaning the same thing for every entry. Also writes a lock
	 * in the previous format back in this one, which is why it runs even when
	 * nothing else was written.
	 *
	 * A path not yet recorded is added with its hash from `$hashes`: a file on
	 * disk that is exactly what the toolkit writes, but was missing from the
	 * lock. A recorded path whose hash differs from `$hashes` takes the new
	 * one: an update that stopped after writing the file left the old record.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param string[]              $paths       Plugin-relative paths.
	 * @param array<string, string> $hashes      Plugin-relative path => sha256 of what the toolkit writes.
	 * @return void
	 * @throws \RuntimeException When the manifest cannot be written.
	 */
	public function stamp( string $plugin_root, array $paths, array $hashes = array() ): void {
		if ( ! $this->exists( $plugin_root ) ) {
			return;
		}

		$manifest = $this->read( $plugin_root );
		$from     = $this->get_toolkit_version();
		$changed  = self::FORMAT !== $manifest['format'];

		foreach ( $paths as $relative ) {
			if ( ! isset( $manifest['files'][ $relative ] ) && isset( $hashes[ $relative ] ) ) {
				$manifest['files'][ $relative ] = array(
					'hash' => $hashes[ $relative ],
					'from' => $from,
				);
				$changed                        = true;
				continue;
			}

			// Up to date on disk with an older record: the copy is the new one.
			if ( isset( $manifest['files'][ $relative ], $hashes[ $relative ] ) && $hashes[ $relative ] !== $manifest['files'][ $relative ]['hash'] ) {
				$manifest['files'][ $relative ] = array(
					'hash' => $hashes[ $relative ],
					'from' => $from,
				);
				$changed                        = true;
				continue;
			}

			if ( isset( $manifest['files'][ $relative ] ) && $from !== $manifest['files'][ $relative ]['from'] ) {
				$manifest['files'][ $relative ]['from'] = $from;
				$changed                                = true;
			}
		}

		if ( $changed ) {
			$this->write( $plugin_root, $manifest['files'] );
		}
	}

	/**
	 * Classify every recorded file against the disk and the current toolkit.
	 *
	 * `$rendered` is what the toolkit would write now, keyed the same way the
	 * manifest is. A caller that cannot render a file (its module is no longer
	 * in the registry, say) simply leaves it out, and the file is judged on the
	 * disk comparison alone.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<string, string> $rendered    Plugin-relative path => sha256 of what a copy would write now.
	 * @return array<string, string> Plugin-relative path => one of this class's status constants.
	 */
	public function compare( string $plugin_root, array $rendered ): array {
		$recorded = $this->read( $plugin_root )['files'];
		$root     = \rtrim( $plugin_root, '/\\' ) . '/';
		$statuses = array();

		foreach ( $recorded as $relative => $entry ) {
			$hash = $entry['hash'];

			if ( ! \is_file( $root . $relative ) ) {
				$statuses[ $relative ] = self::MISSING;
				continue;
			}

			$on_disk = \hash( 'sha256', (string) \file_get_contents( $root . $relative ) );

			// Already what the toolkit would write, whatever the record says: an
			// update that stopped after writing it left the record behind.
			if ( \array_key_exists( $relative, $rendered ) && $rendered[ $relative ] === $on_disk ) {
				$statuses[ $relative ] = self::UNCHANGED;
				continue;
			}

			$edited   = $on_disk !== $hash;
			$upstream = \array_key_exists( $relative, $rendered ) && $rendered[ $relative ] !== $hash;

			$statuses[ $relative ] = $this->get_status( $edited, $upstream );
		}

		// A file the toolkit would write that was never recorded: new upstream
		// since this plugin's copy, so an update is what puts it there -- unless
		// it is on disk already, as after a merge that took one side of the
		// lock. Then it is up to date when it matches, and is otherwise yours
		// as much as the toolkit's. With no lock at all, nothing is recorded and
		// every difference is upstream, as the command warns.
		$has_lock = $this->exists( $plugin_root );

		foreach ( $rendered as $relative => $hash ) {
			if ( \array_key_exists( $relative, $recorded ) ) {
				continue;
			}

			if ( $has_lock && \is_file( $root . $relative ) ) {
				$on_disk               = \hash( 'sha256', (string) \file_get_contents( $root . $relative ) );
				$statuses[ $relative ] = $on_disk === $hash ? self::UNCHANGED : self::CONFLICT;
				continue;
			}

			$statuses[ $relative ] = self::UPSTREAM;
		}

		\ksort( $statuses );

		return $statuses;
	}

	/**
	 * Write a project's manifest, always in the current format.
	 *
	 * @param string                                                 $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<string, array{hash: string, from: string|null}> $files       Plugin-relative path => entry.
	 * @return void
	 * @throws \RuntimeException When the file cannot be written.
	 */
	public function write( string $plugin_root, array $files ): void {
		\ksort( $files );

		$path    = $this->get_path( $plugin_root );
		$content = \json_encode(
			array(
				'version' => self::FORMAT,
				'files'   => $files,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);

		if ( false === $content || false === \file_put_contents( $path, $content . "\n" ) ) {
			throw new \RuntimeException( 'Failed to write zestry.lock.json: ' . \esc_html( $path ) );
		}
	}

	/**
	 * The version of this package the copy is being made from.
	 *
	 * Composer knows, and nothing else does: this package declares no `version`
	 * in its own composer.json, since for a library the tag is the version and
	 * restating it in the file is how the two drift apart.
	 *
	 * Read from the `installed.php` beside this copy of the package, never from
	 * `Composer\InstalledVersions`: that answers from whichever plugin's
	 * autoloader registered last, so with two plugins on different releases it
	 * named the other one's, and the lock recorded the wrong `from`.
	 *
	 * Null when Composer cannot say -- a path repository, or a checkout being
	 * developed against directly.
	 *
	 * @return string|null
	 */
	public function get_toolkit_version(): ?string {
		$package = \dirname( __DIR__, 2 );

		// Installed as a dependency, then as the project itself.
		foreach ( array( \dirname( $package, 2 ) . '/composer/installed.php', $package . '/vendor/composer/installed.php' ) as $file ) {
			if ( ! \is_file( $file ) ) {
				continue;
			}

			$installed = require $file;
			$version   = \is_array( $installed ) ? ( $installed['versions']['zestry-dev/wp-toolkit']['pretty_version'] ?? null ) : null;

			if ( \is_string( $version ) ) {
				return $version;
			}
		}

		return null;
	}

	/**
	 * Whether the copied tree has been brought up to the installed toolkit.
	 *
	 * `add` and `update` record or stamp what they write with the installed
	 * release, so after either, some entry carries it. None does when the
	 * package was updated and `wp zt update` has not run yet: the copy is still
	 * the older release's, and a module copied now would be the newer one's.
	 *
	 * True when there is nothing to compare: no lock, nothing recorded, or no
	 * installed release known.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return bool
	 */
	public function is_current( string $plugin_root ): bool {
		$installed = $this->get_toolkit_version();

		if ( null === $installed || ! $this->exists( $plugin_root ) ) {
			return true;
		}

		$files = $this->read( $plugin_root )['files'];

		if ( array() === $files ) {
			return true;
		}

		foreach ( $files as $entry ) {
			if ( $installed === $entry['from'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Which of the two drifts happened, given whether each did.
	 *
	 * @param bool $edited   Whether the file on disk differs from what was copied.
	 * @param bool $upstream Whether the toolkit would now write it differently.
	 * @return string One of this class's status constants.
	 */
	private function get_status( bool $edited, bool $upstream ): string {
		if ( $edited && $upstream ) {
			return self::CONFLICT;
		}

		if ( $edited ) {
			return self::EDITED;
		}

		return $upstream ? self::UPSTREAM : self::UNCHANGED;
	}

	/**
	 * A written file's path relative to the plugin, as the manifest keys it.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $absolute    Absolute path to the file.
	 * @return string
	 */
	private function get_relative_path( string $plugin_root, string $absolute ): string {
		$root     = \rtrim( \wp_normalize_path( $plugin_root ), '/' ) . '/';
		$absolute = \wp_normalize_path( $absolute );

		return \str_starts_with( $absolute, $root ) ? \substr( $absolute, \strlen( $root ) ) : $absolute;
	}

	/**
	 * Build the absolute path to a project's manifest.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string
	 */
	private function get_path( string $plugin_root ): string {
		return \rtrim( $plugin_root, '/\\' ) . '/zestry.lock.json';
	}

	/**
	 * Bring a decoded lock up to the current format, one step at a time.
	 *
	 * Each step takes the format before it and returns the one after, so a
	 * lock several formats old passes through every step in order, and adding a
	 * format means adding one step. Nothing else reads an older format.
	 *
	 * @param array<string, mixed> $data The decoded lock, at most the current format.
	 * @return array{version: int, files: array<string, mixed>}
	 */
	private static function migrate( array $data ): array {
		for ( $format = self::get_format( $data ); $format < self::FORMAT; $format++ ) {
			$data = match ( $format ) {
				1 => self::migrate_v1_to_v2( $data ),
			};
		}

		$data['files'] = \is_array( $data['files'] ?? null ) ? $data['files'] : array();

		return $data;
	}

	/**
	 * Format 1 to 2: a bare hash per file becomes `{ hash, from }`.
	 *
	 * `from` starts empty. Format 1's top-level `version` held the toolkit
	 * release of the last write, overwritten by every `add`, so it was never
	 * true of a file copied earlier, and is not carried into any entry.
	 *
	 * @param array<string, mixed> $data A format 1 lock.
	 * @return array<string, mixed> The same lock in format 2.
	 */
	private static function migrate_v1_to_v2( array $data ): array {
		$files = array();

		foreach ( \is_array( $data['files'] ?? null ) ? $data['files'] : array() as $relative => $hash ) {
			if ( \is_string( $hash ) ) {
				$files[ $relative ] = array(
					'hash' => $hash,
					'from' => null,
				);
			}
		}

		return array(
			'version' => 2,
			'files'   => $files,
		);
	}

	/**
	 * Which format a decoded lock is in.
	 *
	 * Format 1 had no integer `version`: it held the toolkit release instead,
	 * or nothing at all.
	 *
	 * @param array<string, mixed> $data The decoded lock.
	 * @return int
	 */
	private static function get_format( array $data ): int {
		return \is_int( $data['version'] ?? null ) ? $data['version'] : 1;
	}

	/**
	 * Whether a recorded path stays inside the plugin.
	 *
	 * Relative, with `/` between segments, and no segment that is empty, `.`
	 * or `..`.
	 *
	 * @param string $path A recorded path.
	 * @return bool
	 */
	private static function is_plain_relative_path( string $path ): bool {
		if ( '' === $path || \str_contains( $path, '\\' ) || \str_contains( $path, "\0" ) || \str_contains( $path, ':' ) ) {
			return false;
		}

		foreach ( \explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				return false;
			}
		}

		return true;
	}
}
