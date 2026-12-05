<?php
/**
 * WooCommerce Integration Adapter for SmartFilter Pro.
 * Seamless compatibility with WC Shop, Product Archives, Attributes, HPOS, and Price filtering.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_WooCommerce {

	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Sync with WooCommerce catalog orderby
		add_filter( 'woocommerce_catalog_orderby', array( __CLASS__, 'add_custom_catalog_orderby' ) );

		// Modify WC product query if filter params are present
		add_action( 'woocommerce_product_query', array( __CLASS__, 'modify_product_query' ) );
	}

	/**
	 * Add custom sorting options to catalog orderby if needed.
	 */
	public static function add_custom_catalog_orderby( $orderby ) {
		$orderby['newest'] = __( 'Newest Arrivals', 's-s-r-filter' );
		return $orderby;
	}

	/**
	 * Modify WooCommerce product query on shop / archive pages.
	 */
	public static function modify_product_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( $query->get( '_smartfilter_applied' ) ) {
			return;
		}

		// When smartfilter query params are present in URL.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL query parameters on public frontend WooCommerce shop archives.
		$raw_get = isset( $_GET ) && is_array( $_GET ) ? map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ) : array();
		if ( ! SmartFilter_Query::has_filter_get_params( $raw_get ) ) {
			return;
		}

		$params     = SmartFilter_Query::parse_get_params( $raw_get );
		$built      = SmartFilter_Query::build_query_args( $params, $query->query_vars );
		$apply_keys = array( 'tax_query', 'meta_query', 'post__in', 's', 'orderby', 'order', 'meta_key', 'paged' );
		foreach ( $apply_keys as $k ) {
			if ( isset( $built[ $k ] ) ) {
				$query->set( $k, $built[ $k ] );
			}
		}
		$query->set( '_smartfilter_applied', true );
	}
}
