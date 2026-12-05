<?php
/**
 * Smart Query Builder & Query Optimizer for SmartFilter Pro.
 * Handles parsing filter parameters into high-speed WP_Query & taxonomy/meta clauses.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_Query {

	public static function init() {
		// Hook into pre_get_posts for archive pages if enabled
		add_action( 'pre_get_posts', array( __CLASS__, 'modify_archive_query' ), 25 );
	}

	/**
	 * Collect meta keys explicitly configured in active filter sets or allowed via filter.
	 *
	 * @return array
	 */
	public static function get_allowed_meta_keys() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}

		$keys = array();
		$sets = SmartFilter_DB::get_filter_sets( 'active' );
		if ( ! empty( $sets ) ) {
			foreach ( $sets as $set ) {
				$config = is_string( $set->config ) ? json_decode( $set->config, true ) : ( is_array( $set->config ) ? $set->config : array() );
				if ( ! empty( $config['items'] ) && is_array( $config['items'] ) ) {
					foreach ( $config['items'] as $item ) {
						if ( ! empty( $item['meta_key'] ) && is_scalar( $item['meta_key'] ) ) {
							$mk = sanitize_key( (string) $item['meta_key'] );
							if ( '' !== $mk && 0 !== strpos( $mk, '_' ) ) {
								$keys[] = $mk;
							}
						}
					}
				}
			}
		}

		/**
		 * Filter the list of post meta keys permitted in public filter queries.
		 *
		 * @param array $keys Allowed meta keys.
		 */
		$allowed = array_values( array_unique( array_filter( (array) apply_filters( 'smartfilter_allowed_meta_keys', $keys ) ) ) );
		return $allowed;
	}

	/**
	 * Check whether a taxonomy is safe for public filtering.
	 *
	 * @param string $tax Taxonomy slug.
	 * @return bool
	 */
	public static function is_allowed_taxonomy( $tax ) {
		if ( '' === $tax || ! taxonomy_exists( $tax ) ) {
			return false;
		}
		if ( function_exists( 'is_taxonomy_viewable' ) && is_taxonomy_viewable( $tax ) ) {
			return true;
		}
		$tax_obj = get_taxonomy( $tax );
		if ( $tax_obj && ! empty( $tax_obj->public ) ) {
			return true;
		}
		// WooCommerce attribute taxonomies (pa_*) may have public => false depending on configuration.
		if ( 0 === strpos( $tax, 'pa_' ) && ( class_exists( 'WooCommerce' ) || function_exists( 'taxonomy_is_product_attribute' ) ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Sanitize and strictly validate filter input parameters.
	 *
	 * @param mixed $raw_filters Raw or pre-sanitized filter parameters array.
	 * @return array Validated and type-cast filter parameters.
	 */
	public static function sanitize_filter_params( $raw_filters ) {
		if ( ! is_array( $raw_filters ) ) {
			return array();
		}

		$clean = array();

		// 1. Pagination
		if ( isset( $raw_filters['paged'] ) && is_scalar( $raw_filters['paged'] ) && is_numeric( $raw_filters['paged'] ) ) {
			$paged_int = (int) $raw_filters['paged'];
			if ( $paged_int >= 1 ) {
				$clean['paged'] = min( 10000, $paged_int );
			}
		}

		// 2. Search keyword
		if ( isset( $raw_filters['s'] ) && is_scalar( $raw_filters['s'] ) ) {
			$search = trim( sanitize_text_field( (string) $raw_filters['s'] ) );
			if ( '' !== $search ) {
				$clean['s'] = function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 200 ) : substr( $search, 0, 200 );
			}
		}

		// 3. Orderby (strict allowlist)
		if ( isset( $raw_filters['orderby'] ) && is_scalar( $raw_filters['orderby'] ) ) {
			$allowed_orderby = array( 'price', 'price-asc', 'price-desc', 'date', 'newest', 'popularity', 'rating', 'title', 'title-asc', 'title-desc' );
			$orderby         = sanitize_key( (string) $raw_filters['orderby'] );
			if ( in_array( $orderby, $allowed_orderby, true ) ) {
				$clean['orderby'] = $orderby;
			}
		}

		// 4. Price bounds (strictly finite numeric >= 0)
		if ( isset( $raw_filters['min_price'] ) && is_scalar( $raw_filters['min_price'] ) && '' !== (string) $raw_filters['min_price'] && is_numeric( $raw_filters['min_price'] ) ) {
			$min_val = floatval( $raw_filters['min_price'] );
			if ( is_finite( $min_val ) ) {
				$clean['min_price'] = max( 0, min( 1000000000, $min_val ) );
			}
		}
		if ( isset( $raw_filters['max_price'] ) && is_scalar( $raw_filters['max_price'] ) && '' !== (string) $raw_filters['max_price'] && is_numeric( $raw_filters['max_price'] ) ) {
			$max_val = floatval( $raw_filters['max_price'] );
			if ( is_finite( $max_val ) ) {
				$clean['max_price'] = max( 0, min( 1000000000, $max_val ) );
			}
		}
		if ( isset( $clean['min_price'], $clean['max_price'] ) && $clean['min_price'] > $clean['max_price'] ) {
			$tmp                = $clean['min_price'];
			$clean['min_price'] = $clean['max_price'];
			$clean['max_price'] = $tmp;
		}

		// 5. Rating (strictly numeric 0..5)
		if ( isset( $raw_filters['rating'] ) && is_scalar( $raw_filters['rating'] ) && '' !== (string) $raw_filters['rating'] && is_numeric( $raw_filters['rating'] ) ) {
			$rating = floatval( $raw_filters['rating'] );
			if ( is_finite( $rating ) && $rating > 0 && $rating <= 5 ) {
				$clean['rating'] = $rating;
			}
		}

		// 6. Stock status (strict allowlist)
		if ( ! empty( $raw_filters['stock_status'] ) ) {
			$allowed_stock = array( 'instock', 'outofstock', 'onbackorder' );
			$raw_stocks    = is_array( $raw_filters['stock_status'] )
				? array_slice( $raw_filters['stock_status'], 0, 10 )
				: ( is_scalar( $raw_filters['stock_status'] ) ? array_slice( explode( ',', (string) $raw_filters['stock_status'] ), 0, 10 ) : array() );
			$valid_stocks  = array();
			foreach ( $raw_stocks as $st ) {
				if ( is_scalar( $st ) ) {
					$st_key = sanitize_key( (string) $st );
					if ( in_array( $st_key, $allowed_stock, true ) ) {
						$valid_stocks[] = $st_key;
					}
				}
			}
			if ( ! empty( $valid_stocks ) ) {
				$clean['stock_status'] = array_values( array_unique( $valid_stocks ) );
			}
		}

		// 7. On sale flag
		if ( ! empty( $raw_filters['on_sale'] ) && is_scalar( $raw_filters['on_sale'] ) && in_array( (string) $raw_filters['on_sale'], array( '1', 'true', 'yes' ), true ) ) {
			$clean['on_sale'] = '1';
		}

		// 8. Taxonomies (validated against viewable taxonomies & bounded)
		if ( ! empty( $raw_filters['tax'] ) && is_array( $raw_filters['tax'] ) ) {
			$clean_tax = array();
			foreach ( array_slice( $raw_filters['tax'], 0, 20, true ) as $raw_tax => $raw_terms ) {
				$tax = sanitize_key( (string) $raw_tax );
				if ( ! self::is_allowed_taxonomy( $tax ) || empty( $raw_terms ) ) {
					continue;
				}
				$terms_arr   = is_array( $raw_terms )
					? array_slice( $raw_terms, 0, 30 )
					: ( is_scalar( $raw_terms ) ? array_slice( explode( ',', (string) $raw_terms ), 0, 30 ) : array() );
				$clean_terms = array();
				foreach ( $terms_arr as $term_slug ) {
					if ( is_scalar( $term_slug ) ) {
						$slug = sanitize_title( substr( (string) $term_slug, 0, 200 ) );
						if ( '' !== $slug ) {
							$clean_terms[] = $slug;
						}
					}
				}
				if ( ! empty( $clean_terms ) ) {
					$clean_tax[ $tax ] = array_values( array_unique( $clean_terms ) );
				}
			}
			if ( ! empty( $clean_tax ) ) {
				$clean['tax'] = $clean_tax;
			}
		}

		// 9. Taxonomy operators
		if ( ! empty( $raw_filters['tax_op'] ) && is_array( $raw_filters['tax_op'] ) ) {
			$clean_op = array();
			foreach ( array_slice( $raw_filters['tax_op'], 0, 20, true ) as $raw_tax => $raw_op ) {
				$tax = sanitize_key( (string) $raw_tax );
				if ( ! self::is_allowed_taxonomy( $tax ) || ! is_scalar( $raw_op ) ) {
					continue;
				}
				$op = strtoupper( sanitize_key( (string) $raw_op ) );
				if ( in_array( $op, array( 'AND', 'IN', 'OR' ), true ) ) {
					$clean_op[ $tax ] = $op;
				}
			}
			if ( ! empty( $clean_op ) ) {
				$clean['tax_op'] = $clean_op;
			}
		}

		// 10. Custom meta filters (restricted to non-internal, configured/allowlisted meta keys)
		if ( ! empty( $raw_filters['meta'] ) && is_array( $raw_filters['meta'] ) ) {
			$allowed_meta = self::get_allowed_meta_keys();
			$clean_meta   = array();
			foreach ( array_slice( $raw_filters['meta'], 0, 20, true ) as $raw_key => $m_val ) {
				$m_key = sanitize_key( (string) $raw_key );
				if ( '' === $m_key || 0 === strpos( $m_key, '_' ) || ! in_array( $m_key, $allowed_meta, true ) ) {
					continue;
				}
				if ( is_array( $m_val ) ) {
					$vals = array();
					foreach ( array_slice( $m_val, 0, 30 ) as $v ) {
						if ( is_scalar( $v ) && '' !== (string) $v ) {
							$vals[] = substr( sanitize_text_field( (string) $v ), 0, 200 );
						}
					}
					if ( ! empty( $vals ) ) {
						$clean_meta[ $m_key ] = $vals;
					}
				} elseif ( is_scalar( $m_val ) && '' !== (string) $m_val ) {
					$clean_meta[ $m_key ] = substr( sanitize_text_field( (string) $m_val ), 0, 200 );
				}
			}
			if ( ! empty( $clean_meta ) ) {
				$clean['meta'] = $clean_meta;
			}
		}

		return $clean;
	}

	/**
	 * Build query arguments from requested filters.
	 *
	 * @param array $filter_params Raw filter input parameters
	 * @param array $base_args Base WP_Query arguments
	 * @return array Modified WP_Query arguments
	 */
	public static function build_query_args( $filter_params = array(), $base_args = array() ) {
		$filter_params = self::sanitize_filter_params( $filter_params );
		$default_pt    = post_type_exists( 'product' ) ? 'product' : 'post';
		$args          = wp_parse_args( $base_args, array(
			'post_type'      => $default_pt,
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			'paged'          => 1,
		) );

		$tax_queries  = array( 'relation' => 'AND' );
		$meta_queries = array( 'relation' => 'AND' );

		// 1. Pagination
		if ( ! empty( $filter_params['paged'] ) ) {
			$args['paged'] = absint( $filter_params['paged'] );
		}

		// 2. Search Keyword
		if ( ! empty( $filter_params['s'] ) ) {
			$args['s'] = sanitize_text_field( $filter_params['s'] );
		}

		// 3. Sorting
		if ( ! empty( $filter_params['orderby'] ) ) {
			$orderby = sanitize_text_field( $filter_params['orderby'] );
			switch ( $orderby ) {
				case 'price':
				case 'price-asc':
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce sorting meta key.
					$args['meta_key'] = '_price';
					$args['orderby']  = 'meta_value_num';
					$args['order']    = 'ASC';
					break;
				case 'price-desc':
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce sorting meta key.
					$args['meta_key'] = '_price';
					$args['orderby']  = 'meta_value_num';
					$args['order']    = 'DESC';
					break;
				case 'date':
				case 'newest':
					$args['orderby'] = 'date';
					$args['order']   = 'DESC';
					break;
				case 'popularity':
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce sorting meta key.
					$args['meta_key'] = 'total_sales';
					$args['orderby']  = 'meta_value_num';
					$args['order']    = 'DESC';
					break;
				case 'rating':
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Standard WooCommerce sorting meta key.
					$args['meta_key'] = '_wc_average_rating';
					$args['orderby']  = 'meta_value_num';
					$args['order']    = 'DESC';
					break;
				case 'title':
				case 'title-asc':
					$args['orderby'] = 'title';
					$args['order']   = 'ASC';
					break;
				case 'title-desc':
					$args['orderby'] = 'title';
					$args['order']   = 'DESC';
					break;
				default:
					break;
			}
		}

		// 4. Price Slider
		if ( isset( $filter_params['min_price'] ) || isset( $filter_params['max_price'] ) ) {
			$min = isset( $filter_params['min_price'] ) && '' !== $filter_params['min_price'] ? floatval( $filter_params['min_price'] ) : 0;
			$max = isset( $filter_params['max_price'] ) && '' !== $filter_params['max_price'] ? floatval( $filter_params['max_price'] ) : PHP_INT_MAX;

			$meta_queries[] = array(
				'key'     => '_price',
				'value'   => array( $min, $max ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
		}

		// 5. Rating Filter
		if ( ! empty( $filter_params['rating'] ) ) {
			$min_rating = floatval( $filter_params['rating'] );
			$meta_queries[] = array(
				'key'     => '_wc_average_rating',
				'value'   => $min_rating,
				'compare' => '>=',
				'type'    => 'DECIMAL(2,1)',
			);
		}

		// 6. Stock Status
		if ( ! empty( $filter_params['stock_status'] ) ) {
			$stocks = is_array( $filter_params['stock_status'] ) ? $filter_params['stock_status'] : explode( ',', $filter_params['stock_status'] );
			$stocks = array_map( 'sanitize_text_field', $stocks );
			$meta_queries[] = array(
				'key'     => '_stock_status',
				'value'   => $stocks,
				'compare' => 'IN',
			);
		}

		// 7. On Sale Filter
		if ( ! empty( $filter_params['on_sale'] ) && '1' === (string) $filter_params['on_sale'] ) {
			$product_ids_on_sale = function_exists( 'wc_get_product_ids_on_sale' ) ? wc_get_product_ids_on_sale() : array();
			if ( empty( $product_ids_on_sale ) ) {
				$args['post__in'] = array( 0 ); // No results
			} else {
				$args['post__in'] = empty( $args['post__in'] ) ? $product_ids_on_sale : array_intersect( $args['post__in'], $product_ids_on_sale );
			}
		}

		// 8. Taxonomies (Categories, Tags, Brands, Attributes) - default AND logic (match ALL selected terms)
		if ( ! empty( $filter_params['tax'] ) && is_array( $filter_params['tax'] ) ) {
			foreach ( $filter_params['tax'] as $tax => $terms ) {
				if ( empty( $terms ) ) {
					continue;
				}
				$tax       = sanitize_key( $tax );
				$terms_arr = is_array( $terms ) ? $terms : explode( ',', $terms );
				$terms_arr = array_values( array_unique( array_filter( array_map( 'sanitize_title', $terms_arr ) ) ) );
				if ( empty( $terms_arr ) ) {
					continue;
				}

				$explicit_op = isset( $filter_params['tax_op'][ $tax ] ) ? strtoupper( $filter_params['tax_op'][ $tax ] ) : 'AND';
				$use_or      = in_array( $explicit_op, array( 'IN', 'OR' ), true );

				if ( $use_or || count( $terms_arr ) === 1 ) {
					$tax_queries[] = array(
						'taxonomy'         => $tax,
						'field'            => 'slug',
						'terms'            => $terms_arr,
						'operator'         => 'IN',
						'include_children' => true,
					);
				} else {
					// Require ALL selected terms (including child terms) to match (AND logic)
					foreach ( $terms_arr as $single_term ) {
						$tax_queries[] = array(
							'taxonomy'         => $tax,
							'field'            => 'slug',
							'terms'            => array( $single_term ),
							'operator'         => 'IN',
							'include_children' => true,
						);
					}
				}
			}
		}

		// 9. Custom Meta Fields & ACF
		if ( ! empty( $filter_params['meta'] ) && is_array( $filter_params['meta'] ) ) {
			foreach ( $filter_params['meta'] as $m_key => $m_val ) {
				if ( '' === $m_val || empty( $m_val ) ) {
					continue;
				}
				$m_key = sanitize_key( $m_key );
				if ( is_array( $m_val ) ) {
					$meta_queries[] = array(
						'key'     => $m_key,
						'value'   => array_map( 'sanitize_text_field', $m_val ),
						'compare' => 'IN',
					);
				} else {
					$meta_queries[] = array(
						'key'     => $m_key,
						'value'   => sanitize_text_field( $m_val ),
						'compare' => '=',
					);
				}
			}
		}

		// Merge Tax Queries
		if ( count( $tax_queries ) > 1 ) {
			if ( ! empty( $args['tax_query'] ) ) {
				$tax_queries[] = $args['tax_query'];
			}
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Faceted taxonomy filtering required for shop archives.
			$args['tax_query'] = $tax_queries;
		}

		// Merge Meta Queries
		if ( count( $meta_queries ) > 1 ) {
			if ( ! empty( $args['meta_query'] ) ) {
				$meta_queries[] = $args['meta_query'];
			}
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Faceted meta filtering (price, rating, stock) required for shop archives.
			$args['meta_query'] = $meta_queries;
		}

		return apply_filters( 'smartfilter_query_args', $args, $filter_params );
	}

	/**
	 * Execute optimized query and return matching post IDs and HTML.
	 *
	 * @param array $query_args
	 * @return array
	 */
	public static function execute_query( $query_args ) {
		// Cache key for identical requests
		$cache_key = 'smartfilter_' . md5( wp_json_encode( $query_args ) );
		$cached = wp_cache_get( $cache_key, 'smartfilter' );
		if ( false !== $cached ) {
			return $cached;
		}

		$query = new WP_Query( $query_args );

		$result = array(
			'posts'         => $query->posts,
			'found_posts'   => (int) $query->found_posts,
			'max_num_pages' => (int) $query->max_num_pages,
			'post_ids'      => wp_list_pluck( $query->posts, 'ID' ),
		);

		wp_cache_set( $cache_key, $result, 'smartfilter', 300 );

		return $result;
	}

	/**
	 * Check whether GET parameters contain any SmartFilter query variables.
	 *
	 * @param array $raw_get Sanitized GET parameters.
	 * @return bool
	 */
	public static function has_filter_get_params( $raw_get ) {
		if ( ! is_array( $raw_get ) ) {
			return false;
		}
		foreach ( array_keys( $raw_get ) as $raw_key ) {
			$k = sanitize_key( (string) $raw_key );
			if ( 0 === strpos( $k, 'filter_' ) || 0 === strpos( $k, 'meta_' ) || in_array( $k, array( 'min_price', 'max_price', 'rating', 'stock_status', 'on_sale', 'sf_s', 'smartfilter_active' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Modify main archive query if SmartFilter URL parameters are present.
	 *
	 * @param WP_Query $query
	 */
	public static function modify_archive_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( $query->get( '_smartfilter_applied' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL query parameters on public frontend archives.
		$raw_get = isset( $_GET ) && is_array( $_GET ) ? map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ) : array();
		if ( ! self::has_filter_get_params( $raw_get ) ) {
			return;
		}

		$filter_params = self::parse_get_params( $raw_get );

		// Preserve the main query's post_type (defaulting to 'post' when unset on standard blog/category archives).
		$base_vars = $query->query_vars;
		if ( empty( $base_vars['post_type'] ) ) {
			$base_vars['post_type'] = $query->is_post_type_archive( 'product' ) ? 'product' : 'post';
		}

		$built_args = self::build_query_args( $filter_params, $base_vars );
		$apply_keys = array( 'tax_query', 'meta_query', 'post__in', 's', 'orderby', 'order', 'meta_key', 'paged' );
		foreach ( $apply_keys as $key ) {
			if ( isset( $built_args[ $key ] ) ) {
				$query->set( $key, $built_args[ $key ] );
			}
		}
		$query->set( '_smartfilter_applied', true );
	}

	/**
	 * Convert $_GET URL params into clean, validated filter params.
	 *
	 * @param array $get Pre-unslashed and sanitized GET parameters.
	 * @return array
	 */
	public static function parse_get_params( $get ) {
		$defaults = array(
			'tax'          => array(),
			'meta'         => array(),
			's'            => '',
			'orderby'      => '',
			'paged'        => 1,
			'min_price'    => null,
			'max_price'    => null,
			'rating'       => null,
			'stock_status' => null,
			'on_sale'      => null,
		);

		if ( ! is_array( $get ) ) {
			return $defaults;
		}

		$raw_params = array(
			'tax'  => array(),
			'meta' => array(),
		);

		foreach ( $get as $raw_k => $v ) {
			$k = sanitize_key( (string) $raw_k );
			if ( 'filter_cat' === $k ) {
				$raw_params['tax']['product_cat'] = is_array( $v )
					? array_map( 'sanitize_title', array_filter( $v, 'is_scalar' ) )
					: ( is_scalar( $v ) ? explode( ',', sanitize_text_field( (string) $v ) ) : array() );
			} elseif ( 0 === strpos( $k, 'filter_' ) ) {
				$tax = sanitize_key( substr( $k, 7 ) );
				if ( '' !== $tax ) {
					$raw_params['tax'][ $tax ] = is_array( $v )
						? array_map( 'sanitize_title', array_filter( $v, 'is_scalar' ) )
						: ( is_scalar( $v ) ? explode( ',', sanitize_text_field( (string) $v ) ) : array() );
				}
			} elseif ( 0 === strpos( $k, 'meta_' ) ) {
				$meta = sanitize_key( substr( $k, 5 ) );
				if ( '' !== $meta ) {
					$raw_params['meta'][ $meta ] = is_array( $v )
						? array_map( 'sanitize_text_field', array_filter( $v, 'is_scalar' ) )
						: ( is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '' );
				}
			} elseif ( ( 'min_price' === $k || 'max_price' === $k ) && is_scalar( $v ) && is_numeric( $v ) ) {
				$raw_params[ $k ] = max( 0, floatval( $v ) );
			} elseif ( 'rating' === $k && is_scalar( $v ) && is_numeric( $v ) ) {
				$raw_params['rating'] = floatval( $v );
			} elseif ( 'stock_status' === $k && ( is_scalar( $v ) || is_array( $v ) ) ) {
				$raw_params['stock_status'] = is_array( $v ) ? array_map( 'sanitize_key', array_filter( $v, 'is_scalar' ) ) : sanitize_text_field( (string) $v );
			} elseif ( 'on_sale' === $k && is_scalar( $v ) ) {
				$raw_params['on_sale'] = sanitize_text_field( (string) $v );
			} elseif ( ( 'orderby' === $k || 'sort' === $k ) && is_scalar( $v ) ) {
				$raw_params['orderby'] = sanitize_key( (string) $v );
			} elseif ( ( 'sf_s' === $k || 's' === $k ) && is_scalar( $v ) ) {
				$raw_params['s'] = sanitize_text_field( (string) $v );
			} elseif ( ( 'sf_page' === $k || 'paged' === $k ) && is_scalar( $v ) && is_numeric( $v ) ) {
				$raw_params['paged'] = max( 1, absint( $v ) );
			}
		}

		return array_merge( $defaults, self::sanitize_filter_params( $raw_params ) );
	}
}
