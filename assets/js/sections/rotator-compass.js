(function () {
	var STORAGE_KEY = 'cloudlogRotatorId';
	var channel = (typeof BroadcastChannel !== 'undefined') ? new BroadcastChannel('cloudlog-rotator') : null;
	var context = {};
	var currentAz = null;
	var targetBearing = null;
	var previewAz = null;
	var dragging = false;
	var targetTimer = null;

	function el(id) { return document.getElementById(id); }
	var commandedAz = null;

	function setStatus(message, kind) {
		var statusEl = el('rc-status');
		statusEl.textContent = message;
		statusEl.className = 'rc-status' + (kind ? ' ' + kind : ' rc-muted');
	}

	function selectedRotatorId() {
		return el('rc-rotator').value;
	}

	function normalize(deg) {
		deg = Number(deg) % 360;
		if (deg < 0) deg += 360;
		return deg;
	}

	function polar(az, radius) {
		var rad = (normalize(az) - 90) * Math.PI / 180;
		return {
			x: 160 + Math.cos(rad) * radius,
			y: 160 + Math.sin(rad) * radius
		};
	}

	function setNeedle(id, az, radius) {
		var needle = el(id);
		if (az === null || az === undefined || isNaN(az)) {
			needle.setAttribute('visibility', 'hidden');
			return;
		}
		var tip = polar(az, radius);
		needle.setAttribute('x2', tip.x.toFixed(1));
		needle.setAttribute('y2', tip.y.toFixed(1));
		needle.setAttribute('visibility', 'visible');
	}

	function drawTicks() {
		var group = el('rc-ticks');
		var html = '';
		for (var deg = 0; deg < 360; deg += 10) {
			var outer = polar(deg, 142);
			var inner = polar(deg, deg % 30 === 0 ? 126 : 134);
			html += '<line x1="' + inner.x.toFixed(1) + '" y1="' + inner.y.toFixed(1) + '" x2="' + outer.x.toFixed(1) + '" y2="' + outer.y.toFixed(1) + '" stroke="var(--rc-muted)" stroke-width="' + (deg % 30 === 0 ? 2 : 1) + '"></line>';
		}
		group.innerHTML = html;
	}

	function headingFromEvent(event) {
		var svg = el('compass');
		var rect = svg.getBoundingClientRect();
		var x = (event.clientX - rect.left) * (320 / rect.width) - 160;
		var y = (event.clientY - rect.top) * (320 / rect.height) - 160;
		return normalize(Math.atan2(x, -y) * 180 / Math.PI);
	}

	function readOpenerContext() {
		try {
			if (!window.opener || window.opener.closed) return null;
			var doc = window.opener.document;
			var page = (window.opener.cloudlogRotatorContext || 'qso');
			var ctx = {
				page: page,
				rotatorId: '',
				callsign: '',
				locator: '',
				stationProfile: '',
				myGrid: window.opener.my_gridsquare || ''
			};
			var select = doc.getElementById('rotator-select');
			if (select) ctx.rotatorId = select.value;
			var callsign = doc.getElementById('callsign');
			if (callsign) ctx.callsign = (callsign.value || '').toUpperCase().trim();
			if (page === 'contest') {
				var contestGrid = doc.getElementById('exch_gridsquare_r');
				if (contestGrid) ctx.locator = (contestGrid.value || '').toUpperCase().trim();
			} else {
				var locator = doc.getElementById('locator');
				if (locator) ctx.locator = (locator.value || '').toUpperCase().trim();
				var station = doc.getElementById('stationProfile') || doc.getElementById('qso-topbar-station');
				if (station) ctx.stationProfile = station.value || '';
				if (window.opener.station_gridsquares && ctx.stationProfile && window.opener.station_gridsquares[ctx.stationProfile]) {
					ctx.myGrid = window.opener.station_gridsquares[ctx.stationProfile];
				}
			}
			return ctx;
		} catch (e) {
			return null;
		}
	}

	function applyContext(next) {
		if (!next) return;
		context = next;
		if (next.rotatorId && el('rc-rotator').querySelector('option[value="' + next.rotatorId + '"]')) {
			el('rc-rotator').value = next.rotatorId;
		}
		refreshTarget();
	}

	function refreshTarget() {
		var live = readOpenerContext();
		if (live) context = Object.assign({}, context, live);

		jQuery.post(base_url + 'index.php/rotator/target', {
			callsign: context.callsign || '',
			locator: context.locator || '',
			stationProfile: context.stationProfile || '',
			my_grid: context.myGrid || ''
		}).done(function (data) {
			if (!data || !data.ok) {
				targetBearing = null;
				el('rc-target').textContent = '—';
				el('rc-distance').textContent = '—';
				el('rc-target-label').textContent = (data && data.message) ? data.message : 'No target yet';
				setNeedle('rc-target-needle', null);
				return;
			}
			targetBearing = Number(data.bearing);
			el('rc-target').textContent = targetBearing.toFixed(0) + '°';
			el('rc-distance').textContent = data.distance ? (Number(data.distance).toFixed(0) + ' km') : '—';
			el('rc-target-label').textContent = (context.callsign ? context.callsign + ' · ' : '') + data.label;
			setNeedle('rc-target-needle', targetBearing, 108);
		});
	}

	function pollStatus() {
		var id = selectedRotatorId();
		if (!id) return;
		jQuery.getJSON(base_url + 'index.php/rotator/json/' + encodeURIComponent(id)).done(function (data) {
			if (!data || !data.ok) return;
			currentAz = data.azimuth;
			el('rc-el').textContent = (data.elevation === null || data.elevation === undefined) ? '—' : Number(data.elevation).toFixed(0) + '°';
			if (commandedAz !== null && currentAz !== null && currentAz !== undefined && Math.abs(normalize(currentAz) - commandedAz) <= 3) {
				commandedAz = null;
			}
			var shownAz = commandedAz !== null ? commandedAz : currentAz;
			el('rc-az').textContent = (shownAz === null || shownAz === undefined) ? '—' : Number(shownAz).toFixed(0) + '°';
			setNeedle('rc-current-needle', shownAz === null || shownAz === undefined ? 0 : shownAz, 118);
		});
	}

	function queueHeading(azimuth) {
		var id = selectedRotatorId();
		if (!id) {
			setStatus('Select a rotator first.', 'error');
			return;
		}
		azimuth = normalize(azimuth);
		commandedAz = azimuth;
		el('rc-heading').value = Math.round(azimuth);
		el('rc-az').textContent = Math.round(azimuth) + '°';
		setNeedle('rc-current-needle', azimuth, 118);
		setNeedle('rc-preview-needle', azimuth, 124);
		setStatus('Pointing to ' + Math.round(azimuth) + '°…');
		jQuery.post(base_url + 'index.php/rotator/point', {
			rotator_id: id,
			azimuth: azimuth
		}).done(function (response) {
			if (response && response.success) {
				setStatus('Moving to ' + Number(response.azimuth).toFixed(0) + '°', 'ok');
			} else {
				commandedAz = null;
				setStatus((response && response.message) ? response.message : 'Could not queue rotator command.', 'error');
			}
		}).fail(function () {
			commandedAz = null;
			setStatus('Could not queue rotator command.', 'error');
		});
	}

	function beam(longPath) {
		if (targetBearing === null) {
			refreshTarget();
			setStatus('No target heading yet. Enter a callsign or grid on the logging page.', 'error');
			return;
		}
		queueHeading(longPath ? targetBearing + 180 : targetBearing);
	}

	function restoreSelection() {
		var saved = '';
		try { saved = localStorage.getItem(STORAGE_KEY) || ''; } catch (e) {}
		if (saved && el('rc-rotator').querySelector('option[value="' + saved + '"]')) {
			el('rc-rotator').value = saved;
		}
	}

	function bindCompass() {
		var svg = el('compass');
		svg.addEventListener('pointerdown', function (event) {
			event.preventDefault();
			dragging = true;
			svg.setPointerCapture(event.pointerId);
			previewAz = headingFromEvent(event);
			setNeedle('rc-preview-needle', previewAz, 124);
			el('rc-heading').value = Math.round(previewAz);
		});
		svg.addEventListener('pointermove', function (event) {
			if (!dragging) return;
			previewAz = headingFromEvent(event);
			setNeedle('rc-preview-needle', previewAz, 124);
			el('rc-heading').value = Math.round(previewAz);
		});
		svg.addEventListener('pointerup', function (event) {
			if (!dragging) return;
			dragging = false;
			previewAz = headingFromEvent(event);
			queueHeading(previewAz);
		});
		svg.addEventListener('pointercancel', function () {
			dragging = false;
		});
	}

	drawTicks();
	restoreSelection();
	bindCompass();

	el('rc-rotator').addEventListener('change', function () {
		try { localStorage.setItem(STORAGE_KEY, this.value); } catch (e) {}
		if (channel) channel.postMessage({ type: 'select', rotatorId: this.value });
		pollStatus();
	});
	el('rc-beam').addEventListener('click', function () { beam(false); });
	el('rc-longpath').addEventListener('click', function () { beam(true); });
	el('rc-point').addEventListener('click', function () { queueHeading(el('rc-heading').value); });

	if (channel) {
		channel.onmessage = function (event) {
			var data = event.data || {};
			if (data.type === 'context') applyContext(data);
		};
		channel.postMessage({ type: 'hello' });
	}
	if (window.opener && !window.opener.closed) {
		try { window.opener.postMessage({ type: 'hello' }, window.location.origin); } catch (e) {}
	}
	window.addEventListener('message', function (event) {
		if (event.origin !== window.location.origin) return;
		if (event.data && event.data.type === 'context') applyContext(event.data);
	});

	try {
		var stored = localStorage.getItem('cloudlogRotatorContext');
		if (stored) applyContext(JSON.parse(stored));
	} catch (e) {}

	pollStatus();
	refreshTarget();
	setInterval(function () { if (!document.hidden) pollStatus(); }, 1500);
	targetTimer = setInterval(function () { if (!document.hidden) refreshTarget(); }, 2000);
	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) {
			pollStatus();
			refreshTarget();
		}
	});
}());
