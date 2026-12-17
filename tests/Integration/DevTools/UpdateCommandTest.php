<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\DevTools;

use Zestry\WPToolkit\DevTools\Manifest;
use Zestry\WPToolkit\DevTools\UpgradeNotes;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * `wp zt update`: taking a later toolkit without losing local work.
 *
 * Runs against a throwaway plugin under WP_PLUGIN_DIR that has really had `add`
 * copy a module into it, so the files, the manifest and the registry all agree
 * the way they would in a real plugin. An "upstream change" is then simulated by
 * rewriting the recorded hash -- the manifest is the only record of what was
 * copied, so a wrong hash there is indistinguishable from the toolkit having
 * moved on, which is exactly the condition under test.
 *
 * @covers \Zestry\WPToolkit\DevTools\Manifest
 */
final class UpdateCommandTest extends TestCase {

	private string $target_plugin_dir = '';

	public function set_up(): void {
		parent::set_up();

		$this->target_plugin_dir = untrailingslashit( WP_PLUGIN_DIR ) . '/zestry-update-test-' . uniqid();
		mkdir( $this->target_plugin_dir, 0777, true );

		file_put_contents(
			$this->target_plugin_dir . '/zestry.json',
			(string) json_encode(
				array(
					'namespace'   => 'Acme\\Plugin',
					'root'        => 'lib',
					'text_domain' => 'acme-plugin',
				),
				JSON_PRETTY_PRINT
			)
		);

		$this->run_command( 'add.php', array( 'path' ), array() );
	}

	public function tear_down(): void {
		$this->remove_dir( $this->target_plugin_dir );
		parent::tear_down();
	}

	/**
	 * `add` records what it copied, or nothing downstream can compare anything.
	 */
	public function test_adding_a_service_records_it_in_the_manifest(): void {
		$this->assertFileExists( $this->target_plugin_dir . '/zestry.lock.json' );

		$files = $this->read_manifest()['files'];
		$this->assertArrayHasKey( 'lib/Core/Modules/Path.php', $files );
	}

	public function test_a_freshly_added_plugin_is_already_up_to_date(): void {
		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( 'Everything matches the installed toolkit.', $this->stdout() );
		$this->assertStringContainsString( 'Already up to date', (string) \WP_CLI::last( 'success' )[0] );
	}

	public function test_an_upstream_change_is_taken(): void {
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( '1 file to update', $this->stdout() );
		$this->assertStringContainsString( 'Updated 1 file', (string) \WP_CLI::last( 'success' )[0] );

		// Back to what the toolkit writes, and recorded as such -- so a second
		// run has nothing left to do.
		$this->assertSame(
			Manifest::UNCHANGED,
			$this->compare()['lib/Core/Modules/Path.php'],
			'The manifest describes the tree as it now stands.'
		);
	}

