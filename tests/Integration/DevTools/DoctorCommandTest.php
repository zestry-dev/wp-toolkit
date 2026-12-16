<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\DevTools\Manifest;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * `wp zt doctor`: the silent-misconfiguration checks.
 *
 * Every case here is one that produces no runtime error in a real plugin -- a
 * module nothing declares, a declaration pointing at a deleted file -- which is
 * the whole reason the command exists.
 *
 * The declarations are written in the shape `bootstrap.php` actually has: two
 * sections, and an entry that is a class name with an optional initializer.
 * Reading the top level directly instead finds the two section names and no
 * declarations at all, which reported every correctly declared module as
 * undeclared -- so the bare-entry cases below are the regression.
 *
 * Run against a throwaway plugin directory under WP_PLUGIN_DIR, matching how
 * MakeCommandTest exercises the same real-CWD requirement. The consumer's own
 * classes are never loadable here (nothing autoloads `Acme\Plugin`), so the
 * Module/Service detection exercises its source-scan fallback rather than
 * reflection.
 *
 * @covers \Zestry\WPToolkit\DevTools\BootstrapFile
 */
final class DoctorCommandTest extends TestCase {

	private string $target_plugin_dir = '';

	public function set_up(): void {
		parent::set_up();

		$this->target_plugin_dir = untrailingslashit( WP_PLUGIN_DIR ) . '/zestry-doctor-test-' . uniqid();
		mkdir( $this->target_plugin_dir . '/lib/Modules', 0777, true );

		file_put_contents(
			$this->target_plugin_dir . '/zestry.json',
			json_encode(
				array(
					'namespace'   => 'Acme\\Plugin',
					'root'        => 'lib',
					'text_domain' => 'acme-plugin',
				),
				JSON_PRETTY_PRINT
			)
		);

		/*
		 * Reaching `wp zt doctor` at all means WordPress loaded this plugin and
		 * its entry file ran, which is the state every test here but one is
		 * about. `Plugin::run()` publishes itself as its last act; a bare
		 * fixture directory has no entry file to do that, so it is done here.
		 */
		$GLOBALS[ RuntimePlugin::REGISTRY ][ $this->target_plugin_dir ] = new Plugin(
			$this->target_plugin_dir . '/acme-plugin.php',
			'acme-plugin'
		);

		$this->write_entry_file();
	}

	/**
	 * Write the fixture plugin's entry file.
	 *
	 * A plugin is a directory with a file declaring one, and `Requires at least:`
	 * is what the version checks read. Declared high enough that nothing in the
	 * registry is out of reach here.
	 *
	 * @return void
	 */
	private function write_entry_file(): void {
		file_put_contents(
			$this->target_plugin_dir . '/acme-plugin.php',
			"<?php\n/**\n * Plugin Name: Acme Plugin\n * Requires at least: 7.1\n */\n"
		);
	}

	public function tear_down(): void {
		unset( $GLOBALS[ RuntimePlugin::REGISTRY ] );
		$this->remove_dir( $this->target_plugin_dir );
		parent::tear_down();
	}

