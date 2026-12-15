<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (c) Zestry
// Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit

/**
 * Cookie API: Cookie module
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * Reads and writes this plugin's cookies, every one of them encrypted.
 *
 * Every name is prefixed with your plugin slug, so `set( 'seen_tour', '1' )`
 * writes `acme_plugin_seen_tour` and cannot collide with WordPress's own cookies
 * or another plugin's. {@see get_cookie_name()} hands back the full name for the
 * places you need it verbatim -- JavaScript, or a caching plugin's exclusion list.
 *
 * The defaults are the safe ones: `HttpOnly`, `Secure` whenever the site is on
 * HTTPS, and `SameSite=Lax`, which is what lets a cookie survive the redirect
 * that follows a form post.
 *
 * Every value is sealed before it is sent: the browser holds ciphertext, so it
 * can neither read a value nor change it unnoticed, and a cookie that was
 * edited, written by hand or sealed under old salts reads as absent. Three
 * pairs, differing only in what they hold:
 *
 * | Write | Read | Holds |
 * |---|---|---|
 * | {@see set()} | {@see get()} | a string |
 * | {@see set_encrypted()} | {@see get_encrypted()} | any value, which comes back as itself |
 * | {@see set_flash()} | {@see get_flash()} | the same, for exactly one more request |
 *
 * None of them is readable from JavaScript: they are `HttpOnly`, and a script
 * could not open the seal anyway. A value your script needs goes into the page
 * with `wp_add_inline_script()`.
 *
 * @example Reading and writing
 * A lifetime of `0` is a session cookie, gone when the browser closes.
 *
 * ```
 * $cookies = $plugin->get( Cookie::class );
 *
 * $cookies->set( 'seen_tour', '1', WEEK_IN_SECONDS );
 *
 * if ( '1' === $cookies->get( 'seen_tour' ) ) {
 *     return;
 * }
 *
 * $cookies->forget( 'seen_tour' );
 * ```
 *
 * @example Storing something structured
 * Serialized and encrypted on the way out, decrypted and restored on the way
 * back, so an array survives the round trip and the browser sees ciphertext.
 *
 * ```
 * $cookies->set_encrypted( 'cart', array( 'items' => array( 12, 40 ) ), DAY_IN_SECONDS );
 *
 * $cart = $cookies->get_encrypted( 'cart', array( 'items' => array() ) );
 * ```
 *
 * @example Carrying a notice across a redirect
 * A form handler redirects because the browser's current request is still the
 * POST -- a refresh resubmits it. But the redirect throws away everything the
 * handler knew, which is why a saved page so often comes back with `?updated=1`
 * in the URL: a query argument is the crude way to say one thing survived. It is
 * also bookmarkable, so the notice reappears on every refresh, for a save that
 * happened once.
 *
 * {@see set_flash()} is the less crude way. The value survives exactly one
 * request, is read once, and never reaches the URL.
 *
 * ```
 * public function handle_submit(): void {
 *     $this->with( Options::class )->set( 'threshold', $this->threshold );
 *
 *     $this->with( Cookie::class )->set_flash( array( 'saved' => __( 'Settings saved.', 'acme-plugin' ) ) );
 *
 *     wp_safe_redirect( $this->get_page_url() );
 *     exit;
 * }
 *
 * public function render(): void {
 *     $this->view( 'admin-pages/settings', array(
 *         'notice' => $this->get_flash( array() )['saved'] ?? '',
 *     ) );
 * }
 * ```
 *
 * {@see \Zestry\WPToolkit\Modules\AdminPages\AdminPage::set_flash()} and `get_flash()`
 * are the two-line version of this for a page, and need no wiring at all.
 *
 * > [!IMPORTANT]
 * > Encryption stops the browser reading or forging the contents, and does
 * > nothing about size: browsers cap a cookie near 4 KB and drop a longer one
 * > without saying so, and sealing adds about a third. {@see set_flash()}
 * > handles that for you by moving a large payload into a transient.
 * > {@see set()} and {@see set_encrypted()} cannot -- a cookie's lifetime is
 * > yours to choose and a transient could not honour it -- so they refuse and
 * > say so, past {@see MAX_COOKIE_BYTES}.
 *
 * @rationale
 * The payload lives in the cookie, keyed by the cookie rather than by the
 * current user -- so a visitor who is not logged in, the case with no admin
 * notice API at all, is served the same way, and no table grows from traffic
 * that never comes back for its notice. A flash past {@see MAX_COOKIE_BYTES}
 * falls back to a transient with an unguessable id in the cookie; the
 * discriminator is a single leading character, so which of the two a cookie
 * holds is readable without a second cookie or a length heuristic.
 *
 * `sodium_crypto_secretbox()` does the work: authenticated encryption, so one
 * primitive covers both secrecy and tampering. It is always available --
 * WordPress loads `sodium_compat` from `compat.php` when the extension is not
 * -- which is what makes it preferable to an OpenSSL path that would need a
 * fallback anyway. Signing alone is not enough: a serialized payload the browser
 * can read is one that will eventually carry something private.
 *
 * Every cookie, not only the ones a caller asks to protect: a plain one is
 * a value the browser can forge, and the reader of `get( 'role' )` is not the
 * person who decided whether it needed protecting. It costs a third more bytes
 * and nothing else, since a cookie this module writes was never readable from
 * JavaScript anyway.
 *
 * A flash seals its own expiry with its contents, because a browser is the only
 * thing that enforces a cookie's: a copied cookie replayed later would
 * otherwise open until the salts rotate.
 *
 * The key is derived per plugin, so two plugins built with this toolkit on one
 * site cannot read each other's cookies, and rotating the site's salts
 * invalidates every outstanding value. It is also derived per kind of value
 * and per cookie name, so a value opens only as what it was sealed as.
 *
 * `maybe_serialize()` rather than `json_encode()`, so an object survives instead
 * of flattening to an array. `maybe_unserialize()` on untrusted input would be
 * an object-injection hole; the authentication is what makes it safe here, since
 * only what `set_encrypted()` or `set_flash()` serialized ever reaches it. The
 * per-kind key is what holds that: with one key for everything, a string a
 * visitor chose and `set()` sealed could be copied into a cookie
 * `get_encrypted()` reads, and unserialized.
 */
