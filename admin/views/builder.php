<?php
/**
 * Visual Filter Builder View
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smartfilter_is_pro = smartfilter_is_pro();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter to load filter set for editing.
$smartfilter_set_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

// By default, opening the builder without an explicit ?id=X opens a fresh new filter set
$smartfilter_existing_sets   = SmartFilter_DB::get_filter_sets();
$smartfilter_next_filter_num = count( $smartfilter_existing_sets ) + 1;

$smartfilter_set = $smartfilter_set_id ? SmartFilter_DB::get_filter_set( $smartfilter_set_id ) : null;

if ( $smartfilter_set ) {
	if ( ! empty( $smartfilter_set->title ) && 'Untitled Filter' !== $smartfilter_set->title ) {
		$smartfilter_title = $smartfilter_set->title;
	} elseif ( ! empty( $smartfilter_set->slug ) && 'untitled-filter' !== $smartfilter_set->slug ) {
		$smartfilter_clean_slug = preg_replace( '/-\d{6,}$/', '', $smartfilter_set->slug );
		$smartfilter_title      = ucwords( str_replace( array( '-', '_' ), ' ', $smartfilter_clean_slug ) );
	} else {
		/* translators: %d: Filter set ID number */
		$smartfilter_title      = ( 1 === (int) $smartfilter_set->id ) ? __( 'Filter 1', 's-s-r-filter' ) : sprintf( __( 'Filter Set #%d', 's-s-r-filter' ), $smartfilter_set->id );
	}
} else {
	/* translators: %d: Filter number */
	$smartfilter_title = sprintf( __( 'Filter %d', 's-s-r-filter' ), $smartfilter_next_filter_num );
}
$smartfilter_layout     = $smartfilter_set ? $smartfilter_set->layout : 'sidebar';

// Safely decode config
$smartfilter_config     = $smartfilter_set ? $smartfilter_set->config : array();
if ( is_string( $smartfilter_config ) ) {
	$smartfilter_decoded = json_decode( $smartfilter_config, true );
	if ( is_string( $smartfilter_decoded ) ) {
		$smartfilter_decoded = json_decode( $smartfilter_decoded, true );
	}
	$smartfilter_config = is_array( $smartfilter_decoded ) ? $smartfilter_decoded : array();
}

// Safely decode rules
$smartfilter_rules      = $smartfilter_set ? $smartfilter_set->rules : array();
if ( is_string( $smartfilter_rules ) ) {
	$smartfilter_decoded = json_decode( $smartfilter_rules, true );
	if ( is_string( $smartfilter_decoded ) ) {
		$smartfilter_decoded = json_decode( $smartfilter_decoded, true );
	}
	$smartfilter_rules = is_array( $smartfilter_decoded ) ? $smartfilter_decoded : array();
}

$smartfilter_default_pt = post_type_exists( 'product' ) ? 'product' : 'post';
$smartfilter_post_types = $smartfilter_set ? ( is_array( $smartfilter_set->post_types ) ? $smartfilter_set->post_types : SmartFilter_DB::clean_post_types( $smartfilter_set->post_types ) ) : array( $smartfilter_default_pt );
$smartfilter_target_loop      = $smartfilter_rules['target_loop'] ?? $smartfilter_config['target_loop'] ?? '';
$smartfilter_is_sidebar_layout = ( 'sidebar' === $smartfilter_layout );
$smartfilter_is_drawer_layout  = ( 'off_canvas' === $smartfilter_layout );
$smartfilter_sidebar_position  = $smartfilter_config['sidebar_position'] ?? 'left';
$smartfilter_container_width   = ! empty( $smartfilter_config['container_width'] ) ? $smartfilter_config['container_width'] : ( $smartfilter_is_drawer_layout ? '360px' : ( $smartfilter_is_sidebar_layout ? '280px' : '100%' ) );
if ( $smartfilter_is_drawer_layout && '100%' === $smartfilter_container_width ) {
	$smartfilter_container_width = '360px';
}
$smartfilter_location         = $smartfilter_rules['location'] ?? 'all';
$smartfilter_filter_mode      = $smartfilter_config['filter_mode'] ?? 'auto';
$smartfilter_apply_button_text = ! empty( $smartfilter_config['apply_button_text'] ) ? $smartfilter_config['apply_button_text'] : __( 'Apply Filters', 's-s-r-filter' );
$smartfilter_selected_cats  = (array) ( $smartfilter_rules['categories'] ?? array() );
$smartfilter_selected_pages = (array) ( $smartfilter_rules['pages'] ?? array() );
$smartfilter_devices     = $smartfilter_rules['devices'] ?? 'all';
$smartfilter_all_categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
$smartfilter_all_pages   = function_exists( 'get_pages' ) ? get_pages() : array();