	/**
	 * The largest silent failure there is: every module declared, nothing built,
	 * no error anywhere, and every other check on this page passing. An entry
	 * file that never reaches `run()` looks exactly like a working plugin from
	 * every file doctor can read.
	 */
	public function test_reports_a_plugin_that_declared_modules_and_never_ran(): void {
		$this->write_module( 'Shortcode', 'Module' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Modules\\Shortcode::class' ) );

		unset( $GLOBALS[ RuntimePlugin::REGISTRY ] );

		$this->run_doctor();

		$this->assertStringContainsString(
			'nothing in this plugin built any of them',
			implode( ' ', $this->logged_messages() )
		);
	}

	/**
	 * A plugin declaring nothing has nothing that should have been built, and is
	 * free not to use this toolkit at run time at all.
	 */
	public function test_does_not_report_a_plugin_that_declares_nothing(): void {
		unset( $GLOBALS[ RuntimePlugin::REGISTRY ] );

		$this->run_doctor();

		$this->assertStringNotContainsString(
			'built any of them',
			implode( ' ', $this->logged_messages() )
		);
	}

	/**
	 * A folder named like a file the module loads is taken for that file, and
	 * PHP's error for loading it never says it is a folder.
	 */
	public function test_a_folder_named_like_a_file_is_a_problem(): void {
		$this->write_wired_plugin_with( '\\Zestry\\WPToolkit\\Modules\\Ajax\\Ajax::class' );
		mkdir( $this->target_plugin_dir . '/resources/actions/odd.php', 0777, true );

		$this->run_doctor();

		$this->assertStringContainsString( 'resources/actions/odd.php/ is a folder named like a file.', $this->stdout() );
	}

	/**
	 * An ordinary subfolder is fine, and so is anything under a private name,
	 * which discovery never walks into.
	 */
	public function test_ordinary_and_private_folders_are_not_flagged(): void {
		$this->write_wired_plugin_with( '\\Zestry\\WPToolkit\\Modules\\RestApi\\RestApi::class' );
		mkdir( $this->target_plugin_dir . '/resources/routes/widgets', 0777, true );
		mkdir( $this->target_plugin_dir . '/resources/routes/-old/legacy.php', 0777, true );

		$this->run_doctor();

		$this->assertStringNotContainsString( 'named like a file', $this->stdout() );
	}

	/**
	 * The summary says whether debug mode is on and what decided it: the
	 * plugin only says yes or no, and doctor works out why.
	 */
	public function test_the_summary_says_why_debug_mode_is_on(): void {
		$this->write_wired_plugin();

		$this->run_doctor();

		$this->assertStringContainsString( 'debug mode     on (ACME_PLUGIN_DEBUG is not set, and the environment type is "local")', $this->stdout() );
	}

	public function test_a_correctly_wired_plugin_reports_no_problems(): void {
		$this->write_module( 'Shortcode', 'Module' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Modules\\Shortcode::class' ) );

		$this->run_doctor();

		$this->assertNotNull( \WP_CLI::last( 'success' ) );
		$this->assertStringContainsString( 'No problems found', (string) \WP_CLI::last( 'success' )[0] );
	}

	/**
	 * A bare entry is the shape `wp zt add` and `wp zt make module` write.
	 *
	 * It has an integer key, so a reader looking only for string keys sees
	 * nothing -- and a module that is declared is then reported as undeclared,
	 * which is the opposite of the truth and the one thing this command exists
	 * to get right.
	 */
	public function test_a_bare_declaration_counts_as_declaring_the_module(): void {
		$this->write_registry_module( 'AdminPages' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Core\\Modules\\AdminPages\\AdminPages::class' ) );

		$this->run_doctor();

		$this->assertStringNotContainsString( 'never declared', $this->stdout() );
		$this->assertNotNull( \WP_CLI::last( 'success' ) );
	}

	/**
	 * An entry with an initializer is the other written shape, and the class
	 * name is its key rather than its value.
	 */
	public function test_a_declaration_with_an_initializer_counts_too(): void {
		$this->write_registry_module( 'AdminPages' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Core\\Modules\\AdminPages\\AdminPages::class => array( \'configure\' => static function ( $m ): void {} )' ) );

		$this->run_doctor();

		$this->assertStringNotContainsString( 'never declared', $this->stdout() );
		$this->assertNotNull( \WP_CLI::last( 'success' ) );
	}

	/**
	 * The source scan reads only the name written after `extends`, so a class
	 * reaching Module through a base of its own cannot be classified from that
	 * file alone. Saying nothing beats telling someone to move an entry that was
	 * already right.
	 */
	public function test_a_class_extending_an_unknown_base_is_not_second_guessed(): void {
		$this->write_module( 'Installer', 'ActivationHandler' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Modules\\Installer::class' ) );

		$this->run_doctor();

		$this->assertNotNull( \WP_CLI::last( 'success' ) );
		$this->assertStringNotContainsString( 'is declared under', $this->stdout() );
	}

	public function test_a_declaration_pointing_at_a_missing_file_is_reported(): void {
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Modules\\Deleted::class' ) );

		$this->run_doctor();

		$this->assertStringContainsString( 'its file does not exist', $this->stdout() );
	}

	/**
	 * A problem's title, detail and path must all land on the same stream.
	 *
	 * The title used to go to STDERR via warning() while its own detail and
	 * path went to STDOUT, so `doctor > report.txt` captured an explanation
	 * naming no module and `doctor 2> report.txt` captured names with no
	 * paths. On a terminal the unbuffered STDERR writes also overtook the
	 * STDOUT ones, printing the summary in the middle of a problem.
	 */
	public function test_a_problem_is_reported_entirely_on_stdout(): void {
		$this->write_registry_module( 'AdminPages' );
		$this->write_bootstrap( array() );

		$this->run_doctor();

		$stdout = $this->stdout();
		$this->assertStringContainsString( '! The "admin-pages" module is copied in but never declared.', $stdout );
		$this->assertStringContainsString( 'A module is built because bootstrap.php lists it', $stdout );
		$this->assertStringContainsString( 'lib/Core/Modules/AdminPages/AdminPages.php', $stdout );

		// error() stays the sole STDERR write, so the non-zero exit survives.
		$this->assertNull( \WP_CLI::last( 'warning' ) );
		$this->assertNotNull( \WP_CLI::last( 'error' ) );
	}

	public function test_a_copied_in_module_that_is_never_declared_is_reported(): void {
		// A module acts on its own, so copying it in and never declaring it
		// means nothing builds it: it discovers nothing and says nothing.
		$this->write_registry_module( 'AdminPages' );
		$this->write_bootstrap( array() );

		$this->run_doctor();

		$this->assertStringContainsString( '"admin-pages" module is copied in but never declared', $this->stdout() );
	}

	/**
	 * A declared module that reaches an undeclared one with `with()` fails every
	 * time that code runs -- how an undeclared Cookie made every admin page
	 * answer with an error, while doctor called Cookie merely unused. It is
	 * named with whoever uses it. A `with()` in a comment counts for nothing.
	 */
	public function test_an_undeclared_module_a_declared_one_uses_is_named_with_its_user(): void {
		mkdir( $this->target_plugin_dir . '/lib/Core/Modules/AdminPages', 0777, true );
		file_put_contents(
			$this->target_plugin_dir . '/lib/Core/Modules/AdminPages/AdminPages.php',
			"<?php\nnamespace Acme\\Plugin\\Core\\Modules\\AdminPages;\nuse Acme\\Plugin\\Core\\Modules\\Cookie;\nuse Acme\\Plugin\\Core\\Modules\\Path;\n"
				. "class AdminPages extends Module {\n\tpublic function flash() { return \\is_object( \$this->with( Cookie::class ) ); }\n\t// \$this->with( Path::class );\n}\n"
		);

		foreach ( array( 'Cookie', 'Path' ) as $single ) {
			file_put_contents(
				$this->target_plugin_dir . "/lib/Core/Modules/{$single}.php",
				"<?php\nnamespace Acme\\Plugin\\Core\\Modules;\nclass {$single} extends Module {}\n"
			);
		}

		$this->write_bootstrap( array( '\\Acme\\Plugin\\Core\\Modules\\AdminPages\\AdminPages::class' ) );

		$this->run_doctor();

		$this->assertStringContainsString( '"cookie" module is used by "admin-pages", and never declared', $this->stdout() );
		$this->assertStringContainsString( '"path" module is copied in but never declared', $this->stdout() );
		$this->assertStringNotContainsString( '"cookie" module is copied in but never declared', $this->stdout() );
	}

	/**
	 * A service is built the moment something asks for it, so one that is copied
	 * in and never declared is doing exactly what it should.
	 */
	public function test_an_zestry_json_root_that_does_not_exist_is_reported(): void {
		$this->remove_dir( $this->target_plugin_dir . '/lib' );
		$this->write_bootstrap( array() );

		$this->run_doctor();

		$this->assertStringContainsString( 'no such directory', $this->stdout() );
	}

	public function test_a_structured_format_lists_the_problems_and_halts_non_zero(): void {
		$this->write_registry_module( 'AdminPages' );
		$this->write_bootstrap( array() );

		$this->run_doctor( array( 'format' => 'json' ) );

		$formatted = \WP_CLI::last( 'format_items' );
		$this->assertNotNull( $formatted );
		$this->assertSame( 'json', $formatted[0] );
		$this->assertSame( array( 'file', 'problem' ), $formatted[2] );
		$this->assertSame( 'lib/Core/Modules/AdminPages/AdminPages.php', $formatted[1][0]['file'] );
		$this->assertStringContainsString( 'never declared', $formatted[1][0]['problem'] );

		$this->assertSame( array( 1 ), \WP_CLI::last( 'halt' ) );
	}

	/**
	 * A structured format has to parse, so the two summary lines the report
	 * opens with must not be printed ahead of it.
	 */
	public function test_a_structured_format_prints_nothing_but_the_problems(): void {
		$this->write_registry_module( 'AdminPages' );
		$this->write_bootstrap( array() );

		$this->run_doctor( array( 'format' => 'json' ) );

		$this->assertSame( '', $this->stdout() );
		$this->assertNull( \WP_CLI::last( 'error' ) );
		$this->assertNull( \WP_CLI::last( 'warning' ) );
	}

	public function test_a_clean_plugin_halts_zero_in_a_structured_format(): void {
		$this->write_module( 'Shortcode', 'Module' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Modules\\Shortcode::class' ) );

		$this->run_doctor( array( 'format' => 'json' ) );

		$this->assertSame( array(), \WP_CLI::last( 'format_items' )[1] );
		$this->assertSame( array( 0 ), \WP_CLI::last( 'halt' ) );
	}

	/**
	 * A plugin with no copied source has nothing to have drifted, which is every
	 * fixture above: none of them should learn about `wp zt update`.
	 */
	public function test_a_plugin_without_copied_source_gets_no_hints(): void {
		$this->write_wired_plugin();

		$this->run_doctor();

		$this->assertStringNotContainsString( 'Also worth a look', $this->stdout() );
	}

	public function test_copied_source_that_matches_its_lock_gets_no_hints(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n" );

		$this->run_doctor();

		$this->assertStringNotContainsString( 'Also worth a look', $this->stdout() );
	}

	/**
	 * Two readers asked whether doctor warns about this, which is why it does:
	 * one line, and the command that shows the change.
	 */
	public function test_a_copied_file_changed_since_it_was_copied_is_hinted(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n" );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Kernel/Plugin.php', "<?php\n// edited\n" );

		$this->run_doctor();

		$this->assertStringContainsString( '1 copied file changed since it was copied', $this->stdout() );
		$this->assertStringContainsString( '`wp zt update --dry-run --diff`', $this->stdout() );
	}

	/**
	 * `acme-plugin` + `pro-sync` and `acme-plugin-pro` + `sync` are one name.
	 */
	public function test_an_active_plugin_whose_slug_extends_this_one_is_hinted(): void {
		$active = static function (): array {
			return array( 'acme-plugin-pro/acme-plugin-pro.php', 'unrelated/unrelated.php' );
		};
		add_filter( 'pre_option_active_plugins', $active );

		try {
			$this->run_doctor();
		} finally {
			remove_filter( 'pre_option_active_plugins', $active );
		}

		$this->assertStringContainsString( 'The active plugin acme-plugin-pro has a slug that starts with acme-plugin-', $this->stdout() );
		$this->assertStringContainsString( 'Start no local name in this plugin with `pro-`.', $this->stdout() );
		$this->assertStringNotContainsString( 'unrelated', $this->stdout() );
	}

	public function test_an_active_plugin_whose_slug_this_one_extends_is_hinted(): void {
		$active = static function (): array {
			return array( 'acme/acme.php' );
		};
		add_filter( 'pre_option_active_plugins', $active );

		try {
			$this->run_doctor();
		} finally {
			remove_filter( 'pre_option_active_plugins', $active );
		}

		$this->assertStringContainsString( 'This plugin\'s slug starts with acme-, the slug of the active plugin acme', $this->stdout() );
	}

	/**
	 * A hint is never a problem: a build gating on doctor must not fail because
	 * the copied source is old.
	 */
	public function test_a_hint_does_not_fail_the_run(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n" );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Kernel/Plugin.php', "<?php\n// edited\n" );

		$this->run_doctor();

		$this->assertNull( \WP_CLI::last( 'error' ) );
		$this->assertStringContainsString( 'No problems found', (string) \WP_CLI::last( 'success' )[0] );
	}

	public function test_copied_source_from_another_release_is_hinted(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n", '0.0.1' );

		$this->run_doctor();

		$this->assertStringContainsString( 'lib/Core/ was copied from 0.0.1, and ', $this->stdout() );
		$this->assertStringContainsString( '`wp zt update --dry-run`', $this->stdout() );
	}

	public function test_a_copied_file_gone_from_disk_is_hinted(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n" );
		$this->write_copied_file( 'lib/Core/Kernel/Helpers/Str.php', "<?php\n// copied\n" );
		unlink( $this->target_plugin_dir . '/lib/Core/Kernel/Helpers/Str.php' );

		$this->run_doctor();

		$this->assertStringContainsString( '1 copied file is no longer on disk', $this->stdout() );
	}

	public function test_copied_source_with_no_lock_is_hinted(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n" );
		unlink( $this->target_plugin_dir . '/zestry.lock.json' );

		$this->run_doctor();

		$this->assertStringContainsString( 'No zestry.lock.json', $this->stdout() );
	}

	/**
	 * `update` stops on a lock it cannot read, so this one is a problem rather
	 * than a hint.
	 */
	public function test_an_unreadable_lock_is_a_problem(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n" );
		file_put_contents( $this->target_plugin_dir . '/zestry.lock.json', '{ not json' );

		$this->run_doctor();

		$this->assertStringContainsString( 'zestry.lock.json cannot be read', $this->stdout() );
		$this->assertNotNull( \WP_CLI::last( 'error' ) );
	}

	/**
	 * A structured format is a list of problems a script parses; a hint has no
	 * place in it, and must not turn a clean run into a failing one.
	 */
	public function test_hints_stay_out_of_a_structured_format(): void {
		$this->write_wired_plugin();
		$this->write_copied_file( 'lib/Core/Kernel/Plugin.php', "<?php\n// copied\n", '0.0.1' );

		$this->run_doctor( array( 'format' => 'json' ) );

		$this->assertSame( '', $this->stdout() );
		$this->assertSame( array(), \WP_CLI::last( 'format_items' )[1] );
		$this->assertSame( array( 0 ), \WP_CLI::last( 'halt' ) );
	}

	public function test_missing_zestry_json_asks_for_init(): void {
		unlink( $this->target_plugin_dir . '/zestry.json' );

		$this->run_doctor();

		$this->assertStringContainsString( 'Run `wp zt init` first', (string) \WP_CLI::last( 'error' )[0] );
	}

	/**
	 * Everything the command wrote to STDOUT, in order.
	 *
	 * Assertions read this rather than a single recorded call, so a problem
	 * split back across two streams fails the test instead of passing on
	 * whichever half the assertion happened to look at.
	 *
	 * @return string
	 */
	private function stdout(): string {
		$lines = array();

		foreach ( \WP_CLI::$calls as $call ) {
			if ( 'log' === $call[0] ) {
				$lines[] = (string) $call[1];
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Write a class into the throwaway plugin's own lib/Modules.
	 *
	 * @param string $class_name The class's short name.
	 * @param string $extends    The base it is written to extend.
	 * @return void
	 */
	private function write_module( string $class_name, string $extends ): void {
		file_put_contents(
			$this->target_plugin_dir . '/lib/Modules/' . $class_name . '.php',
			"<?php\nnamespace Acme\\Plugin\\Modules;\nclass " . $class_name . ' extends ' . $extends . " {}\n"
		);
	}

	/**
	 * WordPress reads `Requires at least:` to refuse activation on a site too old
	 * for the plugin. Without it there is nothing stopping the plugin loading
	 * anywhere, and nothing here can tell whether a copied module would have an
	 * API to call.
	 */
	public function test_a_missing_requires_at_least_header_is_reported(): void {
		file_put_contents(
			$this->target_plugin_dir . '/acme-plugin.php',
			"<?php\n/**\n * Plugin Name: Acme Plugin\n */\n"
		);
		$this->write_bootstrap( array() );

		$this->run_doctor();

		$this->assertStringContainsString( 'does not declare a `Requires at least:` header', $this->stdout() );
	}

	/**
	 * `wp zt add` refuses this outright, so reaching it means the header was
	 * lowered afterwards -- leaving a plugin that activates on sites where the
	 * module registers against an API that is not there.
	 */
	public function test_a_module_needing_more_than_the_plugin_promises_is_reported(): void {
		file_put_contents(
			$this->target_plugin_dir . '/acme-plugin.php',
			"<?php\n/**\n * Plugin Name: Acme Plugin\n * Requires at least: 6.5\n */\n"
		);
		$this->write_registry_module( 'IconsLibrary' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Core\\Modules\\IconsLibrary\\IconsLibrary::class' ) );

		$this->run_doctor();

		$this->assertStringContainsString( '"icons-library" module needs WordPress 7.1', $this->stdout() );
		$this->assertStringContainsString( 'Requires at least: 6.5', $this->stdout() );
	}

	/**
	 * Write a module the registry knows by name, at the path PSR-4 gives it.
	 *
	 * The undeclared-module check walks the registry and looks for each entry's
	 * file under the consumer's own namespace, so a module has to sit exactly
	 * where `wp zt add` would have put it for that check to see it at all.
	 *
	 * @param string $class_name The class's short name, e.g. `AdminPages`.
	 * @return void
	 */
	private function write_registry_module( string $class_name ): void {
		$dir = $this->target_plugin_dir . '/lib/Core/Modules/' . $class_name;
		mkdir( $dir, 0777, true );

		file_put_contents(
			$dir . '/' . $class_name . '.php',
			"<?php\nnamespace Acme\\Plugin\\Core\\Modules\\" . $class_name . ";\nclass " . $class_name . " extends Module {}\n"
		);
	}

	/**
	 * Write a bootstrap.php in the flat shape the toolkit writes.
	 *
	 * @param string[] $entries Entry expressions, without their trailing comma.
	 * @return void
	 */
	private function write_bootstrap( array $entries ): void {
		file_put_contents(
			$this->target_plugin_dir . '/bootstrap.php',
			"<?php\nreturn array(\n" . $this->render_entries( $entries ) . ");\n"
		);
	}

	/**
	 * Render the entries as indented, comma-terminated lines.
	 *
	 * @param string[] $entries Entry expressions, without their trailing comma.
	 * @return string
	 */
	private function render_entries( array $entries ): string {
		$rendered = '';

		foreach ( $entries as $entry ) {
			$rendered .= "\t" . $entry . ",\n";
		}

		return $rendered;
	}

	/**
	 * A plugin doctor has nothing to say about: one module, declared.
	 *
	 * @return void
	 */
	private function write_wired_plugin(): void {
		$this->write_module( 'Shortcode', 'Module' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Modules\\Shortcode::class' ) );
	}

	/**
	 * The wired plugin, also declaring one of the toolkit's own modules.
	 *
	 * @param string $module The module's `::class` expression.
	 * @return void
	 */
	private function write_wired_plugin_with( string $module ): void {
		$this->write_module( 'Shortcode', 'Module' );
		$this->write_bootstrap( array( '\\Acme\\Plugin\\Modules\\Shortcode::class', "'init' => array( {$module} )" ) );
	}

	/**
	 * Write a file as `wp zt add` would, and record it in the lock as copied.
	 *
	 * @param string      $relative Plugin-relative path under lib/Core/.
	 * @param string      $content  What was copied.
	 * @param string|null $from     The release that copied it; the installed one by default.
	 * @return void
	 */
	private function write_copied_file( string $relative, string $content, ?string $from = null ): void {
		$path = $this->target_plugin_dir . '/' . $relative;

		if ( ! is_dir( dirname( $path ) ) ) {
			mkdir( dirname( $path ), 0777, true );
		}

		file_put_contents( $path, $content );

		$manifest = new Manifest();
		$files    = $manifest->read( $this->target_plugin_dir )['files'];

		$files[ $relative ] = array(
			'hash' => hash( 'sha256', $content ),
			'from' => $from ?? $manifest->get_toolkit_version(),
		);

		$manifest->write( $this->target_plugin_dir, $files );
	}

	/**
	 * Every message the last run printed, problems included.
	 *
	 * @return string[]
	 */
	private function logged_messages(): array {
		$messages = array();

		foreach ( \WP_CLI::$calls as $call ) {
			if ( in_array( $call[0], array( 'log', 'warning', 'error' ), true ) ) {
				$messages[] = (string) $call[1];
			}
		}

		return $messages;
	}

	/**
	 * Wire and run the real commands/doctor.php against the throwaway plugin.
	 *
	 * @param array<string, mixed> $assoc_args WP-CLI's named arguments.
	 * @return Command
	 */
	private function run_doctor( array $assoc_args = array() ): Command {
		\WP_CLI::reset();

		$package_plugin = ( new Plugin( dirname( __DIR__, 3 ) . '/plugin.php', 'zestry-doctor-test' ) )->declare_multiple( $this->get_toolkit_modules() );

		/** @var Command $command */
		$command = require dirname( __DIR__, 3 ) . '/resources/commands/doctor.php';

		$package_plugin->wire( $command );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_plugin_dir );

		try {
			$command->handle( array(), $assoc_args );
		} finally {
			chdir( $previous_cwd );
		}

		return $command;
	}
}