class Cookie extends Module {

	/**
	 * How long a flashed value waits to be read, in seconds.
	 *
	 * Long enough for the redirect that follows a form post, short enough that an
	 * abandoned one is not still arriving on every request an hour later.
	 *
	 * @var int
	 */
	public const FLASH_TTL = 30;

	/**
	 * The cookie a flashed value travels in.
	 *
	 * @var string
	 */
	public const FLASH_COOKIE = 'flash';

	/**
	 * The largest value this will ask a browser to hold, in bytes.
	 *
	 * Measured on the encoded cookie value, after the nonce, the authentication tag
	 * and Base64 have all had their share, so it is the number the browser is
	 * actually asked to store. The real cap is near 4096 including the name and the
	 * attributes; the rest is headroom.
	 *
	 * {@see set_flash()} treats this as the point where it moves the payload into a
	 * transient instead. {@see set_encrypted()} treats it as a limit and says so,
	 * since a cookie's lifetime is the caller's and a transient could not honour it.
	 *
	 * @var int
	 */
	public const MAX_COOKIE_BYTES = 3072;

	/**
	 * Marks a flash cookie carrying its own payload.
	 *
	 * @var string
	 */
	private const INLINE_PREFIX = 'v';

	/**
	 * Marks a flash cookie carrying the id of a payload held in a transient.
	 *
	 * @var string
	 */
	private const STORED_PREFIX = 't';

	/**
	 * What a value was sealed as, mixed into its key: a string from set().
	 *
	 * @var string
	 */
	private const KIND_TEXT = 'text';

	/**
	 * What a value was sealed as: anything, serialized, from set_encrypted().
	 *
	 * @var string
	 */
	private const KIND_VALUE = 'value';

	/**
	 * What a value was sealed as: a flash carrying its own payload.
	 *
	 * @var string
	 */
	private const KIND_FLASH = 'flash';

	/**
	 * What a value was sealed as: a flash carrying the id of a stored payload.
	 *
	 * @var string
	 */
	private const KIND_FLASH_ID = 'flash-id';

	/**
	 * What a value was sealed as: a flash payload stored in a transient.
	 *
	 * @var string
	 */
	private const KIND_FLASH_STORED = 'flash-stored';

	/**
	 * Read one of this plugin's cookies.
	 *
	 * Only a value {@see set()} wrote comes back. A cookie edited in the browser,
	 * written by hand or left from before the salts were rotated does not
	 * authenticate, and reads exactly as an absent one.
	 *
	 * @param string      $name     The local name, without the plugin prefix.
	 * @param string|null $fallback Returned when there is nothing to read.
	 * @return string|null The value, or the fallback.
	 */
	public function get( string $name, ?string $fallback = null ): ?string {
		return $this->open( $this->get_raw( $name ), $this->get_context( self::KIND_TEXT, $name ) ) ?? $fallback;
	}

