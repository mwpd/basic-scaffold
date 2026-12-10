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

namespace MWPD\BasicScaffold\SampleSubsystem;

use MWPD\BasicScaffold\Infrastructure\{
	Asset\AssetContext,
	Asset\Script,
	Conditional,
	HasAssets,
	Hooks,
	Registerable,
	Service,
	ViewFactory
};

/**
 * This sample service only renders a silly "Hello World" notice in the admin
 * backend.
 *
 * It is meant to illustrate how to hook services into the plugin flow
 * and how to have their dependencies by injected.
 *
 * Note that the dependency here is actually an interface, not a class. We can
 * still just transparently use it though.
 *
 * The notice has a button that copies the plugin name, which needs a script.
 * The service declares it in get_assets(), and the plugin loads it.
 */
final class SampleBackendService implements Service, Registerable, Conditional, HasAssets {

	/**
	 * View factory.
	 */
	private ViewFactory $view_factory;

	/**
	 * WordPress hooks collaborator.
	 */
	private Hooks $hooks;

	/**
	 * Check whether the conditional service is currently needed.
	 *
	 * @return bool Whether the conditional service is needed.
	 */
	public static function is_needed(): bool {
		/*
		 * We only load this sample service on the admin backend.
		 * If this conditional returns false, the service is never even
		 * instantiated.
		 */
		return \is_admin() && ! \wp_doing_ajax();
	}

	/**
	 * Instantiate a SampleBackendService object.
	 *
	 * @param ViewFactory $view_factory View factory to use for instantiating
	 *                                  the views.
	 * @param Hooks       $hooks        WordPress hooks collaborator.
	 */
	public function __construct( ViewFactory $view_factory, Hooks $hooks ) {
		/*
		 * We request a view factory from the injector so that we can create a
		 * new view to be rendered when we want to show our sample notice, and
		 * the Hooks collaborator so callbacks run inside the exception boundary.
		 */
		$this->view_factory = $view_factory;
		$this->hooks        = $hooks;
	}

	/**
	 * Get the assets the service needs at an enqueue point.
	 *
	 * The service only exists in admin requests, but the block editor asks for
	 * its own assets there as well, so the script is declared for the admin
	 * screens only. It is deferred: it only needs the notice to be parsed.
	 *
	 * @param AssetContext $context Where in the request the assets are loaded.
	 *
	 * @return iterable<Script> Script of the copy button on admin screens.
	 */
	public function get_assets( AssetContext $context ): iterable {
		if ( ! $context->is_admin() ) {
			return [];
		}

		return [
			Script::file( 'mwpd-basic-scaffold-copy-button', 'assets/js/sample-backend-service.js' )->deferred(),
		];
	}

	/**
	 * Register the service.
	 */
	public function register(): void {
		/*
		 * The register method hooks our actual sample functionality into the
		 * WordPress execution flow through Hooks, so callback failures stay
		 * inside the plugin's runtime exception boundary.
		 */
		$this->hooks->add_action( 'admin_notices', [ $this, 'render_notice' ], 10, 0 );
	}

	/**
	 * Render the admin notice.
	 */
	public function render_notice(): void {
		/*
		 * As we already have an instance of the view factory available, it is
		 * now easy to create a new view and render it.
		 *
		 * There is no try/catch here. The view handles its own template
		 * failures (throwing in debug mode and rendering nothing in
		 * production), and Hooks wraps this callback in the plugin's
		 * ExceptionBoundary so any other failure inside the callback surfaces
		 * in debug mode and degrades gracefully in production without taking
		 * down the rest of the admin screen.
		 */
		echo $this->view_factory->create( 'views/test-backend-service' ) // phpcs:ignore WordPress.Security.EscapeOutput,Generic.Files.LineLength
								->render( [ 'plugin' => 'MWPD Boilerplate' ] );
	}
}
