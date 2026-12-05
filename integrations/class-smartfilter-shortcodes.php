<?php
/**
 * Shortcode Registry for S.S.R. Filter.
 * Provides [ssrfilter], [ssrfilter_chips], [ssrfilter_count], [ssrfilter_sort], [ssrfilter_search], [ssrfilter_mobile_button]
 * (and [smartfilter] aliases for backward compatibility)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_Shortcodes {

	public static function init() {
		// S.S.R. Filter Primary Shortcodes
		add_shortcode( 'ssrfilter', array( __CLASS__, 'render_main_shortcode' ) );
		add_shortcode( 'ssrfilter_chips', array( __CLASS__, 'render_chips_shortcode' ) );
		add_shortcode( 'ssrfilter_count', array( __CLASS__, 'render_count_shortcode' ) );
		add_shortcode( 'ssrfilter_sort', array( __CLASS__, 'render_sort_shortcode' ) );
		add_shortcode( 'ssrfilter_search', array( __CLASS__, 'render_search_shortcode' ) );
		add_shortcode( 'ssrfilter_mobile_button', array( __CLASS__, 'render_mobile_button_shortcode' ) );

		// Legacy aliases for backward compatibility
		add_shortcode( 'smartfilter', array( __CLASS__, 'render_main_shortcode' ) );
		add_shortcode( 'smartfilter_chips', array( __CLASS__, 'render_chips_shortcode' ) );
		add_shortcode( 'smartfilter_count', array( __CLASS__, 'render_count_shortcode' ) );
		add_shortcode( 'smartfilter_sort', array( __CLASS__, 'render_sort_shortcode' ) );
		add_shortcode( 'smartfilter_search', array( __CLASS__, 'render_search_shortcode' ) );
		add_shortcode( 'smartfilter_mobile_button', array( __CLASS__, 'render_mobile_button_shortcode' ) );
	}

	/**
	 * Main [smartfilter id="X" layout="sidebar" target_loop=".products"] shortcode.
	 */
	public static function render_main_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'id'          => 0,
			'slug'        => '',
			'layout'      => '',
			'target_loop' => '',
		), $atts, 'ssrfilter' );

		$id_or_slug = ! empty( $atts['id'] ) ? absint( $atts['id'] ) : sanitize_title( $atts['slug'] );
		if ( ! $id_or_slug ) {
			// Fallback to first active set
			$sets = SmartFilter_DB::get_filter_sets( 'active' );
			if ( ! empty( $sets ) ) {
				$id_or_slug = $sets[0]->id;
			}
		}

		if ( ! $id_or_slug ) {
			return '<p class="smartfilter-notice">' . esc_html__( 'Please specify a valid SmartFilter ID or Slug.', 's-s-r-filter' ) . '</p>';
		}

		$overrides = array();
		if ( ! empty( $atts['layout'] ) ) {
			$allowed_layouts = array( 'sidebar', 'horizontal', 'off_canvas', 'accordion', 'amazon', 'flipkart' );
			$raw_layout      = sanitize_key( $atts['layout'] );
			if ( in_array( $raw_layout, $allowed_layouts, true ) ) {
				$overrides['layout'] = $raw_layout;
			}
		}
		if ( ! empty( $atts['target_loop'] ) ) {
			$overrides['target_loop'] = sanitize_text_field( $atts['target_loop'] );
		}

		return SmartFilter_Public::render_filter_set( $id_or_slug, $overrides );
	}

	/**
	 * [smartfilter_chips]
	 */
	public static function render_chips_shortcode() {
		SmartFilter_Public::enqueue_assets_now();
		return '<div class="smartfilter-active-chips-wrap smartfilter-standalone-chips"><div class="smartfilter-chips-list"></div></div>';
	}

	/**
	 * [smartfilter_count]
	 */
	public static function render_count_shortcode() {
		SmartFilter_Public::enqueue_assets_now();
		return '<span class="smartfilter-result-count">' . esc_html__( 'Showing products...', 's-s-r-filter' ) . '</span>';
	}

	/**
	 * [smartfilter_sort]
	 */
	public static function render_sort_shortcode() {
		SmartFilter_Public::enqueue_assets_now();
		ob_start();
		?>
		<div class="smartfilter-sort-standalone">
			<select class="smartfilter-select smartfilter-sort-select">
				<option value=""><?php esc_html_e( 'Default Sorting', 's-s-r-filter' ); ?></option>
				<option value="popularity"><?php esc_html_e( 'Popularity', 's-s-r-filter' ); ?></option>
				<option value="rating"><?php esc_html_e( 'Average Rating', 's-s-r-filter' ); ?></option>
				<option value="newest"><?php esc_html_e( 'Newest Arrivals', 's-s-r-filter' ); ?></option>
				<option value="price-asc"><?php esc_html_e( 'Price: Low to High', 's-s-r-filter' ); ?></option>
				<option value="price-desc"><?php esc_html_e( 'Price: High to Low', 's-s-r-filter' ); ?></option>
			</select>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * [smartfilter_search]
	 */
	public static function render_search_shortcode() {
		SmartFilter_Public::enqueue_assets_now();
		ob_start();
		?>
		<div class="smartfilter-search-box smartfilter-search-standalone">
			<div class="smartfilter-search-input-wrap">
				<input type="search" class="smartfilter-live-search-input" placeholder="<?php esc_attr_e( 'Search products...', 's-s-r-filter' ); ?>">
				<span class="smartfilter-search-clear" style="display:none;">✕</span>
			</div>
			<div class="smartfilter-autocomplete-dropdown" style="display:none;">
				<div class="smartfilter-autocomplete-results"></div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * [smartfilter_mobile_button]
	 */
	public static function render_mobile_button_shortcode() {
		SmartFilter_Public::enqueue_assets_now();
		return '<button type="button" class="smartfilter-btn smartfilter-mobile-toggle-btn smartfilter-floating-trigger"><span>' . esc_html__( 'Filter Products', 's-s-r-filter' ) . '</span></button>';
	}
}
