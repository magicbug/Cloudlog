<?php if (!defined('BASEPATH')) exit('No direct script access allowed'); ?>
<?php
$month_names = array(
	1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
	7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
);
$top_band_name = !empty($top_bands) ? array_key_first($top_bands) : '—';
$top_mode_name = !empty($top_modes) ? array_key_first($top_modes) : '—';
$max_month_qso = !empty($month_counts) ? max(1, max($month_counts)) : 1;
$base_action = $is_public ? site_url('yearinreview/public_view/' . rawurlencode($public_slug)) : site_url('yearinreview');
$public_share_url = !empty($public_slug)
	? site_url('yearinreview/public_view/' . rawurlencode($public_slug) . '?year=' . (int) $selected_year . ($selected_month > 0 ? '&month=' . (int) $selected_month : ''))
	: '';
?>

<style>
	.yir-hero {
		background: linear-gradient(135deg, #0d6efd 0%, #4f46e5 52%, #0f172a 100%);
		color: #ffffff;
		border-radius: 1rem;
		padding: 1.75rem 2rem;
		position: relative;
		overflow: hidden;
	}
	.yir-hero::after {
		content: "";
		position: absolute;
		right: -60px;
		top: -60px;
		width: 240px;
		height: 240px;
		border-radius: 50%;
		background: rgba(255, 255, 255, 0.08);
		pointer-events: none;
	}
	.yir-kpi-val {
		font-size: 1.85rem;
		font-weight: 800;
		font-variant-numeric: tabular-nums;
		line-height: 1.1;
	}
	.yir-spark {
		display: grid;
		grid-template-columns: repeat(12, 1fr);
		gap: 0.4rem;
		align-items: end;
		height: 110px;
	}
	.yir-spark-col {
		display: flex;
		flex-direction: column;
		align-items: center;
		gap: 0.25rem;
		height: 100%;
		justify-content: flex-end;
	}
	.yir-spark-bar {
		width: 100%;
		min-height: 4px;
		border-radius: 0.35rem 0.35rem 0.15rem 0.15rem;
		background: linear-gradient(180deg, #0d6efd, #6366f1);
		transition: opacity 150ms ease;
	}
	.yir-spark-bar:hover {
		opacity: 0.85;
	}
	#yirMap {
		width: 100%;
		height: 100%;
		min-height: 400px;
		border-radius: 0.75rem;
	}
</style>

<div class="container py-4">
	<!-- Filter & Action Bar -->
	<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
		<form method="get" action="<?php echo $base_action; ?>" class="d-flex flex-wrap align-items-center gap-2">
			<select name="year" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
				<?php foreach ($available_years as $yr) { ?>
					<option value="<?php echo (int) $yr; ?>" <?php echo ((int) $yr === (int) $selected_year) ? 'selected' : ''; ?>><?php echo (int) $yr; ?></option>
				<?php } ?>
			</select>
			<select name="month" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
				<option value="0" <?php echo $selected_month === 0 ? 'selected' : ''; ?>>Full Year</option>
				<?php foreach ($month_names as $m_num => $m_lbl) { ?>
					<option value="<?php echo $m_num; ?>" <?php echo $selected_month === $m_num ? 'selected' : ''; ?>><?php echo $m_lbl; ?></option>
				<?php } ?>
			</select>
		</form>

		<div class="d-flex flex-wrap align-items-center gap-2">
			<button type="button" id="yirExportPngBtn" class="btn btn-sm btn-primary">
				<i class="fas fa-download me-1"></i>Export Share Card (PNG)
			</button>
			<?php if ($public_share_url !== '') { ?>
				<button type="button" id="yirCopyLinkBtn" class="btn btn-sm btn-outline-secondary" data-share-url="<?php echo htmlspecialchars($public_share_url, ENT_QUOTES, 'UTF-8'); ?>">
					<i class="fas fa-link me-1"></i>Copy Public Link
				</button>
			<?php } ?>
		</div>
	</div>

	<!-- Hero Wrapped Banner -->
	<div class="yir-hero shadow-sm mb-4">
		<div class="row align-items-center g-3">
			<div class="col-md-8">
				<div class="small text-uppercase fw-semibold opacity-75 mb-1">
					<i class="fas fa-sparkles me-1"></i>Shack Wrapped &middot; <?php echo htmlspecialchars($period_label, ENT_QUOTES, 'UTF-8'); ?>
				</div>
				<h1 class="display-6 fw-bold font-monospace mb-1"><?php echo str_replace('0', '&Oslash;', htmlspecialchars($callsign, ENT_QUOTES, 'UTF-8')); ?></h1>
				<p class="mb-0 opacity-75 small">
					<?php echo htmlspecialchars($logbook_name, ENT_QUOTES, 'UTF-8'); ?>
					<?php if ($station_grid !== '') { ?> &middot; QTH <?php echo htmlspecialchars($station_grid, ENT_QUOTES, 'UTF-8'); ?><?php } ?>
					&middot; <?php echo number_format($unique_callsigns); ?> unique stations worked across <?php echo number_format($active_days); ?> active day<?php echo $active_days === 1 ? '' : 's'; ?>
				</p>
			</div>
			<div class="col-md-4 text-md-end">
				<div class="display-5 fw-bold font-monospace mb-0"><?php echo number_format($total_qsos); ?></div>
				<div class="small text-uppercase opacity-75">Total QSOs Logged</div>
			</div>
		</div>
	</div>

	<?php if ($total_qsos === 0) { ?>
		<div class="card">
			<div class="card-body text-center py-5 text-muted">
				<i class="fas fa-broadcast-tower fa-2x mb-2 opacity-50"></i>
				<div class="fw-semibold">No QSOs logged in <?php echo htmlspecialchars($period_label, ENT_QUOTES, 'UTF-8'); ?></div>
				<div class="small">Select another year or month above to view your Shack Wrapped recap.</div>
			</div>
		</div>
	<?php } else { ?>
		<!-- Core KPI Strip -->
		<div class="row g-3 mb-4">
			<div class="col-6 col-lg-3">
				<div class="card h-100">
					<div class="card-body">
						<div class="small text-muted text-uppercase fw-semibold">DXCC Entities</div>
						<div class="yir-kpi-val mt-1"><?php echo number_format($dxcc_worked); ?></div>
						<div class="small text-success mt-1">+<?php echo number_format($new_dxcc_count); ?> brand new</div>
					</div>
				</div>
			</div>
			<div class="col-6 col-lg-3">
				<div class="card h-100">
					<div class="card-body">
						<div class="small text-muted text-uppercase fw-semibold">Grids Worked</div>
						<div class="yir-kpi-val mt-1"><?php echo number_format($grids_worked); ?></div>
						<div class="small text-muted mt-1">4-char Maidenhead</div>
					</div>
				</div>
			</div>
			<div class="col-6 col-lg-3">
				<div class="card h-100">
					<div class="card-body">
						<div class="small text-muted text-uppercase fw-semibold">Longest Streak</div>
						<div class="yir-kpi-val mt-1"><?php echo (int) $longest_streak; ?> <span class="fs-6 fw-normal text-muted">day<?php echo $longest_streak === 1 ? '' : 's'; ?></span></div>
						<div class="small text-muted mt-1">
							<?php if ($busiest_day) { ?>Peak: <?php echo (int) $busiest_day['count']; ?> QSOs on <?php echo htmlspecialchars($busiest_day['date'], ENT_QUOTES, 'UTF-8'); ?><?php } ?>
						</div>
					</div>
				</div>
			</div>
			<div class="col-6 col-lg-3">
				<div class="card h-100">
					<div class="card-body">
						<div class="small text-muted text-uppercase fw-semibold">Furthest DX</div>
						<?php if ($furthest) { ?>
							<div class="yir-kpi-val mt-1 text-primary"><?php echo number_format($furthest['distance'], 0); ?> <span class="fs-6 fw-normal"><?php echo htmlspecialchars($furthest['unit'], ENT_QUOTES, 'UTF-8'); ?></span></div>
							<div class="small text-muted mt-1 font-monospace">
								<?php echo str_replace('0', '&Oslash;', htmlspecialchars($furthest['call'], ENT_QUOTES, 'UTF-8')); ?> &middot; <?php echo htmlspecialchars($furthest['band'] . ' ' . $furthest['mode'], ENT_QUOTES, 'UTF-8'); ?>
							</div>
						<?php } else { ?>
							<div class="yir-kpi-val mt-1 text-muted">—</div>
							<div class="small text-muted mt-1">No grid distances</div>
						<?php } ?>
					</div>
				</div>
			</div>
		</div>

		<!-- Animated QSO Map + Monthly Activity -->
		<div class="row g-3 mb-4">
			<div class="col-lg-8">
				<div class="card h-100 d-flex flex-column">
					<div class="card-header d-flex align-items-center justify-content-between">
						<span class="fw-semibold small text-uppercase"><i class="fas fa-globe-europe text-primary me-2"></i>Animated QSO Map</span>
						<button type="button" id="yirReplayMapBtn" class="btn btn-sm btn-outline-primary py-0 px-2">
							<i class="fas fa-play me-1"></i>Replay Path
						</button>
					</div>
					<div class="card-body p-2 d-flex flex-column flex-grow-1">
						<div id="yirMap" class="flex-grow-1"></div>
					</div>
				</div>
			</div>

			<div class="col-lg-4 d-flex flex-column gap-3">
				<!-- Top Bands -->
				<div class="card">
					<div class="card-header fw-semibold small text-uppercase"><i class="fas fa-wave-square text-primary me-2"></i>Top Bands</div>
					<div class="card-body py-3">
						<?php
						$max_band = !empty($top_bands) ? max($top_bands) : 1;
						foreach ($top_bands as $b_name => $b_cnt) {
							$w = round(($b_cnt / $max_band) * 100);
						?>
							<div class="mb-2">
								<div class="d-flex justify-content-between small">
									<span class="fw-semibold font-monospace"><?php echo htmlspecialchars($b_name, ENT_QUOTES, 'UTF-8'); ?></span>
									<span class="text-muted font-monospace"><?php echo number_format($b_cnt); ?></span>
								</div>
								<div class="progress" style="height: 6px;">
									<div class="progress-bar bg-primary" style="width: <?php echo $w; ?>%;"></div>
								</div>
							</div>
						<?php } ?>
					</div>
				</div>

				<!-- Top Modes -->
				<div class="card">
					<div class="card-header fw-semibold small text-uppercase"><i class="fas fa-broadcast-tower text-primary me-2"></i>Top Modes</div>
					<div class="card-body py-3">
						<?php
						$max_mode = !empty($top_modes) ? max($top_modes) : 1;
						foreach ($top_modes as $m_name => $m_cnt) {
							$w = round(($m_cnt / $max_mode) * 100);
						?>
							<div class="mb-2">
								<div class="d-flex justify-content-between small">
									<span class="fw-semibold font-monospace"><?php echo htmlspecialchars($m_name, ENT_QUOTES, 'UTF-8'); ?></span>
									<span class="text-muted font-monospace"><?php echo number_format($m_cnt); ?></span>
								</div>
								<div class="progress" style="height: 6px;">
									<div class="progress-bar bg-success" style="width: <?php echo $w; ?>%;"></div>
								</div>
							</div>
						<?php } ?>
					</div>
				</div>
			</div>
		</div>

		<!-- Monthly Cadence Sparkline -->
		<?php if ($selected_month === 0) { ?>
			<div class="card mb-4">
				<div class="card-header fw-semibold small text-uppercase"><i class="fas fa-calendar-alt text-primary me-2"></i>Monthly Activity — <?php echo (int) $selected_year; ?></div>
				<div class="card-body">
					<div class="yir-spark">
						<?php foreach ($month_names as $m_num => $m_lbl) {
							$cnt = (int) ($month_counts[$m_num] ?? 0);
							$h = $cnt > 0 ? max(8, round(($cnt / $max_month_qso) * 100)) : 4;
						?>
							<div class="yir-spark-col" title="<?php echo $m_lbl . ': ' . number_format($cnt) . ' QSOs'; ?>">
								<span class="small text-muted font-monospace" style="font-size: 0.68rem;"><?php echo $cnt > 0 ? number_format($cnt) : ''; ?></span>
								<div class="yir-spark-bar" style="height: <?php echo $h; ?>%; opacity: <?php echo $cnt > 0 ? '1' : '0.2'; ?>;"></div>
								<span class="small text-muted" style="font-size: 0.72rem;"><?php echo $m_lbl; ?></span>
							</div>
						<?php } ?>
					</div>
				</div>
			</div>
		<?php } ?>
	<?php } ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
	var yirData = <?php echo json_encode(array(
		'callsign' => $callsign,
		'period' => $period_label,
		'logbook' => $logbook_name,
		'totalQsos' => $total_qsos,
		'uniqueCalls' => $unique_callsigns,
		'dxcc' => $dxcc_worked,
		'newDxcc' => $new_dxcc_count,
		'grids' => $grids_worked,
		'streak' => $longest_streak,
		'topBand' => $top_band_name,
		'topMode' => $top_mode_name,
		'furthest' => $furthest,
		'homeLat' => $home_lat,
		'homeLng' => $home_lng,
		'points' => $map_points,
	)); ?>;

	// 1. Copy Public Share Link
	var copyBtn = document.getElementById('yirCopyLinkBtn');
	if (copyBtn) {
		copyBtn.addEventListener('click', function() {
			var url = this.getAttribute('data-share-url');
			if (navigator.clipboard && url) {
				navigator.clipboard.writeText(url).then(function() {
					if (typeof window.cloudlogToast === 'function') {
						window.cloudlogToast('Public Shack Wrapped link copied!', 'success');
					}
				});
			}
		});
	}

	// 2. Animated Leaflet QSO Map
	var mapEl = document.getElementById('yirMap');
	var animTimer = null;
	if (mapEl && typeof L !== 'undefined') {
		var map = L.map('yirMap').setView([yirData.homeLat || 25, yirData.homeLng || 0], 2);
		L.tileLayer(<?php echo json_encode($this->optionslib->get_option('option_map_tile_server')); ?>, {
			maxZoom: 12,
			attribution: <?php echo json_encode($this->optionslib->get_option('option_map_tile_server_copyright')); ?>,
		}).addTo(map);

		var layerGroup = L.layerGroup().addTo(map);

		function playMapAnimation() {
			if (animTimer) {
				clearInterval(animTimer);
				animTimer = null;
			}
			layerGroup.clearLayers();

			var bounds = L.latLngBounds([]);
			if (yirData.homeLat !== null && yirData.homeLng !== null) {
				L.circleMarker([yirData.homeLat, yirData.homeLng], {
					radius: 6, color: '#ffffff', fillColor: '#0d6efd', fillOpacity: 1, weight: 2
				}).addTo(layerGroup).bindPopup(yirData.callsign + ' (Home QTH)');
				bounds.extend([yirData.homeLat, yirData.homeLng]);
			}

			var pts = yirData.points || [];
			if (pts.length === 0) {
				return;
			}
			for (var k = 0; k < pts.length; k++) {
				bounds.extend([pts[k].lat, pts[k].lng]);
			}
			if (bounds.isValid()) {
				map.fitBounds(bounds.pad(0.15), { maxZoom: 6 });
			}

			var i = 0;
			var intervalMs = Math.max(25, Math.min(140, Math.floor(3200 / Math.max(1, pts.length))));
			animTimer = setInterval(function() {
				if (i >= pts.length) {
					clearInterval(animTimer);
					animTimer = null;
					return;
				}
				var p = pts[i++];
				L.circleMarker([p.lat, p.lng], {
					radius: 4.5, color: '#dc3545', fillColor: '#dc3545', fillOpacity: 0.85, weight: 1
				}).addTo(layerGroup).bindPopup('<strong>' + p.call + '</strong><br>' + p.band + ' ' + p.mode + ' · ' + p.grid);

				if (yirData.homeLat !== null && yirData.homeLng !== null) {
					var pathOpts = { weight: 1.3, opacity: 0.35, color: '#0d6efd', steps: 20 };
					if (typeof L.geodesic === 'function') {
						L.geodesic([[yirData.homeLat, yirData.homeLng], [p.lat, p.lng]], pathOpts).addTo(layerGroup);
					} else {
						L.polyline([[yirData.homeLat, yirData.homeLng], [p.lat, p.lng]], pathOpts).addTo(layerGroup);
					}
				}
			}, intervalMs);
		}

		playMapAnimation();
		var replayBtn = document.getElementById('yirReplayMapBtn');
		if (replayBtn) {
			replayBtn.addEventListener('click', playMapAnimation);
		}
	}

	// 3. Export 1200x630 Shareable PNG Card via HTML5 Canvas
	var exportBtn = document.getElementById('yirExportPngBtn');
	if (exportBtn) {
		exportBtn.addEventListener('click', function() {
			var canvas = document.createElement('canvas');
			canvas.width = 1200;
			canvas.height = 630;
			var ctx = canvas.getContext('2d');

			// Gradient background
			var grad = ctx.createLinearGradient(0, 0, 1200, 630);
			grad.addColorStop(0, '#0f172a');
			grad.addColorStop(0.55, '#1e3a8a');
			grad.addColorStop(1, '#312e81');
			ctx.fillStyle = grad;
			ctx.fillRect(0, 0, 1200, 630);

			// Subtle decorative rings
			ctx.strokeStyle = 'rgba(255,255,255,0.07)';
			ctx.lineWidth = 2;
			ctx.beginPath(); ctx.arc(1040, 110, 160, 0, Math.PI * 2); ctx.stroke();
			ctx.beginPath(); ctx.arc(1040, 110, 240, 0, Math.PI * 2); ctx.stroke();

			// Header
			ctx.fillStyle = 'rgba(255,255,255,0.72)';
			ctx.font = '600 22px system-ui, -apple-system, sans-serif';
			ctx.fillText('CLOUDLOG SHACK WRAPPED · ' + String(yirData.period).toUpperCase(), 64, 78);

			ctx.fillStyle = '#ffffff';
			ctx.font = '800 68px ui-monospace, SFMono-Regular, Menlo, monospace';
			ctx.fillText(String(yirData.callsign).replace(/0/g, 'Ø'), 64, 152);

			// 6 Stat Cards
			var tiles = [
				{ label: 'TOTAL QSOS', value: Number(yirData.totalQsos).toLocaleString() },
				{ label: 'DXCC ENTITIES', value: Number(yirData.dxcc).toLocaleString() + ' (+' + yirData.newDxcc + ' new)' },
				{ label: 'GRIDS WORKED', value: Number(yirData.grids).toLocaleString() },
				{ label: 'TOP BAND / MODE', value: yirData.topBand + ' · ' + yirData.topMode },
				{ label: 'LONGEST STREAK', value: yirData.streak + ' day' + (yirData.streak === 1 ? '' : 's') },
				{ label: 'FURTHEST DX', value: yirData.furthest ? (Math.round(yirData.furthest.distance).toLocaleString() + ' ' + yirData.furthest.unit + ' (' + yirData.furthest.call + ')') : '—' }
			];

			for (var t = 0; t < tiles.length; t++) {
				var col = t % 3;
				var row = Math.floor(t / 3);
				var x = 64 + col * 364;
				var y = 210 + row * 165;
				ctx.fillStyle = 'rgba(255,255,255,0.1)';
				ctx.strokeStyle = 'rgba(255,255,255,0.18)';
				ctx.lineWidth = 1.5;
				ctx.beginPath();
				ctx.roundRect(x, y, 340, 140, 16);
				ctx.fill();
				ctx.stroke();

				ctx.fillStyle = 'rgba(255,255,255,0.68)';
				ctx.font = '700 16px system-ui, -apple-system, sans-serif';
				ctx.fillText(tiles[t].label, x + 24, y + 42);

				ctx.fillStyle = '#ffffff';
				ctx.font = '700 30px system-ui, -apple-system, sans-serif';
				ctx.fillText(tiles[t].value, x + 24, y + 96);
			}

			// Footer
			ctx.fillStyle = 'rgba(255,255,255,0.6)';
			ctx.font = '500 18px system-ui, -apple-system, sans-serif';
			ctx.fillText(yirData.logbook + ' · Generated by Cloudlog', 64, 582);

			var link = document.createElement('a');
			link.download = 'shack-wrapped-' + String(yirData.callsign).replace(/[^A-Z0-9]/gi, '_') + '-' + String(yirData.period).replace(/\s+/g, '_') + '.png';
			link.href = canvas.toDataURL('image/png');
			link.click();

			if (typeof window.cloudlogToast === 'function') {
				window.cloudlogToast('Downloaded Shack Wrapped PNG card!', 'success');
			}
		});
	}
});
</script>
