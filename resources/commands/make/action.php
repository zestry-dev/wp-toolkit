<?php

/**
 * Devtool command: `wp zt make action <name>`.
 *
 * Generates a new AJAX action stub into a project already set up with
 * `wp zt init`.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;

return new class() extends MakeCommand {

	/**
	 * Generate a new AJAX action.
	 *
	 * The Ajax module discovers it. On an AJAX request for one of your actions,
	 * it requires only the matching file in `resources/actions/`. Writing the
	 * file is the whole registration.
	 *
	 * The module maps the `AjaxAction` the file returns onto these hooks:
	 *
	 * - `wp_ajax_{plugin}-{action}`;
	 * - `wp_ajax_nopriv_`, if the action opts logged-out visitors in.
	 *
	 * `handle()` throws until you write it.
	 *
	 * Needs the `ajax` module. If the plugin has none, the command offers to add it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'send-welcome-email'. Becomes the filename
	 * (`{name}.php`) under `resources/actions/`.
	 *
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate an AJAX action at resources/actions/send-welcome-email.php.
	 *     $ wp zt make action send-welcome-email
	 *     Success: Created resources/actions/send-welcome-email.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\Ajax\AjaxAction';
	}

	protected function get_stub(): string {
		return 'action.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/actions';
	}

	protected static function get_type(): string {
		return 'action';
	}
};
