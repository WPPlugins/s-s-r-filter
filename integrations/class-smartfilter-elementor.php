<?php
/**
 * Elementor Integration Adapter for SmartFilter Pro.
 * Registers custom widgets for Elementor page builder and loop grids.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_Elementor {

	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'add_category' ) );
	}

	/**
	 * Register SmartFilter Widget Category.
	 */
	public static function add_category( $elements_manager ) {
		$elements_manager->add_category(
			'ssrfilter',
			array(
				'title' => __( 'S.S.R. Filter', 's-s-r-filter' ),
				'icon'  => 'fa fa-filter',
			)
		);
	}

	/**
	 * Register Elementor Widgets.
	 */
	public static function register_widgets( $widgets_manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}

		if ( class_exists( 'SmartFilter_Elementor_Filter_Widget' ) ) {
			$widgets_manager->register( new SmartFilter_Elementor_Filter_Widget() );
		}
	}
}

/**
 * Main Elementor Filter Widget Class.
 */
if ( class_exists( '\Elementor\Widget_Base' ) ) {
	class SmartFilter_Elementor_Filter_Widget extends \Elementor\Widget_Base {

		public function get_name() {
			return 'smartfilter_panel';
		}

		public function get_title() {
			return __( 'SmartFilter Panel', 's-s-r-filter' );
		}

		public function get_icon() {
			return 'eicon-filter';
		}

		public function get_categories() {
			return array( 'ssrfilter' );
		}

		protected function register_controls() {
			$this->start_controls_section(
				'section_content',
				array(
					'label' => __( 'Filter Configuration', 's-s-r-filter' ),
				)
			);

			$sets = SmartFilter_DB::get_filter_sets();
			$options = array();
			if ( ! empty( $sets ) ) {
				foreach ( $sets as $s ) {
					$options[ $s->id ] = $s->title;
				}
			}

			$this->add_control(
				'filter_set_id',
				array(
					'label'   => __( 'Select Filter Set', 's-s-r-filter' ),
					'type'    => \Elementor\Controls_Manager::SELECT,
					'options' => $options,
					'default' => ! empty( $options ) ? (string) array_key_first( $options ) : '',
				)
			);

			$this->add_control(
				'target_loop',
				array(
					'label'       => __( 'Target Loop Grid (CSS Selector )', 's-s-r-filter' ),
					'type'        => \Elementor\Controls_Manager::TEXT,
					'placeholder' => '.elementor-loop-container / .products',
					'description' => __( 'Leave blank to auto-detect loop grid on the page.', 's-s-r-filter' ),
				)
			);

			$this->end_controls_section();
		}

		protected function render() {
			$settings = $this->get_settings_for_display();
			$set_id = ! empty( $settings['filter_set_id'] ) ? absint( $settings['filter_set_id'] ) : 0;
			if ( ! $set_id ) {
				echo '<div style="padding: 10px; background:#f8fafc; border:1px dashed #cbd5e1;">' . esc_html__( 'Please select a filter set in Elementor widget options.', 's-s-r-filter' ) . '</div>';
				return;
			}

			$overrides = array();
			if ( ! empty( $settings['target_loop'] ) ) {
				$overrides['target_loop'] = SmartFilter_DB::sanitize_css_selector( $settings['target_loop'] );
			}

			SmartFilter_Public::enqueue_assets_now();
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is sanitized filter HTML.
			echo SmartFilter_Public::render_filter_set( $set_id, $overrides );
		}
	}
}
