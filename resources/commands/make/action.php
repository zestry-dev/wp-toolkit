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
	 * The Ajax module discovers it. On an AJAX request for one of your actions
	 * it requires only the matching file in `resources/actions/` and maps the
	 * `AjaxAction` it returns onto `wp_ajax_{plugin}-{action}` -- plus the matching
	 * `wp_ajax_nopriv_` hook if the action opts logged-out visitors in. Writing
	 * the file is the whole registration; nothing has to be declared anywhere.
	 *
	 * The action's `handle()` throws "handle() is not written yet" until you
	 * write it; the message names the action.
	 *
	 * Needs the `ajax` module, so run `wp zt add ajax` first if you have
	 * not already.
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
	 * : Extend one of your own abstracts instead of the toolkit base. A bare name
	 * is looked for under your Abstracts\ namespace; the generated file stubs the
	 * methods that class leaves abstract, and nothing it has already settled.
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
