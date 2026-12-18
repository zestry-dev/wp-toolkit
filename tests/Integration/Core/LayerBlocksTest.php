<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use WP_Block_Type_Registry;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Modules\Blocks\Blocks;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Blocks across layers: each layer builds its own `build/blocks`, and the
 * blocks module registers what the layers' `paths` lists leave.
 *
 * With a manifest in every layer nothing is walked. A layer whose blocks are
 * all used registers in one call; one that lost a block registers the rest one by one.
 *
 * @covers \Zestry\WPToolkit\Modules\Blocks\Blocks
 */
final class LayerBlocksTest extends TestCase {

	public function tear_down(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( array_keys( $registry->get_all_registered() ) as $name ) {
			if ( str_starts_with( $name, 'zestry-test/' ) ) {
				$registry->unregister( $name );
			}
		}

		parent::tear_down();
	}

	public function test_a_layers_block_is_registered_beside_the_plugins(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( 'extras/', 'hero', 'Hero' );

		$blocks = $this->start();

		$this->assertSame( 'Notice', $this->get_title( 'notice' ) );
		$this->assertSame( 'Hero', $this->get_title( 'hero' ) );
		$this->assertSame(
			array(
				'hero'   => $this->plugin_dir . '/extras/build/blocks/hero',
				'notice' => $this->plugin_dir . '/build/blocks/notice',
			),
			$blocks->get_discovered_blocks()
		);
	}

	public function test_a_block_only_a_layer_has_is_registered(): void {
		$this->write_block( 'extras/', 'hero', 'Hero' );

		$this->start();

		$this->assertSame( 'Hero', $this->get_title( 'hero' ) );
	}

	public function test_one_block_in_two_layers_without_an_override_throws(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( 'extras/', 'notice', 'Extras Notice' );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file build/blocks/notice/block.json' );

		$this->start();
	}

	public function test_an_overridden_block_registers_the_layers_copy(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( 'extras/', 'notice', 'Extras Notice' );

		$blocks = $this->start( array( 'override' => array( 'build/blocks/notice' ) ) );

		$this->assertSame( 'Extras Notice', $this->get_title( 'notice' ) );
		$this->assertSame( array( 'notice' => $this->plugin_dir . '/extras/build/blocks/notice' ), $blocks->get_discovered_blocks() );
	}

	public function test_a_removed_block_is_not_registered(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( '', 'banner', 'Banner' );

		$this->start( array( 'remove' => array( 'build/blocks/banner' ) ) );

		$this->assertSame( 'Notice', $this->get_title( 'notice' ) );
		$this->assertNull( $this->get_title( 'banner' ) );
	}

	/**
	 * With one layer holding blocks but an entry about them, the one-call path is not taken.
	 */
	public function test_a_removed_block_is_not_registered_from_the_plugins_manifest(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( '', 'banner', 'Banner' );
		$this->write_manifest( '', array( 'notice' => 'Notice', 'banner' => 'Banner' ) );

		$this->start( array( 'remove' => array( 'build/blocks/banner' ) ) );

		$this->assertSame( 'Notice', $this->get_title( 'notice' ) );
		$this->assertNull( $this->get_title( 'banner' ) );
	}

	public function test_manifests_in_every_layer_register_both_layers(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( 'extras/', 'hero', 'Hero' );
		$this->write_manifest( '', array( 'notice' => 'Notice' ) );
		$this->write_manifest( 'extras/', array( 'hero' => 'Hero' ) );

		$blocks = $this->start();

		$this->assertSame( 'Notice', $this->get_title( 'notice' ) );
		$this->assertSame( 'Hero', $this->get_title( 'hero' ) );
		$this->assertSame( array( 'hero', 'notice' ), array_keys( $blocks->get_discovered_blocks() ) );
	}

	/**
	 * The manifest is the source of truth when there is one, so its title wins over block.json's.
	 */
	public function test_an_overridden_block_with_manifests_registers_from_the_layers_manifest(): void {
		$this->write_block( '', 'notice', 'Notice on disk' );
		$this->write_block( '', 'hero', 'Hero on disk' );
		$this->write_block( 'extras/', 'notice', 'Extras notice on disk' );
		$this->write_manifest( '', array( 'notice' => 'Notice', 'hero' => 'Hero' ) );
		$this->write_manifest( 'extras/', array( 'notice' => 'Extras Notice' ) );

		$this->start( array( 'override' => array( 'build/blocks/notice' ) ) );

		$this->assertSame( 'Extras Notice', $this->get_title( 'notice' ) );
		$this->assertSame( 'Hero', $this->get_title( 'hero' ) );
	}