// Items resolution: if set exists, load exact saved items (even if empty); if new set, load defaults
if ( isset( $smartfilter_config['items'] ) && is_array( $smartfilter_config['items'] ) ) {
	$smartfilter_items = $smartfilter_config['items'];
} elseif ( $smartfilter_set ) {
	$smartfilter_items = array();
} else {
	$smartfilter_items = array(
		array( 'type' => 'taxonomy', 'title' => 'Categories & Terms', 'taxonomy' => 'product_cat', 'display_mode' => 'checkbox' ),
		array( 'type' => 'price_slider', 'title' => 'Price Range' ),
		array( 'type' => 'stock_status', 'title' => 'Availability' ),
	);
}

$smartfilter_tabs = apply_filters( 'smartfilter_admin_nav_tabs', array(
	'smartfilter-dashboard' => __( 'Overview', 's-s-r-filter' ),
	'smartfilter-builder'   => __( 'Filter Builder', 's-s-r-filter' ),
	'smartfilter-settings'  => __( 'Settings', 's-s-r-filter' ),
) );

// Gather registered taxonomies for builder dropdowns
$smartfilter_builder_all_tax = get_taxonomies( array(), 'objects' );
$smartfilter_builder_tax_list = array();
$smartfilter_seen_builder_tax = array();

// Priority WooCommerce taxonomies first
$smartfilter_priority_tax = array( 'product_cat', 'product_tag', 'product_brand' );
foreach ( $smartfilter_priority_tax as $smartfilter_pt ) {
	if ( taxonomy_exists( $smartfilter_pt ) ) {
		$smartfilter_tax_obj = get_taxonomy( $smartfilter_pt );
		$smartfilter_label   = ! empty( $smartfilter_tax_obj->labels->singular_name ) ? $smartfilter_tax_obj->labels->singular_name : ( ! empty( $smartfilter_tax_obj->labels->name ) ? $smartfilter_tax_obj->labels->name : $smartfilter_pt );
		$smartfilter_builder_tax_list[] = array( 'name' => $smartfilter_pt, 'label' => $smartfilter_label );
		$smartfilter_seen_builder_tax[ $smartfilter_pt ] = true;
	}
}

// WooCommerce product attributes (pa_*)
if ( function_exists( 'wc_get_attribute_taxonomies' ) && function_exists( 'wc_attribute_taxonomy_name' ) ) {
	$smartfilter_wc_attrs = wc_get_attribute_taxonomies();
	if ( ! empty( $smartfilter_wc_attrs ) ) {
		foreach ( $smartfilter_wc_attrs as $smartfilter_attr ) {
			$smartfilter_attr_tax = wc_attribute_taxonomy_name( $smartfilter_attr->attribute_name );
			if ( ! isset( $smartfilter_seen_builder_tax[ $smartfilter_attr_tax ] ) ) {
				$smartfilter_builder_tax_list[] = array(
					'name'  => $smartfilter_attr_tax,
					'label' => ( $smartfilter_attr->attribute_label ?: $smartfilter_attr->attribute_name ) . ' (Attribute)',
				);
				$smartfilter_seen_builder_tax[ $smartfilter_attr_tax ] = true;
			}
		}
	}
}

