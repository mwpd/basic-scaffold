<?php
/**
 * MWPD Basic Plugin Scaffold.
 *
 * @package   MWPD\BasicScaffold
 * @author    Alain Schlesser <alain.schlesser@gmail.com>
 * @license   MIT
 * @link      https://www.mwpd.io/
 * @copyright 2019 Alain Schlesser
 */

declare( strict_types=1 );

namespace MWPD\BasicScaffold\Tests\WordPress;

use MWPD\BasicScaffold\BasicScaffoldPlugin;
use MWPD\BasicScaffold\Exception\InvalidAsset;
use MWPD\BasicScaffold\Infrastructure\Asset\AssetLocation;
use MWPD\BasicScaffold\Infrastructure\Asset\Script;
use MWPD\BasicScaffold\Infrastructure\Asset\Style;
use MWPD\BasicScaffold\Infrastructure\Asset\WordPressAssets;
use MWPD\BasicScaffold\Tests\Fixture\Asset\AssetRequests;
use MWPD\BasicScaffold\Tests\Fixture\Asset\LateFooterStyleService;
use MWPD\BasicScaffold\Tests\Fixture\Asset\PostFooterStyleService;
use MWPD\BasicScaffold\Tests\Fixture\Asset\TestAssetPlugin;
use WP_Query;

/**
 * Smoke tests exercising HasAssets and WordPressAssets against WordPress's real
 * WP_Styles, WP_Scripts and head/footer print pipeline.
 */
final class AssetPipelineTest extends TestCase {

	protected function set_up(): void {
		parent::set_up();
		$this->reset_asset_registries();
	}

	public function test_sample_loop_service_enqueues_and_prints_its_stylesheet_with_plugin_version(): void {
		$post_id    = $this->create_post();
		$main_query = new WP_Query( [ 'p' => $post_id ] );
		$this->set_main_query( $main_query );

		$plugin = new BasicScaffoldPlugin( false );
		$plugin->register_services();

		\do_action( 'wp' );
		\do_action( 'wp_enqueue_scripts' );

		$this->assertTrue( \wp_style_is( 'mwpd-basic-scaffold-post-header', 'enqueued' ) );

		\ob_start();
		\wp_print_styles( 'mwpd-basic-scaffold-post-header' );
		$html = (string) \ob_get_clean();

		$this->assertStringContainsString( 'mwpd-basic-scaffold-post-header-css', $html );
		$this->assertStringContainsString( 'assets/css/sample-loop-service.css', $html );
		$this->assertStringContainsString( 'ver=0.1.0', $html );
	}

	public function test_sample_backend_service_enqueues_and_prints_its_deferred_script(): void {
		\set_current_screen( 'dashboard' );

		$plugin = new BasicScaffoldPlugin( false );
		$plugin->register_services();

		\do_action( 'admin_enqueue_scripts', 'index.php' );

		$this->assertTrue( \wp_script_is( 'mwpd-basic-scaffold-copy-button', 'enqueued' ) );

		\ob_start();
		\wp_print_scripts( 'mwpd-basic-scaffold-copy-button' );
		$html = (string) \ob_get_clean();

		$this->assertStringContainsString( 'assets/js/sample-backend-service.js', $html );
		$this->assertStringContainsString( 'ver=0.1.0', $html );

		if ( version_compare( \get_bloginfo( 'version' ), '6.3', '>=' ) ) {
			$this->assertStringContainsString( 'defer', $html );
		}
	}

	public function test_late_service_before_footer_prints_and_after_footer_prints_nothing(): void {
		// Ensure wp_footer has not already run in this test process.
		$this->reset_action_count( 'wp_footer' );

		$requests = new AssetRequests();
		$location = new AssetLocation( 'https://example.org/wp-content/plugins/acme', '1.0.0' );
		$plugin   = ( new TestAssetPlugin(
			[
				'before-footer-print' => LateFooterStyleService::class,
				'after-footer-print'  => PostFooterStyleService::class,
			],
			$requests,
			new WordPressAssets()
		) )
			->with_location( $location )
			->with_debug_mode( $this->debug_mode( true ) );

		$plugin->register_services();

		// Simulate the real front-end enqueue and print lifecycle:
		// 1. wp_enqueue_scripts runs during wp_head.
		\do_action( 'wp_enqueue_scripts' );

		// 2. wp_footer runs LateFooterStyleService at priority 10, then core's
		// wp_print_footer_scripts() at priority 20, then PostFooterStyleService at priority 30.
		\ob_start();
		\do_action( 'wp_footer' );
		$footer_html = (string) \ob_get_clean();

		$before_handle = LateFooterStyleService::HANDLE . '-page';
		$after_handle  = PostFooterStyleService::HANDLE;

		// Registered at priority 10 (before priority 20's footer print pass): printed in footer.
		$this->assertStringContainsString( $before_handle, $footer_html );
		$this->assertStringContainsString( 'p { margin: 0; }', $footer_html );
		$this->assertTrue( \wp_style_is( $before_handle, 'done' ) );

		// Registered at priority 30 (after priority 20's footer print pass): enqueued too late, no output.
		$this->assertTrue( \wp_style_is( $after_handle, 'enqueued' ) );
		$this->assertFalse( \wp_style_is( $after_handle, 'done' ) );
		$this->assertStringNotContainsString( $after_handle, $footer_html );
		$this->assertStringNotContainsString( 'body { color: inherit; }', $footer_html );
	}

	public function test_repeated_script_with_translations_succeeds_and_conflict_throws(): void {
		$assets   = new WordPressAssets();
		$location = new AssetLocation( 'https://example.org/wp-content/plugins/acme', '1.0.0' );
		$script   = Script::file( 'mwpd-basic-scaffold-smoke-script', 'assets/js/sample-backend-service.js' )
			->deferred();

		$assets->enqueue( $script, $location );

		// WordPress adds wp-i18n to $registered->deps when translations are attached.
		\wp_set_script_translations( 'mwpd-basic-scaffold-smoke-script', 'mwpd-basic' );

		// Re-enqueueing the same declaration must succeed without a false conflict.
		$assets->enqueue( $script, $location );
		$this->assertTrue( \wp_script_is( 'mwpd-basic-scaffold-smoke-script', 'enqueued' ) );

		// A conflicting path under the same handle must throw InvalidAsset.
		$conflicting = Script::file( 'mwpd-basic-scaffold-smoke-script', 'assets/js/other.js' )->deferred();

		$this->expectException( InvalidAsset::class );
		$assets->enqueue( $conflicting, $location );
	}

	public function test_inline_style_prints_through_wordpress_styles_pipeline(): void {
		$assets   = new WordPressAssets();
		$location = new AssetLocation( 'https://example.org/wp-content/plugins/acme', '1.0.0' );
		$style    = Style::inline( 'mwpd-basic-scaffold-inline-smoke', '.smoke { display: block; }' );

		$assets->enqueue( $style, $location );

		\ob_start();
		\wp_print_styles( 'mwpd-basic-scaffold-inline-smoke' );
		$html = (string) \ob_get_clean();

		$this->assertStringContainsString( 'mwpd-basic-scaffold-inline-smoke-inline-css', $html );
		$this->assertStringContainsString( '.smoke { display: block; }', $html );
	}
}
