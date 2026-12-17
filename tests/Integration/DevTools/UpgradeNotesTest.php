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

	public function test_a_note_before_the_split_links_to_the_older_page(): void {
		$notes = new UpgradeNotes();
		$older = UpgradeNotes::DOCS_URL . 'v0.6/' . UpgradeNotes::OLDER_PAGE;

		$this->assertSame( $older, $notes->get_page_url( 'v0.6.0', '0.4.0' ) );
		$this->assertSame( UpgradeNotes::DOCS_URL . UpgradeNotes::OLDER_PAGE, $notes->get_page_url( 'dev-main', '0.3.0' ) );
		$this->assertSame( UpgradeNotes::DOCS_URL . 'v0.6/upgrading', $notes->get_page_url( 'v0.6.0', '0.5.0' ) );
		$this->assertSame( UpgradeNotes::DOCS_URL . 'v0.6/upgrading', $notes->get_page_url( 'v0.6.0' ) );
	}

	public function test_docs_from_before_the_split_have_every_note_on_one_page(): void {
		$this->assertSame(
			UpgradeNotes::DOCS_URL . 'v0.4/upgrading',
			( new UpgradeNotes() )->get_page_url( 'v0.4.1', '0.3.0' )
		);
	}

	public function test_the_two_pages_hold_every_release_once(): void {
		$root = dirname( __DIR__, 3 );

		require_once $root . '/bin/docs/extractor.php';
		require_once $root . '/bin/docs/generators/upgrade-notes-older.php';

		$newer = zestry_generate_upgrade_notes( $root );
		$older = zestry_generate_upgrade_notes_older( $root );

		foreach ( array_keys( ( new UpgradeNotes() )->get_all() ) as $release ) {
			$on_older = version_compare( (string) $release, UpgradeNotes::OLDER_THAN, '<' );

			$this->assertStringContainsString( "## {$release}\n", $on_older ? $older : $newer, $release );
			$this->assertStringNotContainsString( "## {$release}\n", $on_older ? $newer : $older, $release );
		}
	}

	public function test_a_release_starts_with_a_table_that_links_each_note(): void {
		$root = dirname( __DIR__, 3 );

		require_once $root . '/bin/docs/extractor.php';
		require_once $root . '/bin/docs/generators/upgrade-notes.php';

		$page = zestry_generate_upgrade_notes( $root );

		$this->assertStringContainsString( "| Change | Affects you if | Do |\n| --- | --- | --- |\n| [", $page );

		foreach ( ( new UpgradeNotes() )->get_all() as $release => $list ) {
			if ( version_compare( (string) $release, UpgradeNotes::OLDER_THAN, '<' ) ) {
				continue;
			}

			foreach ( $list as $note ) {
				$anchor = zestry_anchor( str_replace( '`', '', $note['title'] ) );

				$this->assertStringContainsString( '| [' . $note['title'] . '](#' . $anchor . ') |', $page );
				$this->assertStringContainsString( '### ' . $note['title'] . "\n", $page );
			}
		}
	}

	public function test_a_note_without_affects_says_which_modules_it_needs(): void {
		$root = dirname( __DIR__, 3 );

		require_once $root . '/bin/docs/generators/upgrade-notes.php';

		$this->assertSame( 'always', zestry_upgrade_note_affects( array() ) );
		$this->assertSame( 'you have the `cookie` module', zestry_upgrade_note_affects( array( 'cookie' ) ) );
		$this->assertSame( 'you have the `fields` or `meta-boxes` modules', zestry_upgrade_note_affects( array( 'fields', 'meta-boxes' ) ) );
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
				$this->assertMatchesRegularExpression( '/^[A-Za-z0-9-]+(?: [A-Za-z0-9-]+)*$/', str_replace( '`', '', $note['title'] ), 'A title GitHub and the docs site slug alike: ' . $note['title'] );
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