	/**
	 * Whether the browser sent one of this plugin's cookies, intact.
	 *
	 * The way to tell an empty string apart from an absent cookie, which
	 * {@see get()} reports the same when its fallback is null. A cookie that does
	 * not authenticate counts as absent here too.
	 *
	 * @param string $name The local name, without the plugin prefix.
	 * @return bool
	 */
	public function has( string $name ): bool {
		$raw = $this->get_raw( $name );

		return null !== $this->open( $raw, $this->get_context( self::KIND_TEXT, $name ) )
			|| null !== $this->open( $raw, $this->get_context( self::KIND_VALUE, $name ) );
	}

	/**
	 * Write one of this plugin's cookies, encrypted.
	 *
	 * The browser holds ciphertext, so it can neither read the value nor change
	 * it unnoticed. To hand a value to your JavaScript, print it into the page
	 * with `wp_add_inline_script()` instead: the cookie itself is `HttpOnly`, so
	 * no script could read it anyway.
	 *
	 * The value is also put into `$_COOKIE`, so the rest of *this* request reads it
	 * back -- PHP's own `setcookie()` does not, which is a reliable half hour of
	 * debugging for anyone who has not met it before.
	 *
	 * @param string $name     The local name, without the plugin prefix.
	 * @param string $value    What to store.
	 * @param int    $lifetime Seconds from now; 0 for a session cookie.
	 * @return bool Whether the header was sent.
	 */
	public function set( string $name, string $value, int $lifetime = 0 ): bool {
		return $this->write_sealed( __METHOD__, $name, $value, $lifetime, self::KIND_TEXT );
	}

	/**
	 * Delete one of this plugin's cookies.
	 *
	 * @param string $name The local name, without the plugin prefix.
	 * @return bool Whether the header was sent.
	 */
	public function forget( string $name ): bool {
		$full = $this->get_cookie_name( $name );

		unset( $_COOKIE[ $full ] );

		// A cookie is deleted by being re-sent with a time already past.
		return $this->send( $full, '', \time() - \YEAR_IN_SECONDS );
	}

	/**
	 * Store any value, serialized and encrypted.
	 *
	 * {@see set()} for a value that is not a string: an array or an object
	 * arrives back as itself rather than as a string.
	 *
	 * @param mixed  $value    Anything `maybe_serialize()` can represent.
	 * @param string $name     The local name, without the plugin prefix.
	 * @param int    $lifetime Seconds from now; 0 for a session cookie.
	 * @return bool Whether the header was sent.
	 */
	public function set_encrypted( string $name, mixed $value, int $lifetime = 0 ): bool {
		return $this->write_sealed( __METHOD__, $name, (string) \maybe_serialize( $value ), $lifetime, self::KIND_VALUE );
	}

	/**
	 * Read a value written by {@see set_encrypted()}.
	 *
	 * A value that does not authenticate is discarded exactly as an absent one is,
	 * and silently: a cookie the browser truncated, a cookie left over from before
	 * the salts were rotated, and a cookie somebody edited are one event from here,
	 * and none of them is a developer's mistake to warn about.
	 *
	 * @param string $name     The local name, without the plugin prefix.
	 * @param mixed  $fallback Returned when there is nothing to read.
	 * @return mixed The stored value, or the fallback.
	 */
	public function get_encrypted( string $name, mixed $fallback = null ): mixed {
		$plain = $this->open( $this->get_raw( $name ), $this->get_context( self::KIND_VALUE, $name ) );

		return null === $plain ? $fallback : \maybe_unserialize( $plain );
	}

