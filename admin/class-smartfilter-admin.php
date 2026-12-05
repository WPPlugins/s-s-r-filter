<?php
/**
 * Admin Panel Manager for S.S.R. Filter (Core).
 * Handles menu registration, view dispatching, and admin AJAX handlers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartFilter_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ), 50 );
		add_action( 'admin_init', array( __CLASS__, 'handle_coming_soon_redirect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_contextual_notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		// Admin AJAX Endpoints
		add_action( 'wp_ajax_smartfilter_save_set', array( __CLASS__, 'handle_save_set' ) );
		add_action( 'wp_ajax_smartfilter_delete_set', array( __CLASS__, 'handle_delete_set' ) );
		add_action( 'wp_ajax_smartfilter_toggle_set_status', array( __CLASS__, 'handle_toggle_set_status' ) );
		add_action( 'wp_ajax_smartfilter_save_settings', array( __CLASS__, 'handle_save_settings' ) );

		// Ensure external plugin row links open safely in a new tab
		add_filter( 'plugin_row_meta', array( __CLASS__, 'filter_plugin_row_meta' ), 10, 4 );
	}

	/**
	 * Check whether the current admin request is one of this plugin's own screens.
	 *
	 * @param string $hook Optional admin hook suffix.
	 * @return bool
	 */
	private static function is_plugin_screen( $hook = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter for admin screen detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return (
			false !== strpos( (string) $hook, 'smartfilter' ) ||
			false !== strpos( (string) $hook, 'ssrfilter' ) ||
			false !== strpos( (string) $hook, 's-s-r-filter' ) ||
			false !== strpos( $page, 'smartfilter' ) ||
			false !== strpos( $page, 'ssrfilter' ) ||
			false !== strpos( $page, 's-s-r-filter' )
		);
	}

	/**
	 * Redirect Pro placeholder submenu visits before headers are sent.
	 */
	public static function handle_coming_soon_redirect() {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation parameter.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$coming_soon_pages = array(
			'smartfilter-templates' => __( 'Templates & Presets', 's-s-r-filter' ),
			'smartfilter-analytics' => __( 'Analytics', 's-s-r-filter' ),
			'smartfilter-license'   => __( 'License & Pricing', 's-s-r-filter' ),
		);
		if ( isset( $coming_soon_pages[ $page ] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=smartfilter-settings&sf_coming_soon=' . rawurlencode( $coming_soon_pages[ $page ] ) ) );
			exit;
		}
	}

	/**
	 * Display a contextual notice on plugin screens only when WooCommerce is not active.
	 */
	public static function render_contextual_notices() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_plugin_screen() ) {
			return;
		}
		if ( class_exists( 'WooCommerce' ) ) {
			return;
		}
		?>
		<div class="notice notice-info smartfilter-contextual-notice">
			<p>
				<strong><?php esc_html_e( 'S.S.R. Filter:', 's-s-r-filter' ); ?></strong>
				<?php esc_html_e( 'WooCommerce is not currently active. WooCommerce product filters and shop display rules are inactive, while standard WordPress post and custom post type filtering remains available.', 's-s-r-filter' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Ensure external links in plugin row meta open in a new tab.
	 */
	public static function filter_plugin_row_meta( $plugin_meta, $plugin_file, $plugin_data, $status ) {
		if ( $plugin_file === SMARTFILTER_PLUGIN_BASENAME || strpos( $plugin_file, 's-s-r-filter.php' ) !== false || strpos( $plugin_file, 'ssrfilter.php' ) !== false ) {
			foreach ( $plugin_meta as $key => $meta ) {
				if ( strpos( $meta, '<a ' ) !== false && strpos( $meta, 'target=' ) === false ) {
					$plugin_meta[ $key ] = str_replace( '<a ', '<a target="_blank" rel="noopener noreferrer" ', $meta );
				}
			}
		}
		return $plugin_meta;
	}

	/**
	 * Register S.S.R. Filter Admin Menus.
	 */
	public static function register_menus() {
		$icon_url = SMARTFILTER_PLUGIN_URL . 'admin/images/ssr-icon-badge.png';

		add_menu_page(
			__( 'S.S.R. Filter', 's-s-r-filter' ),
			__( 'S.S.R. Filter', 's-s-r-filter' ),
			'manage_options',
			'smartfilter-dashboard',
			array( __CLASS__, 'render_overview' ),
			$icon_url,
			56
		);

		add_submenu_page(
			'smartfilter-dashboard',
			__( 'Dashboard Overview', 's-s-r-filter' ),
			__( 'Overview', 's-s-r-filter' ),
			'manage_options',
			'smartfilter-dashboard',
			array( __CLASS__, 'render_overview' )
		);

		add_submenu_page(
			'smartfilter-dashboard',
			__( 'Filter Builder', 's-s-r-filter' ),
			__( 'Filter Builder', 's-s-r-filter' ),
			'manage_options',
			'smartfilter-builder',
			array( __CLASS__, 'render_builder' )
		);

		// Allow Pro to register its submenus (Templates, Rules, Analytics, License, Import/Export)
		do_action( 'smartfilter_register_admin_submenus', 'smartfilter-dashboard' );

		add_submenu_page(
			'smartfilter-dashboard',
			__( 'Plugin Settings', 's-s-r-filter' ),
			__( 'Settings', 's-s-r-filter' ),
			'manage_options',
			'smartfilter-settings',
			array( __CLASS__, 'render_settings' )
		);

		// Pro placeholder submenus that trigger Coming Soon modal
		$coming_soon_pages = array(
			'smartfilter-templates' => __( 'Templates & Presets', 's-s-r-filter' ),
			'smartfilter-analytics' => __( 'Analytics', 's-s-r-filter' ),
			'smartfilter-license'   => __( 'License & Pricing', 's-s-r-filter' ),
		);
		foreach ( $coming_soon_pages as $page_slug => $page_title ) {
			add_submenu_page(
				'smartfilter-dashboard',
				$page_title,
				esc_html( $page_title ) . ' <span class="smartfilter-badge-pro-inline">PRO</span>',
				'manage_options',
				$page_slug,
				array( __CLASS__, 'render_settings' )
			);
		}
	}

	/**
	 * Enqueue Admin Assets.
	 */
	public static function enqueue_assets( $hook ) {
		// Scope menu icon and submenu badge styling strictly to this plugin's own menu item.
		$menu_icon_css = '#adminmenu .toplevel_page_smartfilter-dashboard .wp-menu-image img { width: 20px; height: 20px; padding: 7px 0 0; object-fit: contain; opacity: 0.9; transition: opacity 0.15s ease, transform 0.15s ease; } #adminmenu .toplevel_page_smartfilter-dashboard:hover .wp-menu-image img, #adminmenu .toplevel_page_smartfilter-dashboard.current .wp-menu-image img, #adminmenu .toplevel_page_smartfilter-dashboard.wp-has-current-submenu .wp-menu-image img { opacity: 1; transform: scale(1.05); } #adminmenu .toplevel_page_smartfilter-dashboard .smartfilter-badge-pro-inline { background: #2563eb; color: #fff; font-size: 9px; padding: 2px 5px; border-radius: 4px; margin-left: 4px; }';
		wp_add_inline_style( 'common', $menu_icon_css );

		if ( ! self::is_plugin_screen( $hook ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter for admin view display.
		$page              = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$is_builder_screen = ( 'smartfilter-builder' === $page || false !== strpos( (string) $hook, 'smartfilter-builder' ) );

		$css_file = SMARTFILTER_PLUGIN_PATH . 'admin/css/smartfilter-admin.css';
		$css_ver  = file_exists( $css_file ) ? filemtime( $css_file ) : SMARTFILTER_VERSION;
		$js_file  = SMARTFILTER_PLUGIN_PATH . 'admin/js/smartfilter-admin.js';
		$js_ver   = file_exists( $js_file ) ? filemtime( $js_file ) : SMARTFILTER_VERSION;

		wp_enqueue_style(
			'smartfilter-admin-css',
			SMARTFILTER_PLUGIN_URL . 'admin/css/smartfilter-admin.css',
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'smartfilter-admin-js',
			SMARTFILTER_PLUGIN_URL . 'admin/js/smartfilter-admin.js',
			array( 'jquery', 'jquery-ui-sortable' ),
			$js_ver,
			true
		);

		$tax_list       = array();
		$builder_set_id = 0;
		$builder_items  = array();

		if ( $is_builder_screen ) {
			// Gather registered taxonomies and post types for builder dropdowns
			$taxonomies = get_taxonomies( array(), 'objects' );
			$seen       = array();

			// Priority WooCommerce product taxonomies first
			$priority_tax = array( 'product_cat', 'product_tag', 'product_brand' );
			foreach ( $priority_tax as $pt ) {
				if ( taxonomy_exists( $pt ) ) {
					$tax_obj    = get_taxonomy( $pt );
					$label      = ! empty( $tax_obj->labels->singular_name ) ? $tax_obj->labels->singular_name : ( ! empty( $tax_obj->labels->name ) ? $tax_obj->labels->name : $pt );
					$tax_list[] = array(
						'name'  => $pt,
						'label' => $label,
					);
					$seen[ $pt ] = true;
				}
			}

			// WooCommerce attributes (pa_*)
			if ( function_exists( 'wc_get_attribute_taxonomies' ) && function_exists( 'wc_attribute_taxonomy_name' ) ) {
				$wc_attrs = wc_get_attribute_taxonomies();
				if ( ! empty( $wc_attrs ) ) {
					foreach ( $wc_attrs as $attr ) {
						$attr_tax = wc_attribute_taxonomy_name( $attr->attribute_name );
						if ( ! isset( $seen[ $attr_tax ] ) ) {
							$tax_list[]        = array(
								'name'  => $attr_tax,
								'label' => ( $attr->attribute_label ?: $attr->attribute_name ) . ' (Attribute)',
							);
							$seen[ $attr_tax ] = true;
						}
					}
				}
			}

			// Other public taxonomies
			foreach ( $taxonomies as $tax ) {
				if ( empty( $tax->public ) && empty( $tax->show_ui ) ) {
					continue;
				}
				if ( ! isset( $seen[ $tax->name ] ) && ! in_array( $tax->name, array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area' ), true ) ) {
					$tax_list[]         = array(
						'name'  => $tax->name,
						'label' => $tax->labels->singular_name ?: $tax->name,
					);
					$seen[ $tax->name ] = true;
				}
			}

			// Fetch builder items safely if editing an existing filter set
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter for admin view display.
			$builder_set_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			if ( $builder_set_id > 0 ) {
				$set = SmartFilter_DB::get_filter_set( $builder_set_id );
				if ( $set ) {
					$set_config = is_string( $set->config ) ? json_decode( $set->config, true ) : ( is_array( $set->config ) ? $set->config : array() );
					if ( is_array( $set_config ) && ! empty( $set_config['items'] ) && is_array( $set_config['items'] ) ) {
						$builder_items = $set_config['items'];
					}
				}
			}
		}

		$params = array(
			'ajax_url'    => admin_url( 'admin-ajax.php' ),
			'admin_nonce' => wp_create_nonce( 'smartfilter_admin_nonce' ),
			'taxonomies'  => $tax_list,
			'setId'       => $builder_set_id,
			'items'       => $builder_items,
			'is_pro'      => smartfilter_is_pro(),
			'i18n'        => array(
				'saved'           => __( 'Settings saved successfully!', 's-s-r-filter' ),
				'confirm_del'     => __( 'Are you sure you want to delete this filter set?', 's-s-r-filter' ),
				'indexing'        => __( 'Indexing items in batches...', 's-s-r-filter' ),
				'indexed_ok'      => __( 'Indexing complete!', 's-s-r-filter' ),
				'copied'          => __( '✓ Copied!', 's-s-r-filter' ),
				'copy'            => __( 'Copy', 's-s-r-filter' ),
				'saving'          => __( 'Saving...', 's-s-r-filter' ),
				'save_filter_set' => __( 'Save Filter Set', 's-s-r-filter' ),
				'save_error'      => __( 'Error saving filter set.', 's-s-r-filter' ),
				'deleted'         => __( 'Filter set deleted.', 's-s-r-filter' ),
				'coming_soon'     => __( 'Coming Soon!', 's-s-r-filter' ),
				'got_it'          => __( 'Got It', 's-s-r-filter' ),
			),
		);

		$params = apply_filters( 'smartfilter_admin_localized_params', $params );

		wp_localize_script( 'smartfilter-admin-js', 'smartfilter_admin_params', $params );
	}

	/**
	 * Render Views
	 */
	public static function render_overview() {
		require_once SMARTFILTER_PLUGIN_PATH . 'admin/views/overview.php';
	}

	public static function render_builder() {
		require_once SMARTFILTER_PLUGIN_PATH . 'admin/views/builder.php';
	}

	/**
	 * Render a single builder row in PHP for immediate DOM availability on load.
	 */
	public static function render_builder_row( $item, $tax_list = array() ) {
		$type = $item['type'] ?? 'taxonomy';
		$title = $item['title'] ?? '';
		$taxonomy = $item['taxonomy'] ?? ( 'color_swatch' === $type ? 'pa_color' : ( 'size_swatch' === $type ? 'pa_size' : 'product_cat' ) );
		$display_mode = $item['display_mode'] ?? ( 'dropdown' === $type ? 'dropdown' : ( 'radio' === $type ? 'radio' : ( 'accordion' === $type ? 'accordion' : 'checkbox' ) ) );
		$collapsed = ! empty( $item['collapsed'] ) && 'false' !== $item['collapsed'] && false !== $item['collapsed'];
		$searchable = ! empty( $item['searchable'] ) && 'false' !== $item['searchable'] && false !== $item['searchable'];
		$meta_key = $item['meta_key'] ?? '';
		$is_taxonomy = in_array( $type, array( 'taxonomy', 'category', 'checkbox', 'dropdown', 'radio' ), true );
		$has_tax_picker = $is_taxonomy || in_array( $type, array( 'color_swatch', 'size_swatch' ), true );

		$badge_label = ( 'taxonomy' === $type || $is_taxonomy ) ? 'TAXONOMY' : ( 'meta_field' === $type ? 'CUSTOM META' : strtoupper( str_replace( '_', ' ', $type ) ) );
		?>
		<div class="smartfilter-builder-row" data-type="<?php echo esc_attr( $type ); ?>">
			<div class="smartfilter-builder-row-header">
				<div class="smartfilter-builder-row-title">
					<span class="dashicons dashicons-menu" style="cursor: grab;"></span>
					<input type="text" class="regular-text row-title-input" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Filter Title', 's-s-r-filter' ); ?>">
					<span class="smartfilter-badge-free"><?php echo esc_html( $badge_label ); ?></span>
				</div>
				<div class="smartfilter-builder-row-actions">
					<button type="button" class="smartfilter-builder-btn-icon row-remove-btn" title="<?php esc_attr_e( 'Remove', 's-s-r-filter' ); ?>">✕</button>
				</div>
			</div>
			<div class="smartfilter-builder-row-settings">
				<?php if ( $has_tax_picker ) : ?>
					<div>
						<label><?php esc_html_e( 'Data Taxonomy Source:', 's-s-r-filter' ); ?></label>
						<select class="row-taxonomy-select">
							<?php
							$tax_found = false;
							foreach ( $tax_list as $t ) :
								$is_sel = ( $t['name'] === $taxonomy );
								if ( $is_sel ) {
									$tax_found = true;
								}
								?>
								<option value="<?php echo esc_attr( $t['name'] ); ?>" <?php selected( $is_sel ); ?>>
									<?php echo esc_html( $t['label'] ); ?> (<?php echo esc_html( $t['name'] ); ?>)
								</option>
							<?php endforeach; ?>
							<?php if ( ! empty( $taxonomy ) && ! $tax_found ) : ?>
								<option value="<?php echo esc_attr( $taxonomy ); ?>" selected><?php echo esc_html( $taxonomy ); ?></option>
							<?php endif; ?>
						</select>
					</div>
				<?php endif; ?>

				<?php if ( 'meta_field' === $type ) : ?>
					<div>
						<label><?php esc_html_e( 'Custom Meta Key / ACF Field Name:', 's-s-r-filter' ); ?></label>
						<input type="text" class="regular-text row-meta-key-input" value="<?php echo esc_attr( $meta_key ); ?>" placeholder="e.g. _custom_field_key">
					</div>
				<?php endif; ?>

				<?php if ( $is_taxonomy ) : ?>
					<div>
						<label><?php esc_html_e( 'Display Format / Option:', 's-s-r-filter' ); ?></label>
						<select class="row-display-mode-select">
							<option value="checkbox" <?php selected( $display_mode, 'checkbox' ); ?>><?php esc_html_e( 'Checkbox List', 's-s-r-filter' ); ?></option>
							<option value="accordion" <?php selected( $display_mode, 'accordion' ); ?>><?php esc_html_e( 'Accordion (Hierarchical Collapsible )', 's-s-r-filter' ); ?></option>
							<option value="dropdown" <?php selected( $display_mode, 'dropdown' ); ?>><?php esc_html_e( 'Dropdown Select', 's-s-r-filter' ); ?></option>
							<option value="radio" <?php selected( $display_mode, 'radio' ); ?>><?php esc_html_e( 'Radio Buttons', 's-s-r-filter' ); ?></option>
						</select>
					</div>
				<?php endif; ?>

				<div class="row-collapsed-wrap" style="<?php echo ( 'accordion' === $display_mode ) ? '' : 'display: none;'; ?>">
					<label><?php esc_html_e( 'Initial State:', 's-s-r-filter' ); ?></label>
					<select class="row-collapsed-select">
						<option value="0" <?php selected( ! $collapsed ); ?>><?php esc_html_e( 'Expanded', 's-s-r-filter' ); ?></option>
						<option value="1" <?php selected( $collapsed ); ?>><?php esc_html_e( 'Collapsed Block', 's-s-r-filter' ); ?></option>
					</select>
				</div>

				<?php if ( $is_taxonomy ) : ?>
					<div class="row-searchable-wrap" style="<?php echo ( in_array( $display_mode, array( 'checkbox', 'accordion' ), true ) ) ? '' : 'display: none;'; ?>">
						<label><input type="checkbox" class="row-searchable-cb" <?php checked( $searchable ); ?>> <?php esc_html_e( 'Enable Search Within Options', 's-s-r-filter' ); ?></label>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function render_settings() {
		require_once SMARTFILTER_PLUGIN_PATH . 'admin/views/settings.php';
	}

	/**
	 * Deeply sanitize filter configuration array against allowed schema.
	 *
	 * @param mixed $raw_config
	 * @return array
	 */
	public static function sanitize_filter_config( $raw_config ) {
		return SmartFilter_DB::sanitize_filter_config( $raw_config );
	}

	/**
	 * Deeply sanitize filter display rules array against allowed schema.
	 *
	 * @param mixed $raw_rules
	 * @return array
	 */
	public static function sanitize_filter_rules( $raw_rules ) {
		return SmartFilter_DB::sanitize_filter_rules( $raw_rules );
	}

	/**
	 * Bounded recursive sanitizer for admin AJAX array payloads.
	 *
	 * @param mixed $value Raw input value.
	 * @param int   $depth Current recursion depth.
	 * @return mixed
	 */
	private static function sanitize_recursive_admin_input( $value, $depth = 0 ) {
		if ( $depth > 4 ) {
			return '';
		}
		if ( is_array( $value ) ) {
			$clean = array();
			$count = 0;
			foreach ( $value as $k => $v ) {
				if ( $count >= 200 ) {
					break;
				}
				$clean_key           = is_int( $k ) ? absint( $k ) : sanitize_key( (string) $k );
				$clean[ $clean_key ] = self::sanitize_recursive_admin_input( $v, $depth + 1 );
				++$count;
			}
			return $clean;
		}
		if ( is_scalar( $value ) ) {
			return sanitize_text_field( (string) $value );
		}
		return '';
	}

	/**
	 * AJAX Handler: Save Filter Set from Visual Builder.
	 */
	public static function handle_save_set() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 's-s-r-filter' ) ), 403 );
		}
		check_ajax_referer( 'smartfilter_admin_nonce', 'nonce' );

		if ( ! isset( $_POST['filter_data'] ) || ! is_array( $_POST['filter_data'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid filter configuration payload.', 's-s-r-filter' ) ), 400 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized recursively and validated against strict schema below.
		$raw_data = self::sanitize_recursive_admin_input( wp_unslash( $_POST['filter_data'] ) );

		$id        = absint( $raw_data['id'] ?? 0 );
		$raw_title = isset( $raw_data['title'] ) && is_scalar( $raw_data['title'] ) ? trim( sanitize_text_field( (string) $raw_data['title'] ) ) : '';

		if ( '' !== $raw_title && 'Untitled Filter' !== $raw_title ) {
			$title = $raw_title;
		} elseif ( $id > 0 ) {
			$existing_set = SmartFilter_DB::get_filter_set( $id );
			$title        = ( $existing_set && ! empty( $existing_set->title ) && 'Untitled Filter' !== $existing_set->title )
				? $existing_set->title
				: ( ( 1 === $id ) ? 'Filter 1' : sprintf( 'Filter Set #%d', $id ) );
		} else {
			$title = 'Filter 1';
		}

		$allowed_layouts = array( 'sidebar', 'horizontal', 'off_canvas', 'accordion', 'amazon', 'flipkart' );
		$raw_layout      = isset( $raw_data['layout'] ) && is_scalar( $raw_data['layout'] ) ? sanitize_key( (string) $raw_data['layout'] ) : 'sidebar';
		$layout          = in_array( $raw_layout, $allowed_layouts, true ) ? $raw_layout : 'sidebar';

		$raw_post_types = isset( $raw_data['post_types'] ) ? array_filter( (array) $raw_data['post_types'], 'is_scalar' ) : array();
		$post_types     = array();
		foreach ( array_slice( $raw_post_types, 0, 20 ) as $pt_raw ) {
			$pt_key = sanitize_key( (string) $pt_raw );
			if ( '' !== $pt_key && ( ( post_type_exists( $pt_key ) && is_post_type_viewable( $pt_key ) ) || 'product' === $pt_key ) ) {
				$post_types[] = $pt_key;
			}
		}
		$post_types = array_values( array_unique( $post_types ) );
		if ( empty( $post_types ) ) {
			$post_types = array( post_type_exists( 'product' ) ? 'product' : 'post' );
		}

		$config = self::sanitize_filter_config( $raw_data['config'] ?? array() );
		$rules  = self::sanitize_filter_rules( $raw_data['rules'] ?? array() );
		$slug   = isset( $raw_data['slug'] ) && is_scalar( $raw_data['slug'] ) ? sanitize_title( (string) $raw_data['slug'] ) : '';

		$status = ! empty( $raw_data['status'] ) && is_scalar( $raw_data['status'] ) ? sanitize_key( (string) $raw_data['status'] ) : '';
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			if ( $id > 0 ) {
				$existing_set = SmartFilter_DB::get_filter_set( $id );
				$status       = ( $existing_set && ! empty( $existing_set->status ) ) ? $existing_set->status : 'active';
			} else {
				$status = 'active';
			}
		}

		$data = array(
			'id'         => $id,
			'title'      => $title,
			'slug'       => $slug,
			'layout'     => $layout,
			'post_types' => $post_types,
			'config'     => wp_json_encode( $config ),
			'rules'      => wp_json_encode( $rules ),
			'status'     => $status,
		);

		$saved_id = SmartFilter_DB::save_filter_set( $id, $data );

		if ( $saved_id ) {
			wp_send_json_success( array(
				'id'      => $saved_id,
				'message' => __( 'Filter set saved successfully!', 's-s-r-filter' ),
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to save filter set.', 's-s-r-filter' ) ) );
		}
	}

	/**
	 * AJAX Handler: Delete Filter Set.
	 */
	public static function handle_delete_set() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 's-s-r-filter' ) ), 403 );
		}
		check_ajax_referer( 'smartfilter_admin_nonce', 'nonce' );

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid Filter Set ID.', 's-s-r-filter' ) ), 400 );
		}

		$existing = SmartFilter_DB::get_filter_set( $id );
		if ( ! $existing ) {
			wp_send_json_error( array( 'message' => __( 'Filter set not found.', 's-s-r-filter' ) ), 404 );
		}

		if ( ! SmartFilter_DB::delete_filter_set( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to delete filter set.', 's-s-r-filter' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Filter set deleted.', 's-s-r-filter' ) ) );
	}

	/**
	 * AJAX Handler: Toggle Filter Set Status (Active <-> Inactive).
	 */
	public static function handle_toggle_set_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized user.', 's-s-r-filter' ) ), 403 );
		}
		check_ajax_referer( 'smartfilter_admin_nonce', 'nonce' );

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid Filter Set ID.', 's-s-r-filter' ) ), 400 );
		}

		$set = SmartFilter_DB::get_filter_set( $id );
		if ( ! $set ) {
			wp_send_json_error( array( 'message' => __( 'Filter set not found.', 's-s-r-filter' ) ), 404 );
		}

		$requested_status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( in_array( $requested_status, array( 'active', 'inactive' ), true ) ) {
			$new_status = $requested_status;
		} else {
			$current_status = ! empty( $set->status ) ? $set->status : 'active';
			$new_status     = ( 'inactive' === $current_status ) ? 'active' : 'inactive';
		}

		$saved_id = SmartFilter_DB::save_filter_set( $id, array( 'status' => $new_status ) );

		if ( false !== $saved_id ) {
			$is_active = ( 'active' === $new_status );
			if ( $is_active ) {
				/* translators: %s: Filter set title */
				$status_message = sprintf( __( '"%s" is now Active.', 's-s-r-filter' ), sanitize_text_field( $set->title ) );
			} else {
				/* translators: %s: Filter set title */
				$status_message = sprintf( __( '"%s" is now Deactivated.', 's-s-r-filter' ), sanitize_text_field( $set->title ) );
			}
			wp_send_json_success( array(
				'id'          => $id,
				'new_status'  => $new_status,
				'is_active'   => $is_active,
				'btn_text'    => $is_active ? __( 'Deactivate', 's-s-r-filter' ) : __( 'Activate', 's-s-r-filter' ),
				'badge_label' => $is_active ? __( 'Active', 's-s-r-filter' ) : __( 'Deactivated', 's-s-r-filter' ),
				'message'     => $status_message,
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to update filter set status.', 's-s-r-filter' ) ) );
		}
	}

	/**
	 * AJAX Handler: Save Global Plugin Settings.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 's-s-r-filter' ) ), 403 );
		}
		check_ajax_referer( 'smartfilter_admin_nonce', 'nonce' );

		if ( ! isset( $_POST['settings'] ) || ! is_array( $_POST['settings'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid settings payload.', 's-s-r-filter' ) ), 400 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized immediately via self::sanitize_recursive_admin_input().
		$raw = self::sanitize_recursive_admin_input( wp_unslash( $_POST['settings'] ) );

		$allowed_paginations = array( 'load_more', 'infinite_scroll', 'pagination' );
		$raw_pagination      = isset( $raw['ajax_pagination'] ) && is_scalar( $raw['ajax_pagination'] ) ? sanitize_key( (string) $raw['ajax_pagination'] ) : 'load_more';
		$pagination          = in_array( $raw_pagination, $allowed_paginations, true ) ? $raw_pagination : 'load_more';

		$debounce_delay = isset( $raw['debounce_delay'] ) && is_numeric( $raw['debounce_delay'] ) ? min( 5000, max( 0, absint( $raw['debounce_delay'] ) ) ) : 300;
		$cache_ttl      = isset( $raw['cache_ttl'] ) && is_numeric( $raw['cache_ttl'] ) ? min( 86400, max( 0, absint( $raw['cache_ttl'] ) ) ) : 3600;
		$accent_color   = isset( $raw['theme_accent_color'] ) && is_scalar( $raw['theme_accent_color'] ) ? ( sanitize_hex_color( (string) $raw['theme_accent_color'] ) ?: '#2563eb' ) : '#2563eb';

		$settings = array(
			'enable_url_hash'    => ! empty( $raw['enable_url_hash'] ) ? 1 : 0,
			'seo_friendly_urls'  => ! empty( $raw['seo_friendly_urls'] ) ? 1 : 0,
			'scroll_to_top'      => ! empty( $raw['scroll_to_top'] ) ? 1 : 0,
			'debounce_delay'     => $debounce_delay,
			'cache_ttl'          => $cache_ttl,
			'ajax_pagination'    => $pagination,
			'show_counts'        => ! empty( $raw['show_counts'] ) ? 1 : 0,
			'hide_empty'         => ! empty( $raw['hide_empty'] ) ? 1 : 0,
			'auto_detect_loops'  => ! empty( $raw['auto_detect_loops'] ) ? 1 : 0,
			'analytics_enabled'  => ! empty( $raw['analytics_enabled'] ) ? 1 : 0,
			'theme_accent_color' => $accent_color,
		);

		update_option( 'smartfilter_settings', $settings );
		wp_send_json_success( array( 'message' => __( 'Settings updated successfully!', 's-s-r-filter' ) ) );
	}
}
