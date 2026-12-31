<?php if (!defined('BASEPATH')) exit('No direct script access allowed'); ?>

<style>
	.cockpit-page {
		padding-top: 1rem;
		padding-bottom: 2.5rem;
	}
	.cockpit-widget {
		transition: opacity 140ms ease, border-color 140ms ease;
	}
	.cockpit-widget.is-dragging {
		opacity: 0.45;
		border-style: dashed;
	}
	.cockpit-drop-zone {
		min-height: 100px;
	}
	.cockpit-drop-zone.is-over {
		outline: 2px dashed var(--bs-primary, #0d6efd);
		outline-offset: 4px;
		border-radius: 0.5rem;
	}
	.cockpit-drag-handle {
		cursor: grab;
		opacity: 0.55;
		user-select: none;
		padding-right: 0.25rem;
	}
	.cockpit-drag-handle:hover {
		opacity: 1;
	}
	.cockpit-drag-handle:active {
		cursor: grabbing;
	}
	.cockpit-vfo {
		font-size: 1.75rem;
		font-weight: 700;
		font-variant-numeric: tabular-nums;
		line-height: 1.1;
	}
	#cockpitMap {
		width: 100%;
		height: 300px;
		border-radius: 0.4rem;
	}
	@media (max-width: 575.98px) {
		#cockpitMap {
			height: 240px;
		}
	}
	.cockpit-spots-wrap {
		max-height: 410px;
		overflow-y: auto;
	}
	.cockpit-spot-row {
		cursor: pointer;
	}
	.cockpit-spot-row.is-selected > td {
		background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.12) !important;
	}
</style>

<div class="container-fluid px-3 px-lg-4 cockpit-page" id="cockpitRoot">
	<!-- Top Cockpit Header Strip -->
	<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
		<div class="d-flex flex-wrap align-items-center gap-2">
			<h1 class="h5 mb-0 fw-bold">Operating Cockpit</h1>
			<span class="badge text-bg-light border text-body fw-semibold">
				<?php echo str_replace('0', '&Oslash;', htmlspecialchars($station_callsign, ENT_QUOTES, 'UTF-8')); ?>
				<?php if ($station_grid !== '') { ?> &middot; <?php echo htmlspecialchars($station_grid, ENT_QUOTES, 'UTF-8'); ?><?php } ?>
			</span>
			<span class="badge text-bg-light border text-body"><?php echo htmlspecialchars($logbook_name, ENT_QUOTES, 'UTF-8'); ?></span>
			<span id="cockpitCatPill" class="badge text-bg-secondary">CAT: Waiting</span>
		</div>

		<div class="d-flex flex-wrap align-items-center gap-2">
			<span id="cockpitUtcClock" class="badge text-bg-light border text-body fs-6 fw-semibold" style="font-variant-numeric: tabular-nums;">--:--:-- UTC</span>
			<button type="button" id="cockpitCustomiseBtn" class="btn btn-sm btn-outline-secondary">
				<i class="fas fa-sliders-h me-1"></i>Customise Layout
			</button>
		</div>
	</div>

	<!-- Collapsible Layout Customisation Bar -->
	<div id="cockpitCustomiseBar" class="card mb-3 d-none">
		<div class="card-body py-2 px-3">
			<div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
				<div class="d-flex flex-wrap align-items-center gap-3 small">
					<span class="fw-semibold text-muted">Widgets:</span>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="cat" checked> <span class="form-check-label">Radio CAT</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="rotator" checked> <span class="form-check-label">Rotator</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="qso" checked> <span class="form-check-label">QSO Entry</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="session" checked> <span class="form-check-label">Recent QSOs</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="map" checked> <span class="form-check-label">Greyline Map</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="spots" checked> <span class="form-check-label">Live Spots</span></label>
				</div>

				<div class="d-flex flex-wrap align-items-center gap-2">
					<div class="d-flex align-items-center gap-1 small">
						<span class="text-muted">Split:</span>
						<select id="cockpitSplitSelect" class="form-select form-select-sm" style="width: auto;">
							<option value="5-7">40% / 60%</option>
							<option value="6-6">50% / 50%</option>
							<option value="7-5">60% / 40%</option>
						</select>
					</div>
					<button type="button" id="cockpitSwapColsBtn" class="btn btn-sm btn-outline-secondary">Swap Columns</button>
					<button type="button" id="cockpitResetLayoutBtn" class="btn btn-sm btn-outline-secondary">Reset Default</button>
				</div>
			</div>
			<div class="small text-muted mt-1">Drag any widget by its <strong>⋮⋮</strong> handle or use the ↑ / ↓ / ⇄ controls to arrange your operating desk. Saved automatically to your account.</div>
		</div>
	</div>

	<!-- Customisable 2-Column Workspace -->
	<div class="row g-3 align-items-start" id="cockpitGrid">
		<div class="col-12 col-lg-5 d-flex flex-column gap-3 cockpit-drop-zone" id="cockpitColLeft" data-col="left"></div>
		<div class="col-12 col-lg-7 d-flex flex-column gap-3 cockpit-drop-zone" id="cockpitColRight" data-col="right"></div>
	</div>