	public function test_one_block_in_two_layers_manifests_without_an_override_throws(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( 'extras/', 'notice', 'Extras Notice' );
		$this->write_manifest( '', array( 'notice' => 'Notice' ) );
		$this->write_manifest( 'extras/', array( 'notice' => 'Extras Notice' ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file build/blocks/notice' );

		$this->start();
	}

	/**
	 * A misspelt block entry is reported, even though no manifest lists it.
	 */
	public function test_removing_a_block_no_layer_built_throws(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( 'extras/', 'hero', 'Hero' );
		$this->write_manifest( '', array( 'notice' => 'Notice' ) );
		$this->write_manifest( 'extras/', array( 'hero' => 'Hero' ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'lists build/blocks/notise under `paths.remove`, but no earlier layer has that file.' );

		$this->start( array( 'remove' => array( 'build/blocks/notise' ) ) );
	}

	/**
	 * A layer without a manifest means walking every layer's folder.
	 */
	public function test_a_layer_without_a_manifest_falls_back_to_walking(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_block( 'extras/', 'hero', 'Hero' );
		$this->write_manifest( '', array( 'notice' => 'Notice' ) );

		$blocks = $this->start();

		$this->assertSame( 'Notice', $this->get_title( 'notice' ) );
		$this->assertSame( 'Hero', $this->get_title( 'hero' ) );
		$this->assertSame( array( 'hero', 'notice' ), array_keys( $blocks->get_discovered_blocks() ) );
	}

	public function test_removing_every_block_folder_registers_nothing(): void {
		$this->write_block( '', 'notice', 'Notice' );
		$this->write_manifest( '', array( 'notice' => 'Notice' ) );

		$blocks = $this->start( array( 'remove' => array( 'build/blocks' ) ) );

		$this->assertNull( $this->get_title( 'notice' ) );
		$this->assertSame( array(), $blocks->get_discovered_blocks() );
	}

	public function test_no_layer_with_blocks_registers_nothing(): void {
		$this->assertSame( array(), $this->start()->get_discovered_blocks() );
	}

	/**
	 * Adds `extras` with the given `paths` lists, starts the plugin, and fires `init`.
	 *
	 * @param array<string, string[]> $paths Extras's `paths`.
	 * @return Blocks
	 */
	private function start( array $paths = array() ): Blocks {
		if ( ! is_dir( $this->plugin_dir . '/extras' ) ) {
			mkdir( $this->plugin_dir . '/extras' );
		}

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => $paths ) )->run();

		$blocks = $this->plugin->get( Blocks::class );
		do_action( 'init' );

		return $blocks;
	}

	/**
	 * Writes a built block's block.json under a layer.
	 *
	 * @param string $layer The layer's folder relative to the plugin, with a trailing slash, or empty.
	 * @param string $dir   The block's folder name.
	 * @param string $title Its title.
	 * @return void
	 */
	private function write_block( string $layer, string $dir, string $title ): void {
		$this->write_plugin_file(
			$layer . 'build/blocks/' . $dir . '/block.json',
			(string) wp_json_encode(
				array(
					'apiVersion' => 3,
					'name'       => 'zestry-test/' . $dir,
					'title'      => $title,
					'category'   => 'widgets',
				)
			)
		);
	}

	/**
	 * Writes a layer's blocks manifest, as `wp-scripts build --blocks-manifest` does.
	 *
	 * @param string                $layer  The layer's folder relative to the plugin, with a trailing slash, or empty.
	 * @param array<string, string> $blocks Titles by block folder name.
	 * @return void
	 */
	private function write_manifest( string $layer, array $blocks ): void {
		$rows = '';

		foreach ( $blocks as $dir => $title ) {
			$rows .= "'{$dir}' => array( 'name' => 'zestry-test/{$dir}', 'title' => '{$title}', 'category' => 'widgets', 'apiVersion' => 3 ),\n";
		}

		$this->write_plugin_file( $layer . 'build/blocks-manifest.php', "<?php\nreturn array(\n{$rows});\n" );
	}

	/**
	 * The registered title of one of this plugin's blocks, or null when it is not registered.
	 *
	 * @param string $dir The block's folder name.
	 * @return string|null
	 */
	private function get_title( string $dir ): ?string {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'zestry-test/' . $dir );

		return null === $type ? null : $type->title;
	}
}
