=== S.S.R. Filter ===
Contributors: saikat931
Tags: woocommerce, product filter, ajax filter, price slider, search
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ultra-fast AJAX product filter for WooCommerce. Filter products by category accordions, dual price slider, ratings, and live search autocomplete.

== Description ==

**S.S.R. Filter** is an ultra-fast, lightweight AJAX product filter plugin designed specifically for WooCommerce stores. It allows shoppers to effortlessly filter products by category, price, review ratings, stock availability, and on-sale status without page reloads.

### Free Features:
* **Instant AJAX or Apply Button Mode**: Choose between instant filtering on selection or a dedicated "Apply Filters" button with a live pending count.
* **Dual Price Range Slider**: Dual-handle interactive price slider with real-time numeric inputs and clickable track.
* **Category & Taxonomy Filters**: Multi-select checkboxes, radios, dropdowns, and collapsible hierarchical accordions with in-filter search.
* **Live Product Search Autocomplete**: Instant search dropdown with thumbnail previews and live price display.
* **Off-Canvas Slide Drawer & Sidebar Layouts**: Mobile-optimized slide-in drawer and desktop accordion sidebar.
* **Customer Reviews Rating Filter**: 1★ to 5★ star rating selector.
* **Stock & Sale Filters**: Clean In Stock / Out of Stock checkboxes and On Sale discount toggle.
* **Active Filter Chips & Reset**: Dismiss individual filters with one click or reset the entire catalog.
* **Universal Compatibility**: Works out of the box with classic WooCommerce shop pages, Elementor, and Gutenberg block themes.
* **SEO-Friendly URLs**: Sharable and bookmarkable filtered URLs with browser back/forward history support.

== Installation ==

1. Upload the `s-s-r-filter` folder to the `/wp-content/plugins/` directory, or install directly through the WordPress Plugins dashboard.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Navigate to **S.S.R. Filter** in your WordPress dashboard to configure your filter sets.

== Frequently Asked Questions ==

= Does it work with Elementor? =
Yes, S.S.R. Filter comes with native Elementor widget support as well as universal shortcode and Gutenberg block compatibility.

= Can I use it without WooCommerce? =
While optimized specifically for WooCommerce product archives, S.S.R. Filter can also filter standard WordPress custom post types.

= Where can I place the filter on my site? =
You can display filters using the `[ssrfilter id="1"]` shortcode, via Gutenberg block, Elementor widget, or auto-display on shop and archive pages via Display Rules.

== Shortcodes ==

* `[ssrfilter id="1"]` - Display filter set #1.
* `[ssrfilter slug="filter-1"]` - Display filter set by slug.
* `[ssrfilter_chips]` - Standalone active filter chips bar.
* `[ssrfilter_count]` - Standalone result count badge.
* `[ssrfilter_sort]` - Standalone sorting dropdown.
* `[ssrfilter_search]` - Standalone live search autocomplete bar.
* `[ssrfilter_mobile_button]` - Standalone floating mobile filter trigger.

== Changelog ==

= 1.0.1 =
* Fixed fatal error when WooCommerce is not installed or deactivated on archive and blog pages.
* Hardened input sanitization, schema validation, output escaping, and AJAX post-type/taxonomy/meta boundaries.
* Enqueued frontend styles and scripts conditionally only where filter sets, shortcodes, or blocks are active.
* Moved remaining inline admin JavaScript into external enqueued script and added contextual admin notice when WooCommerce is inactive.

= 1.0.0 =
* Initial public release on WordPress.org.
* Fast faceted indexing for WooCommerce product catalog.
* Off-canvas drawer and classic sidebar layouts.
* Dual-handle price slider, taxonomy accordions, and autocomplete search.
