<?php

/**
 * Core API: Str
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Helpers;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;


/**
 * The string operations you would otherwise write out at every use.
 *
 * Most methods spell a name the way its destination spells names. The names are
 * Laravel's `Str` names, and the methods do the same things.
 *
 * Each method calls a WordPress function where one exists. `_wp_to_kebab_case()`
 * splits a name, `remove_accents()` transliterates, and `wp_trim_words()` trims
 * to whole words.
 *
 * The class is static, not a {@see \Zestry\WPToolkit\Kernel\Abstracts\Module}. Every
 * method is a pure function of its arguments, so there is nothing to configure
 * or inject.
 *
 * @example Spelling a name for where it is going
 * ```
 * use Acme\Plugin\Core\Kernel\Helpers\Str;
 *
 * Str::kebab( 'Send_Invoice' );     // 'send-invoice'  a filename, a hook
 * Str::snake( 'sendInvoice' );      // 'send_invoice'  a database column
 * Str::pascal( 'send-invoice' );    // 'SendInvoice'   a class name
 * Str::camel( 'send-invoice' );     // 'sendInvoice'   a JavaScript property
 * Str::headline( 'send-invoice' );  // 'Send Invoice'  a label
 * Str::slug( 'Café Menu' );         // 'cafe-menu'     an ability, a block, an npm scope
 * ```
 *
 * The five case methods call `_wp_to_kebab_case()` first. They agree with each
 * other and with the names the toolkit derives from your filenames.
 * `XMLHttpRequest` becomes `xml-http-request`, not one word.
 *
 * Three methods differ from Laravel's on purpose:
 *
 * - An acronym stays whole. `snake( 'LaravelPHPFramework' )` gives
 *   `laravel_php_framework`, not `laravel_p_h_p_framework`.
 * - `headline()` labels an identifier. Laravel's `title()`, which cases a whole
 *   sentence, has no counterpart here.
 * - `limit()` counts its suffix towards the limit and keeps whole words. Laravel
 *   appends the suffix after the limit and takes a flag for words.
 */
final class Str {

	/**
	 * Returns the kebab-case spelling, such as `send-invoice`.
	 *
	 * It calls WordPress's `_wp_to_kebab_case()`, which the other four case methods
	 * agree with. The toolkit spells a discovered filename, an ability and a
	 * command this way.
	 *
	 * @param string $value Any spelling.
	 * @return string
	 */
	public static function kebab( string $value ): string {
		return \_wp_to_kebab_case( $value );
	}

	/**
	 * Returns the snake_case spelling, such as `send_invoice`.
	 *
	 * Dashes become underscores, as in a database column or a hook name.
	 *
	 * @param string $value Any spelling.
	 * @return string
	 */
	public static function snake( string $value ): string {
		return \str_replace( '-', '_', \_wp_to_kebab_case( $value ) );
	}

	/**
	 * Returns the camelCase spelling, such as `sendInvoice`.
	 *
	 * The first word stays lowercase, as in a JavaScript property or a block
	 * attribute.
	 *
	 * @param string $value Any spelling.
	 * @return string
	 */
	public static function camel( string $value ): string {
		return \lcfirst( self::pascal( $value ) );
	}

	/**
	 * Returns the PascalCase spelling, such as `SendInvoice`.
	 *
	 * Every word starts uppercase, as in a class name.
	 *
	 * @param string $value Any spelling.
	 * @return string
	 */
	public static function pascal( string $value ): string {
		return \str_replace( ' ', '', self::headline( $value ) );
	}

	/**
	 * Returns a label such as `Send Invoice`, made from an identifier.
	 *
	 * Pass an identifier: a filename, a slug or a key. The method splits on a change
	 * of case to keep `XMLHttpRequest` readable. Prose with irregular capitals comes
	 * apart the same way: `jefFErson` becomes `Jef F Erson`.
	 *
	 * For prose, use `mb_convert_case( $value, MB_CASE_TITLE, 'UTF-8' )`.
	 *
	 * The result is a first guess at a title. Write a translated label for text that
	 * someone reads, because a label derived from a filename cannot be translated.
	 *
	 * @param string $value Any spelling.
	 * @return string
	 */
	public static function headline( string $value ): string {
		return \ucwords( \str_replace( '-', ' ', \_wp_to_kebab_case( $value ) ) );
	}

