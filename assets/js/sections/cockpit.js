(function() {
	if (window.__cloudlogCockpitInit) {
		return;
	}
	window.__cloudlogCockpitInit = true;

	var cfg = window.cloudlogCockpitConfig || {};
	var STORAGE_KEY = 'cloudlog.cockpit.layout.v1';
	var DEFAULT_QSO_FIELDS = ['name', 'locator', 'pota', 'comment'];
	var FIELD_PRESETS = {
		minimal: [],
		hf: ['name', 'qth', 'locator', 'tx_pwr', 'iota', 'comment'],
		pota: ['name', 'locator', 'pota', 'sota', 'wwff', 'comment'],
		sat: ['name', 'locator', 'prop_mode', 'sat', 'freq_rx', 'comment']
	};
	var DEFAULT_LAYOUT = {
		left: ['cat', 'rotator', 'qso', 'session'],
		right: ['map', 'spots'],
		hidden: [],
		split: '5-7',
		qsoFields: DEFAULT_QSO_FIELDS.slice()
	};

	var layout = null;
	var customiseMode = false;
	var draggedId = null;

	var apiSpots = [];
	var dxcSpotsMap = new Map();
	var dxcWorkedCache = {};
	var dxcWs = null;
	var dxcReconnectTimer = null;
	var dxcRenderTimer = null;
	var dxcCheckTimer = null;
	var activeSource = 'all';
	var neededOnly = false;
	var hideRbn = false;
	var bandFilter = 'all';
	var selectedSpotId = null;

	var currentRotAz = 0;
	var targetRotAz = null;
	var mapInst = null;
	var spotMarkersLayer = null;
	var pathLayer = null;

	function toast(msg, tone) {
		if (typeof window.cloudlogToast === 'function') {
			window.cloudlogToast(msg, tone || 'info');
		}
	}

	function slashZero(str) {
		return String(str || '').replace(/0/g, 'Ø');
	}

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function loadInitialLayout() {
		if (cfg.savedLayout && Array.isArray(cfg.savedLayout.left) && Array.isArray(cfg.savedLayout.right)) {
			return {
				left: cfg.savedLayout.left.slice(),
				right: cfg.savedLayout.right.slice(),
				hidden: Array.isArray(cfg.savedLayout.hidden) ? cfg.savedLayout.hidden.slice() : [],
				split: cfg.savedLayout.split || '5-7',
				qsoFields: Array.isArray(cfg.savedLayout.qsoFields) ? cfg.savedLayout.qsoFields.slice() : DEFAULT_QSO_FIELDS.slice()
			};
		}
		try {
			var raw = localStorage.getItem(STORAGE_KEY);
			if (raw) {
				var parsed = JSON.parse(raw);
				if (parsed && Array.isArray(parsed.left) && Array.isArray(parsed.right)) {
					return {
						left: parsed.left,
						right: parsed.right,
						hidden: Array.isArray(parsed.hidden) ? parsed.hidden : [],
						split: parsed.split || '5-7',
						qsoFields: Array.isArray(parsed.qsoFields) ? parsed.qsoFields : DEFAULT_QSO_FIELDS.slice()
					};
				}
			}
		} catch (e) {}
		return JSON.parse(JSON.stringify(DEFAULT_LAYOUT));
	}

	function applyQsoFields() {
		var enabled = Array.isArray(layout.qsoFields) ? layout.qsoFields : DEFAULT_QSO_FIELDS;
		document.querySelectorAll('.cockpit-opt-field').forEach(function(el) {
			var key = el.getAttribute('data-qso-field');
			var show = enabled.indexOf(key) !== -1;
			el.classList.toggle('d-none', !show);
		});
		document.querySelectorAll('.cockpit-qso-field-toggle').forEach(function(cb) {
			cb.checked = enabled.indexOf(cb.getAttribute('data-field')) !== -1;
		});
	}

	function persistLayout() {
		try {
			localStorage.setItem(STORAGE_KEY, JSON.stringify(layout));
		} catch (e) {}
		if (cfg.urls && cfg.urls.saveLayout) {
			$.post(cfg.urls.saveLayout, { layout: JSON.stringify(layout) });
		}
	}

	function applyLayout(shouldSave) {
		var colLeft = document.getElementById('cockpitColLeft');
		var colRight = document.getElementById('cockpitColRight');
		var bank = document.getElementById('cockpitWidgetBank');
		if (!colLeft || !colRight || !bank) return;

		var parts = (layout.split || '5-7').split('-');
		colLeft.className = 'col-12 col-lg-' + parts[0] + ' d-flex flex-column gap-3 cockpit-drop-zone';
		colRight.className = 'col-12 col-lg-' + parts[1] + ' d-flex flex-column gap-3 cockpit-drop-zone';

		var splitSel = document.getElementById('cockpitSplitSelect');
		if (splitSel) splitSel.value = layout.split || '5-7';

		var allIds = ['cat', 'rotator', 'qso', 'session', 'map', 'spots'];
		allIds.forEach(function(id) {
			var el = document.querySelector('.cockpit-widget[data-widget-id="' + id + '"]');
			if (el) bank.appendChild(el);
		});

		function mountList(list, target) {
			list.forEach(function(id) {
				if (layout.hidden.indexOf(id) !== -1) return;
				var el = document.querySelector('.cockpit-widget[data-widget-id="' + id + '"]');
				if (el) target.appendChild(el);
			});
		}

		mountList(layout.left, colLeft);
		mountList(layout.right, colRight);

		document.querySelectorAll('.cockpit-widget-toggle').forEach(function(cb) {
			cb.checked = layout.hidden.indexOf(cb.getAttribute('data-widget')) === -1;
		});

		document.querySelectorAll('.cockpit-widget').forEach(function(w) {
			var wid = w.getAttribute('data-widget-id');
			w.setAttribute('draggable', 'true');
			var moveWrap = w.querySelector('.cockpit-move-btns');
			if (moveWrap) {
				moveWrap.classList.toggle('d-none', !customiseMode);
				moveWrap.classList.toggle('d-inline-flex', customiseMode);
				moveWrap.innerHTML =
					'<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="up" data-wid="' + wid + '" title="Move up">&uarr;</button>' +
					'<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="down" data-wid="' + wid + '" title="Move down">&darr;</button>' +
					'<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="swap" data-wid="' + wid + '" title="Move to other column">&#8644;</button>';
			}
		});

		if (mapInst) {
			setTimeout(function() {
				try { mapInst.invalidateSize(); } catch (e) {}
			}, 120);
		}

		applyQsoFields();

		if (shouldSave) {
			persistLayout();
		}
	}

	function moveWidget(wid, dir) {
		var inLeft = layout.left.indexOf(wid) !== -1;
		var arr = inLeft ? layout.left : layout.right;
		var other = inLeft ? layout.right : layout.left;
		var idx = arr.indexOf(wid);
		if (idx === -1) return;

		if (dir === 'up' && idx > 0) {
			var tmpU = arr[idx - 1];
			arr[idx - 1] = arr[idx];
			arr[idx] = tmpU;
		} else if (dir === 'down' && idx < arr.length - 1) {
			var tmpD = arr[idx + 1];
			arr[idx + 1] = arr[idx];
			arr[idx] = tmpD;
		} else if (dir === 'swap') {
			arr.splice(idx, 1);
			other.push(wid);
		}
		applyLayout(true);
	}

	// UTC Clock & hidden start_date / start_time sync
	function tickClock() {
		var d = new Date();
		var pad = function(n) { return String(n).padStart(2, '0'); };
		var clockEl = document.getElementById('cockpitUtcClock');
		if (clockEl) {
			clockEl.textContent = pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + ':' + pad(d.getUTCSeconds()) + ' UTC';
		}
		var sd = document.getElementById('cockpitStartDate');
		var st = document.getElementById('cockpitStartTime');
		if (sd) sd.value = pad(d.getUTCDate()) + '-' + pad(d.getUTCMonth() + 1) + '-' + d.getUTCFullYear();
		if (st) st.value = pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + ':' + pad(d.getUTCSeconds());
	}

	// Rotator Compass UI
	function updateCompassUI() {
		function setNeedle(elId, deg, len) {
			var el = document.getElementById(elId);
			if (!el) return;
			var rad = (deg - 90) * (Math.PI / 180);
			el.setAttribute('x2', (55 + Math.cos(rad) * len).toFixed(1));
			el.setAttribute('y2', (55 + Math.sin(rad) * len).toFixed(1));
		}
		setNeedle('cockpitRotCurrentLine', currentRotAz, 36);
		var azEl = document.getElementById('cockpitRotAz');
		if (azEl) azEl.textContent = Math.round(currentRotAz);

		var tLine = document.getElementById('cockpitRotTargetLine');
		var tText = document.getElementById('cockpitRotTargetText');
		var spBtn = document.getElementById('cockpitTurnSpBtn');
		var lpBtn = document.getElementById('cockpitTurnLpBtn');

		if (targetRotAz !== null && !isNaN(targetRotAz)) {
			var lp = Math.round((targetRotAz + 180) % 360);
			if (tLine) {
				tLine.style.display = '';
				setNeedle('cockpitRotTargetLine', targetRotAz, 40);
			}
			if (tText) tText.textContent = 'SP ' + Math.round(targetRotAz) + '° · LP ' + lp + '°';
			if (spBtn) {
				spBtn.disabled = false;
				spBtn.textContent = 'Turn to ' + Math.round(targetRotAz) + '°';
			}
			if (lpBtn) lpBtn.disabled = false;
		} else {
			if (tLine) tLine.style.display = 'none';
			if (tText) tText.textContent = 'Target: —';
			if (spBtn) {
				spBtn.disabled = true;
				spBtn.textContent = 'Turn Short Path';
			}
			if (lpBtn) lpBtn.disabled = true;
		}
	}

	function commandRotator(az) {
		var rotSel = document.getElementById('cockpitRotatorSelect');
		var rotId = rotSel ? parseInt(rotSel.value, 10) : 0;
		if (!rotId) {
			toast('Select a rotator in the Rotator widget first', 'warning');
			return;
		}
		$.post(cfg.urls.rotatorPoint, { rotator_id: rotId, azimuth: Math.round(az) }, function(res) {
			if (res && res.success) {
				toast('Rotator command queued: ' + Math.round(az) + '°', 'success');
			} else {
				toast((res && res.message) ? res.message : 'Failed to queue rotator command', 'danger');
			}
		}, 'json');
	}

	// CAT QSY
	function sendCatQsy(freqMhz, band, mode) {
		var freqHz = Math.round(parseFloat(freqMhz) * 1000000);
		if (!isNaN(freqHz) && freqHz > 0) {
			$('#cockpitVfoFreq').text(parseFloat(freqMhz).toFixed(3));
			$('#cockpitFreq').val(freqHz);
		}
		if (band) {
			$('#cockpitCatBand').text(band);
			$('#cockpitBand').val(band);
		}
		if (mode) {
			var normMode = (mode === 'USB' || mode === 'LSB') ? 'SSB' : mode;
			$('#cockpitCatMode').text(normMode);
			$('#cockpitMode').val(normMode);
			var defRst = (normMode === 'CW') ? '599' : ((normMode === 'FT8' || normMode === 'FT4') ? '-10' : '59');
			$('#cockpitRstS').val(defRst);
			$('#cockpitRstR').val(defRst);
		}

		var radioSel = document.getElementById('cockpitRadioSelect');
		var radioId = radioSel ? parseInt(radioSel.value, 10) : 0;
		if (radioId > 0 && cfg.urls && cfg.urls.qsy) {
			$.ajax({
				url: cfg.urls.qsy,
				type: 'POST',
				contentType: 'application/json',
				data: JSON.stringify({ radio_id: radioId, frequency: parseFloat(freqMhz), mode: mode || '' }),
				success: function(res) {
					if (res && res.success) {
						toast('QSY sent: ' + parseFloat(freqMhz).toFixed(3) + ' MHz ' + (mode || ''), 'success');
					}
				}
			});
		}
	}

	// Poll live CAT & Rotator hardware every 3 seconds
	function pollHardware() {
		if (!cfg.urls || !cfg.urls.hardware) return;
		$.getJSON(cfg.urls.hardware, function(res) {
			if (!res || !res.ok) return;

			var catPill = document.getElementById('cockpitCatPill');
			var radioSel = document.getElementById('cockpitRadioSelect');
			if (Array.isArray(res.radios) && res.radios.length > 0) {
				var activeId = radioSel ? parseInt(radioSel.value, 10) : 0;
				if (activeId === 0 && radioSel && radioSel.options.length > 1) {
					radioSel.value = String(res.radios[0].id);
					activeId = res.radios[0].id;
				}
				var matchedRadio = res.radios.find(function(r) { return r.id === activeId; }) || res.radios[0];
				if (matchedRadio) {
					if (catPill) {
						catPill.className = 'badge text-bg-success';
						catPill.textContent = 'CAT: ' + matchedRadio.name;
					}
					if (matchedRadio.frequency_mhz) {
						$('#cockpitVfoFreq').text(matchedRadio.frequency_mhz);
					}
					if (matchedRadio.mode) {
						$('#cockpitCatMode').text(matchedRadio.mode);
					}
					if (matchedRadio.power !== null) {
						$('#cockpitCatPower').text(matchedRadio.power + ' W');
					}
				}
			} else if (catPill) {
				catPill.className = 'badge text-bg-secondary';
				catPill.textContent = 'CAT: Offline';
			}

			var rotSel = document.getElementById('cockpitRotatorSelect');
			if (Array.isArray(res.rotators) && res.rotators.length > 0) {
				var rotId = rotSel ? parseInt(rotSel.value, 10) : 0;
				if (rotId === 0 && rotSel && rotSel.options.length > 1) {
					rotSel.value = String(res.rotators[0].id);
					rotId = res.rotators[0].id;
				}
				var matchedRot = res.rotators.find(function(r) { return r.id === rotId; }) || res.rotators[0];
				if (matchedRot && typeof matchedRot.azimuth === 'number') {
					currentRotAz = matchedRot.azimuth;
					updateCompassUI();
				}
			}
		});
	}

	// Leaflet Greyline + Spots Map
	function initMap() {
		var el = document.getElementById('cockpitMap');
		if (!el || typeof L === 'undefined') return;
		mapInst = L.map('cockpitMap').setView([cfg.homeLat || 35, cfg.homeLng || 0], 2);
		L.tileLayer(cfg.tileServer, {
			maxZoom: 12,
			attribution: cfg.tileAttribution
		}).addTo(mapInst);

		if (typeof L.terminator === 'function') {
			L.terminator({ fillOpacity: 0.22, color: '#f59e0b', weight: 1 }).addTo(mapInst);
		}

		if (cfg.homeLat !== null && cfg.homeLng !== null) {
			L.circleMarker([cfg.homeLat, cfg.homeLng], {
				radius: 6, color: '#ffffff', fillColor: '#0d6efd', fillOpacity: 1, weight: 2
			}).addTo(mapInst).bindPopup((cfg.stationCallsign || 'Home') + ' (' + (cfg.stationGrid || '') + ')');
		}

		pathLayer = L.layerGroup().addTo(mapInst);
		spotMarkersLayer = L.layerGroup().addTo(mapInst);
	}

	function drawPathTo(lat, lng, label) {
		if (!mapInst || !pathLayer) return;
		pathLayer.clearLayers();
		if (lat === null || lng === null || isNaN(lat) || isNaN(lng)) return;

		L.circleMarker([lat, lng], {
			radius: 6.5, color: '#ffffff', fillColor: '#dc3545', fillOpacity: 1, weight: 2
		}).addTo(pathLayer).bindPopup(label || '');

		if (cfg.homeLat !== null && cfg.homeLng !== null) {
			var opts = { weight: 2.2, opacity: 0.8, color: '#0d6efd', dashArray: '5, 5', steps: 36 };
			if (typeof L.geodesic === 'function') {
				L.geodesic([[cfg.homeLat, cfg.homeLng], [lat, lng]], opts).addTo(pathLayer);
			} else {
				L.polyline([[cfg.homeLat, cfg.homeLng], [lat, lng]], opts).addTo(pathLayer);
			}
			var bounds = L.latLngBounds([[cfg.homeLat, cfg.homeLng], [lat, lng]]);
			mapInst.fitBounds(bounds.pad(0.25), { maxZoom: 6 });
		}
	}

	function formatRelativeAge(tsSec) {
		var diffMin = Math.max(0, Math.floor((Date.now() / 1000 - tsSec) / 60));
		if (diffMin < 1) return '<1m';
		if (diffMin < 60) return diffMin + 'm';
		return Math.floor(diffMin / 60) + 'h';
	}

	function detectDxcCatMode(spot, freqKhz) {
		var comment = String(spot.comment || '').toUpperCase();
		var detected = (typeof DXCluster !== 'undefined' && DXCluster.detectMode)
			? DXCluster.detectMode(spot)
			: 'ssb';
		if (detected === 'cw') return 'CW';
		if (detected === 'digi') {
			if (comment.indexOf('FT4') !== -1) return 'FT4';
			if (comment.indexOf('RTTY') !== -1) return 'RTTY';
			if (comment.indexOf('JS8') !== -1) return 'JS8';
			if (comment.indexOf('PSK') !== -1) return 'PSK31';
			return 'FT8';
		}
		if (comment.indexOf('FM') !== -1) return 'FM';
		if (comment.indexOf('AM') !== -1) return 'AM';
		return freqKhz < 10000 ? 'LSB' : 'USB';
	}

	function updateDxcStatus(state, text) {
		var el = document.getElementById('cockpitDxcStatus');
		if (!el) return;
		el.className = 'badge ' + (state === 'connected' ? 'text-bg-success' : (state === 'error' ? 'text-bg-danger' : 'text-bg-secondary'));
		el.textContent = text;
	}

	function scheduleDxcRender() {
		if (dxcRenderTimer) return;
		dxcRenderTimer = setTimeout(function() {
			dxcRenderTimer = null;
			renderSpots();
			scheduleDxcWorkedCheck();
		}, 250);
	}

	function scheduleDxcWorkedCheck() {
		clearTimeout(dxcCheckTimer);
		dxcCheckTimer = setTimeout(checkDxcWorkedStatus, 500);
	}

	function checkDxcWorkedStatus() {
		if (!cfg.urls || !cfg.urls.checkWorked) return;
		var batch = [];
		var seenCalls = {};
		dxcSpotsMap.forEach(function(s) {
			if (batch.length >= 35) return;
			if (hideRbn && s.is_rbn) return;
			var key = s.call + '|' + s.band;
			if (dxcWorkedCache[key] || seenCalls[s.call]) return;
			seenCalls[s.call] = true;
			batch.push({ callsign: s.call, band: s.band });
		});
		if (batch.length === 0) return;

		fetch(cfg.urls.checkWorked, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ callsigns: batch })
		})
		.then(function(r) { return r.json(); })
		.then(function(data) {
			if (!data || !data.success || !data.results) return;
			Object.keys(data.results).forEach(function(call) {
				var res = data.results[call];
				var key = String(call).toUpperCase() + '|' + String(res.band || '');
				dxcWorkedCache[key] = res;
				var existing = dxcSpotsMap.get(key);
				if (existing) {
					applyWorkedStatusToDxcSpot(existing, res);
				}
			});
			renderSpots();
		})
		.catch(function() {});
	}

	function applyWorkedStatusToDxcSpot(spot, status) {
		if (!status) return;
		spot.country = status.country || spot.country || '';
		if (status.dxcc && !status.dxcc_worked_overall) {
			spot.need = 'new_dxcc';
			spot.need_label = 'New DXCC';
		} else if (status.dxcc && !status.dxcc_worked_on_band) {
			spot.need = 'new_slot';
			spot.need_label = 'New ' + spot.band;
		} else if (status.worked_on_band) {
			spot.need = 'worked';
			spot.need_label = 'Worked';
		} else if (!status.worked_overall) {
			spot.need = 'new_call';
			spot.need_label = 'New Call';
		} else {
			spot.need = 'new_slot';
			spot.need_label = 'New ' + spot.band;
		}
	}

	function handleDxcSpotMessage(raw) {
		var call = String(raw.dx || '').trim().toUpperCase();
		var freqKhz = parseFloat(raw.frequency);
		if (!call || isNaN(freqKhz) || freqKhz <= 0) return;

		var band = (typeof DXCluster !== 'undefined' && DXCluster.getBandFromFrequency)
			? DXCluster.getBandFromFrequency(freqKhz)
			: 'unknown';
		if (band === 'unknown') return;

		var mode = detectDxcCatMode(raw, freqKhz);
		var spotter = String(raw.spotter || '').trim().toUpperCase();
		var isRbn = (typeof DXCluster !== 'undefined' && DXCluster.isRbnSpot)
			? DXCluster.isRbnSpot(spotter)
			: /\-#+$/.test(spotter);
		var key = call + '|' + band;
		var nowSec = Math.floor(Date.now() / 1000);

		var spot = {
			id: 'dx-' + key,
			source: 'dx',
			call: call,
			freq_mhz: (freqKhz / 1000).toFixed(3),
			band: band,
			mode: mode,
			grid: '',
			ref: '',
			name: '',
			country: '',
			comment: String(raw.comment || '').trim(),
			spotter: spotter,
			is_rbn: isRbn,
			timestamp: nowSec,
			lat: null,
			lng: null,
			distance: null,
			unit: cfg.unitLabel || 'km',
			bearing: null,
			need: 'dx',
			need_label: isRbn ? 'DX · RBN' : 'DX Cluster'
		};

		if (dxcWorkedCache[key]) {
			applyWorkedStatusToDxcSpot(spot, dxcWorkedCache[key]);
		}

		// Re-insert so Map maintains newest-last order
		dxcSpotsMap.delete(key);
		dxcSpotsMap.set(key, spot);

		// Cap at 120 live DX spots & trim older than 2 hours
		var cutoff = nowSec - 7200;
		dxcSpotsMap.forEach(function(val, k) {
			if (val.timestamp < cutoff || dxcSpotsMap.size > 120) {
				dxcSpotsMap.delete(k);
			}
		});

		scheduleDxcRender();
	}

	function connectDxcWebSocket() {
		var wsUrl = (cfg.urls && cfg.urls.dxcWs) ? cfg.urls.dxcWs : 'wss://dxc.cloudlog.org';
		if (dxcReconnectTimer) {
			clearTimeout(dxcReconnectTimer);
			dxcReconnectTimer = null;
		}
		updateDxcStatus('connecting', 'DX: Connecting…');
		try {
			dxcWs = new WebSocket(wsUrl);
		} catch (e) {
			updateDxcStatus('error', 'DX: Offline');
			return;
		}

		dxcWs.onopen = function() {
			updateDxcStatus('connected', 'DX: Live');
		};

		dxcWs.onmessage = function(event) {
			try {
				var data = JSON.parse(event.data);
				if (data && data.type === 'spot') {
					handleDxcSpotMessage(data);
				}
			} catch (e) {}
		};

		dxcWs.onclose = function() {
			updateDxcStatus('connecting', 'DX: Reconnecting…');
			dxcReconnectTimer = setTimeout(connectDxcWebSocket, 3000);
		};

		dxcWs.onerror = function() {
			updateDxcStatus('error', 'DX: Error');
		};
	}

	function getCombinedSpots() {
		var all = apiSpots.slice();
		dxcSpotsMap.forEach(function(s) {
			all.push(s);
		});
		all.sort(function(a, b) {
			return (b.timestamp || 0) - (a.timestamp || 0);
		});
		return all;
	}

	function getFilteredSpots() {
		return getCombinedSpots().filter(function(s) {
			if (activeSource !== 'all' && s.source !== activeSource) return false;
			if (hideRbn && s.is_rbn) return false;
			if (neededOnly && s.need === 'worked') return false;
			if (bandFilter !== 'all' && s.band !== bandFilter) return false;
			return true;
		});
	}

	function renderSpots() {
		var tbody = document.getElementById('cockpitSpotsBody');
		var meta = document.getElementById('cockpitSpotsMeta');
		if (!tbody) return;

		var visible = getFilteredSpots();
		if (meta) meta.textContent = visible.length + ' live spot' + (visible.length === 1 ? '' : 's');

		if (visible.length === 0) {
			tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">No spots match the current filter.</td></tr>';
		} else {
			tbody.innerHTML = visible.slice(0, 80).map(function(s) {
				var selCls = s.id === selectedSpotId ? ' is-selected' : '';
				var badgeCls = 'text-bg-light border text-body';
				if (s.need === 'new_dxcc' || s.need === 'new_call') badgeCls = 'text-bg-warning';
				else if (s.need === 'new_slot') badgeCls = 'text-bg-success';
				else if (s.need === 'pota' || s.need === 'sota') badgeCls = 'text-bg-primary';
				else if (s.need === 'worked') badgeCls = 'text-bg-secondary';

				var ageStr = s.timestamp ? formatRelativeAge(s.timestamp) : (s.age || '0m');
				var pathStr = (s.bearing !== null && s.distance !== null)
					? (s.bearing + '° · ' + Number(s.distance).toLocaleString() + ' ' + s.unit)
					: (s.country || s.grid || (s.spotter ? 'de ' + s.spotter : '—'));

				return '<tr class="cockpit-spot-row' + selCls + '" data-spot-id="' + escapeHtml(String(s.id)) + '">' +
					'<td class="ps-3 text-muted text-nowrap">' + escapeHtml(ageStr) + '</td>' +
					'<td class="text-nowrap"><div class="fw-bold text-primary">' + escapeHtml(slashZero(s.call)) + '</div>' + (s.comment ? '<div class="text-muted text-truncate" style="max-width:170px;">' + escapeHtml(s.comment) + '</div>' : '') + '</td>' +
					'<td class="text-nowrap"><div class="fw-semibold">' + escapeHtml(s.freq_mhz) + '</div><div class="text-muted">' + escapeHtml(s.band + ' · ' + s.mode) + '</div></td>' +
					'<td class="text-nowrap"><span class="badge ' + badgeCls + '">' + escapeHtml(s.need_label) + '</span></td>' +
					'<td class="d-none d-md-table-cell text-muted text-nowrap text-truncate" style="max-width:140px;">' + escapeHtml(pathStr) + '</td>' +
					'<td class="pe-3 text-end text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary py-0 px-2">Tune</button></td>' +
				'</tr>';
			}).join('');
		}

		// Update map markers
		if (spotMarkersLayer) {
			spotMarkersLayer.clearLayers();
			visible.forEach(function(s) {
				if (s.lat === null || s.lng === null) return;
				var fill = (s.need === 'new_dxcc' || s.need === 'new_call') ? '#f59e0b' : (s.need === 'new_slot' ? '#198754' : ((s.source === 'pota' || s.source === 'sota') ? '#0d6efd' : '#6c757d'));
				var m = L.circleMarker([s.lat, s.lng], {
					radius: 5, color: '#ffffff', fillColor: fill, fillOpacity: 0.9, weight: 1.5
				}).addTo(spotMarkersLayer);
				m.bindTooltip(s.call + ' (' + s.band + ' ' + s.mode + ')');
				m.on('click', function() { selectSpot(s.id); });
			});
		}
	}

	function selectSpot(spotId) {
		var s = getCombinedSpots().find(function(x) { return String(x.id) === String(spotId); });
		if (!s) return;
		selectedSpotId = s.id;
		sendCatQsy(s.freq_mhz, s.band, s.mode);
		$('#cockpitCallsign').val(s.call);
		$('#cockpitName').val(s.name || '');
		$('#cockpitGrid').val(s.grid || '');
		if (s.source === 'pota') {
			$('#cockpitPota').val(s.ref || '');
			$('#cockpitSota').val('');
		} else if (s.source === 'sota') {
			$('#cockpitPota').val('');
			$('#cockpitSota').val(s.ref || '');
		} else {
			$('#cockpitPota').val('');
			$('#cockpitSota').val('');
		}
		$('#cockpitComment').val(s.comment || '');
		$('#cockpitCallBadge').html('<span class="badge text-bg-primary">' + escapeHtml(s.need_label) + '</span>');

		if (s.bearing !== null) {
			targetRotAz = s.bearing;
			updateCompassUI();
		}
		if (s.lat !== null && s.lng !== null) {
			drawPathTo(s.lat, s.lng, s.call + ' (' + s.grid + ')');
			$('#cockpitMapInfo').text((cfg.stationGrid || 'QTH') + ' → ' + s.grid + (s.distance ? ' · ' + s.distance + ' ' + s.unit : '') + (s.bearing !== null ? ' · ' + s.bearing + '°' : ''));
		}

		lookupCallsign(s.call);
		renderSpots();
	}

	function fetchSpots() {
		if (!cfg.urls || !cfg.urls.spots) return;
		$.getJSON(cfg.urls.spots, function(res) {
			if (res && res.ok && Array.isArray(res.spots)) {
				apiSpots = res.spots;
				renderSpots();
			}
		});
	}

	function lookupCallsign(call) {
		var clean = String(call || '').trim().toUpperCase().replace(/Ø/g, '0');
		if (clean.length < 3 || !cfg.urls || !cfg.urls.callLookupBase) return;
		var encoded = encodeURIComponent(clean.replace(/\//g, '-'));
		$.getJSON(cfg.urls.callLookupBase + '/' + encoded + '/0/0/0/' + (cfg.stationId || 0), function(res) {
			if (!res) return;
			if (res.dxcc && res.dxcc.entity && res.dxcc.entity !== 'Not Found') {
				$('#cockpitCountry').val(res.dxcc.entity);
				if (res.dxcc.adif !== undefined) $('#cockpitDxccId').val(res.dxcc.adif);
				if (res.dxcc.cqz !== undefined) $('#cockpitCqz').val(res.dxcc.cqz);
				if (res.dxcc.ituz !== undefined) $('#cockpitItuz').val(res.dxcc.ituz);
				if (res.dxcc.cont !== undefined) $('#cockpitContinent').val(res.dxcc.cont);

				var workedBadge = res.workedBefore
					? '<span class="badge text-bg-secondary">Worked Before</span>'
					: '<span class="badge text-bg-success">New Station</span>';
				$('#cockpitCallBadge').html(workedBadge + ' <span class="ms-1">' + escapeHtml(res.dxcc.entity) + '</span>');
			}
			if (res.callsign_name && !$('#cockpitName').val()) {
				$('#cockpitName').val(res.callsign_name);
			}
			if (res.callsign_qra && !$('#cockpitGrid').val()) {
				$('#cockpitGrid').val(res.callsign_qra);
			}
		});
	}

	function resetQsoForm() {
		$('#cockpitCallsign').val('');
		$('#cockpitName, #cockpitQth, #cockpitGrid, #cockpitPota, #cockpitSota, #cockpitIota, #cockpitWwff, #cockpitComment, #cockpitNotes').val('');
		$('#cockpitCountry, #cockpitDxccId, #cockpitCqz, #cockpitItuz, #cockpitContinent').val('');
		$('#cockpitCallBadge').html('');
		$('#cockpitCallsign').focus();
	}

	document.addEventListener('DOMContentLoaded', function() {
		layout = loadInitialLayout();
		applyLayout(false);
		initMap();
		tickClock();
		setInterval(tickClock, 1000);
		updateCompassUI();
		pollHardware();
		setInterval(pollHardware, 3000);
		fetchSpots();
		setInterval(fetchSpots, 60000);
		connectDxcWebSocket();
		setInterval(function() {
			if (dxcSpotsMap.size > 0 || apiSpots.length > 0) {
				renderSpots();
			}
		}, 30000);
		window.addEventListener('beforeunload', function() {
			if (dxcWs) {
				try { dxcWs.onclose = null; dxcWs.close(); } catch (e) {}
			}
		});

		// Drag & Drop
		document.addEventListener('dragstart', function(e) {
			var w = e.target.closest('.cockpit-widget');
			if (!w) return;
			draggedId = w.getAttribute('data-widget-id');
			w.classList.add('is-dragging');
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData('text/plain', draggedId);
		});

		document.addEventListener('dragend', function() {
			document.querySelectorAll('.cockpit-widget.is-dragging').forEach(function(el) { el.classList.remove('is-dragging'); });
			document.querySelectorAll('.cockpit-drop-zone.is-over').forEach(function(el) { el.classList.remove('is-over'); });
			draggedId = null;
		});

		document.querySelectorAll('.cockpit-drop-zone').forEach(function(zone) {
			zone.addEventListener('dragover', function(e) {
				if (!draggedId) return;
				e.preventDefault();
				zone.classList.add('is-over');
			});
			zone.addEventListener('dragleave', function() { zone.classList.remove('is-over'); });
			zone.addEventListener('drop', function(e) {
				e.preventDefault();
				zone.classList.remove('is-over');
				if (!draggedId) return;
				var col = zone.getAttribute('data-col');
				var overWidget = e.target.closest('.cockpit-widget');
				var overId = overWidget ? overWidget.getAttribute('data-widget-id') : null;

				layout.left = layout.left.filter(function(id) { return id !== draggedId; });
				layout.right = layout.right.filter(function(id) { return id !== draggedId; });
				var dest = (col === 'left') ? layout.left : layout.right;
				if (overId && overId !== draggedId && dest.indexOf(overId) !== -1) {
					dest.splice(dest.indexOf(overId), 0, draggedId);
				} else {
					dest.push(draggedId);
				}
				applyLayout(true);
				toast('Cockpit layout saved', 'success');
			});
		});

		// Customise bar controls
		$('#cockpitCustomiseBtn').on('click', function() {
			customiseMode = !customiseMode;
			$('#cockpitCustomiseBar').toggleClass('d-none', !customiseMode);
			$(this).html(customiseMode ? '<i class="fas fa-check me-1"></i>Done Customising' : '<i class="fas fa-sliders-h me-1"></i>Customise Layout');
			applyLayout(false);
		});

		$(document).on('click', 'button[data-cockpit-move]', function() {
			moveWidget($(this).attr('data-wid'), $(this).attr('data-cockpit-move'));
		});

		$('.cockpit-widget-toggle').on('change', function() {
			var wid = $(this).attr('data-widget');
			if (this.checked) {
				layout.hidden = layout.hidden.filter(function(x) { return x !== wid; });
			} else if (layout.hidden.indexOf(wid) === -1) {
				layout.hidden.push(wid);
			}
			applyLayout(true);
		});

		$('#cockpitSplitSelect').on('change', function() {
			layout.split = this.value;
			applyLayout(true);
		});

		$('#cockpitSwapColsBtn').on('click', function() {
			var tmp = layout.left;
			layout.left = layout.right;
			layout.right = tmp;
			applyLayout(true);
			toast('Swapped columns', 'info');
		});

		$('#cockpitResetLayoutBtn').on('click', function() {
			layout = JSON.parse(JSON.stringify(DEFAULT_LAYOUT));
			applyLayout(true);
			toast('Reset cockpit to default layout', 'info');
		});

		// QSO Entry custom field picker & presets
		$('#cockpitFieldsBtn').on('click', function() {
			$('#cockpitFieldsPanel').toggleClass('d-none');
		});

		$('.cockpit-qso-field-toggle').on('change', function() {
			var fieldKey = $(this).attr('data-field');
			if (!Array.isArray(layout.qsoFields)) {
				layout.qsoFields = DEFAULT_QSO_FIELDS.slice();
			}
			if (this.checked) {
				if (layout.qsoFields.indexOf(fieldKey) === -1) {
					layout.qsoFields.push(fieldKey);
				}
			} else {
				layout.qsoFields = layout.qsoFields.filter(function(f) { return f !== fieldKey; });
			}
			applyQsoFields();
			persistLayout();
		});

		$('.cockpit-field-preset').on('click', function() {
			var preset = $(this).attr('data-preset');
			if (FIELD_PRESETS.hasOwnProperty(preset)) {
				layout.qsoFields = FIELD_PRESETS[preset].slice();
				applyQsoFields();
				persistLayout();
				toast('Applied "' + $(this).text() + '" QSO fields', 'info');
			}
		});

		// Spot filters & click
		$('.cockpit-src-btn').on('click', function() {
			activeSource = $(this).attr('data-source');
			$('.cockpit-src-btn').removeClass('btn-primary').addClass('btn-outline-secondary');
			$(this).removeClass('btn-outline-secondary').addClass('btn-primary');
			renderSpots();
		});

		$('#cockpitNeededOnly').on('change', function() {
			neededOnly = this.checked;
			renderSpots();
		});

		$('#cockpitHideRbn').on('change', function() {
			hideRbn = this.checked;
			renderSpots();
		});

		$('#cockpitSpotBand').on('change', function() {
			bandFilter = this.value;
			renderSpots();
		});

		$('#cockpitRefreshSpotsBtn').on('click', function() {
			fetchSpots();
			toast('Refreshing POTA & SOTA spots…', 'info');
		});

		$(document).on('click', '.cockpit-spot-row', function() {
			selectSpot($(this).attr('data-spot-id'));
		});

		// Quick band buttons
		$('.cockpit-qband-btn').on('click', function() {
			sendCatQsy($(this).attr('data-freq'), $(this).attr('data-band'), $(this).attr('data-mode'));
		});

		// Rotator turn buttons
		$('#cockpitTurnSpBtn').on('click', function() {
			if (targetRotAz !== null) commandRotator(targetRotAz);
		});
		$('#cockpitTurnLpBtn').on('click', function() {
			if (targetRotAz !== null) commandRotator((targetRotAz + 180) % 360);
		});

		// Callsign lookup on blur
		$('#cockpitCallsign').on('blur', function() {
			lookupCallsign(this.value);
		});

		$('#cockpitResetBtn').on('click', resetQsoForm);
		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape' && !document.querySelector('.modal.show, .offcanvas.show')) {
				resetQsoForm();
			}
		});

		// Save QSO via Cloudlog's real /qso/saveqso
		$('#cockpitQsoForm').on('submit', function(e) {
			e.preventDefault();
			var call = $.trim($('#cockpitCallsign').val()).toUpperCase();
			if (!call) {
				toast('Enter a callsign first', 'warning');
				return;
			}
			tickClock();
			var $btn = $('#cockpitSaveBtn').prop('disabled', true);
			$.ajax({
				url: cfg.urls.saveQso,
				type: 'POST',
				data: $(this).serialize(),
				success: function() {
					$btn.prop('disabled', false);
					toast('Logged ' + slashZero(call) + ' on ' + $('#cockpitBand').val() + ' ' + $('#cockpitMode').val(), 'success');
					var loggedBand = $('#cockpitBand').val();
					getCombinedSpots().forEach(function(s) {
						if (s.call === call && s.band === loggedBand) {
							s.need = 'worked';
							s.need_label = 'Worked';
						}
					});
					renderSpots();
					if (typeof htmx !== 'undefined' && cfg.urls.recentQsos) {
						htmx.ajax('GET', cfg.urls.recentQsos, { target: '#cockpitRecentBody', swap: 'innerHTML' });
					}
					resetQsoForm();
				},
				error: function() {
					$btn.prop('disabled', false);
					toast('Could not save QSO — check station profile and fields', 'danger');
				}
			});
		});
	});
})();
