<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Core;

use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Modules\Assets\Assets;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * Built assets across layers: each layer writes its own `build/assets-manifest.php`,
 * and the assets module registers every layer's rows, from that layer's URL.
 *
 * @covers \Zestry\WPToolkit\Modules\Assets\Assets
 * @covers \Zestry\WPToolkit\Kernel\Layers::get_url
 */
final class LayerAssetsTest extends TestCase {

	public function tear_down(): void {
		foreach ( array( 'zestry-test_settings', 'zestry-test_reports', 'zestry-test_shared-toolbar', 'zestry-test_shared-charts' ) as $handle ) {
			wp_deregister_script( $handle );
			wp_deregister_style( $handle );
		}

		parent::tear_down();
	}

	public function test_a_layers_entry_registers_from_the_layers_build(): void {
		$this->write_manifest( '', array( $this->entry( 'settings' ) ) );
		$this->write_manifest( 'extras/', array( $this->entry( 'reports', true ) ) );

		$this->start();

		$this->assertSame( $this->url( '', 'build/entries/settings.js' ), wp_scripts()->registered['zestry-test_settings']->src );
		$this->assertSame( $this->url( 'extras/', 'build/entries/reports.js' ), wp_scripts()->registered['zestry-test_reports']->src );
		$this->assertSame( $this->url( 'extras/', 'build/entries/reports.css' ), wp_styles()->registered['zestry-test_reports']->src );
	}

	public function test_each_row_names_its_layer(): void {
		$this->write_manifest( '', array( $this->entry( 'settings' ) ) );
		$this->write_manifest( 'extras/', array( $this->shared( 'charts' ) ) );

		$assets = $this->start();

		$this->assertSame( 'base', $assets->get_entries()['settings']['layer'] );
		$this->assertSame( 'extras', $assets->get_shared_packages()['charts']['layer'] );
		$this->assertArrayNotHasKey( 'from', $assets->get_build_manifest()['zestry-test_settings'] );
	}

