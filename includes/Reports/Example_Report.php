<?php
/**
 * Example server-computed report.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\Reports;

\defined( 'ABSPATH' ) || die;

/**
 * A registration under wcpos_reports (includes/Services/Reports_Registry.php:116).
 *
 * The registry validates every entry in invalid_reason() and DROPS a bad one with a log line, so
 * a mistake here turns the report off instead of breaking the Reports screen. Rules:
 *   - key matches ^[a-z0-9_]+$
 *   - title: non-empty string
 *   - scopes: non-empty subset of session|range
 *   - callback: callable receiving a resolved scope array
 *   - extras / group_by / tile: shapes checked by invalid_reason()
 *
 * The document a callback returns is validated by Report_Document_Validator::validate():
 * report.column_count must equal the number of columns, and every cells array must carry the
 * column keys IN ORDER. See templates/gallery/report-default.html in the Free plugin for the
 * shape the default template renders.
 */
final class Example_Report {
	/** Report key. */
	public const KEY = 'extend_example';

	/**
	 * Add the registration to the catalogue.
	 *
	 * @param array<string, mixed> $reports Existing registrations.
	 * @return array<string, mixed>
	 */
	public static function register( array $reports ): array {
		$reports[ self::KEY ] = array(
			'title'    => __( 'Extend example', 'wcpos-extend' ),
			'scopes'   => array( 'session', 'range' ),
			'callback' => array( __CLASS__, 'produce' ),
			'template' => 'report',
			// TODO: replace with real figures; the tile drives the Reports screen's headline number.
			'tile'     => array(
				'number' => 'total',
				'line'   => 'count',
			),
		);
		return $reports;
	}

	/**
	 * Produce the report document for a resolved scope.
	 *
	 * @param array<string, mixed> $scope Resolved scope: mode, store_id, register_id/name,
	 *                                    business_day, timezone, group_by, and either
	 *                                    session_id/session_number/opened_at/closed_at, or
	 *                                    from/to local days with from_utc/to_utc.
	 * @return array<string, mixed>
	 */
	public static function produce( array $scope ): array {
		$columns = array(
			array(
				'key'   => 'label',
				'label' => __( 'Item', 'wcpos-extend' ),
				'align' => 'left',
			),
			array(
				'key'   => 'total',
				'label' => __( 'Total', 'wcpos-extend' ),
				'align' => 'right',
			),
		);

		// TODO: query by $scope['store_id'] / register / session, never across stores.
		$rows = array();

		return array(
			'report' => array(
				'title'        => __( 'Extend example', 'wcpos-extend' ),
				'scope'        => array(
					'label' => (string) ( $scope['mode'] ?? 'session' ),
				),
				'columns'      => $columns,
				'column_count' => \count( $columns ),
				'rows'         => $rows,
				'totals'       => array(
					'cells' => self::cells( array( __( 'Total', 'wcpos-extend' ), '0.00' ), $columns ),
				),
				'generated_at' => array(
					'datetime' => \gmdate( 'c' ),
				),
			),
		);
	}

	/**
	 * Build one cells array in column order.
	 *
	 * @param array<int, string>              $values  Formatted values, in column order.
	 * @param array<int, array<string,mixed>> $columns Column definitions.
	 * @return array<int, array<string, string>>
	 */
	private static function cells( array $values, array $columns ): array {
		$cells = array();
		foreach ( $columns as $index => $column ) {
			$cells[] = array(
				'key'       => (string) $column['key'],
				'formatted' => (string) ( $values[ $index ] ?? '' ),
			);
		}
		return $cells;
	}
}
