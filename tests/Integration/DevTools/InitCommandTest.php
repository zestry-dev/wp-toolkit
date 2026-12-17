<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * `wp zt init`, run unattended against a throwaway plugin.
 *
 * Focused on where the recorded answers come from, since a wrong text domain
 * is the one that fails silently: the copied source's `__()` calls would name
 * a domain WordPress never loads, and nothing reports it.
 *
 * The tooling scaffolds are skipped throughout -- ToolingTest covers those, and
 * leaving them on would have every case here write eight more files.
 *
 * @covers \Zestry\WPToolkit\DevTools\ZestryConfig
 */
final class InitCommandTest extends TestCase {

	private string $target_plugin_dir = '';

	public function set_up(): void {
		parent::set_up();

		$this->target_plugin_dir = untrailingslashit( WP_PLUGIN_DIR ) . '/zestry-init-demo';
		$this->remove_dir( $this->target_plugin_dir );
		mkdir( $this->target_plugin_dir, 0777, true );

		file_put_contents(
			$this->target_plugin_dir . '/composer.json',
			(string) json_encode( array( 'autoload' => array( 'psr-4' => array( 'Acme\\Demo\\' => 'lib/' ) ) ) )
		);
	}

	public function tear_down(): void {
		$this->remove_dir( $this->target_plugin_dir );
		parent::tear_down();
	}

	/**
	 * The entry file's header is authoritative: it is the domain WordPress
	 * loads the plugin's translations under, so the copied source has to be
	 * stamped with the same one even when the directory says otherwise.
	 */
	public function test_the_text_domain_comes_from_the_entry_file_header(): void {
		$this->write_entry_file( 'Acme Demo', 'acme' );

		$this->run_init();

		$this->assertSame( 'acme', $this->written_config()['text_domain'] );
	}

	public function test_the_directory_name_is_used_when_no_header_declares_one(): void {
		$this->write_entry_file( 'Acme Demo', null );

		$this->run_init();

		$this->assertSame( 'zestry-init-demo', $this->written_config()['text_domain'] );
	}

	public function test_the_directory_name_is_used_when_there_is_no_entry_file_at_all(): void {
		$this->run_init();

		$this->assertSame( 'zestry-init-demo', $this->written_config()['text_domain'] );
	}

	/**
	 * A declared domain outside the grammar cannot be stamped into the copied
	 * source, so the directory name is used rather than silently "fixing" it.
	 */
	public function test_an_invalid_declared_domain_falls_back_to_the_directory_name(): void {
		$this->write_entry_file( 'Acme Demo', 'Acme_Demo' );

		$this->run_init();

		$this->assertSame( 'zestry-init-demo', $this->written_config()['text_domain'] );
	}

	/**
	 * A file without a `Plugin Name:` header is not the entry file, however
	 * many other headers it carries -- that is how WordPress itself decides.
	 */
	public function test_a_php_file_that_is_not_the_entry_file_is_ignored(): void {
		file_put_contents(
			$this->target_plugin_dir . '/uninstall.php',
			"<?php\n/**\n * Text Domain: not-the-entry-file\n */\n"
		);

		$this->run_init();

		$this->assertSame( 'zestry-init-demo', $this->written_config()['text_domain'] );
	}

