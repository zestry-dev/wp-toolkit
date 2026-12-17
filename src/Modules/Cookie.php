<?php

/**
 * Cookie API: Cookie module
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

/**
 * Reads and writes this plugin's cookies, every one of them encrypted.
 *
 * Every cookie name starts with your plugin slug and an underscore.
 * `set( 'seen_tour', '1' )` writes the cookie `acme-plugin_seen_tour`, a name
 * that cannot collide with a WordPress cookie or another plugin's cookie.
 * {@see get_cookie_name()} returns the full name.
 *
 * Every cookie is sent with these attributes:
 *
 * - `HttpOnly`, so no script can read it. To hand a value to your script, print
 *   it into the page with `wp_add_inline_script()`.
 * - `Secure` whenever the site is on HTTPS.
 * - `SameSite=Lax`: the browser sends the cookie when someone arrives from
 *   another site, such as a payment page.
 *
 * Every value is encrypted before it is sent, so the browser can neither read
 * it nor change it. A cookie that was edited, written by hand or encrypted under
 * old salts reads as absent.
 *
 * | Write | Read | Holds |
 * |---|---|---|
 * | {@see set()} | {@see get()} | an array or an object as itself, anything else as text |
 * | {@see set_flash()} | {@see get_flash()} | the same, for the next request only |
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
 * An array is serialized and encrypted on the way out, and restored on the way
 * back. The browser sees only the encrypted value.
 *
 * ```
 * $cookies->set( 'cart', array( 'items' => array( 12, 40 ) ), DAY_IN_SECONDS );
 *
 * $cart = $cookies->get( 'cart', array( 'items' => array() ) );
 * ```
 *
 * @example Carrying a notice across a redirect
 * A form handler redirects after a POST, so a refresh does not submit the form
 * again. The redirect loses everything the handler knew.
 *
 * A `?updated=1` in the URL carries one fact across. It is bookmarkable, so the
 * notice shows again on every refresh.
 *
 * {@see set_flash()} carries a value to the next request, outside the URL.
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
 * do the same for an admin page, with no wiring.
 *
 * > [!CAUTION]
 * > **Never decide what someone may do from a cookie's value.** A copied cookie
 * > reads the same for any user, and on any site of a network, until the salts
 * > change. Check `current_user_can()` and `get_current_user_id()` instead.
 *
 * > [!IMPORTANT]
 * > **A cookie value is limited to {@see MAX_COOKIE_BYTES} once encrypted.**
 * > Browsers drop a cookie over about 4 KB without an error, and encryption adds
 * > about a third. {@see set()} refuses a larger value with a
 * > `_doing_it_wrong()` notice, and {@see set_flash()} moves it into a
 * > transient.
 *
 * @rationale
 * A flash travels in the cookie, not in a record per user. A visitor who is not
 * logged in gets one too, and a small flash writes nothing to the database.
 *
 * A flash over MAX_COOKIE_BYTES goes to a transient instead, and one leading
 * character tells the two forms apart. A request that never comes back leaves
 * that row until FLASH_TTL passes, so a stored payload is capped at
 * MAX_STORED_FLASH_BYTES.
 *
 * `sodium_crypto_secretbox()` both hides and authenticates a value. Signing
 * alone would leave it readable. WordPress loads `sodium_compat` when the
 * extension is missing, so no fallback is needed.
 *
 * Every cookie is encrypted, not only those a caller thinks sensitive. A plain
 * cookie can be forged, and the code that reads it cannot know whether it
 * needed protecting.
 *
 * A flash encrypts its own expiry, because only the browser enforces a cookie's
 * expiry. The key is derived per plugin, kind of value and cookie name. One
 * value cannot be decrypted as another.
 *
 * `maybe_serialize()` keeps an object intact, where `json_encode()` turns it into
 * an array.
 *
 * `maybe_unserialize()` is safe here because only a value this module encrypted
 * reaches it. `maybe_serialize()` also serializes text that looks serialized a
 * second time. Without the per-kind key, a string written by `set()` could be
 * copied into the flash cookie and unserialized.
 */
class Cookie extends Module {

	/**
	 * How long a flashed value waits to be read, in seconds.
	 *
	 * Long enough for the redirect after a form post. A flash nobody reads stops
	 * arriving after that.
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
	 * The largest cookie value this module asks a browser to keep, in bytes.
	 *
	 * The limit applies to the encoded value, after the nonce, the authentication
	 * tag and Base64 are added. Browsers keep about 4,096 bytes per cookie, counting
	 * the name and the attributes. The difference is headroom for those.
	 *
	 * {@see set_flash()} moves a larger payload into a transient. {@see set()}
	 * refuses a larger value with a `_doing_it_wrong()` notice. A transient could
	 * not keep the lifetime you chose for the cookie.
	 *
	 * @var int
	 */
	public const MAX_COOKIE_BYTES = 3072;

