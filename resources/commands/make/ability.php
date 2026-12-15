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
	 * Writes a file into the plugin's `resources/abilities/` directory, where the Abilities
	 * module discovers it. The filename becomes the ability's name, so
	 * `create-order` registers as `{plugin-slug}/create-order` — reachable over
	 * the REST API and offered to any MCP adapter on the site.
	 *
	 * WordPress matches both halves of that name against `^[a-z0-9-]+$` and
	 * refuses anything else, so a name outside it is written as the one it accepts
	 * and the command says what it wrote: `create_order` lands as
	 * `resources/abilities/create-order.php`.
	 *
	 * `handle()` throws a `LogicException` ("handle() is not written yet", naming
	 * the ability) until you write it, so calling the ability before then fails
	 * loudly.
	 *
	 * **Two of the generated methods are placeholders, not defaults to keep.**
	 * `effect()` returns `Effect::Read` and `is_public()` returns `false`, because
	 * those are the two answers that cannot do any harm if you never revisit them
	 * — a read-only ability nothing outside your PHP can call. An ability that
	 * writes has to say so, or WordPress answers the wrong HTTP method with a 405;
	 * and one nothing can reach is one no agent will find. Both are commented in
	 * the file with what to weigh.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The ability's local name, in kebab-case, e.g. `create-order`.
	 *
	 *
	 * [--extends=<class>]
	 * : Extend one of your own abstracts instead of the toolkit base. A bare name
	 * is looked for under your Abstracts\ namespace; the generated file stubs the
	 * methods that class leaves abstract, and nothing it has already settled.
	 *
	 * [--yes]
	 * : Answer both prompts without reading input: overwrite an existing file,
	 * and add the `abilities` module when this plugin has none.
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
