<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * The Command base class helpers, asserted against the WP_CLI double.
 *
 * @covers \Zestry\WPToolkit\Modules\CLI\Command
 */
final class CommandTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		\WP_CLI::reset();
	}

	/**
	 * Build a wired command whose read_line() returns a scripted input.
	 *
	 * @param string|false $input What read_line() should return.
	 * @return Command
	 */
	private function command( $input = false ): Command {
		// Command::__construct() is final, so the scripted input is set after
		// construction rather than through a constructor.
		$command                 = new class() extends Command {
			/** @var string|false */
			public $scripted_input = false;

			/** @var string */
			public $written = '';

			public function handle( array $args, array $assoc_args ): void {}

			protected function read_line() {
				return $this->scripted_input;
			}

			protected function write_prompt( string $text ): void {
				$this->written .= $text;
			}
		};
		$command->scripted_input = $input;

		// Wire it so debug() has the plugin slug available.
		$this->plugin->wire( $command );

		return $command;
	}

	public function test_log_success_and_warning_forward_the_message(): void {
		$command = $this->command();

		$command->log( 'logged' );
		$command->success( 'done' );
		$command->warning( 'careful' );

		$this->assertSame( array( 'logged' ), \WP_CLI::last( 'log' ) );
		$this->assertSame( array( 'done' ), \WP_CLI::last( 'success' ) );
		$this->assertSame( array( 'careful' ), \WP_CLI::last( 'warning' ) );
	}

	/**
	 * A stored title carrying an escape sequence must not reach the terminal
	 * intact, where it could recolour or clear it. A carriage return goes too,
	 * since alone it lets the rest of a line print over what came before it.
	 * Line feeds and tabs are text, and stay.
	 */
	public function test_plain_drops_control_characters_and_keeps_line_breaks(): void {
		$this->assertSame(
			"[31mRed\tline\nnext\nend",
			$this->command()->plain( "\e[31mRed\tline\nnext\r\nend\x00\x7f" )
		);
	}

	public function test_every_message_is_printed_plain(): void {
		$command = $this->command();

		$command->log( "\e[2Jlogged" );
		$command->success( "\e[2Jdone" );
		$command->warning( "\e[2Jcareful" );
		$command->error( "\e[2Jbroken", false );
		$command->error_box( array( "\e[2Jfirst", new \WP_Error( 'x', 'second' ) ), false );

		$this->assertSame( array( '[2Jlogged' ), \WP_CLI::last( 'log' ) );
		$this->assertSame( array( '[2Jdone' ), \WP_CLI::last( 'success' ) );
		$this->assertSame( array( '[2Jcareful' ), \WP_CLI::last( 'warning' ) );
		$this->assertSame( '[2Jbroken', \WP_CLI::last( 'error' )[0] );

		$lines = \WP_CLI::last( 'error_multi_line' )[0];
		$this->assertSame( '[2Jfirst', $lines[0] );
		$this->assertInstanceOf( \WP_Error::class, $lines[1], 'A line that is not a string is passed on as it is.' );
	}

	/**
	 * A prompt or a debug line can carry a stored title too.
	 */
	public function test_prompts_and_debug_lines_are_printed_plain(): void {
		$command = $this->command( 'y' );
		$command->confirm( "Delete \e[2Jx?" );
		$command->ask( "Rename \e[2Jit?", "\e[2Jold" );
		$command->debug( "\e[2Jtrace" );

		$this->assertStringNotContainsString( "\e", $command->written );
		$this->assertStringContainsString( 'Delete [2Jx?', $command->written );
		$this->assertSame( '[2Jtrace', \WP_CLI::last( 'debug' )[0] );
	}

	/**
	 * A value with a space in it, passed in a string, would split into two
	 * arguments; a list keeps each item one argument.
	 */
	public function test_run_command_takes_a_list_as_one_argument_per_item(): void {
		$this->command()->run_command( array( 'post', 'update', 7 ), array( 'post_title' => 'Two words --porcelain' ) );

		$this->assertSame(
			array( array( 'post', 'update', '7' ), array( 'post_title' => 'Two words --porcelain' ) ),
			\WP_CLI::last( 'run_command' )
		);
	}

	public function test_run_command_still_takes_a_command_line(): void {
		$this->command()->run_command( 'cache flush' );

		$this->assertSame( array( 'cache flush', array( 'launch' => false ) ), \WP_CLI::last( 'runcommand' ) );
	}

	public function test_error_forwards_the_message_and_exit_flag(): void {
		$this->command()->error( 'boom', false );

		$this->assertSame( array( 'boom', false ), \WP_CLI::last( 'error' ) );
	}

	public function test_error_box_normalises_a_string_and_halts_with_code_one(): void {
		$this->command()->error_box( "line 1\nline 2" );

		$this->assertSame( array( array( 'line 1', 'line 2' ) ), \WP_CLI::last( 'error_multi_line' ) );
		$this->assertSame( array( 1 ), \WP_CLI::last( 'halt' ), 'exit_code true maps to halt(1).' );
	}

	public function test_error_box_accepts_an_array_and_a_custom_int_code(): void {
		$this->command()->error_box( array( 'a', 'b' ), 7 );

		$this->assertSame( array( array( 'a', 'b' ) ), \WP_CLI::last( 'error_multi_line' ) );
		$this->assertSame( array( 7 ), \WP_CLI::last( 'halt' ) );
	}

	public function test_error_box_wraps_a_single_object_and_can_skip_halting(): void {
		$error = new \WP_Error( 'code', 'message' );

		$this->command()->error_box( $error, false );

		$this->assertSame( array( array( $error ) ), \WP_CLI::last( 'error_multi_line' ), 'A single non-string/array is wrapped in an array.' );
		$this->assertNull( \WP_CLI::last( 'halt' ), 'exit_code false must not halt.' );
	}

	public function test_debug_uses_the_plugin_slug_as_the_default_group(): void {
		$this->command()->debug( 'trace' );

		$this->assertSame( array( 'trace', 'zestry-test' ), \WP_CLI::last( 'debug' ) );
	}

	public function test_debug_prefixes_a_named_group_with_the_slug(): void {
		$this->command()->debug( 'trace', 'cache' );

		$this->assertSame( array( 'trace', 'zestry-test:cache' ), \WP_CLI::last( 'debug' ) );
	}

	public function test_halt_forwards_the_return_code(): void {
		$this->command()->halt( 3 );

		$this->assertSame( array( 3 ), \WP_CLI::last( 'halt' ) );
	}

	/**
	 * @dataProvider confirm_inputs
	 */
	public function test_confirm_maps_input_to_a_boolean( $input, bool $default_yes, bool $expected ): void {
		$this->assertSame( $expected, $this->command( $input )->confirm( 'Sure?', $default_yes ) );
	}

	public function confirm_inputs(): array {
		return array(
			'y confirms'                => array( "y\n", false, true ),
			'n declines'                => array( "n\n", true, false ),
			'empty keeps default (no)'  => array( "\n", false, false ),
			'empty keeps default (yes)' => array( "\n", true, true ),
			'eof keeps default (yes)'   => array( false, true, true ),
			'other input keeps default' => array( "maybe\n", false, false ),
		);
	}

	public function test_ask_returns_the_typed_answer(): void {
		$this->assertSame( 'Ada', $this->command( "Ada\n" )->ask( 'Name?' ) );
	}

	public function test_ask_returns_the_fallback_on_empty_input(): void {
		$this->assertSame( 'anon', $this->command( "\n" )->ask( 'Name?', 'anon' ) );
	}

	public function test_ask_returns_a_typed_zero_and_shows_a_zero_fallback(): void {
		$this->assertSame( '0', $this->command( "0\n" )->ask( 'How many?', '5' ) );

		$command = $this->command( "\n" );
		$answer  = $command->ask( 'How many?', '0' );

		$this->assertSame( '0', $answer );
		$this->assertStringContainsString( '(default: 0)', $command->written );
	}

	/**
	 * --yes stands in for the answer, not for the prompt: nothing is read, so a
	 * scripted "n" that would otherwise decline is never consulted.
	 */
	public function test_confirm_is_answered_by_the_yes_flag(): void {
		$command = $this->command( "n\n" );
		$command->set_arguments( array(), array( 'yes' => true ) );

		$this->assertTrue( $command->confirm( 'Sure?', false ) );
	}

	/**
	 * The free-text counterpart: WP-CLI has no --yes for ask(), so the flag is
	 * read as "do not ask me anything" and the fallback stands in.
	 */
	public function test_ask_returns_the_fallback_under_the_yes_flag(): void {
		$command = $this->command( "Ada\n" );
		$command->set_arguments( array(), array( 'yes' => true ) );

		$this->assertSame( 'anon', $command->ask( 'Name?', 'anon' ) );
	}

	public function test_the_prompts_are_unaffected_without_the_flag(): void {
		$command = $this->command( "n\n" );
		$command->set_arguments( array( 'positional' ), array( 'other' => 1 ) );

		$this->assertFalse( $command->confirm( 'Sure?', true ) );
	}

	public function test_the_recorded_arguments_are_readable(): void {
		$command = $this->command();
		$command->set_arguments( array( 'one' ), array( 'flag' => 'value' ) );

		$this->assertSame( array( 'one' ), $command->get_args() );
		$this->assertSame( array( 'flag' => 'value' ), $command->get_assoc_args() );
	}

	/**
	 * A command built outside CLI::register_command_for() has no invocation to
	 * report, so the accessors answer empty rather than being undefined.
	 */
	public function test_the_arguments_default_to_empty(): void {
		$command = $this->command();

		$this->assertSame( array(), $command->get_args() );
		$this->assertSame( array(), $command->get_assoc_args() );
	}

	public function test_ask_returns_the_fallback_on_eof(): void {
		$this->assertSame( 'anon', $this->command( false )->ask( 'Name?', 'anon' ) );
	}
}
