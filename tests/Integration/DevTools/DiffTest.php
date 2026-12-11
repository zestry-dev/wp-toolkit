<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\DevTools\Diff;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * The unified diff `wp zt update --diff` prints, held to what `diff -u` prints
 * for the same two texts.
 *
 * @covers \Zestry\WPToolkit\DevTools\Diff
 * @covers \Zestry\WPToolkit\DevTools\UnifiedDiffRenderer
 */
final class DiffTest extends TestCase {

	private Diff $diff;

	public function set_up(): void {
		parent::set_up();

		$this->diff = $this->plugin->get( Diff::class );
	}

	public function test_two_identical_texts_have_no_diff(): void {
		$this->assertSame( array(), $this->diff->get_unified( "a\nb\n", "a\nb\n", 'a', 'b' ) );
	}

	/**
	 * One changed line, with three lines of context on each side.
	 */
	public function test_a_changed_line_is_one_hunk_with_its_context(): void {
		$before = $this->numbered( 1, 10 );
		$after  = $this->replace_lines( $before, array( 5 => 'five' ) );

		$this->assertSame(
			array(
				'--- before',
				'+++ after',
				'@@ -2,7 +2,7 @@',
				' 2',
				' 3',
				' 4',
				'-5',
				'+five',
				' 6',
				' 7',
				' 8',
			),
			$this->diff->get_unified( $before, $after, 'before', 'after' )
		);
	}

	/**
	 * Changes far enough apart that their context does not meet are two hunks,
	 * and numbering the second counts the lines the first added.
	 */
	public function test_changes_far_apart_are_separate_hunks(): void {
		$before = $this->numbered( 1, 20 );
		$after  = $this->replace_lines( $before, array( 6 => "6\nnew", 18 => 'eighteen' ) );

		$this->assertSame(
			array(
				'--- before',
				'+++ after',
				'@@ -4,6 +4,7 @@',
				' 4',
				' 5',
				' 6',
				'+new',
				' 7',
				' 8',
				' 9',
				'@@ -15,6 +16,6 @@',
				' 15',
				' 16',
				' 17',
				'-18',
				'+eighteen',
				' 19',
				' 20',
			),
			$this->diff->get_unified( $before, $after, 'before', 'after' )
		);
	}

	/**
	 * A change within the first three lines gets less leading context than
	 * `diff -u` would print, though its numbering stays right.
	 *
	 * WordPress's Text_Diff renderer, unchanged from PEAR, takes the context as
	 * `array_slice( $context, count( $context ) - 3 )`, and a negative offset
	 * keeps the end of a shorter block rather than all of it. Pinned so a fix
	 * upstream shows up here.
	 */
	public function test_a_change_near_the_start_gets_shorter_context(): void {
		$after = $this->replace_lines( $this->numbered( 1, 8 ), array( 2 => "2\nnew" ) );

		$this->assertSame(
			array( '@@ -2,4 +2,5 @@', ' 2', '+new', ' 3', ' 4', ' 5' ),
			array_slice( $this->diff->get_unified( $this->numbered( 1, 8 ), $after, 'before', 'after' ), 2 )
		);
	}

	/**
	 * Changes whose context overlaps are one hunk, not two printing the same
	 * lines twice.
	 */
	public function test_changes_close_together_are_one_hunk(): void {
		$before = $this->numbered( 1, 12 );
		$after  = $this->replace_lines( $before, array( 4 => 'four', 8 => 'eight' ) );

		$lines = $this->diff->get_unified( $before, $after, 'before', 'after' );

		$this->assertCount( 1, preg_grep( '/^@@/', $lines ) );
		$this->assertSame( '@@ -1,11 +1,11 @@', $lines[2] );
	}

	/**
	 * A file that did not exist is all added lines, numbered from zero.
	 */
	public function test_a_new_file_is_numbered_from_zero(): void {
		$this->assertSame(
			array( '--- before', '+++ after', '@@ -0,0 +1,2 @@', '+a', '+b' ),
			$this->diff->get_unified( '', "a\nb\n", 'before', 'after' )
		);
	}

	/**
	 * Lines are compared without their endings, so a file saved with Windows
	 * line endings differs only where its content does.
	 */
	public function test_line_endings_alone_are_not_a_difference(): void {
		$lines = $this->diff->get_unified( "a\r\nb\r\nc\r\n", "a\nB\nc\n", 'before', 'after' );

		$this->assertSame( array( '@@ -1,3 +1,3 @@', ' a', '-b', '+B', ' c' ), array_slice( $lines, 2 ) );
	}

	/**
	 * Numbered lines, one per line, each ending in a line break.
	 *
	 * @param int $from First number.
	 * @param int $to   Last number.
	 * @return string
	 */
	private function numbered( int $from, int $to ): string {
		return implode( "\n", range( $from, $to ) ) . "\n";
	}

	/**
	 * Replace whole lines, by line number.
	 *
	 * @param string            $text         The text.
	 * @param array<int,string> $replacements Line number => what replaces that line.
	 * @return string
	 */
	private function replace_lines( string $text, array $replacements ): string {
		$lines = explode( "\n", $text );

		foreach ( $replacements as $number => $replacement ) {
			$lines[ $number - 1 ] = $replacement;
		}

		return implode( "\n", $lines );
	}
}
