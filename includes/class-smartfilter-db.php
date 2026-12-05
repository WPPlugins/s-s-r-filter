<?php
/**
 * Database management and table creation for SmartFilter Pro.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_DB {

	/**
	 * Database schema version.
	 */
	const DB_VERSION = '1.0.1';

	/**
	 * Table names
	 */
	public static $index_table;
	public static $analytics_table;
	public static $sets_table;

	/**
	 * Initialize table names and run one-time schema/data upgrades when needed.
	 */
	public static function init() {
		global $wpdb;
		self::$index_table     = $wpdb->prefix . 'smartfilter_index';
		self::$analytics_table = $wpdb->prefix . 'smartfilter_analytics';
		self::$sets_table      = $wpdb->prefix . 'smartfilter_sets';

		static $checked_upgrade = false;
		if ( ! $checked_upgrade && ! empty( $wpdb->ready ) && did_action( 'plugins_loaded' ) ) {
			$checked_upgrade = true;
			$installed_ver   = get_option( 'smartfilter_db_version', '' );
			if ( self::DB_VERSION !== $installed_ver ) {
				self::maybe_upgrade();
			}
		}
	}

	/**
	 * Run database schema creation and one-time data repair on version upgrade.
	 */
	public static function maybe_upgrade() {
		global $wpdb;
		if ( empty( $wpdb->ready ) ) {
			return;
		}

		self::create_tables();
		self::repair_corrupted_sets();
		self::ensure_default_filter_set();
		update_option( 'smartfilter_db_version', self::DB_VERSION, true );
	}

	/**
	 * One-time repair for legacy corrupted titles or double-serialized post_types.
	 */
	public static function repair_corrupted_sets() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table existence check during upgrade.
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::$sets_table ) );
		if ( ! $table_exists ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets table upgrade query.
		$corrupted = $wpdb->get_results( "SELECT id, slug, title, post_types FROM {$wpdb->prefix}smartfilter_sets" );
		if ( empty( $corrupted ) ) {
			return;
		}

		foreach ( $corrupted as $c_set ) {
			$update_data = array();
			$update_fmt  = array();

			if ( empty( $c_set->title ) || 'Untitled Filter' === $c_set->title ) {
				$new_title = '';
				if ( ! empty( $c_set->slug ) && 'untitled-filter' !== $c_set->slug && 'filter-set' !== $c_set->slug ) {
					$clean_slug = preg_replace( '/-\d{6,}$/', '', $c_set->slug );
					$new_title  = ucwords( str_replace( array( '-', '_' ), ' ', $clean_slug ) );
				}
				if ( empty( $new_title ) || 'untitled filter' === strtolower( $new_title ) ) {
					$new_title = ( 1 === (int) $c_set->id ) ? 'Filter 1' : 'Filter ' . absint( $c_set->id );
				}
				$update_data['title'] = $new_title;
				$update_fmt[]         = '%s';
			}

			$clean_pt   = self::clean_post_types( $c_set->post_types );
			$encoded_pt = wp_json_encode( $clean_pt );
			if ( $encoded_pt !== $c_set->post_types ) {
				$update_data['post_types'] = $encoded_pt;
				$update_fmt[]              = '%s';
			}

			if ( ! empty( $update_data ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets table upgrade update.
				$wpdb->update(
					self::$sets_table,
					$update_data,
					array( 'id' => absint( $c_set->id ) ),
					$update_fmt,
					array( '%d' )
				);
			}
		}
	}

	/**
	 * Create or upgrade custom database tables.
	 */
	public static function create_tables() {
		global $wpdb;
		self::init();

		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// 1. Facet Index Table (For ultra-fast faceted searches on 100k+ products)
		$sql_index = "CREATE TABLE {$wpdb->prefix}smartfilter_index (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			post_type varchar(50) NOT NULL DEFAULT 'product',
			facet_key varchar(100) NOT NULL,
			facet_value varchar(255) NOT NULL,
			facet_type varchar(50) NOT NULL DEFAULT 'taxonomy',
			numeric_value decimal(12,4) DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY facet_lookup (facet_key, facet_value(100)),
			KEY facet_numeric (facet_key, numeric_value),
			KEY post_type_key (post_type, facet_key)
		) $charset_collate;";
		dbDelta( $sql_index );

		// 2. Analytics Table
		$sql_analytics = "CREATE TABLE {$wpdb->prefix}smartfilter_analytics (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			filter_set_id bigint(20) unsigned DEFAULT 0,
			filter_type varchar(50) NOT NULL,
			filter_key varchar(100) NOT NULL,
			filter_value text DEFAULT NULL,
			search_term varchar(255) DEFAULT '',
			result_count int(11) DEFAULT 0,
			user_id bigint(20) unsigned DEFAULT 0,
			session_id varchar(100) DEFAULT '',
			user_ip_hash varchar(64) DEFAULT '',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY filter_type_key (filter_type, filter_key),
			KEY search_term (search_term(50)),
			KEY created_at (created_at)
		) $charset_collate;";
		dbDelta( $sql_analytics );

		// 3. Filter Sets / Configurations Table
		$sql_sets = "CREATE TABLE {$wpdb->prefix}smartfilter_sets (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL,
			slug varchar(100) NOT NULL,
			post_types text NOT NULL,
			layout varchar(50) NOT NULL DEFAULT 'sidebar',
			config longtext NOT NULL,
			rules longtext DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $charset_collate;";
		dbDelta( $sql_sets );
	}

	/**
	 * Safely unpack post types from string, serialized string (even double-serialized), JSON, or array.
	 *
	 * @param mixed $raw
	 * @return array
	 */
	public static function clean_post_types( $raw ) {
		$depth = 0;
		while ( is_string( $raw ) && is_serialized( $raw ) && $depth < 5 ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Legacy migration with allowed_classes => false to prevent object injection.
			$raw = unserialize( $raw, array( 'allowed_classes' => false ) );
			++$depth;
		}
		if ( is_string( $raw ) ) {
			$trimmed = trim( $raw );
			if ( 0 === strpos( $trimmed, '[' ) || 0 === strpos( $trimmed, '{' ) ) {
				$decoded = json_decode( $trimmed, true );
				if ( is_array( $decoded ) ) {
					$raw = $decoded;
				}
			}
		}
		if ( is_array( $raw ) ) {
			$clean = array_values( array_unique( array_filter( array_map( 'sanitize_key', $raw ) ) ) );
			return ! empty( $clean ) ? $clean : array( 'product' );
		}
		if ( is_string( $raw ) && '' !== $raw ) {
			$key = sanitize_key( $raw );
			return '' !== $key ? array( $key ) : array( 'product' );
		}
		return array( 'product' );
	}

	/**
	 * Sanitize a CSS selector string (e.g. target_loop).
	 *
	 * @param mixed $selector Raw selector input.
	 * @return string
	 */
	public static function sanitize_css_selector( $selector ) {
		if ( ! is_scalar( $selector ) ) {
			return '';
		}
		$clean = sanitize_text_field( (string) $selector );
		$clean = preg_replace( '/[^a-zA-Z0-9_\-\.\#\[\]\=\s\>\+\~\,\:\(\)\"\']/', '', $clean );
		$clean = trim( (string) $clean );
		if ( strlen( $clean ) > 180 ) {
			$clean = substr( $clean, 0, 180 );
		}
		return $clean;
	}

	/**
	 * Sanitize a CSS container width value.
	 *
	 * @param mixed  $raw_width Raw width input.
	 * @param string $fallback  Fallback value.
	 * @return string
	 */
	public static function sanitize_container_width( $raw_width, $fallback = '280px' ) {
		if ( ! is_scalar( $raw_width ) ) {
			return $fallback;
		}
		$raw = trim( sanitize_text_field( (string) $raw_width ) );
		if ( '' === $raw ) {
			return $fallback;
		}
		if ( is_numeric( $raw ) ) {
			$num = max( 0, min( 5000, floatval( $raw ) ) );
			return $num . 'px';
		}
		if ( preg_match( '/^(\d+(?:\.\d+)?)(px|%|rem|em|vw)$/', $raw, $m ) ) {
			return $m[1] . $m[2];
		}
		return $fallback;
	}

	/**
	 * Deeply sanitize filter configuration array against allowed schema.
	 *
	 * @param mixed $raw_config Raw configuration data.
	 * @return array
	 */
	public static function sanitize_filter_config( $raw_config ) {
		if ( ! is_array( $raw_config ) ) {
			return array();
		}

		$allowed_positions = array( 'left', 'right' );
		$raw_pos           = isset( $raw_config['sidebar_position'] ) && is_scalar( $raw_config['sidebar_position'] ) ? sanitize_key( (string) $raw_config['sidebar_position'] ) : 'left';
		$sidebar_position  = in_array( $raw_pos, $allowed_positions, true ) ? $raw_pos : 'left';

		$allowed_modes = array( 'auto', 'button' );
		$raw_mode      = isset( $raw_config['filter_mode'] ) && is_scalar( $raw_config['filter_mode'] ) ? sanitize_key( (string) $raw_config['filter_mode'] ) : 'auto';
		$filter_mode   = in_array( $raw_mode, $allowed_modes, true ) ? $raw_mode : 'auto';

		$target_loop       = self::sanitize_css_selector( $raw_config['target_loop'] ?? '' );
		$container_width   = self::sanitize_container_width( $raw_config['container_width'] ?? '280px', '280px' );
		$apply_button_text = isset( $raw_config['apply_button_text'] ) && is_scalar( $raw_config['apply_button_text'] )
			? sanitize_text_field( (string) $raw_config['apply_button_text'] )
			: __( 'Apply Filters', 's-s-r-filter' );
		if ( '' === $apply_button_text ) {
			$apply_button_text = __( 'Apply Filters', 's-s-r-filter' );
		}

		$allowed_types = array(
			'taxonomy',
			'category',
			'checkbox',
			'dropdown',
			'radio',
			'price_slider',
			'search',
			'rating',
			'sort',
			'stock_status',
			'on_sale',
			'color_swatch',
			'size_swatch',
			'meta_field',
		);
		$allowed_display_modes = array( 'checkbox', 'accordion', 'dropdown', 'radio', 'range' );
		$known_wc_taxonomies   = array( 'product_cat', 'product_tag', 'product_brand', 'pa_color', 'pa_size' );

		$sanitized_items = array();
		if ( isset( $raw_config['items'] ) && is_array( $raw_config['items'] ) ) {
			$items_slice = array_slice( $raw_config['items'], 0, 50 );
			foreach ( $items_slice as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$raw_type = isset( $item['type'] ) && is_scalar( $item['type'] ) ? sanitize_key( (string) $item['type'] ) : 'taxonomy';
				if ( ! in_array( $raw_type, $allowed_types, true ) ) {
					continue;
				}

				$title    = isset( $item['title'] ) && is_scalar( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '';
				$taxonomy = isset( $item['taxonomy'] ) && is_scalar( $item['taxonomy'] ) ? sanitize_key( (string) $item['taxonomy'] ) : 'product_cat';
				if ( '' === $taxonomy || ( ! taxonomy_exists( $taxonomy ) && ! in_array( $taxonomy, $known_wc_taxonomies, true ) && 0 !== strpos( $taxonomy, 'pa_' ) ) ) {
					$taxonomy = taxonomy_exists( 'product_cat' ) ? 'product_cat' : 'category';
				}

				$meta_key = isset( $item['meta_key'] ) && is_scalar( $item['meta_key'] ) ? sanitize_key( (string) $item['meta_key'] ) : '';
				// Disallow leading underscore internal WP/WC meta keys in filter builder config.
				if ( 0 === strpos( $meta_key, '_' ) ) {
					$meta_key = '';
				}

				$raw_disp     = isset( $item['display_mode'] ) && is_scalar( $item['display_mode'] ) ? sanitize_key( (string) $item['display_mode'] ) : 'checkbox';
				$display_mode = in_array( $raw_disp, $allowed_display_modes, true ) ? $raw_disp : 'checkbox';
				$collapsed    = ! empty( $item['collapsed'] ) && filter_var( $item['collapsed'], FILTER_VALIDATE_BOOLEAN );
				$searchable   = ! empty( $item['searchable'] ) && filter_var( $item['searchable'], FILTER_VALIDATE_BOOLEAN );
				$placeholder  = isset( $item['placeholder'] ) && is_scalar( $item['placeholder'] ) ? sanitize_text_field( (string) $item['placeholder'] ) : '';

				$sanitized_items[] = array(
					'type'         => $raw_type,
					'title'        => substr( $title, 0, 120 ),
					'taxonomy'     => $taxonomy,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => $meta_key,
					'display_mode' => $display_mode,
					'collapsed'    => $collapsed,
					'searchable'   => $searchable,
					'placeholder'  => substr( $placeholder, 0, 120 ),
				);
			}
		}

		return array(
			'target_loop'       => $target_loop,
			'sidebar_position'  => $sidebar_position,
			'container_width'   => $container_width,
			'filter_mode'       => $filter_mode,
			'apply_button_text' => substr( $apply_button_text, 0, 60 ),
			'items'             => $sanitized_items,
		);
	}

	/**
	 * Deeply sanitize filter display rules array against allowed schema.
	 *
	 * @param mixed $raw_rules Raw rules data.
	 * @return array
	 */
	public static function sanitize_filter_rules( $raw_rules ) {
		if ( ! is_array( $raw_rules ) ) {
			return array();
		}

		$allowed_locations = array( 'all', 'shop', 'product_cat', 'specific_pages', 'cpt_archive', 'shortcode_only', 'none' );
		$raw_loc           = isset( $raw_rules['location'] ) && is_scalar( $raw_rules['location'] ) ? sanitize_key( (string) $raw_rules['location'] ) : 'all';
		$location          = in_array( $raw_loc, $allowed_locations, true ) ? $raw_loc : 'all';

		$allowed_devices = array( 'all', 'desktop', 'mobile' );
		$raw_dev         = isset( $raw_rules['devices'] ) && is_scalar( $raw_rules['devices'] ) ? sanitize_key( (string) $raw_rules['devices'] ) : 'all';
		$devices         = in_array( $raw_dev, $allowed_devices, true ) ? $raw_dev : 'all';

		$allowed_statuses = array( 'all', 'logged_in', 'guests' );
		$raw_status       = isset( $raw_rules['user_status'] ) && is_scalar( $raw_rules['user_status'] ) ? sanitize_key( (string) $raw_rules['user_status'] ) : 'all';
		$user_status      = in_array( $raw_status, $allowed_statuses, true ) ? $raw_status : 'all';

		$categories = array();
		if ( ! empty( $raw_rules['categories'] ) ) {
			$raw_cats = is_array( $raw_rules['categories'] )
				? $raw_rules['categories']
				: ( is_scalar( $raw_rules['categories'] ) ? explode( ',', (string) $raw_rules['categories'] ) : array() );
			foreach ( array_slice( $raw_cats, 0, 200 ) as $c ) {
				if ( is_scalar( $c ) ) {
					if ( is_numeric( $c ) && absint( $c ) > 0 ) {
						$categories[] = (string) absint( $c );
					} else {
						$slug = sanitize_title( (string) $c );
						if ( '' !== $slug ) {
							$categories[] = $slug;
						}
					}
				}
			}
			$categories = array_values( array_unique( $categories ) );
		}

		$pages = array();
		if ( ! empty( $raw_rules['pages'] ) ) {
			$raw_pages = is_array( $raw_rules['pages'] )
				? $raw_rules['pages']
				: ( is_scalar( $raw_rules['pages'] ) ? explode( ',', (string) $raw_rules['pages'] ) : array() );
			$pages     = array_values( array_unique( array_filter( array_map( 'absint', array_slice( $raw_pages, 0, 200 ) ) ) ) );
		}

		$roles = array();
		if ( ! empty( $raw_rules['roles'] ) ) {
			$raw_roles = is_array( $raw_rules['roles'] )
				? $raw_rules['roles']
				: ( is_scalar( $raw_rules['roles'] ) ? explode( ',', (string) $raw_rules['roles'] ) : array() );
			$roles     = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_slice( $raw_roles, 0, 50 ) ) ) ) );
		}

		$post_types = array();
		if ( ! empty( $raw_rules['post_types'] ) ) {
			$raw_pts = is_array( $raw_rules['post_types'] )
				? $raw_rules['post_types']
				: ( is_scalar( $raw_rules['post_types'] ) ? explode( ',', (string) $raw_rules['post_types'] ) : array() );
			foreach ( array_slice( $raw_pts, 0, 50 ) as $pt ) {
				if ( is_scalar( $pt ) ) {
					$pt_key = sanitize_key( (string) $pt );
					if ( '' !== $pt_key && post_type_exists( $pt_key ) ) {
						$post_types[] = $pt_key;
					}
				}
			}
			$post_types = array_values( array_unique( $post_types ) );
		}

		$target_loop = self::sanitize_css_selector( $raw_rules['target_loop'] ?? '' );

		$result = array(
			'location'    => $location,
			'categories'  => $categories,
			'pages'       => $pages,
			'devices'     => $devices,
			'user_status' => $user_status,
			'roles'       => $roles,
			'target_loop' => $target_loop,
		);
		if ( ! empty( $post_types ) ) {
			$result['post_types'] = $post_types;
		}
		return $result;
	}

	/**
	 * Clean filter set properties before returning.
	 *
	 * @param object|null $set
	 * @return object|null
	 */
	public static function prepare_set( $set ) {
		if ( ! $set ) {
			return null;
		}
		$set->post_types = self::clean_post_types( $set->post_types ?? '' );
		return $set;
	}

	/**
	 * Get a filter set by ID or Slug.
	 *
	 * @param int|string $id_or_slug
	 * @return object|null
	 */
	public static function get_filter_set( $id_or_slug ) {
		global $wpdb;
		self::init();

		if ( is_numeric( $id_or_slug ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets query by ID.
			$row = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}smartfilter_sets WHERE id = %d LIMIT 1",
				absint( $id_or_slug )
			) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets query by slug.
			$row = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}smartfilter_sets WHERE slug = %s LIMIT 1",
				sanitize_title( $id_or_slug )
			) );
		}

		return self::prepare_set( $row );
	}

	/**
	 * Get all filter sets.
	 *
	 * @param string $status
	 * @return array
	 */
	public static function get_filter_sets( $status = 'all' ) {
		global $wpdb;
		self::init();

		if ( 'all' === $status ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets query all.
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}smartfilter_sets ORDER BY id DESC" );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets query by status.
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}smartfilter_sets WHERE status = %s ORDER BY id DESC",
				$status
			) );
		}

		if ( ! empty( $rows ) ) {
			foreach ( $rows as &$r ) {
				$r = self::prepare_set( $r );
			}
			unset( $r );
		}

		return $rows;
	}

	/**
	 * Save or update a filter set.
	 *
	 * @param array|int $data_or_id ID of filter set or array of data
	 * @param array|null $data Array of data if first parameter is ID
	 * @return int|false ID of inserted or updated row
	 */
	public static function save_filter_set( $data_or_id, $data = null ) {
		global $wpdb;
		self::init();

		if ( ( is_numeric( $data_or_id ) && $data_or_id > 0 ) || ( is_array( $data ) && null !== $data ) ) {
			$id  = absint( $data_or_id );
			$row = is_array( $data ) ? $data : array();
		} elseif ( is_array( $data_or_id ) ) {
			$row = $data_or_id;
			$id  = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
		} else {
			return false;
		}

		$existing = ( $id > 0 ) ? self::get_filter_set( $id ) : null;

		// 1. Determine Title: Never overwrite with 'Untitled Filter'. Always preserve existing title if updating without a valid title.
		$input_title = isset( $row['title'] ) ? trim( sanitize_text_field( (string) $row['title'] ) ) : '';
		if ( '' !== $input_title && 'Untitled Filter' !== $input_title ) {
			$title = $input_title;
		} elseif ( $existing && ! empty( $existing->title ) && 'Untitled Filter' !== $existing->title ) {
			$title = $existing->title;
		} elseif ( $existing && ! empty( $existing->slug ) && 'untitled-filter' !== $existing->slug ) {
			$title = ucwords( str_replace( array( '-', '_' ), ' ', $existing->slug ) );
		} elseif ( '' !== $input_title ) {
			$title = $input_title;
		} else {
			/* translators: %d: Filter set ID */
			$title = ( $id > 0 ) ? sprintf( __( 'Filter Set #%d', 's-s-r-filter' ), $id ) : __( 'Filter 1', 's-s-r-filter' );
		}

		// 2. Post Types: preserve existing if updating, store cleanly JSON-encoded array
		if ( isset( $row['post_types'] ) ) {
			$post_types_arr = self::clean_post_types( $row['post_types'] );
		} elseif ( $existing && isset( $existing->post_types ) ) {
			$post_types_arr = self::clean_post_types( $existing->post_types );
		} else {
			$post_types_arr = array( 'product' );
		}
		$post_types = wp_json_encode( $post_types_arr );

		// 3. Layout: validate against allowlist or preserve existing
		$allowed_layouts = array( 'sidebar', 'horizontal', 'off_canvas', 'accordion', 'amazon', 'flipkart' );
		if ( isset( $row['layout'] ) && is_scalar( $row['layout'] ) && '' !== trim( (string) $row['layout'] ) ) {
			$req_layout = sanitize_key( (string) $row['layout'] );
			$layout     = in_array( $req_layout, $allowed_layouts, true ) ? $req_layout : 'sidebar';
		} elseif ( $existing && ! empty( $existing->layout ) ) {
			$layout = $existing->layout;
		} else {
			$layout = 'sidebar';
		}

		// 4. Config: always sanitize against schema or preserve existing
		if ( isset( $row['config'] ) ) {
			$raw_c  = is_array( $row['config'] ) ? $row['config'] : json_decode( (string) $row['config'], true );
			$config = is_array( $raw_c ) ? wp_json_encode( self::sanitize_filter_config( $raw_c ) ) : '{}';
		} elseif ( $existing && isset( $existing->config ) ) {
			$config = is_array( $existing->config ) ? wp_json_encode( self::sanitize_filter_config( $existing->config ) ) : (string) $existing->config;
		} else {
			$config = '{}';
		}

		// 5. Rules: always sanitize against schema or preserve existing
		if ( isset( $row['rules'] ) ) {
			$raw_r = is_array( $row['rules'] ) ? $row['rules'] : json_decode( (string) $row['rules'], true );
			$rules = is_array( $raw_r ) ? wp_json_encode( self::sanitize_filter_rules( $raw_r ) ) : '{}';
		} elseif ( $existing && isset( $existing->rules ) ) {
			$rules = is_array( $existing->rules ) ? wp_json_encode( self::sanitize_filter_rules( $existing->rules ) ) : (string) $existing->rules;
		} else {
			$rules = '{}';
		}

		// 6. Status: validate against allowlist or preserve existing
		if ( isset( $row['status'] ) && is_scalar( $row['status'] ) && '' !== trim( (string) $row['status'] ) ) {
			$req_status = sanitize_key( (string) $row['status'] );
			$status     = in_array( $req_status, array( 'active', 'inactive' ), true ) ? $req_status : 'active';
		} elseif ( $existing && ! empty( $existing->status ) ) {
			$status = $existing->status;
		} else {
			$status = 'active';
		}

		// Determine slug
		if ( ! empty( $row['slug'] ) ) {
			$slug = sanitize_title( $row['slug'] );
		} elseif ( $existing && ! empty( $existing->slug ) ) {
			$slug = $existing->slug;
		} else {
			$slug = sanitize_title( $title );
		}

		if ( empty( $slug ) || 'untitled-filter' === $slug ) {
			$slug = ( $id > 0 ) ? 'filter-set-' . $id : 'filter-1';
		}

		if ( $id > 0 ) {
			// Ensure slug does not collide with a different filter set
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Slug collision check on custom table.
			$conflict = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}smartfilter_sets WHERE slug = %s AND id != %d",
				$slug,
				$id
			) );
			if ( $conflict ) {
				$slug = $slug . '-' . $id;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets update.
			$updated = $wpdb->update(
				self::$sets_table,
				array(
					'title'      => $title,
					'slug'       => $slug,
					'post_types' => $post_types,
					'layout'     => $layout,
					'config'     => $config,
					'rules'      => $rules,
					'status'     => $status,
				),
				array( 'id' => $id ),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return ( false !== $updated ) ? $id : false;
		}

		// New insert: ensure unique slug
		$original_slug = $slug;
		$suffix = 1;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Unique slug check on custom table.
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}smartfilter_sets WHERE slug = %s", $slug ) ) ) {
			$suffix++;
			$slug = $original_slug . '-' . $suffix;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets insert.
		$inserted = $wpdb->insert(
			self::$sets_table,
			array(
				'title'      => $title,
				'slug'       => $slug,
				'post_types' => $post_types,
				'layout'     => $layout,
				'config'     => $config,
				'rules'      => $rules,
				'status'     => $status,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $inserted ? $wpdb->insert_id : false;
	}

	/**
	 * Delete a filter set.
	 *
	 * @param int $id
	 * @return bool
	 */
	public static function delete_filter_set( $id ) {
		global $wpdb;
		self::init();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets delete.
		return (bool) $wpdb->delete( self::$sets_table, array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Ensure that at least one default active filter set exists.
	 */
	public static function ensure_default_filter_set() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check.
		$table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", self::$sets_table ) );
		if ( ! $table_exists ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom filter sets count.
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}smartfilter_sets" );
		if ( $count > 0 ) {
			return;
		}

		// Insert clean default Filter 1
		$default_config = array(
			'target_loop'         => '',
			'sidebar_position'    => 'left',
			'container_width'     => '280px',
			'filter_mode'         => 'auto',
			'apply_button_text'   => 'Apply Filters',
			'items'               => array(
				array(
					'type'         => 'search',
					'title'        => 'Live Search',
					'display_mode' => 'checkbox',
					'collapsed'    => false,
					'searchable'   => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
				array(
					'type'         => 'taxonomy',
					'title'        => 'Product Categories',
					'taxonomy'     => 'product_cat',
					'display_mode' => 'accordion',
					'collapsed'    => false,
					'searchable'   => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
				array(
					'type'         => 'taxonomy',
					'title'        => 'Brands',
					'taxonomy'     => 'product_brand',
					'display_mode' => 'checkbox',
					'collapsed'    => false,
					'searchable'   => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
				array(
					'type'         => 'price_slider',
					'title'        => 'Price Range',
					'display_mode' => 'checkbox',
					'collapsed'    => false,
					'searchable'   => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
				array(
					'type'         => 'rating',
					'title'        => 'Customer Reviews',
					'display_mode' => 'checkbox',
					'collapsed'    => false,
					'searchable'   => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
				array(
					'type'         => 'stock_status',
					'title'        => 'Availability',
					'display_mode' => 'checkbox',
					'collapsed'    => false,
					'searchable'   => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
				array(
					'type'         => 'on_sale',
					'title'        => 'Special Offers',
					'display_mode' => 'checkbox',
					'collapsed'    => false,
					'searchable'   => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
				array(
					'type'         => 'sort',
					'title'        => 'Sort Products',
					'display_mode' => 'checkbox',
					'collapsed'    => false,
					'searchable'   => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter item configuration key, not a WP_Query meta key.
					'meta_key'     => '',
				),
			),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Default filter set creation.
		$wpdb->insert(
			self::$sets_table,
			array(
				'title'      => 'Filter 1',
				'slug'       => 'filter-1',
				'post_types' => wp_json_encode( array( 'product' ) ),
				'layout'     => 'sidebar',
				'config'     => wp_json_encode( $default_config ),
				'rules'      => wp_json_encode( array( 'location' => 'all', 'devices' => 'all', 'target_loop' => '' ) ),
				'status'     => 'active',
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}
}
