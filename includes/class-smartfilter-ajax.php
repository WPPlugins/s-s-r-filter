<?php
/**
 * AJAX Engine and Endpoints for SmartFilter Pro.
 * Provides lightning-fast AJAX filter responses, facet updates, and search suggestions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_AJAX {

	public static function init() {
		// Filter AJAX hooks
		add_action( 'wp_ajax_smartfilter_apply', array( __CLASS__, 'handle_filter_request' ) );
		add_action( 'wp_ajax_nopriv_smartfilter_apply', array( __CLASS__, 'handle_filter_request' ) );

		// Autocomplete Search AJAX hooks
		add_action( 'wp_ajax_smartfilter_autocomplete', array( __CLASS__, 'handle_autocomplete' ) );
		add_action( 'wp_ajax_nopriv_smartfilter_autocomplete', array( __CLASS__, 'handle_autocomplete' ) );

		// Reindexing batch AJAX hook (Admin)
		add_action( 'wp_ajax_smartfilter_reindex_batch', array( __CLASS__, 'handle_reindex_batch' ) );
	}

	/**
	 * Recursively sanitize nested filter input arrays with depth and count limits.
	 *
	 * @param mixed $value Raw input value.
	 * @param int   $depth Current recursion depth.
	 * @return mixed
	 */
	private static function sanitize_recursive_input( $value, $depth = 0 ) {
		if ( $depth > 3 ) {
			return '';
		}
		if ( is_array( $value ) ) {
			$clean = array();
			$count = 0;
			foreach ( $value as $k => $v ) {
				if ( $count >= 50 ) {
					break;
				}
				$clean_key           = is_int( $k ) ? absint( $k ) : sanitize_key( (string) $k );
				$clean[ $clean_key ] = self::sanitize_recursive_input( $v, $depth + 1 );
				++$count;
			}
			return $clean;
		}
		if ( is_scalar( $value ) ) {
			return substr( sanitize_text_field( (string) $value ), 0, 200 );
		}
		return '';
	}

	/**
	 * Resolve a publicly viewable post type, optionally constrained to a filter set.
	 *
	 * @param string $raw_post_type Requested post type.
	 * @param int    $set_id        Optional filter set ID.
	 * @return string
	 */
	private static function resolve_viewable_post_type( $raw_post_type, $set_id = 0 ) {
		$candidate = sanitize_key( (string) $raw_post_type );
		$fallback  = ( post_type_exists( 'product' ) && is_post_type_viewable( 'product' ) ) ? 'product' : 'post';

		if ( $set_id > 0 ) {
			$set = SmartFilter_DB::get_filter_set( $set_id );
			if ( $set && ! empty( $set->post_types ) ) {
				$allowed_pts = array_values( array_filter( (array) $set->post_types, 'is_post_type_viewable' ) );
				if ( ! empty( $allowed_pts ) ) {
					if ( '' !== $candidate && in_array( $candidate, $allowed_pts, true ) ) {
						return $candidate;
					}
					return $allowed_pts[0];
				}
			}
		}

		if ( '' !== $candidate && post_type_exists( $candidate ) && is_post_type_viewable( $candidate ) ) {
			return $candidate;
		}

		return $fallback;
	}

	/**
	 * Process AJAX filter request.
	 */
	public static function handle_filter_request() {
		check_ajax_referer( 'smartfilter_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized immediately via self::sanitize_recursive_input() and SmartFilter_Query::sanitize_filter_params().
		$raw_filters   = isset( $_POST['filters'] ) && is_array( $_POST['filters'] ) ? self::sanitize_recursive_input( wp_unslash( $_POST['filters'] ) ) : array();
		$filter_params = SmartFilter_Query::sanitize_filter_params( $raw_filters );

		$set_id        = isset( $_POST['set_id'] ) ? absint( $_POST['set_id'] ) : 0;
		$target_loop   = isset( $_POST['target_loop'] ) ? SmartFilter_DB::sanitize_css_selector( sanitize_text_field( wp_unslash( $_POST['target_loop'] ) ) ) : '';
		$raw_paged     = isset( $_POST['paged'] ) && is_scalar( $_POST['paged'] ) ? intval( wp_unslash( $_POST['paged'] ) ) : 1;
		$paged         = max( 1, min( 10000, $raw_paged ) );
		$is_block_loop = isset( $_POST['is_block_loop'] ) && '1' === sanitize_key( wp_unslash( $_POST['is_block_loop'] ) );
		$raw_post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		$post_type     = self::resolve_viewable_post_type( $raw_post_type, $set_id );

		$filter_params['paged'] = $paged;

		// Base query arguments - sync posts_per_page with client or WP reading setting
		$client_per_page = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 0;
		if ( $client_per_page >= 1 && $client_per_page <= 100 ) {
			$default_per_page = $client_per_page;
		} else {
			$default_per_page = (int) get_option( 'posts_per_page', 10 );
			if ( ! $default_per_page || $default_per_page < 1 ) {
				$default_per_page = 10;
			}
		}

		$base_args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => apply_filters( 'smartfilter_posts_per_page', $default_per_page ),
			'paged'          => $paged,
		);

		$query_args = SmartFilter_Query::build_query_args( $filter_params, $base_args );
		$query = new WP_Query( $query_args );

		// Render products / posts HTML
		ob_start();
		if ( $query->have_posts() ) {
			if ( ( false !== strpos( $target_loop, 'ssr-loop' ) || false !== strpos( $target_loop, 'ssr-grid' ) ) && class_exists( 'SSR_Loop_Grid_Renderer' ) ) {
				while ( $query->have_posts() ) {
					$query->the_post();
					SSR_Loop_Grid_Renderer::render_loop_item( get_the_ID(), array(
						'show_thumbnail'   => 'yes',
						'image_ratio'      => '16-10',
						'image_size'       => 'medium_large',
						'show_badges'      => 'yes',
						'show_title'       => 'yes',
						'title_tag'        => 'h3',
						'title_clamp'      => '2',
						'show_meta'        => 'yes',
						'meta_items'       => array( 'date', 'author' ),
						'show_excerpt'     => 'yes',
						'excerpt_length'   => 16,
						'show_button'      => 'yes',
						'button_text'      => __( 'Read More', 's-s-r-filter' ),
						'button_icon'      => 'arrow',
						'show_price'       => 'yes',
						'show_rating'      => 'yes',
						'show_add_to_cart' => 'yes',
					) );
				}
				wp_reset_postdata();
			} elseif ( 'product' === $post_type && ( class_exists( 'WooCommerce' ) || function_exists( 'woocommerce_product_loop_start' ) ) ) {
				self::render_woocommerce_products( $query, $is_block_loop );
			} else {
				echo '<div class="smartfilter-posts-grid">';
				while ( $query->have_posts() ) {
					$query->the_post();
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'smartfilter-post-card' ); ?>>
						<?php if ( has_post_thumbnail() ) : ?>
							<div class="smartfilter-post-thumb">
								<a href="<?php the_permalink(); ?>"><?php the_post_thumbnail( 'medium' ); ?></a>
							</div>
						<?php endif; ?>
						<div class="smartfilter-post-content">
							<h3 class="smartfilter-post-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
							<div class="smartfilter-post-excerpt"><?php the_excerpt(); ?></div>
						</div>
					</article>
					<?php
				}
				wp_reset_postdata();
				echo '</div>';
			}
		} else {
			self::render_no_results();
		}
		$html = ob_get_clean();

		// Render Pagination HTML
		$pagination_html = self::render_pagination( $query, $paged );

		// Dynamic Facet Counts calculation for real-time pruning across matching products (bounded to prevent memory exhaustion)
		$has_active_filters = ! empty( $filter_params['tax'] ) || ! empty( $filter_params['s'] ) || isset( $filter_params['min_price'] ) || isset( $filter_params['max_price'] ) || ! empty( $filter_params['rating'] ) || ! empty( $filter_params['stock_status'] ) || ! empty( $filter_params['on_sale'] );
		if ( $has_active_filters && $query->found_posts > 0 ) {
			$all_matching_args = array_merge( $query_args, array(
				'posts_per_page'         => 5000,
				'paged'                  => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			) );
			$all_query    = new WP_Query( $all_matching_args );
			$matching_ids = (array) $all_query->posts;
		} elseif ( $has_active_filters && 0 === (int) $query->found_posts ) {
			$matching_ids = array( 0 );
		} else {
			$matching_ids = array();
		}
		$facet_counts = self::calculate_dynamic_facets( $filter_params, $matching_ids, $post_type );

		// Build Active Filter Chips
		$active_chips = self::build_active_chips( $filter_params );

		// Log Analytics if enabled
		if ( class_exists( 'SmartFilter_Analytics' ) ) {
			SmartFilter_Analytics::log_filter_event( $set_id, $filter_params, $query->found_posts );
		}

		wp_send_json_success( array(
			'html'            => $html,
			'pagination'      => $pagination_html,
			'found_posts'     => (int) $query->found_posts,
			'max_num_pages'   => (int) $query->max_num_pages,
			'current_page'    => $paged,
			'facet_counts'    => $facet_counts,
			'active_chips'    => $active_chips,
			'result_count_text' => sprintf(
				/* translators: 1: matching count, 2: total items */
				_n( 'Showing %d result', 'Showing %d results', $query->found_posts, 's-s-r-filter' ),
				$query->found_posts
			),
		) );
	}

	/**
	 * Live Search Autocomplete handler.
	 */
	public static function handle_autocomplete() {
		check_ajax_referer( 'smartfilter_nonce', 'nonce' );

		$raw_term  = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		$term      = function_exists( 'mb_substr' ) ? mb_substr( trim( $raw_term ), 0, 100 ) : substr( trim( $raw_term ), 0, 100 );
		$set_id    = isset( $_GET['set_id'] ) ? absint( $_GET['set_id'] ) : 0;
		$raw_pt    = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		$post_type = self::resolve_viewable_post_type( $raw_pt, $set_id );

		if ( strlen( $term ) < 2 ) {
			wp_send_json_success( array( 'suggestions' => array() ) );
		}

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			's'              => $term,
			'posts_per_page' => 8,
		);

		$query       = new WP_Query( $args );
		$suggestions = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$post_id = get_the_ID();
				$thumb   = get_the_post_thumbnail_url( $post_id, 'thumbnail' );
				$thumb   = $thumb ? esc_url_raw( $thumb ) : '';

				$price_html = '';
				if ( 'product' === $post_type && function_exists( 'wc_get_product' ) ) {
					$product = wc_get_product( $post_id );
					if ( $product ) {
						$price_html = wp_kses_post( $product->get_price_html() );
					}
				}

				$suggestions[] = array(
					'id'        => absint( $post_id ),
					'title'     => wp_strip_all_tags( get_the_title() ),
					'url'       => esc_url_raw( get_the_permalink() ),
					'thumbnail' => $thumb,
					'price'     => $price_html,
				);
			}
			wp_reset_postdata();
		}

		wp_send_json_success( array(
			'suggestions' => $suggestions,
			'total'       => (int) $query->found_posts,
		) );
	}

	/**
	 * Handle admin reindexing in batches.
	 */
	public static function handle_reindex_batch() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 's-s-r-filter' ) ), 403 );
		}

		check_ajax_referer( 'smartfilter_admin_nonce', 'nonce' );

		$raw_pt    = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		$post_type = self::resolve_viewable_post_type( $raw_pt );
		$offset    = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;

		$batch_result = SmartFilter_Indexer::index_batch( $post_type, $offset, 50 );
		wp_send_json_success( $batch_result );
	}

	/**
	 * Calculate dynamic facets for remaining options.
	 */
	private static function calculate_dynamic_facets( $filter_params, $matching_ids, $post_type ) {
		$facets = array();

		// If indexer table has rows, fetch from indexer for blazing fast speed
		$taxonomies = get_object_taxonomies( $post_type, 'names' );
		foreach ( $taxonomies as $taxonomy ) {
			$facets[ 'tax_' . $taxonomy ] = SmartFilter_Indexer::get_facet_counts( 'tax_' . $taxonomy, $matching_ids );
		}

		// Price Range
		$facets['price_range'] = SmartFilter_Indexer::get_min_max( 'price', $post_type );

		return $facets;
	}

	/**
	 * Build array of currently active filter chips for instant display.
	 */
	private static function build_active_chips( $filter_params ) {
		$filter_params = SmartFilter_Query::sanitize_filter_params( $filter_params );
		$chips         = array();

		// Price
		if ( isset( $filter_params['min_price'] ) || isset( $filter_params['max_price'] ) ) {
			$currency = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';
			$min      = isset( $filter_params['min_price'] ) ? (string) floatval( $filter_params['min_price'] ) : '0';
			$max      = isset( $filter_params['max_price'] ) ? (string) floatval( $filter_params['max_price'] ) : '∞';
			$chips[]  = array(
				'type'  => 'price',
				'key'   => 'price',
				'label' => sprintf( '%s%s - %s%s', esc_html( $currency ), esc_html( $min ), esc_html( $currency ), esc_html( $max ) ),
			);
		}

		// Taxonomies
		if ( ! empty( $filter_params['tax'] ) && is_array( $filter_params['tax'] ) ) {
			foreach ( $filter_params['tax'] as $tax => $terms ) {
				$tax       = sanitize_key( $tax );
				$terms_arr = is_array( $terms ) ? $terms : explode( ',', (string) $terms );
				foreach ( $terms_arr as $term_slug ) {
					$term_slug = sanitize_title( $term_slug );
					$term      = get_term_by( 'slug', $term_slug, $tax );
					$chips[]   = array(
						'type'  => 'taxonomy',
						'key'   => $tax,
						'value' => $term_slug,
						'label' => esc_html( $term ? $term->name : $term_slug ),
					);
				}
			}
		}

		// Rating
		if ( ! empty( $filter_params['rating'] ) ) {
			$rating_val = floatval( $filter_params['rating'] );
			$chips[]    = array(
				'type'  => 'rating',
				'key'   => 'rating',
				'value' => $rating_val,
				'label' => sprintf( '%s★ & up', esc_html( (string) $rating_val ) ),
			);
		}

		// Stock
		if ( ! empty( $filter_params['stock_status'] ) ) {
			$stocks = is_array( $filter_params['stock_status'] ) ? $filter_params['stock_status'] : explode( ',', (string) $filter_params['stock_status'] );
			foreach ( $stocks as $st ) {
				$st      = sanitize_key( $st );
				$chips[] = array(
					'type'  => 'stock_status',
					'key'   => 'stock_status',
					'value' => $st,
					'label' => 'instock' === $st ? __( 'In Stock', 's-s-r-filter' ) : ( 'outofstock' === $st ? __( 'Out of Stock', 's-s-r-filter' ) : esc_html( $st ) ),
				);
			}
		}

		// Search
		if ( ! empty( $filter_params['s'] ) ) {
			$search_val = sanitize_text_field( $filter_params['s'] );
			$chips[]    = array(
				'type'  => 'search',
				'key'   => 's',
				'value' => $search_val,
				'label' => '"' . esc_html( $search_val ) . '"',
			);
		}

		return $chips;
	}

	/**
	 * Render empty / no-result template with Flipkart/Amazon style recommendations prompt.
	 */
	private static function render_no_results() {
		?>
		<div class="smartfilter-no-results">
			<div class="smartfilter-no-results-icon">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
					<circle cx="11" cy="11" r="8"></circle>
					<line x1="21" y1="21" x2="16.65" y2="16.65"></line>
					<line x1="8" y1="11" x2="14" y2="11"></line>
				</svg>
			</div>
			<h3 class="smartfilter-no-results-title"><?php esc_html_e( 'No matching items found', 's-s-r-filter' ); ?></h3>
			<p class="smartfilter-no-results-desc"><?php esc_html_e( 'Try clearing some filters or search using different keywords.', 's-s-r-filter' ); ?></p>
			<button type="button" class="smartfilter-btn smartfilter-reset-all-btn">
				<?php esc_html_e( 'Clear All Filters', 's-s-r-filter' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Render pagination controls.
	 */
	private static function render_pagination( $query, $current_page ) {
		if ( $query->max_num_pages <= 1 ) {
			return '';
		}

		$settings = get_option( 'smartfilter_settings', array() );
		$pagination_mode = $settings['ajax_pagination'] ?? 'load_more';

		ob_start();

		if ( 'load_more' === $pagination_mode ) {
			if ( $current_page < $query->max_num_pages ) {
				?>
				<div class="smartfilter-pagination smartfilter-load-more-wrap">
					<button type="button" class="smartfilter-btn smartfilter-load-more-btn" data-page="<?php echo esc_attr( $current_page + 1 ); ?>" data-max="<?php echo esc_attr( $query->max_num_pages ); ?>">
						<span class="smartfilter-btn-text"><?php esc_html_e( 'Load More Products', 's-s-r-filter' ); ?></span>
						<span class="smartfilter-spinner"></span>
					</button>
				</div>
				<?php
			} else {
				?>
				<div class="smartfilter-pagination smartfilter-infinite-end">
					<span>✓ <?php esc_html_e( 'All products loaded', 's-s-r-filter' ); ?></span>
				</div>
				<?php
			}
		} elseif ( 'infinite_scroll' === $pagination_mode ) {
			if ( $current_page < $query->max_num_pages ) {
				?>
				<div class="smartfilter-pagination smartfilter-infinite-trigger" data-page="<?php echo esc_attr( $current_page + 1 ); ?>" data-max="<?php echo esc_attr( $query->max_num_pages ); ?>">
					<div class="smartfilter-infinite-loader">
						<span class="smartfilter-spinner"></span>
						<span class="smartfilter-infinite-text"><?php esc_html_e( 'Loading more products...', 's-s-r-filter' ); ?></span>
					</div>
				</div>
				<?php
			} else {
				?>
				<div class="smartfilter-pagination smartfilter-infinite-end">
					<span>✓ <?php esc_html_e( 'All products loaded', 's-s-r-filter' ); ?></span>
				</div>
				<?php
			}
		} else {
			// Numeric standard pagination
			echo '<div class="smartfilter-pagination smartfilter-numeric-pagination">';
			for ( $i = 1; $i <= $query->max_num_pages; $i++ ) {
				$active_cls = ( $i === $current_page ) ? ' current' : '';
				printf(
					'<button type="button" class="smartfilter-page-num%s" data-page="%d">%d</button>',
					esc_attr( $active_cls ),
					absint( $i ),
					absint( $i )
				);
			}
			echo '</div>';
		}

		return ob_get_clean();
	}

	/**
	 * Render WooCommerce product cards matching the native theme format.
	 * If the theme is a block theme or the target loop is a block template,
	 * renders native block product cards so typography, layout, prices, and buttons remain 100% identical.
	 * Otherwise renders standard WooCommerce loop templates.
	 */
	public static function render_woocommerce_products( $query, $is_block_loop = false ) {
		$is_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		// Ensure WooCommerce block types are registered during AJAX
		if ( class_exists( '\Automattic\WooCommerce\Blocks\Package' ) ) {
			try {
				$controller = \Automattic\WooCommerce\Blocks\Package::container()->get( \Automattic\WooCommerce\Blocks\BlockTypesController::class );
				if ( method_exists( $controller, 'register_blocks' ) ) {
					$controller->register_blocks();
				}
			} catch ( \Throwable $e ) {}
		}

		if ( ( $is_block_theme || $is_block_loop ) && class_exists( 'WP_Block' ) ) {
			$block_instance = self::get_theme_product_template_block();
			if ( $block_instance ) {
				$item_block = $block_instance;
				$item_block['blockName'] = 'core/null';

				echo '<ul class="wc-block-product-template wp-block-woocommerce-product-template wc-block-product-template__responsive columns-3 is-product-collection-layout-flex">';
				while ( $query->have_posts() ) {
					$query->the_post();
					$product_id = get_the_ID();
					$post_type  = get_post_type();

					$filter_block_context = static function ( $context ) use ( $product_id, $post_type ) {
						$context['postType'] = $post_type;
						$context['postId']   = $product_id;
						return $context;
					};

					add_filter( 'render_block_context', $filter_block_context, 1 );
					$block_obj = new WP_Block( $item_block, array(
						'postType' => $post_type,
						'postId'   => $product_id,
					) );
					$block_content = $block_obj->render( array( 'dynamic' => false ) );
					remove_filter( 'render_block_context', $filter_block_context, 1 );

					$post_classes = implode( ' ', get_post_class( 'wc-block-product' ) );
					printf(
						'<li class="%s" data-wp-interactive="woocommerce/product-collection" data-wp-key="product-item-%d">%s</li>',
						esc_attr( $post_classes ),
						absint( $product_id ),
						wp_kses_post( $block_content )
					);
				}
				echo '</ul>';
				wp_reset_postdata();
				return;
			}
		}

		// Classic WooCommerce fallback
		if ( function_exists( 'woocommerce_product_loop_start' ) && function_exists( 'wc_get_template_part' ) && function_exists( 'woocommerce_product_loop_end' ) ) {
			woocommerce_product_loop_start();
			while ( $query->have_posts() ) {
				$query->the_post();
				wc_get_template_part( 'content', 'product' );
			}
			woocommerce_product_loop_end();
			wp_reset_postdata();
		}
	}

	/**
	 * Locate the theme's native WooCommerce product template block.
	 */
	private static function get_theme_product_template_block() {
		$theme_slug     = get_stylesheet();
		$template_slugs = array(
			$theme_slug . '//archive-product',
			'woocommerce//archive-product',
			$theme_slug . '//index',
		);

		foreach ( $template_slugs as $slug ) {
			$template = get_block_template( $slug, 'wp_template' );
			if ( $template && ! empty( $template->content ) ) {
				$blocks = parse_blocks( $template->content );
				$found  = self::find_product_template_block_recursive( $blocks );
				if ( $found ) {
					return $found;
				}
			}
		}

		return array(
			'blockName'   => 'woocommerce/product-template',
			'innerBlocks' => array(
				array(
					'blockName'   => 'woocommerce/product-image',
					'attrs'       => array( 'imageSizing' => 'thumbnail', 'isDescendentOfQueryLoop' => true ),
					'innerBlocks' => array(),
				),
				array(
					'blockName'   => 'core/post-title',
					'attrs'       => array( 'textAlign' => 'center', 'level' => 2, 'isLink' => true, 'fontSize' => 'medium' ),
					'innerBlocks' => array(),
				),
				array(
					'blockName'   => 'woocommerce/product-price',
					'attrs'       => array( 'textAlign' => 'center', 'isDescendentOfQueryLoop' => true, 'fontSize' => 'small' ),
					'innerBlocks' => array(),
				),
				array(
					'blockName'   => 'woocommerce/product-button',
					'attrs'       => array( 'textAlign' => 'center', 'isDescendentOfQueryLoop' => true, 'fontSize' => 'small' ),
					'innerBlocks' => array(),
				),
			),
		);
	}

	/**
	 * Recursive block search helper.
	 */
	private static function find_product_template_block_recursive( $blocks ) {
		foreach ( $blocks as $block ) {
			if ( isset( $block['blockName'] ) && 'woocommerce/product-template' === $block['blockName'] ) {
				return $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::find_product_template_block_recursive( $block['innerBlocks'] );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}
}
