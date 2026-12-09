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

use MWPD\BasicScaffold\Infrastructure\Service\DebugMode;
use WP_Query;
use WP_Scripts;
use WP_Styles;
use Yoast\PHPUnitPolyfills\TestCases\TestCase as PHPUnitTestCase;

/**
 * Base test case for real WordPress smoke tests backed by wp-phpunit.
 *
 * Keeps global WordPress registries (styles, scripts, hooks, query, posts and
 * multisite blogs) isolated across tests without depending on WP_UnitTestCase.
 */
abstract class TestCase extends PHPUnitTestCase {

	/**
	 * Post IDs created during the current test to delete on tear-down.
	 *
	 * @var list<int>
	 */
	private array $created_posts = [];

	/**
	 * Multisite blog IDs created during the current test to delete on tear-down.
	 *
	 * @var list<int>
	 */
	private array $created_sites = [];

	/**
	 * Snapshot of $wp_filter before each test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_filters = [];

	/**
	 * Snapshot of $wp_actions before each test.
	 *
	 * @var array<string, int>
	 */
	private array $saved_actions = [];

	/**
	 * Snapshot of $wp_styles before each test.
	 */
	private ?WP_Styles $saved_styles = null;

	/**
	 * Snapshot of $wp_scripts before each test.
	 */
	private ?WP_Scripts $saved_scripts = null;

	/**
	 * Snapshot of $wp_query before each test.
	 */
	private ?WP_Query $saved_wp_query = null;

	/**
	 * Snapshot of $wp_the_query before each test.
	 */
	private ?WP_Query $saved_wp_the_query = null;

	/**
	 * Snapshot of $current_screen before each test.
	 *
	 * @var mixed
	 */
	private $saved_current_screen = null;

	/**
	 * Snapshot of uninstall_plugins option before each test.
	 *
	 * @var mixed
	 */
	private $saved_uninstall_plugins = null;

	/**
	 * Snapshot of active_plugins option before each test.
	 *
	 * @var mixed
	 */
	private $saved_active_plugins = null;

	/**
	 * Snapshot of active_sitewide_plugins network option before each test.
	 *
	 * @var mixed
	 */
	private $saved_network_plugins = null;

	protected function set_up(): void {
		parent::set_up();

		$this->created_posts = [];
		$this->created_sites = [];

		$this->saved_filters = [];
		if ( isset( $GLOBALS['wp_filter'] ) && is_array( $GLOBALS['wp_filter'] ) ) {
			foreach ( $GLOBALS['wp_filter'] as $tag => $hook ) {
				$this->saved_filters[ (string) $tag ] = is_object( $hook ) ? clone $hook : $hook;
			}
		}

		$this->saved_actions = [];
		if ( isset( $GLOBALS['wp_actions'] ) && is_array( $GLOBALS['wp_actions'] ) ) {
			foreach ( $GLOBALS['wp_actions'] as $action => $count ) {
				if ( is_string( $action ) && is_int( $count ) ) {
					$this->saved_actions[ $action ] = $count;
				}
			}
		}

		$this->saved_styles            = ( $GLOBALS['wp_styles'] ?? null ) instanceof WP_Styles
			? $GLOBALS['wp_styles']
			: null;
		$this->saved_scripts           = ( $GLOBALS['wp_scripts'] ?? null ) instanceof WP_Scripts
			? $GLOBALS['wp_scripts']
			: null;
		$this->saved_wp_query          = ( $GLOBALS['wp_query'] ?? null ) instanceof WP_Query
			? $GLOBALS['wp_query']
			: null;
		$this->saved_wp_the_query      = ( $GLOBALS['wp_the_query'] ?? null ) instanceof WP_Query
			? $GLOBALS['wp_the_query']
			: null;
		$this->saved_current_screen    = $GLOBALS['current_screen'] ?? null;
		$this->saved_uninstall_plugins = \get_option( 'uninstall_plugins', null );
		$this->saved_active_plugins    = \get_option( 'active_plugins', null );
		$this->saved_network_plugins   = \is_multisite()
			? \get_network_option( \get_current_network_id(), 'active_sitewide_plugins', null )
			: null;
	}

