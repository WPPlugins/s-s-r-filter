<?php
/**
 * Archive & Display Rules Engine for SmartFilter Pro.
 * Determines which filter set applies to current archive, shop, taxonomy, or post type page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'SmartFilter_Rules' ) ) {
	return;
}

class SmartFilter_Rules {

	public static function init() {
		// Hook into frontend to auto-inject filters on archive pages if rule matches
		add_action( 'woocommerce_before_shop_loop', array( __CLASS__, 'maybe_render_shop_filter' ), 15 );
		add_action( 'loop_start', array( __CLASS__, 'maybe_render_archive_filter' ), 10 );

		// Support Block Themes (Twenty Twenty-Five, FSE) and Block templates
		add_filter( 'render_block', array( __CLASS__, 'maybe_inject_into_block' ), 999, 2 );

		// Support Standard Pages content
		add_filter( 'the_content', array( __CLASS__, 'maybe_inject_into_content' ), 10 );

		// AJAX handler to save rules from Archive Rules admin page
		add_action( 'wp_ajax_smartfilter_save_rules', array( __CLASS__, 'handle_save_rules' ) );
	}

	/**
	 * Check if a filter set should be displayed on current page and for current user.
	 *
	 * @param array|object $filter_set
	 * @return bool
	 */
	public static function matches( $filter_set ) {
		$rules = is_string( $filter_set->rules ) ? json_decode( $filter_set->rules, true ) : ( $filter_set->rules ?? array() );
		if ( empty( $rules ) ) {
			return true; // Default show
		}

		// 1. Visibility by User Status & Roles
		if ( ! empty( $rules['user_status'] ) ) {
			if ( 'logged_in' === $rules['user_status'] && ! is_user_logged_in() ) {
				return false;
			}
			if ( 'guests' === $rules['user_status'] && is_user_logged_in() ) {
				return false;
			}
		}

		if ( ! empty( $rules['roles'] ) && is_array( $rules['roles'] ) && is_user_logged_in() ) {
			$user = wp_get_current_user();
			$user_roles = (array) $user->roles;
			if ( empty( array_intersect( $user_roles, $rules['roles'] ) ) ) {
				return false;
			}
		}

		// 2. Device Visibility
		if ( ! empty( $rules['devices'] ) && 'all' !== $rules['devices'] ) {
			$is_mobile = wp_is_mobile();
			if ( 'desktop' === $rules['devices'] && $is_mobile ) {
				return false;
			}
			if ( 'mobile' === $rules['devices'] && ! $is_mobile ) {
				return false;
			}
		}

		// 3. Page Location Conditions
		$location        = $rules['location'] ?? 'all';
		$set_post_types  = SmartFilter_DB::clean_post_types( $filter_set->post_types ?? '' );
		$has_woocommerce = class_exists( 'WooCommerce' ) || function_exists( 'is_shop' );

		if ( 'shortcode_only' === $location || 'none' === $location ) {
			return false; // Manual shortcode placement only
		}

		$shop_page_id = function_exists( 'wc_get_page_id' ) ? absint( wc_get_page_id( 'shop' ) ) : 0;
		$is_shop_page = ( function_exists( 'is_shop' ) && is_shop() )
			|| ( $shop_page_id > 0 && function_exists( 'is_page' ) && is_page( $shop_page_id ) )
			|| ( $has_woocommerce && function_exists( 'is_post_type_archive' ) && is_post_type_archive( 'product' ) );

		$is_wc_tax = function_exists( 'is_product_taxonomy' ) && is_product_taxonomy();

		if ( 'shop' === $location ) {
			return $is_shop_page;
		}

		if ( 'product_cat' === $location ) {
			if ( function_exists( 'is_product_category' ) && is_product_category() ) {
				if ( ! empty( $rules['categories'] ) ) {
					$current_cat = get_queried_object();
					if ( ! $current_cat ) {
						return false;
					}
					$cats = (array) $rules['categories'];
					return in_array( (string) $current_cat->term_id, $cats, true )
						|| in_array( (int) $current_cat->term_id, $cats, true )
						|| in_array( $current_cat->slug, $cats, true );
				}
				return true;
			}
			return false;
		}

		if ( 'specific_pages' === $location ) {
			if ( function_exists( 'is_page' ) && is_page() ) {
				if ( ! empty( $rules['pages'] ) ) {
					$pages      = (array) $rules['pages'];
					$current_id = get_queried_object_id();
					return in_array( (string) $current_id, $pages, true )
						|| in_array( (int) $current_id, $pages, true )
						|| is_page( $pages );
				}
				return true;
			}
			return false;
		}

		if ( 'cpt_archive' === $location ) {
			if ( is_post_type_archive() ) {
				$target_pts = ! empty( $rules['post_types'] ) ? (array) $rules['post_types'] : $set_post_types;
				if ( ! $has_woocommerce ) {
					$target_pts = array_diff( $target_pts, array( 'product' ) );
				}
				if ( empty( $target_pts ) ) {
					return false;
				}
				return is_post_type_archive( $target_pts );
			}
			return false;
		}

		if ( 'all' === $location ) {
			if ( $is_shop_page || $is_wc_tax ) {
				return in_array( 'product', $set_post_types, true );
			}
			if ( in_array( 'post', $set_post_types, true ) ) {
				if ( is_home() || is_category() || is_tag() || is_author() || is_date() || is_search() || ( is_archive() && ! is_post_type_archive() ) ) {
					return true;
				}
			}
			$other_pts = array_diff( $set_post_types, array( 'product', 'post' ) );
			if ( ! empty( $other_pts ) ) {
				if ( is_post_type_archive( $other_pts ) ) {
					return true;
				}
				$other_taxes = get_object_taxonomies( $other_pts, 'names' );
				if ( ! empty( $other_taxes ) && is_tax( $other_taxes ) ) {
					return true;
				}
			}
			return false;
		}

		return false;
	}

	/**
	 * Parse and sanitize layout geometry for an active filter set.
	 *
	 * @param object $set Filter set row object.
	 * @return array
	 */
	private static function parse_set_layout( $set ) {
		$allowed_layouts   = array( 'sidebar', 'horizontal', 'off_canvas', 'accordion', 'amazon', 'flipkart' );
		$raw_layout        = sanitize_key( (string) ( $set->layout ?? 'sidebar' ) );
		$layout            = in_array( $raw_layout, $allowed_layouts, true ) ? $raw_layout : 'sidebar';
		$config            = is_string( $set->config ) ? json_decode( $set->config, true ) : ( is_array( $set->config ) ? $set->config : array() );
		$allowed_positions = array( 'left', 'right' );
		$raw_pos           = sanitize_key( (string) ( $config['sidebar_position'] ?? 'left' ) );
		$sidebar_pos       = in_array( $raw_pos, $allowed_positions, true ) ? $raw_pos : 'left';
		$is_sidebar        = in_array( $layout, array( 'sidebar', 'amazon', 'flipkart' ), true );
		$is_drawer         = ( 'off_canvas' === $layout );

		if ( $is_drawer ) {
			$raw_w           = ! empty( $config['container_width'] ) ? $config['container_width'] : '360px';
			$container_width = ( '100%' === $raw_w ) ? '360px' : SmartFilter_DB::sanitize_container_width( $raw_w, '360px' );
		} else {
			$fallback        = $is_sidebar ? '280px' : '100%';
			$raw_w           = ! empty( $config['container_width'] ) ? $config['container_width'] : $fallback;
			$container_width = SmartFilter_DB::sanitize_container_width( $raw_w, $fallback );
		}

		return array(
			'layout'          => $layout,
			'sidebar_pos'     => $sidebar_pos,
			'is_sidebar'      => $is_sidebar,
			'is_drawer'       => $is_drawer,
			'container_width' => $container_width,
		);
	}

	/**
	 * Auto-inject filter on WooCommerce shop / archive pages (Classic themes).
	 */
	public static function maybe_render_shop_filter() {
		// If Block theme (FSE), let maybe_inject_into_block handle wrapping cleanly
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return;
		}

		// Avoid duplicate rendering
		if ( defined( 'SMARTFILTER_RENDERED_ARCHIVE' ) ) {
			return;
		}

		$sets = SmartFilter_DB::get_filter_sets( 'active' );
		foreach ( $sets as $set ) {
			if ( self::matches( $set ) ) {
				define( 'SMARTFILTER_RENDERED_ARCHIVE', true );
				$geom            = self::parse_set_layout( $set );
				$sidebar_pos     = $geom['sidebar_pos'];
				$is_sidebar      = $geom['is_sidebar'];
				$container_width = $geom['container_width'];

				if ( $is_sidebar ) {
					$row_class = 'smartfilter-archive-row-layout smartfilter-layout-sidebar-row smartfilter-sidebar-' . sanitize_html_class( $sidebar_pos ) . ' alignwide';
					echo '<div class="' . esc_attr( $row_class ) . '" style="--sf-container-width: ' . esc_attr( $container_width ) . ';">';
					echo '<aside class="smartfilter-archive-sidebar-col">';
					echo '<div class="smartfilter-archive-auto-wrapper smartfilter-sidebar-' . esc_attr( $sidebar_pos ) . '">';
					SmartFilter_Public::render_filter_set( $set->id, array(), true );
					echo '</div>';
					echo '</aside>';
					echo '<main class="smartfilter-archive-products-col">';
					add_action( 'woocommerce_after_shop_loop', array( __CLASS__, 'close_shop_filter_layout' ), 999 );
					add_action( 'woocommerce_no_products_found', array( __CLASS__, 'close_shop_filter_layout' ), 999 );
				} else {
					$top_class = 'smartfilter-archive-top-wrapper smartfilter-archive-auto-wrapper alignwide';
					echo '<div class="' . esc_attr( $top_class ) . '" style="--sf-container-width: ' . esc_attr( $container_width ) . ';">';
					SmartFilter_Public::render_filter_set( $set->id, array(), true );
					echo '</div>';
				}

				// If AJAX pagination is set to infinite_scroll or load_more, hook WooCommerce pagination
				$sf_settings = get_option( 'smartfilter_settings', array() );
				$sf_pag_mode = $sf_settings['ajax_pagination'] ?? 'load_more';
				if ( in_array( $sf_pag_mode, array( 'infinite_scroll', 'load_more' ), true ) ) {
					remove_action( 'woocommerce_after_shop_loop', 'woocommerce_pagination', 10 );
					add_action( 'woocommerce_after_shop_loop', array( __CLASS__, 'render_archive_ajax_pagination' ), 10 );
				}

				break;
			}
		}
	}

	public static function close_shop_filter_layout() {
		echo '</main></div><!-- /.smartfilter-archive-row-layout -->';
	}

	/**
	 * Render AJAX pagination placeholder on archive page initial load.
	 */
	public static function render_archive_ajax_pagination() {
		global $wp_query;
		if ( ! $wp_query || $wp_query->max_num_pages <= 1 ) {
			return;
		}

		$settings = get_option( 'smartfilter_settings', array() );
		$pagination_mode = $settings['ajax_pagination'] ?? 'load_more';
		$current_page    = max( 1, get_query_var( 'paged' ) );

		if ( 'infinite_scroll' === $pagination_mode ) {
			if ( $current_page < $wp_query->max_num_pages ) {
				?>
				<div class="smartfilter-pagination smartfilter-infinite-trigger" data-page="<?php echo esc_attr( $current_page + 1 ); ?>" data-max="<?php echo esc_attr( $wp_query->max_num_pages ); ?>">
					<div class="smartfilter-infinite-loader">
						<span class="smartfilter-spinner"></span>
						<span class="smartfilter-infinite-text"><?php esc_html_e( 'Loading more products...', 's-s-r-filter' ); ?></span>
					</div>
				</div>
				<?php
			}
		} elseif ( 'load_more' === $pagination_mode ) {
			if ( $current_page < $wp_query->max_num_pages ) {
				?>
				<div class="smartfilter-pagination smartfilter-load-more-wrap">
					<button type="button" class="smartfilter-btn smartfilter-load-more-btn" data-page="<?php echo esc_attr( $current_page + 1 ); ?>" data-max="<?php echo esc_attr( $wp_query->max_num_pages ); ?>">
						<span class="smartfilter-btn-text"><?php esc_html_e( 'Load More Products', 's-s-r-filter' ); ?></span>
						<span class="smartfilter-spinner"></span>
					</button>
				</div>
				<?php
			}
		}
	}

	/**
	 * Auto-inject filter into Gutenberg/FSE Block themes (Twenty Twenty-Five, WooCommerce blocks).
	 */
	public static function maybe_inject_into_block( $block_content, $block ) {
		if ( is_admin() || wp_doing_ajax() ) {
			return $block_content;
		}

		$block_name = $block['blockName'] ?? '';
		$target_blocks = array(
			'woocommerce/product-collection',
			'woocommerce/all-products',
			'woocommerce/product-grid',
			'core/query',
		);

		if ( ! in_array( $block_name, $target_blocks, true ) ) {
			return $block_content;
		}

		// Avoid duplicate injection
		if ( defined( 'SMARTFILTER_RENDERED_ARCHIVE' ) ) {
			return $block_content;
		}

		$sets = SmartFilter_DB::get_filter_sets( 'active' );
		foreach ( $sets as $set ) {
			if ( self::matches( $set ) ) {
				define( 'SMARTFILTER_RENDERED_ARCHIVE', true );
				$geom            = self::parse_set_layout( $set );
				$layout          = $geom['layout'];
				$sidebar_pos     = $geom['sidebar_pos'];
				$is_sidebar      = $geom['is_sidebar'];
				$is_drawer       = $geom['is_drawer'];
				$container_width = $geom['container_width'];

				$filter_html = SmartFilter_Public::render_filter_set( $set->id );
				if ( $is_sidebar ) {
					$filter_html = '<div class="smartfilter-archive-auto-wrapper smartfilter-sidebar-' . esc_attr( $sidebar_pos ) . '">' . $filter_html . '</div>';
				}

				if ( $is_sidebar ) {
					$row_class = 'smartfilter-archive-row-layout smartfilter-layout-sidebar-row smartfilter-sidebar-' . sanitize_html_class( $sidebar_pos ) . ' alignwide';
					return '<div class="' . esc_attr( $row_class ) . '" style="--sf-container-width: ' . esc_attr( $container_width ) . ';">'
						. '<aside class="smartfilter-archive-sidebar-col">' . $filter_html . '</aside>'
						. '<main class="smartfilter-archive-products-col">' . $block_content . '</main>'
						. '</div>';
				}

				$top_class = 'smartfilter-archive-top-wrapper smartfilter-archive-auto-wrapper smartfilter-top-layout-' . sanitize_html_class( $layout ) . ' smartfilter-sidebar-' . sanitize_html_class( $sidebar_pos ) . ' alignwide';
				$wrapper_style = $is_drawer ? '--sf-container-width: 100%; width: 100%;' : ( '--sf-container-width: ' . esc_attr( $container_width ) . ';' );
				return '<div class="' . esc_attr( $top_class ) . '" style="' . esc_attr( $wrapper_style ) . '">' . $filter_html . '</div>' . $block_content;
			}
		}

		return $block_content;
	}

	/**
	 * Auto-inject filter into standard page content if targeted.
	 */
	public static function maybe_inject_into_content( $content ) {
		if ( is_admin() || wp_doing_ajax() || defined( 'SMARTFILTER_RENDERED_ARCHIVE' ) ) {
			return $content;
		}

		if ( ! is_page() ) {
			return $content;
		}

		$sets = SmartFilter_DB::get_filter_sets( 'active' );
		foreach ( $sets as $set ) {
			$rules = is_string( $set->rules ) ? json_decode( $set->rules, true ) : ( $set->rules ?? array() );
			$loc   = $rules['location'] ?? 'all';
			if ( ( 'specific_pages' === $loc || 'all' === $loc || 'shop' === $loc ) && self::matches( $set ) ) {
				define( 'SMARTFILTER_RENDERED_ARCHIVE', true );
				$geom            = self::parse_set_layout( $set );
				$sidebar_pos     = $geom['sidebar_pos'];
				$is_sidebar      = $geom['is_sidebar'];
				$container_width = $geom['container_width'];

				$filter_html = SmartFilter_Public::render_filter_set( $set->id );
				if ( $is_sidebar ) {
					$filter_html = '<div class="smartfilter-archive-auto-wrapper smartfilter-sidebar-' . esc_attr( $sidebar_pos ) . '">' . $filter_html . '</div>';
				}

				if ( $is_sidebar ) {
					$row_class = 'smartfilter-archive-row-layout smartfilter-layout-sidebar-row smartfilter-sidebar-' . sanitize_html_class( $sidebar_pos ) . ' alignwide';
					return '<div class="' . esc_attr( $row_class ) . '" style="--sf-container-width: ' . esc_attr( $container_width ) . ';">'
						. '<aside class="smartfilter-archive-sidebar-col">' . $filter_html . '</aside>'
						. '<main class="smartfilter-archive-products-col">' . $content . '</main>'
						. '</div>';
				}

				$top_class = 'smartfilter-archive-top-wrapper smartfilter-archive-auto-wrapper alignwide';
				return '<div class="' . esc_attr( $top_class ) . '" style="--sf-container-width: ' . esc_attr( $container_width ) . ';">' . $filter_html . '</div>' . $content;
			}
		}

		return $content;
	}

	/**
	 * Archive loop injection hook.
	 */
	public static function maybe_render_archive_filter( $query ) {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return;
		}

		$is_wc_shop = function_exists( 'is_shop' ) && is_shop();
		$is_wc_tax  = function_exists( 'is_product_taxonomy' ) && is_product_taxonomy();

		if ( ! is_admin() && $query instanceof WP_Query && $query->is_main_query() && ( is_archive() || is_home() ) && ! $is_wc_shop && ! $is_wc_tax ) {
			if ( defined( 'SMARTFILTER_RENDERED_ARCHIVE' ) ) {
				return;
			}
			$sets = SmartFilter_DB::get_filter_sets( 'active' );
			foreach ( $sets as $set ) {
				if ( self::matches( $set ) ) {
					define( 'SMARTFILTER_RENDERED_ARCHIVE', true );
					echo '<div class="smartfilter-archive-auto-wrapper">';
					SmartFilter_Public::render_filter_set( $set->id, array(), true );
					echo '</div>';
					break;
				}
			}
		}
	}

	/**
	 * AJAX Handler to save archive display rules for filter sets.
	 */
	public static function handle_save_rules() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 's-s-r-filter' ) ), 403 );
		}
		check_ajax_referer( 'smartfilter_admin_nonce', 'nonce' );

		$rules_data = isset( $_POST['rules_data'] ) && is_array( $_POST['rules_data'] )
			? map_deep( wp_unslash( $_POST['rules_data'] ), 'sanitize_text_field' )
			: array();

		if ( empty( $rules_data ) || ! is_array( $rules_data ) ) {
			wp_send_json_error( array( 'message' => __( 'No rules data received.', 's-s-r-filter' ) ), 400 );
		}

		foreach ( array_slice( $rules_data, 0, 50, true ) as $set_id => $set_rules ) {
			$set_id = absint( $set_id );
			if ( ! $set_id || ! is_array( $set_rules ) ) {
				continue;
			}

			$set = SmartFilter_DB::get_filter_set( $set_id );
			if ( ! $set ) {
				continue;
			}

			$existing_rules  = is_string( $set->rules ) ? json_decode( $set->rules, true ) : ( $set->rules ?? array() );
			$existing_config = is_string( $set->config ) ? json_decode( $set->config, true ) : ( $set->config ?? array() );

			$sanitized_rules = SmartFilter_DB::sanitize_filter_rules( $set_rules );
			$merged_rules    = array_merge( is_array( $existing_rules ) ? $existing_rules : array(), $sanitized_rules );

			if ( ! empty( $sanitized_rules['target_loop'] ) ) {
				$existing_config['target_loop'] = $sanitized_rules['target_loop'];
			}

			$set_title = ( ! empty( $set->title ) && 'Untitled Filter' !== $set->title ) ? $set->title : ( ( 1 === (int) $set_id ) ? 'Filter 1' : 'Filter ' . $set_id );
			SmartFilter_DB::save_filter_set( $set_id, array(
				'title'      => $set_title,
				'slug'       => $set->slug,
				'post_types' => SmartFilter_DB::clean_post_types( $set->post_types ),
				'layout'     => $set->layout,
				'config'     => SmartFilter_DB::sanitize_filter_config( is_array( $existing_config ) ? $existing_config : array() ),
				'rules'      => $merged_rules,
				'status'     => $set->status ?? 'active',
			) );
		}

		wp_send_json_success( array( 'message' => __( 'Archive display rules saved successfully!', 's-s-r-filter' ) ) );
	}
}
