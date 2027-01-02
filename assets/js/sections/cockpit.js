(function() {
	if (window.__cloudlogCockpitInit) {
		return;
	}
	window.__cloudlogCockpitInit = true;

	var cfg = window.cloudlogCockpitConfig || {};
	var STORAGE_KEY = 'cloudlog.cockpit.layout.v1';
	var PROFILES_STORAGE_KEY = 'cloudlog.cockpit.profiles.v1';
	var profileState = null;
	var profileModalMode = 'create';
	var PROFILE_TEMPLATES = {
		hf_dx: {
			name: 'HF DX',
			layout: {
				left: ['bandmap'],
				middle: ['cat', 'rotator', 'qso', 'session'],
				right: ['solar', 'map', 'spots'],
				hidden: ['cw', 'remote_audio'],
				split: '2-5-5',
				qsoFields: ['name', 'qth', 'locator', 'tx_pwr', 'iota', 'comment']
			}
		},
		cw: {
			name: 'CW Operating',
			layout: {
				left: ['bandmap'],
				middle: ['cat', 'qso', 'cw', 'session'],
				right: ['solar', 'spots', 'map', 'rotator'],
				hidden: ['remote_audio'],
				split: '2-5-5',
				qsoFields: ['name', 'locator', 'comment']
			}
		},
		pota_sota: {
			name: 'POTA / SOTA',
			layout: {
				left: ['cat', 'qso', 'session'],
				middle: [],
				right: ['map', 'spots', 'solar', 'bandmap', 'rotator'],
				hidden: ['bandmap', 'cw', 'remote_audio', 'rotator'],
				split: '5-7',
				qsoFields: ['name', 'locator', 'pota', 'sota', 'wwff', 'comment']
			}
		},
		satellite: {
			name: 'Satellite',
			layout: {
				left: ['cat', 'rotator', 'qso', 'session'],
				middle: [],
				right: ['map', 'solar', 'spots', 'bandmap'],
				hidden: ['bandmap', 'cw', 'remote_audio', 'spots'],
				split: '6-6',
				qsoFields: ['name', 'locator', 'prop_mode', 'sat', 'freq_rx', 'comment']
			}
		}
	};
	var DEFAULT_QSO_FIELDS = ['name', 'locator', 'pota', 'comment'];
	var FIELD_PRESETS = {
		minimal: [],
		hf: ['name', 'qth', 'locator', 'tx_pwr', 'iota', 'comment'],
		pota: ['name', 'locator', 'pota', 'sota', 'wwff', 'comment'],
		sat: ['name', 'locator', 'prop_mode', 'sat', 'freq_rx', 'comment']
	};
	var ALL_WIDGET_IDS = ['cat', 'rotator', 'qso', 'cw', 'remote_audio', 'session', 'map', 'spots', 'solar', 'bandmap'];
	var defaultHidden = ['bandmap'];
	if (!cfg.isWinkeyEnabled) defaultHidden.push('cw');
	if (!cfg.isRemoteOperationEnabled) defaultHidden.push('remote_audio');
	var threeColHidden = [];
	if (!cfg.isWinkeyEnabled) threeColHidden.push('cw');
	if (!cfg.isRemoteOperationEnabled) threeColHidden.push('remote_audio');

	var DEFAULT_LAYOUT = {
		left: ['cat', 'rotator', 'qso', 'cw', 'remote_audio', 'session'],
		middle: [],
		right: ['solar', 'map', 'spots', 'bandmap'],
		hidden: defaultHidden,
		split: '5-7',
		qsoFields: DEFAULT_QSO_FIELDS.slice()
	};
	var THREE_COL_BANDMAP_LAYOUT = {
		left: ['bandmap'],
		middle: ['cat', 'rotator', 'qso', 'cw', 'remote_audio', 'session'],
		right: ['solar', 'map', 'spots'],
		hidden: threeColHidden,
		split: '3-4-5'
	};
	var BAND_RANGES_KHZ = {
		'160m': [1800, 2000],
		'80m': [3500, 4000],
		'60m': [5250, 5450],
		'40m': [7000, 7300],
		'30m': [10100, 10150],
		'20m': [14000, 14350],
		'17m': [18068, 18168],
		'15m': [21000, 21450],
		'12m': [24890, 24990],
		'10m': [28000, 29700],
		'6m': [50000, 54000],
		'4m': [70000, 70500],
		'2m': [144000, 148000],
		'70cm': [430000, 440000],
		'23cm': [1240000, 1300000]
	};
	var QUICK_BAND_DEFAULTS = {
		'160m': { freq: '1.840', mode: 'FT8' },
		'80m':  { freq: '3.573', mode: 'FT8' },
		'60m':  { freq: '5.357', mode: 'FT8' },
		'40m':  { freq: '7.074', mode: 'FT8' },
		'30m':  { freq: '10.136', mode: 'FT8' },
		'20m':  { freq: '14.285', mode: 'SSB' },
		'17m':  { freq: '18.140', mode: 'SSB' },
		'15m':  { freq: '21.028', mode: 'CW' },
		'12m':  { freq: '24.915', mode: 'FT8' },
		'10m':  { freq: '28.490', mode: 'SSB' },
		'6m':   { freq: '50.313', mode: 'FT8' },
		'4m':   { freq: '70.200', mode: 'SSB' },
		'2m':   { freq: '144.300', mode: 'SSB' },
		'70cm': { freq: '432.200', mode: 'SSB' },
		'23cm': { freq: '1296.200', mode: 'SSB' }
	};
	var RADIO_BAND_PRESETS = {
		hf: ['80m', '40m', '20m', '17m', '15m', '10m'],
		vhf: ['6m', '4m', '2m', '70cm'],
		all: ['160m', '80m', '60m', '40m', '30m', '20m', '17m', '15m', '12m', '10m', '6m', '4m', '2m', '70cm', '23cm']
	};

	var layout = null;
	var customiseMode = false;
	var draggedId = null;

	var currentVfoKhz = 14285;
	var catQsyGraceUntil = 0;
	var lastCatFreqHz = 0;
	var lastCatMode = '';
	var lastHardwareRadios = [];
	var lastHardwareRotators = [];
	var autoSelectedRadioOnce = false;
	var autoSelectedRotatorOnce = false;
	var bmBand = '20m';
	var bmZoom = 1;
	var bmFollowRig = true;
	var lookupDebounceTimer = null;
	var lookupReqSeq = 0;
	var lastLookedUpCall = '';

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
	var modeFilter = 'all';
	var spotsFollowRig = false;
	var selectedSpotId = null;

	var currentRotAz = 0;
	var currentRotEl = null;
	var targetRotAz = null;
	var CONTINENT_TARGETS = [
		{ code: 'EU', label: 'Europe', lat: 50.0, lng: 10.0 },
		{ code: 'NA', label: 'North America', lat: 40.0, lng: -95.0 },
		{ code: 'SA', label: 'South America', lat: -15.0, lng: -55.0 },
		{ code: 'AF', label: 'Africa', lat: 5.0, lng: 20.0 },
		{ code: 'AS', label: 'Asia / JA', lat: 36.0, lng: 138.0 },
		{ code: 'OC', label: 'Oceania / VK', lat: -25.0, lng: 135.0 }
	];
	var mapInst = null;
	var terminatorLayer = null;
	var recentQsoLayer = null;
	var spotMarkersLayer = null;
	var pathLayer = null;
	var lastRecentQsoSig = '';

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

	function normalizeLayout(raw) {
		var l = {
			left: Array.isArray(raw.left) ? raw.left.slice() : DEFAULT_LAYOUT.left.slice(),
			middle: Array.isArray(raw.middle) ? raw.middle.slice() : [],
			right: Array.isArray(raw.right) ? raw.right.slice() : DEFAULT_LAYOUT.right.slice(),
			hidden: Array.isArray(raw.hidden) ? raw.hidden.slice() : [],
			split: raw.split || '5-7',
			qsoFields: Array.isArray(raw.qsoFields) ? raw.qsoFields.slice() : DEFAULT_QSO_FIELDS.slice(),
			heights: (raw.heights && typeof raw.heights === 'object') ? Object.assign({}, raw.heights) : {},
			radioBands: (raw.radioBands && typeof raw.radioBands === 'object') ? Object.assign({}, raw.radioBands) : {}
		};
		// Ensure every known widget exists in one of the columns
		ALL_WIDGET_IDS.forEach(function(id) {
			if (l.left.indexOf(id) === -1 && l.middle.indexOf(id) === -1 && l.right.indexOf(id) === -1) {
				if (id === 'cw' || id === 'remote_audio') {
					var targetCol = (l.middle.length > 0) ? l.middle : l.left;
					var qsoIdx = targetCol.indexOf('qso');
					if (qsoIdx !== -1) targetCol.splice(qsoIdx + 1, 0, id);
					else targetCol.push(id);
					var featureEnabled = (id === 'cw') ? !!cfg.isWinkeyEnabled : !!cfg.isRemoteOperationEnabled;
					if (!featureEnabled && l.hidden.indexOf(id) === -1) {
						l.hidden.push(id);
					}
				} else {
					l.right.push(id);
					if (id === 'bandmap' && l.hidden.indexOf('bandmap') === -1 && l.split.split('-').length < 3) {
						l.hidden.push('bandmap');
					}
				}
			}
		});
		return l;
	}

	function loadInitialLayout() {
		if (cfg.savedLayout && Array.isArray(cfg.savedLayout.left) && Array.isArray(cfg.savedLayout.right)) {
			return normalizeLayout(cfg.savedLayout);
		}
		try {
			var raw = localStorage.getItem(STORAGE_KEY);
			if (raw) {
				var parsed = JSON.parse(raw);
				if (parsed && Array.isArray(parsed.left) && Array.isArray(parsed.right)) {
					return normalizeLayout(parsed);
				}
			}
		} catch (e) {}
		return normalizeLayout(DEFAULT_LAYOUT);
	}

	function applyWidgetHeights() {
		var h = (layout && layout.heights) ? layout.heights : {};
		var mapEl = document.getElementById('cockpitMap');
		if (mapEl) mapEl.style.height = (h.map ? (h.map + 'px') : '');
		var spotsEl = document.getElementById('cockpitSpotsWrap');
		if (spotsEl) {
			spotsEl.style.height = (h.spots ? (h.spots + 'px') : '');
			spotsEl.style.maxHeight = (h.spots ? (h.spots + 'px') : '');
		}
		var bmEl = document.getElementById('cockpitBmDisplay');
		if (bmEl) bmEl.style.height = (h.bandmap ? (h.bandmap + 'px') : '');
	}

	function getSelectedRadioKey() {
		var sel = document.getElementById('cockpitRadioSelect');
		return sel ? String(sel.value || '0') : '0';
	}

	function renderRadioQuickBands() {
		var wrap = document.getElementById('cockpitQuickBandsWrap');
		var labelEl = document.getElementById('cockpitRadioBandsLabel');
		var sel = document.getElementById('cockpitRadioSelect');
		if (!wrap) return;

		var rKey = getSelectedRadioKey();
		if (labelEl && sel && sel.selectedOptions && sel.selectedOptions[0]) {
			labelEl.textContent = sel.selectedOptions[0].textContent.trim();
		}

		var configured = (layout && layout.radioBands && Array.isArray(layout.radioBands[rKey]))
			? layout.radioBands[rKey]
			: RADIO_BAND_PRESETS.hf;

		document.querySelectorAll('.cockpit-rband-toggle').forEach(function(cb) {
			cb.checked = configured.indexOf(cb.getAttribute('data-band')) !== -1;
		});

		if (configured.length === 0) {
			wrap.innerHTML = '<span class="small text-muted">No quick bands selected — click Bands to choose.</span>';
			return;
		}
		wrap.innerHTML = configured.map(function(b) {
			var def = QUICK_BAND_DEFAULTS[b] || { freq: '14.285', mode: 'SSB' };
			return '<button type="button" class="btn btn-sm btn-outline-secondary cockpit-qband-btn" data-band="' + escapeHtml(b) + '" data-freq="' + escapeHtml(def.freq) + '" data-mode="' + escapeHtml(def.mode) + '">' + escapeHtml(b) + '</button>';
		}).join('');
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

	function loadInitialProfileState() {
		var seed = null;
		if (cfg.savedProfiles && cfg.savedProfiles.profiles && typeof cfg.savedProfiles.profiles === 'object' && Object.keys(cfg.savedProfiles.profiles).length > 0) {
			seed = cfg.savedProfiles;
		} else {
			try {
				var rawP = localStorage.getItem(PROFILES_STORAGE_KEY);
				if (rawP) {
					var parsedP = JSON.parse(rawP);
					if (parsedP && parsedP.profiles && typeof parsedP.profiles === 'object' && Object.keys(parsedP.profiles).length > 0) {
						seed = parsedP;
					}
				}
			} catch (e) {}
		}

		if (seed) {
			var normProfiles = {};
			Object.keys(seed.profiles).forEach(function(k) {
				var p = seed.profiles[k];
				if (p && p.layout) {
					normProfiles[k] = {
						name: String(p.name || k),
						layout: normalizeLayout(p.layout)
					};
				}
			});
			var keys = Object.keys(normProfiles);
			if (keys.length > 0) {
				var act = (seed.active && normProfiles[seed.active]) ? seed.active : keys[0];
				return { active: act, profiles: normProfiles };
			}
		}

		return {
			active: 'default',
			profiles: {
				default: {
					name: 'Default',
					layout: loadInitialLayout()
				}
			}
		};
	}

	function renderProfileMenu() {
		var nameEl = document.getElementById('cockpitActiveProfileName');
		var menuEl = document.getElementById('cockpitProfileMenu');
		if (!profileState || !menuEl) return;

		var activeEntry = profileState.profiles[profileState.active];
		if (nameEl && activeEntry) {
			nameEl.textContent = activeEntry.name;
		}

		var keys = Object.keys(profileState.profiles);
		var html = '<li><h6 class="dropdown-header py-1">Saved Profiles</h6></li>';
		keys.forEach(function(k) {
			var p = profileState.profiles[k];
			var isAct = k === profileState.active;
			html += '<li><button type="button" class="dropdown-item d-flex align-items-center justify-content-between cockpit-profile-switch' + (isAct ? ' active' : '') + '" data-profile-key="' + escapeHtml(k) + '">' +
				'<span class="text-truncate">' + escapeHtml(p.name) + '</span>' +
				(isAct ? '<i class="fas fa-check fa-xs ms-2"></i>' : '') +
			'</button></li>';
		});

		html += '<li><hr class="dropdown-divider my-1"></li>';
		html += '<li><h6 class="dropdown-header py-1">Starter Templates</h6></li>';
		Object.keys(PROFILE_TEMPLATES).forEach(function(tk) {
			var t = PROFILE_TEMPLATES[tk];
			html += '<li><button type="button" class="dropdown-item cockpit-profile-template" data-template="' + escapeHtml(tk) + '"><i class="fas fa-plus fa-xs text-muted me-2"></i>' + escapeHtml(t.name) + '</button></li>';
		});

		html += '<li><hr class="dropdown-divider my-1"></li>';
		html += '<li><button type="button" class="dropdown-item" id="cockpitProfileSaveAsBtn"><i class="fas fa-copy fa-xs text-muted me-2"></i>Save Current As&hellip;</button></li>';
		html += '<li><button type="button" class="dropdown-item" id="cockpitProfileRenameBtn"><i class="fas fa-pen fa-xs text-muted me-2"></i>Rename Active&hellip;</button></li>';
		if (keys.length > 1) {
			html += '<li><button type="button" class="dropdown-item text-danger" id="cockpitProfileDeleteBtn"><i class="fas fa-trash-alt fa-xs me-2"></i>Delete Active</button></li>';
		}

		menuEl.innerHTML = html;
	}

	function persistLayout() {
		if (profileState && profileState.profiles && profileState.profiles[profileState.active]) {
			profileState.profiles[profileState.active].layout = normalizeLayout(layout);
		}
		try {
			localStorage.setItem(STORAGE_KEY, JSON.stringify(layout));
			if (profileState) {
				localStorage.setItem(PROFILES_STORAGE_KEY, JSON.stringify(profileState));
			}
		} catch (e) {}
		if (profileState && cfg.urls && cfg.urls.saveProfiles) {
			$.post(cfg.urls.saveProfiles, { profiles: JSON.stringify(profileState) });
		} else if (cfg.urls && cfg.urls.saveLayout) {
			$.post(cfg.urls.saveLayout, { layout: JSON.stringify(layout) });
		}
	}

	function isThreeCol() {
		return (layout.split || '5-7').split('-').length === 3;
	}

	function applyLayout(shouldSave) {
		var colLeft = document.getElementById('cockpitColLeft');
		var colMiddle = document.getElementById('cockpitColMiddle');
		var colRight = document.getElementById('cockpitColRight');
		var bank = document.getElementById('cockpitWidgetBank');
		if (!colLeft || !colRight || !bank) return;

		var parts = (layout.split || '5-7').split('-');
		var threeCol = parts.length === 3;
		var gridEl = document.getElementById('cockpitGrid');
		if (gridEl) gridEl.classList.toggle('is-three-col', threeCol);

		if (threeCol) {
			colLeft.className = 'col-12 col-xl-' + parts[0] + ' d-flex flex-column gap-3 cockpit-drop-zone';
			if (colMiddle) colMiddle.className = 'col-12 col-xl-' + parts[1] + ' d-flex flex-column gap-3 cockpit-drop-zone';
			colRight.className = 'col-12 col-xl-' + parts[2] + ' d-flex flex-column gap-3 cockpit-drop-zone';
		} else {
			colLeft.className = 'col-12 col-lg-' + parts[0] + ' d-flex flex-column gap-3 cockpit-drop-zone';
			if (colMiddle) colMiddle.className = 'd-none cockpit-drop-zone';
			colRight.className = 'col-12 col-lg-' + parts[1] + ' d-flex flex-column gap-3 cockpit-drop-zone';
		}

		var splitSel = document.getElementById('cockpitSplitSelect');
		if (splitSel) splitSel.value = layout.split || '5-7';

		ALL_WIDGET_IDS.forEach(function(id) {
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
		if (threeCol && colMiddle) {
			mountList(layout.middle, colMiddle);
			mountList(layout.right, colRight);
		} else {
			mountList(layout.middle, colRight);
			mountList(layout.right, colRight);
		}

		document.querySelectorAll('.cockpit-widget-toggle').forEach(function(cb) {
			cb.checked = layout.hidden.indexOf(cb.getAttribute('data-widget')) === -1;
		});

		document.querySelectorAll('.cockpit-widget').forEach(function(w) {
			var wid = w.getAttribute('data-widget-id');
			w.setAttribute('draggable', 'false');
			var moveWrap = w.querySelector('.cockpit-move-btns');
			if (moveWrap) {
				moveWrap.classList.toggle('d-none', !customiseMode);
				moveWrap.classList.toggle('d-inline-flex', customiseMode);
				moveWrap.innerHTML =
					'<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="up" data-wid="' + wid + '" title="Move up">&uarr;</button>' +
					'<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="down" data-wid="' + wid + '" title="Move down">&darr;</button>' +
					(threeCol
						? '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="col-left" data-wid="' + wid + '" title="Move column left">&larr;</button>' +
						  '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="col-right" data-wid="' + wid + '" title="Move column right">&rarr;</button>'
						: '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" data-cockpit-move="swap" data-wid="' + wid + '" title="Move to other column">&#8644;</button>');
			}
		});

		setTimeout(function() {
			if (mapInst) {
				try { mapInst.invalidateSize(); } catch (e) {}
			}
			renderBandmap();
		}, 80);

		applyQsoFields();
		applyWidgetHeights();
		renderRadioQuickBands();

		if (shouldSave) {
			persistLayout();
		}
	}

	function moveWidget(wid, dir) {
		var cols = isThreeCol() ? ['left', 'middle', 'right'] : ['left', 'right'];
		var colIdx = -1;
		var arr = null;
		for (var i = 0; i < cols.length; i++) {
			if (layout[cols[i]].indexOf(wid) !== -1) {
				colIdx = i;
				arr = layout[cols[i]];
				break;
			}
		}
		if (colIdx === -1 && !isThreeCol() && layout.middle.indexOf(wid) !== -1) {
			// In 2-col mode, middle widgets render in right
			layout.middle = layout.middle.filter(function(x) { return x !== wid; });
			layout.right.unshift(wid);
			colIdx = 1;
			arr = layout.right;
		}
		if (!arr) return;

		var idx = arr.indexOf(wid);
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
			layout[cols[(colIdx + 1) % cols.length]].push(wid);
		} else if (dir === 'col-left' && colIdx > 0) {
			arr.splice(idx, 1);
			layout[cols[colIdx - 1]].push(wid);
		} else if (dir === 'col-right' && colIdx < cols.length - 1) {
			arr.splice(idx, 1);
			layout[cols[colIdx + 1]].push(wid);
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

	function calcGreatCircleBearing(lat1, lng1, lat2, lng2) {
		var toRad = Math.PI / 180;
		var phi1 = lat1 * toRad;
		var phi2 = lat2 * toRad;
		var dLam = (lng2 - lng1) * toRad;
		var y = Math.sin(dLam) * Math.cos(phi2);
		var x = Math.cos(phi1) * Math.sin(phi2) - Math.sin(phi1) * Math.cos(phi2) * Math.cos(dLam);
		return Math.round(((Math.atan2(y, x) * 180 / Math.PI) + 360) % 360);
	}

	function renderContinentPresets() {
		var wrap = document.getElementById('cockpitContinentPresets');
		if (!wrap) return;
		var hasHome = (cfg.homeLat !== null && cfg.homeLng !== null && !isNaN(cfg.homeLat) && !isNaN(cfg.homeLng));
		wrap.innerHTML = CONTINENT_TARGETS.map(function(c) {
			var az = hasHome ? calcGreatCircleBearing(cfg.homeLat, cfg.homeLng, c.lat, c.lng) : 0;
			return '<div class="col-4">' +
				'<button type="button" class="btn btn-sm btn-outline-secondary w-100 py-0 px-1 cockpit-cont-btn" data-az="' + az + '" title="Turn to ' + escapeHtml(c.label) + ' (' + az + '°)">' +
					'<span class="fw-semibold">' + c.code + '</span> <span class="text-muted" style="font-size:0.75rem;">' + az + '°</span>' +
				'</button>' +
			'</div>';
		}).join('');
	}

	function updateElevationUI() {
		var hasEl = (currentRotEl !== null && !isNaN(currentRotEl));
		$('#cockpitRotElBadge').toggleClass('d-none', !hasEl);
		$('#cockpitRotElReadout').toggleClass('d-none', !hasEl);
		$('#cockpitManualEl').toggleClass('d-none', !hasEl);
		if (hasEl) {
			$('#cockpitRotEl').text(Math.round(currentRotEl));
		}
	}

	function commandRotator(az, el) {
		var rotSel = document.getElementById('cockpitRotatorSelect');
		var rotId = rotSel ? parseInt(rotSel.value, 10) : 0;
		if (!rotId) {
			toast('Select a rotator in the Rotator widget first', 'warning');
			return;
		}
		var payload = { rotator_id: rotId, azimuth: Math.round(az) };
		var hasEl = (el !== undefined && el !== null && el !== '' && !isNaN(parseFloat(el)));
		if (hasEl) {
			payload.elevation = Math.max(0, Math.min(90, Math.round(parseFloat(el))));
		}
		$.post(cfg.urls.rotatorPoint, payload, function(res) {
			if (res && res.success) {
				var msg = 'Rotator queued: ' + Math.round(az) + '°' + (hasEl ? (' / El ' + payload.elevation + '°') : '');
				toast(msg, 'success');
			} else {
				toast((res && res.message) ? res.message : 'Failed to queue rotator command', 'danger');
			}
		}, 'json');
	}

	function normalizeModeGroup(mode) {
		var m = String(mode || '').trim().toUpperCase();
		if (!m) return 'all';
		if (m === 'CW') return 'cw';
		if (m === 'SSB' || m === 'USB' || m === 'LSB' || m === 'FM' || m === 'AM' || m === 'PHONE' || m === 'DV' || m === 'C4FM' || m === 'DMR' || m === 'DSTAR') return 'ssb';
		if (/^(FT8|FT4|RTTY|JS8|PSK|BPSK|QPSK|JT65|JT9|WSPR|MFSK|OLIVIA|VARA|PKT|PACKET|SSTV|DIGI|DATA|FSK|HELL|CONTESTI|DOMINO|MT63|ROS|MSK144|Q65)/.test(m)) return 'digi';
		return 'ssb';
	}

	function applyCwRbnLock() {
		var rbnEl = document.getElementById('cockpitHideRbn');
		if (!rbnEl) return;
		if (modeFilter === 'cw') {
			if (hideRbn) {
				hideRbn = false;
				rbnEl.checked = false;
			}
			rbnEl.disabled = true;
			rbnEl.title = 'Cannot hide RBN while CW mode filter is active';
		} else {
			rbnEl.disabled = false;
			rbnEl.title = '';
		}
	}

	function syncSpotsFromRig(rigBandOverride, rigModeOverride) {
		if (!spotsFollowRig) return;
		var targetBand = rigBandOverride || $('#cockpitBand').val() || 'all';
		var targetModeRaw = rigModeOverride || $('#cockpitMode').val() || '';
		var targetMode = targetModeRaw ? normalizeModeGroup(targetModeRaw) : 'all';

		var bandSel = document.getElementById('cockpitSpotBand');
		if (bandSel && Array.from(bandSel.options).some(function(o) { return o.value === targetBand; })) {
			bandFilter = targetBand;
			bandSel.value = targetBand;
		}
		var modeSel = document.getElementById('cockpitSpotMode');
		if (modeSel && Array.from(modeSel.options).some(function(o) { return o.value === targetMode; })) {
			modeFilter = targetMode;
			modeSel.value = targetMode;
		}
		applyCwRbnLock();
		renderSpots();
	}

	// CAT QSY
	function sendCatQsy(freqMhz, band, mode) {
		var freqHz = Math.round(parseFloat(freqMhz) * 1000000);
		if (!isNaN(freqHz) && freqHz > 0) {
			currentVfoKhz = parseFloat(freqMhz) * 1000;
			$('#cockpitVfoFreq').text(parseFloat(freqMhz).toFixed(3));
			$('#cockpitFreq').val(freqHz);
		}
		if (band) {
			$('#cockpitCatBand').text(band);
			$('#cockpitBand').val(band);
			if (bmFollowRig && BAND_RANGES_KHZ[band] && bmBand !== band) {
				bmBand = band;
				$('#cockpitBmBand').val(band);
			}
		}
		if (mode) {
			var normMode = (mode === 'USB' || mode === 'LSB') ? 'SSB' : mode;
			$('#cockpitCatMode').text(normMode);
			$('#cockpitMode').val(normMode);
			var defRst = (normMode === 'CW') ? '599' : ((normMode === 'FT8' || normMode === 'FT4') ? '-10' : '59');
			$('#cockpitRstS').val(defRst);
			$('#cockpitRstR').val(defRst);
		}
		if (spotsFollowRig) {
			syncSpotsFromRig(band, mode);
		} else {
			renderBandmap();
		}
		if (lastSolarData) {
			renderSolarWidget(lastSolarData);
		}

		var radioSel = document.getElementById('cockpitRadioSelect');
		var radioId = radioSel ? parseInt(radioSel.value, 10) : 0;
		if (radioId > 0 && cfg.urls && cfg.urls.qsy) {
			catQsyGraceUntil = Date.now() + 4500;
			$.ajax({
				url: cfg.urls.qsy,
				type: 'POST',
				contentType: 'application/json',
				data: JSON.stringify({ radio_id: radioId, frequency: parseFloat(freqMhz), mode: mode || '' }),
				success: function(res) {
					if (res && res.success) {
						toast('QSY sent: ' + parseFloat(freqMhz).toFixed(3) + ' MHz ' + (mode || ''), 'success');
					} else {
						toast((res && res.message) ? ('CAT QSY failed: ' + res.message) : 'CAT QSY failed', 'danger');
					}
				},
				error: function() {
					toast('Could not send CAT QSY command', 'danger');
				}
			});
		}
	}

	function applyHardwareState(allRadios, allRotators) {
		var catPill = document.getElementById('cockpitCatPill');
		var radioSel = document.getElementById('cockpitRadioSelect');
		var onlineRadios = allRadios.filter(function(r) { return r.online; });

		if (allRadios.length > 0) {
			var activeId = radioSel ? parseInt(radioSel.value, 10) : 0;
			var savedRadioId = null;
			try { savedRadioId = localStorage.getItem('cloudlog.cockpit.radioId'); } catch (e) {}
			if (!autoSelectedRadioOnce && activeId === 0 && savedRadioId === null && onlineRadios.length > 0 && radioSel) {
				autoSelectedRadioOnce = true;
				radioSel.value = String(onlineRadios[0].id);
				activeId = onlineRadios[0].id;
				$(radioSel).trigger('change');
			}

			var matchedRadio = activeId > 0 ? allRadios.find(function(r) { return r.id === activeId; }) : null;
			if (matchedRadio) {
				if (catPill) {
					if (matchedRadio.online) {
						catPill.className = 'badge text-bg-success';
						catPill.textContent = 'CAT: ' + matchedRadio.name;
					} else {
						catPill.className = 'badge text-bg-warning';
						catPill.textContent = 'CAT: ' + matchedRadio.name + ' (stale)';
					}
				}

				var inGrace = Date.now() < catQsyGraceUntil;
				var rigBandDetected = '';
				var rigModeDetected = '';

				if (!inGrace && matchedRadio.frequency_mhz) {
					$('#cockpitVfoFreq').text(matchedRadio.frequency_mhz);
					var freqHzInt = Math.round(matchedRadio.frequency_hz || (parseFloat(matchedRadio.frequency_mhz) * 1000000));
					if (freqHzInt > 0 && freqHzInt !== lastCatFreqHz) {
						lastCatFreqHz = freqHzInt;
						$('#cockpitFreq').val(freqHzInt);
					}
					var vKhz = parseFloat(matchedRadio.frequency_mhz) * 1000;
					if (!isNaN(vKhz) && vKhz > 0) {
						currentVfoKhz = vKhz;
						if (typeof DXCluster !== 'undefined' && DXCluster.getBandFromFrequency) {
							var rigBand = DXCluster.getBandFromFrequency(vKhz);
							if (rigBand && rigBand !== 'unknown') {
								rigBandDetected = rigBand;
								$('#cockpitCatBand').text(rigBand);
								if ($('#cockpitBand').val() !== rigBand) {
									$('#cockpitBand').val(rigBand);
								}
								if (bmFollowRig && BAND_RANGES_KHZ[rigBand] && bmBand !== rigBand) {
									bmBand = rigBand;
									$('#cockpitBmBand').val(rigBand);
								}
							}
						}
						renderBandmap();
					}
				}

				if (!inGrace && matchedRadio.mode) {
					rigModeDetected = String(matchedRadio.mode).toUpperCase();
					$('#cockpitCatMode').text(rigModeDetected);
					var normQsoMode = (rigModeDetected === 'USB' || rigModeDetected === 'LSB') ? 'SSB' : rigModeDetected;
					if (normQsoMode !== lastCatMode) {
						lastCatMode = normQsoMode;
						var modeSel = document.getElementById('cockpitMode');
						if (modeSel && Array.from(modeSel.options).some(function(o) { return o.value.toUpperCase() === normQsoMode; })) {
							$('#cockpitMode').val(normQsoMode);
						}
						var defRst = (normQsoMode === 'CW') ? '599' : ((normQsoMode === 'FT8' || normQsoMode === 'FT4') ? '-10' : '59');
						$('#cockpitRstS').val(defRst);
						$('#cockpitRstR').val(defRst);
					}
				}

				if (!inGrace && spotsFollowRig && (rigBandDetected || rigModeDetected)) {
					syncSpotsFromRig(rigBandDetected, rigModeDetected);
				}
				if (!inGrace && rigBandDetected && lastSolarData && solarBandView !== 'none') {
					renderSolarWidget(lastSolarData);
				}
				if (matchedRadio.power !== null) {
					$('#cockpitCatPower').text(matchedRadio.power + ' W');
					if (!$('#cockpitTxPwr').is(':focus')) {
						$('#cockpitTxPwr').val(matchedRadio.power);
					}
				}
			} else if (catPill) {
				catPill.className = 'badge text-bg-secondary';
				catPill.textContent = 'CAT: Manual';
			}
		} else if (catPill) {
			catPill.className = 'badge text-bg-secondary';
			catPill.textContent = 'CAT: Offline';
		}

		var rotSel = document.getElementById('cockpitRotatorSelect');
		if (Array.isArray(allRotators) && allRotators.length > 0) {
			var rotId = rotSel ? parseInt(rotSel.value, 10) : 0;
			var savedRotId = null;
			try { savedRotId = localStorage.getItem('cloudlog.cockpit.rotatorId'); } catch (e) {}
			if (!autoSelectedRotatorOnce && rotId === 0 && savedRotId === null && rotSel && rotSel.options.length > 1) {
				autoSelectedRotatorOnce = true;
				rotSel.value = String(allRotators[0].id);
				rotId = allRotators[0].id;
			}
			var matchedRot = rotId > 0 ? allRotators.find(function(r) { return r.id === rotId; }) : null;
			if (matchedRot && typeof matchedRot.azimuth === 'number') {
				currentRotAz = matchedRot.azimuth;
				currentRotEl = (matchedRot.elevation !== null && matchedRot.elevation !== undefined && !isNaN(matchedRot.elevation)) ? matchedRot.elevation : null;
				updateCompassUI();
				updateElevationUI();
			}
		}
	}

	// Poll live CAT & Rotator hardware every 3 seconds
	function pollHardware() {
		if (!cfg.urls || !cfg.urls.hardware) return;
		$.getJSON(cfg.urls.hardware, function(res) {
			if (!res || !res.ok) return;
			lastHardwareRadios = Array.isArray(res.radios) ? res.radios : [];
			lastHardwareRotators = Array.isArray(res.rotators) ? res.rotators : [];
			applyHardwareState(lastHardwareRadios, lastHardwareRotators);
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
			terminatorLayer = L.terminator({ fillOpacity: 0.22, color: '#f59e0b', weight: 1 }).addTo(mapInst);
		}

		if (cfg.homeLat !== null && cfg.homeLng !== null) {
			L.circleMarker([cfg.homeLat, cfg.homeLng], {
				radius: 6, color: '#ffffff', fillColor: '#0d6efd', fillOpacity: 1, weight: 2
			}).addTo(mapInst).bindPopup((cfg.stationCallsign || 'Home') + ' (' + (cfg.stationGrid || '') + ')');
		}

		recentQsoLayer = L.layerGroup().addTo(mapInst);
		pathLayer = L.layerGroup().addTo(mapInst);
		spotMarkersLayer = L.layerGroup().addTo(mapInst);
		renderRecentQsoMarkers();
	}

	function renderRecentQsoMarkers() {
		if (!mapInst || !recentQsoLayer) return;
		var dataEl = document.getElementById('cockpitRecentQsoMarkers');
		if (!dataEl) return;
		var markers = [];
		try {
			markers = JSON.parse(dataEl.textContent || '[]');
		} catch (e) {
			markers = [];
		}
		if (!Array.isArray(markers)) return;

		var sig = markers.map(function(m) { return m.id; }).join(',');
		if (sig === lastRecentQsoSig && recentQsoLayer.getLayers().length > 0) return;
		lastRecentQsoSig = sig;

		recentQsoLayer.clearLayers();
		markers.forEach(function(m) {
			if (m.lat === null || m.lng === null || isNaN(m.lat) || isNaN(m.lng)) return;
			var dot = L.circleMarker([m.lat, m.lng], {
				radius: 5.5, color: '#ffffff', fillColor: '#20c997', fillOpacity: 0.95, weight: 1.5
			}).addTo(recentQsoLayer);
			var tip = slashZero(m.call) + ' · ' + m.band + ' ' + m.mode + (m.grid ? ' (' + m.grid + ')' : '') + (m.time ? ' · ' + m.time : '');
			dot.bindTooltip(tip);
			dot.on('click', function() {
				if (typeof window.displayQso === 'function' && m.id) {
					window.displayQso(m.id);
				}
			});
		});
	}

	function refreshRecentQsos() {
		if (document.hidden || !cfg.urls || !cfg.urls.recentQsos) return;
		$.get(cfg.urls.recentQsos, function(html) {
			if (!html) return;
			var bodyEl = document.getElementById('cockpitRecentBody');
			if (bodyEl) {
				bodyEl.innerHTML = html;
				renderRecentQsoMarkers();
			}
		});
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
		} else {
			spot.need = 'dx_covered';
			spot.need_label = spot.is_rbn ? 'RBN' : 'DX';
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
			need: 'dx_pending',
			need_label: isRbn ? 'RBN' : 'DX'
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

	var SOTA_VHF_MAX_KM = 350;
	var SOTA_VHF_BANDS = ['2m', '70cm', '23cm', '13cm', 'ghz'];

	function isDistantVhfSota(s) {
		if (!s || s.source !== 'sota') return false;
		if (SOTA_VHF_BANDS.indexOf(String(s.band || '').toLowerCase()) === -1) return false;
		if (s.distance_km === null || s.distance_km === undefined || isNaN(s.distance_km)) return false;
		return s.distance_km > SOTA_VHF_MAX_KM;
	}

	function isSpotNeeded(s) {
		return s.need === 'new_dxcc' || s.need === 'new_slot' || s.need === 'pota' || s.need === 'sota';
	}

	function getFilteredSpots() {
		return getCombinedSpots().filter(function(s) {
			if (isDistantVhfSota(s)) return false;
			if (activeSource !== 'all' && s.source !== activeSource) return false;
			if (hideRbn && s.is_rbn) return false;
			if (neededOnly && !isSpotNeeded(s)) return false;
			if (bandFilter !== 'all' && s.band !== bandFilter) return false;
			if (modeFilter !== 'all' && normalizeModeGroup(s.mode) !== modeFilter) return false;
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
				if (s.need === 'new_dxcc') badgeCls = 'text-bg-warning';
				else if (s.need === 'new_slot') badgeCls = 'text-bg-success';
				else if (s.need === 'pota' || s.need === 'sota') badgeCls = 'text-bg-primary';
				else if (s.need === 'worked') badgeCls = 'text-bg-secondary';
				else if (s.need === 'dx_covered' || s.need === 'dx_pending') badgeCls = 'text-bg-light border text-muted';

				var ageStr = s.timestamp ? formatRelativeAge(s.timestamp) : (s.age || '0m');
				var pathStr = (s.bearing !== null && s.distance !== null)
					? (s.bearing + '° · ' + Number(s.distance).toLocaleString() + ' ' + s.unit)
					: (s.country || s.grid || (s.spotter ? 'de ' + s.spotter : '—'));

				return '<tr class="cockpit-spot-row' + selCls + '" data-spot-id="' + escapeHtml(String(s.id)) + '">' +
					'<td class="ps-3 text-muted text-nowrap">' + escapeHtml(ageStr) + '</td>' +
					'<td class="text-nowrap"><div class="fw-bold text-primary">' + escapeHtml(slashZero(s.call)) + '</div>' + (s.comment ? '<div class="text-muted text-truncate" style="max-width:170px;">' + escapeHtml(s.comment) + '</div>' : '') + '</td>' +
					'<td class="text-nowrap"><div class="fw-semibold">' + escapeHtml(s.freq_mhz) + '</div><div class="text-muted">' + escapeHtml(s.band + ' · ' + s.mode) + '</div></td>' +
					'<td class="text-nowrap"><span class="badge ' + badgeCls + '">' + escapeHtml(s.need_label) + '</span></td>' +
					'<td class="d-none d-md-table-cell cockpit-spot-path-col text-muted text-nowrap text-truncate" style="max-width:140px;">' + escapeHtml(pathStr) + '</td>' +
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

		renderBandmap();
	}

	function renderBandmap() {
		var scaleEl = document.getElementById('cockpitBmScale');
		var canvasEl = document.getElementById('cockpitBmCanvas');
		var countEl = document.getElementById('cockpitBmCount');
		if (!scaleEl || !canvasEl) return;
		if (layout && layout.hidden && layout.hidden.indexOf('bandmap') !== -1) return;

		var range = BAND_RANGES_KHZ[bmBand] || [14000, 14350];
		var fullSpan = range[1] - range[0];
		var visibleSpan = Math.max(20, fullSpan / bmZoom);
		var centerKhz = (currentVfoKhz >= range[0] && currentVfoKhz <= range[1])
			? currentVfoKhz
			: (range[0] + range[1]) / 2;
		var viewStart = Math.max(range[0], centerKhz - visibleSpan / 2);
		var viewEnd = viewStart + visibleSpan;
		if (viewEnd > range[1]) {
			viewEnd = range[1];
			viewStart = Math.max(range[0], viewEnd - visibleSpan);
		}

		var h = canvasEl.clientHeight || 540;
		var w = canvasEl.clientWidth || 240;
		var freqToY = function(fKhz) {
			return ((fKhz - viewStart) / (viewEnd - viewStart)) * (h - 24) + 12;
		};

		// Scale ticks & horizontal gridlines
		var step = visibleSpan <= 50 ? 5 : (visibleSpan <= 150 ? 10 : (visibleSpan <= 400 ? 25 : (visibleSpan <= 1200 ? 100 : 250)));
		var firstTick = Math.ceil(viewStart / step) * step;
		var scaleHtml = '';
		var gridHtml = '';
		for (var f = firstTick; f <= viewEnd; f += step) {
			var y = freqToY(f);
			scaleHtml += '<div class="cockpit-bm-tick" style="top:' + y.toFixed(1) + 'px;">' + f.toFixed(0) + '</div>';
			gridHtml += '<div class="cockpit-bm-gridline" style="top:' + y.toFixed(1) + 'px;"></div>';
		}
		scaleEl.innerHTML = scaleHtml;

		// Filter spots for this band & visible frequency window
		var bmSpots = getCombinedSpots().filter(function(s) {
			if (isDistantVhfSota(s)) return false;
			if (s.band !== bmBand) return false;
			if (hideRbn && s.is_rbn) return false;
			if (neededOnly && !isSpotNeeded(s)) return false;
			if (modeFilter !== 'all' && normalizeModeGroup(s.mode) !== modeFilter) return false;
			var fk = parseFloat(s.freq_mhz) * 1000;
			return !isNaN(fk) && fk >= viewStart && fk <= viewEnd;
		});
		bmSpots.sort(function(a, b) {
			return (parseFloat(a.freq_mhz) || 0) - (parseFloat(b.freq_mhz) || 0);
		});
		if (countEl) countEl.textContent = bmSpots.length + ' on ' + bmBand;

		// VFO yellow tune indicator
		var vfoHtml = '';
		if (currentVfoKhz >= viewStart && currentVfoKhz <= viewEnd) {
			var vy = freqToY(currentVfoKhz);
			vfoHtml = '<div class="cockpit-bm-vfo" style="top:' + vy.toFixed(1) + 'px;"><span class="cockpit-bm-vfo-tag">' + (currentVfoKhz / 1000).toFixed(3) + '</span></div>';
		}

		// Place spot chips with multi-column vertical collision avoidance
		var colWidth = 104;
		var maxCols = Math.max(1, Math.floor((w - 12) / colWidth));
		var colLastY = [];
		for (var c = 0; c < maxCols; c++) colLastY.push(-999);

		var spotsHtml = '';
		bmSpots.forEach(function(s) {
			var fk = parseFloat(s.freq_mhz) * 1000;
			var y = freqToY(fk);
			var placedCol = -1;
			for (var c = 0; c < maxCols; c++) {
				if (y - colLastY[c] >= 22) {
					placedCol = c;
					colLastY[c] = y;
					break;
				}
			}
			if (placedCol === -1) return; // Skip overflow if overcrowded at current zoom

			var leftPx = 8 + placedCol * colWidth;
			var tone = 'tone-worked';
			if (s.need === 'new_dxcc') tone = 'tone-dxcc';
			else if (s.need === 'new_slot') tone = 'tone-slot';
			else if (s.need === 'pota' || s.need === 'sota') tone = 'tone-pota';
			else if (s.need === 'dx_covered' || s.need === 'dx_pending') tone = 'tone-dx';

			var selCls = (String(s.id) === String(selectedSpotId)) ? ' is-selected' : '';
			var tip = s.call + ' · ' + s.freq_mhz + ' MHz (' + s.mode + ') · ' + s.need_label + (s.country ? ' · ' + s.country : '') + (s.comment ? ' — ' + s.comment : '');

			spotsHtml += '<div class="cockpit-bm-leader" style="top:' + y.toFixed(1) + 'px;width:' + leftPx + 'px;"></div>';
			spotsHtml += '<div class="cockpit-bm-spot ' + tone + selCls + '" data-spot-id="' + escapeHtml(String(s.id)) + '" style="top:' + y.toFixed(1) + 'px;left:' + leftPx + 'px;" title="' + escapeHtml(tip) + '">' + escapeHtml(slashZero(s.call)) + '</div>';
		});

		if (bmSpots.length === 0) {
			spotsHtml = '<div class="text-center text-muted small" style="position:absolute;top:45%;left:0;right:0;">No spots on ' + escapeHtml(bmBand) + ' yet…</div>';
		}

		canvasEl.innerHTML = gridHtml + vfoHtml + spotsHtml;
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

		lookupCallsign(s.call, true);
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

	var lastSolarData = null;
	var solarBandView = 'all';

	function solarCellClass(cond) {
		var c = String(cond || '').toLowerCase();
		if (c === 'good') return 'is-good';
		if (c === 'fair') return 'is-fair';
		return 'is-poor';
	}

	function renderSolarWidget(solar) {
		var body = document.getElementById('cockpitSolarBody');
		var dayBadge = document.getElementById('cockpitSolarDayBadge');
		var gridEl = document.getElementById('cockpitSolarGrid');
		if (!body) return;
		if (!solar) {
			body.innerHTML = '<div class="text-muted py-2 text-center">Solar data currently unavailable.</div>';
			return;
		}
		lastSolarData = solar;

		var sfi = solar.solarflux !== undefined ? String(solar.solarflux) : '—';
		var ssn = solar.sunspots !== undefined ? String(solar.sunspots) : '—';
		var kVal = solar.kindex !== undefined ? parseFloat(solar.kindex) : NaN;
		var aVal = solar.aindex !== undefined ? parseFloat(solar.aindex) : NaN;
		var xray = solar.xray ? String(solar.xray) : '—';
		var kCls = isNaN(kVal) ? '' : (kVal <= 2 ? 'text-success' : (kVal <= 4 ? 'text-warning' : 'text-danger'));
		var aCls = isNaN(aVal) ? '' : (aVal < 15 ? 'text-success' : (aVal < 30 ? 'text-warning' : 'text-danger'));
		var xChar = xray.charAt(0).toUpperCase();
		var xCls = (xChar === 'A' || xChar === 'B') ? 'text-success' : (xChar === 'C' ? 'text-warning' : ((xChar === 'M' || xChar === 'X') ? 'text-danger' : ''));

		var localIsDay = solar.meta && typeof solar.meta.local_is_day === 'boolean' ? solar.meta.local_is_day : null;
		if (dayBadge) {
			if (localIsDay !== null) {
				dayBadge.classList.remove('d-none');
				dayBadge.innerHTML = localIsDay ? '<i class="fas fa-sun text-warning me-1"></i>Day' : '<i class="fas fa-moon text-info me-1"></i>Night';
			} else {
				dayBadge.classList.add('d-none');
			}
		}
		if (gridEl && solar.grid) {
			gridEl.textContent = solar.grid;
		}

		// Deduplicate band_conditions: prefer individual bands over grouped ranges (e.g. 80m over 80m-40m)
		var rawConds = Array.isArray(solar.band_conditions) ? solar.band_conditions : [];
		var hasSingleBands = rawConds.some(function(c) { return c && c.name && c.name.indexOf('-') === -1 && c.name !== '160m'; });
		var bandOrder = [];
		var byBand = {};
		rawConds.forEach(function(c) {
			if (!c || !c.name) return;
			if (hasSingleBands && c.name.indexOf('-') !== -1) return;
			var b = String(c.name).trim();
			var t = String(c.time || '').toLowerCase();
			if (!byBand[b]) {
				byBand[b] = { day: '—', night: '—' };
				bandOrder.push(b);
			}
			if (t === 'day') byBand[b].day = c.condition || '—';
			else if (t === 'night') byBand[b].night = c.condition || '—';
		});

		var activeBand = ($('#cockpitBand').val() || '').trim();
		var activeBandLower = activeBand.toLowerCase();
		var matrixHtml = '';
		if (solarBandView === 'active' && bandOrder.length > 0) {
			var matchedKey = bandOrder.find(function(b) { return b.toLowerCase() === activeBandLower; });
			if (matchedKey && byBand[matchedKey]) {
				var ent = byBand[matchedKey];
				var dayPill = '<span class="cockpit-solar-cell px-2 py-1 d-inline-block ' + solarCellClass(ent.day) + '" style="opacity:' + (localIsDay === false ? '0.55' : '1') + ';">' + escapeHtml(ent.day) + '</span>';
				var ngtPill = '<span class="cockpit-solar-cell px-2 py-1 d-inline-block ' + solarCellClass(ent.night) + '" style="opacity:' + (localIsDay === true ? '0.55' : '1') + ';">' + escapeHtml(ent.night) + '</span>';
				matrixHtml =
					'<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-2 py-2 rounded border">' +
						'<span class="fw-bold text-primary">' + escapeHtml(matchedKey) + ' Conditions</span>' +
						'<div class="d-flex align-items-center gap-3">' +
							'<span class="small"><i class="fas fa-sun text-warning me-1"></i>Day ' + dayPill + '</span>' +
							'<span class="small"><i class="fas fa-moon text-info me-1"></i>Night ' + ngtPill + '</span>' +
						'</div>' +
					'</div>';
			} else {
				matrixHtml = '<div class="text-muted small px-1">No HF forecast for active band (' + escapeHtml(activeBand || '—') + ').</div>';
			}
		} else if (solarBandView === 'all' && bandOrder.length > 0) {
			var ths = '<th style="width:52px;"></th>' + bandOrder.map(function(b) {
				var isAct = activeBandLower && b.toLowerCase() === activeBandLower;
				return '<th class="' + (isAct ? 'is-active-band' : '') + '">' + escapeHtml(b.replace(/m$/, '')) + '</th>';
			}).join('');

			var buildRow = function(labelHtml, key, isNow) {
				var cells = bandOrder.map(function(b) {
					var cond = byBand[b][key];
					var isAct = activeBandLower && b.toLowerCase() === activeBandLower;
					return '<td><div class="cockpit-solar-cell ' + solarCellClass(cond) + (isAct ? ' is-active-band' : '') + '" title="' + escapeHtml(b + ' ' + key + ': ' + cond) + '">' + escapeHtml(cond) + '</div></td>';
				}).join('');
				return '<tr class="' + (isNow ? 'is-now-row' : '') + '"><td class="cockpit-solar-rowlbl">' + labelHtml + '</td>' + cells + '</tr>';
			};

			matrixHtml =
				'<table class="cockpit-solar-matrix">' +
					'<thead><tr>' + ths + '</tr></thead>' +
					'<tbody>' +
						buildRow('<i class="fas fa-sun text-warning me-1"></i>Day', 'day', localIsDay === true || localIsDay === null) +
						buildRow('<i class="fas fa-moon text-info me-1"></i>Night', 'night', localIsDay === false) +
					'</tbody>' +
				'</table>';
		}

		var updatedTxt = solar.updated ? String(solar.updated).trim() : '';
		body.innerHTML =
			'<div class="cockpit-solar-strip mb-2">' +
				'<div class="cockpit-solar-stat"><div class="cockpit-solar-stat-label">SFI</div><div class="cockpit-solar-stat-val">' + escapeHtml(sfi) + '</div></div>' +
				'<div class="cockpit-solar-stat"><div class="cockpit-solar-stat-label">SSN</div><div class="cockpit-solar-stat-val">' + escapeHtml(ssn) + '</div></div>' +
				'<div class="cockpit-solar-stat"><div class="cockpit-solar-stat-label">K-Idx</div><div class="cockpit-solar-stat-val ' + kCls + '">' + escapeHtml(isNaN(kVal) ? '—' : String(solar.kindex)) + '</div></div>' +
				'<div class="cockpit-solar-stat"><div class="cockpit-solar-stat-label">A-Idx</div><div class="cockpit-solar-stat-val ' + aCls + '">' + escapeHtml(isNaN(aVal) ? '—' : String(solar.aindex)) + '</div></div>' +
				'<div class="cockpit-solar-stat"><div class="cockpit-solar-stat-label">X-Ray</div><div class="cockpit-solar-stat-val ' + xCls + '">' + escapeHtml(xray) + '</div></div>' +
			'</div>' +
			matrixHtml +
			(updatedTxt ? '<div class="text-muted mt-2 pt-1 border-top d-flex justify-content-between" style="font-size:0.72rem;"><span>DXChronos HF Conditions</span><span>Updated ' + escapeHtml(updatedTxt) + '</span></div>' : '');
	}

	function fetchSolar(force) {
		if (!cfg.urls || !cfg.urls.solar) return;
		var url = cfg.urls.solar + (force ? '?refresh=1' : '');
		$.getJSON(url, function(res) {
			if (res && res.ok && res.solar) {
				renderSolarWidget(res.solar);
			} else {
				renderSolarWidget(null);
			}
		}).fail(function() {
			renderSolarWidget(null);
		});
	}

	function resetCallbookAndDxcc() {
		lastLookedUpCall = '';
		$('#cockpitPartialView').html('').addClass('d-none');
		$('#cockpitRecentBody').removeClass('d-none');
		$('#cockpitTimesWorkedBadge').addClass('d-none').text('0');
		$('#cockpitCallbookContent').html('<span class="text-muted">Enter a callsign to load callbook details.</span>');
		$('#cockpitDxccSummaryContent').html('<span class="text-muted p-2 d-block">Enter a callsign to view DXCC band/mode summary.</span>');
		var recentTabBtn = document.getElementById('cockpitTabRecentBtn');
		if (recentTabBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
			bootstrap.Tab.getOrCreateInstance(recentTabBtn).show();
		}
	}

	function decodeBearingText(val) {
		return String(val || '').replace(/&#186;|&deg;|&#176;/gi, '°');
	}

	function renderCallbookTab(callsign, res) {
		var el = document.getElementById('cockpitCallbookContent');
		if (!el) return;
		var safeCall = escapeHtml(callsign);
		var showImg = (cfg.showProfileImage !== false);
		var hasImg = showImg && res.image && res.image !== 'n/a';

		var lotwHtml = '';
		if (res.lotw_member === 'active') {
			var daysTxt = (res.lotw_days !== null && res.lotw_days !== undefined && res.lotw_days !== '') ? (' (' + escapeHtml(String(res.lotw_days)) + 'd ago)') : '';
			lotwHtml = '<span class="badge text-bg-success ms-1">LoTW' + daysTxt + '</span>';
		}

		var rows = [
			['Name', res.callsign_name],
			['QTH', res.callsign_qth],
			['Locator', res.callsign_qra],
			['Country', res.dxcc && res.dxcc.entity && res.dxcc.entity !== 'Not Found' ? res.dxcc.entity : ''],
			['IOTA', res.callsign_iota],
			['State', res.callsign_state],
			['QSL Via', res.qsl_manager],
			['Bearing', decodeBearingText(res.bearing)]
		].filter(function(r) { return r[1] && String(r[1]).trim() !== ''; });

		var metaHtml = rows.length > 0
			? '<dl class="row mb-0 small g-1">' + rows.map(function(r) {
				return '<dt class="col-4 text-muted fw-semibold mb-0">' + escapeHtml(r[0]) + '</dt><dd class="col-8 mb-0">' + escapeHtml(String(r[1])) + '</dd>';
			}).join('') + '</dl>'
			: '<div class="text-muted small">No callbook details returned for ' + safeCall + '.</div>';

		var imgHtml = hasImg
			? '<div class="flex-shrink-0"><img src="' + escapeHtml(res.image) + '" alt="' + safeCall + '" class="rounded border" style="width:88px;height:88px;object-fit:cover;"></div>'
			: '';

		el.innerHTML =
			'<div class="d-flex align-items-start gap-3">' +
				imgHtml +
				'<div class="flex-grow-1 min-w-0">' +
					'<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">' +
						'<div class="fw-bold">' + escapeHtml(slashZero(callsign)) + lotwHtml + '</div>' +
						'<div class="d-flex gap-2 small">' +
							'<a href="https://www.qrz.com/db/' + encodeURIComponent(callsign) + '" target="_blank" rel="noopener">QRZ</a>' +
							'<a href="https://www.hamqth.com/' + encodeURIComponent(callsign) + '" target="_blank" rel="noopener">HamQTH</a>' +
						'</div>' +
					'</div>' +
					metaHtml +
				'</div>' +
			'</div>';
	}

	function renderPrettyDxccSummary(rawHtml, entityName) {
		var el = document.getElementById('cockpitDxccSummaryContent');
		if (!el) return;

		var tmp = document.createElement('div');
		tmp.innerHTML = rawHtml || '';
		var table = tmp.querySelector('table');
		if (!table) {
			el.innerHTML = rawHtml || '<div class="text-muted p-2">No DXCC summary available.</div>';
			return;
		}

		// Parse bands from thead
		var headerCells = Array.from(table.querySelectorAll('thead th'));
		var bands = headerCells.slice(1).map(function(th) { return th.textContent.trim(); });
		if (bands.length === 0) {
			el.innerHTML = rawHtml;
			return;
		}

		// Parse modes & statuses per band
		var bandMap = {};
		bands.forEach(function(b) {
			bandMap[b] = { confirmed: [], worked: [], status: 'needed' };
		});

		table.querySelectorAll('tbody tr').forEach(function(tr) {
			var cells = Array.from(tr.querySelectorAll('td'));
			if (cells.length < 2) return;
			var mode = cells[0].textContent.trim().toUpperCase();
			for (var i = 1; i < cells.length && i - 1 < bands.length; i++) {
				var band = bands[i - 1];
				var td = cells[i];
				var txt = td.textContent.trim().toUpperCase();
				var a = td.querySelector('a');
				var href = a ? a.getAttribute('href') : '';
				if (txt === 'C') {
					bandMap[band].confirmed.push({ mode: mode, href: href });
					bandMap[band].status = 'confirmed';
				} else if (txt === 'W') {
					bandMap[band].worked.push({ mode: mode, href: href });
					if (bandMap[band].status !== 'confirmed') {
						bandMap[band].status = 'worked';
					}
				}
			}
		});

		var activeBand = ($('#cockpitBand').val() || '').trim();
		var activeModeRaw = ($('#cockpitMode').val() || '').trim().toUpperCase();
		var activeMode = (activeModeRaw === 'USB' || activeModeRaw === 'LSB') ? 'SSB' : activeModeRaw;

		var confirmedBands = 0;
		var workedBands = 0;
		var neededBands = 0;
		bands.forEach(function(b) {
			if (bandMap[b].status === 'confirmed') confirmedBands++;
			else if (bandMap[b].status === 'worked') workedBands++;
			else neededBands++;
		});

		// Determine current rig band+mode slot status
		var slotBadgeHtml = '';
		if (activeBand && bandMap[activeBand]) {
			var bm = bandMap[activeBand];
			var hasModeC = bm.confirmed.some(function(x) { return x.mode === activeMode; });
			var hasModeW = bm.worked.some(function(x) { return x.mode === activeMode; });
			if (hasModeC) {
				slotBadgeHtml = '<span class="badge text-bg-success">' + escapeHtml(activeBand + ' ' + activeMode) + ': Confirmed</span>';
			} else if (hasModeW) {
				slotBadgeHtml = '<span class="badge text-bg-primary">' + escapeHtml(activeBand + ' ' + activeMode) + ': Worked</span>';
			} else if (bm.status === 'confirmed' || bm.status === 'worked') {
				slotBadgeHtml = '<span class="badge text-bg-warning">New Mode on ' + escapeHtml(activeBand) + '</span>';
			} else {
				slotBadgeHtml = '<span class="badge text-bg-warning">Needed on ' + escapeHtml(activeBand) + '</span>';
			}
		}

		var tilesHtml = bands.map(function(b) {
			var info = bandMap[b];
			var isAct = activeBand && b.toLowerCase() === activeBand.toLowerCase();
			var cls = 'cockpit-dxcc-tile is-' + info.status + (isAct ? ' is-active-band' : '');
			var icon = info.status === 'confirmed'
				? '<i class="fas fa-check text-success" title="Confirmed on ' + escapeHtml(b) + '"></i>'
				: (info.status === 'worked'
					? '<i class="fas fa-circle text-warning" style="font-size:0.55rem;" title="Worked on ' + escapeHtml(b) + '"></i>'
					: '<span class="text-muted" style="font-size:0.7rem;">—</span>');

			var chips = '';
			info.confirmed.forEach(function(item) {
				chips += item.href
					? '<a href="' + escapeHtml(item.href) + '" class="cockpit-dxcc-chip is-c" title="' + escapeHtml(b + ' ' + item.mode + ' Confirmed — click to view QSOs') + '">' + escapeHtml(item.mode) + '</a>'
					: '<span class="cockpit-dxcc-chip is-c">' + escapeHtml(item.mode) + '</span>';
			});
			info.worked.forEach(function(item) {
				chips += item.href
					? '<a href="' + escapeHtml(item.href) + '" class="cockpit-dxcc-chip is-w" title="' + escapeHtml(b + ' ' + item.mode + ' Worked — click to view QSOs') + '">' + escapeHtml(item.mode) + '</a>'
					: '<span class="cockpit-dxcc-chip is-w">' + escapeHtml(item.mode) + '</span>';
			});
			if (!chips) {
				chips = '<span class="text-muted" style="font-size:0.7rem;">Needed</span>';
			}

			return '<div class="' + cls + '">' +
				'<div class="cockpit-dxcc-tile-head"><span>' + escapeHtml(b) + '</span>' + icon + '</div>' +
				'<div class="cockpit-dxcc-modes">' + chips + '</div>' +
			'</div>';
		}).join('');

		el.innerHTML =
			'<div class="p-2">' +
				'<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">' +
					'<div class="d-flex flex-wrap align-items-center gap-2">' +
						(entityName ? '<span class="fw-bold text-body">' + escapeHtml(entityName) + '</span>' : '') +
						slotBadgeHtml +
					'</div>' +
					'<div class="d-flex align-items-center gap-2 small text-muted">' +
						'<span><strong class="text-success">' + confirmedBands + '</strong> Cfm</span>' +
						'<span><strong class="text-warning">' + workedBands + '</strong> Wkd</span>' +
						'<span><strong>' + neededBands + '</strong> Need</span>' +
					'</div>' +
				'</div>' +
				'<div class="cockpit-dxcc-grid">' + tilesHtml + '</div>' +
				'<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-1 border-top text-muted" style="font-size:0.74rem;">' +
					'<div class="d-flex align-items-center gap-2">' +
						'<span><span class="cockpit-dxcc-chip is-c">Mode</span> Confirmed</span>' +
						'<span><span class="cockpit-dxcc-chip is-w">Mode</span> Worked</span>' +
					'</div>' +
					'<span>Click any mode pill to view QSOs</span>' +
				'</div>' +
			'</div>';
	}

	function loadDxccSummary(adif, entityName) {
		var el = document.getElementById('cockpitDxccSummaryContent');
		if (!el || !adif || !cfg.urls || !cfg.urls.dxccSummary) return;
		el.innerHTML = '<div class="text-muted p-2">Loading DXCC summary&hellip;</div>';
		$.post(cfg.urls.dxccSummary, { type: 'dxcc', dxcc: adif }, function(html) {
			renderPrettyDxccSummary(html, entityName);
		}).fail(function() {
			el.innerHTML = '<div class="text-muted p-2">Could not load DXCC summary.</div>';
		});
	}

	function lookupCallsign(call, force) {
		var clean = String(call || '').trim().toUpperCase().replace(/Ø/g, '0');
		if (clean.length < 3) {
			if (clean.length === 0) resetCallbookAndDxcc();
			return;
		}
		if (!force && clean === lastLookedUpCall) return;
		if (!cfg.urls || !cfg.urls.callLookupBase) return;

		lastLookedUpCall = clean;
		var reqId = ++lookupReqSeq;
		var encoded = encodeURIComponent(clean.replace(/\//g, '-'));
		var band = encodeURIComponent($('#cockpitBand').val() || '0');
		var mode = encodeURIComponent($('#cockpitMode').val() || '0');
		$('#cockpitCallBadge').html('<span class="text-muted">Looking up&hellip;</span>');

		$.getJSON(cfg.urls.callLookupBase + '/' + encoded + '/0/' + band + '/' + mode + '/' + (cfg.stationId || 0), function(res) {
			if (reqId !== lookupReqSeq || !res) return;

			// 1. DXCC & worked badge + LoTW badge
			var badgeParts = [];
			if (res.callsignConfirmed) {
				badgeParts.push('<span class="badge text-bg-success">Confirmed</span>');
			} else if (res.callsignWorkedBefore || res.workedBefore) {
				badgeParts.push('<span class="badge text-bg-secondary">Worked</span>');
			} else {
				badgeParts.push('<span class="badge text-bg-warning">New</span>');
			}
			if (res.lotw_member === 'active') {
				badgeParts.push('<span class="badge text-bg-info">LoTW</span>');
			}
			if (res.dxcc && res.dxcc.entity && res.dxcc.entity !== 'Not Found') {
				$('#cockpitCountry').val(res.dxcc.entity);
				if (res.dxcc.adif !== undefined) $('#cockpitDxccId').val(res.dxcc.adif);
				if (res.dxcc.cqz !== undefined) $('#cockpitCqz').val(res.dxcc.cqz);
				if (res.dxcc.ituz !== undefined) $('#cockpitItuz').val(res.dxcc.ituz);
				if (res.dxcc.cont !== undefined) $('#cockpitContinent').val(res.dxcc.cont);
				badgeParts.push('<span>' + escapeHtml(res.dxcc.entity) + '</span>');

				// Load Cloudlog's native DXCC Summary matrix
				if (res.dxcc.adif) {
					loadDxccSummary(res.dxcc.adif, res.dxcc.entity);
				}
			}
			$('#cockpitCallBadge').html(badgeParts.join(' '));

			// 2. Auto-fill empty QSO Entry fields from Callbook / past QSOs
			if (res.callsign_name && !$('#cockpitName').val()) {
				$('#cockpitName').val(res.callsign_name);
			}
			if (res.callsign_qth && !$('#cockpitQth').val()) {
				$('#cockpitQth').val(res.callsign_qth);
			}
			if (res.callsign_qra && !$('#cockpitGrid').val()) {
				$('#cockpitGrid').val(res.callsign_qra);
			}
			if (res.callsign_iota && !$('#cockpitIota').val()) {
				$('#cockpitIota').val(res.callsign_iota);
			}

			// 3. Render Callbook tab
			renderCallbookTab(clean, res);

			// 4. Show previous contacts with this callsign (partial) in Recent tab if worked before
			var tw = parseInt(res.timesWorked, 10) || 0;
			if (tw > 0) {
				$('#cockpitTimesWorkedBadge').removeClass('d-none').text(String(tw));
			} else {
				$('#cockpitTimesWorkedBadge').addClass('d-none').text('0');
			}
			if (res.partial && String(res.partial).trim() !== '' && tw > 0) {
				$('#cockpitPartialView').html(res.partial).removeClass('d-none');
				$('#cockpitRecentBody').addClass('d-none');
			} else {
				$('#cockpitPartialView').html('').addClass('d-none');
				$('#cockpitRecentBody').removeClass('d-none');
			}

			// 5. Update rotator bearing if returned and not already set by spot
			if (res.bearing) {
				var m = decodeBearingText(res.bearing).match(/(\d+(?:\.\d+)?)\s*°/);
				if (m && targetRotAz === null) {
					targetRotAz = parseFloat(m[1]);
					updateCompassUI();
				}
			}
		});
	}

	function resetQsoForm() {
		$('#cockpitCallsign').val('');
		$('#cockpitName, #cockpitQth, #cockpitGrid, #cockpitPota, #cockpitSota, #cockpitIota, #cockpitWwff, #cockpitComment, #cockpitNotes').val('');
		$('#cockpitCountry, #cockpitDxccId, #cockpitCqz, #cockpitItuz, #cockpitContinent').val('');
		$('#cockpitCallBadge').html('');
		resetCallbookAndDxcc();
		$('#cockpitCallsign').focus();
	}

	document.addEventListener('DOMContentLoaded', function() {
		profileState = loadInitialProfileState();
		layout = normalizeLayout(profileState.profiles[profileState.active].layout);
		renderProfileMenu();
		applyLayout(false);
		initMap();
		tickClock();
		setInterval(tickClock, 1000);
		renderContinentPresets();
		updateCompassUI();
		updateElevationUI();
		// Restore saved Radio & Rotator selections before first hardware poll
		try {
			var savedRadioInit = localStorage.getItem('cloudlog.cockpit.radioId');
			var radioElInit = document.getElementById('cockpitRadioSelect');
			if (savedRadioInit !== null && radioElInit && Array.from(radioElInit.options).some(function(o) { return o.value === savedRadioInit; })) {
				radioElInit.value = savedRadioInit;
			}
			renderRadioQuickBands();
			var savedRotInit = localStorage.getItem('cloudlog.cockpit.rotatorId');
			var rotElInit = document.getElementById('cockpitRotatorSelect');
			if (savedRotInit !== null && rotElInit && Array.from(rotElInit.options).some(function(o) { return o.value === savedRotInit; })) {
				rotElInit.value = savedRotInit;
			}
		} catch (e) {}
		pollHardware();
		setInterval(pollHardware, 3000);
		fetchSpots();
		setInterval(fetchSpots, 60000);
		setInterval(refreshRecentQsos, 5000);
		setInterval(function() {
			if (terminatorLayer && typeof terminatorLayer.setTime === 'function') {
				try { terminatorLayer.setTime(); } catch (e) {}
			}
		}, 60000);
		document.body.addEventListener('htmx:afterSwap', function(evt) {
			if (evt && evt.target && evt.target.id === 'cockpitRecentBody') {
				lastRecentQsoSig = '';
				renderRecentQsoMarkers();
			}
		});
		fetchSolar(false);
		setInterval(function() { fetchSolar(false); }, 300000);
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

		// Drag & Drop (header-only drag so map panning, sliders, and text selection never trigger card drag)
		var currentDropTarget = null;

		function flashWidget(wid) {
			var el = document.querySelector('.cockpit-widget[data-widget-id="' + wid + '"]');
			if (!el) return;
			el.classList.remove('is-just-placed');
			void el.offsetWidth;
			el.classList.add('is-just-placed');
			setTimeout(function() { el.classList.remove('is-just-placed'); }, 700);
		}

		function clearDropIndicators() {
			document.querySelectorAll('.cockpit-widget.cockpit-drop-before, .cockpit-widget.cockpit-drop-after').forEach(function(el) {
				el.classList.remove('cockpit-drop-before', 'cockpit-drop-after');
			});
			document.querySelectorAll('.cockpit-drop-zone.is-over').forEach(function(el) {
				el.classList.remove('is-over');
			});
		}

		function computeDropTarget(zone, clientY) {
			var col = zone.getAttribute('data-col');
			var widgets = Array.from(zone.querySelectorAll(':scope > .cockpit-widget')).filter(function(el) {
				return el.getAttribute('data-widget-id') !== draggedId;
			});
			if (widgets.length === 0) {
				return { col: col, targetEl: null, targetId: null, position: 'end' };
			}
			for (var i = 0; i < widgets.length; i++) {
				var rect = widgets[i].getBoundingClientRect();
				var mid = rect.top + rect.height / 2;
				if (clientY < mid) {
					return { col: col, targetEl: widgets[i], targetId: widgets[i].getAttribute('data-widget-id'), position: 'before' };
				}
			}
			var lastEl = widgets[widgets.length - 1];
			return { col: col, targetEl: lastEl, targetId: lastEl.getAttribute('data-widget-id'), position: 'after' };
		}

		// Enable draggable only when grabbing a widget's header (not buttons/inputs/selects/links)
		document.addEventListener('mousedown', function(e) {
			var header = e.target.closest('.cockpit-widget > .card-header');
			if (!header) return;
			if (e.target.closest('button, select, input, a, label, textarea')) return;
			var w = header.closest('.cockpit-widget');
			if (w) w.setAttribute('draggable', 'true');
		});

		document.addEventListener('mouseup', function() {
			if (!draggedId) {
				document.querySelectorAll('.cockpit-widget[draggable="true"]').forEach(function(el) {
					el.setAttribute('draggable', 'false');
				});
			}
		});

		document.addEventListener('dragstart', function(e) {
			var w = e.target.closest('.cockpit-widget');
			if (!w || w.getAttribute('draggable') !== 'true') {
				e.preventDefault();
				return;
			}
			draggedId = w.getAttribute('data-widget-id');
			currentDropTarget = null;
			w.classList.add('is-dragging');
			document.body.classList.add('cockpit-is-dragging');
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData('text/plain', draggedId);
		});

		// Gentle viewport edge auto-scroll while dragging widgets on tall pages
		document.addEventListener('dragover', function(e) {
			if (!draggedId) return;
			var edge = 75;
			if (e.clientY < edge) {
				window.scrollBy(0, -14);
			} else if (e.clientY > window.innerHeight - edge) {
				window.scrollBy(0, 14);
			}
		});

		document.addEventListener('dragend', function() {
			document.body.classList.remove('cockpit-is-dragging');
			document.querySelectorAll('.cockpit-widget').forEach(function(el) {
				el.classList.remove('is-dragging');
				el.setAttribute('draggable', 'false');
			});
			clearDropIndicators();
			draggedId = null;
			currentDropTarget = null;
		});

		document.querySelectorAll('.cockpit-drop-zone').forEach(function(zone) {
			zone.addEventListener('dragover', function(e) {
				if (!draggedId) return;
				e.preventDefault();
				clearDropIndicators();
				zone.classList.add('is-over');
				currentDropTarget = computeDropTarget(zone, e.clientY);
				if (currentDropTarget.targetEl) {
					currentDropTarget.targetEl.classList.add(
						currentDropTarget.position === 'before' ? 'cockpit-drop-before' : 'cockpit-drop-after'
					);
				}
			});
			zone.addEventListener('dragleave', function(e) {
				if (!zone.contains(e.relatedTarget)) {
					zone.classList.remove('is-over');
					zone.querySelectorAll('.cockpit-drop-before, .cockpit-drop-after').forEach(function(el) {
						el.classList.remove('cockpit-drop-before', 'cockpit-drop-after');
					});
				}
			});
			zone.addEventListener('drop', function(e) {
				e.preventDefault();
				if (!draggedId) return;
				var placedId = draggedId;
				var target = computeDropTarget(zone, e.clientY);
				clearDropIndicators();

				layout.left = layout.left.filter(function(id) { return id !== placedId; });
				layout.middle = layout.middle.filter(function(id) { return id !== placedId; });
				layout.right = layout.right.filter(function(id) { return id !== placedId; });

				var dest = (target.col === 'left') ? layout.left : ((target.col === 'middle') ? layout.middle : layout.right);
				if (target.targetId && dest.indexOf(target.targetId) !== -1) {
					var idx = dest.indexOf(target.targetId);
					dest.splice(target.position === 'after' ? idx + 1 : idx, 0, placedId);
				} else {
					dest.push(placedId);
				}
				currentDropTarget = null;
				applyLayout(true);
				flashWidget(placedId);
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
				applyLayout(true);
				flashWidget(wid);
			} else {
				if (layout.hidden.indexOf(wid) === -1) {
					layout.hidden.push(wid);
				}
				applyLayout(true);
			}
		});

		$('#cockpitSplitSelect').on('change', function() {
			var newSplit = this.value;
			var wasThree = isThreeCol();
			var nowThree = newSplit.split('-').length === 3;
			layout.split = newSplit;
			// Auto-populate 3rd column with Bandmap on the left when switching from 2-col to 3-col with an empty middle
			if (!wasThree && nowThree && layout.middle.length === 0) {
				layout.middle = layout.left.filter(function(id) { return id !== 'bandmap'; });
				layout.right = layout.right.filter(function(id) { return id !== 'bandmap'; });
				layout.left = ['bandmap'];
				layout.hidden = layout.hidden.filter(function(id) { return id !== 'bandmap'; });
			}
			applyLayout(true);
		});

		$('#cockpit3ColBandmapBtn').on('click', function() {
			layout.left = THREE_COL_BANDMAP_LAYOUT.left.slice();
			layout.middle = THREE_COL_BANDMAP_LAYOUT.middle.slice();
			layout.right = THREE_COL_BANDMAP_LAYOUT.right.slice();
			layout.hidden = THREE_COL_BANDMAP_LAYOUT.hidden.slice();
			layout.split = THREE_COL_BANDMAP_LAYOUT.split;
			applyLayout(true);
			toast('Switched to 3-Column + Bandmap layout', 'success');
		});

		$('#cockpitSwapColsBtn').on('click', function() {
			if (isThreeCol()) {
				var tmp = layout.left;
				layout.left = layout.middle;
				layout.middle = layout.right;
				layout.right = tmp;
			} else {
				var tmp2 = layout.left;
				layout.left = layout.right;
				layout.right = tmp2;
			}
			applyLayout(true);
			toast('Rotated columns', 'info');
		});

		$('#cockpitResetLayoutBtn').on('click', function() {
			layout = normalizeLayout(DEFAULT_LAYOUT);
			applyLayout(true);
			toast('Reset active profile to default layout', 'info');
		});

		// Layout Profiles dropdown & modal handlers
		$(document).on('click', '.cockpit-profile-switch', function() {
			var key = $(this).attr('data-profile-key');
			if (!profileState || !profileState.profiles[key]) return;
			profileState.active = key;
			layout = normalizeLayout(profileState.profiles[key].layout);
			renderProfileMenu();
			applyLayout(true);
			toast('Switched to profile "' + profileState.profiles[key].name + '"', 'success');
		});

		$(document).on('click', '.cockpit-profile-template', function() {
			var tk = $(this).attr('data-template');
			var tmpl = PROFILE_TEMPLATES[tk];
			if (!tmpl || !profileState) return;
			var key = tk;
			var n = 2;
			while (profileState.profiles[key]) {
				key = tk + '_' + n;
				n++;
			}
			var label = (n > 2) ? (tmpl.name + ' ' + (n - 1)) : tmpl.name;
			// Preserve current radioBands when creating from a template
			var newLayout = normalizeLayout(Object.assign({}, tmpl.layout, {
				radioBands: (layout && layout.radioBands) ? Object.assign({}, layout.radioBands) : {}
			}));
			profileState.profiles[key] = { name: label, layout: newLayout };
			profileState.active = key;
			layout = normalizeLayout(newLayout);
			renderProfileMenu();
			applyLayout(true);
			toast('Created profile "' + label + '"', 'success');
		});

		$(document).on('click', '#cockpitProfileSaveAsBtn', function() {
			profileModalMode = 'create';
			$('#cockpitProfileModalLabel').text('Save Layout As New Profile');
			$('#cockpitProfileModalSubmitBtn').text('Create Profile');
			$('#cockpitProfileNameInput').val('');
			var modalEl = document.getElementById('cockpitProfileModal');
			if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
				bootstrap.Modal.getOrCreateInstance(modalEl).show();
				setTimeout(function() { $('#cockpitProfileNameInput').focus(); }, 200);
			}
		});

		$(document).on('click', '#cockpitProfileRenameBtn', function() {
			if (!profileState || !profileState.profiles[profileState.active]) return;
			profileModalMode = 'rename';
			$('#cockpitProfileModalLabel').text('Rename Layout Profile');
			$('#cockpitProfileModalSubmitBtn').text('Save Name');
			$('#cockpitProfileNameInput').val(profileState.profiles[profileState.active].name);
			var modalEl = document.getElementById('cockpitProfileModal');
			if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
				bootstrap.Modal.getOrCreateInstance(modalEl).show();
				setTimeout(function() { $('#cockpitProfileNameInput').focus().select(); }, 200);
			}
		});

		$(document).on('click', '#cockpitProfileDeleteBtn', function() {
			if (!profileState) return;
			var keys = Object.keys(profileState.profiles);
			if (keys.length <= 1) return;
			var delKey = profileState.active;
			var delName = profileState.profiles[delKey] ? profileState.profiles[delKey].name : delKey;
			delete profileState.profiles[delKey];
			var remaining = Object.keys(profileState.profiles);
			profileState.active = remaining[0];
			layout = normalizeLayout(profileState.profiles[profileState.active].layout);
			renderProfileMenu();
			applyLayout(true);
			toast('Deleted profile "' + delName + '"', 'info');
		});

		$('#cockpitProfileModalForm').on('submit', function(e) {
			e.preventDefault();
			var name = $.trim($('#cockpitProfileNameInput').val());
			if (!name || !profileState) return;
			if (profileModalMode === 'rename') {
				profileState.profiles[profileState.active].name = name;
				renderProfileMenu();
				persistLayout();
				toast('Renamed profile to "' + name + '"', 'success');
			} else {
				var baseKey = name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '') || 'profile';
				var key = baseKey;
				var n = 2;
				while (profileState.profiles[key]) {
					key = baseKey + '_' + n;
					n++;
				}
				profileState.profiles[key] = {
					name: name,
					layout: normalizeLayout(layout)
				};
				profileState.active = key;
				renderProfileMenu();
				persistLayout();
				toast('Saved new profile "' + name + '"', 'success');
			}
			var modalEl = document.getElementById('cockpitProfileModal');
			if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
				bootstrap.Modal.getOrCreateInstance(modalEl).hide();
			}
		});

		// Bandmap widget controls
		$('#cockpitBmBand').on('change', function() {
			bmBand = this.value;
			bmZoom = 1;
			renderBandmap();
		});
		$('#cockpitBmZoomIn').on('click', function() {
			bmZoom = Math.min(8, bmZoom * 1.5);
			renderBandmap();
		});
		$('#cockpitBmZoomOut').on('click', function() {
			bmZoom = Math.max(1, bmZoom / 1.5);
			renderBandmap();
		});
		$('#cockpitBmFollowRig').on('change', function() {
			bmFollowRig = this.checked;
		});
		var bmDisp = document.getElementById('cockpitBmDisplay');
		if (bmDisp) {
			bmDisp.addEventListener('wheel', function(e) {
				e.preventDefault();
				if (e.deltaY < 0) bmZoom = Math.min(8, bmZoom * 1.25);
				else bmZoom = Math.max(1, bmZoom / 1.25);
				renderBandmap();
			}, { passive: false });
		}
		$(document).on('click', '.cockpit-bm-spot', function() {
			selectSpot($(this).attr('data-spot-id'));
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

		// Restore saved Follow Rig / Spot filter preferences
		try {
			var savedFollow = localStorage.getItem('cloudlog.cockpit.spotsFollowRig');
			if (savedFollow === 'true') {
				spotsFollowRig = true;
				$('#cockpitSpotsFollowRig').prop('checked', true);
				syncSpotsFromRig();
			} else {
				var savedBand = localStorage.getItem('cloudlog.cockpit.spotBand');
				var savedMode = localStorage.getItem('cloudlog.cockpit.spotMode');
				if (savedBand) { bandFilter = savedBand; $('#cockpitSpotBand').val(savedBand); }
				if (savedMode) { modeFilter = savedMode; $('#cockpitSpotMode').val(savedMode); }
				applyCwRbnLock();
			}
		} catch (e) {}

		$('#cockpitSpotsFollowRig').on('change', function() {
			spotsFollowRig = this.checked;
			try { localStorage.setItem('cloudlog.cockpit.spotsFollowRig', String(spotsFollowRig)); } catch (e) {}
			if (spotsFollowRig) {
				syncSpotsFromRig();
				toast('Live Spots following rig band & mode', 'info');
			} else {
				bandFilter = 'all';
				modeFilter = 'all';
				$('#cockpitSpotBand').val('all');
				$('#cockpitSpotMode').val('all');
				try {
					localStorage.setItem('cloudlog.cockpit.spotBand', 'all');
					localStorage.setItem('cloudlog.cockpit.spotMode', 'all');
				} catch (e) {}
				applyCwRbnLock();
				renderSpots();
			}
		});

		$('#cockpitBand, #cockpitMode').on('change', function() {
			if (spotsFollowRig) {
				syncSpotsFromRig();
			}
			if (lastSolarData) {
				renderSolarWidget(lastSolarData);
			}
		});

		try {
			var savedSolarView = localStorage.getItem('cloudlog.cockpit.solarBandView');
			if (savedSolarView && ['all', 'active', 'none'].indexOf(savedSolarView) !== -1) {
				solarBandView = savedSolarView;
				$('#cockpitSolarBandView').val(savedSolarView);
			}
		} catch (e) {}

		$('#cockpitSolarBandView').on('change', function() {
			solarBandView = this.value;
			try { localStorage.setItem('cloudlog.cockpit.solarBandView', solarBandView); } catch (e) {}
			if (lastSolarData) {
				renderSolarWidget(lastSolarData);
			}
		});

		$('#cockpitRadioSelect').on('change', function() {
			autoSelectedRadioOnce = true;
			try { localStorage.setItem('cloudlog.cockpit.radioId', this.value); } catch (e) {}
			catQsyGraceUntil = 0;
			lastCatFreqHz = 0;
			lastCatMode = '';
			renderRadioQuickBands();
			if (lastHardwareRadios.length > 0) {
				applyHardwareState(lastHardwareRadios, lastHardwareRotators);
			}
			pollHardware();
		});

		// Per-radio quick bands picker
		$('#cockpitRadioBandsBtn').on('click', function() {
			$('#cockpitRadioBandsPanel').toggleClass('d-none');
			renderRadioQuickBands();
		});

		$('.cockpit-rband-toggle').on('change', function() {
			var rKey = getSelectedRadioKey();
			if (!layout.radioBands) layout.radioBands = {};
			var current = Array.isArray(layout.radioBands[rKey])
				? layout.radioBands[rKey].slice()
				: RADIO_BAND_PRESETS.hf.slice();
			var band = $(this).attr('data-band');
			if (this.checked) {
				if (current.indexOf(band) === -1) current.push(band);
			} else {
				current = current.filter(function(b) { return b !== band; });
			}
			// Keep canonical frequency order
			current.sort(function(a, b) {
				return RADIO_BAND_PRESETS.all.indexOf(a) - RADIO_BAND_PRESETS.all.indexOf(b);
			});
			layout.radioBands[rKey] = current;
			renderRadioQuickBands();
			persistLayout();
		});

		$('.cockpit-rband-preset').on('click', function() {
			var preset = $(this).attr('data-preset');
			if (!RADIO_BAND_PRESETS[preset]) return;
			var rKey = getSelectedRadioKey();
			if (!layout.radioBands) layout.radioBands = {};
			layout.radioBands[rKey] = RADIO_BAND_PRESETS[preset].slice();
			renderRadioQuickBands();
			persistLayout();
			toast('Updated quick bands for ' + ($('#cockpitRadioBandsLabel').text() || 'radio'), 'info');
		});

		// Drag-to-resize widget height handles (Map, Live Spots, Bandmap)
		document.querySelectorAll('.cockpit-resize-bar').forEach(function(bar) {
			bar.addEventListener('pointerdown', function(e) {
				e.preventDefault();
				var key = bar.getAttribute('data-resize-key');
				var targetId = bar.getAttribute('data-resize-target');
				var minH = parseInt(bar.getAttribute('data-resize-min'), 10) || 200;
				var maxH = parseInt(bar.getAttribute('data-resize-max'), 10) || 1200;
				var targetEl = document.getElementById(targetId);
				if (!targetEl) return;

				var startY = e.clientY;
				var startH = targetEl.getBoundingClientRect().height;
				bar.classList.add('is-resizing');
				if (bar.setPointerCapture) {
					try { bar.setPointerCapture(e.pointerId); } catch (err) {}
				}

				function onMove(ev) {
					var nextH = Math.max(minH, Math.min(maxH, Math.round(startH + (ev.clientY - startY))));
					if (key === 'spots') {
						targetEl.style.height = nextH + 'px';
						targetEl.style.maxHeight = nextH + 'px';
					} else {
						targetEl.style.height = nextH + 'px';
					}
					if (!layout.heights) layout.heights = {};
					layout.heights[key] = nextH;
				}

				function onUp() {
					bar.classList.remove('is-resizing');
					window.removeEventListener('pointermove', onMove);
					window.removeEventListener('pointerup', onUp);
					window.removeEventListener('pointercancel', onUp);
					if (key === 'map' && mapInst) {
						try { mapInst.invalidateSize(); } catch (err) {}
					} else if (key === 'bandmap') {
						renderBandmap();
					}
					persistLayout();
				}

				window.addEventListener('pointermove', onMove);
				window.addEventListener('pointerup', onUp);
				window.addEventListener('pointercancel', onUp);
			});
		});

		// One-click Full Window Height toggle for Bandmap
		$('#cockpitBmFullHeightBtn').on('click', function() {
			if (!layout.heights) layout.heights = {};
			var targetFull = Math.max(420, Math.min(1300, Math.round(window.innerHeight - 210)));
			if (layout.heights.bandmap && Math.abs(layout.heights.bandmap - targetFull) < 30) {
				delete layout.heights.bandmap;
				toast('Bandmap height reset to default', 'info');
			} else {
				layout.heights.bandmap = targetFull;
				toast('Bandmap stretched to window height', 'info');
			}
			applyWidgetHeights();
			renderBandmap();
			persistLayout();
		});

		$('#cockpitRotatorSelect').on('change', function() {
			autoSelectedRotatorOnce = true;
			try { localStorage.setItem('cloudlog.cockpit.rotatorId', this.value); } catch (e) {}
			if (lastHardwareRotators.length > 0) {
				applyHardwareState(lastHardwareRadios, lastHardwareRotators);
			}
			pollHardware();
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
			if (spotsFollowRig) {
				spotsFollowRig = false;
				$('#cockpitSpotsFollowRig').prop('checked', false);
				try { localStorage.setItem('cloudlog.cockpit.spotsFollowRig', 'false'); } catch (e) {}
			}
			bandFilter = this.value;
			try { localStorage.setItem('cloudlog.cockpit.spotBand', bandFilter); } catch (e) {}
			renderSpots();
		});

		$('#cockpitSpotMode').on('change', function() {
			if (spotsFollowRig) {
				spotsFollowRig = false;
				$('#cockpitSpotsFollowRig').prop('checked', false);
				try { localStorage.setItem('cloudlog.cockpit.spotsFollowRig', 'false'); } catch (e) {}
			}
			modeFilter = this.value;
			try { localStorage.setItem('cloudlog.cockpit.spotMode', modeFilter); } catch (e) {}
			applyCwRbnLock();
			renderSpots();
		});

		$('#cockpitRefreshSpotsBtn').on('click', function() {
			fetchSpots();
			toast('Refreshing POTA & SOTA spots…', 'info');
		});

		$('#cockpitRefreshSolarBtn').on('click', function() {
			fetchSolar(true);
			toast('Refreshing solar & propagation data…', 'info');
		});

		$(document).on('click', '.cockpit-spot-row', function() {
			selectSpot($(this).attr('data-spot-id'));
		});

		// Quick band buttons (delegated so per-radio dynamic buttons work)
		$(document).on('click', '.cockpit-qband-btn', function() {
			sendCatQsy($(this).attr('data-freq'), $(this).attr('data-band'), $(this).attr('data-mode'));
		});

		// Rotator turn buttons, continent presets, manual Az/El, and compass click
		$('#cockpitTurnSpBtn').on('click', function() {
			if (targetRotAz !== null) commandRotator(targetRotAz);
		});
		$('#cockpitTurnLpBtn').on('click', function() {
			if (targetRotAz !== null) commandRotator((targetRotAz + 180) % 360);
		});
		$(document).on('click', '.cockpit-cont-btn', function() {
			var az = parseInt($(this).attr('data-az'), 10);
			if (!isNaN(az)) {
				targetRotAz = az;
				updateCompassUI();
				commandRotator(az);
			}
		});
		$('#cockpitManualGoBtn').on('click', function() {
			var azVal = parseFloat($('#cockpitManualAz').val());
			if (isNaN(azVal)) {
				toast('Enter an azimuth (0–359°)', 'warning');
				return;
			}
			var normAz = ((azVal % 360) + 360) % 360;
			var elRaw = $('#cockpitManualEl').is(':visible') ? $('#cockpitManualEl').val() : '';
			targetRotAz = normAz;
			updateCompassUI();
			commandRotator(normAz, elRaw);
		});
		$('#cockpitManualAz, #cockpitManualEl').on('keydown', function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				$('#cockpitManualGoBtn').click();
			}
		});
		$('#cockpitRotCompassSvg').on('click', function(e) {
			var rect = this.getBoundingClientRect();
			var cx = rect.left + rect.width / 2;
			var cy = rect.top + rect.height / 2;
			var dx = e.clientX - cx;
			var dy = e.clientY - cy;
			if (Math.hypot(dx, dy) < 8) return;
			var deg = Math.round(((Math.atan2(dy, dx) * 180 / Math.PI) + 90 + 360) % 360);
			targetRotAz = deg;
			updateCompassUI();
			commandRotator(deg);
		});

		// Live callbook & DXCC lookup while typing (debounced) + on blur
		$('#cockpitCallsign').on('input', function() {
			var val = this.value;
			clearTimeout(lookupDebounceTimer);
			if (!String(val || '').trim()) {
				resetCallbookAndDxcc();
				$('#cockpitCallBadge').html('');
				return;
			}
			lookupDebounceTimer = setTimeout(function() {
				lookupCallsign(val, false);
			}, 450);
		});
		$('#cockpitCallsign').on('blur', function() {
			clearTimeout(lookupDebounceTimer);
			lookupCallsign(this.value, false);
		});

		$('#cockpitResetBtn').on('click', resetQsoForm);
		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape' && !document.querySelector('.modal.show, .offcanvas.show')) {
				resetQsoForm();
			}
		});

		// Station Location switcher modal
		$('#cockpitStationFilter').on('input', function() {
			var q = String(this.value || '').trim().toLowerCase();
			document.querySelectorAll('.cockpit-station-pick').forEach(function(btn) {
				var hay = btn.getAttribute('data-search') || '';
				btn.classList.toggle('d-none', q !== '' && hay.indexOf(q) === -1);
			});
		});

		$(document).on('click', '.cockpit-station-pick', function() {
			var newId = parseInt($(this).attr('data-station-id'), 10);
			if (!newId || !cfg.urls || !cfg.urls.switchStation) return;
			if (newId === cfg.stationId) {
				var modalEl = document.getElementById('cockpitStationModal');
				if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
					bootstrap.Modal.getOrCreateInstance(modalEl).hide();
				}
				return;
			}
			var $btn = $(this).prop('disabled', true);
			$.post(cfg.urls.switchStation, { station_id: newId }, function(res) {
				if (res && res.ok) {
					toast('Switched Station Location — reloading Cockpit…', 'success');
					window.location.reload();
				} else {
					$btn.prop('disabled', false);
					toast((res && res.error) ? res.error : 'Could not switch station location', 'danger');
				}
			}, 'json').fail(function() {
				$btn.prop('disabled', false);
				toast('Could not switch station location', 'danger');
			});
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