// All other public taxonomies
foreach ( $smartfilter_builder_all_tax as $smartfilter_tax ) {
	if ( empty( $smartfilter_tax->public ) && empty( $smartfilter_tax->show_ui ) ) {
		continue;
	}
	if ( ! isset( $smartfilter_seen_builder_tax[ $smartfilter_tax->name ] ) && ! in_array( $smartfilter_tax->name, array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area' ), true ) ) {
		$smartfilter_builder_tax_list[] = array(
			'name'  => $smartfilter_tax->name,
			'label' => $smartfilter_tax->labels->singular_name ?: $smartfilter_tax->name,
		);
		$smartfilter_seen_builder_tax[ $smartfilter_tax->name ] = true;
	}
}
?>

<div class="wrap smartfilter-admin-wrap">

	<header class="smartfilter-admin-header">
		<div class="smartfilter-header-left">
			<div class="smartfilter-brand-icon">
				<img src="<?php echo esc_url( SMARTFILTER_PLUGIN_URL . 'admin/images/ssr-logo.png' ); ?>" alt="S.S.R. Filter" style="width: 32px; height: 32px; max-width: 32px; max-height: 32px; object-fit: contain; display: block;">
			</div>
			<div>
				<h1><?php echo $smartfilter_set ? esc_html( $smartfilter_set->title ) : esc_html__( 'Filter Builder', 's-s-r-filter' ); ?></h1>
				<p class="smartfilter-header-desc"><?php esc_html_e( 'Visually construct and configure your AJAX filter layout without touching code.', 's-s-r-filter' ); ?></p>
			</div>
		</div>
		<div class="smartfilter-header-actions">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-builder&action=new' ) ); ?>" class="smartfilter-btn-admin smartfilter-btn-secondary" title="<?php esc_attr_e( 'Create New Filter Set', 's-s-r-filter' ); ?>">
				<span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'New Filter', 's-s-r-filter' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-dashboard' ) ); ?>" class="smartfilter-btn-admin smartfilter-btn-secondary">
				← <?php esc_html_e( 'Overview', 's-s-r-filter' ); ?>
			</a>
			<button type="button" id="smartfilter-save-set-btn" class="smartfilter-btn-admin smartfilter-btn-primary">
				<span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save Filter Set', 's-s-r-filter' ); ?>
			</button>
		</div>
	</header>

	<nav class="smartfilter-admin-nav">
		<?php foreach ( $smartfilter_tabs as $smartfilter_tab_key => $smartfilter_tab_title ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $smartfilter_tab_key . ( 'smartfilter-builder' === $smartfilter_tab_key && $smartfilter_set_id ? '&id=' . $smartfilter_set_id : '' ) ) ); ?>" class="smartfilter-nav-tab <?php echo ( 'smartfilter-builder' === $smartfilter_tab_key ) ? 'active' : ''; ?>">
				<?php echo esc_html( $smartfilter_tab_title ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<input type="hidden" id="sf_set_id" value="<?php echo esc_attr( $smartfilter_set_id ); ?>">

	<!-- Builder Settings Bar -->
	<div class="smartfilter-card smartfilter-builder-config-card">
		<div class="smartfilter-config-header">
			<div class="smartfilter-config-header-title">
				<span class="dashicons dashicons-admin-generic"></span>
				<h3><?php esc_html_e( 'Filter Setup & Assignment Rules', 's-s-r-filter' ); ?></h3>
			</div>
			<span class="smartfilter-config-subtitle"><?php esc_html_e( 'Customize layout style, dimensions, and shop display rules', 's-s-r-filter' ); ?></span>
		</div>

		<!-- Section 1: General Setup -->
		<div class="smartfilter-config-grid">
			<div class="smartfilter-form-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Filter Set Title', 's-s-r-filter' ); ?></label>
				<input type="text" id="sf_set_title" class="smartfilter-input" value="<?php echo esc_attr( $smartfilter_title ); ?>" placeholder="<?php esc_attr_e( 'e.g. Shop Sidebar Filters', 's-s-r-filter' ); ?>">
			</div>

			<div class="smartfilter-form-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Layout Style', 's-s-r-filter' ); ?></label>
				<select id="sf_set_layout" class="smartfilter-select">
					<option value="sidebar" <?php selected( $smartfilter_layout, 'sidebar' ); ?>><?php esc_html_e( 'Sidebar (Accordion )', 's-s-r-filter' ); ?></option>
					<option value="horizontal" <?php selected( $smartfilter_layout, 'horizontal' ); ?>><?php esc_html_e( 'Horizontal Header Bar', 's-s-r-filter' ); ?></option>
					<option value="off_canvas" <?php selected( $smartfilter_layout, 'off_canvas' ); ?>><?php esc_html_e( 'Off-Canvas Drawer', 's-s-r-filter' ); ?></option>
				</select>
			</div>

			<div id="sf_sidebar_position_wrap" class="smartfilter-form-group" style="<?php echo ( in_array( $smartfilter_layout, array( 'sidebar', 'off_canvas' ), true ) ) ? '' : 'display: none;'; ?>">
				<label id="sf_sidebar_position_label" class="smartfilter-form-label"><?php echo ( 'off_canvas' === $smartfilter_layout ) ? esc_html__( 'Drawer Position', 's-s-r-filter' ) : esc_html__( 'Sidebar Position', 's-s-r-filter' ); ?></label>
				<select id="sf_set_sidebar_position" class="smartfilter-select">
					<option value="left" <?php selected( $smartfilter_sidebar_position, 'left' ); ?>><?php echo ( 'off_canvas' === $smartfilter_layout ) ? esc_html__( 'Left (Slide-in Left )', 's-s-r-filter' ) : esc_html__( 'Left Sidebar', 's-s-r-filter' ); ?></option>
					<option value="right" <?php selected( $smartfilter_sidebar_position, 'right' ); ?>><?php echo ( 'off_canvas' === $smartfilter_layout ) ? esc_html__( 'Right (Slide-in Right )', 's-s-r-filter' ) : esc_html__( 'Right Sidebar', 's-s-r-filter' ); ?></option>
				</select>
			</div>

			<div class="smartfilter-form-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Container Width', 's-s-r-filter' ); ?></label>
				<input type="text" id="sf_set_container_width" class="smartfilter-input" placeholder="<?php esc_attr_e( 'e.g. 280px, 100%', 's-s-r-filter' ); ?>" value="<?php echo esc_attr( $smartfilter_container_width ); ?>">
				<span class="smartfilter-form-help"><?php esc_html_e( 'Default 280px or 100% full width', 's-s-r-filter' ); ?></span>
			</div>

			<div class="smartfilter-form-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Loop Grid CSS Selector', 's-s-r-filter' ); ?></label>
				<input type="text" id="sf_set_target_loop" class="smartfilter-input" placeholder="<?php esc_attr_e( 'Auto Detect / .products', 's-s-r-filter' ); ?>" value="<?php echo esc_attr( $smartfilter_target_loop ); ?>">
				<span class="smartfilter-form-help"><?php esc_html_e( 'Target Class or ID. Leave blank to auto-detect.', 's-s-r-filter' ); ?></span>
			</div>
		</div>

		<!-- Section 2: Display & Assignment Rules -->
		<div class="smartfilter-rules-grid">
			<div class="smartfilter-form-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Post Type', 's-s-r-filter' ); ?></label>
				<select id="sf_set_post_type" class="smartfilter-select">
					<?php
					$smartfilter_selected_pt = $smartfilter_post_types[0] ?? $smartfilter_default_pt;
					$smartfilter_pt_objects  = get_post_types( array( 'public' => true ), 'objects' );
					if ( ! isset( $smartfilter_pt_objects['product'] ) && ( 'product' === $smartfilter_selected_pt || class_exists( 'WooCommerce' ) ) ) :
						?>
						<option value="product" <?php selected( $smartfilter_selected_pt, 'product' ); ?>><?php esc_html_e( 'Products (WooCommerce)', 's-s-r-filter' ); ?></option>
						<?php
					endif;
					foreach ( $smartfilter_pt_objects as $smartfilter_pt_slug => $smartfilter_pt_obj ) :
						if ( 'attachment' === $smartfilter_pt_slug ) {
							continue;
						}
						$smartfilter_pt_label = ! empty( $smartfilter_pt_obj->labels->name ) ? $smartfilter_pt_obj->labels->name : $smartfilter_pt_slug;
						?>
						<option value="<?php echo esc_attr( $smartfilter_pt_slug ); ?>" <?php selected( $smartfilter_selected_pt, $smartfilter_pt_slug ); ?>>
							<?php echo esc_html( $smartfilter_pt_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="smartfilter-form-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Target Page / Location', 's-s-r-filter' ); ?></label>
				<select id="sf_set_rule_location" class="smartfilter-select">
					<option value="all" <?php selected( $smartfilter_location, 'all' ); ?>><?php esc_html_e( 'All Shop & Product Archives', 's-s-r-filter' ); ?></option>
					<option value="shop" <?php selected( $smartfilter_location, 'shop' ); ?>><?php esc_html_e( 'Main WooCommerce Shop Page Only', 's-s-r-filter' ); ?></option>
					<option value="product_cat" <?php selected( $smartfilter_location, 'product_cat' ); ?>><?php esc_html_e( 'Selected Product Categories', 's-s-r-filter' ); ?></option>
					<option value="specific_pages" <?php selected( $smartfilter_location, 'specific_pages' ); ?>><?php esc_html_e( 'Specific Page(s )', 's-s-r-filter' ); ?></option>
					<option value="cpt_archive" <?php selected( $smartfilter_location, 'cpt_archive' ); ?>><?php esc_html_e( 'Custom Post Type Archives', 's-s-r-filter' ); ?></option>
					<option value="shortcode_only" <?php selected( $smartfilter_location, 'shortcode_only' ); ?>><?php esc_html_e( 'Shortcode Only (Do Not Auto-Inject )', 's-s-r-filter' ); ?></option>
				</select>
				<span class="smartfilter-form-help"><?php esc_html_e( 'Where this filter automatically appears', 's-s-r-filter' ); ?></span>
			</div>

			<!-- Dynamic Category Picker with Search, Select & Enter -->
			<div id="sf_rule_cats_wrap" class="smartfilter-form-group" style="<?php echo ( 'product_cat' === $smartfilter_location ) ? '' : 'display: none;'; ?>">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Select Product Categories', 's-s-r-filter' ); ?></label>
				<div class="sf-tag-multiselect" id="sf_cats_tag_picker">
					<div class="sf-tag-list" tabindex="0">
						<input type="text" class="sf-tag-input" placeholder="<?php esc_attr_e( 'Type category name and press Enter...', 's-s-r-filter' ); ?>" autocomplete="off">
					</div>
					<div class="sf-tag-suggestions" style="display: none;"></div>
					<select id="sf_set_rule_categories" multiple style="display: none;">
						<?php if ( ! empty( $smartfilter_all_categories ) && ! is_wp_error( $smartfilter_all_categories ) ) : ?>
							<?php foreach ( $smartfilter_all_categories as $smartfilter_c ) : ?>
								<option value="<?php echo esc_attr( $smartfilter_c->term_id ); ?>" <?php echo in_array( (string)$smartfilter_c->term_id, $smartfilter_selected_cats, true ) || in_array( (int)$smartfilter_c->term_id, $smartfilter_selected_cats, true ) ? 'selected' : ''; ?>>
									<?php echo esc_html( $smartfilter_c->name ); ?> (<?php echo esc_html( $smartfilter_c->count ); ?>)
								</option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</div>
				<span class="smartfilter-form-help"><?php esc_html_e( 'Search and press Enter to select multiple categories', 's-s-r-filter' ); ?></span>
			</div>

			<!-- Dynamic Page Picker with Search, Select & Enter -->
			<div id="sf_rule_pages_wrap" class="smartfilter-form-group" style="<?php echo ( 'specific_pages' === $smartfilter_location ) ? '' : 'display: none;'; ?>">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Select Target Page(s )', 's-s-r-filter' ); ?></label>
				<div class="sf-tag-multiselect" id="sf_pages_tag_picker">
					<div class="sf-tag-list" tabindex="0">
						<input type="text" class="sf-tag-input" placeholder="<?php esc_attr_e( 'Type page name and press Enter...', 's-s-r-filter' ); ?>" autocomplete="off">
					</div>
					<div class="sf-tag-suggestions" style="display: none;"></div>
					<select id="sf_set_rule_pages" multiple style="display: none;">
						<?php if ( ! empty( $smartfilter_all_pages ) ) : ?>
							<?php foreach ( $smartfilter_all_pages as $smartfilter_p ) : ?>
								<option value="<?php echo esc_attr( $smartfilter_p->ID ); ?>" <?php echo in_array( (string)$smartfilter_p->ID, $smartfilter_selected_pages, true ) || in_array( (int)$smartfilter_p->ID, $smartfilter_selected_pages, true ) ? 'selected' : ''; ?>>
									<?php echo esc_html( $smartfilter_p->post_title ); ?> (ID: <?php echo esc_html( $smartfilter_p->ID ); ?>)
								</option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</div>
				<span class="smartfilter-form-help"><?php esc_html_e( 'Search and press Enter to select multiple pages', 's-s-r-filter' ); ?></span>
			</div>

			<div class="smartfilter-form-group sf-filter-mode-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Filter Mode / Trigger', 's-s-r-filter' ); ?></label>
				<select id="sf_set_filter_mode" class="smartfilter-select">
					<option value="auto" <?php selected( $smartfilter_filter_mode, 'auto' ); ?>><?php esc_html_e( 'Instant (Auto AJAX )', 's-s-r-filter' ); ?></option>
					<option value="button" <?php selected( $smartfilter_filter_mode, 'button' ); ?>><?php esc_html_e( 'Apply Button (Manual Apply )', 's-s-r-filter' ); ?></option>
				</select>
			</div>

			<div id="sf_apply_btn_wrap" class="smartfilter-form-group" style="<?php echo ( 'button' === $smartfilter_filter_mode ) ? '' : 'display: none;'; ?>">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Apply Button Label', 's-s-r-filter' ); ?></label>
				<input type="text" id="sf_set_apply_button_text" class="smartfilter-input" value="<?php echo esc_attr( $smartfilter_apply_button_text ); ?>" placeholder="<?php esc_attr_e( 'Apply Filters', 's-s-r-filter' ); ?>">
			</div>

			<div class="smartfilter-form-group">
				<label class="smartfilter-form-label"><?php esc_html_e( 'Device Display', 's-s-r-filter' ); ?></label>
				<select id="sf_set_rule_devices" class="smartfilter-select">
					<option value="all" <?php selected( $smartfilter_devices, 'all' ); ?>><?php esc_html_e( 'All Devices (Desktop + Mobile )', 's-s-r-filter' ); ?></option>
					<option value="desktop" <?php selected( $smartfilter_devices, 'desktop' ); ?>><?php esc_html_e( 'Desktop Only', 's-s-r-filter' ); ?></option>
					<option value="mobile" <?php selected( $smartfilter_devices, 'mobile' ); ?>><?php esc_html_e( 'Mobile Drawer Only', 's-s-r-filter' ); ?></option>
				</select>
			</div>
		</div>
	</div>

	<!-- Main Builder Two-Column Area -->
	<div class="smartfilter-builder-grid">

		<!-- Left: Available Elements Palette -->
		<div>
			<div class="smartfilter-card" style="padding: 1.25rem;">
				<h3 style="margin: 0 0 1rem 0; font-size: 1rem;"><?php esc_html_e( 'Available Elements', 's-s-r-filter' ); ?></h3>
				
				<p style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 700; color: #64748b; margin: 0 0 0.5rem 0;">
					<?php esc_html_e( 'Standard Filters', 's-s-r-filter' ); ?>
				</p>

				<div class="smartfilter-element-pill" data-type="taxonomy" data-title="Categories & Terms">
					<div class="icon"><span class="dashicons dashicons-category"></span></div>
					<div class="name"><?php esc_html_e( 'Category & Taxonomy Filter', 's-s-r-filter' ); ?></div>
				</div>

				<div class="smartfilter-element-pill" data-type="price_slider" data-title="Price Range">
					<div class="icon"><span class="dashicons dashicons-money-alt"></span></div>
					<div class="name"><?php esc_html_e( 'Price Slider (Dual )', 's-s-r-filter' ); ?></div>
				</div>

				<div class="smartfilter-element-pill" data-type="search" data-title="Live Search">
					<div class="icon"><span class="dashicons dashicons-search"></span></div>
					<div class="name"><?php esc_html_e( 'Live Search Autocomplete', 's-s-r-filter' ); ?></div>
				</div>

				<div class="smartfilter-element-pill" data-type="rating" data-title="Customer Reviews">
					<div class="icon"><span class="dashicons dashicons-star-filled"></span></div>
					<div class="name"><?php esc_html_e( 'Rating / Reviews', 's-s-r-filter' ); ?></div>
				</div>

				<div class="smartfilter-element-pill" data-type="sort" data-title="Sort Products">
					<div class="icon"><span class="dashicons dashicons-sort"></span></div>
					<div class="name"><?php esc_html_e( 'Sort By Selector', 's-s-r-filter' ); ?></div>
				</div>

				<div class="smartfilter-element-pill" data-type="stock_status" data-title="Availability">
					<div class="icon"><span class="dashicons dashicons-archive"></span></div>
					<div class="name"><?php esc_html_e( 'Stock Status', 's-s-r-filter' ); ?></div>
				</div>

				<div class="smartfilter-element-pill" data-type="on_sale" data-title="Special Offers">
					<div class="icon"><span class="dashicons dashicons-tag"></span></div>
					<div class="name"><?php esc_html_e( 'On Sale Toggle', 's-s-r-filter' ); ?></div>
				</div>

				<p style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 700; color: #d97706; margin: 1.25rem 0 0.5rem 0;">
					<?php esc_html_e( 'Pro Elements', 's-s-r-filter' ); ?>
				</p>

				<div class="smartfilter-element-pill" data-type="color_swatch" data-title="Color Swatches" data-pro="1">
					<div class="icon" style="color: #ec4899;"><span class="dashicons dashicons-art"></span></div>
					<div class="name"><?php esc_html_e( 'Color Swatches', 's-s-r-filter' ); ?></div>
					<span class="smartfilter-badge-pro-inline">PRO</span>
				</div>

				<div class="smartfilter-element-pill" data-type="size_swatch" data-title="Size Swatches" data-pro="1">
					<div class="icon" style="color: #8b5cf6;"><span class="dashicons dashicons-grid-view"></span></div>
					<div class="name"><?php esc_html_e( 'Size Pills', 's-s-r-filter' ); ?></div>
					<span class="smartfilter-badge-pro-inline">PRO</span>
				</div>

				<div class="smartfilter-element-pill" data-type="meta_field" data-title="ACF / Custom Field" data-pro="1">
					<div class="icon" style="color: #10b981;"><span class="dashicons dashicons-database"></span></div>
					<div class="name"><?php esc_html_e( 'ACF / Custom Meta', 's-s-r-filter' ); ?></div>
					<span class="smartfilter-badge-pro-inline">PRO</span>
				</div>

				<div class="smartfilter-element-pill" data-type="loop_grid" data-title="SSR Loop Grid" data-pro="1">
					<div class="icon" style="color: #3b82f6;"><span class="dashicons dashicons-layout"></span></div>
					<div class="name"><?php esc_html_e( 'SSR Loop Grid', 's-s-r-filter' ); ?></div>
					<span class="smartfilter-badge-pro-inline">PRO</span>
				</div>

				<div class="smartfilter-element-pill" data-type="analytics" data-title="Shopper Analytics" data-pro="1">
					<div class="icon" style="color: #6366f1;"><span class="dashicons dashicons-chart-bar"></span></div>
					<div class="name"><?php esc_html_e( 'Shopper Analytics', 's-s-r-filter' ); ?></div>
					<span class="smartfilter-badge-pro-inline">PRO</span>
				</div>

				<div class="smartfilter-element-pill" data-type="adv_rules" data-title="Advanced Rules" data-pro="1">
					<div class="icon" style="color: #f59e0b;"><span class="dashicons dashicons-shield"></span></div>
					<div class="name"><?php esc_html_e( 'Advanced Rules', 's-s-r-filter' ); ?></div>
					<span class="smartfilter-badge-pro-inline">PRO</span>
				</div>

				<!-- Pro Features Ad Card in Palette -->
				<div class="smartfilter-pro-ad-card">
					<div class="smartfilter-pro-ad-badge-row">
						<span class="smartfilter-badge-pro-gradient"><?php esc_html_e( 'PRO UPGRADE', 's-s-r-filter' ); ?></span>
						<span class="smartfilter-pro-status-pill"><?php esc_html_e( 'Coming Soon', 's-s-r-filter' ); ?></span>
					</div>
					<h4 class="smartfilter-pro-ad-title"><?php esc_html_e( 'Unlock S.S.R. Filter Pro', 's-s-r-filter' ); ?></h4>
					<p class="smartfilter-pro-ad-desc">
						<?php esc_html_e( 'Boost conversion rates with interactive visual swatches, custom loop grids, and real-time shopper analytics.', 's-s-r-filter' ); ?>
					</p>
					<ul class="smartfilter-pro-ad-list">
						<li>✓ <?php esc_html_e( 'Visual Color & Size Swatches', 's-s-r-filter' ); ?></li>
						<li>✓ <?php esc_html_e( 'ACF & Custom Meta Filters', 's-s-r-filter' ); ?></li>
						<li>✓ <?php esc_html_e( 'SSR Loop Grid Widget', 's-s-r-filter' ); ?></li>
						<li>✓ <?php esc_html_e( 'Live Analytics & Insights', 's-s-r-filter' ); ?></li>
						<li>✓ <?php esc_html_e( 'Advanced Archive Rules', 's-s-r-filter' ); ?></li>
					</ul>
					<button type="button" class="smartfilter-pro-ad-btn smartfilter-pro-coming-soon-btn" data-feature="<?php esc_attr_e( 'S.S.R. Filter Pro', 's-s-r-filter' ); ?>">
						⚡ <?php esc_html_e( 'Upgrade to Pro', 's-s-r-filter' ); ?>
					</button>
				</div>
			</div>
		</div>

		<!-- Center: Active Elements Canvas -->
		<div>
			<div class="smartfilter-card" style="padding: 1.25rem;">
				<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
					<h3 style="margin: 0; font-size: 1.1rem;"><?php esc_html_e( 'Active Filter Items (Canvas )', 's-s-r-filter' ); ?></h3>
					<span style="font-size: 0.85rem; color: #64748b;"><?php esc_html_e( 'Click any element on the left to add', 's-s-r-filter' ); ?></span>
				</div>

				<div class="smartfilter-active-elements-wrap">
					<?php
					if ( ! empty( $smartfilter_items ) && is_array( $smartfilter_items ) ) {
						foreach ( $smartfilter_items as $smartfilter_it ) {
							SmartFilter_Admin::render_builder_row( $smartfilter_it, $smartfilter_builder_tax_list );
						}
					}
					?>
				</div>
			</div>
		</div>

		<!-- Right: Quick Shortcode & Integration Helper -->
		<div class="smartfilter-builder-preview-col">
			<div class="smartfilter-card" style="padding: 1.25rem;">
				<h3 style="margin: 0 0 0.75rem 0; font-size: 1rem; color: #0f172a; font-weight: 700;"><?php esc_html_e( 'Integration & Shortcode', 's-s-r-filter' ); ?></h3>
				
				<p style="font-size: 0.8rem; color: #64748b; margin-bottom: 0.75rem; line-height: 1.4;"><?php esc_html_e( 'Place this shortcode anywhere in Elementor, Gutenberg, Bricks, or Oxygen:', 's-s-r-filter' ); ?></p>
				
				<div class="smartfilter-shortcode-box">
					<input type="text" id="sf_shortcode_val" readonly value='[ssrfilter id="<?php echo esc_attr( $smartfilter_set_id ?: '1' ); ?>"]' class="smartfilter-shortcode-input">
					<button type="button" id="sf_copy_shortcode_btn" class="smartfilter-copy-btn">
						<?php esc_html_e( 'Copy', 's-s-r-filter' ); ?>
					</button>
				</div>

				<h4 style="margin: 1.25rem 0 0.4rem 0; font-size: 0.85rem; font-weight: 600; color: #1e293b;"><?php esc_html_e( 'PHP Template Call', 's-s-r-filter' ); ?></h4>
				<code style="display: block; padding: 0.5rem 0.75rem; background: #f8fafc; font-size: 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0; color: #0f172a; word-break: break-all;">
					&lt;?php SmartFilter_Public::render_filter_set( <?php echo esc_html( $smartfilter_set_id ?: 1 ); ?> ); ?&gt;
				</code>

				<h4 style="margin: 1.25rem 0 0.4rem 0; font-size: 0.85rem; font-weight: 600; color: #1e293b;"><?php esc_html_e( 'Automatic Display Location', 's-s-r-filter' ); ?></h4>
				<p style="font-size: 0.8rem; color: #64748b; line-height: 1.5; margin: 0;"><?php esc_html_e( 'Select the Target Page / Location and custom Loop Grid (CSS Class or ID ) above to automatically display this filter set on your shop or category pages without needing shortcodes.', 's-s-r-filter' ); ?></p>
			</div>

			<!-- Pro Feature Quick Ad in Right Column -->
			<div class="smartfilter-card smartfilter-pro-sidebar-ad" style="margin-top: 1.25rem; padding: 1.25rem; background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%); color: #ffffff; border-radius: 12px; border: 1px solid rgba(255, 255, 255, 0.08);">
				<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.6rem;">
					<span class="smartfilter-badge-pro-gradient"><?php esc_html_e( 'PRO UPGRADE', 's-s-r-filter' ); ?></span>
					<span style="font-size: 0.72rem; color: #94a3b8; font-weight: 600;"><?php esc_html_e( 'Coming Soon', 's-s-r-filter' ); ?></span>
				</div>
				<h4 style="margin: 0 0 0.4rem 0; font-size: 0.95rem; font-weight: 700; color: #ffffff;"><?php esc_html_e( 'Boost Conversions by 35%', 's-s-r-filter' ); ?></h4>
				<p style="font-size: 0.775rem; color: #94a3b8; line-height: 1.45; margin: 0 0 0.85rem 0;">
					<?php esc_html_e( 'Upgrade to S.S.R. Filter Pro for high-speed indexing, custom loop grids, visual color swatches, and live shopper search analytics.', 's-s-r-filter' ); ?>
				</p>
				<button type="button" class="smartfilter-btn-admin smartfilter-btn-primary smartfilter-pro-coming-soon-btn" data-feature="<?php esc_attr_e( 'S.S.R. Filter Pro', 's-s-r-filter' ); ?>" style="width: 100%; justify-content: center; font-size: 0.825rem; padding: 0.6rem; cursor: pointer; border: none; background: #2563eb; color: #fff;">
					⚡ <?php esc_html_e( 'Unlock All Pro Features', 's-s-r-filter' ); ?>
				</button>
			</div>
		</div>

	</div>

</div>