	public function test_the_declared_domain_is_stamped_into_the_copied_source(): void {
		$this->write_entry_file( 'Acme Demo', 'acme' );

		$this->run_init();

		$plugin_file = (string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Kernel/Plugin.php' );
		$this->assertStringContainsString( 'Acme\\Demo\\Core', $plugin_file );
		$this->assertStringNotContainsString( "'zestry-toolkit'", $plugin_file );
	}

	/**
	 * Write a plugin entry file carrying the usual headers.
	 *
	 * @param string      $name        The `Plugin Name:` header value.
	 * @param string|null $text_domain The `Text Domain:` header, or null to omit it.
	 * @return void
	 */
	private function write_entry_file( string $name, ?string $text_domain ): void {
		$headers = " * Plugin Name: {$name}\n";

		if ( null !== $text_domain ) {
			$headers .= " * Text Domain: {$text_domain}\n";
		}

		file_put_contents(
			$this->target_plugin_dir . '/acme-demo.php',
			"<?php\n/**\n{$headers} */\n"
		);
	}

	/**
	 * An unattended run never repoints an autoload entry it did not write.
	 *
	 * The root is `lib` and is not asked for, so a plugin whose composer.json
	 * maps the chosen namespace somewhere else is a real conflict rather than a
	 * bad answer. `confirm()` returns true under `--yes`, so left to the prompt
	 * this would rewrite a PSR-4 entry the plugin's existing classes autoload
	 * through -- classes this command never copied and cannot move. The
	 * unattended answer is therefore the safe one: leave it, and say so.
	 */
	public function test_yes_leaves_a_conflicting_autoload_entry_alone(): void {
		file_put_contents(
			$this->target_plugin_dir . '/composer.json',
			(string) json_encode( array( 'autoload' => array( 'psr-4' => array( 'Acme\\Demo\\' => 'src/' ) ) ) )
		);

		$this->write_entry_file( 'Acme Demo', 'acme-demo' );

		$this->run_init();

		$composer = (array) json_decode(
			(string) file_get_contents( $this->target_plugin_dir . '/composer.json' ),
			true
		);

		$this->assertSame(
			'src/',
			$composer['autoload']['psr-4']['Acme\\Demo\\'],
			'An existing PSR-4 mapping must survive an unattended run untouched.'
		);

		$this->assertStringContainsString(
			'add the autoload entry yourself',
			(string) ( \WP_CLI::last( 'warning' )[0] ?? '' ),
			'The run has to name the entry it declined to write.'
		);
	}

	/**
	 * The zestry.json init wrote.
	 *
	 * @return array<string, mixed>
	 */
	private function written_config(): array {
		return (array) json_decode(
			(string) file_get_contents( $this->target_plugin_dir . '/zestry.json' ),
			true
		);
	}

	/**
	 * Without --yes and with nothing to read, the prompt gives up instead of asking forever.
	 */
	public function test_the_prompt_gives_up_at_end_of_input(): void {
		file_put_contents( $this->target_plugin_dir . '/composer.json', '{}' );
		$this->write_entry_file( 'Acme Demo', 'acme-demo' );

		$this->run_init( array( 'yes' => false ) );

		$this->assertStringContainsString( 'no input to read', (string) ( \WP_CLI::last( 'error' )[0] ?? '' ) );
		$this->assertFileDoesNotExist( $this->target_plugin_dir . '/zestry.json' );
	}

	/**
	 * `npm run format` is `prettier --write .`, so without an ignore list it
	 * reformats the consumer's `composer.json`, their `.wp-env.json` and any
	 * Markdown at the root -- wider than a command by that name reads.
	 *
	 * @return void
	 */
	public function test_writes_a_prettierignore_so_format_stays_in_source(): void {
		$this->run_init( array( 'prettier' => true ) );

		$file = $this->target_plugin_dir . '/.prettierignore';

		$this->assertFileExists( $file );

		$contents = (string) file_get_contents( $file );

		/*
		 * zestry.lock.json is the one that has actually been bitten: it is
		 * written with JSON_PRETTY_PRINT, and Prettier reindents those four
		 * spaces the first time `format` reaches it.
		 */
		$ignored_files = array(
			'composer.json',
			'zestry.json',
			'zestry.lock.json',
			'.wp-env.json',
			'*.md',
			'node_modules/',
		);

		foreach ( $ignored_files as $ignored ) {
			$this->assertStringContainsString( $ignored, $contents );
		}
	}

	/**
	 * Additive like every other file init writes: a project with its own list
	 * keeps it.
	 *
	 * @return void
	 */
	public function test_an_existing_prettierignore_is_left_alone(): void {
		file_put_contents( $this->target_plugin_dir . '/.prettierignore', "mine/\n" );

		$this->run_init( array( 'prettier' => true ) );

		$this->assertSame(
			"mine/\n",
			(string) file_get_contents( $this->target_plugin_dir . '/.prettierignore' )
		);
	}

	/**
	 * An agent opening this plugin sees a `lib/Core/` it did not write and a
	 * `bootstrap.php` whose entries look optional. The conventions explaining
	 * those are in documentation that is not in this repository, so they travel
	 * with the plugin instead.
	 */
	public function test_writes_the_instructions_an_agent_will_read(): void {
		$this->run_init();

		$this->assertFileExists( $this->target_plugin_dir . '/AGENTS.md' );

		$contents = (string) file_get_contents( $this->target_plugin_dir . '/AGENTS.md' );

		$this->assertStringContainsString( '`bootstrap.php` is the whole inventory', $contents );
		$this->assertStringContainsString( 'wp zt describe --format=json', $contents );
	}

	/**
	 * A pointer, since Claude Code reads CLAUDE.md and most other tools read
	 * AGENTS.md. Two files saying the same thing is the drift this removes.
	 */
	public function test_points_claude_at_the_same_file(): void {
		$this->run_init();

		$this->assertStringContainsString(
			'AGENTS.md',
			(string) file_get_contents( $this->target_plugin_dir . '/.claude/CLAUDE.md' )
		);
	}

	public function test_agents_md_can_be_declined(): void {
		$this->run_init( array( 'agents' => false ) );

		$this->assertFileDoesNotExist( $this->target_plugin_dir . '/AGENTS.md' );
	}

	/**
	 * Additive like every other file `init` writes: a plugin that has written
	 * its own instructions keeps them.
	 */
	public function test_an_existing_agents_md_is_left_alone(): void {
		file_put_contents( $this->target_plugin_dir . '/AGENTS.md', '# Ours' );

		$this->run_init();

		$this->assertSame( '# Ours', file_get_contents( $this->target_plugin_dir . '/AGENTS.md' ) );
	}

	/**
	 * The suites are part of init now, with nothing left to run afterwards.
	 */
	public function test_writes_the_test_suites(): void {
		$this->run_init();

		$this->assertFileExists( $this->target_plugin_dir . '/phpunit.xml.dist' );
		$this->assertFileExists( $this->target_plugin_dir . '/tests/php/Support/TestCase.php' );
		$this->assertFileExists( $this->target_plugin_dir . '/tests/e2e/playwright.config.js' );
		$this->assertFileExists( $this->target_plugin_dir . '/.wp-env.test.json' );
		$this->assertArrayHasKey( 'test:unit', $this->read_target_json( 'package.json' )['scripts'] );
	}

	/**
	 * Each flag reaches the suite it names, and only that one.
	 */
	public function test_each_suite_can_be_declined(): void {
		$this->run_init(
			array(
				'php-tests'   => false,
				'e2e-tests'   => false,
				'wp-env-test' => false,
			)
		);

		$this->assertFileDoesNotExist( $this->target_plugin_dir . '/phpunit.xml.dist' );
		$this->assertDirectoryDoesNotExist( $this->target_plugin_dir . '/tests/e2e' );
		$this->assertFileDoesNotExist( $this->target_plugin_dir . '/.wp-env.test.json' );
		$this->assertArrayHasKey( 'test:unit', $this->read_target_json( 'package.json' )['scripts'] );
	}

	/**
	 * Run on its own, the suite step refuses to write nothing. Here declining
	 * all three is a choice, so init carries on and succeeds.
	 */
	public function test_declining_every_suite_is_not_an_error(): void {
		$this->run_init(
			array(
				'php-tests' => false,
				'js-tests'  => false,
				'e2e-tests' => false,
			)
		);

		$this->assertNull( \WP_CLI::last( 'error' ) );
		$this->assertDirectoryDoesNotExist( $this->target_plugin_dir . '/tests' );
		$this->assertStringContainsString( 'Initialized', (string) \WP_CLI::last( 'success' )[0] );
	}

	/**
	 * Plugin Check refuses a dotfile outright, and everything init writes for
	 * development is one of those or sits beside them. vendor/ is not listed:
	 * the autoloader in it is what the plugin runs on.
	 */
	public function test_writes_a_distignore_that_leaves_development_files_out(): void {
		$this->run_init();

		$lines = explode( "\n", (string) file_get_contents( $this->target_plugin_dir . '/.distignore' ) );

		foreach ( array( '/src', '/tests', '.distignore', '.prettierrc.js', '.wp-env.test.json', 'AGENTS.md', 'zestry.json', 'zestry.lock.json' ) as $ignored ) {
			$this->assertContains( $ignored, $lines );
		}

		$this->assertNotContains( '/vendor', $lines );
		$this->assertNotContains( 'vendor', $lines );
	}

	public function test_an_existing_distignore_is_left_alone(): void {
		file_put_contents( $this->target_plugin_dir . '/.distignore', "mine/\n" );

		$this->run_init();

		$this->assertSame( "mine/\n", (string) file_get_contents( $this->target_plugin_dir . '/.distignore' ) );
	}

	/**
	 * Decode a JSON file in the throwaway plugin.
	 *
	 * @param string $relative Path relative to the plugin root.
	 * @return array<string, mixed>
	 */
	private function read_target_json( string $relative ): array {
		return (array) json_decode( (string) file_get_contents( $this->target_plugin_dir . '/' . $relative ), true );
	}

	/**
	 * Run the real commands/init.php unattended, without the tooling scaffolds.
	 *
	 * @return void
	 *
	 * @param array<string, mixed> $overrides Named arguments to change, e.g. turning one scaffold back on.
	 * @return void
	 */
	private function run_init( array $overrides = array() ): void {
		\WP_CLI::reset();

		$package_plugin = ( new Plugin( dirname( __DIR__, 3 ) . '/plugin.php', 'zestry-init-demo' ) )->declare_multiple( $this->get_toolkit_modules() );
		$command        = require dirname( __DIR__, 3 ) . '/resources/commands/init.php';
		$package_plugin->wire( $command );

		$assoc_args = array_merge(
			array(
				'yes'      => true,
				'phpcs'    => false,
				'eslint'   => false,
				'prettier' => false,
			),
			$overrides
		);

		$command->set_arguments( array(), $assoc_args );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_plugin_dir );

		try {
			$command->handle( array(), $assoc_args );
		} finally {
			chdir( $previous_cwd );
		}
	}
}