	public function test_one_entry_in_two_layers_throws(): void {
		$this->write_manifest( '', array( $this->entry( 'settings' ) ) );
		$this->write_manifest( 'extras/', array( $this->entry( 'settings' ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers build the entry "settings"' );
		$this->expectExceptionMessage( 'An entry cannot be replaced, so rename one of them.' );

		$this->start();
	}

	public function test_one_shared_package_in_two_layers_without_an_override_throws(): void {
		$this->write_manifest( '', array( $this->shared( 'toolbar' ) ) );
		$this->write_manifest( 'extras/', array( $this->shared( 'toolbar' ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'Two layers have the file build/shared/toolbar' );

		$this->start();
	}

	/**
	 * Every importer depends on the handle, so the replacement reaches them with no rebuild.
	 */
	public function test_an_overridden_shared_package_registers_the_layers_build_under_the_same_handle(): void {
		$this->write_manifest( '', array( $this->shared( 'toolbar' ), $this->entry( 'settings', false, array( 'zestry-test_shared-toolbar' ) ) ) );
		$this->write_manifest( 'extras/', array( $this->shared( 'toolbar' ) ) );

		$assets = $this->start( array( 'override' => array( 'build/shared/toolbar' ) ) );

		$this->assertSame( $this->url( 'extras/', 'build/shared/toolbar/index.js' ), wp_scripts()->registered['zestry-test_shared-toolbar']->src );
		$this->assertSame( 'zestry-test_shared-toolbar', $assets->get_shared_handle( 'toolbar' ) );
		$this->assertSame( array( 'zestry-test_shared-toolbar' ), wp_scripts()->registered['zestry-test_settings']->deps );
	}

	public function test_a_removed_shared_package_is_not_registered(): void {
		$this->write_manifest( '', array( $this->shared( 'toolbar' ), $this->shared( 'charts' ) ) );

		$assets = $this->start( array( 'remove' => array( 'build/shared/toolbar' ) ) );

		$this->assertSame( array( 'charts' ), array_keys( $assets->get_shared_packages() ) );
		$this->assertArrayNotHasKey( 'zestry-test_shared-toolbar', wp_scripts()->registered );
	}

	public function test_a_removed_shared_folder_removes_every_package(): void {
		$this->write_manifest( '', array( $this->shared( 'toolbar' ), $this->shared( 'charts' ), $this->entry( 'settings' ) ) );

		$assets = $this->start( array( 'remove' => array( 'build/shared' ) ) );

		$this->assertSame( array(), $assets->get_shared_packages() );
		$this->assertSame( array( 'settings' ), array_keys( $assets->get_entries() ) );
	}

	public function test_listing_a_package_no_layer_built_throws(): void {
		$this->write_manifest( '', array( $this->shared( 'toolbar' ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'lists build/shared/toolbr under `paths.remove`, but no earlier layer has that file.' );

		$this->start( array( 'remove' => array( 'build/shared/toolbr' ) ) );
	}

	public function test_overriding_a_package_the_layer_did_not_build_throws(): void {
		$this->write_manifest( '', array( $this->shared( 'toolbar' ) ) );
		$this->write_manifest( 'extras/', array( $this->entry( 'reports' ) ) );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'lists build/shared/toolbar under `paths.override`, but the layer has no file there.' );

		$this->start( array( 'override' => array( 'build/shared/toolbar' ) ) );
	}

	/**
	 * Only a layer has a build: the plugin itself built nothing.
	 */
	public function test_a_layer_may_build_when_the_plugin_does_not(): void {
		$this->write_manifest( 'extras/', array( $this->entry( 'reports' ) ) );

		$assets = $this->start();

		$this->assertSame( 'zestry-test_reports', $assets->enqueue_entry( 'reports' ) );
		$this->assertSame( $this->url( 'extras/', 'build/entries/reports.js' ), wp_scripts()->registered['zestry-test_reports']->src );
	}

	public function test_an_entrys_stylesheet_is_read_from_its_layers_build(): void {
		$this->write_manifest( 'extras/', array( $this->entry( 'reports', true ) ) );
		$this->write_plugin_file( 'extras/build/entries/reports.css', '.reports{color:red}' );

		$assets = $this->start();

		$this->assertSame( $this->plugin_dir . '/extras/build/entries/reports.css', $assets->get_entry_css_path( 'reports' ) );
		$this->assertSame( '.reports{color:red}', $assets->get_entry_css( 'reports' ) );
		$this->assertSame( $this->url( 'extras/', 'build/entries/reports.css' ), $assets->get_entry_css_url( 'reports' ) );
	}

	public function test_a_layers_script_module_registers_from_the_layers_build(): void {
		$this->write_manifest(
			'extras/',
			array(
				'@zestry-test/viewer' => array(
					'source'       => 'shared',
					'name'         => 'viewer',
					'kind'         => 'module',
					'js'           => 'shared/viewer/index.js',
					'dependencies' => array(),
					'version'      => 'v1',
				),
			),
			'assets-module-manifest.php'
		);

		$assets = $this->start();

		$this->assertTrue( $assets->is_shared_module( 'viewer' ) );
		$this->assertSame( 'extras', $assets->get_shared_packages()['viewer']['layer'] );
	}

	public function test_get_url_builds_each_layers_url(): void {
		$layers = $this->start_layers();

		$this->assertSame( untrailingslashit( plugins_url( '', $this->plugin_dir . '/index.php' ) ), $layers->get_url( 'base' ) );
		$this->assertSame( $this->url( 'extras/', 'build/a b.js' ), $layers->get_url( 'extras', 'build/a b.js' ) );
		$this->assertStringEndsWith( '/extras/build/a%20b.js', $layers->get_url( 'extras', '\\build\\a b.js' ) );
	}

	public function test_get_url_refuses_an_unknown_layer(): void {
		$layers = $this->start_layers();

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'No layer named "nope" applies.' );

		$layers->get_url( 'nope' );
	}

	public function test_get_url_refuses_a_path_leaving_the_layer(): void {
		$layers = $this->start_layers();

		$this->expectException( \InvalidArgumentException::class );

		$layers->get_url( 'extras', '../secret.php' );
	}

	/**
	 * Adds `extras` with the given `paths`, starts the plugin, and fires `init` so the assets register.
	 *
	 * @param array<string, string[]> $paths The layer's `paths`.
	 * @return Assets
	 */
	private function start( array $paths = array() ): Assets {
		$this->start_layers( $paths );

		$assets = $this->plugin->get( Assets::class );
		do_action( 'init' );

		return $assets;
	}

	/**
	 * Adds `extras` with the given `paths` and starts the plugin.
	 *
	 * @param array<string, string[]> $paths The layer's `paths`.
	 * @return \Zestry\WPToolkit\Kernel\Layers
	 */
	private function start_layers( array $paths = array() ): \Zestry\WPToolkit\Kernel\Layers {
		if ( ! is_dir( $this->plugin_dir . '/extras' ) ) {
			mkdir( $this->plugin_dir . '/extras' );
		}

		$this->plugin->add_layer( 'extras', $this->plugin_dir . '/extras', static fn (): array => array( 'paths' => $paths ) )->run();

		return $this->plugin->get_layers();
	}

	/**
	 * The URL of a file in a layer, built the way WordPress builds plugin URLs.
	 *
	 * @param string $layer The layer's folder relative to the plugin, with a trailing slash, or empty.
	 * @param string $file  The file, relative to the layer's folder.
	 * @return string
	 */
	private function url( string $layer, string $file ): string {
		return untrailingslashit( plugins_url( '', $this->plugin_dir . '/' . $layer . 'index.php' ) ) . '/' . str_replace( ' ', '%20', $file );
	}

	/**
	 * A manifest row for an entry.
	 *
	 * @param string   $name The entry's local name.
	 * @param bool     $css  Whether it built a stylesheet.
	 * @param string[] $deps Its dependencies.
	 * @return array<string, array<string, mixed>>
	 */
	private function entry( string $name, bool $css = false, array $deps = array() ): array {
		return array(
			'zestry-test_' . $name => array(
				'source'       => 'entry',
				'name'         => $name,
				'kind'         => 'script',
				'js'           => 'entries/' . $name . '.js',
				'dependencies' => $deps,
				'version'      => 'v1',
			) + ( $css ? array( 'css' => 'entries/' . $name . '.css' ) : array() ),
		);
	}

	/**
	 * A manifest row for a shared script package.
	 *
	 * @param string $name The package's local name.
	 * @return array<string, array<string, mixed>>
	 */
	private function shared( string $name ): array {
		return array(
			'zestry-test_shared-' . $name => array(
				'source'       => 'shared',
				'name'         => $name,
				'kind'         => 'script',
				'global'       => array( 'zestryTest', $name ),
				'js'           => 'shared/' . $name . '/index.js',
				'dependencies' => array(),
				'version'      => 'v1',
			),
		);
	}

	/**
	 * Writes a layer's build manifest from rows.
	 *
	 * @param string                                          $layer    The layer's folder relative to the plugin, with a trailing slash, or empty.
	 * @param array<int|string, array<string, mixed>>|array[] $rows     Rows from entry() and shared(), or rows keyed by handle.
	 * @param string                                          $filename The manifest's name.
	 * @return void
	 */
	private function write_manifest( string $layer, array $rows, string $filename = 'assets-manifest.php' ): void {
		$manifest = array();

		foreach ( $rows as $key => $row ) {
			$manifest += is_int( $key ) ? $row : array( $key => $row );
		}

		$this->write_plugin_file( $layer . 'build/' . $filename, '<?php return ' . var_export( $manifest, true ) . ';' );
	}
}