	/**
	 * The most payload bytes {@see set_flash()} keeps in a transient.
	 *
	 * A flash stored there is deleted when read. One that is never read stays until
	 * {@see FLASH_TTL} passes, so the size is capped. A larger flash is refused with a
	 * `_doing_it_wrong()` notice.
	 *
	 * @var int
	 */
	public const MAX_STORED_FLASH_BYTES = 65536;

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
	 * The kind mixed into the key of a value written by set().
	 *
	 * @var string
	 */
	private const KIND_VALUE = 'value';

	/**
	 * The kind mixed into the key of a flash that carries its own payload.
	 *
	 * @var string
	 */
	private const KIND_FLASH = 'flash';

	/**
	 * The kind mixed into the key of a flash carrying a stored payload's id.
	 *
	 * @var string
	 */
	private const KIND_FLASH_ID = 'flash-id';

	/**
	 * The kind mixed into the key of a flash payload stored in a transient.
	 *
	 * @var string
	 */
	private const KIND_FLASH_STORED = 'flash-stored';

	/**
	 * Read one of this plugin's cookies.
	 *
	 * Returns only a value that {@see set()} wrote. An array or an object comes
	 * back as itself. Any other value comes back as text: `5` as `"5"`, `true` as
	 * `"1"`, and `false` or `null` as `""`.
	 *
	 * A cookie that fails to decrypt returns the fallback, without a notice. That
	 * covers a cookie edited in the browser, written by hand, cut short, or written
	 * before the salts changed.
	 *
	 * @param string $name     The local name, without the plugin prefix.
	 * @param mixed  $fallback Returned when there is nothing to read.
	 * @return mixed The value, or the fallback.
	 *
	 * @rationale Sodium cannot tell these cases apart, and none is a coding mistake, so get() gives no notice.
	 */
	public function get( string $name, mixed $fallback = null ): mixed {
		$plain = $this->open( $this->get_raw( $name ), $this->get_context( self::KIND_VALUE, $name ) );

		return null === $plain ? $fallback : \maybe_unserialize( $plain );
	}

	/**
	 * Whether the browser sent one of this plugin's cookies, intact.
	 *
	 * It tells an empty value from an absent cookie. {@see get()} returns `""` for
	 * both when its fallback is `""`. A cookie that fails to decrypt counts as
	 * absent.
	 *
	 * @param string $name The local name, without the plugin prefix.
	 * @return bool
	 */
	public function has( string $name ): bool {
		return null !== $this->open( $this->get_raw( $name ), $this->get_context( self::KIND_VALUE, $name ) );
	}

	/**
	 * Write one of this plugin's cookies, encrypted.
	 *
	 * Takes any value `maybe_serialize()` can store. {@see get()} returns an array
	 * or an object as itself, and a number or a boolean as text.
	 *
	 * The value is also put into `$_COOKIE`, so the rest of this request reads it
	 * back. PHP's own `setcookie()` does not do that.
	 *
	 * @param string $name     The local name, without the plugin prefix.
	 * @param mixed  $value    What to store.
	 * @param int    $lifetime Seconds from now; 0 for a session cookie.
	 * @return bool Whether the header was sent.
	 */
	public function set( string $name, mixed $value, int $lifetime = 0 ): bool {
		return $this->write_sealed( __METHOD__, $name, (string) \maybe_serialize( $value ), $lifetime, self::KIND_VALUE );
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
	 * Store a value for the next request only.
	 *
	 * The value is encrypted like {@see set()}, and nothing of it reaches the URL.
	 * Its expiry is encrypted with it. A copied cookie sent back after
	 * {@see FLASH_TTL} returns nothing, even from a browser that ignores the
	 * cookie's own expiry.
	 *
	 * @param mixed  $value Anything `maybe_serialize()` can represent.
	 * @param string $name  The cookie to travel in, when one flash is not enough.
	 * @return bool Whether the header was sent. False for a payload over {@see MAX_STORED_FLASH_BYTES}.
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

		if ( \strlen( $plain ) > self::MAX_STORED_FLASH_BYTES ) {
			\_doing_it_wrong(
				__METHOD__,
				\esc_html(
					\sprintf(
						/* translators: 1: cookie name, 2: payload size in bytes, 3: the maximum in bytes. */
						\__( 'The flash %1$s is %2$d bytes, over the limit of %3$d bytes. Keep the data elsewhere and flash its identifier.', 'zestry-toolkit' ),
						$this->get_cookie_name( $name ),
						\strlen( $plain ),
						self::MAX_STORED_FLASH_BYTES
					)
				),
				'1.0.0'
			);

			return false;
		}

		/*
		 * Too large for a cookie: the cookie carries a random id, and the encrypted
		 * payload waits in a transient that expires after FLASH_TTL. The id is
		 * encrypted with the same expiry, so this cookie can be replayed no longer
		 * than an inline one.
		 */
		$id = \wp_generate_password( 20, false );

		$this->with( Transients::class )->set( self::STORED_PREFIX . $id, $this->encrypt( $plain, $this->get_context( self::KIND_FLASH_STORED, $name ) . ':' . $id ), self::FLASH_TTL );

		return $this->put( $name, self::STORED_PREFIX . $this->encrypt( $expires . ':' . $id, $this->get_context( self::KIND_FLASH_ID, $name ) ), self::FLASH_TTL );
	}

