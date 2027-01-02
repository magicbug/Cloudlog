(function() {
	if (window.__cloudlogCommandPaletteInit) {
		return;
	}
	window.__cloudlogCommandPaletteInit = true;

	var modalEl = null;
	var modalInst = null;
	var inputEl = null;
	var listEl = null;
	var statusEl = null;

	var navItems = [];
	var contextLoaded = false;
	var contextLoading = false;
	var stations = [];
	var logbooks = [];
	var flatResults = [];
	var selectedIdx = 0;

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function collectNavbarItems() {
		var items = [];
		var seen = {};
		var nav = document.querySelector('nav.navbar');
		if (!nav) {
			return items;
		}

		var links = nav.querySelectorAll('a[href]');
		for (var i = 0; i < links.length; i++) {
			var a = links[i];
			var href = a.getAttribute('href') || '';
			if (!href || href === '#' || href.indexOf('javascript:') === 0) {
				continue;
			}
			var label = (a.textContent || '').replace(/\s+/g, ' ').trim();
			if (!label) {
				label = (a.getAttribute('title') || '').trim();
			}
			if (!label || seen[href]) {
				continue;
			}
			seen[href] = true;

			var category = 'Navigation';
			var dropdown = a.closest('.dropdown');
			if (dropdown) {
				var toggle = dropdown.querySelector('.dropdown-toggle');
				if (toggle) {
					var catText = (toggle.getAttribute('title') || toggle.textContent || '').replace(/\s+/g, ' ').trim();
					if (catText) {
						category = catText;
					}
				}
			}

			var iconEl = a.querySelector('i');
			var iconClass = iconEl ? iconEl.className : 'fas fa-arrow-right';
			var titleHint = (a.getAttribute('title') || '').trim();

			items.push({
				id: 'nav:' + href,
				type: 'nav',
				label: label,
				subtitle: titleHint && titleHint.toLowerCase() !== label.toLowerCase() ? titleHint : '',
				category: category,
				icon: iconClass,
				href: href,
				keywords: (label + ' ' + category + ' ' + titleHint + ' ' + href).toLowerCase()
			});
		}
		return items;
	}

	function loadContext() {
		if (contextLoaded || contextLoading) {
			return;
		}
		if (typeof base_url === 'undefined') {
			return;
		}
		contextLoading = true;
		$.ajax({
			url: base_url + 'index.php/commandpalette/context',
			type: 'GET',
			dataType: 'json',
			success: function(res) {
				contextLoading = false;
				if (res && res.ok) {
					contextLoaded = true;
					stations = Array.isArray(res.stations) ? res.stations : [];
					logbooks = Array.isArray(res.logbooks) ? res.logbooks : [];
					renderResults();
				}
			},
			error: function() {
				contextLoading = false;
			}
		});
	}

	function looksLikeCallsign(q) {
		var trimmed = q.trim().toUpperCase();
		if (trimmed.length < 3 || trimmed.length > 15) {
			return false;
		}
		return /^[A-Z0-9\/]+$/.test(trimmed) && /[0-9]/.test(trimmed) && /[A-Z]/.test(trimmed);
	}

	function buildResults(query) {
		var q = (query || '').trim();
		var qLower = q.toLowerCase();
		var groups = [];

		// 1. Dynamic Callsign Actions (only prioritize at top when query looks like a callsign)
		var fallbackSearchItem = null;
		if (q.length >= 2) {
			var callUpper = q.toUpperCase();
			if (looksLikeCallsign(q)) {
				groups.push({
					title: 'Callsign & Quick Actions',
					items: [
						{
							id: 'quicklog:' + callUpper,
							type: 'quicklog',
							label: 'Quick Log ' + callUpper,
							subtitle: 'Open Live QSO pre-filled with ' + callUpper,
							category: 'Callsign',
							icon: 'fas fa-plus-circle text-primary',
							call: callUpper
						},
						{
							id: 'search:' + callUpper,
							type: 'search',
							label: 'Search logbook for "' + callUpper + '"',
							subtitle: 'Find matching QSOs in your logbook',
							category: 'Callsign',
							icon: 'fas fa-search',
							call: callUpper
						},
						{
							id: 'qrz:' + callUpper,
							type: 'external',
							label: 'Look up ' + callUpper + ' on QRZ.com',
							subtitle: 'Open QRZ callsign profile in a new tab',
							category: 'Callsign',
							icon: 'fas fa-external-link-alt',
							href: 'https://www.qrz.com/db/' + encodeURIComponent(callUpper)
						}
					]
				});
			} else {
				fallbackSearchItem = {
					id: 'search:' + callUpper,
					type: 'search',
					label: 'Search logbook for "' + callUpper + '"',
					subtitle: 'Find matching QSOs in your logbook',
					category: 'Search',
					icon: 'fas fa-search',
					call: callUpper
				};
			}
		}

		// 2. Switch Station Profile
		if (stations.length > 0) {
			var stnMatches = stations.filter(function(s) {
				if (!qLower) return true;
				var hay = (s.name + ' ' + s.callsign + ' ' + s.grid + ' station profile location switch').toLowerCase();
				return hay.indexOf(qLower) !== -1;
			}).map(function(s) {
				return {
					id: 'station:' + s.id,
					type: 'station',
					stationId: s.id,
					label: s.name,
					subtitle: s.callsign + (s.grid ? ' · ' + s.grid : ''),
					badge: s.active ? 'Active' : '',
					category: 'Station Profile',
					icon: 'fas fa-home'
				};
			});
			if (stnMatches.length > 0) {
				groups.push({ title: 'Switch Station Profile', items: stnMatches.slice(0, qLower ? 8 : 4) });
			}
		}

		// 3. Switch Active Logbook
		if (logbooks.length > 1 || (qLower && logbooks.length > 0)) {
			var lbMatches = logbooks.filter(function(l) {
				if (!qLower) return true;
				var hay = (l.name + ' logbook switch').toLowerCase();
				return hay.indexOf(qLower) !== -1;
			}).map(function(l) {
				return {
					id: 'logbook:' + l.id,
					type: 'logbook',
					logbookId: l.id,
					label: l.name,
					subtitle: 'Switch active station logbook',
					badge: l.active ? 'Active' : '',
					category: 'Logbook',
					icon: 'fas fa-book'
				};
			});
			if (lbMatches.length > 0) {
				groups.push({ title: 'Switch Active Logbook', items: lbMatches.slice(0, qLower ? 8 : 4) });
			}
		}

		// 4. Navigation Pages
		var matchedNav = navItems.filter(function(item) {
			if (!qLower) {
				return true;
			}
			var tokens = qLower.split(/\s+/);
			for (var i = 0; i < tokens.length; i++) {
				if (item.keywords.indexOf(tokens[i]) === -1) {
					return false;
				}
			}
			return true;
		});

		if (matchedNav.length > 0) {
			groups.push({
				title: qLower ? 'Pages & Tools' : 'Jump to Page',
				items: matchedNav.slice(0, qLower ? 20 : 12)
			});
		}

		if (fallbackSearchItem) {
			groups.push({
				title: 'Logbook Search',
				items: [fallbackSearchItem]
			});
		}

		return groups;
	}

	function renderResults() {
		if (!listEl) {
			return;
		}
		var query = inputEl ? inputEl.value : '';
		var groups = buildResults(query);
		flatResults = [];

		if (groups.length === 0) {
			listEl.innerHTML = '<div class="cmdp-empty text-center py-4 text-muted small">No matching pages, stations, or logbooks.</div>';
			return;
		}

		var html = '';
		for (var g = 0; g < groups.length; g++) {
			var group = groups[g];
			html += '<div class="cmdp-group-title">' + escapeHtml(group.title) + '</div>';
			for (var i = 0; i < group.items.length; i++) {
				var item = group.items[i];
				var idx = flatResults.length;
				flatResults.push(item);

				html += '<button type="button" class="cmdp-item' + (idx === selectedIdx ? ' is-selected' : '') + '" data-cmdp-idx="' + idx + '">' +
					'<span class="cmdp-item-icon"><i class="' + escapeHtml(item.icon) + '"></i></span>' +
					'<span class="cmdp-item-main">' +
						'<span class="cmdp-item-label">' + escapeHtml(item.label) + '</span>' +
						(item.subtitle ? '<span class="cmdp-item-sub">' + escapeHtml(item.subtitle) + '</span>' : '') +
					'</span>' +
					'<span class="cmdp-item-right">' +
						(item.badge ? '<span class="badge text-bg-success cmdp-badge">' + escapeHtml(item.badge) + '</span>' : '<span class="cmdp-cat">' + escapeHtml(item.category) + '</span>') +
					'</span>' +
				'</button>';
			}
		}

		if (selectedIdx >= flatResults.length) {
			selectedIdx = Math.max(0, flatResults.length - 1);
		}
		listEl.innerHTML = html;
		updateActiveVisual();
	}

	function updateActiveVisual() {
		if (!listEl) {
			return;
		}
		var btns = listEl.querySelectorAll('.cmdp-item');
		for (var i = 0; i < btns.length; i++) {
			var isSel = i === selectedIdx;
			btns[i].classList.toggle('is-selected', isSel);
			if (isSel) {
				try {
					btns[i].scrollIntoView({ block: 'nearest' });
				} catch (e) {}
			}
		}
	}

	function setStatus(msg) {
		if (statusEl) {
			statusEl.textContent = msg;
		}
	}

	function executeItem(item) {
		if (!item) {
			return;
		}
		if (item.type === 'nav') {
			window.location.href = item.href;
		} else if (item.type === 'external') {
			window.open(item.href, '_blank', 'noopener');
			closePalette();
		} else if (item.type === 'search') {
			window.location.href = base_url + 'index.php/search?callsign=' + encodeURIComponent(item.call);
		} else if (item.type === 'quicklog') {
			try {
				localStorage.setItem('quicklogCallsign', item.call);
			} catch (e) {}
			window.location.href = base_url + 'index.php/qso?manual=0';
		} else if (item.type === 'station') {
			setStatus('Switching station profile...');
			$.ajax({
				url: base_url + 'index.php/commandpalette/switch_station',
				type: 'POST',
				dataType: 'json',
				data: { station_id: item.stationId },
				success: function(res) {
					if (res && res.ok) {
						window.location.reload();
					} else {
						setStatus('Could not switch station profile.');
					}
				},
				error: function() {
					setStatus('Could not switch station profile.');
				}
			});
		} else if (item.type === 'logbook') {
			setStatus('Switching active logbook...');
			$.ajax({
				url: base_url + 'index.php/commandpalette/switch_logbook',
				type: 'POST',
				dataType: 'json',
				data: { logbook_id: item.logbookId },
				success: function(res) {
					if (res && res.ok) {
						window.location.reload();
					} else {
						setStatus('Could not switch logbook.');
					}
				},
				error: function() {
					setStatus('Could not switch logbook.');
				}
			});
		}
	}

	function openPalette() {
		if (!modalEl || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
			return;
		}
		if (!modalInst) {
			modalInst = bootstrap.Modal.getOrCreateInstance(modalEl);
		}
		if (navItems.length === 0) {
			navItems = collectNavbarItems();
		}
		loadContext();
		if (inputEl) {
			inputEl.value = '';
		}
		selectedIdx = 0;
		setStatus('↑↓ Navigate · Enter Open · Esc Close');
		renderResults();
		modalInst.show();
	}

	function closePalette() {
		if (modalInst) {
			modalInst.hide();
		}
	}

	window.openCommandPalette = openPalette;

	document.addEventListener('DOMContentLoaded', function() {
		modalEl = document.getElementById('cloudlogCommandPalette');
		if (!modalEl) {
			return;
		}
		inputEl = document.getElementById('cmdpInput');
		listEl = document.getElementById('cmdpResults');
		statusEl = document.getElementById('cmdpStatus');

		// Update shortcut hint for macOS
		var isMac = /Mac|iPod|iPhone|iPad/i.test(navigator.platform || '');
		var kbdHint = document.getElementById('navCmdPaletteKbd');
		if (kbdHint && isMac) {
			kbdHint.textContent = '⌘K';
		}

		modalEl.addEventListener('shown.bs.modal', function() {
			if (inputEl) {
				inputEl.focus();
			}
		});

		if (inputEl) {
			inputEl.addEventListener('input', function() {
				selectedIdx = 0;
				renderResults();
			});

			inputEl.addEventListener('keydown', function(e) {
				if (e.key === 'ArrowDown') {
					e.preventDefault();
					if (flatResults.length > 0) {
						selectedIdx = (selectedIdx + 1) % flatResults.length;
						updateActiveVisual();
					}
				} else if (e.key === 'ArrowUp') {
					e.preventDefault();
					if (flatResults.length > 0) {
						selectedIdx = (selectedIdx - 1 + flatResults.length) % flatResults.length;
						updateActiveVisual();
					}
				} else if (e.key === 'Enter') {
					e.preventDefault();
					executeItem(flatResults[selectedIdx]);
				}
			});
		}

		if (listEl) {
			listEl.addEventListener('click', function(e) {
				var btn = e.target.closest('.cmdp-item');
				if (!btn) {
					return;
				}
				var idx = parseInt(btn.getAttribute('data-cmdp-idx'), 10);
				if (!isNaN(idx) && flatResults[idx]) {
					executeItem(flatResults[idx]);
				}
			});

			listEl.addEventListener('mousemove', function(e) {
				var btn = e.target.closest('.cmdp-item');
				if (!btn) {
					return;
				}
				var idx = parseInt(btn.getAttribute('data-cmdp-idx'), 10);
				if (!isNaN(idx) && idx !== selectedIdx) {
					selectedIdx = idx;
					updateActiveVisual();
				}
			});
		}

		var triggerBtn = document.getElementById('navCmdPaletteBtn');
		if (triggerBtn) {
			triggerBtn.addEventListener('click', function() {
				this.blur();
				openPalette();
			});
		}

		document.addEventListener('keydown', function(e) {
			if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'k' || e.key === 'K')) {
				e.preventDefault();
				if (modalEl.classList.contains('show')) {
					closePalette();
				} else {
					openPalette();
				}
			}
		});
	});
})();
