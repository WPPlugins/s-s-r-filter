<?php
/**
 * Gutenberg Block Integration Adapter for SmartFilter Pro.
 * Provides native block registration for the WordPress Full Site Editing & Block Editor.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_Gutenberg {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
	}

	/**
	 * Register Gutenberg Server-Side Rendered Block.
	 */
	public static function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type( 'smartfilter/filter-panel', array(
			'api_version'     => 2,
			'title'           => __( 'SmartFilter Panel', 's-s-r-filter' ),
			'category'        => 'widgets',
			'icon'            => 'filter',
			'description'     => __( 'AJAX product and post filter connected to Query Loop or WooCommerce.', 's-s-r-filter' ),
			'attributes'      => array(
				'filterSetId' => array(
					'type'    => 'number',
					'default' => 0,
				),
				'targetLoop'  => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'render_callback' => array( __CLASS__, 'render_block' ),
		) );
	}

	/**
	 * Server-side render callback for block.
	 */
	public static function render_block( $attributes, $content ) {
		$set_id = ! empty( $attributes['filterSetId'] ) ? absint( $attributes['filterSetId'] ) : 0;
		if ( ! $set_id ) {
			// Fallback to first active set
			$sets = SmartFilter_DB::get_filter_sets( 'active' );
			if ( ! empty( $sets ) ) {
				$set_id = $sets[0]->id;
			}
		}

		if ( ! $set_id ) {
			return '<div class="smartfilter-block-placeholder">' . esc_html__( 'Please select a SmartFilter set.', 's-s-r-filter' ) . '</div>';
		}

		$overrides = array();
		if ( ! empty( $attributes['targetLoop'] ) ) {
			$overrides['target_loop'] = SmartFilter_DB::sanitize_css_selector( $attributes['targetLoop'] );
		}

		SmartFilter_Public::enqueue_assets_now();
		return SmartFilter_Public::render_filter_set( $set_id, $overrides );
	}
}
