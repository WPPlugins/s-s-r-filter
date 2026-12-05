<?php
/**
 * Dashboard Overview View for S.S.R. Filter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smartfilter_is_pro = smartfilter_is_pro();
$smartfilter_sets   = SmartFilter_DB::get_filter_sets();
$smartfilter_active_sets_count = 0;
if ( ! empty( $smartfilter_sets ) ) {
	foreach ( $smartfilter_sets as $smartfilter_s_item ) {
		if ( empty( $smartfilter_s_item->status ) || 'inactive' !== $smartfilter_s_item->status ) {
			$smartfilter_active_sets_count++;
		}
	}
}
$smartfilter_stats = class_exists( 'SmartFilter_Analytics' ) ? SmartFilter_Analytics::get_stats( 30 ) : array( 'total_interactions' => 0, 'top_filters' => array(), 'top_searches' => array(), 'zero_results' => array() );
$smartfilter_total_products = function_exists( 'wp_count_posts' ) ? ( wp_count_posts( 'product' )->publish ?? 0 ) : 0;

$smartfilter_tabs = apply_filters( 'smartfilter_admin_nav_tabs', array(
	'smartfilter-dashboard' => __( 'Overview', 's-s-r-filter' ),
	'smartfilter-builder'   => __( 'Filter Builder', 's-s-r-filter' ),
	'smartfilter-settings'  => __( 'Settings', 's-s-r-filter' ),
) );
?>

<div class="wrap smartfilter-admin-wrap">

	<!-- SaaS Header -->
	<header class="smartfilter-admin-header">
		<div class="smartfilter-header-left">
			<div class="smartfilter-brand-icon">
				<img src="<?php echo esc_url( SMARTFILTER_PLUGIN_URL . 'admin/images/ssr-logo.png' ); ?>" alt="S.S.R. Filter" style="width: 32px; height: 32px; max-width: 32px; max-height: 32px; object-fit: contain; display: block;">
			</div>
			<div>
				<h1>S.S.R. Filter <?php echo $smartfilter_is_pro ? '<span class="smartfilter-badge-pro">PRO ACTIVE</span>' : '<span class="smartfilter-badge-free">CORE FREE</span>'; ?></h1>
				<p class="smartfilter-header-desc"><?php esc_html_e( 'Enterprise AJAX Filtering Engine for WooCommerce & WordPress', 's-s-r-filter' ); ?></p>
			</div>
		</div>
		<div class="smartfilter-header-actions">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-builder&action=new' ) ); ?>" class="smartfilter-btn-admin smartfilter-btn-primary">
				<span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Create New Filter', 's-s-r-filter' ); ?>
			</a>
			<?php if ( ! $smartfilter_is_pro ) : ?>
				<button type="button" class="smartfilter-btn-admin smartfilter-btn-success smartfilter-pro-coming-soon-btn" data-feature="S.S.R. Filter Pro">
					⚡ <?php esc_html_e( 'Activate S.S.R. Filter Pro', 's-s-r-filter' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</header>

	<!-- Navigation Tabs -->
	<nav class="smartfilter-admin-nav">
		<?php foreach ( $smartfilter_tabs as $smartfilter_tab_key => $smartfilter_tab_title ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $smartfilter_tab_key ) ); ?>" class="smartfilter-nav-tab <?php echo ( 'smartfilter-dashboard' === $smartfilter_tab_key ) ? 'active' : ''; ?>">
				<?php echo esc_html( $smartfilter_tab_title ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<?php if ( ! $smartfilter_is_pro ) : ?>
		<!-- Pro Upsell Feature Showcase Banner -->
		<div class="smartfilter-card" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #fff; padding: 1.75rem; border: none; margin-bottom: 1.5rem;">
			<div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
				<div>
					<div style="display: inline-block; background: rgba(59, 130, 246, 0.2); border: 1px solid #3b82f6; border-radius: 999px; padding: 3px 12px; font-size: 0.75rem; font-weight: 700; color: #60a5fa; text-transform: uppercase; margin-bottom: 0.5rem;">
						⚡ <?php esc_html_e( 'UPGRADE AVAILABLE', 's-s-r-filter' ); ?>
					</div>
					<h2 style="color: #fff; margin: 0 0 0.5rem 0; font-size: 1.35rem; font-weight: 700;">
						<?php esc_html_e( 'Unlock Full Power with S.S.R. Filter Pro', 's-s-r-filter' ); ?>
					</h2>
					<p style="color: #94a3b8; margin: 0; font-size: 0.95rem; max-width: 650px; line-height: 1.5;">
						<?php esc_html_e( 'Shift your store into high gear. S.S.R. Filter Pro brings interactive Color & Size Swatches, the SSR Loop Grid widget (Elementor Loop Grid alternative), ACF Custom Meta filtering, live Shopper Analytics, and 1-Click Amazon/Flipkart presets.', 's-s-r-filter' ); ?>
					</p>
					<div style="display: flex; flex-wrap: wrap; gap: 1.25rem; margin-top: 1rem; font-size: 0.85rem; color: #cbd5e1;">
						<span>✓ <?php esc_html_e( 'Visual Color & Size Swatches', 's-s-r-filter' ); ?></span>
						<span>✓ <?php esc_html_e( 'SSR Loop Grid Widget', 's-s-r-filter' ); ?></span>
						<span>✓ <?php esc_html_e( 'ACF & Custom Fields', 's-s-r-filter' ); ?></span>
						<span>✓ <?php esc_html_e( 'Live Shopper Analytics', 's-s-r-filter' ); ?></span>
						<span>✓ <?php esc_html_e( 'Archive Auto Rules', 's-s-r-filter' ); ?></span>
					</div>
				</div>
				<div>
					<?php
					$smartfilter_has_landing = file_exists( SMARTFILTER_PLUGIN_PATH . 'landing/index.html' );
					$smartfilter_landing_url = $smartfilter_has_landing ? ( SMARTFILTER_PLUGIN_URL . 'landing/index.html' ) : admin_url( 'admin.php?page=smartfilter-builder' );
					?>
					<a href="<?php echo esc_url( $smartfilter_landing_url ); ?>" <?php echo $smartfilter_has_landing ? 'target="_blank" rel="noopener noreferrer"' : ''; ?> class="smartfilter-btn-admin smartfilter-btn-primary" style="background: #2563eb; padding: 0.75rem 1.5rem; font-size: 0.95rem; font-weight: 600; box-shadow: 0 10px 15px -3px rgba(37, 99, 235, 0.4); cursor: pointer; border: none; color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
						<?php echo $smartfilter_has_landing ? esc_html__( 'Explore S.S.R. Filter Pro Landing Page →', 's-s-r-filter' ) : esc_html__( 'Configure Filters →', 's-s-r-filter' ); ?>
					</a>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<!-- Key Metrics Stats Grid -->
	<div class="smartfilter-grid-3">
		<div class="smartfilter-stat-card">
			<div class="smartfilter-stat-icon">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
			</div>
			<div class="smartfilter-stat-info">
				<h3><?php esc_html_e( '30-Day Interactions', 's-s-r-filter' ); ?></h3>
				<div class="smartfilter-stat-val"><?php echo esc_html( number_format_i18n( $smartfilter_stats['total_interactions'] ?? 0 ) ); ?></div>
			</div>
		</div>

		<div class="smartfilter-stat-card">
			<div class="smartfilter-stat-icon" style="background:#fef3c7; color:#d97706;">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon></svg>
			</div>
			<div class="smartfilter-stat-info">
				<h3><?php esc_html_e( 'Active Filter Sets', 's-s-r-filter' ); ?></h3>
				<div class="smartfilter-stat-val smartfilter-active-sets-counter"><?php echo (int) $smartfilter_active_sets_count; ?></div>
			</div>
		</div>

		<div class="smartfilter-stat-card">
			<div class="smartfilter-stat-icon" style="background:#dcfce7; color:#15803d;">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
			</div>
			<div class="smartfilter-stat-info">
				<h3><?php esc_html_e( 'Catalog Size', 's-s-r-filter' ); ?></h3>
				<div class="smartfilter-stat-val"><?php echo esc_html( number_format_i18n( $smartfilter_total_products ) ); ?></div>
			</div>
		</div>
	</div>

	<!-- High Performance Indexer Card (100k+ products) -->
	<div class="smartfilter-card">
		<div class="smartfilter-card-header">
			<div>
				<h2><?php esc_html_e( 'Ultra-Fast Facet Indexer (100k+ Products )', 's-s-r-filter' ); ?></h2>
				<p style="margin: 4px 0 0 0; color: #64748b; font-size: 0.9rem;">
					<?php esc_html_e( 'Pre-indexes product attributes, prices, categories, and custom fields into optimized database tables for sub-100ms AJAX queries.', 's-s-r-filter' ); ?>
				</p>
			</div>
			<button type="button" id="smartfilter-start-indexing-btn" class="smartfilter-btn-admin smartfilter-btn-secondary">
				<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Re-Index Catalog Now', 's-s-r-filter' ); ?>
			</button>
		</div>

		<div class="smartfilter-progress-bar-wrap">
			<div class="smartfilter-progress-bar-fill"></div>
		</div>
		<p class="smartfilter-indexer-status-text" style="font-size:0.875rem; color:#64748b; margin:0;"></p>
	</div>

	<!-- Saved Filter Sets Table -->
	<div class="smartfilter-card">
		<div class="smartfilter-card-header">
			<h2><?php esc_html_e( 'Your Filter Sets', 's-s-r-filter' ); ?></h2>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-builder&action=new' ) ); ?>" class="smartfilter-btn-admin smartfilter-btn-primary">
				+ <?php esc_html_e( 'New Filter Set', 's-s-r-filter' ); ?>
			</a>
		</div>

		<?php if ( empty( $smartfilter_sets ) ) : ?>
			<div style="text-align: center; padding: 2rem;">
				<p style="color: #64748b;"><?php esc_html_e( 'No filter sets created yet. Create a new filter set to get started.', 's-s-r-filter' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-builder' ) ); ?>" class="smartfilter-btn-admin smartfilter-btn-secondary">
					<?php esc_html_e( 'Open Filter Builder', 's-s-r-filter' ); ?>
				</a>
			</div>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped smartfilter-sets-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Filter Title', 's-s-r-filter' ); ?></th>
						<th style="width: 120px;"><?php esc_html_e( 'Layout', 's-s-r-filter' ); ?></th>
						<th style="width: 170px;"><?php esc_html_e( 'Shortcode', 's-s-r-filter' ); ?></th>
						<th style="width: 130px;"><?php esc_html_e( 'Status', 's-s-r-filter' ); ?></th>
						<th style="width: 220px;"><?php esc_html_e( 'Actions', 's-s-r-filter' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $smartfilter_sets as $smartfilter_set ) : 
						$smartfilter_is_active = ( empty( $smartfilter_set->status ) || 'inactive' !== $smartfilter_set->status );
					?>
						<tr data-id="<?php echo esc_attr( $smartfilter_set->id ); ?>" class="<?php echo $smartfilter_is_active ? 'smartfilter-row-active' : 'smartfilter-row-inactive'; ?>">
							<td>
								<strong><a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-builder&id=' . $smartfilter_set->id ) ); ?>"><?php echo esc_html( $smartfilter_set->title ); ?></a></strong>
							</td>
							<td><code><?php echo esc_html( ucfirst( $smartfilter_set->layout ) ); ?></code></td>
							<td><code>[ssrfilter id="<?php echo esc_attr( $smartfilter_set->id ); ?>"]</code></td>
							<td class="smartfilter-status-cell">
								<?php if ( $smartfilter_is_active ) : ?>
									<span class="smartfilter-status-pill smartfilter-status-active">
										<span class="smartfilter-status-dot"></span> <?php esc_html_e( 'Active', 's-s-r-filter' ); ?>
									</span>
								<?php else : ?>
									<span class="smartfilter-status-pill smartfilter-status-inactive">
										<span class="smartfilter-status-dot"></span> <?php esc_html_e( 'Deactivated', 's-s-r-filter' ); ?>
									</span>
								<?php endif; ?>
							</td>
							<td class="smartfilter-actions-cell" style="white-space: nowrap;">
								<button type="button" 
									class="button button-small smartfilter-toggle-status-btn <?php echo $smartfilter_is_active ? 'smartfilter-btn-deactivate' : 'smartfilter-btn-activate button-primary'; ?>" 
									data-id="<?php echo esc_attr( $smartfilter_set->id ); ?>" 
									data-status="<?php echo esc_attr( $smartfilter_is_active ? 'active' : 'inactive' ); ?>"
									title="<?php echo esc_attr( $smartfilter_is_active ? __( 'Click to deactivate this filter set', 's-s-r-filter' ) : __( 'Click to activate this filter set', 's-s-r-filter' ) ); ?>">
									<span class="dashicons <?php echo $smartfilter_is_active ? 'dashicons-hidden' : 'dashicons-visibility'; ?>" style="font-size: 14px; width: 14px; height: 14px; line-height: 1.4; vertical-align: middle; margin-right: 2px;"></span>
									<span class="smartfilter-btn-label"><?php echo esc_html( $smartfilter_is_active ? __( 'Deactivate', 's-s-r-filter' ) : __( 'Activate', 's-s-r-filter' ) ); ?></span>
								</button>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartfilter-builder&id=' . $smartfilter_set->id ) ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 's-s-r-filter' ); ?></a>
								<button type="button" class="button button-small button-link-delete smartfilter-delete-set-btn" data-id="<?php echo esc_attr( $smartfilter_set->id ); ?>"><?php esc_html_e( 'Delete', 's-s-r-filter' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

</div>