	/**
	 * Returns a spelling such as `send-invoice` that holds only `[a-z0-9-]`.
	 *
	 * The method works in this order:
	 *
	 * 1. It transliterates accents with `remove_accents()`.
	 * 2. It converts to kebab-case, so `SendInvoice` comes apart into two words.
	 * 3. It drops everything outside ASCII letters, digits and dashes.
	 * 4. It collapses runs of dashes and trims dashes from both ends.
	 *
	 * `kebab()` alone keeps accented and CJK letters, which an npm package name, a
	 * block name and an ability name refuse. `slug()` drops CJK letters, so
	 * `slug( '漢字' )` returns an empty string.
	 *
	 * This method loses characters, unlike the other five. Use it only where the
	 * destination publishes that character set as a rule.
	 *
	 * @param string $value Any spelling.
	 * @return string
	 */
	public static function slug( string $value, string $separator = '-' ): string {
		// Transliterate first, so `Café` becomes `cafe` and does not lose its letter.
		// Then kebab() finds the word boundaries, and the rest outside the set is dropped.
		$kebab   = self::kebab( \remove_accents( $value ) );
		$reduced = \trim( (string) \preg_replace( '/-+/', '-', (string) \preg_replace( '/[^a-z0-9-]/', '', $kebab ) ), '-' );

		return '-' === $separator ? $reduced : \str_replace( '-', $separator, $reduced );
	}

	/**
	 * Collapses every run of whitespace to one space and trims the ends.
	 *
	 * @param string $value The string to collapse.
	 * @return string
	 */
	public static function squish( string $value ): string {
		return \trim( (string) \preg_replace( '/\s+/u', ' ', $value ) );
	}

	/**
	 * Shortens a string to a length without cutting a word in half.
	 *
	 * The suffix counts towards the limit, so the result is never longer than the
	 * limit you pass. That matters for a column width or a meta description length.
	 *
	 * Laravel's `Str::limit()` appends its suffix after the limit and cuts mid-word
	 * by default. This method does neither.
	 *
	 * @param string $value  The string to shorten.
	 * @param int    $limit  The most characters to return, suffix included.
	 * @param string $suffix Appended when the string had to be shortened.
	 * @return string
	 */
	public static function limit( string $value, int $limit, string $suffix = '…' ): string {
		if ( \mb_strlen( $value ) <= $limit ) {
			return $value;
		}

		$kept  = \mb_substr( $value, 0, \max( 0, $limit - \mb_strlen( $suffix ) ) );
		$space = \mb_strrpos( $kept, ' ' );

		if ( false !== $space && $space > 0 ) {
			$kept = \mb_substr( $kept, 0, $space );
		}

		return \rtrim( $kept ) . $suffix;
	}

	/**
	 * Trims a string to whole words and appends a suffix when it cut.
	 *
	 * The method calls WordPress's `wp_trim_words()`, which strips tags and
	 * normalizes whitespace. Its budget is a count of words, where {@see limit()}
	 * counts characters.
	 *
	 * @param string $value  The text to trim.
	 * @param int    $words  How many words to keep.
	 * @param string $suffix Appended only when the text is longer than that.
	 * @return string
	 */
	public static function words( string $value, int $words = 100, string $suffix = '…' ): string {
		return \wp_trim_words( $value, $words, $suffix );
	}

	/**
	 * Joins path segments with exactly one separator between them.
	 *
	 * The method trims slashes from every segment before it joins them.
	 *
	 * - It does not matter which side carried a slash.
	 * - An empty segment adds nothing, so there is no doubled slash.
	 * - A leading slash on the first segment is kept, because it marks an absolute
	 *   path.
	 *
	 * ```
	 * Str::join_path( $plugin_root, 'views/', '/emails/receipt.php' );
	 * ```
	 *
	 * @param string ...$segments The pieces, in order.
	 * @return string The joined path.
	 */
	public static function join_path( string ...$segments ): string {
		$absolute = isset( $segments[0] ) && \str_starts_with( $segments[0], '/' );

		$parts = \array_filter(
			\array_map(
				static function ( string $segment ): string {
					return \trim( $segment, '/\\' );
				},
				$segments
			),
			'strlen'
		);

		return ( $absolute ? '/' : '' ) . \implode( '/', $parts );
	}
}
