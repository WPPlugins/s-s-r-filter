<?php
/**
 * Fast Faceted Indexing Engine for SmartFilter Pro.
 * Allows instant facet calculations and searches even on stores with 100,000+ products.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_Indexer {

	public static function init() {
		// Index post on save
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'delete_post', array( __CLASS__, 'on_delete_post' ), 20, 1 );

		// WooCommerce specific triggers
		add_action( 'woocommerce_update_product', array( __CLASS__, 'index_post' ), 20, 1 );
	}

	/**
	 * Post save hook.
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( in_array( $post->post_type, array( 'product', 'post' ), true ) || post_type_supports( $post->post_type, 'custom-fields' ) ) {
			self::index_post( $post_id );
		}
	}

	/**
	 * Post delete hook.
	 */
	public static function on_delete_post( $post_id ) {
		global $wpdb;
		SmartFilter_DB::init();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom indexing table deletion.
		$wpdb->delete( "{$wpdb->prefix}smartfilter_index", array( 'post_id' => absint( $post_id ) ), array( '%d' ) );
	}

	/**
	 * Index a single post or product.
	 *
	 * @param int $post_id
	 */
	public static function index_post( $post_id ) {
		global $wpdb;
		SmartFilter_DB::init();

		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			self::on_delete_post( $post_id );
			return;
		}

		$post_type = $post->post_type;

		// Clean old entries for this post
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom indexing table deletion.
		$wpdb->delete( "{$wpdb->prefix}smartfilter_index", array( 'post_id' => $post_id ), array( '%d' ) );

		$entries = array();

		// 1. Index All Taxonomies (Categories, Tags, Custom Taxonomies, WC Attributes)
		$taxonomies = get_object_taxonomies( $post_type, 'names' );
		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'slugs' ) );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				foreach ( $terms as $slug ) {
					$entries[] = array(
						'post_id'       => $post_id,
						'post_type'     => $post_type,
						'facet_key'     => 'tax_' . $taxonomy,
						'facet_value'   => $slug,
						'facet_type'    => 'taxonomy',
						'numeric_value' => null,
					);
				}
			}
		}

		// 2. WooCommerce Specific Fields (Price, Stock Status, Rating, On Sale, Featured)
		if ( 'product' === $post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( $product ) {
				// Price
				$price = $product->get_price();
				if ( '' !== $price ) {
					$entries[] = array(
						'post_id'       => $post_id,
						'post_type'     => $post_type,
						'facet_key'     => 'price',
						'facet_value'   => (string) $price,
						'facet_type'    => 'numeric',
						'numeric_value' => floatval( $price ),
					);
				}

				// Stock status
				$stock_status = $product->get_stock_status();
				$entries[] = array(
					'post_id'       => $post_id,
					'post_type'     => $post_type,
					'facet_key'     => 'stock_status',
					'facet_value'   => $stock_status,
					'facet_type'    => 'meta',
					'numeric_value' => null,
				);

				// Rating
				$rating = $product->get_average_rating();
				$entries[] = array(
					'post_id'       => $post_id,
					'post_type'     => $post_type,
					'facet_key'     => 'rating',
					'facet_value'   => (string) floor( $rating ),
					'facet_type'    => 'numeric',
					'numeric_value' => floatval( $rating ),
				);

				// On Sale
				if ( $product->is_on_sale() ) {
					$entries[] = array(
						'post_id'       => $post_id,
						'post_type'     => $post_type,
						'facet_key'     => 'on_sale',
						'facet_value'   => '1',
						'facet_type'    => 'meta',
						'numeric_value' => 1,
					);
				}

				// Featured
				if ( $product->is_featured() ) {
					$entries[] = array(
						'post_id'       => $post_id,
						'post_type'     => $post_type,
						'facet_key'     => 'featured',
						'facet_value'   => '1',
						'facet_type'    => 'meta',
						'numeric_value' => 1,
					);
				}
			}
		}

		// 3. ACF and Custom Post Meta (whitelisted or all public meta)
		$all_meta = get_post_meta( $post_id );
		foreach ( $all_meta as $meta_key => $meta_vals ) {
			// Skip internal WP hidden meta starting with underscore (except specific supported keys)
			if ( strpos( $meta_key, '_' ) === 0 && ! in_array( $meta_key, array( '_stock_status', '_rating' ), true ) ) {
				continue;
			}
			foreach ( $meta_vals as $val ) {
				$val = maybe_unserialize( $val );
				if ( is_scalar( $val ) && '' !== $val ) {
					$is_num = is_numeric( $val );
					$entries[] = array(
						'post_id'       => $post_id,
						'post_type'     => $post_type,
						'facet_key'     => 'meta_' . $meta_key,
						'facet_value'   => substr( (string) $val, 0, 250 ),
						'facet_type'    => $is_num ? 'numeric' : 'meta',
						'numeric_value' => $is_num ? floatval( $val ) : null,
					);
				} elseif ( is_array( $val ) ) {
					foreach ( $val as $sub_v ) {
						if ( is_scalar( $sub_v ) && '' !== $sub_v ) {
							$entries[] = array(
								'post_id'       => $post_id,
								'post_type'     => $post_type,
								'facet_key'     => 'meta_' . $meta_key,
								'facet_value'   => substr( (string) $sub_v, 0, 250 ),
								'facet_type'    => 'meta',
								'numeric_value' => null,
							);
						}
					}
				}
			}
		}

		// Bulk insert entries for efficiency
		if ( ! empty( $entries ) ) {
			$placeholders = array();
			$values       = array();
			foreach ( $entries as $entry ) {
				if ( null === $entry['numeric_value'] ) {
					$placeholders[] = '(%d, %s, %s, %s, %s, NULL)';
					$values[]       = $entry['post_id'];
					$values[]       = $entry['post_type'];
					$values[]       = $entry['facet_key'];
					$values[]       = $entry['facet_value'];
					$values[]       = $entry['facet_type'];
				} else {
					$placeholders[] = '(%d, %s, %s, %s, %s, %f)';
					$values[]       = $entry['post_id'];
					$values[]       = $entry['post_type'];
					$values[]       = $entry['facet_key'];
					$values[]       = $entry['facet_value'];
					$values[]       = $entry['facet_type'];
					$values[]       = $entry['numeric_value'];
				}
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$query = "INSERT INTO {$wpdb->prefix}smartfilter_index (post_id, post_type, facet_key, facet_value, facet_type, numeric_value) VALUES " . implode( ', ', $placeholders );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch insert into custom fast indexing table.
			$wpdb->query( $wpdb->prepare( $query, $values ) );
		}
	}

	/**
	 * Re-index all posts / products in batches.
	 *
	 * @param string $post_type
	 * @param int $offset
	 * @param int $limit
	 * @return array
	 */
	public static function index_batch( $post_type = 'product', $offset = 0, $limit = 50 ) {
		$posts = get_posts( array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'offset'         => $offset,
			'fields'         => 'ids',
		) );

		foreach ( $posts as $p_id ) {
			self::index_post( $p_id );
		}

		$total = wp_count_posts( $post_type )->publish ?? 0;
		$next_offset = $offset + count( $posts );
		$complete    = $next_offset >= $total || empty( $posts );

		return array(
			'processed'   => count( $posts ),
			'next_offset' => $next_offset,
			'total'       => (int) $total,
			'complete'    => $complete,
			'percentage'  => $total > 0 ? min( 100, round( ( $next_offset / $total ) * 100 ) ) : 100,
		);
	}

	/**
	 * Get real-time facet counts for matching products.
	 *
	 * @param string $facet_key
	 * @param array $matching_post_ids
	 * @return array Array of [facet_value => count]
	 */
	public static function get_facet_counts( $facet_key, $matching_post_ids = array() ) {
		global $wpdb;
		SmartFilter_DB::init();

		if ( empty( $matching_post_ids ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom facet indexing table count aggregation.
			$results = $wpdb->get_results( $wpdb->prepare(
				"SELECT facet_value, COUNT(DISTINCT post_id) as count 
				 FROM {$wpdb->prefix}smartfilter_index 
				 WHERE facet_key = %s 
				 GROUP BY facet_value",
				$facet_key
			), ARRAY_A );
		} else {
			// Limit query to matched post IDs using proper prepared placeholders (bounded to prevent packet overflow)
			$clean_ids = array_slice( array_values( array_filter( array_map( 'absint', $matching_post_ids ) ) ), 0, 5000 );
			if ( empty( $clean_ids ) ) {
				return array();
			}
			$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$query_sql    = "SELECT facet_value, COUNT(DISTINCT post_id) as count 
				 FROM {$wpdb->prefix}smartfilter_index 
				 WHERE facet_key = %s AND post_id IN ($placeholders)
				 GROUP BY facet_value";
			$prep_params  = array_merge( array( $facet_key ), $clean_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom facet indexing table count aggregation with matching post IDs.
			$results      = $wpdb->get_results( $wpdb->prepare( $query_sql, $prep_params ), ARRAY_A );
		}

		$counts = array();
		if ( ! empty( $results ) ) {
			foreach ( $results as $row ) {
				$counts[ $row['facet_value'] ] = (int) $row['count'];
			}
		} elseif ( empty( $matching_post_ids ) && 0 === strpos( $facet_key, 'tax_' ) ) {
			// Fallback to native terms if index is currently empty or indexing is in progress
			$taxonomy = substr( $facet_key, 4 );
			if ( taxonomy_exists( $taxonomy ) ) {
				$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
				if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
					foreach ( $terms as $t ) {
						$counts[ $t->slug ] = (int) $t->count;
					}
				}
			}
		}

		return $counts;
	}

	/**
	 * Get minimum and maximum numeric values for a facet (e.g. price range).
	 *
	 * @param string $facet_key
	 * @param string $post_type
	 * @return array [min, max]
	 */
	public static function get_min_max( $facet_key, $post_type = 'product' ) {
		global $wpdb;
		SmartFilter_DB::init();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Min/max calculation on custom indexing table.
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT MIN(numeric_value) as min_val, MAX(numeric_value) as max_val 
			 FROM {$wpdb->prefix}smartfilter_index 
			 WHERE facet_key = %s AND post_type = %s",
			$facet_key,
			$post_type
		) );

		if ( $row && null !== $row->min_val && null !== $row->max_val ) {
			return array(
				'min' => floor( (float) $row->min_val ),
				'max' => ceil( (float) $row->max_val ),
			);
		}

		// Fallback to querying WooCommerce postmeta directly if index has not finished building
		if ( 'price' === $facet_key && 'product' === $post_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Fallback WooCommerce price min/max calculation.
			$meta_row = $wpdb->get_row( "
				SELECT MIN(CAST(meta_value AS DECIMAL(10,2))) as min_val, 
				       MAX(CAST(meta_value AS DECIMAL(10,2))) as max_val 
				FROM {$wpdb->postmeta} 
				WHERE meta_key = '_price' AND meta_value > ''
			" );
			if ( $meta_row && null !== $meta_row->min_val && null !== $meta_row->max_val ) {
				return array(
					'min' => floor( (float) $meta_row->min_val ),
					'max' => ceil( (float) $meta_row->max_val ),
				);
			}
		}

		return array(
			'min' => 0,
			'max' => 1000,
		);
	}
}
