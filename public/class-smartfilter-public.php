<?php
/**
 * Public facing functionality, asset enqueuing, and layout renderer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_Public {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ) );
	}

	/**
	 * Convert a hex color to an RGB comma-separated triplet.
	 *
	 * @param string $hex Hex color string.
	 * @return string
	 */
	private static function hex_to_rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '37, 99, 235';
		}
		return sprintf(
			'%d, %d, %d',
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) )
		);
	}

	/**
	 * Register public styles and Vanilla JS filter engine.
	 */
	public static function register_assets() {
		if ( wp_style_is( 'smartfilter-public', 'registered' ) && wp_script_is( 'smartfilter-public', 'registered' ) ) {
			return;
		}

		$settings     = get_option( 'smartfilter_settings', array() );
		$accent_color = sanitize_hex_color( $settings['theme_accent_color'] ?? '#2563eb' ) ?: '#2563eb';
		$accent_rgb   = self::hex_to_rgb( $accent_color );

		$css_path = SMARTFILTER_PLUGIN_PATH . 'public/css/smartfilter-public.css';
		$js_path  = SMARTFILTER_PLUGIN_PATH . 'public/js/smartfilter-public.js';
		$css_ver  = file_exists( $css_path ) ? filemtime( $css_path ) : SMARTFILTER_VERSION;
		$js_ver   = file_exists( $js_path ) ? filemtime( $js_path ) : SMARTFILTER_VERSION;

		wp_register_style(
			'smartfilter-public',
			SMARTFILTER_PLUGIN_URL . 'public/css/smartfilter-public.css',
			array(),
			$css_ver
		);

		wp_add_inline_style( 'smartfilter-public', ":root { --sf-accent: {$accent_color}; --sf-accent-rgb: {$accent_rgb}; }" );

		wp_register_script(
			'smartfilter-public',
			SMARTFILTER_PLUGIN_URL . 'public/js/smartfilter-public.js',
			array(),
			$js_ver,
			true
		);

		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';

		wp_localize_script( 'smartfilter-public', 'smartfilter_params', array(
			'ajax_url'        => admin_url( 'admin-ajax.php' ),
			'nonce'           => wp_create_nonce( 'smartfilter_nonce' ),
			'currency_symbol' => $currency_symbol,
			'currency_pos'    => get_option( 'woocommerce_currency_pos', 'left' ),
			'settings'        => array(
				'debounce_delay'    => (int) ( $settings['debounce_delay'] ?? 300 ),
				'scroll_to_top'     => ! empty( $settings['scroll_to_top'] ),
				'enable_url_hash'   => ! empty( $settings['enable_url_hash'] ),
				'auto_detect_loops' => ! empty( $settings['auto_detect_loops'] ),
				'ajax_pagination'   => $settings['ajax_pagination'] ?? 'load_more',
			),
			'i18n'            => array(
				'loading'       => __( 'Filtering...', 's-s-r-filter' ),
				'loading_more'  => __( 'Loading more products...', 's-s-r-filter' ),
				'no_results'    => __( 'No products found', 's-s-r-filter' ),
				'clear_all'     => __( 'Clear All', 's-s-r-filter' ),
				'apply_filters' => __( 'Apply Filters', 's-s-r-filter' ),
			),
		) );
	}

	/**
	 * Enqueue registered public assets on demand.
	 */
	public static function enqueue_assets_now() {
		if ( ! wp_style_is( 'smartfilter-public', 'registered' ) || ! wp_script_is( 'smartfilter-public', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'smartfilter-public' );
		wp_enqueue_script( 'smartfilter-public' );
	}

	/**
	 * Determine whether the current frontend request requires filter assets.
	 *
	 * @return bool
	 */
	public static function should_enqueue_on_current_request() {
		// 1. URL already carries SmartFilter query parameters.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL query check for conditional asset loading.
		if ( ! empty( $_GET ) && class_exists( 'SmartFilter_Query' ) && SmartFilter_Query::has_filter_get_params( wp_unslash( $_GET ) ) ) {
			return true;
		}

		// 2. An active filter set display rule matches this page/archive.
		$sets = SmartFilter_DB::get_filter_sets( 'active' );
		if ( ! empty( $sets ) ) {
			foreach ( $sets as $set ) {
				if ( SmartFilter_Rules::matches( $set ) ) {
					return true;
				}
			}
		}

		// 3. Singular post content contains a SmartFilter shortcode or block.
		if ( is_singular() ) {
			global $post;
			if ( $post instanceof WP_Post ) {
				$content = (string) $post->post_content;
				if ( false !== strpos( $content, '[ssrfilter' ) || false !== strpos( $content, '[smartfilter' ) ) {
					return true;
				}
				if ( function_exists( 'has_block' ) && has_block( 'smartfilter/filter-panel', $post ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Register assets and enqueue only when needed on the current page.
	 */
	public static function maybe_enqueue_assets() {
		self::register_assets();
		if ( self::should_enqueue_on_current_request() ) {
			self::enqueue_assets_now();
		}
	}

	/**
	 * Backward-compatible public enqueue helper.
	 */
	public static function enqueue_assets() {
		self::enqueue_assets_now();
	}

	/**
	 * Main renderer for a Filter Set.
	 *
	 * @param int|string $id_or_slug
	 * @param array $overrides
	 * @return string
	 */
	public static function render_filter_set( $id_or_slug, $overrides = array(), $echo = false ) {
		$set = SmartFilter_DB::get_filter_set( $id_or_slug );
		if ( ! $set || ( ! empty( $set->status ) && 'inactive' === $set->status ) ) {
			return '';
		}

		self::enqueue_assets_now();

		$config = is_string( $set->config ) ? json_decode( $set->config, true ) : ( is_array( $set->config ) ? $set->config : array() );
		$rules  = is_string( $set->rules ) ? json_decode( $set->rules, true ) : ( is_array( $set->rules ) ? $set->rules : array() );

		$allowed_layouts = array( 'sidebar', 'horizontal', 'off_canvas', 'accordion', 'amazon', 'flipkart' );
		$raw_layout      = sanitize_key( (string) ( $overrides['layout'] ?? $set->layout ?? 'sidebar' ) );
		$layout          = in_array( $raw_layout, $allowed_layouts, true ) ? $raw_layout : 'sidebar';

		$target = SmartFilter_DB::sanitize_css_selector( (string) ( $overrides['target_loop'] ?? $rules['target_loop'] ?? $config['target_loop'] ?? '' ) );

		$allowed_positions = array( 'left', 'right' );
		$raw_sidebar_pos   = sanitize_key( (string) ( $overrides['sidebar_position'] ?? $config['sidebar_position'] ?? 'left' ) );
		$sidebar_pos       = in_array( $raw_sidebar_pos, $allowed_positions, true ) ? $raw_sidebar_pos : 'left';

		$is_sidebar  = in_array( $layout, array( 'sidebar', 'amazon', 'flipkart' ), true );
		$is_drawer   = ( 'off_canvas' === $layout );
		if ( $is_drawer ) {
			$raw_width       = ! empty( $overrides['container_width'] ) ? $overrides['container_width'] : ( ! empty( $config['container_width'] ) ? $config['container_width'] : '360px' );
			$container_width = ( '100%' === $raw_width ) ? '360px' : SmartFilter_DB::sanitize_container_width( $raw_width, '360px' );
		} else {
			$fallback_w      = $is_sidebar ? '280px' : '100%';
			$raw_width       = ! empty( $overrides['container_width'] ) ? $overrides['container_width'] : ( ! empty( $config['container_width'] ) ? $config['container_width'] : $fallback_w );
			$container_width = SmartFilter_DB::sanitize_container_width( $raw_width, $fallback_w );
		}

		$allowed_modes     = array( 'auto', 'button' );
		$raw_filter_mode   = sanitize_key( (string) ( $overrides['filter_mode'] ?? $config['filter_mode'] ?? 'auto' ) );
		$filter_mode       = in_array( $raw_filter_mode, $allowed_modes, true ) ? $raw_filter_mode : 'auto';
		$apply_button_text = sanitize_text_field( (string) ( ! empty( $overrides['apply_button_text'] ) ? $overrides['apply_button_text'] : ( ! empty( $config['apply_button_text'] ) ? $config['apply_button_text'] : __( 'Apply Filters', 's-s-r-filter' ) ) ) );

		$post_types_arr    = is_array( $set->post_types ) ? $set->post_types : SmartFilter_DB::clean_post_types( $set->post_types ?? '' );
		$default_pt        = ( post_type_exists( 'product' ) && is_post_type_viewable( 'product' ) ) ? 'product' : 'post';
		$primary_post_type = ! empty( $post_types_arr[0] ) && post_type_exists( $post_types_arr[0] ) && is_post_type_viewable( $post_types_arr[0] ) ? $post_types_arr[0] : $default_pt;

		ob_start();
		?>
		<div class="smartfilter-container smartfilter-layout-<?php echo esc_attr( $layout ); ?> smartfilter-sidebar-<?php echo esc_attr( $sidebar_pos ); ?> alignwide" 
			 data-set-id="<?php echo esc_attr( $set->id ); ?>" 
			 data-filter-mode="<?php echo esc_attr( $filter_mode ); ?>"
			 data-apply-button-text="<?php echo esc_attr( $apply_button_text ); ?>"
			 data-target-loop="<?php echo esc_attr( $target ); ?>"
			 data-sidebar-position="<?php echo esc_attr( $sidebar_pos ); ?>"
			 data-container-width="<?php echo esc_attr( $container_width ); ?>"
			 style="--sf-container-width: <?php echo esc_attr( $container_width ); ?>;"
			 data-post-type="<?php echo esc_attr( $primary_post_type ); ?>">

			<!-- Mobile Filter Drawer Trigger -->
			<div class="smartfilter-mobile-trigger-wrap">
				<button type="button" class="smartfilter-btn smartfilter-mobile-toggle-btn">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
						<line x1="4" y1="21" x2="4" y2="14"></line>
						<line x1="4" y1="10" x2="4" y2="3"></line>
						<line x1="12" y1="21" x2="12" y2="12"></line>
						<line x1="12" y1="8" x2="12" y2="3"></line>
						<line x1="20" y1="21" x2="20" y2="16"></line>
						<line x1="20" y1="12" x2="20" y2="3"></line>
						<line x1="1" y1="14" x2="7" y2="14"></line>
						<line x1="9" y1="8" x2="15" y2="8"></line>
						<line x1="17" y1="16" x2="23" y2="16"></line>
					</svg>
					<span><?php esc_html_e( 'Filters', 's-s-r-filter' ); ?></span>
					<span class="smartfilter-badge smartfilter-active-count-badge" style="display:none;">0</span>
				</button>
			</div>

			<!-- Main Filter Panel -->
			<div class="smartfilter-panel">
				<!-- Header with Reset & Close for Mobile -->
				<div class="smartfilter-panel-header">
					<span class="smartfilter-panel-title"><?php echo esc_html( $set->title ); ?></span>
					<div class="smartfilter-panel-actions">
						<button type="button" class="smartfilter-reset-link smartfilter-reset-all-btn"><?php esc_html_e( 'Clear All', 's-s-r-filter' ); ?></button>
						<button type="button" class="smartfilter-close-drawer-btn" aria-label="<?php esc_attr_e( 'Close', 's-s-r-filter' ); ?>">✕</button>
					</div>
				</div>

				<!-- Active Filter Chips Bar -->
				<div class="smartfilter-active-chips-wrap" style="display:none;">
					<div class="smartfilter-chips-list"></div>
				</div>

				<!-- Filter Items Loop -->
				<div class="smartfilter-items">
					<?php
					$items = $config['items'] ?? array();
					foreach ( $items as $index => $item ) {
						self::render_filter_item( $item, $index, $set );
					}
					?>
				</div>

				<?php if ( 'button' === $filter_mode ) : ?>
				<!-- Manual Apply / Action Buttons -->
				<div class="smartfilter-apply-actions-wrap">
					<button type="button" class="smartfilter-btn smartfilter-btn-primary smartfilter-apply-filters-btn">
						<span class="smartfilter-apply-btn-label"><?php echo esc_html( $apply_button_text ); ?></span>
						<span class="smartfilter-pending-count" style="display:none;"></span>
					</button>
					<button type="button" class="smartfilter-btn smartfilter-btn-secondary smartfilter-reset-all-btn">
						<?php esc_html_e( 'Reset', 's-s-r-filter' ); ?>
					</button>
				</div>
				<?php endif; ?>

				<!-- Mobile Drawer Footer Actions -->
				<div class="smartfilter-drawer-footer">
					<button type="button" class="smartfilter-btn smartfilter-btn-secondary smartfilter-reset-all-btn"><?php esc_html_e( 'Reset', 's-s-r-filter' ); ?></button>
					<button type="button" class="smartfilter-btn smartfilter-btn-primary smartfilter-apply-drawer-btn"><?php esc_html_e( 'Apply Filters', 's-s-r-filter' ); ?></button>
				</div>
			</div>

			<!-- Mobile Backdrop Overlay -->
			<div class="smartfilter-backdrop"></div>
		</div>
		<?php
		$output = ob_get_clean();
		if ( $echo ) {
			echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		return $output;
	}

	/**
	 * Render an individual filter component item.
	 */
	public static function render_filter_item( $item, $index, $set ) {
		$type         = $item['type'] ?? 'category';
		$title        = $item['title'] ?? ucfirst( str_replace( '_', ' ', $type ) );
		$mode         = $item['display_mode'] ?? ( 'dropdown' === $type ? 'dropdown' : ( 'radio' === $type ? 'radio' : 'checkbox' ) );
		$layout       = $set->layout ?? 'sidebar';
		$is_accordion = ( 'accordion' === $mode ) || ( 'sidebar' === $layout && 'dropdown' !== $mode && 'dropdown' !== $type );
		$is_collapsed = $is_accordion && filter_var( $item['collapsed'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$key          = $item['taxonomy'] ?? $item['meta_key'] ?? $type;

		// 1. Standalone Dropdown Select (Not wrapped in accordion)
		if ( 'dropdown' === $mode || 'dropdown' === $type ) {
			?>
			<div class="smartfilter-item smartfilter-item-dropdown" data-type="dropdown" data-key="<?php echo esc_attr( $key ); ?>">
				<?php if ( ! empty( $title ) ) : ?>
					<label class="smartfilter-item-title smartfilter-dropdown-title" style="display: block; margin-bottom: 0.45rem; font-weight: 600; font-size: 0.95rem; color: var(--sf-text-main);">
						<?php echo esc_html( $title ); ?>
					</label>
				<?php endif; ?>
				<div class="smartfilter-dropdown-wrap">
					<?php self::render_taxonomy_dropdown( $item ); ?>
				</div>
			</div>
			<?php
			return;
		}

		// 2. Standard Filter Widgets
		?>
		<div class="smartfilter-item smartfilter-item-<?php echo esc_attr( $type ); ?><?php echo $is_accordion ? ' is-accordion' : ''; ?><?php echo $is_collapsed ? ' is-collapsed' : ''; ?>" 
			 data-type="<?php echo esc_attr( $type ); ?>" 
			 data-key="<?php echo esc_attr( $key ); ?>">
			
			<div class="smartfilter-item-header">
				<h4 class="smartfilter-item-title"><?php echo esc_html( $title ); ?></h4>
				<?php if ( $is_accordion ) : ?>
					<span class="smartfilter-item-toggle">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
					</span>
				<?php endif; ?>
			</div>

			<div class="smartfilter-item-body">
				<?php
				switch ( $type ) {
					case 'taxonomy':
					case 'category':
					case 'checkbox':
						if ( 'accordion' === $mode ) {
							self::render_taxonomy_accordion( $item );
						} elseif ( 'radio' === $mode ) {
							self::render_taxonomy_radios( $item );
						} else {
							self::render_taxonomy_checkboxes( $item );
						}
						break;
					case 'radio':
						self::render_taxonomy_radios( $item );
						break;
					case 'price_slider':
						self::render_price_slider( $item );
						break;
					case 'color_swatch':
					case 'size_swatch':
						if ( smartfilter_is_pro() ) {
							do_action( 'smartfilter_render_pro_item', $type, $item, $set );
						} else {
							echo '<div class="smartfilter-pro-gated-item" style="padding:10px; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:6px; font-size:13px; color:#64748b; text-align:center;">';
							echo esc_html__( 'Color and Size Swatches are available in S.S.R. Filter Pro.', 's-s-r-filter' );
							echo '</div>';
						}
						break;
					case 'rating':
						self::render_rating_filter( $item );
						break;
					case 'stock_status':
						self::render_stock_filter( $item );
						break;
					case 'on_sale':
						self::render_on_sale_filter( $item );
						break;
					case 'search':
						self::render_search_filter( $item );
						break;
					case 'sort':
						self::render_sort_filter( $item );
						break;
					default:
						do_action( 'smartfilter_render_custom_item', $item, $set );
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Taxonomy Checkboxes (Hierarchical or Flat).
	 */
	private static function render_taxonomy_checkboxes( $item ) {
		$taxonomy = $item['taxonomy'] ?? 'product_cat';
		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
		) );

		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			echo '<p class="smartfilter-empty-terms">' . esc_html__( 'No options available.', 's-s-r-filter' ) . '</p>';
			return;
		}

		$searchable = ! empty( $item['searchable'] ) && 'false' !== $item['searchable'] && false !== $item['searchable'] && '0' !== $item['searchable'] && 0 !== $item['searchable'];
		if ( $searchable ) {
			?>
			<div class="smartfilter-search-within">
				<input type="text" class="smartfilter-search-input" placeholder="<?php esc_attr_e( 'Search options...', 's-s-r-filter' ); ?>">
			</div>
			<?php
		}

		echo '<ul class="smartfilter-list smartfilter-checkbox-list">';
		foreach ( $terms as $term ) {
			?>
			<li class="smartfilter-list-item" data-term-slug="<?php echo esc_attr( $term->slug ); ?>">
				<label class="smartfilter-label">
					<input type="checkbox" name="filter_<?php echo esc_attr( $taxonomy ); ?>[]" value="<?php echo esc_attr( $term->slug ); ?>" class="smartfilter-input-checkbox">
					<span class="smartfilter-custom-checkbox"></span>
					<span class="smartfilter-term-name"><?php echo esc_html( $term->name ); ?></span>
					<span class="smartfilter-count" data-count-key="tax_<?php echo esc_attr( $taxonomy ); ?>_<?php echo esc_attr( $term->slug ); ?>">(<?php echo esc_html( $term->count ); ?>)</span>
				</label>
			</li>
			<?php
		}
		echo '</ul>';
	}

	/**
	 * Render Taxonomy Accordion (Hierarchical Collapsible).
	 */
	private static function render_taxonomy_accordion( $item ) {
		$taxonomy = $item['taxonomy'] ?? 'product_cat';
		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
		) );

		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			echo '<p class="smartfilter-empty-terms">' . esc_html__( 'No options available.', 's-s-r-filter' ) . '</p>';
			return;
		}

		$searchable = ! empty( $item['searchable'] ) && 'false' !== $item['searchable'] && false !== $item['searchable'] && '0' !== $item['searchable'] && 0 !== $item['searchable'];
		if ( $searchable ) {
			?>
			<div class="smartfilter-search-within">
				<input type="text" class="smartfilter-search-input" placeholder="<?php esc_attr_e( 'Search options...', 's-s-r-filter' ); ?>">
			</div>
			<?php
		}

		$parents = array();
		$children_by_parent = array();

		foreach ( $terms as $term ) {
			if ( 0 === (int) $term->parent ) {
				$parents[] = $term;
			} else {
				$children_by_parent[ $term->parent ][] = $term;
			}
		}

		if ( empty( $parents ) ) {
			$parents = $terms;
		}

		echo '<div class="smartfilter-accordion-group">';
		foreach ( $parents as $parent ) {
			$children = $children_by_parent[ $parent->term_id ] ?? array();
			$has_children = ! empty( $children );
			?>
			<div class="smartfilter-accordion-item<?php echo $has_children ? ' has-children' : ''; ?>" data-term-slug="<?php echo esc_attr( $parent->slug ); ?>">
				<div class="smartfilter-accordion-header">
					<label class="smartfilter-label">
						<input type="checkbox" name="filter_<?php echo esc_attr( $taxonomy ); ?>[]" value="<?php echo esc_attr( $parent->slug ); ?>" class="smartfilter-input-checkbox">
						<span class="smartfilter-custom-checkbox"></span>
						<span class="smartfilter-term-name"><?php echo esc_html( $parent->name ); ?></span>
						<span class="smartfilter-count" data-count-key="tax_<?php echo esc_attr( $taxonomy ); ?>_<?php echo esc_attr( $parent->slug ); ?>">(<?php echo esc_html( $parent->count ); ?>)</span>
					</label>
					<?php if ( $has_children ) : ?>
						<button type="button" class="smartfilter-accordion-toggle" aria-label="<?php esc_attr_e( 'Toggle Subcategories', 's-s-r-filter' ); ?>">
							<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
						</button>
					<?php endif; ?>
				</div>

				<?php if ( $has_children ) : ?>
					<div class="smartfilter-accordion-panel" style="display: none;">
						<ul class="smartfilter-list smartfilter-sublist">
							<?php foreach ( $children as $child ) : ?>
								<li class="smartfilter-list-item" data-term-slug="<?php echo esc_attr( $child->slug ); ?>">
									<label class="smartfilter-label">
										<input type="checkbox" name="filter_<?php echo esc_attr( $taxonomy ); ?>[]" value="<?php echo esc_attr( $child->slug ); ?>" class="smartfilter-input-checkbox">
										<span class="smartfilter-custom-checkbox"></span>
										<span class="smartfilter-term-name"><?php echo esc_html( $child->name ); ?></span>
										<span class="smartfilter-count" data-count-key="tax_<?php echo esc_attr( $taxonomy ); ?>_<?php echo esc_attr( $child->slug ); ?>">(<?php echo esc_html( $child->count ); ?>)</span>
									</label>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}
		echo '</div>';
	}

	/**
	 * Render Taxonomy Radios.
	 */
	private static function render_taxonomy_radios( $item ) {
		$taxonomy = $item['taxonomy'] ?? 'product_cat';
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );

		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return;
		}

		echo '<ul class="smartfilter-list smartfilter-radio-list">';
		foreach ( $terms as $term ) {
			?>
			<li class="smartfilter-list-item" data-term-slug="<?php echo esc_attr( $term->slug ); ?>">
				<label class="smartfilter-label">
					<input type="radio" name="filter_<?php echo esc_attr( $taxonomy ); ?>" value="<?php echo esc_attr( $term->slug ); ?>" class="smartfilter-input-radio">
					<span class="smartfilter-custom-radio"></span>
					<span class="smartfilter-term-name"><?php echo esc_html( $term->name ); ?></span>
					<span class="smartfilter-count">(<?php echo esc_html( $term->count ); ?>)</span>
				</label>
			</li>
			<?php
		}
		echo '</ul>';
	}

	/**
	 * Render Taxonomy Dropdown.
	 */
	private static function render_taxonomy_dropdown( $item ) {
		$taxonomy = $item['taxonomy'] ?? 'product_cat';
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );

		?>
		<select class="smartfilter-select" name="filter_<?php echo esc_attr( $taxonomy ); ?>">
			<option value=""><?php esc_html_e( 'All Options', 's-s-r-filter' ); ?></option>
			<?php if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) : ?>
				<?php foreach ( $terms as $term ) : ?>
					<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?> (<?php echo esc_html( $term->count ); ?>)</option>
				<?php endforeach; ?>
			<?php endif; ?>
		</select>
		<?php
	}

	/**
	 * Render Price Slider (Dual Handle).
	 */
	private static function render_price_slider( $item ) {
		$min_max = SmartFilter_Indexer::get_min_max( 'price', 'product' );
		$currency = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';
		$min = $min_max['min'];
		$max = max( $min_max['max'], $min + 100 );

		?>
		<div class="smartfilter-price-slider-wrap" data-min="<?php echo esc_attr( $min ); ?>" data-max="<?php echo esc_attr( $max ); ?>">
			<div class="smartfilter-range-track">
				<div class="smartfilter-range-highlight"></div>
				<input type="range" class="smartfilter-range-input smartfilter-range-min" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" value="<?php echo esc_attr( $min ); ?>" step="1" aria-label="<?php esc_attr_e( 'Minimum price', 's-s-r-filter' ); ?>">
				<input type="range" class="smartfilter-range-input smartfilter-range-max" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" value="<?php echo esc_attr( $max ); ?>" step="1" aria-label="<?php esc_attr_e( 'Maximum price', 's-s-r-filter' ); ?>">
			</div>
			<div class="smartfilter-price-inputs">
				<div class="smartfilter-price-field">
					<span class="smartfilter-currency"><?php echo esc_html( $currency ); ?></span>
					<input type="number" class="smartfilter-num-input smartfilter-input-min-price" value="<?php echo esc_attr( $min ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" aria-label="<?php esc_attr_e( 'Min price', 's-s-r-filter' ); ?>">
				</div>
				<span class="smartfilter-price-separator">–</span>
				<div class="smartfilter-price-field">
					<span class="smartfilter-currency"><?php echo esc_html( $currency ); ?></span>
					<input type="number" class="smartfilter-num-input smartfilter-input-max-price" value="<?php echo esc_attr( $max ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" aria-label="<?php esc_attr_e( 'Max price', 's-s-r-filter' ); ?>">
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Rating Star Filter.
	 */
	private static function render_rating_filter( $item ) {
		$ratings = array( 4, 3, 2, 1 );
		echo '<div class="smartfilter-rating-list">';
		foreach ( $ratings as $r ) {
			?>
			<div class="smartfilter-rating-item" data-rating="<?php echo esc_attr( $r ); ?>">
				<label class="smartfilter-label">
					<input type="radio" name="filter_rating" value="<?php echo esc_attr( $r ); ?>" class="smartfilter-input-rating">
					<span class="smartfilter-stars">
						<?php for ( $s = 1; $s <= 5; $s++ ) : ?>
							<svg class="smartfilter-star <?php echo $s <= $r ? 'active' : 'empty'; ?>" width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
								<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
							</svg>
						<?php endfor; ?>
					</span>
					<span class="smartfilter-rating-text">
						<?php
						/* translators: %d: Rating star count */
						printf( esc_html__( '%d★ & above', 's-s-r-filter' ), absint( $r ) );
						?>
					</span>
				</label>
			</div>
			<?php
		}
		echo '</div>';
	}

	/**
	 * Render Stock Status Filter.
	 */
	private static function render_stock_filter( $item ) {
		?>
		<ul class="smartfilter-list smartfilter-stock-list">
			<li class="smartfilter-list-item">
				<label class="smartfilter-label">
					<input type="checkbox" name="stock_status[]" value="instock" class="smartfilter-input-checkbox smartfilter-input-stock">
					<span class="smartfilter-custom-checkbox"></span>
					<span><?php esc_html_e( 'In Stock', 's-s-r-filter' ); ?></span>
				</label>
			</li>
			<li class="smartfilter-list-item">
				<label class="smartfilter-label">
					<input type="checkbox" name="stock_status[]" value="outofstock" class="smartfilter-input-checkbox smartfilter-input-stock">
					<span class="smartfilter-custom-checkbox"></span>
					<span><?php esc_html_e( 'Out of Stock', 's-s-r-filter' ); ?></span>
				</label>
			</li>
		</ul>
		<?php
	}

	/**
	 * Render On Sale Toggle Filter.
	 */
	private static function render_on_sale_filter( $item ) {
		?>
		<div class="smartfilter-toggle-wrap">
			<label class="smartfilter-toggle-label">
				<input type="checkbox" name="on_sale" value="1" class="smartfilter-input-sale">
				<span class="smartfilter-toggle-switch"></span>
				<span><?php esc_html_e( 'On Sale Only', 's-s-r-filter' ); ?></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Render Live Search Filter with Instant Autocomplete Suggestions.
	 */
	private static function render_search_filter( $item ) {
		$placeholder = $item['placeholder'] ?? __( 'Search products...', 's-s-r-filter' );
		?>
		<div class="smartfilter-search-box">
			<div class="smartfilter-search-input-wrap">
				<svg class="smartfilter-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
					<circle cx="11" cy="11" r="8"></circle>
					<line x1="21" y1="21" x2="16.65" y2="16.65"></line>
				</svg>
				<input type="search" class="smartfilter-live-search-input" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off">
				<span class="smartfilter-search-clear" style="display:none;">✕</span>
			</div>
			<div class="smartfilter-autocomplete-dropdown" style="display:none;">
				<div class="smartfilter-autocomplete-results"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Sort Order Dropdown.
	 */
	private static function render_sort_filter( $item ) {
		?>
		<div class="smartfilter-sort-wrap">
			<select class="smartfilter-select smartfilter-sort-select">
				<option value=""><?php esc_html_e( 'Default Sorting', 's-s-r-filter' ); ?></option>
				<option value="popularity"><?php esc_html_e( 'Popularity', 's-s-r-filter' ); ?></option>
				<option value="rating"><?php esc_html_e( 'Average Rating', 's-s-r-filter' ); ?></option>
				<option value="newest"><?php esc_html_e( 'Latest / Newest', 's-s-r-filter' ); ?></option>
				<option value="price-asc"><?php esc_html_e( 'Price: Low to High', 's-s-r-filter' ); ?></option>
				<option value="price-desc"><?php esc_html_e( 'Price: High to Low', 's-s-r-filter' ); ?></option>
			</select>
		</div>
		<?php
	}

}
