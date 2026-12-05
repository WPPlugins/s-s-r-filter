<?php
/**
 * Plugin Name: S.S.R. Filter
 * Plugin URI: https://wordpress.org/plugins/s-s-r-filter/
 * Description: Ultra-fast AJAX product filter for WooCommerce. Filter products by category accordions, dual price slider, live search autocomplete, star ratings, stock status, and off-canvas mobile drawer with instant or apply button modes.
 * Version: 1.0.1
 * Author: S.S.R
 * Text Domain: s-s-r-filter
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 9.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Core Plugin constants
define( 'SSRFILTER_VERSION', '1.0.1' );
define( 'SSRFILTER_PLUGIN_FILE', __FILE__ );
define( 'SSRFILTER_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'SSRFILTER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SSRFILTER_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Backward compatibility constants
if ( ! defined( 'SMARTFILTER_VERSION' ) ) {
	define( 'SMARTFILTER_VERSION', SSRFILTER_VERSION );
}
if ( ! defined( 'SMARTFILTER_PLUGIN_FILE' ) ) {
	define( 'SMARTFILTER_PLUGIN_FILE', SSRFILTER_PLUGIN_FILE );
}
if ( ! defined( 'SMARTFILTER_PLUGIN_PATH' ) ) {
	define( 'SMARTFILTER_PLUGIN_PATH', SSRFILTER_PLUGIN_PATH );
}
if ( ! defined( 'SMARTFILTER_PLUGIN_URL' ) ) {
	define( 'SMARTFILTER_PLUGIN_URL', SSRFILTER_PLUGIN_URL );
}
if ( ! defined( 'SMARTFILTER_PLUGIN_BASENAME' ) ) {
	define( 'SMARTFILTER_PLUGIN_BASENAME', SSRFILTER_PLUGIN_BASENAME );
}

/**
 * Check if S.S.R. Filter Pro features are unlocked.
 *
 * @return bool
 */
function smartfilter_is_pro() {
	return (bool) apply_filters( 'smartfilter_is_pro', false );
}

/**
 * Main SmartFilter Core Class
 */
final class SmartFilter_Pro {

	/**
	 * Single instance of the class.
	 *
	 * @var SmartFilter_Pro
	 */
	private static $instance = null;

	/**
	 * Main instance getter.
	 *
	 * @return SmartFilter_Pro
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Load all core required class files.
	 */
	private function load_dependencies() {
		// Core Loader & Helpers
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-i18n.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-db.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-query.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-indexer.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-ajax.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-rules.php';

		// Admin & Public handlers
		if ( is_admin() ) {
			require_once SMARTFILTER_PLUGIN_PATH . 'admin/class-smartfilter-admin.php';
		}
		require_once SMARTFILTER_PLUGIN_PATH . 'public/class-smartfilter-public.php';

		// Integrations
		require_once SMARTFILTER_PLUGIN_PATH . 'integrations/class-smartfilter-woocommerce.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'integrations/class-smartfilter-elementor.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'integrations/class-smartfilter-gutenberg.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'integrations/class-smartfilter-shortcodes.php';
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		add_action( 'plugins_loaded', array( $this, 'on_plugins_loaded' ), 10 );
		register_activation_hook( __FILE__, array( $this, 'activate' ) );
		register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

		// Declare WooCommerce HPOS & Block template compatibility
		add_action( 'before_woocommerce_init', function() {
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
			}
		} );
	}

	/**
	 * Fired on plugins_loaded.
	 */
	public function on_plugins_loaded() {
		// Initialize internationalization
		SmartFilter_i18n::init();

		// Initialize Database & Tables
		SmartFilter_DB::init();

		// Initialize Core Subsystems
		SmartFilter_Query::init();
		SmartFilter_Indexer::init();
		SmartFilter_AJAX::init();
		SmartFilter_Rules::init();

		if ( is_admin() ) {
			SmartFilter_Admin::init();
		}
		SmartFilter_Public::init();

		// Initialize Core Integrations
		SmartFilter_WooCommerce::init();
		SmartFilter_Elementor::init();
		SmartFilter_Gutenberg::init();
		SmartFilter_Shortcodes::init();

		// Allow S.S.R. Filter add-ons to initialize
		do_action( 'smartfilter_loaded' );
	}

	/**
	 * Plugin activation logic.
	 */
	public function activate() {
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-db.php';
		require_once SMARTFILTER_PLUGIN_PATH . 'includes/class-smartfilter-indexer.php';

		SmartFilter_DB::maybe_upgrade();

		if ( class_exists( 'SmartFilter_Templates' ) ) {
			SmartFilter_Templates::install_default_templates();
		}

		// Set default settings if not exists
		$existing_settings = get_option( 'smartfilter_settings' );
		if ( ! $existing_settings || ! is_array( $existing_settings ) ) {
			update_option( 'smartfilter_settings', array(
				'enable_url_hash'     => 1,
				'seo_friendly_urls'   => 1,
				'scroll_to_top'       => 1,
				'debounce_delay'      => 300,
				'cache_ttl'           => 3600,
				'ajax_pagination'     => 'load_more', // 'load_more', 'infinite_scroll', 'pagination'
				'show_counts'         => 1,
				'hide_empty'          => 1,
				'auto_detect_loops'   => 1,
				'analytics_enabled'   => 1,
				'theme_accent_color'  => '#2563eb',
			) );
		}

		// Flush rewrite rules safely without hard regeneration
		flush_rewrite_rules( false );
	}

	/**
	 * Plugin deactivation logic.
	 */
	public function deactivate() {
		flush_rewrite_rules( false );
	}
}

/**
 * Global helper function to access S.S.R. Filter instance.
 *
 * @return SmartFilter_Pro
 */
function ssrfilter() {
	return SmartFilter_Pro::instance();
}

/**
 * Backward compatibility alias.
 *
 * @return SmartFilter_Pro
 */
function smartfilter() {
	return ssrfilter();
}

// Fire the core plugin
ssrfilter();