	/**
	 * Take a flashed value and delete it, so a refresh does not show it again.
	 *
	 * Call this before anything is echoed, since deleting a cookie sends a header.
	 * After output has started:
	 *
	 * - The cookie cannot be deleted. The next request returns the same flash
	 *   again until {@see FLASH_TTL} has passed.
	 * - A flash stored in a transient still reads once, because its transient is
	 *   deleted on the first read.
	 *
	 * An {@see \Zestry\WPToolkit\Modules\AdminPages\AdminPage} handles this for
	 * you. Its own `get_flash()` returns a value the module read while a header
	 * could still be sent.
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
		 * Removed before it is checked, so a flash that fails below is not checked
		 * again in this request. Deleting it in the browser needs a header. After
		 * output has started, the browser sends an inline flash again until FLASH_TTL.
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

		// Null for a forged value, a value encrypted as anything but this, and one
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
	 * The name is your slug, an underscore, then the local name. WordPress uses the
	 * underscore in its own cookie names too. The slug keeps its dashes:
	 * `acme-plugin` and `seen_tour` give `acme-plugin_seen_tour`.
	 *
	 * Use it wherever the name is needed outside PHP, such as a caching plugin's
	 * exclusion list.
	 *
	 * The local name holds letters, digits, `_` and `-`. PHP reads a `.` back as
	 * `_`, so such a cookie would never read. A space, `;` or `=` is not valid in
	 * a header.
	 *
	 * @param string $name The local name.
	 * @return string The full cookie name.
	 * @throws \InvalidArgumentException When the name holds any other character, or is empty.
	 */
	public function get_cookie_name( string $name ): string {
		if ( 1 !== \preg_match( '/^[A-Za-z0-9_-]+$/', $name ) ) {
			throw new \InvalidArgumentException(
				\esc_html(
					\sprintf(
						'The cookie name "%s" is not allowed. Use letters, digits, "_" and "-" only.',
						$name
					)
				)
			);
		}

		return $this->get_plugin()->get_namespaced_name( $name, '_' );
	}

