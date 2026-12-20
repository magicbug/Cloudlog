<div class="container-xxl awards-page">
    <?php $this->load->view('awards/components/topbar', array(
        'title' => lang('statistics_emeinitials'),
        'subtitle' => 'Track first EME callsign initials by band and mode.',
        'icon' => 'fas fa-moon',
    )); ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="h5 mb-0">Filters</h2>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="openEmeAliasesBtn">
                <i class="fas fa-link me-1"></i><?php echo lang('statistics_eme_aliases'); ?>
                <span id="emeAliasCountBadge" class="badge text-bg-primary rounded-pill ms-1"><?php echo isset($alias_count) ? (int) $alias_count : 0; ?></span>
            </button>
        </div>
        <div class="card-body">
            <form id="emeFiltersForm"
                  class="form"
                  hx-post="<?php echo site_url('emeinitials/component_eme_results'); ?>"
                  hx-target="#emeResults"
                  hx-swap="innerHTML"
                  hx-trigger="change from:select, submit">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="band"><?php echo lang('gen_hamradio_band') ?></label>
                        <select id="band" name="band" class="form-select">
                            <option value="All"><?php echo lang('general_word_all') ?></option>
                            <?php foreach($worked_bands as $band) {
                                echo '<option value="' . $band . '">' . $band . '</option>' . "\n";
                            } ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="mode"><?php echo lang('gen_hamradio_mode') ?></label>
                        <select id="mode" name="mode" class="form-select">
                            <option value="All"><?php echo lang('general_word_all') ?></option>
                            <?php foreach($worked_modes as $mode) {
                                $escaped_mode = htmlspecialchars($mode, ENT_QUOTES, 'UTF-8');
                                echo '<option value="' . $escaped_mode . '">' . $escaped_mode . '</option>' . "\n";
                            } ?>
                        </select>
                    </div>

                    <div class="col-md-4 d-flex justify-content-md-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="emeResetButton">Reset</button>
                        <button id="button1id" type="submit" class="btn btn-primary"><?php echo lang('filter_options_show') ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div id="emeResults"
         hx-post="<?php echo site_url('emeinitials/component_eme_results'); ?>"
         hx-target="this"
         hx-swap="innerHTML"
         hx-include="#emeFiltersForm"
         hx-trigger="load, emeAliasesChanged from:body"></div>
</div>

