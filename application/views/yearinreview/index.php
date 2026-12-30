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
	.yir-header-card {
		border-left: 4px solid var(--bs-primary, #0d6efd);
	}
	.yir-callsign {
		font-size: 2rem;
		font-weight: 800;
		letter-spacing: 0.02em;
		line-height: 1.15;
	}
	.yir-total-val {
		font-size: 2.35rem;
		font-weight: 800;
		font-variant-numeric: tabular-nums;
		line-height: 1.05;
	}
	.yir-kpi-label {
		font-size: 0.84rem;
		font-weight: 600;
		letter-spacing: 0.02em;
		text-transform: uppercase;
		color: var(--bs-secondary-color, #6c757d);
	}
	.yir-kpi-val {
		font-size: 1.9rem;
		font-weight: 700;
		font-variant-numeric: tabular-nums;
		line-height: 1.15;
	}
	.yir-bar-row {
		font-size: 0.95rem;
		font-variant-numeric: tabular-nums;
	}
	.yir-chip {
		font-size: 0.85rem;
		font-weight: 600;
		padding: 0.3em 0.6em;
	}
	.yir-pie-wrap {
		position: relative;
		height: 250px;
		width: 100%;
	}
	.yir-sat-pie-wrap {
		position: relative;
		height: 220px;
		width: 100%;
		max-width: 440px;
	}
	.yir-monthly-wrap {
		position: relative;
		height: 230px;
		width: 100%;
	}
	#yirMap {
		width: 100%;
		height: 100%;
		min-height: 400px;
		border-radius: 0.5rem;
	}
	@media (max-width: 767.98px) {
		.yir-pie-wrap {
			height: 300px;
		}
		.yir-sat-pie-wrap {
			height: 260px;
			max-width: 100%;
		}
		.yir-monthly-wrap {
			height: 210px;
		}
		#yirMap {
			min-height: 300px;
			height: 300px;
		}
	}
	@media (max-width: 575.98px) {
		.yir-callsign {
			font-size: 1.65rem;
		}
		.yir-total-val {
			font-size: 1.95rem;
		}
		.yir-kpi-val {
			font-size: 1.5rem;
		}
		.yir-kpi-label {
			font-size: 0.76rem;
		}
		#yirMap {
			min-height: 260px;
			height: 260px;
		}
	}
</style>

