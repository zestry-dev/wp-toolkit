<?php

/**
 * DevTools: zestry.json reader/writer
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
 * Reads and writes a consuming project's `zestry.json`.
 *
 * `wp zt init` writes this file once. It records three values:
 *
 * - The namespace the copied source was rewritten to.
 * - The directory the source was copied into. Both are relative to the plugin's root.
 * - The text domain the translation calls were rewritten to.
 *
 * `wp zt add` reads the file back to learn where to copy a further module,
 * and under which namespace and text domain. It does not ask again.
 *
 * ```
 * {
 *     "namespace": "Vendor\\MyPlugin",
 *     "root": "lib",
 *     "text_domain": "my-plugin"
 * }
 * ```
 *
 * `text_domain` is optional on read. A missing value comes back as `null`.
 * `Copier` then leaves text-domain strings untouched and does not treat the
 * file as malformed.
 */
class ZestryConfig extends Module {

	/**
	 * The directory a plugin's PHP classes live in.
	 *
	 * This is a fixed convention and `wp zt init` does not ask for it. `lib/`
	 * holds classes, reached by namespace.
	 *
	 * `resources/` holds the files that *are* features, reached by being there.
	 * One answer means the PSR-4 entry, the copy destination and every
	 * generated `use` line cannot disagree.
	 *
	 * @var string
	 */
	public const ROOT = 'lib';

	/**
	 * A PHP namespace: identifiers joined by single backslashes.
	 */
	public const NAMESPACE_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/';

	/**
	 * A text domain `init` writes: lowercase letters and digits, joined by single hyphens.
	 */
	public const TEXT_DOMAIN_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

	/**
	 * A plugin-relative folder: plain names joined by `/`.
	 */
	public const ROOT_PATTERN = '/^(?!\.{1,2}(?:\/|$))[A-Za-z0-9_-][A-Za-z0-9._-]*(?:\/(?!\.{1,2}(?:\/|$))[A-Za-z0-9_-][A-Za-z0-9._-]*)*$/';

	/**
	 * A text domain read back: letters, digits, `_`, `.` and `-`.
	 * It accepts an older plugin's domain and rejects anything that ends a PHP string.
	 */
	private const SAFE_TEXT_DOMAIN_PATTERN = '/^[A-Za-z0-9_.-]+$/';

	/**
	 * Check whether a project has already been initialized.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return bool True when `zestry.json` already exists there.
	 */
	public function exists( string $plugin_root ): bool {
		return \is_file( $this->get_path( $plugin_root ) );
	}

	/**
	 * Read a project's `zestry.json`.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * Every value is checked as it is read, as `init` checked it before
	 * writing: the namespace and text domain are written into copied PHP
	 * source, and the root decides where the copy goes.
	 *
	 * @return array{namespace: string, root: string, text_domain: string|null} The stored namespace, copy-destination root, and text domain.
	 * @throws \RuntimeException When the file is missing or malformed, or a value is not one `init` writes.
	 */
	public function read( string $plugin_root ): array {
		$path = $this->get_path( $plugin_root );

		if ( ! \is_file( $path ) ) {
			throw new \RuntimeException( 'zestry.json does not exist: ' . \esc_html( $path ) . '. Run `wp zt init` first.' );
		}

		$content = \file_get_contents( $path );
		$config  = false === $content ? null : \json_decode( $content, true );

		if ( ! \is_array( $config ) || ! isset( $config['namespace'] ) || ! \is_string( $config['namespace'] ) ) {
			throw new \RuntimeException( 'zestry.json is malformed: ' . \esc_html( $path ) );
		}

		$text_domain = $config['text_domain'] ?? null;
		$root        = $config['root'] ?? null;
		$values      = array(
			'namespace'   => $config['namespace'],
			// `init` always writes {@see ROOT}. Read back rather than assumed, so
			// a plugin that moved its classes by hand is still read correctly.
			'root'        => \is_string( $root ) && '' !== $root ? $root : self::ROOT,
			'text_domain' => \is_string( $text_domain ) ? $text_domain : null,
		);

		$this->assert_valid( $values['namespace'], $values['root'], $values['text_domain'] );

		return $values;
	}

	/**
	 * Write a project's `zestry.json`.
	 *
	 * @param string      $plugin_root       Absolute path to the consuming plugin's root.
	 * @param string      $target_namespace  The namespace the copied source was rewritten to.
	 * @param string      $root              The plugin-relative directory the source was copied into.
	 * @param string|null $target_text_domain The text domain the copied source's translation calls were rewritten to, or null if not configured.
	 * @return void
	 * @throws \RuntimeException When a value is not one `init` accepts, or the file cannot be written.
	 */
	public function write( string $plugin_root, string $target_namespace, string $root, ?string $target_text_domain = null ): void {
		$this->assert_valid( $target_namespace, $root, $target_text_domain );

		$path    = $this->get_path( $plugin_root );
		$content = \json_encode(
			array(
				'namespace'   => $target_namespace,
				'root'        => $root,
				'text_domain' => $target_text_domain,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);

		if ( false === $content || false === \file_put_contents( $path, $content ) ) {
			throw new \RuntimeException( 'Failed to write zestry.json: ' . \esc_html( $path ) );
		}
	}

	/**
	 * Refuse a value `init` would not have written.
	 *
	 * @param string      $target_namespace   The namespace.
	 * @param string      $root               The plugin-relative folder.
	 * @param string|null $target_text_domain The text domain, if any.
	 * @return void
	 * @throws \RuntimeException When a value does not fit.
	 */
	private function assert_valid( string $target_namespace, string $root, ?string $target_text_domain ): void {
		$problems = array();

		if ( 1 !== \preg_match( self::NAMESPACE_PATTERN, $target_namespace ) ) {
			$problems[] = \sprintf( 'namespace "%s" is not a PHP namespace', $target_namespace );
		}

		if ( 1 !== \preg_match( self::ROOT_PATTERN, $root ) ) {
			$problems[] = \sprintf( 'root "%s" is not a folder inside the plugin', $root );
		}

		if ( null !== $target_text_domain && 1 !== \preg_match( self::SAFE_TEXT_DOMAIN_PATTERN, $target_text_domain ) ) {
			$problems[] = \sprintf( 'text_domain "%s" holds characters other than letters, digits, _, . and -', $target_text_domain );
		}

		if ( array() !== $problems ) {
			throw new \RuntimeException( \esc_html( 'zestry.json: ' . \implode( '; ', $problems ) . '. Correct the value, then run the command again.' ) );
		}
	}

	/**
	 * Build the absolute path to a project's `zestry.json`.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string The absolute `zestry.json` path.
	 */
	private function get_path( string $plugin_root ): string {
		return \rtrim( $plugin_root, '/\\' ) . '/zestry.json';
	}
}