	/**
	 * Store a value for the next request only.
	 *
	 * Survives exactly one redirect, encrypted like {@see set_encrypted()}, and
	 * nothing of it reaches the URL. Its expiry is sealed in with it, so a
	 * copied cookie replayed after {@see FLASH_TTL} is refused here, not only
	 * dropped by a browser that honours the cookie's own expiry.
	 *
	 * @param mixed  $value Anything `maybe_serialize()` can represent.
	 * @param string $name  The cookie to travel in, when one flash is not enough.
	 * @return bool Whether the header was sent.
	 */
	public function set_flash( mixed $value, string $name = self::FLASH_COOKIE ): bool {
		$plain   = (string) \maybe_serialize( $value );
		$expires = \time() + self::FLASH_TTL;
		$sealed  = $this->encrypt( $expires . ':' . $plain, $this->get_context( self::KIND_FLASH, $name ) );

		// Small enough to travel in the cookie, which is almost every flash: a
		// notice, a count, a handful of names. No database, no cleanup.
		if ( \strlen( $sealed ) + 1 <= self::MAX_COOKIE_BYTES ) {
			return $this->put( $name, self::INLINE_PREFIX . $sealed, self::FLASH_TTL );
		}

		/*
		 * Too big for a cookie, so the cookie carries an unguessable id and the
		 * payload waits in a transient -- still sealed, so the row is opaque too.
		 * The transient expires on its own, which is why this is worth doing for a
		 * flash and not for set_encrypted(): a flash already has a lifetime measured
		 * in seconds, where a cookie's is the caller's to choose and a transient
		 * could not honour it. The id is sealed with the same expiry, so this cookie
		 * is no more replayable than the inline one.
		 */
		$id = \wp_generate_password( 20, false );

		$this->with( Transients::class )->set( self::STORED_PREFIX . $id, $this->encrypt( $plain, $this->get_context( self::KIND_FLASH_STORED, $name ) . ':' . $id ), self::FLASH_TTL );

		return $this->put( $name, self::STORED_PREFIX . $this->encrypt( $expires . ':' . $id, $this->get_context( self::KIND_FLASH_ID, $name ) ), self::FLASH_TTL );
	}

	/**
	 * Take a flashed value, which can be read only once.
	 *
	 * The second call returns the fallback: reading deletes the cookie, so a
	 * refresh does not show a notice again for something that already happened.
	 * WordPress's own `get_settings_errors()` consumes its transient the same way.
	 *
	 * Deleting a cookie means sending one, so call this before anything is echoed.
	 * Past that the value still reads once, and the cookie lapses on its own
	 * {@see FLASH_TTL} instead of being cleared outright. An
	 * {@see \Zestry\WPToolkit\Modules\AdminPages\AdminPage} has this handled: its own
	 * `get_flash()` reads a value the module took while headers were still open.
	 *
	 * @param mixed  $fallback Returned when nothing was flashed.
	 * @param string $name     The cookie it travelled in.
	 * @return mixed The flashed value, or the fallback.
	 */
	public function get_flash( mixed $fallback = null, string $name = self::FLASH_COOKIE ): mixed {
		$carried = $this->get_raw( $name );

		if ( null === $carried ) {
			return $fallback;
		}

		/*
		 * Read once whatever the outcome, so a value that fails below is not
		 * re-checked on every request until it expires. Dropping it from $_COOKIE
		 * is what makes that true for this request; deleting it in the browser is
		 * a header, so it is only attempted while one can still be sent. Past that
		 * the cookie lapses on its own FLASH_TTL instead -- a short window, and
		 * nothing a caller reading a flash could have done differently.
		 */
		unset( $_COOKIE[ $this->get_cookie_name( $name ) ] );

		if ( ! \headers_sent() ) {
			$this->forget( $name );
		}

		$kind = \substr( $carried, 0, 1 );

		// Neither shape: a cookie from before this scheme, or one somebody wrote.
		if ( self::INLINE_PREFIX !== $kind && self::STORED_PREFIX !== $kind ) {
			return $fallback;
		}

		// Null for a forged value, a value sealed as anything but this, and one
		// whose time has passed.
		$content = $this->open_unexpired( \substr( $carried, 1 ), $this->get_context( self::INLINE_PREFIX === $kind ? self::KIND_FLASH : self::KIND_FLASH_ID, $name ) );

		if ( null === $content ) {
			return $fallback;
		}

		if ( self::STORED_PREFIX === $kind ) {
			$key     = self::STORED_PREFIX . $content;
			$content = $this->open( (string) $this->with( Transients::class )->get( $key, '' ), $this->get_context( self::KIND_FLASH_STORED, $name ) . ':' . $content );

			$this->with( Transients::class )->delete( $key );
		}

		return null === $content ? $fallback : \maybe_unserialize( $content );
	}