<div class="modal fade" id="emeAliasesModal" tabindex="-1" aria-labelledby="emeAliasesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="emeAliasesModalLabel">
                        <i class="fas fa-link me-2"></i><?php echo lang('statistics_eme_aliases'); ?>
                    </h5>
                    <div class="small text-muted"><?php echo lang('statistics_eme_aliases_help'); ?></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="emeAliasesModalBody">
                <div class="text-center py-4 text-muted">
                    <div class="spinner-border spinner-border-sm me-2" role="status"></div>Loading...
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const aliasesUrl = <?php echo json_encode(site_url('emeinitials/component_aliases')); ?>;
    const tileUrl = <?php echo json_encode($this->optionslib->get_option('option_map_tile_server') ?: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'); ?>;
    const tileAttrib = <?php echo json_encode($this->optionslib->get_option('option_map_tile_server_copyright') ?: '&copy; OpenStreetMap contributors'); ?>;

    let emeMap = null;
    let emeGridLayers = {};
    let emeAllBounds = [];
    let activeGridFilter = '';

    function maidenheadBounds(grid) {
        if (!grid || grid.length < 4) return null;
        const g = grid.toUpperCase();
        if (!/^[A-R]{2}[0-9]{2}$/.test(g.substring(0, 4))) return null;
        const lonMin = (g.charCodeAt(0) - 65) * 20 - 180 + parseInt(g.charAt(2), 10) * 2;
        const latMin = (g.charCodeAt(1) - 65) * 10 - 90 + parseInt(g.charAt(3), 10) * 1;
        return [[latMin, lonMin], [latMin + 1, lonMin + 2]];
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function applyTableFilters() {
        const searchInput = document.getElementById('emeTableSearch');
        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const rows = document.querySelectorAll('#emeInitialsTable tbody tr.eme-initial-row');
        let visibleCount = 0;

        rows.forEach(function (row) {
            const matchesGrid = !activeGridFilter || row.getAttribute('data-grid4') === activeGridFilter;
            const matchesSearch = !query || (row.getAttribute('data-search') || '').indexOf(query) !== -1;
            const show = matchesGrid && matchesSearch;
            row.classList.toggle('d-none', !show);
            if (show) visibleCount++;
        });

        const countBadge = document.getElementById('emeVisibleCountBadge');
        if (countBadge) {
            countBadge.textContent = visibleCount;
        }

        const gridBadge = document.getElementById('emeGridFilterBadge');
        if (gridBadge) {
            if (activeGridFilter) {
                gridBadge.innerHTML = 'Grid: ' + escapeHtml(activeGridFilter) + ' &times;';
                gridBadge.classList.remove('d-none');
                gridBadge.classList.add('d-inline-flex');
            } else {
                gridBadge.classList.add('d-none');
                gridBadge.classList.remove('d-inline-flex');
            }
        }

        // Update selected style on map
        Object.keys(emeGridLayers).forEach(function (g) {
            const entry = emeGridLayers[g];
            if (activeGridFilter && g === activeGridFilter) {
                entry.rect.setStyle(entry.selectedStyle);
                entry.rect.bringToFront();
            } else {
                entry.rect.setStyle(entry.baseStyle);
            }
        });
    }

    function syncEmeGridMapFullscreenState() {
        const body = document.querySelector('.eme-grid-map-body');
        if (!body || !emeMap) {
            return;
        }
        const container = emeMap.getContainer();
        const isFullscreen = !!emeMap._isFullscreen
            || (container && container.classList.contains('leaflet-pseudo-fullscreen'));
        body.classList.toggle('eme-grid-map-fs', isFullscreen);
    }

    function clearEmeGridMapFullscreenState() {
        const body = document.querySelector('.eme-grid-map-body');
        if (body) {
            body.classList.remove('eme-grid-map-fs');
        }
    }

    function destroyEmeGridMap() {
        if (!emeMap) {
            return;
        }

        const container = emeMap.getContainer();
        if (emeMap._isFullscreen) {
            try {
                emeMap.toggleFullscreen();
            } catch (e) {
                /* ignore teardown errors */
            }
        }
        if (container) {
            L.DomUtil.removeClass(container, 'leaflet-pseudo-fullscreen');
        }
        clearEmeGridMapFullscreenState();

        emeMap.remove();
        emeMap = null;
        emeGridLayers = {};
    }

    function refreshEmeGridMapLayout() {
        if (!emeMap) {
            return;
        }
        emeMap.invalidateSize();
        if (emeAllBounds.length > 0) {
            emeMap.fitBounds(emeAllBounds, { padding: [20, 20], maxZoom: 6 });
        }
    }

    function scheduleEmeGridMapLayout() {
        if (!emeMap) {
            return;
        }
        requestAnimationFrame(function () {
            refreshEmeGridMapLayout();
            requestAnimationFrame(refreshEmeGridMapLayout);
        });
    }

    function initEmeGridMap() {
        destroyEmeGridMap();
        emeAllBounds = [];
        activeGridFilter = '';

        const mapEl = document.getElementById('emeGridMap');
        const dataEl = document.getElementById('emeGridMapData');
        if (!mapEl || !dataEl || typeof L === 'undefined') {
            return;
        }

        if (mapEl._leaflet_id) {
            mapEl._leaflet_id = undefined;
        }

        let grids = [];
        try {
            grids = JSON.parse(dataEl.textContent || '[]');
        } catch (e) {
            grids = [];
        }

        emeMap = L.map(mapEl, {
            center: [20, 0],
            zoom: 2,
            minZoom: 1,
            maxZoom: 12,
            worldCopyJump: true,
            fullscreenControl: true,
            fullscreenControlOptions: { position: 'topleft' }
        });

        L.tileLayer(tileUrl, {
            minZoom: 1,
            maxZoom: 12,
            attribution: tileAttrib
        }).addTo(emeMap);

        emeMap.on('enterFullscreen exitFullscreen', syncEmeGridMapFullscreenState);

        grids.forEach(function (item) {
            const b = maidenheadBounds(item.grid);
            if (!b) return;
            emeAllBounds.push(b[0], b[1]);

            const baseStyle = { color: '#0b5ed7', weight: 1.2, fillColor: '#3b82f6', fillOpacity: 0.45 };
            const hoverStyle = { color: '#084298', weight: 2.2, fillColor: '#60a5fa', fillOpacity: 0.72 };
            const selectedStyle = { color: '#157347', weight: 2.5, fillColor: '#198754', fillOpacity: 0.65 };

            const callPreview = (item.callsigns || []).slice(0, 6).map(escapeHtml).join(', ');
            const extra = (item.callsigns && item.callsigns.length > 6) ? ' +' + (item.callsigns.length - 6) + ' more' : '';
            const label = item.count === 1 ? '1 initial' : item.count + ' initials';

            const rect = L.rectangle(b, baseStyle).addTo(emeMap);
            rect.bindTooltip(
                '<strong>' + escapeHtml(item.grid) + '</strong> &middot; ' + label +
                '<br><span style="font-size:0.85em;">' + callPreview + extra + '</span>',
                { sticky: true, direction: 'top' }
            );

            rect.on('mouseover', function () {
                if (activeGridFilter !== item.grid) {
                    rect.setStyle(hoverStyle);
                    rect.bringToFront();
                }
            });
            rect.on('mouseout', function () {
                if (activeGridFilter !== item.grid) {
                    rect.setStyle(baseStyle);
                }
            });
            rect.on('click', function () {
                activeGridFilter = (activeGridFilter === item.grid) ? '' : item.grid;
                applyTableFilters();
            });

            emeGridLayers[item.grid] = {
                rect: rect,
                bounds: b,
                baseStyle: baseStyle,
                hoverStyle: hoverStyle,
                selectedStyle: selectedStyle
            };
        });

        emeMap.whenReady(scheduleEmeGridMapLayout);
    }

    function openEmeAliasesModal(prefillCallsign) {
        const modalEl = document.getElementById('emeAliasesModal');
        if (!modalEl) {
            return;
        }

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        const targetUrl = prefillCallsign
            ? aliasesUrl + '?alias=' + encodeURIComponent(prefillCallsign)
            : aliasesUrl;

        if (window.htmx) {
            htmx.ajax('GET', targetUrl, { target: '#emeAliasesModalBody', swap: 'innerHTML' });
        }
    }

    document.addEventListener('click', function (event) {
        if (event.target && event.target.id === 'emeResetButton') {
            const form = document.getElementById('emeFiltersForm');
            if (!form) {
                return;
            }

            form.reset();
            if (window.htmx) {
                htmx.trigger(form, 'submit');
            }
            return;
        }

        if (event.target.closest('#emeFitMapBtn')) {
            if (emeMap) {
                if (emeAllBounds.length > 0) {
                    emeMap.fitBounds(emeAllBounds, { padding: [20, 20], maxZoom: 6 });
                } else {
                    emeMap.setView([20, 0], 2);
                }
            }
            return;
        }

        if (event.target.closest('#emeGridFilterBadge')) {
            activeGridFilter = '';
            applyTableFilters();
            return;
        }

        const panLink = event.target.closest('.eme-grid-pan');
        if (panLink) {
            event.preventDefault();
            const g4 = panLink.getAttribute('data-grid4');
            if (emeMap && g4 && emeGridLayers[g4]) {
                emeMap.fitBounds(emeGridLayers[g4].bounds, { padding: [40, 40], maxZoom: 7 });
                emeGridLayers[g4].rect.openTooltip();
            }
            return;
        }

        const openBtn = event.target.closest('#openEmeAliasesBtn');
        if (openBtn) {
            openEmeAliasesModal('');
            return;
        }

        const linkBtn = event.target.closest('.eme-link-alias-btn');
        if (linkBtn) {
            openEmeAliasesModal(linkBtn.getAttribute('data-callsign') || '');
        }
    });

    document.addEventListener('input', function (event) {
        if (event.target && event.target.id === 'emeTableSearch') {
            applyTableFilters();
        }
    });

    document.addEventListener('mouseover', function (event) {
        const row = event.target.closest('#emeInitialsTable tbody tr.eme-initial-row');
        if (!row) return;
        const g4 = row.getAttribute('data-grid4');
        if (g4 && emeGridLayers[g4] && activeGridFilter !== g4) {
            emeGridLayers[g4].rect.setStyle(emeGridLayers[g4].hoverStyle);
            emeGridLayers[g4].rect.bringToFront();
        }
    });

    document.addEventListener('mouseout', function (event) {
        const row = event.target.closest('#emeInitialsTable tbody tr.eme-initial-row');
        if (!row) return;
        const g4 = row.getAttribute('data-grid4');
        if (g4 && emeGridLayers[g4] && activeGridFilter !== g4) {
            emeGridLayers[g4].rect.setStyle(emeGridLayers[g4].baseStyle);
        }
    });

    document.addEventListener('htmx:beforeSwap', function (event) {
        if (event.detail && event.detail.target && event.detail.target.id === 'emeResults') {
            destroyEmeGridMap();
        }
    });

    function onEmeResultsLoaded() {
        initEmeGridMap();
    }

    document.addEventListener('htmx:afterSettle', function (event) {
        if (!event.detail || !event.detail.target) {
            return;
        }
        if (event.detail.target.id === 'emeResults') {
            onEmeResultsLoaded();
        }
    });

    document.addEventListener('htmx:afterSwap', function (event) {
        if (!event.detail || !event.detail.target) {
            return;
        }
        if (event.detail.target.id === 'emeAliasesModalBody') {
            const aliasInput = document.getElementById('emeAliasInput');
            const canonicalInput = document.getElementById('emeCanonicalInput');
            if (aliasInput && aliasInput.value.trim() !== '' && canonicalInput) {
                canonicalInput.focus();
            } else if (aliasInput) {
                aliasInput.focus();
            }
        }
    });
})();
</script>