	/**
	 * The file the whole manifest exists for: work an overwrite would destroy,
	 * with no upstream change to gain by destroying it.
	 */
	public function test_a_locally_edited_file_is_kept_and_named(): void {
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( '1 you have edited', $this->stdout() );
		$this->assertStringNotContainsString( 'lib/Core/Modules/Path.php', $this->stdout(), 'Nothing upstream to take, so not named.' );
		$this->assertStringContainsString(
			'hand-edited',
			(string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' )
		);
	}

	public function test_a_conflict_is_reported_and_still_kept(): void {
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( '1 conflicted', $this->stdout() );
		$this->assertStringContainsString( 'conflict  lib/Core/Modules/Path.php', $this->stdout() );
		$this->assertStringContainsString(
			'hand-edited',
			(string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' ),
			'Kept without --force, since a conflict is the consumer\'s decision.'
		);
	}

	/**
	 * A lock missing an entry, as after a merge that took one side of it: the
	 * file on disk is compared rather than taken for a new upstream file.
	 */
	public function test_an_edited_file_missing_from_the_lock_is_kept_as_a_conflict(): void {
		$this->forget_in_lock( 'lib/Core/Modules/Path.php' );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( 'conflict  lib/Core/Modules/Path.php', $this->stdout() );
		$this->assertStringContainsString(
			'hand-edited',
			(string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' ),
			'Kept, as any conflict is, without --force.'
		);
	}

	public function test_a_matching_file_missing_from_the_lock_is_recorded(): void {
		$this->forget_in_lock( 'lib/Core/Modules/Path.php' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( 'Already up to date', (string) \WP_CLI::last( 'success' )[0] );
		$this->assertArrayHasKey( 'lib/Core/Modules/Path.php', $this->read_manifest()['files'] );
	}

	/**
	 * After the package is updated and before the copy is, a module added would
	 * come from the newer release and sit beside an older kernel.
	 */
	public function test_add_refuses_until_the_copy_is_updated(): void {
		$this->set_every_from( '0.2.0' );

		$this->run_command( 'add.php', array( 'globals' ), array() );

		$this->assertStringContainsString( 'Run `wp zt update` first', (string) \WP_CLI::last( 'error' )[0] );
		$this->assertFileDoesNotExist( $this->target_plugin_dir . '/lib/Core/Modules/Globals.php' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );
		$this->run_command( 'add.php', array( 'globals' ), array() );

		$this->assertNull( \WP_CLI::last( 'error' ) );
		$this->assertFileExists( $this->target_plugin_dir . '/lib/Core/Modules/Globals.php' );
	}

	/**
	 * `update` deletes a recorded file the toolkit no longer ships. A lock
	 * entry that climbs out of the copied folder would make that a file
	 * outside the plugin.
	 */
	public function test_a_lock_path_outside_the_plugin_is_refused(): void {
		$outside = dirname( $this->target_plugin_dir ) . '/zestry-outside-' . uniqid() . '.txt';
		file_put_contents( $outside, 'keep me' );

		$manifest = $this->read_manifest();
		$relative = 'lib/Core/Modules/../../../../' . basename( $outside );

		$manifest['files'][ $relative ] = array(
			'hash' => hash( 'sha256', 'keep me' ),
			'from' => '0.0.1',
		);
		file_put_contents( $this->target_plugin_dir . '/zestry.lock.json', (string) json_encode( $manifest ) );

		try {
			$this->run_command( 'update.php', array(), array( 'yes' => true ) );

			$this->assertFileExists( $outside );
			$this->assertStringContainsString( 'records a path that is not inside the plugin', (string) \WP_CLI::last( 'error' )[0] );
		} finally {
			if ( is_file( $outside ) ) {
				unlink( $outside );
			}
		}
	}

	/**
	 * The namespace is written into copied PHP source, and the root decides
	 * where the copy goes, so a hand-edited zestry.json is checked on read.
	 */
	public function test_a_zestry_json_value_init_would_not_write_is_refused(): void {
		file_put_contents(
			$this->target_plugin_dir . '/zestry.json',
			(string) json_encode(
				array(
					'namespace'   => 'Acme\\Plugin;system(1);//',
					'root'        => '../elsewhere',
					'text_domain' => 'acme-plugin',
				)
			)
		);

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$error = (string) \WP_CLI::last( 'error' )[0];
		$this->assertStringContainsString( 'is not a PHP namespace', $error );
		$this->assertStringContainsString( 'is not a folder inside the plugin', $error );
	}

	/**
	 * A kept file has to survive the next run too.
	 *
	 * Recording a kept file under its edited hash made the second run read the
	 * edit as the copy and the toolkit as having moved on, so the file came back
	 * as an upstream change and was replaced without `--force` or a mention.
	 * It takes a second file with an upstream change to get there: with nothing
	 * to replace, the first run stops before recording anything.
	 *
	 * @dataProvider provide_kept_states
	 *
	 * @param bool        $upstream Whether the toolkit also changed the file.
	 * @param string      $reported What the second run says about it.
	 * @param string|null $from     The release its entry ends at; null for the installed one.
	 */
	public function test_a_kept_file_is_still_kept_on_the_next_run( bool $upstream, string $reported, ?string $from ): void {
		$this->run_command( 'add.php', array( 'globals' ), array() );
		$this->pretend_upstream_changed( 'lib/Core/Modules/Globals.php' );

		if ( $upstream ) {
			$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );
		}

		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );
		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( $reported, $this->stdout() );
		$this->assertStringContainsString(
			'hand-edited',
			(string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' )
		);

		$entry = $this->read_manifest()['files']['lib/Core/Modules/Path.php'];
		$this->assertNotSame( hash( 'sha256', '<?php // hand-edited' ), $entry['hash'], 'Still the copy, not the edit.' );

		$this->assertSame( $from ?? ( new Manifest() )->get_toolkit_version(), $entry['from'] );
	}

	/**
	 * Declining the prompt writes nothing, the lock included: dropping a deleted
	 * module's entries is one of the writes the prompt asks about.
	 */
	public function test_declining_the_prompt_leaves_the_lock_as_it_was(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );
		$this->remove_dir( $this->target_plugin_dir . '/lib/Core/Modules/Ajax' );

		$before = $this->read_manifest();

		// No --yes: end of input answers the prompt no.
		$this->run_command( 'update.php', array(), array() );

		$this->assertSame( $before, $this->read_manifest() );
	}

	/**
	 * A module deleted from the plugin that another still needs is named, with
	 * the command that puts it back: update copies only what is there.
	 */
	public function test_a_dependency_that_is_not_copied_in_is_named(): void {
		$this->run_command( 'add.php', array( 'admin-pages' ), array() );
		unlink( $this->target_plugin_dir . '/lib/Core/Modules/Cookie.php' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringContainsString( '"admin-pages" needs the "cookie" module, which is not copied in. `wp zt add cookie` adds it.', $this->stdout() );
	}

	/**
	 * A file an earlier release copied into a module that is still installed,
	 * which the toolkit no longer ships: removed or renamed upstream. Left as
	 * it was copied, it is deleted and dropped from the lock -- it used to
	 * read as unchanged and stay, shipping a class nothing loads.
	 */
	public function test_a_file_the_toolkit_no_longer_ships_is_deleted(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		$this->pretend_copied( 'lib/Core/Modules/Ajax/Retired.php', '<?php // shipped once' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );
		$this->assertFileExists( $this->target_plugin_dir . '/lib/Core/Modules/Ajax/Retired.php', 'A dry run deletes nothing.' );

		\WP_CLI::reset();
		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertFileDoesNotExist( $this->target_plugin_dir . '/lib/Core/Modules/Ajax/Retired.php' );
		$this->assertArrayNotHasKey( 'lib/Core/Modules/Ajax/Retired.php', $this->read_manifest()['files'] );
	}

	/**
	 * A case-only rename upstream retires the old spelling. On a case-insensitive
	 * file system that is the file just written, so it must not be deleted.
	 * A symlink stands in for the second spelling, which Linux cannot otherwise make.
	 */
	public function test_a_retired_path_that_is_the_file_just_written_is_kept(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );

		$dir = $this->target_plugin_dir . '/lib/Core/Modules/Ajax';
		// On a case-insensitive file system the second spelling is already the same file.
		if ( ! file_exists( $dir . '/ajax.php' ) ) {
			symlink( $dir . '/Ajax.php', $dir . '/ajax.php' );
		}

		$manifest = $this->read_manifest();
		$manifest['files']['lib/Core/Modules/Ajax/ajax.php'] = $manifest['files']['lib/Core/Modules/Ajax/Ajax.php'];
		\file_put_contents( $this->target_plugin_dir . '/zestry.lock.json', (string) \json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertFileExists( $dir . '/Ajax.php' );
		$this->assertStringContainsString( 'class Ajax', (string) \file_get_contents( $dir . '/Ajax.php' ) );
	}

	/**
	 * Edited, it is yours: kept and named on every run until you delete it,
	 * or --force does.
	 */
	public function test_an_edited_file_the_toolkit_no_longer_ships_is_kept_until_forced(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		$this->pretend_copied( 'lib/Core/Modules/Ajax/Retired.php', '<?php // shipped once' );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Ajax/Retired.php', '<?php // shipped once, then edited' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertFileExists( $this->target_plugin_dir . '/lib/Core/Modules/Ajax/Retired.php' );
		$this->assertStringContainsString( 'lib/Core/Modules/Ajax/Retired.php (edited', $this->stdout() );

		\WP_CLI::reset();
		$this->run_command( 'update.php', array(), array( 'yes' => true, 'force' => true ) );

		$this->assertFileDoesNotExist( $this->target_plugin_dir . '/lib/Core/Modules/Ajax/Retired.php' );
		$this->assertArrayNotHasKey( 'lib/Core/Modules/Ajax/Retired.php', $this->read_manifest()['files'] );
	}

	/**
	 * An update that fails halfway never wrote over the edited files it was
	 * keeping, so there is nothing to put back.
	 */
	public function test_a_failed_update_leaves_the_kept_files_as_they_were(): void {
		$this->run_command( 'add.php', array( 'globals' ), array() );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		// Globals is copied after Path, and a directory where its file belongs is
		// a write nothing can make.
		$this->pretend_upstream_changed( 'lib/Core/Modules/Globals.php' );
		unlink( $this->target_plugin_dir . '/lib/Core/Modules/Globals.php' );
		mkdir( $this->target_plugin_dir . '/lib/Core/Modules/Globals.php' );

		$before = $this->read_manifest();

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertSame( '<?php // hand-edited', (string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' ) );
		$this->assertStringContainsString( 'The update stopped partway', (string) \WP_CLI::last( 'error' )[0] );
		$this->assertSame( $before, $this->read_manifest(), 'Nothing was recorded.' );
	}

	/**
	 * An update that stopped after writing a file left its old record behind.
	 * The file already is what the toolkit writes, so the next run counts it as
	 * up to date and records it, rather than calling it a conflict only
	 * `--force` clears.
	 */
	public function test_a_file_already_updated_is_up_to_date_whatever_the_lock_says(): void {
		$relative = 'lib/Core/Modules/Path.php';
		$current  = (string) file_get_contents( $this->target_plugin_dir . '/' . $relative );

		$this->pretend_upstream_changed( $relative );
		file_put_contents( $this->target_plugin_dir . '/' . $relative, $current );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertSame( 'Already up to date.', (string) \WP_CLI::last( 'success' )[0] );
		$this->assertSame( hash( 'sha256', $current ), $this->read_manifest()['files'][ $relative ]['hash'], 'The record now describes the copy.' );
	}

	/**
	 * A lock from before `from` existed is written back in the current format
	 * by an update with nothing to do, and every file it confirms gets the
	 * installed release.
	 */
	public function test_an_update_with_nothing_to_do_upgrades_an_old_lock(): void {
		$files = array();

		foreach ( $this->read_manifest()['files'] as $relative => $entry ) {
			$files[ $relative ] = $entry['hash'];
		}

		file_put_contents(
			$this->target_plugin_dir . '/zestry.lock.json',
			(string) json_encode(
				array(
					'version' => '0.1.0',
					'files'   => $files,
				)
			)
		);

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( 'Already up to date', (string) \WP_CLI::last( 'success' )[0] );

		$manifest = $this->read_manifest();
		$this->assertSame( Manifest::FORMAT, $manifest['version'] );
		$this->assertSame(
			array(
				'hash' => $files['lib/Core/Modules/Path.php'],
				'from' => ( new Manifest() )->get_toolkit_version(),
			),
			$manifest['files']['lib/Core/Modules/Path.php']
		);
	}

	/**
	 * A dry run reads an old lock and leaves it as it was.
	 */
	public function test_a_dry_run_does_not_upgrade_an_old_lock(): void {
		$lock = (string) json_encode(
			array(
				'version' => '0.1.0',
				'files'   => array( 'lib/Core/Modules/Path.php' => $this->read_manifest()['files']['lib/Core/Modules/Path.php']['hash'] ),
			)
		);

		file_put_contents( $this->target_plugin_dir . '/zestry.lock.json', $lock );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertSame( $lock, (string) file_get_contents( $this->target_plugin_dir . '/zestry.lock.json' ) );
	}

	/**
	 * The report names the release each file behind was copied from, and only
	 * those: a file the toolkit still writes as it was copied is not behind,
	 * however old its entry.
	 */
	public function test_the_report_names_only_the_files_behind(): void {
		$this->run_command( 'add.php', array( 'globals' ), array() );
		$this->pretend_upstream_changed( 'lib/Core/Modules/Globals.php' );

		$manifest = $this->read_manifest();
		$manifest['files']['lib/Core/Modules/Path.php']['from'] = '0.0.0';
		file_put_contents( $this->target_plugin_dir . '/zestry.lock.json', (string) json_encode( $manifest ) );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertMatchesRegularExpression( '/^Behind wp-toolkit \S+: 1 file from 0\.0\.1\.$/m', $this->stdout() );
		$this->assertStringNotContainsString( '0.0.0', $this->stdout() );
	}

	public function test_nothing_behind_reports_no_release_line(): void {
		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringNotContainsString( 'Behind', $this->stdout() );
	}

	/**
	 * A copy from before a release with hand changes is told about them, on a
	 * dry run too, and only about the ones for modules it has.
	 */
	public function test_a_copy_older_than_a_release_lists_its_hand_changes(): void {
		$this->set_every_from( '0.2.0' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$notes = ( new UpgradeNotes() )->get_all()['0.3.0'];

		$this->assertStringContainsString( 'Changes to make yourself (' . UpgradeNotes::DOCS_URL . 'upgrading):', $this->stdout() );
		$this->assertStringContainsString( '  0.3.0  ' . $notes[1]['summary'], $this->stdout() );
		$this->assertStringNotContainsString( $notes[0]['summary'], $this->stdout(), 'The cookie note reached a plugin without the cookie module.' );
	}

	public function test_a_module_note_reaches_a_plugin_with_the_module(): void {
		$this->run_command( 'add.php', array( 'cookie' ), array() );
		$this->set_every_from( '0.2.0' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringContainsString( ( new UpgradeNotes() )->get_all()['0.3.0'][0]['summary'], $this->stdout() );
	}

	public function test_a_copy_from_the_toolkit_installed_lists_no_hand_changes(): void {
		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringNotContainsString( 'Changes to make yourself', $this->stdout() );
	}

	/**
	 * After the update the files date from the toolkit installed, so the next
	 * run has nothing to say.
	 */
	public function test_hand_changes_stop_showing_once_updated(): void {
		$this->set_every_from( '0.2.0' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );
		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringNotContainsString( 'Changes to make yourself', $this->stdout() );
	}

	/**
	 * The two states an update keeps a file in.
	 *
	 * An edited file is only counted, and its entry moves to the installed
	 * release, since the toolkit still writes its copy exactly. A conflict is
	 * named, and its entry stays at the release it was copied from.
	 *
	 * @return array<string, array{bool, string, string|null}>
	 */
	public static function provide_kept_states(): array {
		return array(
			'edited'   => array( false, '1 you have edited', null ),
			'conflict' => array( true, 'conflict  lib/Core/Modules/Path.php', '0.0.1' ),
		);
	}

	/**
	 * An upstream file's diff is the upstream change alone, since the file on
	 * disk is still the copy.
	 */
	public function test_diff_shows_an_upstream_change(): void {
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );

		$this->run_command(
			'update.php',
			array(),
			array(
				'dry-run' => true,
				'diff'    => true,
			)
		);

		$this->assertStringContainsString( '--- lib/Core/Modules/Path.php (yours)', $this->stdout() );
		$this->assertMatchesRegularExpression( '/^\+\+\+ lib\/Core\/Modules\/Path\.php \(wp-toolkit .+\)$/m', $this->stdout() );
		$this->assertStringContainsString( "\n-what an earlier release wrote\n", $this->stdout() );
		$this->assertStringContainsString( "\n+namespace Acme\\Plugin\\Core\\Modules;", $this->stdout() );
	}

	/**
	 * A conflict's diff is what `--force` would do: the edit going, upstream
	 * arriving.
	 */
	public function test_diff_shows_what_force_would_do_to_a_conflict(): void {
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		$this->run_command(
			'update.php',
			array(),
			array(
				'dry-run' => true,
				'diff'    => true,
			)
		);

		$this->assertStringContainsString( "\n-<?php // hand-edited\n", $this->stdout() );
	}

	/**
	 * An edited file has nothing to take, so it has no diff -- unless `--force`
	 * is about to discard it.
	 *
	 * @dataProvider provide_force
	 *
	 * @param bool $force Whether `--force` is given.
	 */
	public function test_diff_shows_an_edited_file_only_under_force( bool $force ): void {
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		$this->run_command(
			'update.php',
			array(),
			array(
				'dry-run' => true,
				'diff'    => true,
				'force'   => $force,
			)
		);

		$this->assertSame( $force, str_contains( $this->stdout(), '-<?php // hand-edited' ) );
	}

	/**
	 * With and without `--force`.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function provide_force(): array {
		return array(
			'without --force' => array( false ),
			'with --force'    => array( true ),
		);
	}

	public function test_no_diff_without_the_flag(): void {
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringNotContainsString( '--- ', $this->stdout() );
	}

	public function test_force_replaces_an_edited_file(): void {
		file_put_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php', '<?php // hand-edited' );

		$this->run_command(
			'update.php',
			array(),
			array(
				'yes'   => true,
				'force' => true,
			)
		);

		$this->assertStringContainsString( 'edited    lib/Core/Modules/Path.php', $this->stdout(), 'Named, since this run discards it.' );

		$contents = (string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' );
		$this->assertStringNotContainsString( 'hand-edited', $contents );
		$this->assertStringContainsString( 'namespace Acme\\Plugin\\Core\\Modules;', $contents );
	}

	public function test_a_dry_run_reports_without_writing(): void {
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );
		$before = (string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringContainsString( '1 file to update', $this->stdout() );
		$this->assertStringContainsString( 'Dry run; nothing written', (string) \WP_CLI::last( 'success' )[0] );
		$this->assertSame(
			$before,
			(string) file_get_contents( $this->target_plugin_dir . '/lib/Core/Modules/Path.php' )
		);
	}

	/**
	 * A plugin initialized before manifests existed still has to be updatable;
	 * it just cannot be told which side of a difference moved.
	 */
	public function test_without_a_manifest_it_says_so_rather_than_refusing(): void {
		unlink( $this->target_plugin_dir . '/zestry.lock.json' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertNotNull( \WP_CLI::last( 'warning' ) );
		$this->assertStringContainsString( 'No zestry.lock.json', (string) \WP_CLI::last( 'warning' )[0] );
		$this->assertNotNull( \WP_CLI::last( 'success' ) );
	}

	/**
	 * Nothing outside `Core/` is the toolkit's to replace.
	 */
	public function test_the_consumers_own_modules_are_never_touched(): void {
		wp_mkdir_p( $this->target_plugin_dir . '/lib/Modules' );
		file_put_contents( $this->target_plugin_dir . '/lib/Modules/Shortcode.php', '<?php // mine' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertSame(
			'<?php // mine',
			(string) file_get_contents( $this->target_plugin_dir . '/lib/Modules/Shortcode.php' )
		);
		$this->assertArrayNotHasKey( 'lib/Modules/Shortcode.php', $this->read_manifest()['files'] );
	}

	/**
	 * What the run says it will change and what it says it changed are one piece
	 * of work, so they say the same number. This has been wrong in both
	 * directions: counting files a deleted module made unwritable, and counting
	 * every file the tree copy touched.
	 */
	public function test_the_prompt_and_the_result_agree(): void {
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );

		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertStringContainsString( '1 file to update', $this->stdout() );
		$this->assertStringContainsString( 'Updated 1 file.', (string) \WP_CLI::last( 'success' )[0] );
	}

	/**
	 * And the number is what changed, not the size of the tree that was walked
	 * to change it -- the copy rewrites whole directories on purpose.
	 */
	public function test_the_count_is_not_the_size_of_the_tree(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		$this->pretend_upstream_changed( 'lib/Core/Modules/Path.php' );

		\WP_CLI::reset();
		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$copied = count( $this->read_manifest()['files'] );

		$this->assertGreaterThan( 5, $copied, 'The tree is big enough for the two numbers to differ.' );
		$this->assertStringContainsString( 'Updated 1 file.', (string) \WP_CLI::last( 'success' )[0] );
	}

	/**
	 * There is no `remove module`, so taking one out is a directory delete —
	 * after which an update copies what the plugin has, and this module is not
	 * it. Saying "missing" would promise a write that cannot happen.
	 */
	public function test_a_deleted_module_is_reported_as_removed_rather_than_missing(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		$this->remove_dir( $this->target_plugin_dir . '/lib/Core/Modules/Ajax' );

		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringContainsString( 'removed with the "ajax" module', $this->stdout() );
		$this->assertStringContainsString( 'wp zt add ajax', $this->stdout() );
		$this->assertStringNotContainsString( 'missing', $this->stdout() );
	}

	/**
	 * And the lock catches up, so the same phantom is not reported for as long
	 * as the plugin exists.
	 */
	public function test_a_deleted_module_is_dropped_from_the_lock(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		$this->remove_dir( $this->target_plugin_dir . '/lib/Core/Modules/Ajax' );

		// A dry run writes nothing, the lock included.
		$before = $this->read_manifest();
		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );
		$this->assertSame( $before, $this->read_manifest(), 'A dry run left the lock as it was.' );

		\WP_CLI::reset();
		$this->run_command( 'update.php', array(), array() );

		foreach ( array_keys( $this->read_manifest()['files'] ) as $recorded ) {
			$this->assertStringNotContainsString( 'Modules/Ajax', $recorded );
		}

		\WP_CLI::reset();
		$this->run_command( 'update.php', array(), array( 'dry-run' => true ) );

		$this->assertStringNotContainsString( 'removed', $this->stdout(), 'Reported once, then gone.' );
	}

	/**
	 * A file deleted from a module that is still installed is genuinely missing,
	 * and an update does write it back.
	 */
	public function test_a_deleted_file_inside_an_installed_module_is_restored(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		unlink( $this->target_plugin_dir . '/lib/Core/Modules/Ajax/AjaxAction.php' );

		\WP_CLI::reset();
		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$this->assertFileExists( $this->target_plugin_dir . '/lib/Core/Modules/Ajax/AjaxAction.php' );
	}

	/**
	 * The count is what was written, not what was planned — the two differ
	 * exactly when a copy cannot happen, which is when a wrong number is worst.
	 */
	public function test_the_count_reports_what_was_written(): void {
		$this->run_command( 'add.php', array( 'ajax' ), array() );
		$this->remove_dir( $this->target_plugin_dir . '/lib/Core/Modules/Ajax' );

		\WP_CLI::reset();
		$this->run_command( 'update.php', array(), array( 'yes' => true ) );

		$success = \WP_CLI::last( 'success' );

		$this->assertNotNull( $success );
		$this->assertStringNotContainsString( 'Updated 2 files', (string) $success[0] );
	}

	/**
	 * Put a file on disk and in the lock, as if an earlier release had copied it.
	 *
	 * @param string $relative Plugin-relative path.
	 * @param string $contents What was copied.
	 */
	private function pretend_copied( string $relative, string $contents ): void {
		file_put_contents( $this->target_plugin_dir . '/' . $relative, $contents );

		$manifest = $this->read_manifest();

		$manifest['files'][ $relative ] = array(
			'hash' => hash( 'sha256', $contents ),
			'from' => '0.0.1',
		);

		file_put_contents(
			$this->target_plugin_dir . '/zestry.lock.json',
			(string) json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);
	}

	/**
	 * Rewrite a recorded hash so the file reads as changed upstream.
	 *
	 * The manifest is the only record of what was copied, so a hash that does
	 * not match what the toolkit now renders is precisely the upstream-moved
	 * condition -- no second checkout of this package needed to produce it.
	 *
	 * @param string $relative Plugin-relative path.
	 * @return void
	 */
	private function pretend_upstream_changed( string $relative ): void {
		$manifest = $this->read_manifest();

		$manifest['files'][ $relative ] = array(
			'hash' => hash( 'sha256', 'what an earlier release wrote' ),
			'from' => '0.0.1',
		);

		file_put_contents(
			$this->target_plugin_dir . '/zestry.lock.json',
			(string) json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);

		// The disk has to match the record, or the file reads as edited too.
		file_put_contents( $this->target_plugin_dir . '/' . $relative, 'what an earlier release wrote' );
	}

	/**
	 * Drop a file's entry from the lock, leaving the file on disk.
	 *
	 * @param string $relative Plugin-relative path.
	 * @return void
	 */
	private function forget_in_lock( string $relative ): void {
		$manifest = $this->read_manifest();
		unset( $manifest['files'][ $relative ] );

		file_put_contents(
			$this->target_plugin_dir . '/zestry.lock.json',
			(string) json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);
	}

	/**
	 * The manifest as JSON.
	 *
	 * @return array{version: int, files: array<string, array{hash: string, from: string|null}>}
	 */
	private function read_manifest(): array {
		return (array) json_decode( (string) file_get_contents( $this->target_plugin_dir . '/zestry.lock.json' ), true );
	}

	/**
	 * Pretend every copied file came from an older release.
	 *
	 * @param string $from The release to record.
	 * @return void
	 */
	private function set_every_from( string $from ): void {
		$manifest = $this->read_manifest();

		foreach ( array_keys( $manifest['files'] ) as $relative ) {
			$manifest['files'][ $relative ]['from'] = $from;
		}

		file_put_contents( $this->target_plugin_dir . '/zestry.lock.json', (string) json_encode( $manifest ) );
	}

	/**
	 * Classify the copied tree as `update` would, for asserting on afterwards.
	 *
	 * @return array<string, string>
	 */
	private function compare(): array {
		$plugin  = ( new Plugin( dirname( __DIR__, 3 ) . '/plugin.php', 'zestry-update-test' ) )->declare_multiple( $this->get_toolkit_modules() );
		$copier  = $plugin->get( \Zestry\WPToolkit\DevTools\Copier::class );
		$rendered = $copier->render_directory(
			dirname( __DIR__, 3 ) . '/src/Modules',
			$this->target_plugin_dir . '/lib/Core/Modules',
			'Acme\\Plugin\\Core',
			'acme-plugin'
		);

		$relative = array();
		$root     = $this->target_plugin_dir . '/';

		foreach ( $rendered as $absolute => $hash ) {
			$relative[ substr( $absolute, strlen( $root ) ) ] = $hash;
		}

		return $plugin->get( Manifest::class )->compare( $this->target_plugin_dir, $relative );
	}

	/**
	 * Run one devtool command against the throwaway plugin.
	 *
	 * @param string               $file       Path under `commands/`.
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 * @return void
	 */
	private function run_command( string $file, array $args, array $assoc_args ): void {
		\WP_CLI::reset();

		$package_plugin = ( new Plugin( dirname( __DIR__, 3 ) . '/plugin.php', 'zestry-update-test' ) )->declare_multiple( $this->get_toolkit_modules() );

		/** @var Command $command */
		$command = require dirname( __DIR__, 3 ) . '/resources/commands/' . $file;
		$package_plugin->wire( $command );
		$command->set_arguments( $args, $assoc_args );

		$previous_cwd = (string) getcwd();
		chdir( $this->target_plugin_dir );

		try {
			$command->handle( $args, $assoc_args );
		} finally {
			chdir( $previous_cwd );
		}
	}

	/**
	 * Everything the run wrote to STDOUT, as one string.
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
}
