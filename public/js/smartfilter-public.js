/**
 * SmartFilter Pro - Frontend Vanilla AJAX Engine
 * High-performance, zero jQuery dependency, history pushState, debounced live search.
 */

(function() {
  'use strict';

  class SmartFilterEngine {
    constructor() {
      this.initArchiveSidebarLayout();
      this.initContainers();
      this.bindGlobalEvents();
      this.initPopstate();
    }

    initArchiveSidebarLayout() {
      const containers = document.querySelectorAll('.smartfilter-container');
      containers.forEach(container => {
        const isSidebar = container.classList.contains('smartfilter-layout-sidebar') ||
                          container.classList.contains('smartfilter-layout-amazon') ||
                          container.classList.contains('smartfilter-layout-flipkart');
        if (!isSidebar) {
          const topWrapper = container.closest('.smartfilter-archive-top-wrapper');
          if (topWrapper) {
            topWrapper.classList.add('alignwide');
            const containerWidth = container.getAttribute('data-container-width') || '100%';
            if (!topWrapper.style.getPropertyValue('--sf-container-width')) {
              topWrapper.style.setProperty('--sf-container-width', containerWidth);
            }
          }
          return;
        }

        const sidebarPos = container.getAttribute('data-sidebar-position') || 'left';
        const row = container.closest('.smartfilter-archive-row-layout');

        if (row) {
          // If already inside row layout, ensure sidebar position class is set
          if (sidebarPos === 'right') {
            row.classList.add('smartfilter-sidebar-right');
            row.classList.remove('smartfilter-sidebar-left');
          } else {
            row.classList.add('smartfilter-sidebar-left');
            row.classList.remove('smartfilter-sidebar-right');
          }

          const containerWidth = container.getAttribute('data-container-width') || '280px';
          if (!row.style.getPropertyValue('--sf-container-width')) {
            row.style.setProperty('--sf-container-width', containerWidth);
          }

          // Move notices above the row container so row only contains sidebar and products
          const notices = row.querySelector('.wc-block-components-notices');
          if (notices && row.parentNode && notices.parentNode === row) {
            row.parentNode.insertBefore(notices, row);
          }

          // Check if results count & sorting toolbar is immediately preceding the row
          const prev = row.previousElementSibling;
          if (prev && (prev.querySelector('.wp-block-woocommerce-product-results-count, .woocommerce-result-count, .wp-block-woocommerce-catalog-sorting, .woocommerce-ordering') || prev.classList.contains('woocommerce-ordering') || prev.classList.contains('woocommerce-result-count'))) {
            const productsCol = row.querySelector('.smartfilter-archive-products-col');
            if (productsCol && productsCol.firstChild !== prev) {
              productsCol.insertBefore(prev, productsCol.firstChild);
            }
          }
          return;
        }

        // If not inside row layout (fallback for custom themes / manual shortcodes):
        const autoWrap = container.closest('.smartfilter-archive-auto-wrapper') || container;
        this.resolveTargetLoop(container);
        const targetLoop = container._targetLoopEl;
        if (!targetLoop) return;

        const loopWrap = targetLoop.closest('.wp-block-woocommerce-product-collection, .woocommerce, main, .site-main') || targetLoop;
        if (autoWrap && loopWrap && autoWrap !== loopWrap && autoWrap.parentNode === loopWrap.parentNode) {
          const rowWrap = document.createElement('div');
          rowWrap.className = `smartfilter-archive-row-layout smartfilter-layout-sidebar-row smartfilter-sidebar-${sidebarPos}`;

          const sidebarCol = document.createElement('aside');
          sidebarCol.className = 'smartfilter-archive-sidebar-col';

          const productsCol = document.createElement('main');
          productsCol.className = 'smartfilter-archive-products-col';

          autoWrap.parentNode.insertBefore(rowWrap, autoWrap);
          sidebarCol.appendChild(autoWrap);
          productsCol.appendChild(loopWrap);
          rowWrap.appendChild(sidebarCol);
          rowWrap.appendChild(productsCol);
        }
      });
    }

    initContainers() {
      const containers = document.querySelectorAll('.smartfilter-container');
      containers.forEach(container => {
        this.initContainer(container);
      });
    }

    initContainer(container) {
      if (container._sf_initialized) return;
      container._sf_initialized = true;

      // Locate target loop element
      this.resolveTargetLoop(container);

      // Initialize subcomponents
      this.initAccordions(container);
      this.initTaxonomyAccordion(container);
      this.initSearchFilter(container);
      this.initPriceSlider(container);
      this.initSwatches(container);
      this.initInputs(container);
      this.initMobileDrawer(container);
      this.initSearchWithin(container);
      this.initApplyButton(container);

      // Initialize AJAX Pagination & Infinite Scroll on initial page load
      this.initPagination(container);

      // Check if URL has existing parameters to apply on initial load
      this.parseUrlAndSync(container);
    }

    resolveTargetLoop(container) {
      let customSelector = (container.getAttribute('data-target-loop') || '').trim();
      if (customSelector && customSelector !== 'auto' && !customSelector.startsWith('Auto Detect')) {
        let targetEl = null;
        try {
          targetEl = document.querySelector(customSelector);
        } catch(e) {}

        if (!targetEl && !customSelector.startsWith('.') && !customSelector.startsWith('#')) {
          try {
            targetEl = document.querySelector('.' + customSelector) || document.querySelector('#' + customSelector);
          } catch(e) {}
        }

        if (targetEl) {
          container._targetLoopEl = targetEl;
          return;
        }
      }

      // 1. Look for loop elements nearby in same parent/section
      const parentWrap = container.closest('.wp-block-woocommerce-product-collection, .woocommerce, main, #main, .site-main, .entry-content');
      if (parentWrap) {
        const loopInside = parentWrap.querySelector('.ssr-loop-grid, .ssr-loop-container, ul.products, .wc-block-product-template, .wp-block-woocommerce-product-template, ul.wc-block-grid__products, .elementor-loop-container, .elementor-posts-container, .smartfilter-posts-grid, .products-grid');
        if (loopInside) {
          container._targetLoopEl = loopInside;
          return;
        }
      }

      // 2. Auto-detect common loop selectors across entire document
      const candidateSelectors = [
        '.ssr-loop-grid',
        '.ssr-loop-container',
        'ul.products',
        '.woocommerce ul.products',
        '.wc-block-product-template',
        '.wp-block-woocommerce-product-template',
        'ul.wc-block-grid__products',
        '.elementor-loop-container',
        '.elementor-posts-container',
        '.wp-block-query',
        '.smartfilter-posts-grid',
        '.products-grid',
        'main ul.products'
      ];

      for (const sel of candidateSelectors) {
        const el = document.querySelector(sel);
        if (el) {
          container._targetLoopEl = el;
          return;
        }
      }

      // 3. Fallback: find any product item and use its parent container
      const anyProductItem = document.querySelector('li.product, li.wc-block-product, .wc-block-grid__product');
      if (anyProductItem && anyProductItem.parentElement) {
        container._targetLoopEl = anyProductItem.parentElement;
        return;
      }
    }

    initPagination(container) {
      const mode = window.smartfilter_params?.settings?.ajax_pagination || 'load_more';
      this.resolveTargetLoop(container);
      const loop = container._targetLoopEl;
      if (!loop) return;

      // Count initial items in the loop to sync per_page
      const initialCards = loop.querySelectorAll('li.product, li.wc-block-product, .smartfilter-post-card, .ssr-loop-item');
      if (initialCards.length > 0) {
        container._perPage = initialCards.length;
      }

      // Check if .smartfilter-pagination already rendered in the DOM
      let sfPag = document.querySelector('.smartfilter-pagination');

      // If not present, look for theme pagination to convert on initial page load
      if (!sfPag) {
        const themePag = document.querySelector('.woocommerce-pagination, .wp-block-query-pagination, .wp-block-woocommerce-product-collection-pagination, .wc-block-pagination, nav.pagination');
        if (themePag) {
          let maxPage = 1;
          let curPage = 1;
          const pageLinks = themePag.querySelectorAll('.page-numbers, a, span');
          pageLinks.forEach(el => {
            const num = parseInt(el.textContent.trim(), 10);
            if (!isNaN(num) && num > maxPage) {
              maxPage = num;
            }
            if (el.classList.contains('current') || el.getAttribute('aria-current') === 'page') {
              const cur = parseInt(el.textContent.trim(), 10);
              if (!isNaN(cur)) curPage = cur;
            }
          });

          if (maxPage > curPage) {
            themePag.style.display = 'none';

            if (mode === 'infinite_scroll') {
              const html = `
                <div class="smartfilter-pagination smartfilter-infinite-trigger" data-page="${curPage + 1}" data-max="${maxPage}">
                  <div class="smartfilter-infinite-loader">
                    <span class="smartfilter-spinner"></span>
                    <span class="smartfilter-infinite-text">${window.smartfilter_params?.i18n?.loading_more || 'Loading more products...'}</span>
                  </div>
                </div>
              `;
              loop.insertAdjacentHTML('afterend', html);
              sfPag = document.querySelector('.smartfilter-pagination');
            } else if (mode === 'load_more') {
              const html = `
                <div class="smartfilter-pagination smartfilter-load-more-wrap">
                  <button type="button" class="smartfilter-btn smartfilter-load-more-btn" data-page="${curPage + 1}" data-max="${maxPage}">
                    <span class="smartfilter-btn-text">Load More Products</span>
                    <span class="smartfilter-spinner"></span>
                  </button>
                </div>
              `;
              loop.insertAdjacentHTML('afterend', html);
              sfPag = document.querySelector('.smartfilter-pagination');
            } else if (mode === 'pagination') {
              let html = '<div class="smartfilter-pagination smartfilter-numeric-pagination">';
              for (let i = 1; i <= maxPage; i++) {
                const active = (i === curPage) ? ' current' : '';
                html += `<button type="button" class="smartfilter-page-num${active}" data-page="${i}">${i}</button>`;
              }
              html += '</div>';
              loop.insertAdjacentHTML('afterend', html);
              sfPag = document.querySelector('.smartfilter-pagination');
            }
          }
        }
      }

      if (mode === 'infinite_scroll') {
        this.setupInfiniteObserver(container);
      }
    }

    setupInfiniteObserver(container) {
      const trigger = document.querySelector('.smartfilter-infinite-trigger');
      if (!trigger) {
        if (this._infiniteObserver) {
          this._infiniteObserver.disconnect();
          this._infiniteObserver = null;
        }
        return;
      }

      const nextPage = parseInt(trigger.getAttribute('data-page'), 10) || 1;
      const maxPage = parseInt(trigger.getAttribute('data-max'), 10) || 1;

      if (nextPage > maxPage) {
        trigger.remove();
        return;
      }

      if (this._infiniteObserver) {
        this._infiniteObserver.disconnect();
      }

      const self = this;

      if ('IntersectionObserver' in window) {
        this._infiniteObserver = new IntersectionObserver((entries) => {
          entries.forEach(entry => {
            if (entry.isIntersecting && !self._isInfiniteLoading) {
              self.triggerInfiniteLoad(container, trigger);
            }
          });
        }, {
          root: null,
          rootMargin: '350px 0px',
          threshold: 0.01
        });

        this._infiniteObserver.observe(trigger);
      }

      // Add scroll listener as fallback
      if (!this._scrollBound) {
        this._scrollBound = true;
        let scrollTimeout = null;
        window.addEventListener('scroll', () => {
          if (scrollTimeout) return;
          scrollTimeout = setTimeout(() => {
            scrollTimeout = null;
            const curTrigger = document.querySelector('.smartfilter-infinite-trigger');
            if (!curTrigger || self._isInfiniteLoading) return;
            const rect = curTrigger.getBoundingClientRect();
            if (rect.top <= (window.innerHeight || document.documentElement.clientHeight) + 350) {
              const curContainer = document.querySelector('.smartfilter-container');
              if (curContainer) {
                self.triggerInfiniteLoad(curContainer, curTrigger);
              }
            }
          }, 100);
        }, { passive: true });
      }
    }

    triggerInfiniteLoad(container, trigger) {
      if (this._isInfiniteLoading) return;

      const nextPage = parseInt(trigger.getAttribute('data-page'), 10) || 1;
      const maxPage = parseInt(trigger.getAttribute('data-max'), 10) || 1;

      if (nextPage > maxPage) {
        if (this._infiniteObserver) {
          this._infiniteObserver.disconnect();
        }
        trigger.remove();
        return;
      }

      this._isInfiniteLoading = true;
      trigger.classList.add('is-loading');

      this.applyFilters(container, { paged: nextPage, append: true });
    }

    bindGlobalEvents() {
      // Delegated click for Reset All
      document.addEventListener('click', (e) => {
        const resetBtn = e.target.closest('.smartfilter-reset-all-btn');
        if (resetBtn) {
          const container = resetBtn.closest('.smartfilter-container') || document.querySelector('.smartfilter-container');
          if (container) {
            this.resetFilters(container);
          }
        }

        // Delegated chip remove
        const chipRemove = e.target.closest('.smartfilter-chip-remove');
        if (chipRemove) {
          const chip = chipRemove.closest('.smartfilter-chip');
          const container = chip.closest('.smartfilter-container');
          this.removeChip(container, chip);
        }

        // Load More pagination button
        const loadMoreBtn = e.target.closest('.smartfilter-load-more-btn');
        if (loadMoreBtn) {
          if (loadMoreBtn.classList.contains('is-loading') || loadMoreBtn.disabled) return;
          loadMoreBtn.classList.add('is-loading');
          loadMoreBtn.disabled = true;
          const page = parseInt(loadMoreBtn.getAttribute('data-page'), 10) || 1;
          const container = document.querySelector('.smartfilter-container');
          if (container) {
            this.applyFilters(container, { paged: page, append: true });
          }
        }

        // Numeric pagination
        const pageBtn = e.target.closest('.smartfilter-page-num');
        if (pageBtn) {
          const page = parseInt(pageBtn.getAttribute('data-page'), 10) || 1;
          const container = document.querySelector('.smartfilter-container');
          if (container) {
            this.applyFilters(container, { paged: page, append: false });
          }
        }
      });
    }

    initPopstate() {
      window.addEventListener('popstate', (e) => {
        const containers = document.querySelectorAll('.smartfilter-container');
        containers.forEach(container => {
          this.parseUrlAndSync(container);
        });
      });
    }

    initAccordions(container) {
      const headers = container.querySelectorAll('.smartfilter-item.is-accordion .smartfilter-item-header');
      headers.forEach(h => {
        h.addEventListener('click', () => {
          const item = h.closest('.smartfilter-item');
          item.classList.toggle('is-collapsed');
        });
      });
    }

    initTaxonomyAccordion(container) {
      const accordionItems = container.querySelectorAll('.smartfilter-accordion-item');
      accordionItems.forEach(item => {
        const toggleBtn = item.querySelector('.smartfilter-accordion-toggle');
        const panel = item.querySelector('.smartfilter-accordion-panel');
        if (toggleBtn && panel) {
          toggleBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const isOpen = item.classList.contains('is-open');
            if (isOpen) {
              item.classList.remove('is-open');
              panel.style.display = 'none';
            } else {
              item.classList.add('is-open');
              panel.style.display = 'block';
            }
          });
        }
      });
    }

    initSearchWithin(container) {
      const searchInputs = container.querySelectorAll('.smartfilter-search-within input');
      searchInputs.forEach(input => {
        input.addEventListener('input', (e) => {
          const val = e.target.value.toLowerCase().trim();
          const itemWrap = input.closest('.smartfilter-item');
          if (!itemWrap) return;

          const accGroup = itemWrap.querySelector('.smartfilter-accordion-group');
          if (accGroup) {
            const accItems = accGroup.querySelectorAll('.smartfilter-accordion-item');
            accItems.forEach(acc => {
              if (!val) {
                acc.style.display = '';
                acc.querySelectorAll('.smartfilter-list-item').forEach(child => {
                  child.style.display = '';
                });
                return;
              }

              const parentText = acc.querySelector('.smartfilter-accordion-header .smartfilter-term-name')?.textContent.toLowerCase() || '';
              const parentMatch = parentText.includes(val);
              let anyChildMatch = false;

              acc.querySelectorAll('.smartfilter-list-item').forEach(child => {
                const childText = child.querySelector('.smartfilter-term-name')?.textContent.toLowerCase() || '';
                const childMatch = childText.includes(val);
                if (parentMatch || childMatch) {
                  child.style.display = '';
                } else {
                  child.style.display = 'none';
                }
                if (childMatch) anyChildMatch = true;
              });

              if (parentMatch || anyChildMatch) {
                acc.style.display = '';
                if (anyChildMatch) {
                  acc.classList.add('is-open');
                  const panel = acc.querySelector('.smartfilter-accordion-panel');
                  if (panel) panel.style.display = 'block';
                }
              } else {
                acc.style.display = 'none';
              }
            });
          } else {
            // Standard list items (checkboxes / radios)
            const items = itemWrap.querySelectorAll('.smartfilter-list-item');
            items.forEach(item => {
              if (!val) {
                item.style.display = '';
              } else {
                const text = item.querySelector('.smartfilter-term-name')?.textContent.toLowerCase() || '';
                item.style.display = text.includes(val) ? '' : 'none';
              }
            });
          }
        });
      });
    }

    initInputs(container) {
      const inputs = container.querySelectorAll('.smartfilter-input-checkbox, .smartfilter-input-radio, .smartfilter-input-stock, .smartfilter-input-sale, .smartfilter-select, .smartfilter-input-rating');
      inputs.forEach(input => {
        input.addEventListener('change', () => {
          this.triggerFilter(container);
        });
      });
    }

    initSwatches(container) {
      const swatches = container.querySelectorAll('.smartfilter-swatch-btn');
      swatches.forEach(btn => {
        btn.addEventListener('click', () => {
          btn.classList.toggle('is-active');
          this.triggerFilter(container);
        });
      });
    }

    initPriceSlider(container) {
      const sliderWraps = container.querySelectorAll('.smartfilter-price-slider-wrap');
      sliderWraps.forEach(sliderWrap => {
        const minRange = sliderWrap.querySelector('.smartfilter-range-min');
        const maxRange = sliderWrap.querySelector('.smartfilter-range-max');
        const minInput = sliderWrap.querySelector('.smartfilter-input-min-price');
        const maxInput = sliderWrap.querySelector('.smartfilter-input-max-price');
        const highlight = sliderWrap.querySelector('.smartfilter-range-highlight');
        const applyBtn = sliderWrap.querySelector('.smartfilter-price-apply-btn');

        if (!minRange || !maxRange) return;

        const minLimit = parseFloat(sliderWrap.getAttribute('data-min')) || 0;
        const maxLimit = parseFloat(sliderWrap.getAttribute('data-max')) || 1000;

        const updateTrack = () => {
          let val1 = parseFloat(minRange.value);
          let val2 = parseFloat(maxRange.value);

          if (val1 > val2) {
            const tmp = val1;
            val1 = val2;
            val2 = tmp;
          }

          if (minInput) minInput.value = Math.round(val1);
          if (maxInput) maxInput.value = Math.round(val2);

          const p1 = ((val1 - minLimit) / (maxLimit - minLimit)) * 100;
          const p2 = ((val2 - minLimit) / (maxLimit - minLimit)) * 100;

          if (highlight) {
            highlight.style.left = Math.max(0, Math.min(100, p1)) + '%';
            highlight.style.right = Math.max(0, Math.min(100, 100 - p2)) + '%';
          }
        };

        minRange.addEventListener('input', updateTrack);
        maxRange.addEventListener('input', updateTrack);

        if (minInput) {
          minInput.addEventListener('change', () => {
            let val = parseFloat(minInput.value);
            if (isNaN(val)) val = minLimit;
            val = Math.max(minLimit, Math.min(maxLimit, val));
            minInput.value = Math.round(val);
            minRange.value = val;
            updateTrack();
            this.triggerFilter(container);
          });
          minInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
              e.preventDefault();
              let val = parseFloat(minInput.value);
              if (isNaN(val)) val = minLimit;
              val = Math.max(minLimit, Math.min(maxLimit, val));
              minInput.value = Math.round(val);
              minRange.value = val;
              updateTrack();
              this.triggerFilter(container);
            }
          });
        }

        if (maxInput) {
          maxInput.addEventListener('change', () => {
            let val = parseFloat(maxInput.value);
            if (isNaN(val)) val = maxLimit;
            val = Math.max(minLimit, Math.min(maxLimit, val));
            maxInput.value = Math.round(val);
            maxRange.value = val;
            updateTrack();
            this.triggerFilter(container);
          });
          maxInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
              e.preventDefault();
              let val = parseFloat(maxInput.value);
              if (isNaN(val)) val = maxLimit;
              val = Math.max(minLimit, Math.min(maxLimit, val));
              maxInput.value = Math.round(val);
              maxRange.value = val;
              updateTrack();
              this.triggerFilter(container);
            }
          });
        }

        if (applyBtn) {
          applyBtn.addEventListener('click', () => {
            this.triggerFilter(container);
          });
        }

        minRange.addEventListener('change', () => this.triggerFilter(container));
        maxRange.addEventListener('change', () => this.triggerFilter(container));

        const track = sliderWrap.querySelector('.smartfilter-range-track');
        if (track) {
          let isDraggingTrack = false;
          let activeHandle = null;

          const getValFromEvent = (e) => {
            const rect = track.getBoundingClientRect();
            if (rect.width <= 16) return minLimit;
            const clientX = e.clientX !== undefined ? e.clientX : (e.touches && e.touches[0] ? e.touches[0].clientX : 0);
            const clickX = clientX - rect.left;
            const ratio = Math.max(0, Math.min(1, (clickX - 8) / (rect.width - 16)));
            const step = parseFloat(minRange.step) || 1;
            let val = minLimit + ratio * (maxLimit - minLimit);
            val = Math.round((val - minLimit) / step) * step + minLimit;
            return Math.max(minLimit, Math.min(maxLimit, Math.round(val)));
          };

          const onPointerMove = (moveEvt) => {
            if (!isDraggingTrack || !activeHandle) return;
            const val = getValFromEvent(moveEvt);
            activeHandle.value = val;
            updateTrack();
          };

          const onPointerUp = () => {
            if (isDraggingTrack) {
              isDraggingTrack = false;
              activeHandle = null;
              window.removeEventListener('pointermove', onPointerMove);
              window.removeEventListener('pointerup', onPointerUp);
              window.removeEventListener('pointercancel', onPointerUp);
              this.triggerFilter(container);
            }
          };

          track.addEventListener('pointerdown', (e) => {
            if (e.target === minRange) {
              minRange.style.zIndex = '6';
              maxRange.style.zIndex = '4';
              return;
            }
            if (e.target === maxRange) {
              maxRange.style.zIndex = '6';
              minRange.style.zIndex = '4';
              return;
            }

            const clickedVal = getValFromEvent(e);
            const curMin = parseFloat(minRange.value);
            const curMax = parseFloat(maxRange.value);

            const distMin = Math.abs(curMin - clickedVal);
            const distMax = Math.abs(curMax - clickedVal);

            if (distMin < distMax) {
              activeHandle = minRange;
              minRange.style.zIndex = '6';
              maxRange.style.zIndex = '4';
            } else if (distMax < distMin) {
              activeHandle = maxRange;
              maxRange.style.zIndex = '6';
              minRange.style.zIndex = '4';
            } else {
              activeHandle = (clickedVal < curMin) ? minRange : maxRange;
              activeHandle.style.zIndex = '6';
              (activeHandle === minRange ? maxRange : minRange).style.zIndex = '4';
            }

            activeHandle.value = clickedVal;
            updateTrack();

            isDraggingTrack = true;
            window.addEventListener('pointermove', onPointerMove);
            window.addEventListener('pointerup', onPointerUp);
            window.addEventListener('pointercancel', onPointerUp);
          });

          minRange.addEventListener('pointerdown', () => {
            minRange.style.zIndex = '6';
            maxRange.style.zIndex = '4';
          });
          maxRange.addEventListener('pointerdown', () => {
            maxRange.style.zIndex = '6';
            minRange.style.zIndex = '4';
          });
        }

        sliderWrap.querySelectorAll('.smartfilter-price-field').forEach(field => {
          field.addEventListener('click', () => {
            const numInput = field.querySelector('.smartfilter-num-input');
            if (numInput && document.activeElement !== numInput) numInput.focus();
          });
        });

        updateTrack();
      });
    }

    initSearchFilter(container) {
      const searchBox = container.querySelector('.smartfilter-search-box');
      if (!searchBox) return;

      const input = searchBox.querySelector('.smartfilter-live-search-input');
      const clearBtn = searchBox.querySelector('.smartfilter-search-clear');
      const dropdown = searchBox.querySelector('.smartfilter-autocomplete-dropdown');
      const resultsWrap = searchBox.querySelector('.smartfilter-autocomplete-results');

      let debounceTimer = null;
      const delay = window.smartfilter_params?.settings?.debounce_delay || 300;

      input.addEventListener('input', (e) => {
        const val = e.target.value.trim();
        clearBtn.style.display = val ? 'block' : 'none';

        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
          // Autocomplete popup
          if (val.length >= 2 && dropdown) {
            this.fetchAutocomplete(val, resultsWrap, dropdown, container);
          } else if (dropdown) {
            dropdown.style.display = 'none';
          }
          // Apply live search to main grid
          this.triggerFilter(container);
        }, delay);
      });

      clearBtn.addEventListener('click', () => {
        input.value = '';
        clearBtn.style.display = 'none';
        if (dropdown) dropdown.style.display = 'none';
        this.triggerFilter(container);
      });

      // Close dropdown on outside click
      document.addEventListener('click', (e) => {
        if (!searchBox.contains(e.target) && dropdown) {
          dropdown.style.display = 'none';
        }
      });
    }

    sanitizeUrl(rawUrl) {
      if (!rawUrl || typeof rawUrl !== 'string') return '#';
      const trimmed = rawUrl.trim();
      if (trimmed.startsWith('/')) return trimmed;
      try {
        const parsed = new URL(trimmed, window.location.origin);
        if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
          return parsed.href;
        }
      } catch (e) {}
      return '#';
    }

    decodeBasicEntities(str) {
      return String(str === null || str === undefined ? '' : str)
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#0*39;/g, "'");
    }

    appendSafePriceMarkup(targetEl, rawHtml) {
      if (!rawHtml || typeof rawHtml !== 'string') return;
      try {
        const doc = new DOMParser().parseFromString(rawHtml, 'text/html');
        const allowedTags = new Set(['SPAN', 'BDI', 'DEL', 'INS', 'SMALL', 'STRONG', 'EM', 'B', 'I', 'SUB', 'SUP']);
        const walk = (srcNode, destNode) => {
          srcNode.childNodes.forEach(child => {
            if (child.nodeType === Node.TEXT_NODE) {
              destNode.appendChild(document.createTextNode(child.textContent || ''));
            } else if (child.nodeType === Node.ELEMENT_NODE && allowedTags.has(child.tagName)) {
              const el = document.createElement(child.tagName.toLowerCase());
              if (child.className && typeof child.className === 'string') {
                el.className = child.className;
              }
              walk(child, el);
              destNode.appendChild(el);
            } else if (child.nodeType === Node.ELEMENT_NODE) {
              walk(child, destNode);
            }
          });
        };
        walk(doc.body, targetEl);
      } catch (e) {
        targetEl.textContent = rawHtml.replace(/<[^>]*>/g, '');
      }
    }

    fetchAutocomplete(term, resultsWrap, dropdown, container) {
      const postType = (container && container.getAttribute('data-post-type')) || 'product';
      const setId = (container && container.getAttribute('data-set-id')) || '0';
      const url = `${window.smartfilter_params.ajax_url}?action=smartfilter_autocomplete&term=${encodeURIComponent(term)}&post_type=${encodeURIComponent(postType)}&set_id=${encodeURIComponent(setId)}&nonce=${encodeURIComponent(window.smartfilter_params.nonce)}`;

      fetch(url)
        .then(res => res.json())
        .then(res => {
          if (res.success && res.data && Array.isArray(res.data.suggestions) && res.data.suggestions.length) {
            resultsWrap.textContent = '';
            res.data.suggestions.forEach(item => {
              const link = document.createElement('a');
              link.href = this.sanitizeUrl(item.url);
              link.className = 'smartfilter-autocomplete-item';

              if (item.thumbnail) {
                const img = document.createElement('img');
                img.src = this.sanitizeUrl(item.thumbnail);
                img.alt = item.title ? String(item.title) : '';
                link.appendChild(img);
              }

              const titleDiv = document.createElement('div');
              titleDiv.className = 'smartfilter-autocomplete-title';
              titleDiv.textContent = item.title ? String(item.title) : '';
              link.appendChild(titleDiv);

              if (item.price) {
                const priceDiv = document.createElement('div');
                priceDiv.className = 'smartfilter-autocomplete-price';
                this.appendSafePriceMarkup(priceDiv, String(item.price));
                link.appendChild(priceDiv);
              }

              resultsWrap.appendChild(link);
            });
            dropdown.style.display = 'block';
          } else {
            dropdown.style.display = 'none';
          }
        })
        .catch(() => {
          dropdown.style.display = 'none';
        });
    }

    initMobileDrawer(container) {
      const toggleBtn = container.querySelector('.smartfilter-mobile-toggle-btn');
      const closeBtn = container.querySelector('.smartfilter-close-drawer-btn');
      const backdrop = container.querySelector('.smartfilter-backdrop');
      const applyDrawerBtn = container.querySelector('.smartfilter-apply-drawer-btn');

      const openDrawer = () => {
        container.classList.add('is-drawer-open');
        document.body.classList.add('sf-drawer-open');
      };
      const closeDrawer = () => {
        container.classList.remove('is-drawer-open');
        document.body.classList.remove('sf-drawer-open');
      };

      if (toggleBtn) toggleBtn.addEventListener('click', openDrawer);
      if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
      if (backdrop) backdrop.addEventListener('click', closeDrawer);
      if (applyDrawerBtn) {
        applyDrawerBtn.addEventListener('click', () => {
          closeDrawer();
          this.applyFilters(container);
        });
      }

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && container.classList.contains('is-drawer-open')) {
          closeDrawer();
        }
      });
    }

    initApplyButton(container) {
      const mode = container.getAttribute('data-filter-mode') || 'auto';
      if (mode !== 'button') return;

      let applyWrap = container.querySelector('.smartfilter-apply-actions-wrap');
      if (!applyWrap) {
        const panel = container.querySelector('.smartfilter-panel');
        if (panel) {
          const btnText = container.getAttribute('data-apply-button-text') || 'Apply Filters';
          applyWrap = document.createElement('div');
          applyWrap.className = 'smartfilter-apply-actions-wrap';

          const applyBtnEl = document.createElement('button');
          applyBtnEl.type = 'button';
          applyBtnEl.className = 'smartfilter-btn smartfilter-btn-primary smartfilter-apply-filters-btn';

          const labelSpan = document.createElement('span');
          labelSpan.className = 'smartfilter-apply-btn-label';
          labelSpan.textContent = btnText;

          const pendingSpan = document.createElement('span');
          pendingSpan.className = 'smartfilter-pending-count';
          pendingSpan.style.display = 'none';

          applyBtnEl.appendChild(labelSpan);
          applyBtnEl.appendChild(pendingSpan);

          const resetBtnEl = document.createElement('button');
          resetBtnEl.type = 'button';
          resetBtnEl.className = 'smartfilter-btn smartfilter-btn-secondary smartfilter-reset-all-btn';
          resetBtnEl.textContent = 'Reset';

          applyWrap.appendChild(applyBtnEl);
          applyWrap.appendChild(resetBtnEl);
          panel.appendChild(applyWrap);
        }
      }

      const applyBtn = container.querySelector('.smartfilter-apply-filters-btn');
      if (applyBtn && !applyBtn._sf_bound) {
        applyBtn._sf_bound = true;
        applyBtn.addEventListener('click', (e) => {
          e.preventDefault();
          this.applyFilters(container);
        });
      }
    }

    triggerFilter(container, options = {}) {
      const mode = container.getAttribute('data-filter-mode') || 'auto';
      if (mode === 'button' && !options.force) {
        this.updatePendingState(container);
        return;
      }
      this.applyFilters(container, options);
    }

    updatePendingState(container) {
      const mode = container.getAttribute('data-filter-mode') || 'auto';
      if (mode !== 'button') return;

      const filters = this.collectActiveFilters(container);
      let count = 0;

      for (const tax in filters.tax) {
        if (Array.isArray(filters.tax[tax])) {
          count += filters.tax[tax].length;
        }
      }

      if (filters.min_price !== null || filters.max_price !== null) {
        count += 1;
      }

      if (Array.isArray(filters.stock_status)) {
        count += filters.stock_status.length;
      }

      if (filters.on_sale) {
        count += 1;
      }

      if (filters.rating) {
        count += 1;
      }

      if (filters.s) {
        count += 1;
      }

      const applyBtns = container.querySelectorAll('.smartfilter-apply-filters-btn, .smartfilter-apply-drawer-btn');
      applyBtns.forEach(btn => {
        let countBadge = btn.querySelector('.smartfilter-pending-count');
        if (!countBadge) {
          countBadge = document.createElement('span');
          countBadge.className = 'smartfilter-pending-count';
          btn.appendChild(countBadge);
        }

        if (count > 0) {
          btn.classList.add('has-pending');
          countBadge.textContent = ` (${count})`;
          countBadge.style.display = 'inline-block';
        } else {
          btn.classList.remove('has-pending');
          countBadge.style.display = 'none';
          countBadge.textContent = '';
        }
      });
    }

    clearPendingState(container) {
      const applyBtns = container.querySelectorAll('.smartfilter-apply-filters-btn, .smartfilter-apply-drawer-btn');
      applyBtns.forEach(btn => {
        btn.classList.remove('has-pending');
        const countBadge = btn.querySelector('.smartfilter-pending-count');
        if (countBadge) {
          countBadge.style.display = 'none';
          countBadge.textContent = '';
        }
      });
    }

    collectActiveFilters(container) {
      const filters = {
        tax: {},
        meta: {},
        min_price: null,
        max_price: null,
        stock_status: [],
        on_sale: null,
        rating: null,
        s: '',
        orderby: ''
      };

      // 1. Checkboxes & Radios (Taxonomies)
      const checkedBoxes = container.querySelectorAll('.smartfilter-input-checkbox:checked, .smartfilter-input-radio:checked');
      checkedBoxes.forEach(cb => {
        const m = cb.name.match(/^filter_([a-zA-Z0-9_\-]+)\[?\]?$/);
        if (m) {
          const tax = m[1];
          if (!filters.tax[tax]) filters.tax[tax] = [];
          if (filters.tax[tax].indexOf(cb.value) === -1) {
            filters.tax[tax].push(cb.value);
          }
        }
      });

      // 2. Swatches (Color & Size)
      const activeSwatches = container.querySelectorAll('.smartfilter-swatch-btn.is-active');
      activeSwatches.forEach(sw => {
        const tax = sw.getAttribute('data-tax');
        const slug = sw.getAttribute('data-term-slug');
        if (tax && slug) {
          if (!filters.tax[tax]) filters.tax[tax] = [];
          if (filters.tax[tax].indexOf(slug) === -1) {
            filters.tax[tax].push(slug);
          }
        }
      });

      // 3. Dropdowns
      const selects = container.querySelectorAll('.smartfilter-select:not(.smartfilter-sort-select)');
      selects.forEach(sel => {
        if (sel.value) {
          const m = sel.name.match(/^filter_([a-zA-Z0-9_\-]+)$/);
          if (m) {
            const tax = m[1];
            if (!filters.tax[tax]) filters.tax[tax] = [];
            if (filters.tax[tax].indexOf(sel.value) === -1) {
              filters.tax[tax].push(sel.value);
            }
          }
        }
      });

      // 4. Sort Dropdown
      const sortSelect = container.querySelector('.smartfilter-sort-select');
      if (sortSelect && sortSelect.value) {
        filters.orderby = sortSelect.value;
      }

      // 5. Price Range
      const sliderWrap = container.querySelector('.smartfilter-price-slider-wrap');
      if (sliderWrap) {
        const minInput = sliderWrap.querySelector('.smartfilter-input-min-price');
        const maxInput = sliderWrap.querySelector('.smartfilter-input-max-price');
        if (minInput && maxInput) {
          const minLimit = parseFloat(sliderWrap.getAttribute('data-min')) || 0;
          const maxLimit = parseFloat(sliderWrap.getAttribute('data-max')) || 1000;

          let curMin = parseFloat(minInput.value);
          let curMax = parseFloat(maxInput.value);

          if (!isNaN(curMin) && !isNaN(curMax)) {
            if (curMin > curMax) {
              const temp = curMin;
              curMin = curMax;
              curMax = temp;
            }
            if (curMin > minLimit || curMax < maxLimit) {
              filters.min_price = curMin;
              filters.max_price = curMax;
            }
          }
        }
      }

      // 6. Rating
      const ratingRadio = container.querySelector('.smartfilter-input-rating:checked');
      if (ratingRadio) {
        filters.rating = ratingRadio.value;
      }

      // 7. Stock Status
      const stocks = container.querySelectorAll('.smartfilter-input-stock:checked');
      stocks.forEach(st => filters.stock_status.push(st.value));

      // 8. On Sale
      const onSale = container.querySelector('.smartfilter-input-sale:checked');
      if (onSale) filters.on_sale = '1';

      // 9. Search
      const searchInput = container.querySelector('.smartfilter-live-search-input');
      if (searchInput && searchInput.value.trim()) {
        filters.s = searchInput.value.trim();
      }

      return filters;
    }

    applyFilters(container, options = {}) {
      const paged = options.paged || 1;
      const append = !!options.append;
      const filters = this.collectActiveFilters(container);

      // Only add loading shimmer overlay on fresh filters, not during append/infinite scroll
      this.resolveTargetLoop(container);
      const loop = container._targetLoopEl;
      if (loop && !append) {
        loop.classList.add('smartfilter-loop-loading');
      }

      // Update URL pushState (skip when appending)
      if (!append) {
        this.updateUrl(filters, paged);
      }

      // Prepare Form Data
      const formData = new FormData();
      formData.append('action', 'smartfilter_apply');
      formData.append('nonce', window.smartfilter_params.nonce);
      formData.append('set_id', container.getAttribute('data-set-id') || 0);
      formData.append('target_loop', container.getAttribute('data-target-loop') || '');

      // Check if current loop is Gutenberg block template
      const isBlockLoop = !!(loop && (
        loop.classList.contains('wc-block-product-template') ||
        loop.classList.contains('wp-block-woocommerce-product-template') ||
        loop.querySelector('.wc-block-product-template, li.wc-block-product') ||
        loop.closest('.wp-block-woocommerce-product-collection') ||
        document.querySelector('.wc-block-product-template, .wp-block-woocommerce-product-collection')
      ));
      formData.append('is_block_loop', isBlockLoop ? '1' : '0');

      let postType = container.getAttribute('data-post-type') || 'product';
      if (!postType || postType === 'a') {
        postType = 'product';
      }
      formData.append('post_type', postType);
      formData.append('paged', paged);
      if (container._perPage) {
        formData.append('per_page', container._perPage);
      }

      if (append) {
        const currentLoadBtn = document.querySelector('.smartfilter-load-more-btn');
        if (currentLoadBtn) {
          currentLoadBtn.classList.add('is-loading');
          currentLoadBtn.disabled = true;
        }
      }

      // Serialize filters
      this.buildFormData(formData, filters, 'filters');

      fetch(window.smartfilter_params.ajax_url, {
        method: 'POST',
        body: formData
      })
        .then(res => res.json())
        .then(res => {
          if (loop) {
            loop.classList.remove('smartfilter-loop-loading');
          }

          if (res.success) {
            this.handleAjaxSuccess(container, res.data, append);
          } else {
            this._isInfiniteLoading = false;
            const trigger = document.querySelector('.smartfilter-infinite-trigger');
            if (trigger) trigger.classList.remove('is-loading');
            const loadBtn = document.querySelector('.smartfilter-load-more-btn');
            if (loadBtn) {
              loadBtn.classList.remove('is-loading');
              loadBtn.disabled = false;
            }
          }
        })
        .catch(err => {
          console.error('[SmartFilter] AJAX error:', err);
          if (loop) {
            loop.classList.remove('smartfilter-loop-loading');
          }
          this._isInfiniteLoading = false;
          const trigger = document.querySelector('.smartfilter-infinite-trigger');
          if (trigger) trigger.classList.remove('is-loading');
          const loadBtn = document.querySelector('.smartfilter-load-more-btn');
          if (loadBtn) {
            loadBtn.classList.remove('is-loading');
            loadBtn.disabled = false;
          }
        });
    }

    handleAjaxSuccess(container, data, append) {
      this.resolveTargetLoop(container);
      const loop = container._targetLoopEl;

      if (loop) {
        if (append) {
          // Append new items to existing loop (Infinite scroll / Load More)
          const tempDiv = document.createElement('div');
          tempDiv.innerHTML = data.html || '';
          const newItems = tempDiv.querySelectorAll('li.product, li.wc-block-product, .smartfilter-post-card, .ssr-loop-item, article');
          if (newItems.length) {
            const targetParent = (loop.tagName && loop.tagName.toLowerCase() === 'ul')
              ? loop
              : (loop.querySelector('ul.products, .wc-block-product-template, .wp-block-woocommerce-product-template, .ssr-loop-grid, .smartfilter-posts-grid') || loop);
            newItems.forEach(item => targetParent.appendChild(item));
          } else {
            loop.innerHTML += data.html;
          }
        } else {
          const tempDiv = document.createElement('div');
          tempDiv.innerHTML = (data.html || '').trim();
          const returnedUl = tempDiv.querySelector('ul.products, .wc-block-product-template, .wp-block-woocommerce-product-template, .ssr-loop-grid, .smartfilter-posts-grid');
          const noResults = tempDiv.querySelector('.smartfilter-no-results');

          if (returnedUl) {
            if (loop.tagName && loop.tagName.toLowerCase() === 'ul') {
              loop.innerHTML = returnedUl.innerHTML;
            } else {
              const innerUl = loop.querySelector('ul.products, .wc-block-product-template, .wp-block-woocommerce-product-template, .ssr-loop-grid, .smartfilter-posts-grid');
              if (innerUl) {
                innerUl.innerHTML = returnedUl.innerHTML;
              } else {
                loop.innerHTML = data.html;
              }
            }
          } else if (noResults) {
            if (loop.tagName && loop.tagName.toLowerCase() === 'ul') {
              loop.innerHTML = `<li class="smartfilter-no-results-item" style="list-style:none;width:100%;grid-column:1/-1;">${data.html}</li>`;
            } else {
              loop.innerHTML = data.html;
            }
          } else {
            loop.innerHTML = data.html;
          }
        }

        // Hide old static / theme paginations
        const oldPags = document.querySelectorAll('.woocommerce-pagination, .wp-block-query-pagination, .wp-block-woocommerce-product-collection-pagination, .wc-block-pagination, nav.pagination');
        oldPags.forEach(p => { p.style.display = 'none'; });

        // Insert / update pagination
        let existingPag = document.querySelector('.smartfilter-pagination');
        if (existingPag) {
          existingPag.outerHTML = data.pagination || '';
        } else if (data.pagination) {
          loop.insertAdjacentHTML('afterend', data.pagination);
        }

        // Reset infinite loading state & load more button state
        this._isInfiniteLoading = false;
        const remainingLoadBtn = document.querySelector('.smartfilter-load-more-btn');
        if (remainingLoadBtn) {
          remainingLoadBtn.classList.remove('is-loading');
          remainingLoadBtn.disabled = false;
        }

        // Reconnect infinite scroll observer if enabled
        if (window.smartfilter_params?.settings?.ajax_pagination === 'infinite_scroll') {
          this.setupInfiniteObserver(container);
        }

        try {
          if (window.jQuery) {
            window.jQuery(document.body).trigger('wc_fragment_refresh');
            window.jQuery(document.body).trigger('smartfilter_loop_updated');
          }
          document.dispatchEvent(new CustomEvent('smartfilter:loop_updated', { detail: { container, data, append } }));
        } catch (e) {}
      }

      // Render Active Chips
      this.renderActiveChips(container, data.active_chips);

      // Update Facet Counts (Real-time facet pruning)
      this.updateFacetCounts(container, data.facet_counts);

      // Update Result Counter text
      const counterEls = document.querySelectorAll('.smartfilter-result-count, .woocommerce-result-count, .wp-block-woocommerce-product-results-count');
      counterEls.forEach(el => {
        if (data.result_count_text) {
          el.textContent = data.result_count_text;
        }
      });

      // Scroll to top of loop if enabled
      if (!append && window.smartfilter_params?.settings?.scroll_to_top && loop) {
        loop.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }

      // Clear pending button state
      this.clearPendingState(container);
    }

    renderActiveChips(container, chips) {
      const chipsWrap = container.querySelector('.smartfilter-active-chips-wrap');
      const list = container.querySelector('.smartfilter-chips-list');
      const mobileBadge = container.querySelector('.smartfilter-active-count-badge');

      if (!chipsWrap || !list) return;

      if (!chips || !chips.length) {
        chipsWrap.style.display = 'none';
        list.textContent = '';
        if (mobileBadge) mobileBadge.style.display = 'none';
        return;
      }

      chipsWrap.style.display = 'block';
      if (mobileBadge) {
        mobileBadge.textContent = String(chips.length);
        mobileBadge.style.display = 'inline-block';
      }

      list.textContent = '';
      chips.forEach(c => {
        const chipEl = document.createElement('span');
        chipEl.className = 'smartfilter-chip';
        chipEl.setAttribute('data-type', String(c.type || ''));
        chipEl.setAttribute('data-key', String(c.key || ''));
        chipEl.setAttribute('data-value', c.value !== undefined && c.value !== null ? String(c.value) : '');

        const labelEl = document.createElement('span');
        labelEl.textContent = this.decodeBasicEntities(c.label || '');

        const removeEl = document.createElement('span');
        removeEl.className = 'smartfilter-chip-remove';
        removeEl.title = 'Remove';
        removeEl.textContent = '✕';

        chipEl.appendChild(labelEl);
        chipEl.appendChild(removeEl);
        list.appendChild(chipEl);
      });
    }

    removeChip(container, chip) {
      const type = chip.getAttribute('data-type');
      const key = chip.getAttribute('data-key');
      const val = chip.getAttribute('data-value');

      if ('taxonomy' === type && key) {
        // Uncheck checkbox safely without selector injection
        container.querySelectorAll('.smartfilter-input-checkbox').forEach(cb => {
          if (cb.name && cb.name.indexOf(key) !== -1 && cb.value === val) {
            cb.checked = false;
          }
        });

        // Deactivate swatch
        container.querySelectorAll('.smartfilter-swatch-btn').forEach(sw => {
          if (sw.getAttribute('data-tax') === key && sw.getAttribute('data-term-slug') === val) {
            sw.classList.remove('is-active');
          }
        });

        // Reset dropdown
        container.querySelectorAll('.smartfilter-select').forEach(sel => {
          if (sel.name && sel.name.indexOf(key) !== -1 && sel.value === val) {
            sel.value = '';
          }
        });
      } else if ('price' === type) {
        const sliderWrap = container.querySelector('.smartfilter-price-slider-wrap');
        if (sliderWrap) {
          const minRange = sliderWrap.querySelector('.smartfilter-range-min');
          const maxRange = sliderWrap.querySelector('.smartfilter-range-max');
          minRange.value = sliderWrap.getAttribute('data-min');
          maxRange.value = sliderWrap.getAttribute('data-max');
          minRange.dispatchEvent(new Event('input'));
        }
      } else if ('search' === type) {
        const searchInput = container.querySelector('.smartfilter-live-search-input');
        if (searchInput) searchInput.value = '';
      } else if ('rating' === type) {
        const rating = container.querySelector('.smartfilter-input-rating:checked');
        if (rating) rating.checked = false;
      } else if ('stock_status' === type) {
        container.querySelectorAll('.smartfilter-input-stock').forEach(stock => {
          if (stock.value === val) {
            stock.checked = false;
          }
        });
      }

      this.applyFilters(container);
    }

    updateFacetCounts(container, facetCounts) {
      if (!facetCounts) return;

      const countElements = container.querySelectorAll('.smartfilter-count');
      countElements.forEach(el => {
        const key = el.getAttribute('data-count-key');
        if (key) {
          // Format: tax_{taxonomy}_{slug}
          const parts = key.split('_');
          const tax = parts[1];
          const slug = parts.slice(2).join('_');

          const taxFacets = facetCounts['tax_' + tax];
          if (taxFacets && typeof taxFacets[slug] !== 'undefined') {
            const count = taxFacets[slug];
            el.textContent = `(${count})`;
            const listItem = el.closest('.smartfilter-list-item');
            if (listItem) {
              listItem.classList.toggle('is-disabled', count === 0);
            }
          }
        }
      });
    }

    resetFilters(container) {
      // Uncheck all checkboxes & radios
      const inputs = container.querySelectorAll('input[type="checkbox"], input[type="radio"]');
      inputs.forEach(i => i.checked = false);

      // Deactivate all swatches
      const swatches = container.querySelectorAll('.smartfilter-swatch-btn');
      swatches.forEach(s => s.classList.remove('is-active'));

      // Reset selects
      const selects = container.querySelectorAll('.smartfilter-select');
      selects.forEach(s => s.selectedIndex = 0);

      // Reset search
      const searchInput = container.querySelector('.smartfilter-live-search-input');
      if (searchInput) searchInput.value = '';

      // Reset price slider
      const sliderWraps = container.querySelectorAll('.smartfilter-price-slider-wrap');
      sliderWraps.forEach(sliderWrap => {
        const minRange = sliderWrap.querySelector('.smartfilter-range-min');
        const maxRange = sliderWrap.querySelector('.smartfilter-range-max');
        if (minRange && maxRange) {
          minRange.value = sliderWrap.getAttribute('data-min');
          maxRange.value = sliderWrap.getAttribute('data-max');
          minRange.dispatchEvent(new Event('input'));
        }
      });

      this.applyFilters(container);
    }

    updateUrl(filters, paged) {
      if (!window.smartfilter_params?.settings?.enable_url_hash) return;

      const url = new URL(window.location.href);
      // Clean previous filter keys
      Array.from(url.searchParams.keys()).forEach(k => {
        if (k.startsWith('filter_') || ['min_price', 'max_price', 'rating', 'stock_status', 'on_sale', 'orderby', 'sf_s', 'sf_page'].includes(k)) {
          url.searchParams.delete(k);
        }
      });

      // Add active taxonomies
      for (const [tax, terms] of Object.entries(filters.tax)) {
        if (terms && terms.length) {
          url.searchParams.set(`filter_${tax}`, terms.join(','));
        }
      }

      if (filters.min_price) url.searchParams.set('min_price', filters.min_price);
      if (filters.max_price) url.searchParams.set('max_price', filters.max_price);
      if (filters.rating) url.searchParams.set('rating', filters.rating);
      if (filters.stock_status.length) url.searchParams.set('stock_status', filters.stock_status.join(','));
      if (filters.on_sale) url.searchParams.set('on_sale', '1');
      if (filters.s) url.searchParams.set('sf_s', filters.s);
      if (filters.orderby) url.searchParams.set('orderby', filters.orderby);
      if (paged > 1) url.searchParams.set('sf_page', paged);

      window.history.pushState({ path: url.toString() }, '', url.toString());
    }

    parseUrlAndSync(container) {
      const url = new URL(window.location.href);
      let hasFilters = false;

      url.searchParams.forEach((val, key) => {
        if (key.startsWith('filter_')) {
          hasFilters = true;
          const tax = key.replace('filter_', '');
          const terms = val.split(',');
          terms.forEach(t => {
            container.querySelectorAll('.smartfilter-input-checkbox').forEach(cb => {
              if (cb.name && cb.name.indexOf(tax) !== -1 && cb.value === t) {
                cb.checked = true;
                const accItem = cb.closest('.smartfilter-accordion-item');
                if (accItem) {
                  accItem.classList.add('is-open');
                  const p = accItem.querySelector('.smartfilter-accordion-panel');
                  if (p) p.style.display = 'block';
                }
              }
            });

            container.querySelectorAll('.smartfilter-swatch-btn').forEach(sw => {
              if (sw.getAttribute('data-tax') === tax && sw.getAttribute('data-term-slug') === t) {
                sw.classList.add('is-active');
              }
            });

            container.querySelectorAll('.smartfilter-input-radio').forEach(radio => {
              if (radio.name && radio.name.indexOf(tax) !== -1 && radio.value === t) {
                radio.checked = true;
              }
            });

            container.querySelectorAll('.smartfilter-select').forEach(sel => {
              if (sel.name && sel.name.indexOf(tax) !== -1) {
                sel.value = t;
              }
            });
          });
        } else if (key === 'min_price' || key === 'max_price') {
          hasFilters = true;
          const sliderWrap = container.querySelector('.smartfilter-price-slider-wrap');
          if (sliderWrap) {
            const input = key === 'min_price' ? sliderWrap.querySelector('.smartfilter-range-min') : sliderWrap.querySelector('.smartfilter-range-max');
            if (input) {
              input.value = val;
              input.dispatchEvent(new Event('input'));
            }
          }
        } else if (key === 'rating') {
          hasFilters = true;
          container.querySelectorAll('.smartfilter-input-rating').forEach(ratingRadio => {
            if (ratingRadio.value === val) {
              ratingRadio.checked = true;
            }
          });
        } else if (key === 'stock_status') {
          hasFilters = true;
          const stockVals = val.split(',');
          container.querySelectorAll('.smartfilter-input-stock').forEach(stockCb => {
            if (stockVals.indexOf(stockCb.value) !== -1) {
              stockCb.checked = true;
            }
          });
        } else if (key === 'on_sale' && val === '1') {
          hasFilters = true;
          const onSaleCb = container.querySelector('.smartfilter-input-sale');
          if (onSaleCb) onSaleCb.checked = true;
        } else if (key === 'sf_s' || key === 's') {
          hasFilters = true;
          const searchInput = container.querySelector('.smartfilter-live-search-input');
          if (searchInput) searchInput.value = val;
        } else if (key === 'orderby') {
          const sortSelect = container.querySelector('.smartfilter-sort-select');
          if (sortSelect) sortSelect.value = val;
        }
      });

      if (hasFilters) {
        this.applyFilters(container);
      }
    }

    buildFormData(formData, data, parentKey) {
      if (data && typeof data === 'object' && !(data instanceof File)) {
        Object.keys(data).forEach(key => {
          this.buildFormData(formData, data[key], parentKey ? `${parentKey}[${key}]` : key);
        });
      } else if (data !== null && data !== undefined) {
        formData.append(parentKey, data);
      }
    }
  }

  // Initialize engine when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => new SmartFilterEngine());
  } else {
    new SmartFilterEngine();
  }
})();