	/**
	 * The key context of a value: its kind and the cookie it travels in.
	 *
	 * The context is mixed into the encryption key. A value then decrypts only as
	 * the kind it was written as, and only in its own cookie.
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

		// PHP makes `name[x]=…` an array, which no encrypted value is: it reads
		// as absent, like any other value that does not authenticate.
		if ( ! isset( $_COOKIE[ $full ] ) || ! \is_string( $_COOKIE[ $full ] ) ) {
			return null;
		}

		/*
		 * WordPress slashes every superglobal, so the value is unslashed here and
		 * not sanitized further. An encrypted value must arrive byte for byte to
		 * decrypt, and decrypting it is the check.
		 */
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return \wp_unslash( $_COOKIE[ $full ] );
		// phpcs:enable
	}

	/**
	 * Store an already encrypted value in this request and in the browser.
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
	 * Encrypt a value and write it, unless the result is too large to keep.
	 *
	 * A browser drops an oversized cookie without an error. Encryption adds about a
	 * third plus 40 bytes, so the limit is checked on the encrypted value.
	 *
	 * @param string $method   The public method asked, for the notice.
	 * @param string $name     The local name, without the plugin prefix.
	 * @param string $plain    What to encrypt.
	 * @param int    $lifetime Seconds from now; 0 for a session cookie.
	 * @param string $kind     What the value is encrypted as, one of the KIND_* constants.
	 * @return bool Whether the header was sent.
	 */
	private function write_sealed( string $method, string $name, string $plain, int $lifetime, string $kind ): bool {
		$sealed = $this->encrypt( $plain, $this->get_context( $kind, $name ) );

		if ( \strlen( $sealed ) > self::MAX_COOKIE_BYTES ) {
			\_doing_it_wrong(
				\esc_html( $method ),
				\esc_html(
					\sprintf(
						/* translators: 1: cookie name, 2: encrypted size in bytes, 3: the maximum in bytes. */
						\__( 'The cookie %1$s is %2$d bytes once encrypted, over the limit of %3$d bytes. Store an identifier in the cookie and keep the value elsewhere.', 'zestry-toolkit' ),
						$this->get_cookie_name( $name ),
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
	 * Decrypt a cookie value, returning null for a missing, empty or forged one.
	 *
	 * @param string|null $sealed  The raw cookie value.
	 * @param string      $context What it must have been encrypted as, from get_context().
	 * @return string|null The plaintext, or null.
	 */
	private function open( ?string $sealed, string $context ): ?string {
		return null === $sealed || '' === $sealed ? null : $this->decrypt( $sealed, $context );
	}

	/**
	 * Decrypt a value stored with its expiry, returning null once it has passed.
	 *
	 * @param string $sealed  The encrypted `{expires}:{content}`.
	 * @param string $context What it must have been encrypted as, from get_context().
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
	 * Encrypt a string so the browser can neither read nor change it.
	 *
	 * @param string $plain   What to encrypt.
	 * @param string $context What it is encrypted as, from get_context().
	 * @return string The nonce and ciphertext, Base64 encoded.
	 *
	 * @rationale No `sodium_memzero()` on the key, as WordPress core uses none.
	 * The salts it is derived from stay in memory for the whole request anyway.
	 * The `sodium_compat` version, loaded where the extension is missing, throws.
	 */
	private function encrypt( string $plain, string $context ): string {
		$key   = $this->get_key( $context );
		$nonce = \random_bytes( \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// The nonce is not a secret and has to come back to decrypt, so it rides in
		// front of the ciphertext. A fresh one per write is the whole requirement.
		$sealed = $nonce . \sodium_crypto_secretbox( $plain, $nonce, $key );

		return \base64_encode( $sealed );
	}

	/**
	 * Decrypt a string encrypted by {@see encrypt()}.
	 *
	 * @param string $sealed  The Base64 value from the cookie.
	 * @param string $context What it must have been encrypted as, from get_context().
	 * @return string|null The plaintext, or null when it does not authenticate.
	 */
	private function decrypt( string $sealed, string $context ): ?string {
		$raw = \base64_decode( $sealed, true );

		if ( false === $raw || \strlen( $raw ) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$key   = $this->get_key( $context );
		$nonce = \substr( $raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// False on tampering, truncation or a key that no longer matches. Sodium
		// does not tell them apart, and the caller does not need to.
		$plain = \sodium_crypto_secretbox_open(
			\substr( $raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$nonce,
			$key
		);

		return false === $plain ? null : $plain;
	}

	/**
	 * The encryption key for one kind of value in one cookie.
	 *
	 * The key comes from the site's salts and this plugin's slug. Nothing is
	 * generated, stored or rotated by hand.
	 *
	 * - Two plugins built with this toolkit on one site cannot read each other's
	 *   cookies.
	 * - Changing the secure-auth key (`SECURE_AUTH_KEY`) makes every cookie
	 *   written before unreadable.
	 * - Each kind of value and each cookie gets its own key. A value decrypts
	 *   only as what it was written as.
	 *
	 * @param string $context What the value is encrypted as, from get_context().
	 * @return string A 32-byte key.
	 */
	private function get_key( string $context ): string {
		return \sodium_crypto_generichash(
			$this->get_plugin()->get_slug() . "\0" . $context,
			// Hashed first: generichash wants a key of 16 to 64 bytes, and a salt of
			// any length gives one of 32.
			\hash( 'sha256', \wp_salt( 'secure_auth' ), true ),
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
			 * Not thrown: the value is already in $_COOKIE, so this request still
			 * works, and a missing notice is better than a site that is down. The
			 * cookie never reaches the browser and nothing else shows it, so the
			 * notice is the only sign.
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
