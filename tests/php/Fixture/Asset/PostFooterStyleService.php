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

namespace MWPD\BasicScaffold\Tests\Fixture\Asset;

use MWPD\BasicScaffold\Infrastructure\Asset\AssetContext;
use MWPD\BasicScaffold\Infrastructure\Asset\Style;
use MWPD\BasicScaffold\Infrastructure\Delayed;
use MWPD\BasicScaffold\Infrastructure\HasAssets;
use MWPD\BasicScaffold\Infrastructure\Service;

/**
 * A service registered on wp_footer at priority 30, after WordPress core's
 * wp_print_footer_scripts() runs at priority 20.
 */
final class PostFooterStyleService implements Service, Delayed, HasAssets {

	public const HANDLE = 'acme-after-footer';

	private AssetRequests $requests;

	public function __construct( AssetRequests $requests ) {
		$this->requests = $requests;
	}

	public static function get_registration_action(): string {
		return 'wp_footer';
	}

	public static function get_registration_priority(): int {
		return 30;
	}

	public function get_assets( AssetContext $context ): iterable {
		$this->requests->asked( 'post-footer style', $context );

		if ( ! $context->is_front_end() ) {
			return [];
		}

		return [ Style::inline( self::HANDLE, 'body { color: inherit; }' ) ];
	}
}
