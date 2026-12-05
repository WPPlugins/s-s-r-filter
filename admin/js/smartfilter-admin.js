/**
 * SmartFilter Pro - Admin Interactive Logic & Builder Engine
 */

(function($) {
  'use strict';

  $(document).ready(function() {

    const i18n = (window.smartfilter_admin_params && window.smartfilter_admin_params.i18n) ? window.smartfilter_admin_params.i18n : {};

    function escapeHtml(str) {
      return String(str === null || str === undefined ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    // Helper: Show Toast Notification
    function showToast(message, type) {
      $('.smartfilter-toast').remove();
      const toastClass = (type === 'pro') ? 'smartfilter-toast smartfilter-toast-pro' : 'smartfilter-toast';
      const $toast = $('<div>').addClass(toastClass);
      if (type === 'pro' && message && typeof message === 'object' && message.jquery) {
        $toast.append(message);
      } else {
        $toast.text(String(message || ''));
      }
      $('body').append($toast);
      setTimeout(function() {
        $toast.fadeOut(400, function() { $(this).remove(); });
      }, 3500);
    }

    function showComingSoonToast(featureTitle) {
      const title = featureTitle ? String(featureTitle) : 'S.S.R. Filter Pro';
      const $wrap = $('<div>').css({ display: 'flex', alignItems: 'center', gap: '12px' });
      const $badge = $('<span>').text('PRO').css({
        background: 'linear-gradient(135deg, #f59e0b, #d97706)',
        color: '#fff',
        fontSize: '10px',
        fontWeight: '800',
        padding: '3px 8px',
        borderRadius: '5px',
        letterSpacing: '0.5px'
      });
      const $body = $('<div>');
      const $head = $('<div>').text('⚡ ' + (i18n.coming_soon || 'Coming Soon!')).css({
        fontWeight: '700',
        fontSize: '13px',
        color: '#ffffff',
        display: 'flex',
        alignItems: 'center',
        gap: '5px'
      });
      const $sub = $('<div>').css({ fontSize: '12px', color: '#cbd5e1', marginTop: '2px' })
        .append($('<strong>').text(title))
        .append(document.createTextNode(' will be available in the upcoming S.S.R. Filter Pro release.'));
      $body.append($head, $sub);
      $wrap.append($badge, $body);
      showToast($wrap, 'pro');
    }

    // Modal Popup for Coming Soon features
    function showComingSoonPopup(featureTitle) {
      const title = featureTitle ? String(featureTitle).slice(0, 80) : 'S.S.R. Filter Pro';
      const safeTitle = escapeHtml(title);

      let descHtml = `<strong>${safeTitle}</strong> is currently under active development and will be available in the upcoming S.S.R. Filter Pro release.`;
      let icon = '⚡';

      if (title.indexOf('Template') !== -1 || title.indexOf('Preset') !== -1) {
        icon = '🎨';
        descHtml = 'Ready-to-use filter layouts (Amazon, Flipkart, Nike styles) and 1-click presets will be available in the upcoming <strong>S.S.R. Filter Pro</strong> release.';
      } else if (title.indexOf('Analytic') !== -1) {
        icon = '📊';
        descHtml = 'Real-time search keyword tracking, filter interaction rates, zero-result queries, and shopper insights will be available in the upcoming <strong>S.S.R. Filter Pro</strong> release.';
      } else if (title.indexOf('License') !== -1 || title.indexOf('Pricing') !== -1) {
        icon = '🔑';
        descHtml = 'License key activation, automatic background updates, and flexible single-site & agency pricing plans will be available in the upcoming <strong>S.S.R. Filter Pro</strong> release.';
      }

      $('#smartfilter-coming-soon-modal').remove();

      const modalHtml = `
        <div class="smartfilter-modal-overlay" id="smartfilter-coming-soon-modal">
          <div class="smartfilter-modal-card">
            <button type="button" class="smartfilter-modal-close" aria-label="Close">&times;</button>
            <div class="smartfilter-modal-icon-wrap">${icon}</div>
            <div class="smartfilter-modal-badge">⚡ S.S.R. FILTER PRO</div>
            <h3 class="smartfilter-modal-title">${safeTitle}</h3>
            <div class="smartfilter-modal-subtitle">${escapeHtml(i18n.coming_soon || 'Coming Soon!')}</div>
            <p class="smartfilter-modal-desc">${descHtml}</p>
            <button type="button" class="smartfilter-modal-btn">${escapeHtml(i18n.got_it || 'Got It')}</button>
          </div>
        </div>
      `;

      $('body').append(modalHtml);

      // Close handlers
      $('#smartfilter-coming-soon-modal .smartfilter-modal-close, #smartfilter-coming-soon-modal .smartfilter-modal-btn').on('click', function(e) {
        e.preventDefault();
        closeModal();
      });

      $('#smartfilter-coming-soon-modal').on('click', function(e) {
        if ($(e.target).hasClass('smartfilter-modal-overlay')) {
          closeModal();
        }
      });

      $(document).on('keydown.sfModal', function(e) {
        if (e.key === 'Escape' || e.keyCode === 27) {
          closeModal();
        }
      });

      function closeModal() {
        $(document).off('keydown.sfModal');
        const $modal = $('#smartfilter-coming-soon-modal');
        $modal.fadeOut(180, function() {
          $(this).remove();
        });
      }
    }

    // Check if redirected from a direct URL to a Coming Soon page
    try {
      const urlParams = new URLSearchParams(window.location.search);
      const sfComingSoon = urlParams.get('sf_coming_soon');
      if (sfComingSoon) {
        showComingSoonPopup(sfComingSoon);
        if (window.history && window.history.replaceState) {
          urlParams.delete('sf_coming_soon');
          const cleanQuery = urlParams.toString();
          const cleanUrl = window.location.pathname + (cleanQuery ? '?' + cleanQuery : '');
          window.history.replaceState({}, document.title, cleanUrl);
        }
      }
    } catch (err) {}

    // Global Pro Click Handler: Triggers Coming Soon Notification / Popup
    $(document).on('click', '.smartfilter-pro-coming-soon-btn, .smartfilter-badge-pro-inline, .smartfilter-badge-pro, a[href*="page=smartfilter-templates"], a[href*="page=smartfilter-analytics"], a[href*="page=smartfilter-license"]', function(e) {
      e.preventDefault();
      e.stopPropagation();
      const feature = $(this).data('feature') || $(this).closest('.smartfilter-element-pill').data('title') || $(this).text().trim() || 'S.S.R. Filter Pro';
      showComingSoonPopup(feature);
    });

    // ==========================================
    // 1. FILTER BUILDER CANVAS
    // ==========================================

    // Add Element to Builder Canvas
    $('.smartfilter-element-pill').on('click', function(e) {
      const type = $(this).data('type');
      const title = $(this).data('title');
      const isPro = $(this).data('pro');

      if (isPro && (!window.smartfilter_admin_params || !window.smartfilter_admin_params.is_pro)) {
        e.preventDefault();
        showComingSoonToast(title);
        return;
      }

      addElementRow(type, title);
    });

    function addElementRow(type, title, existingData) {
      existingData = existingData || {};
      const isTaxonomy = ['taxonomy', 'category', 'checkbox', 'dropdown', 'radio'].includes(type);
      const tax = existingData.taxonomy || (type === 'color_swatch' ? 'pa_color' : (type === 'size_swatch' ? 'pa_size' : 'product_cat'));
      const itemTitle = existingData.title || title;
      const displayMode = existingData.display_mode || (type === 'dropdown' ? 'dropdown' : (type === 'radio' ? 'radio' : (type === 'accordion' ? 'accordion' : 'checkbox')));

      const isCollapsed = existingData.collapsed === true || existingData.collapsed === 'true' || existingData.collapsed === 1 || existingData.collapsed === '1';
      const isSearchable = existingData.searchable === true || existingData.searchable === 'true' || existingData.searchable === 1 || existingData.searchable === '1';

      // Build taxonomy select options
      let taxOptions = '';
      let taxMatched = false;
      const taxList = (window.smartfilter_admin_params && window.smartfilter_admin_params.taxonomies && window.smartfilter_admin_params.taxonomies.length)
        ? window.smartfilter_admin_params.taxonomies
        : [
            { name: 'product_cat', label: 'Product Categories' },
            { name: 'product_tag', label: 'Product Tags' },
            { name: 'product_brand', label: 'Product Brand' }
          ];

      taxList.forEach(function(t) {
        const sel = (t.name === tax) ? 'selected' : '';
        if (sel) taxMatched = true;
        taxOptions += `<option value="${escapeHtml(t.name)}" ${sel}>${escapeHtml(t.label)} (${escapeHtml(t.name)})</option>`;
      });

      // Preserve taxonomy if custom and not in default list
      if (tax && !taxMatched && (isTaxonomy || ['color_swatch', 'size_swatch'].includes(type))) {
        taxOptions = `<option value="${escapeHtml(tax)}" selected>${escapeHtml(tax)}</option>` + taxOptions;
      }

      const safeType = escapeHtml(type);
      const safeTitle = escapeHtml(itemTitle);
      const safeMeta = escapeHtml(existingData.meta_key || '');
      const badgeLabel = escapeHtml((type === 'taxonomy' || isTaxonomy) ? 'TAXONOMY' : (type === 'meta_field' ? 'CUSTOM META' : String(type).replace(/_/g, ' ').toUpperCase()));

      const rowHtml = `
        <div class="smartfilter-builder-row" data-type="${safeType}">
          <div class="smartfilter-builder-row-header">
            <div class="smartfilter-builder-row-title">
              <span class="dashicons dashicons-menu" style="cursor: grab;"></span>
              <input type="text" class="regular-text row-title-input" value="${safeTitle}" placeholder="Filter Title">
              <span class="smartfilter-badge-free">${badgeLabel}</span>
            </div>
            <div class="smartfilter-builder-row-actions">
              <button type="button" class="smartfilter-builder-btn-icon row-remove-btn" title="Remove">✕</button>
            </div>
          </div>
          <div class="smartfilter-builder-row-settings">
            ${(isTaxonomy || ['color_swatch', 'size_swatch'].includes(type)) ? `
              <div>
                <label>Data Taxonomy Source:</label>
                <select class="row-taxonomy-select">${taxOptions}</select>
              </div>
            ` : ''}
            ${type === 'meta_field' ? `
              <div>
                <label>Custom Meta Key / ACF Field Name:</label>
                <input type="text" class="regular-text row-meta-key-input" value="${safeMeta}" placeholder="e.g. _custom_field_key">
              </div>
            ` : ''}
            ${isTaxonomy ? `
              <div>
                <label>Display Format / Option:</label>
                <select class="row-display-mode-select">
                  <option value="checkbox" ${displayMode === 'checkbox' ? 'selected' : ''}>Checkbox List</option>
                  <option value="accordion" ${displayMode === 'accordion' ? 'selected' : ''}>Accordion (Hierarchical Collapsible)</option>
                  <option value="dropdown" ${displayMode === 'dropdown' ? 'selected' : ''}>Dropdown Select</option>
                  <option value="radio" ${displayMode === 'radio' ? 'selected' : ''}>Radio Buttons</option>
                </select>
              </div>
            ` : ''}
            <div class="row-collapsed-wrap" style="${displayMode === 'accordion' ? '' : 'display: none;'}">
              <label>Initial State:</label>
              <select class="row-collapsed-select">
                <option value="0" ${isCollapsed ? '' : 'selected'}>Expanded</option>
                <option value="1" ${isCollapsed ? 'selected' : ''}>Collapsed Block</option>
              </select>
            </div>
            ${isTaxonomy ? `
              <div class="row-searchable-wrap" style="${(displayMode === 'checkbox' || displayMode === 'accordion') ? '' : 'display: none;'}">
                <label><input type="checkbox" class="row-searchable-cb" ${isSearchable ? 'checked' : ''}> Enable Search Within Options</label>
              </div>
            ` : ''}
          </div>
        </div>
      `;

      $('.smartfilter-active-elements-wrap').append(rowHtml);
    }

    function getBuilderItems() {
      if (window.smartfilter_builder_data && Array.isArray(window.smartfilter_builder_data.items)) {
        return window.smartfilter_builder_data.items;
      }
      if (window.smartfilter_admin_params && Array.isArray(window.smartfilter_admin_params.items)) {
        return window.smartfilter_admin_params.items;
      }
      return [];
    }

    // Function to render items from config / admin_params if not already in DOM
    function renderExistingItems(force) {
      const $wrap = $('.smartfilter-active-elements-wrap');
      if (!$wrap.length) return;
      
      // If server already rendered items and we are not forcing a re-render, don't duplicate
      if (!force && $wrap.find('.smartfilter-builder-row').length > 0) {
        return;
      }

      const items = getBuilderItems();

      if (Array.isArray(items) && items.length > 0) {
        $wrap.empty();
        items.forEach(function(item) {
          if (item && item.type) {
            addElementRow(item.type, item.title, item);
          }
        });
      }
    }

    // Expose globally for pre-population
    window.smartfilterAddElementRow = addElementRow;
    window.smartfilterRenderItems = renderExistingItems;

    // Immediately render active canvas items
    renderExistingItems();

    // Enable drag & drop sortable reordering if available
    if ($.fn.sortable) {
      $('.smartfilter-active-elements-wrap').sortable({
        handle: '.dashicons-menu',
        placeholder: 'smartfilter-builder-row-placeholder',
        cursor: 'move',
        opacity: 0.8
      });
    }

    // Toggle options visibility based on display format selection
    $(document).on('change', '.row-display-mode-select', function() {
      const mode = $(this).val();
      const $row = $(this).closest('.smartfilter-builder-row');
      if (mode === 'dropdown') {
        $row.find('.row-searchable-wrap').hide();
        $row.find('.row-collapsed-wrap').hide();
      } else if (mode === 'accordion') {
        $row.find('.row-searchable-wrap').show();
        $row.find('.row-collapsed-wrap').show();
      } else if (mode === 'checkbox') {
        $row.find('.row-searchable-wrap').show();
        $row.find('.row-collapsed-wrap').hide();
      } else {
        $row.find('.row-searchable-wrap').hide();
        $row.find('.row-collapsed-wrap').hide();
      }
    });

    // Remove row
    $(document).on('click', '.row-remove-btn', function() {
      $(this).closest('.smartfilter-builder-row').remove();
    });

      $('#sf_shortcode_val').on('click', function() {
        this.select();
      });

      $('#sf_copy_shortcode_btn').on('click', function() {
        const $copyBtn = $(this);
        const inputEl = document.getElementById('sf_shortcode_val');
        if (!inputEl) return;

        const onCopied = () => {
          $copyBtn.text(i18n.copied || '✓ Copied!');
          setTimeout(() => $copyBtn.text(i18n.copy || 'Copy'), 2000);
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(inputEl.value).then(onCopied).catch(() => {
            inputEl.select();
            document.execCommand('copy');
            onCopied();
          });
        } else {
          inputEl.select();
          document.execCommand('copy');
          onCopied();
        }
      });

      // Save Filter Set
    $('#smartfilter-save-set-btn').on('click', function(e) {
      e.preventDefault();
      const $btn = $(this);
      $btn.prop('disabled', true).text(i18n.saving || 'Saving...');

      const items = [];
      $('.smartfilter-builder-row').each(function() {
        const type = $(this).data('type');
        const title = $(this).find('.row-title-input').val();
        const tax = $(this).find('.row-taxonomy-select').val();
        const displayMode = $(this).find('.row-display-mode-select').val() || (type === 'dropdown' ? 'dropdown' : 'checkbox');
        const collapsed = (displayMode === 'accordion') ? ($(this).find('.row-collapsed-select').val() === '1') : false;
        const searchable = $(this).find('.row-searchable-cb').is(':checked');
        const metaKey = $(this).find('.row-meta-key-input').val() || '';

        items.push({
          type: type,
          title: title,
          taxonomy: tax,
          display_mode: displayMode,
          collapsed: collapsed,
          searchable: searchable,
          meta_key: metaKey
        });
      });

      const currentLayout = $('#sf_set_layout').val() || 'sidebar';
      const isSidebarLayout = currentLayout === 'sidebar';
      const isDrawer = currentLayout === 'off_canvas';
      const defaultWidth = isDrawer ? '360px' : (isSidebarLayout ? '280px' : '100%');

      const rawTitle = ($('#sf_set_title').val() || '').trim();
      const finalTitle = (rawTitle && rawTitle !== 'Untitled Filter') ? rawTitle : 'Filter 1';

      const filterData = {
        id: $('#sf_set_id').val() || 0,
        title: finalTitle,
        layout: currentLayout,
        post_types: [$('#sf_set_post_type').val() || 'product'],
        config: {
          target_loop: ($('#sf_set_target_loop').val() || '').trim(),
          sidebar_position: $('#sf_set_sidebar_position').val() || 'left',
          container_width: ($('#sf_set_container_width').val() || defaultWidth).trim(),
          filter_mode: $('#sf_set_filter_mode').val() || 'auto',
          apply_button_text: ($('#sf_set_apply_button_text').val() || 'Apply Filters').trim(),
          items: items
        },
        rules: {
          location: $('#sf_set_rule_location').val() || 'all',
          categories: $('#sf_set_rule_categories').val() || [],
          pages: $('#sf_set_rule_pages').val() || [],
          devices: $('#sf_set_rule_devices').val() || 'all',
          target_loop: ($('#sf_set_target_loop').val() || '').trim()
        }
      };

      $.post(window.smartfilter_admin_params.ajax_url, {
        action: 'smartfilter_save_set',
        nonce: window.smartfilter_admin_params.admin_nonce,
        filter_data: filterData
      }, function(res) {
        $btn.prop('disabled', false).text(i18n.save_filter_set || 'Save Filter Set');
        if (res && res.success) {
          showToast(res.data.message);
          if (res.data.id) {
            $('#sf_set_id').val(res.data.id);
            if (window.smartfilter_admin_params) {
              window.smartfilter_admin_params.items = items;
              window.smartfilter_admin_params.setId = res.data.id;
            }
            // Update shortcode input and template call snippets on the page
            $('input[value*="ssrfilter id="], input[value*="smartfilter id="]').val('[ssrfilter id="' + res.data.id + '"]');
            $('code').each(function() {
              if ($(this).text().indexOf('render_filter_set') !== -1) {
                $(this).text('<?php SmartFilter_Public::render_filter_set( ' + res.data.id + ' ); ?>');
              }
            });
            // Update URL without reload so refreshing or reopening tab keeps the saved set
            if (window.history && window.history.replaceState) {
              const currentUrl = new URL(window.location.href);
              currentUrl.searchParams.set('id', res.data.id);
              currentUrl.searchParams.delete('action');
              window.history.replaceState({ id: res.data.id }, '', currentUrl.toString());
            }
          }
        } else {
          alert((res && res.data && res.data.message) ? res.data.message : (i18n.save_error || 'Error saving filter'));
        }
      }).fail(function() {
        $btn.prop('disabled', false).text(i18n.save_filter_set || 'Save Filter Set');
        alert(i18n.save_error || 'Error saving filter');
      });
    });

    // Builder Location toggle
    $('#sf_set_rule_location').on('change', function() {
      const loc = $(this).val();
      $('#sf_rule_cats_wrap').toggle(loc === 'product_cat');
      $('#sf_rule_pages_wrap').toggle(loc === 'specific_pages');
    });

    // Modern Search, Select & Enter Multi-Tag Component
    function initTagMultiSelect(containerId, selectId) {
      const $container = $('#' + containerId);
      if (!$container.length) return;

      const $select = $('#' + selectId);
      const $tagList = $container.find('.sf-tag-list');
      const $input = $container.find('.sf-tag-input');
      const $suggestions = $container.find('.sf-tag-suggestions');

      function getAllOptions() {
        const options = [];
        $select.find('option').each(function() {
          options.push({
            value: $(this).val(),
            text: $(this).text().trim(),
            selected: $(this).is(':selected')
          });
        });
        return options;
      }

      function renderTags() {
        $tagList.find('.sf-tag-pill').remove();
        $select.find('option:selected').each(function() {
          const val = $(this).val();
          const text = $(this).text().trim();
          const $pill = $('<span>').addClass('sf-tag-pill').attr('data-value', val)
            .append($('<span>').text(text))
            .append($('<button type="button" class="sf-tag-remove" aria-label="Remove">&times;</button>'));
          $pill.insertBefore($input);
        });
      }

      let activeIndex = -1;

      function renderSuggestions(query) {
        query = (query || '').toLowerCase().trim();
        const options = getAllOptions();
        const unselected = options.filter(opt => !opt.selected);
        const filtered = query
          ? unselected.filter(opt => opt.text.toLowerCase().indexOf(query) !== -1)
          : unselected;

        $suggestions.empty();
        activeIndex = -1;

        if (filtered.length === 0) {
          $suggestions.append($('<div class="sf-tag-suggestion-empty">').text('No matching options found'));
          $suggestions.show();
          return;
        }

        filtered.slice(0, 20).forEach((item) => {
          const $item = $('<div>').addClass('sf-tag-suggestion-item').attr('data-value', item.value)
            .append($('<span>').text(item.text))
            .append($('<span>').css({ fontSize: '0.725rem', color: '#94a3b8' }).text('+ Add'));
          $suggestions.append($item);
        });

        $suggestions.show();
      }

      function addValue(val) {
        if (!val) return;
        $select.find('option').filter(function() { return this.value === String(val); }).prop('selected', true);
        $select.trigger('change');
        renderTags();
        $input.val('');
        $suggestions.hide();
        $input.focus();
      }

      function removeValue(val) {
        $select.find('option').filter(function() { return this.value === String(val); }).prop('selected', false);
        $select.trigger('change');
        renderTags();
        $input.focus();
      }

      // Initial tag render
      renderTags();

      // Focus input on taglist click
      $tagList.on('click', function(e) {
        if (!$(e.target).closest('.sf-tag-pill').length) {
          $input.focus();
          renderSuggestions($input.val());
        }
      });

      // Remove pill click
      $tagList.on('click', '.sf-tag-remove', function(e) {
        e.stopPropagation();
        const val = $(this).closest('.sf-tag-pill').attr('data-value');
        removeValue(val);
      });

      // Input events
      $input.on('focus input', function() {
        renderSuggestions($(this).val());
      });

      $input.on('keydown', function(e) {
        const items = $suggestions.find('.sf-tag-suggestion-item');

        if (e.key === 'ArrowDown') {
          e.preventDefault();
          if (items.length) {
            activeIndex = (activeIndex + 1) % items.length;
            items.removeClass('active');
            items.eq(activeIndex).addClass('active');
            if (items.eq(activeIndex)[0]) {
              items.eq(activeIndex)[0].scrollIntoView({ block: 'nearest' });
            }
          }
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          if (items.length) {
            activeIndex = (activeIndex - 1 + items.length) % items.length;
            items.removeClass('active');
            items.eq(activeIndex).addClass('active');
            if (items.eq(activeIndex)[0]) {
              items.eq(activeIndex)[0].scrollIntoView({ block: 'nearest' });
            }
          }
        } else if (e.key === 'Enter') {
          e.preventDefault();
          if (activeIndex >= 0 && items.eq(activeIndex).length) {
            addValue(items.eq(activeIndex).attr('data-value'));
          } else if (items.length > 0) {
            addValue(items.first().attr('data-value'));
          }
        } else if (e.key === 'Backspace' && !$(this).val()) {
          const $lastPill = $tagList.find('.sf-tag-pill').last();
          if ($lastPill.length) {
            removeValue($lastPill.attr('data-value'));
          }
        } else if (e.key === 'Escape') {
          $suggestions.hide();
        }
      });

      // Click on suggestion
      $suggestions.on('click', '.sf-tag-suggestion-item', function(e) {
        e.stopPropagation();
        addValue($(this).attr('data-value'));
      });

      // Close on outside click
      $(document).on('click', function(e) {
        if (!$(e.target).closest($container).length) {
          $suggestions.hide();
        }
      });
    }

    initTagMultiSelect('sf_pages_tag_picker', 'sf_set_rule_pages');
    initTagMultiSelect('sf_cats_tag_picker', 'sf_set_rule_categories');

    // Filter Mode toggle (Auto AJAX vs Manual Apply Button)
    $('#sf_set_filter_mode').on('change', function() {
      if ($(this).val() === 'button') {
        $('#sf_apply_btn_wrap').slideDown(150);
      } else {
        $('#sf_apply_btn_wrap').slideUp(150);
      }
    });

    // Layout Style toggle – show/hide Sidebar/Drawer Position
    $('#sf_set_layout').on('change', function() {
      const layout = $(this).val();
      if (layout === 'sidebar' || layout === 'off_canvas') {
        $('#sf_sidebar_position_wrap').show();
        const $label = $('#sf_sidebar_position_wrap label');
        if (layout === 'off_canvas') {
          $label.text('Drawer Position:');
          $('#sf_set_sidebar_position option[value="left"]').text('Left (Slide-in Left)');
          $('#sf_set_sidebar_position option[value="right"]').text('Right (Slide-in Right)');
          const curWidth = ($('#sf_set_container_width').val() || '').trim();
          if (!curWidth || curWidth === '100%' || curWidth === '280px') {
            $('#sf_set_container_width').val('360px');
          }
        } else {
          $label.text('Sidebar Position:');
          $('#sf_set_sidebar_position option[value="left"]').text('Left Sidebar');
          $('#sf_set_sidebar_position option[value="right"]').text('Right Sidebar');
          const curWidth = ($('#sf_set_container_width').val() || '').trim();
          if (!curWidth || curWidth === '100%') {
            $('#sf_set_container_width').val('280px');
          }
        }
      } else {
        $('#sf_sidebar_position_wrap').hide();
        const curWidth = ($('#sf_set_container_width').val() || '').trim();
        if (!curWidth || curWidth === '280px' || curWidth === '360px') {
          $('#sf_set_container_width').val('100%');
        }
      }
    });

    // Toggle Filter Set Status (Activate / Deactivate)
    $(document).on('click', '.smartfilter-toggle-status-btn', function(e) {
      e.preventDefault();
      const $btn = $(this);
      if ($btn.prop('disabled')) return;

      const setId = $btn.data('id');
      const currentStatus = $btn.data('status');
      const $row = $btn.closest('tr');
      const $statusCell = $row.find('.smartfilter-status-cell');
      const $label = $btn.find('.smartfilter-btn-label');
      const $icon = $btn.find('.dashicons');

      $btn.prop('disabled', true);
      $icon.removeClass('dashicons-hidden dashicons-visibility').addClass('dashicons-update spin');

      $.post(window.smartfilter_admin_params.ajax_url, {
        action: 'smartfilter_toggle_set_status',
        nonce: window.smartfilter_admin_params.admin_nonce,
        id: setId
      }, function(res) {
        $btn.prop('disabled', false);
        $icon.removeClass('dashicons-update spin');

        if (res.success) {
          const isNowActive = res.data.is_active;
          $btn.data('status', res.data.new_status);
          $label.text(res.data.btn_text);

          if (isNowActive) {
            $btn.removeClass('smartfilter-btn-activate button-primary').addClass('smartfilter-btn-deactivate');
            $btn.attr('title', 'Click to deactivate this filter set');
            $icon.addClass('dashicons-hidden');
            $row.removeClass('smartfilter-row-inactive').addClass('smartfilter-row-active');
            $statusCell.html(`
              <span class="smartfilter-status-pill smartfilter-status-active">
                <span class="smartfilter-status-dot"></span> Active
              </span>
            `);
          } else {
            $btn.removeClass('smartfilter-btn-deactivate').addClass('smartfilter-btn-activate button-primary');
            $btn.attr('title', 'Click to activate this filter set');
            $icon.addClass('dashicons-visibility');
            $row.removeClass('smartfilter-row-active').addClass('smartfilter-row-inactive');
            $statusCell.html(`
              <span class="smartfilter-status-pill smartfilter-status-inactive">
                <span class="smartfilter-status-dot"></span> Deactivated
              </span>
            `);
          }

          // Update metric counter if on overview
          const $counter = $('.smartfilter-active-sets-counter');
          if ($counter.length) {
            let currentCount = parseInt($counter.text(), 10) || 0;
            currentCount = isNowActive ? (currentCount + 1) : Math.max(0, currentCount - 1);
            $counter.text(currentCount);
          }

          showToast(res.data.message || (isNowActive ? 'Filter set activated' : 'Filter set deactivated'));
        } else {
          alert(res.data && res.data.message ? res.data.message : 'Error updating status');
          $icon.addClass(currentStatus === 'active' ? 'dashicons-hidden' : 'dashicons-visibility');
        }
      }).fail(function() {
        $btn.prop('disabled', false);
        $icon.removeClass('dashicons-update spin').addClass(currentStatus === 'active' ? 'dashicons-hidden' : 'dashicons-visibility');
        alert('Request failed. Please try again.');
      });
    });

    // Delete Filter Set
    $('.smartfilter-delete-set-btn').on('click', function(e) {
      e.preventDefault();
      if (!confirm(window.smartfilter_admin_params.i18n.confirm_del)) return;

      const id = $(this).data('id');
      const $row = $(this).closest('tr');
      const wasActive = $row.hasClass('smartfilter-row-active');

      $.post(window.smartfilter_admin_params.ajax_url, {
        action: 'smartfilter_delete_set',
        nonce: window.smartfilter_admin_params.admin_nonce,
        id: id
      }, function(res) {
        if (res.success) {
          $row.fadeOut(300, function() { $(this).remove(); });
          const $counter = $('.smartfilter-active-sets-counter');
          if ($counter.length && wasActive) {
            let currentCount = parseInt($counter.text(), 10) || 0;
            $counter.text(Math.max(0, currentCount - 1));
          }
          showToast('Filter set deleted');
        }
      });
    });

    // ==========================================
    // 2. PRODUCT INDEXING ENGINE (100k+ Scale)
    // ==========================================

    $('#smartfilter-start-indexing-btn').on('click', function(e) {
      e.preventDefault();
      const $btn = $(this);
      const $barWrap = $('.smartfilter-progress-bar-wrap');
      const $barFill = $('.smartfilter-progress-bar-fill');
      const $statusText = $('.smartfilter-indexer-status-text');

      $btn.prop('disabled', true);
      $barWrap.show();
      $barFill.css('width', '0%');
      $statusText.text(window.smartfilter_admin_params.i18n.indexing);

      function runBatch(offset) {
        $.post(window.smartfilter_admin_params.ajax_url, {
          action: 'smartfilter_reindex_batch',
          nonce: window.smartfilter_admin_params.admin_nonce,
          post_type: 'product',
          offset: offset
        }, function(res) {
          if (res.success) {
            const data = res.data;
            $barFill.css('width', data.percentage + '%');
            $statusText.text(`Indexed ${data.next_offset} of ${data.total} products (${data.percentage}%)`);

            if (!data.complete) {
              runBatch(data.next_offset);
            } else {
              $btn.prop('disabled', false);
              $statusText.text(window.smartfilter_admin_params.i18n.indexed_ok);
              showToast(window.smartfilter_admin_params.i18n.indexed_ok);
            }
          } else {
            $btn.prop('disabled', false);
            $statusText.text('Indexing failed.');
          }
        });
      }

      runBatch(0);
    });

    // ==========================================
    // 3. GLOBAL SETTINGS SAVE
    // ==========================================

    $('#smartfilter-save-settings-form').on('submit', function(e) {
      e.preventDefault();
      const formData = $(this).serializeArray();
      const settings = {};
      formData.forEach(function(item) {
        settings[item.name] = item.value;
      });

      $.post(window.smartfilter_admin_params.ajax_url, {
        action: 'smartfilter_save_settings',
        nonce: window.smartfilter_admin_params.admin_nonce,
        settings: settings
      }, function(res) {
        if (res.success) {
          showToast(res.data.message);
        }
      });
    });

  });
})(jQuery);
