<?php

/**
 * Abilities API: Effect enum
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Abilities;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * What running an ability does to the site.
 *
 * It tells WordPress which HTTP method `/run` accepts, and answers any other
 * method with `405`. It also tells an AI agent two things:
 *
 * - Whether it can call your ability without asking its user first.
 * - Whether a retry after a timeout is safe.
 *
 * | Effect   | What it means                        | `/run` accepts |
 * |----------|--------------------------------------|----------------|
 * | `Read`   | Changes nothing                      | `GET`          |
 * | `Create` | Adds something new each time         | `POST`         |
 * | `Update` | Repeating it gives the same result   | `POST`         |
 * | `Delete` | Removes something                    | `DELETE`       |
 *
 * `Create` and `Update` differ in one way. Calling `Create` twice does the
 * job twice. Examples:
 *
 * - "Add a comment" is a `Create`.
 * - "Publish a post" and "set the site title" are an `Update`.
 *
 * The method also decides where the input travels. It is always one `input`
 * parameter, never top-level arguments:
 *
 * - A `GET` or `DELETE` carries it in the query string, as
 *   `?input[order_id]=42&input[notify]=1`.
 * - A `POST` carries it in the JSON body, as `{ "input": { "order_id": 42 } }`.
 *
 * Do not send `?input={"a":1}`. WordPress refuses it with a 400, because a JSON
 * string in the query string is not an object. Use `?input[a]=1`.
 */
enum Effect: string {

	case Read   = 'read';
	case Create = 'create';
	case Update = 'update';
	case Delete = 'delete';

	/**
	 * The annotations WordPress records for this effect.
	 *
	 * Every case states all three annotations. WordPress reads an unstated
	 * annotation as false, which would make a read-only ability accept `POST` only.
	 *
	 * @return array<string, bool>
	 *
	 * @internal
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => self::Read === $this,
			'destructive' => self::Delete === $this,
			'idempotent'  => self::Create !== $this,
		);
	}

	/**
	 * The HTTP method `wp-abilities/v1/abilities/{ability}/run` will accept.
	 *
	 * WordPress derives this method from the annotations above and refuses every
	 * other method with `405`. A client has to send this one.
	 *
	 * @return string
	 */
	public function get_rest_method(): string {
		return match ( $this ) {
			self::Read   => 'GET',
			self::Delete => 'DELETE',
			default      => 'POST',
		};
	}
}
