<?php
/**
 * WP-CLI: check the seams after an upstream update.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\Support;

\defined( 'ABSPATH' ) || die;

/**
 * `wp wcpos-extend seams` — the one command to run after pulling a new WCPOS release.
 *
 * It answers "did any extension point I depend on change shape?" in one line per seam, and exits
 * non-zero when something is missing, so it can gate a deploy script.
 */
final class CLI_Command {
	/** Register the command when WP-CLI is present. */
	public static function register(): void {
		if ( ! \defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		\WP_CLI::add_command( 'wcpos-extend seams', __CLASS__ );
	}

	/**
	 * Report every seam this add-on depends on.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wcpos-extend seams
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function __invoke( $args, $assoc_args ): void {
		$rows = Seam_Check::run();

		$table = array();
		foreach ( $rows as $row ) {
			$table[] = array(
				'state'   => Seam_Check::OK === $row['state'] ? 'ok' : $row['state'],
				'kind'    => $row['kind'],
				'seam'    => $row['name'],
				'used_by' => $row['used_by'],
			);
		}

		\WP_CLI\Utils\format_items( 'table', $table, array( 'state', 'kind', 'seam', 'used_by' ) );

		$problems = Seam_Check::problems();
		if ( 0 === $problems ) {
			\WP_CLI::success( \sprintf( '%d seams present.', \count( $rows ) ) );
			return;
		}

		\WP_CLI::error(
			\sprintf( '%d of %d seams are missing. The features they power are off, not broken.', $problems, \count( $rows ) )
		);
	}
}
