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
use MWPD\BasicScaffold\BasicScaffoldPluginFactory;
use MWPD\BasicScaffold\Infrastructure\Injector;
use MWPD\BasicScaffold\SampleSubsystem\SampleBackendService;
use MWPD\BasicScaffold\SampleSubsystem\SampleLoopService;
use WP_Query;

/**
 * Smoke tests proving the real bootstrap and sample services run cleanly
 * against WordPress core's hook, query and rendering pipeline.
 */
final class BootstrapAndSamplesTest extends TestCase {

	public function test_bootstrap_registered_the_plugin_on_plugins_loaded(): void {
		$plugin = BasicScaffoldPluginFactory::create();

		$this->assertGreaterThan( 0, \did_action( 'plugins_loaded' ) );
		$this->assertTrue( $plugin->get_container()->has( 'mwpd.basic_scaffold.injector' ) );
		$this->assertInstanceOf(
			Injector::class,
			$plugin->get_container()->get( 'mwpd.basic_scaffold.injector' )
		);
	}

	public function test_sample_loop_service_prepends_escaped_header_only_on_the_queried_post(): void {
		$queried_id   = $this->create_post(
			'Queried <b>Bold</b> Title',
			'Main post body.'
		);
		$secondary_id = $this->create_post(
			'Secondary Post',
			'Secondary body.'
		);

		$main_query = new WP_Query( [ 'p' => $queried_id ] );
		$this->set_main_query( $main_query );

		$plugin = new BasicScaffoldPlugin( false );
		$plugin->register_services();

		// Trigger the real wp action so Delayed SampleLoopService evaluates is_singular().
		\do_action( 'wp' );

		$this->assertTrue( $plugin->get_container()->has( BasicScaffoldPlugin::SAMPLE_LOOP_SERVICE_ID ) );
		$this->assertInstanceOf(
			SampleLoopService::class,
			$plugin->get_container()->get( BasicScaffoldPlugin::SAMPLE_LOOP_SERVICE_ID )
		);

		$main_output = '';
		while ( $main_query->have_posts() ) {
			$main_query->the_post();
			$filtered = \apply_filters( 'the_content', 'Main post body.' );
			$this->assertIsString( $filtered );
			$main_output .= $filtered;
		}

		$this->assertStringContainsString( 'mwpd-basic-scaffold-post-header', $main_output );
		$this->assertStringContainsString( 'Queried &lt;b&gt;Bold&lt;/b&gt; Title', $main_output );
		$this->assertStringNotContainsString( '<b>Bold</b>', $main_output );
		$this->assertStringContainsString( 'Main post body.', $main_output );

		// A secondary WP_Query must not get the queried post's header.
		$secondary_query  = new WP_Query( [ 'p' => $secondary_id ] );
		$secondary_output = '';
		while ( $secondary_query->have_posts() ) {
			$secondary_query->the_post();
			$filtered = \apply_filters( 'the_content', 'Secondary body.' );
			$this->assertIsString( $filtered );
			$secondary_output .= $filtered;
		}

		$this->assertStringNotContainsString( 'mwpd-basic-scaffold-post-header', $secondary_output );
		$this->assertStringContainsString( 'Secondary body.', $secondary_output );
	}

	public function test_sample_backend_service_renders_escaped_notice_on_admin_notices(): void {
		\set_current_screen( 'dashboard' );

		$plugin = new BasicScaffoldPlugin( false );
		$plugin->register_services();

		$this->assertTrue( $plugin->get_container()->has( BasicScaffoldPlugin::SAMPLE_BACKEND_SERVICE_ID ) );
		$this->assertInstanceOf(
			SampleBackendService::class,
			$plugin->get_container()->get( BasicScaffoldPlugin::SAMPLE_BACKEND_SERVICE_ID )
		);

		\ob_start();
		\do_action( 'admin_notices' );
		$output = (string) \ob_get_clean();

		$this->assertStringContainsString( 'Hello World! from the <b>MWPD Boilerplate</b> plugin!', $output );
		$this->assertStringContainsString( 'data-mwpd-basic-scaffold-copy="MWPD Boilerplate"', $output );
	}
}
