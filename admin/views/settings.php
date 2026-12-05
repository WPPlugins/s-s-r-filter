<?php
/**
 * Plugin Global Settings View
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smartfilter_settings   = get_option( 'smartfilter_settings', array() );
$smartfilter_accent     = $smartfilter_settings['theme_accent_color'] ?? '#2563eb';
$smartfilter_pagination = $smartfilter_settings['ajax_pagination'] ?? 'load_more';
?>

<div class="wrap smartfilter-admin-wrap">

	<header class="smartfilter-admin-header">
		<div class="smartfilter-header-left">
			<div class="smartfilter-brand-icon">
				<img src="<?php echo esc_url( SMARTFILTER_PLUGIN_URL . 'admin/images/ssr-logo.png' ); ?>" alt="S.S.R. Filter" style="width: 32px; height: 32px; max-width: 32px; max-height: 32px; object-fit: contain; display: block;">
			</div>
			<div>
				<h1><?php esc_html_e( 'Global Settings & Performance', 's-s-r-filter' ); ?></h1>
				<p class="smartfilter-header-desc"><?php esc_html_e( 'Fine-tune performance caching, URL synchronization, AJAX pagination, and branding.', 's-s-r-filter' ); ?></p>
			</div>
		</div>
	</header>

	<nav class="smartfilter-admin-nav">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-dashboard' ) ); ?>" class="smartfilter-nav-tab"><?php esc_html_e( 'Overview', 's-s-r-filter' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-builder' ) ); ?>" class="smartfilter-nav-tab"><?php esc_html_e( 'Filter Builder', 's-s-r-filter' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-templates' ) ); ?>" class="smartfilter-nav-tab smartfilter-pro-coming-soon-btn" data-feature="<?php esc_attr_e( 'Templates & Presets', 's-s-r-filter' ); ?>"><?php esc_html_e( 'Templates & Presets', 's-s-r-filter' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-analytics' ) ); ?>" class="smartfilter-nav-tab smartfilter-pro-coming-soon-btn" data-feature="<?php esc_attr_e( 'Analytics', 's-s-r-filter' ); ?>"><?php esc_html_e( 'Analytics', 's-s-r-filter' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-license' ) ); ?>" class="smartfilter-nav-tab smartfilter-pro-coming-soon-btn" data-feature="<?php esc_attr_e( 'License & Pricing', 's-s-r-filter' ); ?>"><?php esc_html_e( 'License & Pricing', 's-s-r-filter' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-settings' ) ); ?>" class="smartfilter-nav-tab active"><?php esc_html_e( 'Settings', 's-s-r-filter' ); ?></a>
	</nav>

	<form id="smartfilter-save-settings-form">
		<div class="smartfilter-card">
			<div class="smartfilter-card-header">
				<h2><?php esc_html_e( 'AJAX & URL Behavior', 's-s-r-filter' ); ?></h2>
			</div>

			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'URL Parameter Sync', 's-s-r-filter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="enable_url_hash" value="1" <?php checked( ! empty( $smartfilter_settings['enable_url_hash'] ) ); ?>>
							<?php esc_html_e( 'Sync active filter values to browser address bar with history.pushState (Sharable & Bookmarkable URLs )', 's-s-r-filter' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'SEO Friendly URLs', 's-s-r-filter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="seo_friendly_urls" value="1" <?php checked( ! empty( $smartfilter_settings['seo_friendly_urls'] ) ); ?>>
							<?php esc_html_e( 'Use clean, human-readable filter query parameters (e.g. ?filter_color=blue&min_price=500 )', 's-s-r-filter' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Scroll to Top', 's-s-r-filter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="scroll_to_top" value="1" <?php checked( ! empty( $smartfilter_settings['scroll_to_top'] ) ); ?>>
							<?php esc_html_e( 'Smoothly scroll the viewport back to the top of the product grid upon filter changes', 's-s-r-filter' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Default AJAX Pagination', 's-s-r-filter' ); ?></th>
					<td>
						<select name="ajax_pagination">
							<option value="load_more" <?php selected( $smartfilter_pagination, 'load_more' ); ?>><?php esc_html_e( 'Load More Button', 's-s-r-filter' ); ?></option>
							<option value="infinite_scroll" <?php selected( $smartfilter_pagination, 'infinite_scroll' ); ?>><?php esc_html_e( 'Infinite Scroll (Auto-load on scroll )', 's-s-r-filter' ); ?></option>
							<option value="pagination" <?php selected( $smartfilter_pagination, 'pagination' ); ?>><?php esc_html_e( 'Numeric Pagination (1, 2, 3... )', 's-s-r-filter' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Search Debounce Delay', 's-s-r-filter' ); ?></th>
					<td>
						<input type="number" name="debounce_delay" value="<?php echo esc_attr( $smartfilter_settings['debounce_delay'] ?? 300 ); ?>" style="width: 100px;"> ms
						<p class="description"><?php esc_html_e( 'Delay before executing AJAX live search while user is typing. Default: 300ms.', 's-s-r-filter' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="smartfilter-card">
			<div class="smartfilter-card-header">
				<h2><?php esc_html_e( 'Design & Styling System', 's-s-r-filter' ); ?></h2>
			</div>

			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Theme Accent Color', 's-s-r-filter' ); ?></th>
					<td>
						<input type="color" name="theme_accent_color" value="<?php echo esc_attr( $smartfilter_accent ); ?>" style="width: 60px; height: 36px; padding: 0; border: none; cursor: pointer;">
						<span style="margin-left: 10px; font-family: monospace;"><?php echo esc_html( $smartfilter_accent ); ?></span>
						<p class="description"><?php esc_html_e( 'Applied to checkboxes, range slider highlights, buttons, and active filter chips.', 's-s-r-filter' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Product Counts', 's-s-r-filter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="show_counts" value="1" <?php checked( ! empty( $smartfilter_settings['show_counts'] ) ); ?>>
							<?php esc_html_e( 'Show real-time matching product counts badge beside filter terms (e.g. Nike (24 ))', 's-s-r-filter' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Auto-Detect Loops', 's-s-r-filter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="auto_detect_loops" value="1" <?php checked( ! empty( $smartfilter_settings['auto_detect_loops'] ) ); ?>>
							<?php esc_html_e( 'Automatically detect WooCommerce shop loops, Elementor grids, and Gutenberg query loops without manual CSS selector', 's-s-r-filter' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Analytics Tracking', 's-s-r-filter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="analytics_enabled" value="1" <?php checked( ! empty( $smartfilter_settings['analytics_enabled'] ) ); ?>>
							<?php esc_html_e( 'Log filter clicks and search queries in local database for analytics dashboard', 's-s-r-filter' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<div style="margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #e2e8f0;">
				<button type="submit" class="smartfilter-btn-admin smartfilter-btn-primary">
					<span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save Global Settings', 's-s-r-filter' ); ?>
				</button>
			</div>
		</div>
	</form>

</div>
