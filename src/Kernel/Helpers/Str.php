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
 * Most methods spell a name the way its destination spells names. Most names
 * come from Laravel's `Str`, and three methods behave differently, as listed
 * below.
 *
 * All methods are static, so there is nothing to set up. Call `Str::kebab()`
 * directly.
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
 * `kebab()`, `snake()`, `camel()`, `pascal()` and `headline()` agree with each
 * other and with the names the toolkit derives from your filenames.
 * `XMLHttpRequest` becomes `xml-http-request`, not one word.
 *
 * Three methods differ from Laravel's on purpose:
 *
 * - An acronym stays whole. `snake( 'LaravelPHPFramework' )` gives
 *   `laravel_php_framework`, not `laravel_p_h_p_framework`.
 * - `headline()` is for identifiers, not sentences.
 * - `limit()` counts its suffix towards the limit and keeps whole words.
 */
final class Str {

	/**
	 * Returns the kebab-case spelling, such as `send-invoice`.
	 *
	 * It calls WordPress's `_wp_to_kebab_case()`, which splits a name into words.
	 * The toolkit turns filenames into ability and command names this way.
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
	 * Pass an identifier: a filename, a slug or a key. Use it for identifiers, not
	 * prose: `jefFErson` becomes `Jef F Erson`.
	 *
	 * For prose, use `mb_convert_case( $value, MB_CASE_TITLE, 'UTF-8' )`.
	 *
	 * Do not show a derived label to users. Write a label with `__()` instead.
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
	 * 2. It splits words before a capital, so `SendInvoice` comes apart into two words.
	 * 3. It lowercases, and turns every run of other characters into one dash.
	 * 4. It trims dashes from both ends.
	 *
	 * A valid slug comes back unchanged.
	 *
	 * This method loses characters, unlike the other case methods. Use it only for
	 * names that must be ASCII, such as a block name.
	 *
	 * @param string $value     Any spelling.
	 * @param string $separator What replaces a dash. Default `-`.
	 * @return string
	 */
	public static function slug( string $value, string $separator = '-' ): string {
		// Transliterate first, so `Café` becomes `cafe` and does not lose its letter.
		$value = \remove_accents( $value );

		// Not kebab(): `_wp_to_kebab_case()` splits a digit from its letters, so a
		// valid slug such as `cf7-builder` would change. Only a capital starts a
		// word here: `aB` and `7B` split, and `XMLHttp` splits as `XML-Http`.
		$value   = (string) \preg_replace( array( '/([a-z0-9])([A-Z])/', '/([A-Z]+)([A-Z][a-z])/' ), '$1-$2', $value );
		$reduced = \trim( (string) \preg_replace( '/[^a-z0-9]+/', '-', \strtolower( $value ) ), '-' );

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
	 * @param string $value  The string to shorten.
	 * @param int    $limit  The most characters to return, suffix included.
	 * @param string $suffix Appended when the string had to be shortened.
	 * @return string
	 */
	public static function limit( string $value, int $limit, string $suffix = '…' ): string {
		if ( \mb_strlen( $value ) <= $limit ) {
			return $value;
		}

		$budget = $limit - \mb_strlen( $suffix );
		if ( $budget <= 0 ) {
			return \mb_substr( $suffix, 0, \max( 0, $limit ) );
		}

		$kept  = \mb_substr( $value, 0, $budget );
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
