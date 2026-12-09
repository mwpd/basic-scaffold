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
use MWPD\BasicScaffold\BasicScaffoldUninstallHook;
use MWPD\BasicScaffold\Infrastructure\Lifecycle\LifecycleScope;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\LifecycleRecorder;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\Multisite;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\NetworkLifecycleService;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\SiteEventsService;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\SiteLifecycleService;
use MWPD\BasicScaffold\Tests\Fixture\Lifecycle\UninstallService;
use MWPD\BasicScaffold\Tests\Fixture\TestLifecyclePlugin;

/**
 * Smoke tests exercising real WordPress database persistence for activation,
 * uninstall hooks, and multisite site switching through SynchronousSiteRunner.
 */
final class LifecycleAndMultisiteTest extends TestCase {

	public function test_activation_registers_uninstall_hook_in_database(): void {
		$main_file = dirname( __DIR__, 3 ) . '/basic-scaffold.php';
		$basename  = \plugin_basename( $main_file );

		$plugin = new BasicScaffoldPlugin( false );
		$plugin->activate_in( LifecycleScope::current_site() );

		$callbacks = \get_option( 'uninstall_plugins' );
		$this->assertIsArray( $callbacks );
		$this->assertArrayHasKey( $basename, $callbacks );
		$this->assertSame(
			[ BasicScaffoldUninstallHook::class, 'uninstall' ],
			$callbacks[ $basename ]
		);
	}

	public function test_scoped_lifecycle_and_uninstall_work_against_real_wordpress(): void {
		$recorder = new LifecycleRecorder();
		$plugin   = new TestLifecyclePlugin(
			[
				'site'      => SiteLifecycleService::class,
				'network'   => NetworkLifecycleService::class,
				'uninstall' => UninstallService::class,
			],
			$recorder
		);

		$current_site    = \get_current_blog_id();
		$current_network = \get_current_network_id();

		$plugin->activate_in( LifecycleScope::current_site() );
		$plugin->deactivate_in( LifecycleScope::current_site() );
		$plugin->uninstall();

		$this->assertSame( $current_site, \get_current_blog_id() );
		$this->assertContains( "activate_site:site@{$current_site}", $recorder->events() );
		$this->assertContains( "deactivate_site:site@{$current_site}", $recorder->events() );
		$this->assertContains( "uninstall_site:uninstall@{$current_site}", $recorder->events() );

		if ( \is_multisite() ) {
			$this->assertContains( "uninstall_network:uninstall#{$current_network}", $recorder->events() );
		}
	}

	public function test_multisite_activation_site_events_and_uninstall_switch_sites_cleanly(): void {
		if ( ! \is_multisite() ) {
			$this->markTestSkipped( 'Run with WP_MULTISITE=1 to exercise multisite switching.' );
		}

		$main_site   = \get_current_blog_id();
		$network_id  = \get_current_network_id();
		$second_site = $this->create_site( '/smoke-second/' );
		$recorder    = new LifecycleRecorder();
		$plugin      = new TestLifecyclePlugin(
			[
				'site'        => SiteLifecycleService::class,
				'network'     => NetworkLifecycleService::class,
				'site-events' => SiteEventsService::class,
				'uninstall'   => UninstallService::class,
			],
			$recorder
		);

		// Mark the fixture plugin as network-active so wp_initialize_site triggers SiteInitializable.
		$basename = \plugin_basename( Multisite::MAIN_FILE );
		\update_network_option( $network_id, 'active_sitewide_plugins', [ $basename => time() ] );

		$plugin->activate_in( LifecycleScope::network_wide() );

		$this->assertSame( $main_site, \get_current_blog_id(), 'Blog context is restored after network activation.' );
		$this->assertFalse( \ms_is_switched() );
		$this->assertContains( "activate_network:network#{$network_id}", $recorder->events() );
		$this->assertContains( "activate_site:site@{$main_site}", $recorder->events() );
		$this->assertContains( "activate_site:site@{$second_site}", $recorder->events() );

		// Creating and deleting a third site fires real wp_initialize_site and wp_uninitialize_site.
		$third_site = $this->create_site( '/smoke-third/' );
		$this->assertContains( "initialize_site:site-events@{$third_site}", $recorder->events() );

		\wp_delete_site( $third_site );
		$this->assertContains( "uninitialize_site:site-events@{$third_site}", $recorder->events() );

		// Uninstall visits every remaining site, runs network cleanup, and restores blog context.
		$plugin->uninstall();
		$this->assertSame( $main_site, \get_current_blog_id(), 'Blog context is restored after uninstall.' );
		$this->assertFalse( \ms_is_switched() );
		$this->assertContains( "uninstall_site:uninstall@{$main_site}", $recorder->events() );
		$this->assertContains( "uninstall_site:uninstall@{$second_site}", $recorder->events() );
		$this->assertContains( "uninstall_network:uninstall#{$network_id}", $recorder->events() );
	}
}
