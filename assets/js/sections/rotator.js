(function () {
	var STORAGE_KEY = 'cloudlogRotatorId';
	var channel = (typeof BroadcastChannel !== 'undefined') ? new BroadcastChannel('cloudlog-rotator') : null;
	var pollTimer = null;
	var compassWindow = null;

	function contextName() {
		return window.cloudlogRotatorContext || 'qso';
	}

	function selectedRotatorId() {
		var select = document.getElementById('rotator-select');
		return select ? select.value : '';
	}

	function setReadout(text, title) {
		var el = document.getElementById('rotator-az-readout');
		if (!el) return;
		el.textContent = text;
		if (title) el.title = title;
	}

	function entryContext() {
		var ctx = {
			type: 'context',
			page: contextName(),
			rotatorId: selectedRotatorId(),
			callsign: '',
			locator: '',
			stationProfile: '',
			myGrid: (typeof my_gridsquare !== 'undefined') ? my_gridsquare : ''
		};

		var callsign = document.getElementById('callsign');
		if (callsign) ctx.callsign = (callsign.value || '').toUpperCase().trim();

		if (contextName() === 'contest') {
			var contestGrid = document.getElementById('exch_gridsquare_r');
			if (contestGrid) ctx.locator = (contestGrid.value || '').toUpperCase().trim();
		} else {
			var locator = document.getElementById('locator');
			if (locator) ctx.locator = (locator.value || '').toUpperCase().trim();
			var station = document.getElementById('stationProfile') || document.getElementById('qso-topbar-station');
			if (station) ctx.stationProfile = station.value || '';
			if (typeof station_gridsquares !== 'undefined' && ctx.stationProfile && station_gridsquares[ctx.stationProfile]) {
				ctx.myGrid = station_gridsquares[ctx.stationProfile];
			}
		}

		return ctx;
	}

	function publishContext() {
		var ctx = entryContext();
		try {
			localStorage.setItem('cloudlogRotatorContext', JSON.stringify(ctx));
		} catch (e) {}
		if (channel) channel.postMessage(ctx);
		if (compassWindow && !compassWindow.closed) {
			try { compassWindow.postMessage(ctx, window.location.origin); } catch (e) {}
		}
		return ctx;
	}

	function showToast(message, isError) {
		var existing = document.getElementById('rotator-point-toast');
		if (existing) existing.remove();
		var toast = document.createElement('div');
		toast.id = 'rotator-point-toast';
		toast.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success') + ' py-1 px-2 small shadow-sm';
		toast.style.position = 'fixed';
		toast.style.right = '16px';
		toast.style.bottom = '16px';
		toast.style.zIndex = '2000';
		toast.textContent = message;
		document.body.appendChild(toast);
		setTimeout(function () { if (toast.parentNode) toast.remove(); }, 2800);
	}

	function pollStatus() {
		var id = selectedRotatorId();
		if (!id) {
			setReadout('—', 'No rotator selected');
			return;
		}
		$.getJSON(base_url + 'index.php/rotator/json/' + encodeURIComponent(id))
			.done(function (data) {
				if (!data || !data.ok) {
					setReadout('—', 'Rotator status unavailable');
					return;
				}
				if (data.azimuth === null || data.azimuth === undefined) {
					setReadout('—', data.rotator || 'Rotator');
				} else {
					setReadout(Number(data.azimuth).toFixed(0) + '°', (data.rotator || 'Rotator') + ' azimuth');
				}
				if (channel) {
					channel.postMessage({
						type: 'status',
						id: data.id,
						azimuth: data.azimuth,
						elevation: data.elevation,
						rotator: data.rotator
					});
				}
			})
			.fail(function () {
				setReadout('—', 'Rotator status unavailable');
			});
	}

	function startPolling() {
		if (pollTimer) clearInterval(pollTimer);
		pollStatus();
		pollTimer = setInterval(function () {
			if (!document.hidden) pollStatus();
		}, 2000);
	}

	document.addEventListener('visibilitychange', function () {
		if (!document.hidden && pollTimer) {
			pollStatus();
		}
	});

	function queueHeading(azimuth) {
		var id = selectedRotatorId();
		if (!id) {
			showToast('Select a rotator first.', true);
			return $.Deferred().reject().promise();
		}
		return $.post(base_url + 'index.php/rotator/point', {
			rotator_id: id,
			azimuth: azimuth
		}).done(function (response) {
			if (response && response.success) {
				showToast('Queued ' + Number(response.azimuth).toFixed(0) + '°');
			} else {
				showToast((response && response.message) ? response.message : 'Could not queue rotator command.', true);
			}
		}).fail(function () {
			showToast('Could not queue rotator command.', true);
		});
	}

	function lookupTarget() {
		var ctx = publishContext();
		return $.post(base_url + 'index.php/rotator/target', {
			callsign: ctx.callsign,
			locator: ctx.locator,
			stationProfile: ctx.stationProfile,
			my_grid: ctx.myGrid
		});
	}

	function beamToTarget() {
		lookupTarget().done(function (data) {
			if (!data || !data.ok || data.bearing === null || data.bearing === undefined) {
				showToast((data && data.message) ? data.message : 'No heading available yet.', true);
				return;
			}
			queueHeading(data.bearing).done(function (response) {
				if (response && response.success) {
					showToast('Beaming ' + data.bearing + '° · ' + data.label);
				}
			});
		}).fail(function () {
			showToast('Could not work out a heading.', true);
		});
	}

	function openCompass() {
		var width = 440;
		var height = 640;
		var left = (screen.width - width) / 2;
		var top = (screen.height - height) / 2;
		var features = 'width=' + width + ',height=' + height + ',left=' + left + ',top=' + top + ',' +
			'toolbar=no,location=no,directories=no,status=no,menubar=no,' +
			'scrollbars=yes,resizable=yes,copyhistory=no';

		publishContext();
		compassWindow = window.open(base_url + 'index.php/rotator/compass', 'rotatorcompass', features);
		if (compassWindow) {
			compassWindow.focus();
		}
	}

	function restoreSelection() {
		var select = document.getElementById('rotator-select');
		if (!select || !select.options.length) return;
		var saved = '';
		try { saved = localStorage.getItem(STORAGE_KEY) || ''; } catch (e) {}
		if (saved && select.querySelector('option[value="' + saved + '"]')) {
			select.value = saved;
		}
	}

	function bind() {
		if (!document.getElementById('rotator-select') && !document.getElementById('rotator-compass-btn')) {
			return;
		}

		restoreSelection();

		$('#rotator-select').on('change', function () {
			try { localStorage.setItem(STORAGE_KEY, this.value); } catch (e) {}
			publishContext();
			startPolling();
		});

		$('#rotator-beam-btn, #rotator-beam-lookup-btn').on('click', function (e) {
			e.preventDefault();
			beamToTarget();
		});

		$('#rotator-compass-btn').on('click', function (e) {
			e.preventDefault();
			openCompass();
		});

		$(document).on('change input blur', '#callsign, #locator, #exch_gridsquare_r, #stationProfile, #qso-topbar-station', function () {
			publishContext();
		});

		if (channel) {
			channel.onmessage = function (event) {
				var data = event.data || {};
				if (data.type === 'hello') {
					publishContext();
				}
				if (data.type === 'select' && data.rotatorId) {
					var select = document.getElementById('rotator-select');
					if (select && select.querySelector('option[value="' + data.rotatorId + '"]')) {
						select.value = data.rotatorId;
						try { localStorage.setItem(STORAGE_KEY, data.rotatorId); } catch (e) {}
						startPolling();
					}
				}
			};
		}

		window.addEventListener('message', function (event) {
			if (event.origin !== window.location.origin) return;
			var data = event.data || {};
			if (data.type === 'hello') publishContext();
		});

		startPolling();
		publishContext();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bind);
	} else {
		bind();
	}

	window.CloudlogRotator = {
		beam: beamToTarget,
		openCompass: openCompass,
		publishContext: publishContext
	};
}());