</div>

<!-- Widget Bank (mounted dynamically into Left/Right columns) -->
<div id="cockpitWidgetBank" class="d-none">

	<!-- 1. Radio CAT Widget -->
	<div class="card cockpit-widget" data-widget-id="cat">
		<div class="card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-1">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Radio CAT</span>
			</div>
			<div class="d-flex align-items-center gap-2">
				<select id="cockpitRadioSelect" class="form-select form-select-sm" style="width: auto; max-width: 170px;">
					<option value="0">None (Manual)</option>
					<?php foreach ($radios as $r) { ?>
						<option value="<?php echo (int) $r->id; ?>"><?php echo htmlspecialchars((string) $r->radio, ENT_QUOTES, 'UTF-8'); ?></option>
					<?php } ?>
				</select>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div class="card-body py-3 px-3">
			<div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2">
				<div>
					<span id="cockpitVfoFreq" class="cockpit-vfo">14.285</span>
					<span class="small text-muted ms-1">MHz</span>
				</div>
				<div class="d-flex align-items-center gap-2">
					<span id="cockpitCatBand" class="badge text-bg-primary">20m</span>
					<span id="cockpitCatMode" class="badge text-bg-secondary">SSB</span>
					<span id="cockpitCatPower" class="small text-muted"></span>
				</div>
			</div>
			<div class="mt-3 d-flex flex-wrap gap-1">
				<?php
				$quick_bands = array(
					array('band' => '80m', 'freq' => '3.573', 'mode' => 'FT8'),
					array('band' => '40m', 'freq' => '7.074', 'mode' => 'FT8'),
					array('band' => '20m', 'freq' => '14.285', 'mode' => 'SSB'),
					array('band' => '17m', 'freq' => '18.140', 'mode' => 'SSB'),
					array('band' => '15m', 'freq' => '21.028', 'mode' => 'CW'),
					array('band' => '10m', 'freq' => '28.490', 'mode' => 'SSB'),
				);
				foreach ($quick_bands as $qb) { ?>
					<button type="button" class="btn btn-sm btn-outline-secondary cockpit-qband-btn" data-band="<?php echo $qb['band']; ?>" data-freq="<?php echo $qb['freq']; ?>" data-mode="<?php echo $qb['mode']; ?>"><?php echo $qb['band']; ?></button>
				<?php } ?>
			</div>
		</div>
	</div>

	<!-- 2. Rotator Azimuth Widget -->
	<div class="card cockpit-widget" data-widget-id="rotator">
		<div class="card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-1">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Rotator Azimuth</span>
			</div>
			<div class="d-flex align-items-center gap-2">
				<select id="cockpitRotatorSelect" class="form-select form-select-sm" style="width: auto; max-width: 170px;">
					<option value="0">None</option>
					<?php foreach ($rotators as $rot) { ?>
						<option value="<?php echo (int) $rot->id; ?>"><?php echo htmlspecialchars((string) $rot->name, ENT_QUOTES, 'UTF-8'); ?></option>
					<?php } ?>
				</select>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div class="card-body py-3 px-3 d-flex align-items-center gap-3">
			<svg viewBox="0 0 110 110" style="width: 78px; height: 78px; flex-shrink: 0;" role="img" aria-label="Rotator Azimuth">
				<circle cx="55" cy="55" r="44" fill="none" stroke="currentColor" stroke-opacity="0.22" stroke-width="1.5" />
				<circle cx="55" cy="55" r="24" fill="none" stroke="currentColor" stroke-opacity="0.16" stroke-dasharray="2 3" />
				<text x="55" y="10" text-anchor="middle" fill="currentColor" fill-opacity="0.6" font-size="11" font-weight="600">N</text>
				<text x="103" y="59" text-anchor="middle" fill="currentColor" fill-opacity="0.6" font-size="11" font-weight="600">E</text>
				<text x="55" y="108" text-anchor="middle" fill="currentColor" fill-opacity="0.6" font-size="11" font-weight="600">S</text>
				<text x="7" y="59" text-anchor="middle" fill="currentColor" fill-opacity="0.6" font-size="11" font-weight="600">W</text>
				<line id="cockpitRotTargetLine" x1="55" y1="55" x2="55" y2="16" stroke="#f59e0b" stroke-width="2" stroke-dasharray="3 3" style="display: none;" />
				<line id="cockpitRotCurrentLine" x1="55" y1="55" x2="55" y2="19" stroke="#0d6efd" stroke-width="3" stroke-linecap="round" />
				<circle cx="55" cy="55" r="3.5" fill="currentColor" />
			</svg>
			<div class="flex-grow-1">
				<div class="d-flex align-items-baseline gap-2 mb-1">
					<span class="h4 mb-0 fw-bold" style="font-variant-numeric: tabular-nums;"><span id="cockpitRotAz">0</span>&deg;</span>
					<span id="cockpitRotTargetText" class="small text-muted">Target: &mdash;</span>
				</div>
				<div class="d-flex flex-wrap gap-2">
					<button type="button" id="cockpitTurnSpBtn" class="btn btn-sm btn-primary" disabled>Turn Short Path</button>
					<button type="button" id="cockpitTurnLpBtn" class="btn btn-sm btn-outline-secondary" disabled>Long Path</button>
				</div>
			</div>
		</div>
	</div>

	<!-- 3. Live QSO Entry Widget -->
	<div class="card cockpit-widget" data-widget-id="qso">
		<div class="card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-1">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">QSO Entry</span>
			</div>
			<div class="d-flex align-items-center gap-2">
				<span id="cockpitCallBadge" class="small text-muted"></span>
				<button type="button" id="cockpitFieldsBtn" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Choose QSO entry fields">
					<i class="fas fa-list-check me-1 fa-xs"></i>Fields
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>

		<!-- Collapsible QSO Field Picker -->
		<div id="cockpitFieldsPanel" class="border-bottom px-3 py-2 bg-body-tertiary d-none">
			<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
				<span class="small fw-semibold text-muted">Optional QSO Fields</span>
				<div class="btn-group btn-group-sm" role="group" aria-label="Field presets">
					<button type="button" class="btn btn-outline-secondary py-0 px-2 cockpit-field-preset" data-preset="minimal">Minimal</button>
					<button type="button" class="btn btn-outline-secondary py-0 px-2 cockpit-field-preset" data-preset="hf">HF / DX</button>
					<button type="button" class="btn btn-outline-secondary py-0 px-2 cockpit-field-preset" data-preset="pota">POTA / SOTA</button>
					<button type="button" class="btn btn-outline-secondary py-0 px-2 cockpit-field-preset" data-preset="sat">Satellite</button>
				</div>
			</div>
			<div class="d-flex flex-wrap gap-2 small">
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="name"> <span class="form-check-label">Name</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="qth"> <span class="form-check-label">QTH</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="locator"> <span class="form-check-label">Gridsquare</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="pota"> <span class="form-check-label">POTA</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="sota"> <span class="form-check-label">SOTA</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="iota"> <span class="form-check-label">IOTA</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="wwff"> <span class="form-check-label">WWFF</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="tx_pwr"> <span class="form-check-label">TX Power</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="prop_mode"> <span class="form-check-label">Prop Mode</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="sat"> <span class="form-check-label">Satellite</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="freq_rx"> <span class="form-check-label">RX Freq</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="comment"> <span class="form-check-label">Comment</span></label>
				<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-qso-field-toggle" type="checkbox" data-field="notes"> <span class="form-check-label">Notes</span></label>
			</div>
		</div>
		<form id="cockpitQsoForm" class="card-body py-3 px-3">
			<input type="hidden" name="station_profile" id="cockpitStationProfile" value="<?php echo (int) $station_id; ?>">
			<input type="hidden" name="start_date" id="cockpitStartDate" value="">
			<input type="hidden" name="start_time" id="cockpitStartTime" value="">
			<input type="hidden" name="country" id="cockpitCountry" value="">
			<input type="hidden" name="dxcc_id" id="cockpitDxccId" value="">
			<input type="hidden" name="cqz" id="cockpitCqz" value="">
			<input type="hidden" name="ituz" id="cockpitItuz" value="">
			<input type="hidden" name="continent" id="cockpitContinent" value="">

			<div class="row g-2 mb-2">
				<div class="col-6">
					<label for="cockpitCallsign" class="form-label small text-muted mb-1">Callsign</label>
					<input type="text" class="form-control fw-bold text-uppercase" id="cockpitCallsign" name="callsign" autocomplete="off" placeholder="Enter callsign" required>
				</div>
				<div class="col-3">
					<label for="cockpitRstS" class="form-label small text-muted mb-1">RST S</label>
					<input type="text" class="form-control text-center" id="cockpitRstS" name="rst_sent" value="59">
				</div>
				<div class="col-3">
					<label for="cockpitRstR" class="form-label small text-muted mb-1">RST R</label>
					<input type="text" class="form-control text-center" id="cockpitRstR" name="rst_rcvd" value="59">
				</div>
			</div>

			<div class="row g-2 mb-2">
				<div class="col-4">
					<label for="cockpitBand" class="form-label small text-muted mb-1">Band</label>
					<select class="form-select form-select-sm" id="cockpitBand" name="band">
						<?php
						$flat_bands = array();
						if (!empty($bands) && is_array($bands)) {
							foreach ($bands as $group_key => $group_val) {
								if (is_array($group_val)) {
									foreach ($group_val as $b_item) {
										$b_str = is_object($b_item) ? ($b_item->band ?? '') : (string) $b_item;
										if ($b_str !== '' && !in_array($b_str, $flat_bands, true)) {
											$flat_bands[] = $b_str;
										}
									}
								} else {
									$b_str = is_object($group_val) ? ($group_val->band ?? '') : (string) $group_val;
									if ($b_str !== '' && !in_array($b_str, $flat_bands, true)) {
										$flat_bands[] = $b_str;
									}
								}
							}
						}
						if (empty($flat_bands)) {
							$flat_bands = array('160m', '80m', '60m', '40m', '30m', '20m', '17m', '15m', '12m', '10m', '6m', '4m', '2m', '70cm');
						}
						foreach ($flat_bands as $b_val) { ?>
							<option value="<?php echo htmlspecialchars($b_val, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $b_val === '20m' ? 'selected' : ''; ?>><?php echo htmlspecialchars($b_val, ENT_QUOTES, 'UTF-8'); ?></option>
						<?php } ?>
					</select>
				</div>
				<div class="col-4">
					<label for="cockpitMode" class="form-label small text-muted mb-1">Mode</label>
					<select class="form-select form-select-sm" id="cockpitMode" name="mode">
						<?php
						if (!empty($modes)) {
							foreach ($modes as $m) {
								$m_val = !empty($m->submode) ? $m->submode : $m->mode;
						?>
								<option value="<?php echo htmlspecialchars((string) $m_val, ENT_QUOTES, 'UTF-8'); ?>" <?php echo strtoupper((string) $m_val) === 'SSB' ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) $m_val, ENT_QUOTES, 'UTF-8'); ?></option>
						<?php
							}
						} else {
							foreach (array('SSB', 'CW', 'FT8', 'FT4', 'FM', 'AM', 'RTTY') as $m_val) {
						?>
								<option value="<?php echo $m_val; ?>" <?php echo $m_val === 'SSB' ? 'selected' : ''; ?>><?php echo $m_val; ?></option>
						<?php
							}
						}
						?>
					</select>
				</div>
				<div class="col-4">
					<label for="cockpitFreq" class="form-label small text-muted mb-1">Freq (Hz)</label>
					<input type="text" class="form-control form-control-sm" id="cockpitFreq" name="freq_display" value="14285000">
				</div>
			</div>

			<!-- User-Selectable Optional Fields -->
			<div class="row g-2 mb-2" id="cockpitOptionalFields">
				<div class="col-sm-6 cockpit-opt-field" data-qso-field="name">
					<label for="cockpitName" class="form-label small text-muted mb-1">Name</label>
					<input type="text" class="form-control form-control-sm" id="cockpitName" name="name" placeholder="Operator">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="qth">
					<label for="cockpitQth" class="form-label small text-muted mb-1">QTH</label>
					<input type="text" class="form-control form-control-sm" id="cockpitQth" name="qth" placeholder="City / Location">
				</div>
				<div class="col-sm-6 cockpit-opt-field" data-qso-field="locator">
					<label for="cockpitGrid" class="form-label small text-muted mb-1">Gridsquare</label>
					<input type="text" class="form-control form-control-sm text-uppercase" id="cockpitGrid" name="locator" placeholder="e.g. IO90LV">
				</div>
				<div class="col-sm-6 cockpit-opt-field" data-qso-field="pota">
					<label for="cockpitPota" class="form-label small text-muted mb-1">POTA Ref</label>
					<input type="text" class="form-control form-control-sm text-uppercase" id="cockpitPota" name="pota_ref" placeholder="e.g. US-2055">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="sota">
					<label for="cockpitSota" class="form-label small text-muted mb-1">SOTA Ref</label>
					<input type="text" class="form-control form-control-sm text-uppercase" id="cockpitSota" name="sota_ref" placeholder="e.g. GM/SS-001">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="iota">
					<label for="cockpitIota" class="form-label small text-muted mb-1">IOTA Ref</label>
					<input type="text" class="form-control form-control-sm text-uppercase" id="cockpitIota" name="iota_ref" placeholder="e.g. EU-005">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="wwff">
					<label for="cockpitWwff" class="form-label small text-muted mb-1">WWFF Ref</label>
					<input type="text" class="form-control form-control-sm text-uppercase" id="cockpitWwff" name="wwff_ref" placeholder="e.g. GFF-0001">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="tx_pwr">
					<label for="cockpitTxPwr" class="form-label small text-muted mb-1">TX Power (W)</label>
					<input type="text" class="form-control form-control-sm" id="cockpitTxPwr" name="transmit_power" placeholder="e.g. 100">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="prop_mode">
					<label for="cockpitPropMode" class="form-label small text-muted mb-1">Propagation Mode</label>
					<select class="form-select form-select-sm" id="cockpitPropMode" name="prop_mode">
						<option value=""></option>
						<option value="SAT">SAT — Satellite</option>
						<option value="EME">EME — Earth-Moon-Earth</option>
						<option value="ES">ES — Sporadic E</option>
						<option value="TR">TR — Tropospheric Ducting</option>
						<option value="MS">MS — Meteor Scatter</option>
						<option value="F2">F2 — F2 Reflection</option>
						<option value="TEP">TEP — Trans-Equatorial</option>
						<option value="RPT">RPT — Repeater</option>
					</select>
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="sat">
					<label for="cockpitSatName" class="form-label small text-muted mb-1">Satellite Name</label>
					<input type="text" class="form-control form-control-sm text-uppercase" id="cockpitSatName" name="sat_name" placeholder="e.g. RS-44, SO-50">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="sat">
					<label for="cockpitSatMode" class="form-label small text-muted mb-1">Sat Mode</label>
					<input type="text" class="form-control form-control-sm text-uppercase" id="cockpitSatMode" name="sat_mode" placeholder="e.g. VU, UV, SX">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="freq_rx">
					<label for="cockpitFreqRx" class="form-label small text-muted mb-1">RX Freq (Hz)</label>
					<input type="text" class="form-control form-control-sm" id="cockpitFreqRx" name="freq_display_rx" placeholder="Optional">
				</div>
				<div class="col-12 cockpit-opt-field" data-qso-field="comment">
					<label for="cockpitComment" class="form-label small text-muted mb-1">Comment</label>
					<input type="text" class="form-control form-control-sm" id="cockpitComment" name="comment" placeholder="Notes, QTH, rig...">
				</div>
				<div class="col-12 cockpit-opt-field d-none" data-qso-field="notes">
					<label for="cockpitNotes" class="form-label small text-muted mb-1">Notes</label>
					<textarea class="form-control form-control-sm" id="cockpitNotes" name="notes" rows="2" placeholder="Private QSO notes..."></textarea>
				</div>
			</div>

			<div class="d-flex align-items-center justify-content-between gap-2">
				<button type="button" id="cockpitResetBtn" tabindex="-1" class="btn btn-sm btn-outline-secondary">Reset (Esc)</button>
				<button type="submit" id="cockpitSaveBtn" class="btn btn-sm btn-primary px-4 fw-semibold">
					<i class="fas fa-save me-1"></i>Save QSO
				</button>
			</div>
		</form>
	</div>

	<!-- 4. Recent QSOs Widget -->
	<div class="card cockpit-widget" data-widget-id="session">
		<div class="card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-1">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Recent QSOs</span>
			</div>
			<div class="d-flex align-items-center gap-2">
				<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" hx-get="<?php echo site_url('cockpit/recent_qsos'); ?>" hx-target="#cockpitRecentBody" hx-swap="innerHTML" title="Refresh recent QSOs">
					<i class="fas fa-sync-alt fa-xs"></i>
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div id="cockpitRecentBody">
			<?php $this->load->view('cockpit/recent_qsos', array('recent_qsos' => $recent_qsos)); ?>
		</div>
	</div>

	<!-- 5. Greyline & Path Map Widget -->
	<div class="card cockpit-widget" data-widget-id="map">
		<div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-2">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Greyline &amp; Path Map</span>
				<span id="cockpitMapInfo" class="badge text-bg-light border text-body">QTH: <?php echo htmlspecialchars($station_grid ?: 'Not set', ENT_QUOTES, 'UTF-8'); ?></span>
			</div>
			<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
		</div>
		<div class="card-body p-2">
			<div id="cockpitMap"></div>
		</div>
	</div>

	<!-- 6. Live Spots Widget -->
	<div class="card cockpit-widget" data-widget-id="spots">
		<div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-2">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Live Spots</span>
				<span id="cockpitDxcStatus" class="badge text-bg-secondary" title="Live DX Cluster WebSocket status">DX: Connecting&hellip;</span>
				<span id="cockpitSpotsMeta" class="small text-muted">Loading&hellip;</span>
			</div>
			<div class="d-flex flex-wrap align-items-center gap-2">
				<div class="btn-group btn-group-sm" role="group" aria-label="Spot source filter">
					<button type="button" class="btn btn-primary cockpit-src-btn" data-source="all">All</button>
					<button type="button" class="btn btn-outline-secondary cockpit-src-btn" data-source="dx">DX</button>
					<button type="button" class="btn btn-outline-secondary cockpit-src-btn" data-source="pota">POTA</button>
					<button type="button" class="btn btn-outline-secondary cockpit-src-btn" data-source="sota">SOTA</button>
				</div>
				<label class="form-check form-check-inline mb-0 small">
					<input type="checkbox" id="cockpitNeededOnly" class="form-check-input">
					<span class="form-check-label">Needed</span>
				</label>
				<label class="form-check form-check-inline mb-0 small">
					<input type="checkbox" id="cockpitHideRbn" class="form-check-input">
					<span class="form-check-label">Hide RBN</span>
				</label>
				<select id="cockpitSpotBand" class="form-select form-select-sm" style="width: auto;">
					<option value="all">All Bands</option>
					<option value="160m">160m</option>
					<option value="80m">80m</option>
					<option value="60m">60m</option>
					<option value="40m">40m</option>
					<option value="30m">30m</option>
					<option value="20m">20m</option>
					<option value="17m">17m</option>
					<option value="15m">15m</option>
					<option value="12m">12m</option>
					<option value="10m">10m</option>
					<option value="6m">6m</option>
					<option value="2m">2m</option>
				</select>
				<button type="button" id="cockpitRefreshSpotsBtn" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Refresh POTA/SOTA spots">
					<i class="fas fa-sync-alt fa-xs"></i>
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div class="cockpit-spots-wrap">
			<table class="table table-sm table-hover align-middle mb-0">
				<thead>
					<tr class="small text-muted">
						<th class="ps-3">Age</th>
						<th>Callsign</th>
						<th>Freq / Mode</th>
						<th>Need / Ref</th>
						<th class="d-none d-md-table-cell">Entity / Path</th>
						<th class="pe-3 text-end">Action</th>
					</tr>
				</thead>
				<tbody id="cockpitSpotsBody" class="small">
					<tr><td colspan="6" class="text-center text-muted py-4">Connecting to DX Cluster &amp; loading POTA/SOTA spots&hellip;</td></tr>
				</tbody>
			</table>
		</div>
	</div>