	protected function tear_down(): void {
		if ( \is_multisite() ) {
			while ( \ms_is_switched() ) {
				\restore_current_blog();
			}

			foreach ( $this->created_sites as $blog_id ) {
				if ( \get_site( $blog_id ) ) {
					\wp_delete_site( $blog_id );
				}
			}
		}

		foreach ( $this->created_posts as $post_id ) {
			\wp_delete_post( $post_id, true );
		}

		$this->restore_option( 'uninstall_plugins', $this->saved_uninstall_plugins );
		$this->restore_option( 'active_plugins', $this->saved_active_plugins );

		if ( \is_multisite() ) {
			$network_id = \get_current_network_id();
			if ( null === $this->saved_network_plugins ) {
				\delete_network_option( $network_id, 'active_sitewide_plugins' );
			} else {
				\update_network_option( $network_id, 'active_sitewide_plugins', $this->saved_network_plugins );
			}
		}

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring WordPress globals snapshotted in set_up().
		$GLOBALS['wp_filter']      = $this->saved_filters;
		$GLOBALS['wp_actions']     = $this->saved_actions;
		$GLOBALS['wp_styles']      = $this->saved_styles;
		$GLOBALS['wp_scripts']     = $this->saved_scripts;
		$GLOBALS['wp_query']       = $this->saved_wp_query;
		$GLOBALS['wp_the_query']   = $this->saved_wp_the_query;
		$GLOBALS['current_screen'] = $this->saved_current_screen;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		\wp_reset_postdata();

		parent::tear_down();
	}

	/**
	 * Reset global WP_Styles and WP_Scripts to fresh registries for a test.
	 */
	protected function reset_asset_registries(): void {
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolating WordPress asset registries per test.
		$GLOBALS['wp_styles']  = new WP_Styles();
		$GLOBALS['wp_scripts'] = new WP_Scripts();
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Point WordPress's main query globals at the given query for a test.
	 */
	protected function set_main_query( WP_Query $query ): void {
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Setting up WordPress main query for a smoke test.
		$GLOBALS['wp_query']     = $query;
		$GLOBALS['wp_the_query'] = $query;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Clear WordPress's recorded execution count for an action hook.
	 */
	protected function reset_action_count( string $action ): void {
		if ( isset( $GLOBALS['wp_actions'] ) && is_array( $GLOBALS['wp_actions'] ) ) {
			unset( $GLOBALS['wp_actions'][ $action ] );
		}
	}

	/**
	 * Create a published post and track it for cleanup.
	 */
	protected function create_post(
		string $title = 'Smoke Test Post',
		string $content = 'Smoke test body content.',
		string $post_type = 'post',
		string $post_status = 'publish'
	): int {
		$post_id = \wp_insert_post(
			[
				'post_type'    => $post_type,
				'post_status'  => $post_status,
				'post_title'   => $title,
				'post_content' => $content,
			],
			true
		);
		$this->assertIsInt( $post_id );
		$this->assertGreaterThan( 0, $post_id );

		$this->created_posts[] = $post_id;

		return $post_id;
	}

	/**
	 * Create a multisite blog and track it for cleanup.
	 *
	 * @param string $path Sub-directory path for the new site.
	 */
	protected function create_site( string $path ): int {
		$raw_domain = defined( 'WP_TESTS_DOMAIN' ) ? constant( 'WP_TESTS_DOMAIN' ) : 'example.org';
		$domain     = is_string( $raw_domain ) && '' !== $raw_domain ? $raw_domain : 'example.org';

		$site_id = \wp_insert_site(
			[
				'domain'     => $domain,
				'path'       => $path,
				'network_id' => \get_current_network_id(),
				'title'      => 'Smoke Test Site',
			]
		);

		$this->assertIsInt( $site_id );
		$this->assertGreaterThan( 0, $site_id );

		$this->created_sites[] = $site_id;

		return $site_id;
	}

	/**
	 * Create a DebugMode double.
	 */
	protected function debug_mode( bool $enabled ): DebugMode {
		$debug_mode = $this->createMock( DebugMode::class );
		$debug_mode->method( 'is_debug_mode' )->willReturn( $enabled );

		return $debug_mode;
	}

	/**
	 * Restore a site option to its saved snapshot.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved value, or null if absent.
	 */
	private function restore_option( string $option, $value ): void {
		if ( null === $value ) {
			\delete_option( $option );
			return;
		}

		\update_option( $option, $value );
	}
}
