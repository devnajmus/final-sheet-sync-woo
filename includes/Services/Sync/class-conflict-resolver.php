<?php
/**
 * Two-way sync conflict detection, field-policy merge, and conflict queue.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Conflict_Resolver' ) ) :

class SheetSync_Conflict_Resolver {

	/**
	 * Whether sheet and WooCommerce both changed since the last successful sync.
	 *
	 * FIX Code-smell: $mode is intentionally unread — conflict detection compares the
	 * sheet's row hash and WC's modified-since-last-sync state, both of which are true
	 * regardless of whether the calling sync pass is a full or incremental scan, so this
	 * deliberately does not vary by $mode. Kept in the signature (rather than removed) to
	 * avoid a public static method signature break for the two existing call sites.
	 *
	 * @param string $mode Unused — see note above.
	 */
	public static function is_simultaneous_edit(
		string $mode, // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		object $conn,
		string $external_key,
		string $row_hash,
		array $row,
		?WC_Product $wc_product,
		SheetSync_Product_Updater $updater,
		SheetSync_Product_Map_Repository $map_repo,
		int $connection_id
	): bool {
		if ( 'two_way' !== (string) ( $conn->sync_direction ?? '' ) ) {
			return false;
		}
		if ( ! $wc_product || $external_key === '' ) {
			return false;
		}

		$prev = $map_repo->get_sheet_hash( $connection_id, $external_key );
		if ( $prev === null || $prev === $row_hash ) {
			return false;
		}

		// Sheet changed — only a true conflict when WooCommerce also changed since the last sync.
		$map    = $map_repo->find_by_external_key( $connection_id, $external_key );
		$hasher = new SheetSync_Hash_Normalizer();
		if ( ! $hasher->wc_modified_since_last_sync( $wc_product, $map ) ) {
			return false;
		}

		return ! $updater->row_matches_product( $row, $wc_product );
	}

	/**
	 * Apply two-way pull for a row that may have simultaneous edits.
	 *
	 * @param array<string, string> $peek_data
	 * @param array<int, string>    $row
	 * @return array{result: string, detail?: string}
	 */
	public static function resolve_pull_row(
		object $conn,
		int $connection_id,
		string $mode,
		string $external_key,
		string $row_hash,
		array $peek_data,
		array $row,
		int $sheet_row_num,
		WC_Product $wc_product,
		SheetSync_Product_Updater $updater,
		SheetSync_Product_Map_Repository $map_repo
	): array {
		if ( ! self::is_simultaneous_edit( $mode, $conn, $external_key, $row_hash, $row, $wc_product, $updater, $map_repo, $connection_id ) ) {
			return array( 'result' => $updater->update( $row, $sheet_row_num ) );
		}

		$settings     = ( new SheetSync_Sync_State_Repository() )->get_settings( $connection_id );
		$on_conflict  = (string) ( $settings['on_conflict'] ?? 'merge' );
		$field_policy = is_array( $settings['field_policies'] ?? null ) ? $settings['field_policies'] : array();

		if ( 'queue' === $on_conflict ) {
			self::record_conflict(
				$connection_id,
				$map_repo,
				$external_key,
				$sheet_row_num,
				$peek_data,
				$row_hash,
				$wc_product,
				$updater,
				$field_policy
			);
			return array(
				'result' => 'queued',
				'detail' => __( 'Sheet and WooCommerce both changed — conflict queued for review.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( 'wc' === $on_conflict ) {
			return array(
				'result' => 'skipped',
				'detail' => __( 'WooCommerce wins — sheet changes deferred until next push.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( 'sheet' === $on_conflict ) {
			$updater->bypass_stock_guard( true );
			$result = $updater->update( $row, $sheet_row_num );
			$updater->bypass_stock_guard( false );
			return array( 'result' => $result );
		}

		// merge (default): apply per-field policies.
		// FIX Major (silent data loss): previously returned no 'detail', so
		// log_row_result() (which only logs on 'error'/'skipped' or a non-empty detail)
		// never recorded anything for a successful merge — whichever side's edit lost a
		// given field's policy was overwritten with zero record of what happened, for
		// the one conflict policy (the default) most likely to actually be in use.
		$changed_fields = self::summarize_conflicting_fields( $wc_product, $peek_data, $updater, $field_policy );
		$map_entry      = $map_repo->find_by_external_key( $connection_id, $external_key );
		$merged         = self::merge_field_data(
			$wc_product,
			$peek_data,
			$field_policy,
			$updater,
			$map_entry
		);

		$result = $updater->update_from_data( $wc_product, $merged, $sheet_row_num );
		// FIX Major (misleading merge log): without a genuine sheet-edit timestamp the
		// 'newest' policy always resolves to the WooCommerce value (see the note in
		// merge_field_data()), so say that plainly instead of implying a fair
		// timestamp comparison decided each field.
		$has_sheet_ts = $map_entry && ! empty( $map_entry->sheet_updated_at );
		$detail = ! empty( $changed_fields )
			? sprintf(
				$has_sheet_ts
					/* translators: %s: comma-separated list of field labels that differed between WooCommerce and the sheet */
					? __( 'Sheet and WooCommerce both changed — merged per field policy (fields: %s).', 'sheetsync-for-woocommerce' )
					/* translators: %s: comma-separated list of field labels that differed between WooCommerce and the sheet */
					: __( 'Sheet and WooCommerce both changed — merged per field policy; the sheet edit time is unknown, so "newest" kept the WooCommerce value for: %s. Set the conflict policy to "queue" to review these manually.', 'sheetsync-for-woocommerce' ),
				implode( ', ', $changed_fields )
			)
			: null;

		return null === $detail
			? array( 'result' => $result )
			: array(
				'result' => $result,
				'detail' => $detail,
			);
	}

	/**
	 * @param array<string, string> $sheet_data
	 * @param array<string, string> $field_policies
	 * @return array<string, string>
	 */
	public static function merge_field_data(
		WC_Product $product,
		array $sheet_data,
		array $field_policies,
		SheetSync_Product_Updater $updater,
		?object $map_entry
	): array {
		$wc_data  = $updater->extract_product_data( $product, array_keys( $sheet_data ) );
		$merged   = $sheet_data;
		$default  = (string) ( $field_policies['default'] ?? 'newest' );
		$wc_gmt   = sheetsync_get_product_modified_gmt( $product );
		// FIX Major (structurally biased "newest"): this code path is only reached when
		// WooCommerce was modified AFTER max(last_pulled_at, last_pushed_at) — see
		// is_simultaneous_edit() — so using last_pulled_at as the sheet-side timestamp
		// mathematically guaranteed wc_gmt > sheet_at on every single call: the
		// WooCommerce value won every conflicting field, every time, regardless of when
		// the sheet was actually edited. Google's API exposes no per-cell edit time, so
		// prefer a genuine observation timestamp (sheet_updated_at) when one exists and
		// treat last_pulled_at only as the documented WC-favoring tie-break; the merge
		// log entry (resolve_pull_row) now discloses this instead of implying a fair
		// timestamp comparison. Merchants who need sheet edits preserved should use the
		// 'sheet' per-field policy or the 'queue' conflict policy.
		$sheet_at = $map_entry && ! empty( $map_entry->sheet_updated_at )
			? (string) $map_entry->sheet_updated_at
			: ( $map_entry && ! empty( $map_entry->last_pulled_at ) ? (string) $map_entry->last_pulled_at : null );

		foreach ( $sheet_data as $field => $sheet_value ) {
			if ( in_array( $field, array( 'product_id', 'parent_sku' ), true ) ) {
				continue;
			}

			$wc_value = (string) ( $wc_data[ $field ] ?? '' );
			if ( (string) $sheet_value === $wc_value ) {
				$merged[ $field ] = $sheet_value;
				continue;
			}

			$policy = (string) ( $field_policies[ $field ] ?? $default );

			switch ( $policy ) {
				case 'wc':
					$merged[ $field ] = $wc_value;
					break;
				case 'sheet':
					$merged[ $field ] = (string) $sheet_value;
					break;
				case 'newest':
				default:
					$merged[ $field ] = self::pick_newest_value(
						(string) $sheet_value,
						$wc_value,
						$sheet_at,
						$wc_gmt
					);
					break;
			}
		}

		return $merged;
	}

	/**
	 * @param array<string, string> $peek_data
	 * @param array<string, string> $field_policies
	 */
	public static function record_conflict(
		int $connection_id,
		SheetSync_Product_Map_Repository $map_repo,
		string $external_key,
		int $sheet_row,
		array $peek_data,
		string $row_hash,
		WC_Product $wc_product,
		SheetSync_Product_Updater $updater,
		array $field_policies = array()
	): void {
		$changed_fields = self::summarize_conflicting_fields( $wc_product, $peek_data, $updater, $field_policies );
		$payload = array(
			'at'             => current_time( 'mysql', true ),
			'sheet_row'      => $sheet_row,
			'sheet_hash'     => $row_hash,
			'product_id'     => $wc_product->get_id(),
			'sku'            => sanitize_text_field( $peek_data['_sku'] ?? '' ),
			'title'          => sanitize_text_field( $peek_data['post_title'] ?? '' ),
			'wc_modified'    => sheetsync_get_product_modified_gmt( $wc_product ),
			'changed_fields' => $changed_fields,
		);

		$map_repo->upsert(
			$connection_id,
			array(
				'external_key'  => $external_key,
				'product_id'    => $wc_product->get_id(),
				'sheet_row'     => $sheet_row,
				'sync_status'   => 'conflict',
				'conflict_json' => wp_json_encode( $payload ),
			)
		);

		SheetSync_Logger::log(
			$connection_id,
			'import',
			'partial',
			0,
			1,
			sprintf(
				/* translators: 1: sheet row, 2: SKU or product id */
				__( 'Conflict queued: row %1$d (%2$s) — sheet and WooCommerce both changed.', 'sheetsync-for-woocommerce' ),
				$sheet_row,
				$payload['sku'] !== '' ? $payload['sku'] : '#' . $wc_product->get_id()
			),
			0
		);
	}

	/**
	 * Log or queue a stale sheet stock write (WC stock changed since last sync baseline).
	 */
	public static function record_inventory_race(
		int $connection_id,
		WC_Product $product,
		int $sheet_row,
		int $sheet_qty,
		int $wc_qty,
		int $baseline_version,
		int $current_version
	): void {
		$sku     = sanitize_text_field( $product->get_sku() ?: '' );
		$message = sprintf(
			/* translators: 1: sheet row, 2: SKU or product id, 3: sheet qty, 4: WC qty, 5: baseline version, 6: current version */
			__(
				'Stale sheet stock rejected (row %1$d, %2$s): sheet=%3$d, WooCommerce=%4$d (stock version %5$d→%6$d).',
				'sheetsync-for-woocommerce'
			),
			max( 0, $sheet_row ),
			$sku !== '' ? $sku : '#' . $product->get_id(),
			$sheet_qty,
			$wc_qty,
			$baseline_version,
			$current_version
		);

		$settings    = ( new SheetSync_Sync_State_Repository() )->get_settings( $connection_id );
		$on_conflict = (string) ( $settings['on_conflict'] ?? 'merge' );

		if ( 'queue' === $on_conflict && class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			$map_repo     = new SheetSync_Product_Map_Repository();
			$external_key = SheetSync_Product_Map_Repository::external_key_for_product( $product );
			if ( $external_key === '' ) {
				$map = $map_repo->find_by_product_id( $connection_id, (int) $product->get_id() );
				if ( $map && ! empty( $map->external_key ) ) {
					$external_key = (string) $map->external_key;
				}
			}

			if ( $external_key !== '' ) {
				$payload = array(
					'type'             => 'inventory_race',
					'at'               => current_time( 'mysql', true ),
					'sheet_row'        => $sheet_row,
					'product_id'       => $product->get_id(),
					'sku'              => $sku,
					'title'            => sanitize_text_field( $product->get_name() ),
					'sheet_stock'      => $sheet_qty,
					'wc_stock'         => $wc_qty,
					'stock_version'    => $current_version,
					'baseline_version' => $baseline_version,
					'message'          => $message,
				);

				$map_repo->upsert(
					$connection_id,
					array(
						'external_key'  => $external_key,
						'product_id'    => (int) $product->get_id(),
						'sheet_row'     => $sheet_row > 0 ? $sheet_row : null,
						'sync_status'   => 'conflict',
						'conflict_json' => wp_json_encode( $payload ),
					)
				);
			}
		}

		SheetSync_Logger::log(
			$connection_id > 0 ? $connection_id : null,
			'import',
			'partial',
			0,
			1,
			$message,
			0
		);

		if ( $sheet_row > 0 && class_exists( 'SheetSync_Import_Row_Service', false ) ) {
			SheetSync_Import_Row_Service::log_row_result(
				$connection_id,
				$sheet_row,
				array( '_sku' => $sku, 'post_title' => $product->get_name() ),
				'skipped',
				$message
			);
		}
	}

	private static function pick_newest_value(
		string $sheet_value,
		string $wc_value,
		?string $sheet_at,
		?string $wc_gmt
	): string {
		$sheet_ts = $sheet_at ? strtotime( $sheet_at . ' UTC' ) : 0;
		$wc_ts    = $wc_gmt ? strtotime( $wc_gmt . ' UTC' ) : 0;

		if ( $wc_ts > $sheet_ts ) {
			return $wc_value;
		}

		return $sheet_value;
	}

	/**
	 * Human-readable list of fields that differ between sheet row and WooCommerce.
	 *
	 * @param array<string, string> $sheet_data
	 * @param array<string, string> $field_policies
	 * @return string[]
	 */
	public static function summarize_conflicting_fields(
		WC_Product $product,
		array $sheet_data,
		SheetSync_Product_Updater $updater,
		array $field_policies = array()
	): array {
		unset( $field_policies );
		$wc_data = $updater->extract_product_data( $product, array_keys( $sheet_data ) );
		$labels  = class_exists( 'SheetSync_Field_Mapper', false )
			? SheetSync_Field_Mapper::get_available_fields( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() )
			: array();
		$changed = array();

		foreach ( $sheet_data as $field => $sheet_value ) {
			if ( in_array( $field, array( 'product_id', 'parent_sku', 'sheet_color', 'sheet_size', 'variation_attrs' ), true ) ) {
				continue;
			}
			$wc_value = (string) ( $wc_data[ $field ] ?? '' );
			if ( (string) $sheet_value === $wc_value ) {
				continue;
			}
			if ( trim( (string) $sheet_value ) === '' && trim( $wc_value ) === '' ) {
				continue;
			}
			$changed[] = (string) ( $labels[ $field ] ?? $field );
		}

		return array_slice( array_values( array_unique( $changed ) ), 0, 8 );
	}

	/**
	 * Side-by-side field diff for a queued conflict (admin merge preview).
	 *
	 * @return array{success: bool, message?: string, data?: array<string, mixed>}
	 */
	public static function get_conflict_diff( int $connection_id, int $map_id ): array {
		$map_repo = new SheetSync_Product_Map_Repository();
		$map      = $map_repo->find_by_id( $map_id );
		if ( ! $map || (int) $map->connection_id !== $connection_id || 'conflict' !== (string) ( $map->sync_status ?? '' ) ) {
			return array(
				'success' => false,
				'message' => __( 'Conflict not found.', 'sheetsync-for-woocommerce' ),
			);
		}

		$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		if ( ! $conn ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'sheetsync-for-woocommerce' ),
			);
		}

		$conflict_meta = json_decode( (string) ( $map->conflict_json ?? '' ), true );
		if ( ! is_array( $conflict_meta ) ) {
			$conflict_meta = array();
		}

		$product = (int) $map->product_id > 0 ? wc_get_product( (int) $map->product_id ) : null;
		if ( ! $product && ! empty( $map->external_key ) ) {
			$peek = array( '_sku' => (string) $map->external_key );
			if ( str_starts_with( (string) $map->external_key, 'pid:' ) ) {
				$peek = array( 'product_id' => (string) substr( (string) $map->external_key, 4 ) );
			}
			$pid = SheetSync_Product_Map_Repository::resolve_import_product_id( $peek );
			if ( $pid > 0 ) {
				$product = wc_get_product( $pid );
			}
		}

		if ( ! $product ) {
			return array(
				'success' => false,
				'message' => __( 'WooCommerce product not found for this conflict.', 'sheetsync-for-woocommerce' ),
			);
		}

		$sheet_row = (int) ( $map->sheet_row ?? 0 );
		if ( $sheet_row < 1 ) {
			$sheet_row = (int) ( $conflict_meta['sheet_row'] ?? 0 );
		}
		if ( $sheet_row < 1 ) {
			return array(
				'success' => false,
				'message' => __( 'Sheet row unknown for this conflict.', 'sheetsync-for-woocommerce' ),
			);
		}

		$maps     = SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn );
		$last_col = SheetSync_Field_Mapper::max_column_letter( $maps );
		$client   = new SheetSync_Sheets_Client();
		$rows     = $client->get_rows(
			$conn->spreadsheet_id,
			"{$conn->sheet_name}!A{$sheet_row}:{$last_col}{$sheet_row}"
		);
		$row = is_array( $rows[0] ?? null ) ? $rows[0] : array();
		if ( empty( array_filter( $row, static fn( $v ) => $v !== '' && $v !== null ) ) ) {
			return array(
				'success' => false,
				'message' => __( 'Sheet row is empty or could not be loaded.', 'sheetsync-for-woocommerce' ),
			);
		}

		$updater      = new SheetSync_Product_Updater( $maps );
		$sheet_data   = $updater->extract_data( $row );
		$wc_data      = $updater->extract_product_data( $product, array_keys( $sheet_data ) );
		$settings     = ( new SheetSync_Sync_State_Repository() )->get_settings( $connection_id );
		$on_conflict  = (string) ( $settings['on_conflict'] ?? 'merge' );
		$field_policy = is_array( $settings['field_policies'] ?? null ) ? $settings['field_policies'] : array();
		$merged       = self::merge_field_data( $product, $sheet_data, $field_policy, $updater, $map );
		$labels       = class_exists( 'SheetSync_Field_Mapper', false )
			? SheetSync_Field_Mapper::get_available_fields( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() )
			: array();
		$default_policy = (string) ( $field_policy['default'] ?? 'newest' );

		$fields = array();
		foreach ( $sheet_data as $field => $sheet_value ) {
			if ( in_array( $field, array( 'product_id', 'parent_sku', 'sheet_color', 'sheet_size', 'variation_attrs' ), true ) ) {
				continue;
			}

			$wc_value = (string) ( $wc_data[ $field ] ?? '' );
			if ( (string) $sheet_value === $wc_value ) {
				continue;
			}
			if ( trim( (string) $sheet_value ) === '' && trim( $wc_value ) === '' ) {
				continue;
			}

			$policy = (string) ( $field_policy[ $field ] ?? $default_policy );
			$fields[] = array(
				'key'          => $field,
				'label'        => (string) ( $labels[ $field ] ?? $field ),
				'sheet_value'  => self::format_conflict_value( $field, (string) $sheet_value ),
				'wc_value'     => self::format_conflict_value( $field, $wc_value ),
				'merge_value'  => self::format_conflict_value( $field, (string) ( $merged[ $field ] ?? '' ) ),
				'policy'       => $policy,
				'policy_label' => self::policy_label( $policy ),
			);
		}

		if ( empty( $fields ) ) {
			return array(
				'success' => false,
				'message' => __( 'No field differences found — the sheet row may have changed since this conflict was queued.', 'sheetsync-for-woocommerce' ),
			);
		}

		$sku   = (string) ( $conflict_meta['sku'] ?? $product->get_sku() );
		$title = (string) ( $conflict_meta['title'] ?? $product->get_name() );
		$label = $sku !== '' ? $sku : ( $title !== '' ? $title : '#' . $product->get_id() );

		$queued_at = (string) ( $conflict_meta['at'] ?? '' );
		if ( $queued_at !== '' ) {
			$queued_at = date_i18n(
				get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
				strtotime( $queued_at . ' UTC' )
			);
		}

		return array(
			'success' => true,
			'data'    => array(
				'connection_id'   => $connection_id,
				'map_id'          => $map_id,
				'connection_name' => (string) ( $conn->name ?? '' ),
				'product_id'      => $product->get_id(),
				'product_label'   => $label,
				'product_title'   => $title,
				'product_sku'     => $sku,
				'sheet_row'       => $sheet_row,
				'queued_at'       => $queued_at,
				'on_conflict'     => $on_conflict,
				'show_merge'      => 'merge' === $on_conflict,
				'edit_product_url'=> get_edit_post_link( $product->get_id(), 'raw' ) ?: '',
				'sheet_url'       => function_exists( 'sheetsync_dashboard_export_sheet_url' )
					? sheetsync_dashboard_export_sheet_url( (string) ( $conn->spreadsheet_id ?? '' ) )
					: '',
				'fields'          => $fields,
			),
		);
	}

	private static function format_conflict_value( string $field, string $value ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		if ( $value === '' ) {
			return '—';
		}

		if ( in_array( $field, array( 'regular_price', 'sale_price', 'price' ), true ) && is_numeric( $value ) ) {
			return wp_strip_all_tags( wc_price( (float) $value ) );
		}

		if ( in_array( $field, array( 'post_content', 'post_excerpt', 'description', 'short_description' ), true ) && strlen( $value ) > 180 ) {
			return mb_substr( $value, 0, 177 ) . '…';
		}

		return $value;
	}

	private static function policy_label( string $policy ): string {
		switch ( $policy ) {
			case 'wc':
				return __( 'WooCommerce wins', 'sheetsync-for-woocommerce' );
			case 'sheet':
				return __( 'Sheet wins', 'sheetsync-for-woocommerce' );
			case 'newest':
			default:
				return __( 'Newest wins', 'sheetsync-for-woocommerce' );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function conflict_meta_from_map( object $map ): array {
		$decoded = json_decode( (string) ( $map->conflict_json ?? '' ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	private static function is_inventory_race_conflict( array $conflict_meta ): bool {
		return 'inventory_race' === (string) ( $conflict_meta['type'] ?? '' );
	}

	/**
	 * Resolve a queued conflict from the admin UI.
	 *
	 * @return array{success: bool, message: string}
	 */
	public static function resolve_queued_conflict( int $connection_id, int $map_id, string $resolution ): array {
		$map_repo = new SheetSync_Product_Map_Repository();
		$map      = $map_repo->find_by_id( $map_id );
		if ( ! $map || (int) $map->connection_id !== $connection_id || 'conflict' !== (string) ( $map->sync_status ?? '' ) ) {
			return array(
				'success' => false,
				'message' => __( 'Conflict not found.', 'sheetsync-for-woocommerce' ),
			);
		}

		$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		if ( ! $conn ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'sheetsync-for-woocommerce' ),
			);
		}

		$product = (int) $map->product_id > 0 ? wc_get_product( (int) $map->product_id ) : null;
		if ( ! $product && ! empty( $map->external_key ) ) {
			$peek = array( '_sku' => (string) $map->external_key );
			if ( str_starts_with( (string) $map->external_key, 'pid:' ) ) {
				$peek = array( 'product_id' => (string) substr( (string) $map->external_key, 4 ) );
			}
			$pid = SheetSync_Product_Map_Repository::resolve_import_product_id( $peek );
			if ( $pid > 0 ) {
				$product = wc_get_product( $pid );
			}
		}

		if ( 'dismiss' === $resolution ) {
			$map_repo->clear_conflict( $map_id );
			return array(
				'success' => true,
				'message' => __( 'Conflict dismissed.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( ! $product ) {
			return array(
				'success' => false,
				'message' => __( 'WooCommerce product not found for this conflict.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( 'apply_wc' === $resolution ) {
			if ( ! class_exists( 'SheetSync_Push_To_Sheet_Service', false ) ) {
				return array(
					'success' => false,
					'message' => __( 'Push service unavailable.', 'sheetsync-for-woocommerce' ),
				);
			}

			$conflict_meta = self::conflict_meta_from_map( $map );
			$is_race       = self::is_inventory_race_conflict( $conflict_meta );

			$ok = ( new SheetSync_Push_To_Sheet_Service() )->push_single_product( $product, $conn );
			if ( $ok ) {
				if ( $is_race && class_exists( 'SheetSync_Stock_Guard', false ) ) {
					SheetSync_Stock_Guard::persist_baseline( $connection_id, $product, $map, $map_repo );
				}
				$map_repo->clear_conflict( $map_id );
			}

			return array(
				'success' => $ok,
				'message' => $ok
					? ( $is_race
						? __( 'WooCommerce stock pushed to the sheet; inventory baseline updated.', 'sheetsync-for-woocommerce' )
						: __( 'WooCommerce version pushed to the sheet.', 'sheetsync-for-woocommerce' ) )
					: __( 'Push to sheet failed — see Sync Logs.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( 'apply_sheet' === $resolution ) {
			$conflict_meta = self::conflict_meta_from_map( $map );
			$is_race       = self::is_inventory_race_conflict( $conflict_meta );

			$sheet_row = (int) ( $map->sheet_row ?? 0 );
			if ( $sheet_row < 1 ) {
				$sheet_row = (int) ( $conflict_meta['sheet_row'] ?? 0 );
			}
			if ( $sheet_row < 1 ) {
				return array(
					'success' => false,
					'message' => __( 'Sheet row unknown for this conflict.', 'sheetsync-for-woocommerce' ),
				);
			}

			$maps     = SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn );
			$last_col = SheetSync_Field_Mapper::max_column_letter( $maps );
			$client   = new SheetSync_Sheets_Client();
			$rows     = $client->get_rows(
				$conn->spreadsheet_id,
				"{$conn->sheet_name}!A{$sheet_row}:{$last_col}{$sheet_row}"
			);
			$row = is_array( $rows[0] ?? null ) ? $rows[0] : array();
			if ( empty( array_filter( $row, static fn( $v ) => $v !== '' && $v !== null ) ) ) {
				return array(
					'success' => false,
					'message' => __( 'Sheet row is empty.', 'sheetsync-for-woocommerce' ),
				);
			}

			$updater = new SheetSync_Product_Updater( $maps );

			// Inventory race: merchant explicitly overrides WC stock — bypass stale guard once.
			// Standard two-way conflicts: stock guard stays active (apply non-stock fields only).
			if ( $is_race ) {
				$updater->bypass_stock_guard( true );
			}

			$result = $updater->update_from_data( $product, $updater->extract_data( $row ), $sheet_row, $row );

			if ( $is_race ) {
				$updater->bypass_stock_guard( false );
			}

			if ( 'updated' !== $result ) {
				return array(
					'success' => false,
					'message' => $is_race
						? __( 'Could not apply sheet stock — verify the row and try again.', 'sheetsync-for-woocommerce' )
						: __( 'Could not apply sheet row to WooCommerce.', 'sheetsync-for-woocommerce' ),
				);
			}

			$hasher       = new SheetSync_Hash_Normalizer();
			$external_key = (string) ( $map->external_key ?? SheetSync_Product_Map_Repository::external_key_for_product( $product ) );
			$peek_data    = $updater->extract_data( $row );
			SheetSync_Import_Row_Service::store_row_hash(
				$connection_id,
				$map_repo,
				$external_key,
				$hasher->sheet_hash( $row, $maps, $peek_data ),
				$sheet_row,
				$peek_data,
				true,
				$product
			);

			if ( $is_race && class_exists( 'SheetSync_Stock_Guard', false ) ) {
				SheetSync_Stock_Guard::persist_baseline( $connection_id, $product, $map, $map_repo );
			}

			$map_repo->clear_conflict( $map_id );

			return array(
				'success' => true,
				'message' => $is_race
					? __( 'Sheet stock applied to WooCommerce; inventory baseline updated.', 'sheetsync-for-woocommerce' )
					: __( 'Sheet version applied to WooCommerce.', 'sheetsync-for-woocommerce' ),
			);
		}

		return array(
			'success' => false,
			'message' => __( 'Unknown resolution action.', 'sheetsync-for-woocommerce' ),
		);
	}

	/**
	 * Resolve many queued conflicts in one request (bulk inbox / connection panel).
	 *
	 * @param int[] $map_ids Optional explicit map IDs; when empty, resolves the next batch from the queue.
	 * @return array{
	 *   success: bool,
	 *   resolved: int,
	 *   failed: int,
	 *   remaining: int,
	 *   errors: array<int, array{map_id:int,message:string}>
	 * }
	 */
	public static function resolve_queued_conflicts_batch(
		string $resolution,
		int $limit = 25,
		int $connection_id = 0,
		array $map_ids = array()
	): array {
		$limit = max( 1, min( 50, (int) apply_filters( 'sheetsync_bulk_conflict_resolve_batch', $limit ) ) );

		$allowed = array( 'dismiss', 'apply_wc', 'apply_sheet' );
		if ( ! in_array( $resolution, $allowed, true ) ) {
			return array(
				'success'   => false,
				'resolved'  => 0,
				'failed'    => 0,
				'remaining' => function_exists( 'sheetsync_count_all_conflicts' ) ? sheetsync_count_all_conflicts() : 0,
				'errors'    => array(
					array(
						'map_id'  => 0,
						'message' => __( 'Unknown resolution action.', 'sheetsync-for-woocommerce' ),
					),
				),
			);
		}

		$map_repo = new SheetSync_Product_Map_Repository();
		if ( ! empty( $map_ids ) ) {
			$maps = $map_repo->find_conflicts_by_ids( $map_ids, $connection_id );
		} else {
			$maps = $map_repo->list_conflicts_batch( $connection_id, 0, $limit );
		}

		$resolved = 0;
		$failed   = 0;
		$errors   = array();

		foreach ( $maps as $map ) {
			$conn_id = (int) ( $map->connection_id ?? 0 );
			$map_id  = (int) ( $map->id ?? 0 );
			if ( $conn_id < 1 || $map_id < 1 ) {
				continue;
			}

			$result = self::resolve_queued_conflict( $conn_id, $map_id, $resolution );
			if ( ! empty( $result['success'] ) ) {
				++$resolved;
				continue;
			}

			++$failed;
			if ( count( $errors ) < 10 ) {
				$errors[] = array(
					'map_id'  => $map_id,
					'message' => (string) ( $result['message'] ?? __( 'Resolution failed.', 'sheetsync-for-woocommerce' ) ),
				);
			}
		}

		$remaining = $connection_id > 0
			? $map_repo->count_conflicts( $connection_id )
			: ( function_exists( 'sheetsync_count_all_conflicts' ) ? sheetsync_count_all_conflicts() : 0 );

		if ( $resolved > 0 && class_exists( 'SheetSync_Logger', false ) ) {
			SheetSync_Logger::log(
				$connection_id,
				'import',
				$failed > 0 ? 'partial' : 'success',
				$resolved,
				0,
				sprintf(
					/* translators: 1: resolved count, 2: resolution slug, 3: remaining count */
					__( 'Bulk conflict resolve: %1$d resolved (%2$s); %3$d remaining.', 'sheetsync-for-woocommerce' ),
					$resolved,
					$resolution,
					$remaining
				),
				$failed
			);
		}

		return array(
			'success'   => $resolved > 0 || ( $failed === 0 && $remaining === 0 ),
			'resolved'  => $resolved,
			'failed'    => $failed,
			'remaining' => $remaining,
			'errors'    => $errors,
		);
	}
}

endif;