</div>

<script>
window.cloudlogCockpitConfig = <?php echo json_encode(array(
	'stationId' => (int) $station_id,
	'stationCallsign' => $station_callsign,
	'stationGrid' => $station_grid,
	'homeLat' => $home_lat,
	'homeLng' => $home_lng,
	'unitLabel' => $unit_label,
	'savedLayout' => $saved_layout,
	'tileServer' => $this->optionslib->get_option('option_map_tile_server'),
	'tileAttribution' => $this->optionslib->get_option('option_map_tile_server_copyright'),
	'urls' => array(
		'hardware' => site_url('cockpit/hardware_json'),
		'spots' => site_url('cockpit/spots_json'),
		'recentQsos' => site_url('cockpit/recent_qsos'),
		'saveLayout' => site_url('cockpit/save_layout'),
		'saveQso' => site_url('qso/saveqso'),
		'qsy' => site_url('dxcluster/qsy'),
		'checkWorked' => site_url('dxcluster/check_worked'),
		'dxcWs' => 'wss://dxc.cloudlog.org',
		'rotatorPoint' => site_url('rotator/point'),
		'callLookupBase' => site_url('logbook/json'),
	),
)); ?>;
</script>
<script defer src="<?php echo base_url(); ?>assets/js/dxcluster-utils.js?v=<?php echo @filemtime(FCPATH . 'assets/js/dxcluster-utils.js'); ?>"></script>
<script defer src="<?php echo base_url(); ?>assets/js/sections/cockpit.js?v=<?php echo @filemtime(FCPATH . 'assets/js/sections/cockpit.js'); ?>"></script>