<div class="container py-4" id="yirPageWrap">
	<!-- Filter & Action Bar -->
	<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
		<form method="get" action="<?php echo $base_action; ?>" hx-get="<?php echo $base_action; ?>" hx-target="#yirPageWrap" hx-swap="outerHTML" hx-push-url="true" hx-trigger="change" hx-indicator="#yirLoading" class="d-flex flex-wrap align-items-center gap-2">
			<select name="year" class="form-select form-select-sm" style="width: auto;">
				<?php foreach ($available_years as $yr) { ?>
					<option value="<?php echo (int) $yr; ?>" <?php echo ((int) $yr === (int) $selected_year) ? 'selected' : ''; ?>><?php echo (int) $yr; ?></option>
				<?php } ?>
			</select>
			<select name="month" class="form-select form-select-sm" style="width: auto;">
				<option value="0" <?php echo $selected_month === 0 ? 'selected' : ''; ?>>Full Year</option>
				<?php foreach ($month_names as $m_num => $m_lbl) { ?>
					<option value="<?php echo $m_num; ?>" <?php echo $selected_month === $m_num ? 'selected' : ''; ?>><?php echo $m_lbl; ?></option>
				<?php } ?>
			</select>
			<span id="yirLoading" class="htmx-indicator small text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Loading&hellip;</span>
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

	<!-- Clean Cloudlog-Native Summary Header Card -->
	<div class="card yir-header-card mb-4">
		<div class="card-body py-3 px-4">
			<div class="row align-items-center g-3">
				<div class="col-md-8">
					<div class="yir-kpi-label mb-1">
						Year in Review &middot; <?php echo htmlspecialchars($period_label, ENT_QUOTES, 'UTF-8'); ?>
					</div>
					<h1 class="yir-callsign mb-1"><?php echo str_replace('0', '&Oslash;', htmlspecialchars($callsign, ENT_QUOTES, 'UTF-8')); ?></h1>
					<p class="mb-0 text-muted">
						<?php echo htmlspecialchars($logbook_name, ENT_QUOTES, 'UTF-8'); ?>
						<?php if ($station_grid !== '') { ?> &middot; QTH <strong><?php echo htmlspecialchars($station_grid, ENT_QUOTES, 'UTF-8'); ?></strong><?php } ?>
						&middot; <?php echo number_format($unique_callsigns); ?> unique stations across <?php echo number_format($active_days); ?> active day<?php echo $active_days === 1 ? '' : 's'; ?>
					</p>
				</div>
				<div class="col-md-4 text-md-end">
					<div class="yir-total-val text-primary mb-1"><?php echo number_format($total_qsos); ?></div>
					<div class="yir-kpi-label">Total QSOs Logged</div>
				</div>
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
						<div class="yir-kpi-label">DXCC Entities</div>
						<div class="yir-kpi-val mt-1"><?php echo number_format($dxcc_worked); ?></div>
						<div class="small text-success mt-1">+<?php echo number_format($new_dxcc_count); ?> brand new</div>
					</div>
				</div>
			</div>
			<div class="col-6 col-lg-3">
				<div class="card h-100">
					<div class="card-body">
						<div class="yir-kpi-label">Grids Worked</div>
						<div class="yir-kpi-val mt-1"><?php echo number_format($grids_worked); ?></div>
						<div class="small text-muted mt-1">4-char Maidenhead</div>
					</div>
				</div>
			</div>
			<div class="col-6 col-lg-3">
				<div class="card h-100">
					<div class="card-body">
						<div class="yir-kpi-label">Longest Streak</div>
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
						<div class="yir-kpi-label">Furthest DX</div>
						<?php if ($furthest) { ?>
							<div class="yir-kpi-val mt-1 text-primary"><?php echo number_format($furthest['distance'], 0); ?> <span class="fs-6 fw-normal"><?php echo htmlspecialchars($furthest['unit'], ENT_QUOTES, 'UTF-8'); ?></span></div>
							<div class="small text-muted mt-1">
								<strong><?php echo str_replace('0', '&Oslash;', htmlspecialchars($furthest['call'], ENT_QUOTES, 'UTF-8')); ?></strong> &middot; <?php echo htmlspecialchars($furthest['band'] . ' ' . $furthest['mode'], ENT_QUOTES, 'UTF-8'); ?>
							</div>
						<?php } else { ?>
							<div class="yir-kpi-val mt-1 text-muted">—</div>
							<div class="small text-muted mt-1">No grid distances</div>
						<?php } ?>
					</div>
				</div>
			</div>
		</div>

		<?php if (!empty($new_dxcc_names)) { ?>
			<div class="card mb-4">
				<div class="card-body py-3">
					<div class="yir-kpi-label mb-2"><i class="fas fa-flag text-success me-1"></i>New Countries Worked in <?php echo htmlspecialchars($period_label, ENT_QUOTES, 'UTF-8'); ?> (<?php echo count($new_dxcc_names); ?>)</div>
					<div class="d-flex flex-wrap gap-1">
						<?php foreach ($new_dxcc_names as $c_name) { ?>
							<span class="badge text-bg-light border text-body yir-chip"><?php echo htmlspecialchars($c_name, ENT_QUOTES, 'UTF-8'); ?></span>
						<?php } ?>
					</div>
				</div>
			</div>
		<?php } ?>

		<!-- Animated QSO Map + Monthly Activity -->
		<div class="row g-3 mb-4">
			<div class="col-lg-8">
				<div class="card h-100 d-flex flex-column">
					<div class="card-header d-flex align-items-center justify-content-between">
						<span class="fw-semibold"><i class="fas fa-globe-europe text-primary me-2"></i>Animated QSO Map</span>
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
				<!-- Bands Worked -->
				<div class="card">
					<div class="card-header fw-semibold"><i class="fas fa-wave-square text-primary me-2"></i>Bands Worked (<?php echo count($top_bands); ?>)</div>
					<div class="card-body py-3">
						<?php
						$max_band = !empty($top_bands) ? max($top_bands) : 1;
						$band_col_class = count($top_bands) > 8 ? 'col-12 col-sm-6' : 'col-12';
						?>
						<div class="row g-2">
						<?php
						foreach ($top_bands as $b_name => $b_cnt) {
							$w = round(($b_cnt / $max_band) * 100);
						?>
							<div class="<?php echo $band_col_class; ?>">
								<div class="yir-bar-row">
									<div class="d-flex justify-content-between">
										<span class="fw-semibold"><?php echo htmlspecialchars($b_name, ENT_QUOTES, 'UTF-8'); ?></span>
										<span class="text-muted"><?php echo number_format($b_cnt); ?></span>
									</div>
									<div class="progress mt-1" style="height: 6px;">
										<div class="progress-bar bg-primary" style="width: <?php echo $w; ?>%;"></div>
									</div>
								</div>
							</div>
						<?php } ?>
						</div>
					</div>
				</div>

				<!-- Top Modes (Pie / Doughnut Chart) -->
				<div class="card">
					<div class="card-header fw-semibold"><i class="fas fa-broadcast-tower text-primary me-2"></i>Top Modes</div>
					<div class="card-body py-3">
						<div class="yir-pie-wrap">
							<canvas id="yirModesChart" aria-label="Top Modes Pie Chart"></canvas>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- Monthly Activity Bar Chart (Responsive Chart.js) -->
		<?php if ($selected_month === 0) { ?>
			<div class="card mb-4">
				<div class="card-header fw-semibold"><i class="fas fa-calendar-alt text-primary me-2"></i>Monthly Activity — <?php echo (int) $selected_year; ?></div>
				<div class="card-body">
					<div class="yir-monthly-wrap">
						<canvas id="yirMonthlyChart" aria-label="Monthly Activity Bar Chart"></canvas>
					</div>
				</div>
			</div>
		<?php } ?>

		<!-- Satellite & EME Highlights (shown when relevant QSOs exist in this period) -->
		<?php
		$has_sat_section = !empty($sat_stats) && (int) $sat_stats['total_qsos'] > 0;
		$has_eme_section = !empty($eme_stats) && (int) $eme_stats['total_qsos'] > 0;
		?>
		<?php if ($has_sat_section || $has_eme_section) { ?>
			<div class="row g-3 mb-4">
				<?php if ($has_sat_section) { ?>
					<div class="<?php echo $has_eme_section ? 'col-lg-6' : 'col-12'; ?>">
						<div class="card h-100">
							<div class="card-header d-flex align-items-center justify-content-between">
								<span class="fw-semibold"><i class="fas fa-satellite text-primary me-2"></i>Satellite Highlights</span>
								<span class="badge text-bg-primary"><?php echo number_format($sat_stats['total_qsos']); ?> QSOs</span>
							</div>
							<div class="card-body">
								<div class="row g-2 mb-3 text-center">
									<div class="col-4">
										<div class="p-2 rounded border bg-body-tertiary h-100">
											<div class="yir-kpi-label">Sat Grids</div>
											<div class="fs-4 fw-bold mt-1"><?php echo number_format($sat_stats['grids_worked']); ?></div>
											<div class="small text-success">+<?php echo number_format($sat_stats['new_grids']); ?> new</div>
										</div>
									</div>
									<div class="col-4">
										<div class="p-2 rounded border bg-body-tertiary h-100">
											<div class="yir-kpi-label">Countries</div>
											<div class="fs-4 fw-bold mt-1"><?php echo number_format($sat_stats['dxcc_worked']); ?></div>
											<div class="small text-success">+<?php echo number_format($sat_stats['new_dxcc']); ?> new</div>
										</div>
									</div>
									<div class="col-4">
										<div class="p-2 rounded border bg-body-tertiary h-100">
											<div class="yir-kpi-label">Satellites</div>
											<div class="fs-4 fw-bold mt-1"><?php echo number_format($sat_stats['unique_sats'] ?? count($sat_stats['top_sats'])); ?></div>
											<div class="small text-muted">
												<?php echo $sat_stats['vucc_multi_qsos'] > 0 ? (number_format($sat_stats['vucc_multi_qsos']) . ' gridline') : (number_format($sat_stats['unique_calls']) . ' calls'); ?>
											</div>
										</div>
									</div>
								</div>

								<?php if (!empty($sat_stats['furthest'])) { ?>
									<div class="small text-muted mb-3">
										<i class="fas fa-trophy text-warning me-1"></i>Furthest Sat DX:
										<strong><?php echo str_replace('0', '&Oslash;', htmlspecialchars($sat_stats['furthest']['call'], ENT_QUOTES, 'UTF-8')); ?></strong>
										via <strong><?php echo htmlspecialchars($sat_stats['furthest']['sat'], ENT_QUOTES, 'UTF-8'); ?></strong>
										(<?php echo number_format($sat_stats['furthest']['distance'], 0) . ' ' . htmlspecialchars($sat_stats['furthest']['unit'], ENT_QUOTES, 'UTF-8'); ?><?php echo $sat_stats['furthest']['grid'] !== '' ? ' · ' . htmlspecialchars($sat_stats['furthest']['grid'], ENT_QUOTES, 'UTF-8') : ''; ?>)
									</div>
								<?php } ?>

								<?php if (!empty($sat_stats['new_dxcc_names'])) { ?>
									<div class="mb-3">
										<div class="yir-kpi-label mb-1"><i class="fas fa-flag text-success me-1"></i>New Satellite Countries (<?php echo count($sat_stats['new_dxcc_names']); ?>)</div>
										<div class="d-flex flex-wrap gap-1">
											<?php foreach ($sat_stats['new_dxcc_names'] as $sc_name) { ?>
												<span class="badge text-bg-success bg-opacity-10 text-success border border-success-subtle yir-chip"><?php echo htmlspecialchars($sc_name, ENT_QUOTES, 'UTF-8'); ?></span>
											<?php } ?>
										</div>
									</div>
								<?php } ?>

								<?php if (!empty($sat_stats['top_sats'])) { ?>
									<div class="yir-kpi-label mb-2">Satellite Usage Breakdown (<?php echo count($sat_stats['top_sats']); ?>)</div>
									<?php
									$max_sat = max($sat_stats['top_sats']);
									$sat_col_class = count($sat_stats['top_sats']) > 8 ? 'col-12 col-md-6' : 'col-12';
									?>
									<div class="row g-2">
									<?php
									foreach ($sat_stats['top_sats'] as $s_name => $s_cnt) {
										$sw = round(($s_cnt / $max_sat) * 100);
									?>
										<div class="<?php echo $sat_col_class; ?>">
											<div class="yir-bar-row">
												<div class="d-flex justify-content-between">
													<span class="fw-semibold"><?php echo htmlspecialchars($s_name, ENT_QUOTES, 'UTF-8'); ?></span>
													<span class="text-muted"><?php echo number_format($s_cnt); ?></span>
												</div>
												<div class="progress mt-1" style="height: 6px;">
													<div class="progress-bar bg-primary" style="width: <?php echo $sw; ?>%;"></div>
												</div>
											</div>
										</div>
									<?php } ?>
									</div>
								<?php } ?>

								<?php if (!empty($sat_stats['qso_modes'])) { ?>
									<div class="mt-3">
										<div class="yir-kpi-label mb-2">Modes on Satellite</div>
										<?php if (count($sat_stats['qso_modes']) >= 2) { ?>
											<div class="yir-sat-pie-wrap">
												<canvas id="yirSatModesChart" aria-label="Satellite Modes Pie Chart"></canvas>
											</div>
										<?php } else { ?>
											<div class="d-flex flex-wrap gap-1">
												<?php foreach ($sat_stats['qso_modes'] as $sqm => $sqm_cnt) { ?>
													<span class="badge text-bg-light border text-body yir-chip"><?php echo htmlspecialchars($sqm, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo number_format($sqm_cnt); ?></span>
												<?php } ?>
											</div>
										<?php } ?>
									</div>
								<?php } ?>

								<?php if (!empty($sat_stats['sat_modes'])) { ?>
									<div class="mt-3 d-flex flex-wrap align-items-center gap-1">
										<span class="yir-kpi-label me-1">Transponder Bands:</span>
										<?php foreach ($sat_stats['sat_modes'] as $sm => $sm_cnt) { ?>
											<span class="badge text-bg-light border text-body yir-chip"><?php echo htmlspecialchars($sm, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo number_format($sm_cnt); ?></span>
										<?php } ?>
									</div>
								<?php } ?>

								<?php if (!empty($sat_stats['new_grids_list'])) { ?>
									<div class="mt-3">
										<div class="yir-kpi-label mb-1"><i class="fas fa-th text-success me-1"></i>New Satellite Gridsquares (<?php echo count($sat_stats['new_grids_list']); ?>)</div>
										<div class="d-flex flex-wrap gap-1">
											<?php foreach ($sat_stats['new_grids_list'] as $ng_chip) { ?>
												<span class="badge text-bg-success bg-opacity-10 text-success border border-success-subtle yir-chip"><?php echo htmlspecialchars($ng_chip, ENT_QUOTES, 'UTF-8'); ?></span>
											<?php } ?>
										</div>
									</div>
								<?php } ?>

								<?php if (!empty($sat_stats['grids_sample'])) { ?>
									<div class="mt-3">
										<div class="yir-kpi-label mb-1">Gridsquares Worked (incl. VUCC)</div>
										<div class="d-flex flex-wrap gap-1">
											<?php foreach ($sat_stats['grids_sample'] as $g_chip) { ?>
												<span class="badge text-bg-light border text-body yir-chip"><?php echo htmlspecialchars($g_chip, ENT_QUOTES, 'UTF-8'); ?></span>
											<?php } ?>
											<?php if ($sat_stats['grids_worked'] > count($sat_stats['grids_sample'])) { ?>
												<span class="badge text-bg-secondary yir-chip">+<?php echo number_format($sat_stats['grids_worked'] - count($sat_stats['grids_sample'])); ?> more</span>
											<?php } ?>
										</div>
									</div>
								<?php } ?>
							</div>
						</div>
					</div>
				<?php } ?>

				<?php if ($has_eme_section) { ?>
					<div class="<?php echo $has_sat_section ? 'col-lg-6' : 'col-12'; ?>">
						<div class="card h-100">
							<div class="card-header d-flex align-items-center justify-content-between">
								<span class="fw-semibold"><i class="fas fa-moon text-primary me-2"></i>EME (Moonbounce) Highlights</span>
								<span class="badge text-bg-primary"><?php echo number_format($eme_stats['total_qsos']); ?> QSOs</span>
							</div>
							<div class="card-body">
								<div class="row g-2 mb-3 text-center">
									<div class="col-4">
										<div class="p-2 rounded border bg-body-tertiary h-100">
											<div class="yir-kpi-label">Initials</div>
											<div class="fs-4 fw-bold mt-1"><?php echo number_format($eme_stats['unique_initials']); ?></div>
											<div class="small text-success">+<?php echo number_format($eme_stats['new_initials']); ?> new</div>
										</div>
									</div>
									<div class="col-4">
										<div class="p-2 rounded border bg-body-tertiary h-100">
											<div class="yir-kpi-label">Countries</div>
											<div class="fs-4 fw-bold mt-1"><?php echo number_format($eme_stats['dxcc_worked']); ?></div>
											<div class="small text-success">+<?php echo number_format($eme_stats['new_dxcc']); ?> new</div>
										</div>
									</div>
									<div class="col-4">
										<div class="p-2 rounded border bg-body-tertiary h-100">
											<div class="yir-kpi-label">EME Grids</div>
											<div class="fs-4 fw-bold mt-1"><?php echo number_format($eme_stats['grids_worked']); ?></div>
											<div class="small text-success">+<?php echo number_format($eme_stats['new_grids']); ?> new</div>
										</div>
									</div>
								</div>

								<?php if (!empty($eme_stats['furthest'])) { ?>
									<div class="small text-muted mb-3">
										<i class="fas fa-trophy text-warning me-1"></i>Furthest EME DX:
										<strong><?php echo str_replace('0', '&Oslash;', htmlspecialchars($eme_stats['furthest']['call'], ENT_QUOTES, 'UTF-8')); ?></strong>
										on <strong><?php echo htmlspecialchars($eme_stats['furthest']['band'] . ' ' . $eme_stats['furthest']['mode'], ENT_QUOTES, 'UTF-8'); ?></strong>
										(<?php echo number_format($eme_stats['furthest']['distance'], 0) . ' ' . htmlspecialchars($eme_stats['furthest']['unit'], ENT_QUOTES, 'UTF-8'); ?><?php echo $eme_stats['furthest']['grid'] !== '' ? ' · ' . htmlspecialchars($eme_stats['furthest']['grid'], ENT_QUOTES, 'UTF-8') : ''; ?>)
									</div>
								<?php } ?>

								<?php if (!empty($eme_stats['new_dxcc_names'])) { ?>
									<div class="mb-3">
										<div class="yir-kpi-label mb-1"><i class="fas fa-flag text-success me-1"></i>New EME Countries (<?php echo count($eme_stats['new_dxcc_names']); ?>)</div>
										<div class="d-flex flex-wrap gap-1">
											<?php foreach ($eme_stats['new_dxcc_names'] as $ec_name) { ?>
												<span class="badge text-bg-success bg-opacity-10 text-success border border-success-subtle yir-chip"><?php echo htmlspecialchars($ec_name, ENT_QUOTES, 'UTF-8'); ?></span>
											<?php } ?>
										</div>
									</div>
								<?php } ?>

								<?php if (!empty($eme_stats['top_bands'])) { ?>
									<div class="yir-kpi-label mb-2">EME Bands Breakdown</div>
									<?php
									$max_eme_band = max($eme_stats['top_bands']);
									foreach ($eme_stats['top_bands'] as $eb_name => $eb_cnt) {
										$ebw = round(($eb_cnt / $max_eme_band) * 100);
									?>
										<div class="mb-2 yir-bar-row">
											<div class="d-flex justify-content-between">
												<span class="fw-semibold"><?php echo htmlspecialchars($eb_name, ENT_QUOTES, 'UTF-8'); ?></span>
												<span class="text-muted"><?php echo number_format($eb_cnt); ?></span>
											</div>
											<div class="progress mt-1" style="height: 6px;">
												<div class="progress-bar bg-info" style="width: <?php echo $ebw; ?>%;"></div>
											</div>
										</div>
									<?php } ?>
								<?php } ?>

								<?php if (!empty($eme_stats['top_modes'])) { ?>
									<div class="mt-3">
										<div class="yir-kpi-label mb-1">EME Modes</div>
										<div class="d-flex flex-wrap gap-1">
											<?php foreach ($eme_stats['top_modes'] as $em => $em_cnt) { ?>
												<span class="badge text-bg-light border text-body yir-chip"><?php echo htmlspecialchars($em, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo number_format($em_cnt); ?></span>
											<?php } ?>
										</div>
									</div>
								<?php } ?>

								<?php if (!empty($eme_stats['new_grids_list'])) { ?>
									<div class="mt-3">
										<div class="yir-kpi-label mb-1"><i class="fas fa-th text-success me-1"></i>New EME Gridsquares (<?php echo count($eme_stats['new_grids_list']); ?>)</div>
										<div class="d-flex flex-wrap gap-1">
											<?php foreach ($eme_stats['new_grids_list'] as $eng_chip) { ?>
												<span class="badge text-bg-success bg-opacity-10 text-success border border-success-subtle yir-chip"><?php echo htmlspecialchars($eng_chip, ENT_QUOTES, 'UTF-8'); ?></span>
											<?php } ?>
										</div>
									</div>
								<?php } ?>

								<?php if (!empty($eme_stats['grids_sample'])) { ?>
									<div class="mt-3">
										<div class="yir-kpi-label mb-1">EME Gridsquares Worked (incl. VUCC)</div>
										<div class="d-flex flex-wrap gap-1">
											<?php foreach ($eme_stats['grids_sample'] as $eg_chip) { ?>
												<span class="badge text-bg-light border text-body yir-chip"><?php echo htmlspecialchars($eg_chip, ENT_QUOTES, 'UTF-8'); ?></span>
											<?php } ?>
											<?php if ($eme_stats['grids_worked'] > count($eme_stats['grids_sample'])) { ?>
												<span class="badge text-bg-secondary yir-chip">+<?php echo number_format($eme_stats['grids_worked'] - count($eme_stats['grids_sample'])); ?> more</span>
											<?php } ?>
										</div>
									</div>
								<?php } ?>
							</div>
						</div>
					</div>
				<?php } ?>
			</div>
		<?php } ?>
	<?php } ?>
</div>

<?php if (empty($is_htmx_partial)) { ?>
<script src="<?php echo base_url(); ?>assets/js/chart.js"></script>
<?php } ?>
<script>
(function() {
	function initYearInReview() {
	if (window._yirAnimTimer) {
		clearInterval(window._yirAnimTimer);
		window._yirAnimTimer = null;
	}
	if (window._yirMap) {
		try { window._yirMap.remove(); } catch (e) {}
		window._yirMap = null;
	}
	if (Array.isArray(window._yirCharts)) {
		window._yirCharts.forEach(function(c) { try { c.destroy(); } catch (e) {} });
	}
	window._yirCharts = [];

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
		'topModesMap' => $top_modes,
		'satModesMap' => !empty($sat_stats['qso_modes']) ? $sat_stats['qso_modes'] : array(),
		'monthlyLabels' => array_values($month_names),
		'monthlyValues' => array_values($month_counts),
		'furthest' => $furthest,
		'homeLat' => $home_lat,
		'homeLng' => $home_lng,
		'points' => $map_points,
	)); ?>;

	// 0. Modes Pie Charts + Monthly Bar Chart (Chart.js v3, responsive for desktop/tablet/mobile)
	function buildModePie(canvasId, modesMap) {
		var canvas = document.getElementById(canvasId);
		if (!canvas || typeof Chart === 'undefined' || !modesMap) {
			return;
		}
		var labels = Object.keys(modesMap);
		var values = labels.map(function(k) { return Number(modesMap[k]) || 0; });
		if (labels.length === 0) {
			return;
		}
		var total = values.reduce(function(a, b) { return a + b; }, 0) || 1;
		var palette = ['#0d6efd', '#198754', '#f59e0b', '#0dcaf0', '#6f42c1', '#dc3545', '#6c757d', '#20c997'];
		var textColor = getComputedStyle(document.body).color || '#212529';
		var borderColor = getComputedStyle(canvas.closest('.card') || document.body).backgroundColor || '#ffffff';
		var useBottomLegend = (window.innerWidth < 768) || (labels.length > 6);

		var chartInst = new Chart(canvas.getContext('2d'), {
			type: 'doughnut',
			data: {
				labels: labels.map(function(lbl, idx) {
					var pct = Math.round((values[idx] / total) * 100);
					return lbl + ' (' + values[idx].toLocaleString() + ' · ' + pct + '%)';
				}),
				datasets: [{
					data: values,
					backgroundColor: labels.map(function(_, idx) { return palette[idx % palette.length]; }),
					borderColor: borderColor,
					borderWidth: 2,
					hoverOffset: 6
				}]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				cutout: '48%',
				plugins: {
					legend: {
						position: useBottomLegend ? 'bottom' : 'right',
						labels: {
							color: textColor,
							usePointStyle: true,
							pointStyle: 'circle',
							padding: useBottomLegend ? 10 : 12,
							boxWidth: 10,
							font: { size: window.innerWidth < 576 ? 12 : 13, weight: '500' }
						}
					},
					tooltip: {
						callbacks: {
							label: function(ctx) {
								var val = Number(ctx.raw) || 0;
								var pct = ((val / total) * 100).toFixed(1);
								var rawName = labels[ctx.dataIndex] || '';
								return ' ' + rawName + ': ' + val.toLocaleString() + ' QSOs (' + pct + '%)';
							}
						}
					}
				}
			}
		});
		window._yirCharts.push(chartInst);
	}

	function buildMonthlyBar() {
		var canvas = document.getElementById('yirMonthlyChart');
		if (!canvas || typeof Chart === 'undefined' || !Array.isArray(yirData.monthlyValues)) {
			return;
		}
		var textColor = getComputedStyle(document.body).color || '#212529';
		var isDark = document.body && (getComputedStyle(document.body).backgroundColor || '').indexOf('255, 255, 255') === -1 && (typeof isDarkModeTheme === 'function' ? isDarkModeTheme() : false);
		var gridColor = isDark ? 'rgba(255, 255, 255, 0.1)' : 'rgba(0, 0, 0, 0.08)';
		var isNarrow = window.innerWidth < 576;

		var chartInst = new Chart(canvas.getContext('2d'), {
			type: 'bar',
			data: {
				labels: yirData.monthlyLabels,
				datasets: [{
					label: 'QSOs',
					data: yirData.monthlyValues,
					backgroundColor: '#0d6efd',
					hoverBackgroundColor: '#0b5ed7',
					borderRadius: 6,
					maxBarThickness: 44
				}]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				plugins: {
					legend: { display: false },
					tooltip: {
						callbacks: {
							label: function(ctx) {
								var val = Number(ctx.raw) || 0;
								return ' ' + val.toLocaleString() + ' QSO' + (val === 1 ? '' : 's');
							}
						}
					}
				},
				scales: {
					x: {
						grid: { display: false },
						ticks: {
							color: textColor,
							maxRotation: isNarrow ? 45 : 0,
							minRotation: isNarrow ? 45 : 0,
							autoSkip: false,
							font: { size: isNarrow ? 11 : 12 }
						}
					},
					y: {
						beginAtZero: true,
						grid: { color: gridColor },
						ticks: {
							color: textColor,
							precision: 0,
							maxTicksLimit: 5,
							font: { size: 12 }
						}
					}
				}
			}
		});
		window._yirCharts.push(chartInst);
	}

	buildModePie('yirModesChart', yirData.topModesMap);
	buildModePie('yirSatModesChart', yirData.satModesMap);
	buildMonthlyBar();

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
	if (mapEl && typeof L !== 'undefined') {
		var map = L.map('yirMap').setView([yirData.homeLat || 25, yirData.homeLng || 0], 2);
		window._yirMap = map;
		L.tileLayer(<?php echo json_encode($this->optionslib->get_option('option_map_tile_server')); ?>, {
			maxZoom: 12,
			attribution: <?php echo json_encode($this->optionslib->get_option('option_map_tile_server_copyright')); ?>,
		}).addTo(map);

		var layerGroup = L.layerGroup().addTo(map);

		function playMapAnimation() {
			if (window._yirAnimTimer) {
				clearInterval(window._yirAnimTimer);
				window._yirAnimTimer = null;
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
			window._yirAnimTimer = setInterval(function() {
				if (i >= pts.length) {
					clearInterval(window._yirAnimTimer);
					window._yirAnimTimer = null;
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
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initYearInReview);
	} else {
		initYearInReview();
	}
})();
</script>
