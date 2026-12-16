<?php

/**
 * Devtool command: `wp zt make ability <name>`.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\StubRenderer;

return new class() extends MakeCommand {

	/**
	 * Generate an ability.
	 *
	 * Writes a file into the plugin's `resources/abilities/` directory, where the
	 * Abilities module discovers it. The filename becomes the ability's name.
	 * `create-order` registers as `{plugin-slug}/create-order`, reachable over
	 * the REST API and offered to any MCP adapter on the site.
	 *
	 * WordPress matches both halves of that name against `^[a-z0-9-]+$` and
	 * refuses anything else. The command writes a name outside that pattern as
	 * the one WordPress accepts and says what it wrote. `create_order` lands as
	 * `resources/abilities/create-order.php`.
	 *
	 * `handle()` throws a `LogicException` ("handle() is not written yet", naming
	 * the ability) until you write it. Calling the ability before then throws.
	 *
	 * > [!IMPORTANT]
	 * > **`effect()` and `is_public()` in the generated file are placeholders to
	 * > revisit.** They return `Effect::Read` and `false`: a read-only ability
	 * > that nothing outside your PHP can call. An ability that writes must say
	 * > so, or WordPress answers the wrong HTTP method with a 405.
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
	 * : Extend one of your own abstracts instead of the toolkit base. A bare name
	 * is looked for under your Abstracts\ namespace. The generated file stubs the
	 * methods that class leaves abstract, and nothing it has already settled.
	 *
	 * [--yes]
	 * : Skip both prompts. Overwrite an existing file, and add the `abilities`
	 * module when the plugin has none.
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

	protected static function get_type(): string {
		return 'ability';
	}
};
