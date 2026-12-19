<?php

/**
 * DevTools command: `wp zt make ability`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\StubRenderer;

/**
 * `wp zt make ability <name>`: generates an ability for the Abilities API.
 */
final class MakeAbility extends MakeCommand {

	/**
	 * Generate an ability.
	 *
	 * Writes a file into the plugin's `resources/abilities/` directory, where the
	 * Abilities module discovers it. The filename becomes the ability's name.
	 * `create-order` registers as `{plugin-slug}/create-order`.
	 *
	 * The ability is reachable over the REST API, and offered to any MCP adapter
	 * on the site. An MCP adapter is what lets an AI agent call abilities.
	 *
	 * WordPress matches both halves of that name against `^[a-z0-9-]+$` and
	 * refuses anything else. The command writes a name outside that pattern as
	 * the one WordPress accepts and says what it wrote. `create_order` lands as
	 * `resources/abilities/create-order.php`.
	 *
	 * `handle()` throws until you write it.
	 *
	 * > [!IMPORTANT]
	 * > **`effect()` and `is_public()` in the generated file are placeholders to
	 * > revisit.** They return `Effect::Read` and `false`: a read-only ability
	 * > that nothing outside your PHP can call. An ability that writes must say
	 * > so, or WordPress answers its POST, PUT or DELETE request with a 405.
	 *
	 * The file comments both methods with what to weigh.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The ability's local name, in kebab-case, e.g. `create-order`.
	 *
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--yes]
	 * : Skip every prompt: overwrite an existing file, and add the `abilities`
	 * module when the plugin has none.
	 *
	 * [--layer=<name>]
	 * : Write the ability into a layer's folder instead, such as
	 * `extras/resources/abilities/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate resources/abilities/create-order.php.
	 *     $ wp zt make ability create-order
	 *     Success: Created resources/abilities/create-order.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\Abilities\Ability';
	}

	protected function get_stub(): string {
		return 'ability.php.stub';
	}

	/**
	 * The name WordPress will accept, which is not always the one given.
	 *
	 * @param string $name The local name given on the command line.
	 * @return string
	 */
	protected function normalize_name( string $name ): string {
		return $this->with( StubRenderer::class )->to_slug( $name );
	}

	/**
	 * @return string
	 */
	protected function get_name_constraint(): string {
		return 'an ability name is `{plugin-slug}/{name}`, and WordPress matches both halves against `^[a-z0-9-]+$` and refuses anything else.';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/abilities';
	}

	public static function get_type(): string {
		return 'ability';
	}
}
