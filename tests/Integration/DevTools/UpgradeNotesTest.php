<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\DevTools\UpgradeNotes;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Which upgrade notes a plugin gets, from the releases its files came from.
 *
 * @covers \Zestry\WPToolkit\DevTools\UpgradeNotes
 */
final class UpgradeNotesTest extends TestCase {

	/**
	 * Two releases with notes, one of them about a module.
	 *
	 * @var array<string, array<int, array{title: string, summary: string, body: string, modules: string[]}>>
	 */
	private const NOTES = array(
		'0.5.0' => array(
			array( 'title' => 'Five', 'summary' => 'five', 'body' => '', 'modules' => array() ),
		),
		'0.3.0' => array(
			array( 'title' => 'Three', 'summary' => 'three', 'body' => '', 'modules' => array() ),
			array( 'title' => 'Cookie', 'summary' => 'cookie', 'body' => '', 'modules' => array( 'cookie' ) ),
		),
	);

	public function test_a_release_crossed_gives_its_notes(): void {
		$this->assertSame( array( '0.3.0' ), array_keys( $this->select( array( 'v0.2.0' ), 'v0.4.0' ) ) );
	}

	public function test_releases_come_oldest_first(): void {
		$this->assertSame( array( '0.3.0', '0.5.0' ), array_keys( $this->select( array( '0.2.0' ), '0.5.0' ) ) );
	}

	public function test_a_copy_from_the_release_itself_needs_nothing(): void {
		$this->assertSame( array(), $this->select( array( '0.3.0' ), '0.4.0' ) );
	}

	public function test_a_release_not_installed_yet_gives_nothing(): void {
		$this->assertSame( array(), $this->select( array( '0.2.0' ), '0.2.5' ) );
	}

	/**
	 * One old file is enough: the plugin as a whole has not caught up.
	 */
	public function test_the_oldest_file_decides(): void {
		$this->assertSame( array( '0.3.0' ), array_keys( $this->select( array( '0.4.0', '0.2.0', '0.4.0' ), '0.4.0' ) ) );
	}

	public function test_an_unrecorded_release_gets_every_note_installed(): void {
		$this->assertSame( array( '0.3.0' ), array_keys( $this->select( array( null ), '0.4.0' ) ) );
	}

	public function test_a_branch_installed_counts_as_newer_than_every_release(): void {
		$this->assertSame( array( '0.3.0', '0.5.0' ), array_keys( $this->select( array( '0.2.0' ), 'dev-main' ) ) );
		$this->assertSame( array( '0.3.0', '0.5.0' ), array_keys( $this->select( array( '0.2.0' ), null ) ) );
	}

	public function test_a_copy_from_the_branch_installed_needs_nothing(): void {
		$this->assertSame( array(), $this->select( array( 'dev-main' ), 'dev-main' ) );
	}

	public function test_a_copy_from_another_branch_gets_every_note_installed(): void {
		$this->assertSame( array( '0.3.0' ), array_keys( $this->select( array( 'dev-feature' ), '0.4.0' ) ) );
	}

	public function test_a_module_note_needs_the_module(): void {
		$without = $this->select( array( '0.2.0' ), '0.3.0' );
		$with    = $this->select( array( '0.2.0' ), '0.3.0', array( 'path', 'cookie' ) );

		$this->assertSame( array( 'three' ), array_column( $without['0.3.0'], 'summary' ) );
		$this->assertSame( array( 'three', 'cookie' ), array_column( $with['0.3.0'], 'summary' ) );
	}

	public function test_a_release_links_to_its_own_docs(): void {
		$notes = new UpgradeNotes();

		$this->assertSame( UpgradeNotes::DOCS_URL . 'v0.3/upgrading', $notes->get_page_url( 'v0.3.1' ) );
		$this->assertSame( UpgradeNotes::DOCS_URL . 'upgrading', $notes->get_page_url( 'dev-main' ) );
		$this->assertSame( UpgradeNotes::DOCS_URL . 'upgrading', $notes->get_page_url( null ) );
	}

	/**
	 * `update` prints a summary and nothing else, so each must stand alone on
	 * one line; and a module named must be one `wp zt add` knows, or the note
	 * reaches nobody.
	 */
	public function test_every_shipped_note_is_complete(): void {
		$registry = array_keys( require dirname( __DIR__, 3 ) . '/src/DevTools/registry.php' );
		$releases = array_keys( ( new UpgradeNotes() )->get_all() );

		$sorted = $releases;
		usort( $sorted, static fn ( $a, $b ) => version_compare( (string) $b, (string) $a ) );
		$this->assertSame( $sorted, $releases, 'upgrade-notes.php lists releases newest first.' );

		foreach ( ( new UpgradeNotes() )->get_all() as $release => $list ) {
			$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', (string) $release );
			$this->assertNotSame( array(), $list );

			foreach ( $list as $note ) {
				$this->assertNotSame( '', $note['title'] );
				$this->assertNotSame( '', $note['body'] );
				$this->assertMatchesRegularExpression( '/^[^\n]+$/', $note['summary'], $release . ': ' . $note['title'] );
				$this->assertSame( array(), array_diff( $note['modules'], $registry ), $release . ': ' . $note['title'] );
			}
		}
	}

	/**
	 * @param array<int, string|null> $froms
	 * @param string|null             $installed
	 * @param string[]                $modules
	 * @return array<string, array<int, array{title: string, summary: string, body: string, modules: string[]}>>
	 */
	private function select( array $froms, ?string $installed, array $modules = array() ): array {
		return ( new UpgradeNotes() )->get_applicable( $froms, $installed, $modules, self::NOTES );
	}
}