	/**
	 * The full name a cookie is stored under.
	 *
	 * Your slug joined to the local name with `_`, the separator WordPress uses for
	 * its own cookies. Reach for this wherever the name is needed outside PHP --
	 * reading it in JavaScript, or naming it in a caching plugin's exclusion list.
	 *
	 * @param string $name The local name.
	 * @return string The full cookie name.
	 */
	public function get_cookie_name( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name, '_' );
	}

	/**
	 * What a value is sealed as: its kind, and the cookie it travels in.
	 *
	 * Mixed into the key, so a value opens only as what it was sealed as. One
	 * key for everything let a value move: a string from set(), which a caller
	 * may choose, could be copied into a cookie get_encrypted() unserializes.
	 *
	 * @param string $kind One of the KIND_* constants.
	 * @param string $name The local name, without the plugin prefix.
	 * @return string
	 */
	private function get_context( string $kind, string $name ): string {
		return $kind . ':' . $this->get_cookie_name( $name );
	}

	/**
	 * The cookie as the browser sent it, before anything is checked.
	 *
	 * @param string $name The local name, without the plugin prefix.
	 * @return string|null The raw value, or null when there is none.
	 */
	private function get_raw( string $name ): ?string {
		$full = $this->get_cookie_name( $name );

		if ( ! isset( $_COOKIE[ $full ] ) ) {
			return null;
		}

		/*
		 * Slashed on the way in like every other superglobal. Deliberately not
		 * sanitised beyond that: a sealed value has to arrive byte for byte or it
		 * will not authenticate, so sanitising here would turn every tampered
		 * cookie and every intact one into the same unreadable thing. Opening it
		 * is the check.
		 */
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return \wp_unslash( $_COOKIE[ $full ] );
		// phpcs:enable
	}

	/**
	 * Store a value as it is, already sealed, in this request and the browser.
	 *
	 * @param string $name     The local name, without the plugin prefix.
	 * @param string $raw      The cookie value, exactly as it is to be sent.
	 * @param int    $lifetime Seconds from now; 0 for a session cookie.
	 * @return bool Whether the header was sent.
	 */
	private function put( string $name, string $raw, int $lifetime ): bool {
		$full = $this->get_cookie_name( $name );

		$_COOKIE[ $full ] = $raw;

		return $this->send( $full, $raw, 0 === $lifetime ? 0 : \time() + $lifetime );
	}

	/**
	 * Seal a value and write it, unless the result is too big to be kept.
	 *
	 * A browser drops an oversized cookie without saying so, and sealing adds
	 * about a third and 40 bytes, so the limit is checked on what is sent.
	 *
	 * @param string $method   The public method asked, for the notice.
	 * @param string $name     The local name, without the plugin prefix.
	 * @param string $plain    What to seal.
	 * @param int    $lifetime Seconds from now; 0 for a session cookie.
	 * @param string $kind     What the value is sealed as, one of the KIND_* constants.
	 * @return bool Whether the header was sent.
	 */
	private function write_sealed( string $method, string $name, string $plain, int $lifetime, string $kind ): bool {
		$sealed = $this->encrypt( $plain, $this->get_context( $kind, $name ) );

		if ( \strlen( $sealed ) > self::MAX_COOKIE_BYTES ) {
			\_doing_it_wrong(
				\esc_html( $method ),
				\esc_html(
					\sprintf(
						/* translators: 1: encrypted size in bytes, 2: the maximum in bytes. */
						\__( 'The encrypted value is %1$d bytes, over the %2$d a cookie can carry, and the browser would drop it without saying so. Store an identifier and read the rest back from where it already lives.', 'zestry-toolkit' ),
						\strlen( $sealed ),
						self::MAX_COOKIE_BYTES
					)
				),
				'1.0.0'
			);

			return false;
		}

		return $this->put( $name, $sealed, $lifetime );
	}

	/**
	 * Open a sealed value, treating nothing at all the same as a forged one.
	 *
	 * @param string|null $sealed  The raw cookie value.
	 * @param string      $context What it must have been sealed as, from get_context().
	 * @return string|null The plaintext, or null.
	 */
	private function open( ?string $sealed, string $context ): ?string {
		return null === $sealed || '' === $sealed ? null : $this->decrypt( $sealed, $context );
	}

	/**
	 * Open a value sealed with its expiry, and refuse it once that has passed.
	 *
	 * @param string $sealed  The sealed `{expires}:{content}`.
	 * @param string $context What it must have been sealed as, from get_context().
	 * @return string|null The content, or null when it is forged, malformed or late.
	 */
	private function open_unexpired( string $sealed, string $context ): ?string {
		$plain = $this->open( $sealed, $context );
		$parts = null === $plain ? array() : \explode( ':', $plain, 2 );

		if ( 2 !== \count( $parts ) || ! \ctype_digit( $parts[0] ) || (int) $parts[0] < \time() ) {
			return null;
		}

		return $parts[1];
	}

	/**
	 * Seal a string so the browser can neither read nor alter it.
	 *
	 * @param string $plain   What to encrypt.
	 * @param string $context What it is sealed as, from get_context().
	 * @return string The nonce and ciphertext, Base64 encoded.
	 */
	private function encrypt( string $plain, string $context ): string {
		$key   = $this->get_key( $context );
		$nonce = \random_bytes( \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// The nonce is not a secret and has to come back to decrypt, so it rides in
		// front of the ciphertext. A fresh one per write is the whole requirement.
		$sealed = $nonce . \sodium_crypto_secretbox( $plain, $nonce, $key );

		\sodium_memzero( $key );

		return \base64_encode( $sealed );
	}

	/**
	 * Open a string sealed by {@see encrypt()}.
	 *
	 * @param string $sealed  The Base64 value from the cookie.
	 * @param string $context What it must have been sealed as, from get_context().
	 * @return string|null The plaintext, or null when it does not authenticate.
	 */
	private function decrypt( string $sealed, string $context ): ?string {
		$raw = \base64_decode( $sealed, true );

		if ( false === $raw || \strlen( $raw ) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$key   = $this->get_key( $context );
		$nonce = \substr( $raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// False on any tampering, truncation or a key that no longer matches --
		// sodium makes no distinction between them, and neither does the caller.
		$plain = \sodium_crypto_secretbox_open(
			\substr( $raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$nonce,
			$key
		);

		\sodium_memzero( $key );

		return false === $plain ? null : $plain;
	}

	/**
	 * The encryption key for one kind of value in one cookie.
	 *
	 * Derived from the site's own salts and this plugin's slug, so nothing has to
	 * be generated, stored or rotated by hand -- and two plugins built with this
	 * toolkit on one site cannot read each other's cookies. Rotating the salts
	 * invalidates every outstanding value, which is what rotating them is for.
	 *
	 * The context makes it a different key for every kind of value and every
	 * cookie, so a value sealed as one opens as nothing else.
	 *
	 * @param string $context What the value is sealed as, from get_context().
	 * @return string A 32-byte key.
	 */
	private function get_key( string $context ): string {
		return \sodium_crypto_generichash(
			$this->get_plugin()->get_slug() . "\0" . $context,
			\substr( \wp_salt( 'secure_auth' ), 0, \SODIUM_CRYPTO_GENERICHASH_KEYBYTES_MAX ),
			\SODIUM_CRYPTO_SECRETBOX_KEYBYTES
		);
	}

	/**
	 * Send one cookie header, or say why it could not be sent.
	 *
	 * @param string $full    The full cookie name.
	 * @param string $value   What to store.
	 * @param int    $expires A Unix timestamp, or 0 for a session cookie.
	 * @return bool Whether the header was sent.
	 */
	private function send( string $full, string $value, int $expires ): bool {
		if ( \headers_sent() ) {
			/*
			 * Not thrown: the value is already in $_COOKIE, so this request behaves,
			 * and taking a site down over a notice would be worse than the notice
			 * going missing. But it is a mistake with no other symptom -- the cookie
			 * silently never reaches the browser -- so it says so where a developer
			 * will see it.
			 */
			\_doing_it_wrong(
				__METHOD__,
				\esc_html(
					\sprintf(
						/* translators: %s: cookie name. */
						\__( 'The cookie "%s" cannot be sent because output has already started. Write cookies before anything is echoed.', 'zestry-toolkit' ),
						$full
					)
				),
				'1.0.0'
			);

			return false;
		}

		return \setcookie(
			$full,
			$value,
			array(
				'expires'  => $expires,
				'path'     => \COOKIEPATH ? \COOKIEPATH : '/',
				'domain'   => \COOKIE_DOMAIN ? \COOKIE_DOMAIN : '',
				'secure'   => \is_ssl(),
				'httponly' => true,
				// Lax rather than Strict: Strict withholds the cookie on a navigation
				// that started off-site, which is exactly the redirect back from a
				// payment gateway or an identity provider.
				'samesite' => 'Lax',
			)
		);
	}
}
