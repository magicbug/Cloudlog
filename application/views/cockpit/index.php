<?php if (!defined('BASEPATH')) exit('No direct script access allowed'); ?>

<style>
	.cockpit-page {
		padding-top: 1rem;
		padding-bottom: 2.5rem;
	}
	.cockpit-widget {
		transition: opacity 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
	}
	.cockpit-widget > .card-header {
		cursor: grab;
	}
	.cockpit-widget > .card-header button,
	.cockpit-widget > .card-header select,
	.cockpit-widget > .card-header input,
	.cockpit-widget > .card-header a,
	.cockpit-widget > .card-header label {
		cursor: pointer;
	}
	.cockpit-widget.is-dragging {
		opacity: 0.45;
		border-style: dashed;
	}
	.cockpit-widget.cockpit-drop-before {
		box-shadow: 0 -4px 0 0 var(--bs-primary, #0d6efd);
	}
	.cockpit-widget.cockpit-drop-after {
		box-shadow: 0 4px 0 0 var(--bs-primary, #0d6efd);
	}
	@keyframes cockpitFlash {
		0% { box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb, 13, 110, 253), 0.65); }
		100% { box-shadow: 0 0 0 0 rgba(var(--bs-primary-rgb, 13, 110, 253), 0); }
	}
	.cockpit-widget.is-just-placed {
		animation: cockpitFlash 650ms ease-out;
	}
	.cockpit-resize-bar {
		height: 14px;
		cursor: ns-resize;
		display: flex;
		align-items: center;
		justify-content: center;
		border-top: 1px solid var(--bs-border-color, rgba(128, 128, 128, 0.28));
		background: var(--bs-tertiary-bg, rgba(128, 128, 128, 0.08));
		border-bottom-left-radius: calc(var(--bs-card-border-radius, 0.375rem) - 1px);
		border-bottom-right-radius: calc(var(--bs-card-border-radius, 0.375rem) - 1px);
		user-select: none;
		touch-action: none;
		transition: background-color 120ms ease;
	}
	.cockpit-resize-bar::after {
		content: '';
		width: 44px;
		height: 5px;
		border-top: 2px solid var(--bs-secondary-color, #6c757d);
		border-bottom: 2px solid var(--bs-secondary-color, #6c757d);
		opacity: 0.65;
		transition: opacity 120ms ease, border-color 120ms ease;
	}
	.cockpit-resize-bar:hover,
	.cockpit-resize-bar.is-resizing {
		background: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.12);
	}
	.cockpit-resize-bar:hover::after,
	.cockpit-resize-bar.is-resizing::after {
		opacity: 1;
		border-color: var(--bs-primary, #0d6efd);
	}
	.cockpit-drop-zone {
		min-height: 220px;
		transition: background-color 140ms ease, outline-color 140ms ease;
		border-radius: 0.5rem;
	}
	body.cockpit-is-dragging .cockpit-drop-zone {
		outline: 2px dashed rgba(var(--bs-secondary-rgb, 108, 117, 125), 0.35);
		outline-offset: -2px;
		background-color: rgba(var(--bs-secondary-rgb, 108, 117, 125), 0.03);
	}
	.cockpit-drop-zone:empty {
		outline: 2px dashed rgba(var(--bs-secondary-rgb, 108, 117, 125), 0.3);
		outline-offset: -2px;
		justify-content: center;
		align-items: center;
	}
	.cockpit-drop-zone:empty::after {
		content: 'Drop widgets here';
		color: var(--bs-secondary-color, #6c757d);
		font-size: 0.875rem;
		pointer-events: none;
	}
	.cockpit-drop-zone.is-over,
	body.cockpit-is-dragging .cockpit-drop-zone.is-over {
		outline: 2px dashed var(--bs-primary, #0d6efd);
		outline-offset: -2px;
		background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.06);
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
		overflow-x: auto;
	}
	#cockpitGrid.is-three-col .cockpit-spot-path-col {
		display: none !important;
	}
	.cockpit-spot-row {
		cursor: pointer;
	}
	.cockpit-spot-row.is-selected > td {
		background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.12) !important;
	}
	/* Compact Partial QSOs & DXCC Summary tables inside Cockpit */
	#cockpitPartialView .table,
	#cockpitDxccSummaryContent .table {
		margin-bottom: 0;
		font-size: 0.8125rem;
	}
	#cockpitPartialView .table th,
	#cockpitPartialView .table td {
		padding: 0.35rem 0.35rem;
		vertical-align: middle;
	}
	#cockpitPartialView .table th {
		white-space: nowrap;
		font-size: 0.75rem;
		color: var(--bs-secondary-color, #6c757d);
	}
	#cockpitPartialView .table th:first-child,
	#cockpitPartialView .table td:first-child {
		padding-left: 0.65rem;
	}
	#cockpitPartialView .table th:last-child,
	#cockpitPartialView .table td:last-child {
		padding-right: 0.65rem;
	}
	#cockpitPartialView .table .badge {
		font-size: 0.7rem;
	}
	#cockpitPartialView .table-responsive,
	#cockpitDxccSummaryContent .table-responsive {
		margin-bottom: 0;
	}
	#cockpitDxccSummaryContent .table th,
	#cockpitDxccSummaryContent .table td {
		padding: 0.25rem 0.35rem;
		text-align: center;
	}
	/* Redesigned Cockpit DXCC Summary Grid */
	.cockpit-dxcc-grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(76px, 1fr));
		gap: 0.45rem;
	}
	.cockpit-dxcc-tile {
		border: 1px solid var(--bs-border-color, rgba(128, 128, 128, 0.25));
		border-radius: 0.4rem;
		padding: 0.35rem 0.4rem;
		background: var(--bs-body-bg, transparent);
		display: flex;
		flex-direction: column;
		gap: 0.25rem;
		min-height: 58px;
		transition: border-color 120ms ease, background-color 120ms ease;
	}
	.cockpit-dxcc-tile.is-confirmed {
		background: rgba(25, 135, 84, 0.09);
		border-color: rgba(25, 135, 84, 0.38);
	}
	.cockpit-dxcc-tile.is-worked {
		background: rgba(245, 158, 11, 0.1);
		border-color: rgba(245, 158, 11, 0.42);
	}
	.cockpit-dxcc-tile.is-needed {
		opacity: 0.72;
	}
	.cockpit-dxcc-tile.is-active-band {
		box-shadow: 0 0 0 2px var(--bs-primary, #0d6efd);
		opacity: 1;
	}
	.cockpit-dxcc-tile-head {
		display: flex;
		align-items: center;
		justify-content: space-between;
		font-size: 0.78rem;
		font-weight: 700;
		line-height: 1.1;
	}
	.cockpit-dxcc-modes {
		display: flex;
		flex-wrap: wrap;
		gap: 3px;
	}
	.cockpit-dxcc-chip {
		display: inline-block;
		font-size: 0.68rem;
		font-weight: 600;
		line-height: 1.25;
		padding: 1px 5px;
		border-radius: 3px;
		text-decoration: none;
	}
	.cockpit-dxcc-chip.is-c {
		background: #198754;
		color: #fff;
	}
	.cockpit-dxcc-chip.is-w {
		background: #f59e0b;
		color: #111;
	}
	.cockpit-dxcc-chip:hover {
		filter: brightness(1.1);
		color: inherit;
	}
	.cockpit-dxcc-chip.is-c:hover {
		color: #fff;
	}
	.cockpit-dxcc-chip.is-w:hover {
		color: #111;
	}
	.cockpit-info-tabs .nav-link {
		font-size: 0.85rem;
		padding: 0.25rem 0.6rem;
		color: var(--bs-secondary-color, #6c757d);
	}
	.cockpit-info-tabs .nav-link.active {
		font-weight: 600;
		color: var(--bs-body-color, inherit);
	}
	/* Embedded Bandmap Widget */
	.cockpit-bm-display {
		position: relative;
		height: 540px;
		background: var(--bs-tertiary-bg, rgba(128, 128, 128, 0.06));
		overflow: hidden;
		user-select: none;
	}
	.cockpit-bm-scale {
		position: absolute;
		left: 0;
		top: 0;
		bottom: 0;
		width: 72px;
		border-right: 1px solid var(--bs-border-color, rgba(128, 128, 128, 0.25));
		background: var(--bs-body-bg, transparent);
		z-index: 2;
	}
	.cockpit-bm-tick {
		position: absolute;
		right: 6px;
		transform: translateY(-50%);
		font-size: 0.72rem;
		font-weight: 600;
		font-variant-numeric: tabular-nums;
		color: var(--bs-secondary-color, #6c757d);
		white-space: nowrap;
	}
	.cockpit-bm-canvas {
		position: absolute;
		left: 72px;
		top: 0;
		right: 0;
		bottom: 0;
		overflow: hidden;
	}
	.cockpit-bm-gridline {
		position: absolute;
		left: 0;
		right: 0;
		height: 1px;
		background: var(--bs-border-color, rgba(128, 128, 128, 0.18));
		pointer-events: none;
	}
	.cockpit-bm-vfo {
		position: absolute;
		left: 0;
		right: 0;
		height: 2px;
		background: #f59e0b;
		box-shadow: 0 0 6px rgba(245, 158, 11, 0.7);
		z-index: 15;
		pointer-events: none;
	}
	.cockpit-bm-vfo-tag {
		position: absolute;
		right: 4px;
		top: -10px;
		font-size: 0.68rem;
		font-weight: 700;
		background: #f59e0b;
		color: #111;
		padding: 0 5px;
		border-radius: 3px;
		font-variant-numeric: tabular-nums;
	}
	.cockpit-bm-spot {
		position: absolute;
		transform: translateY(-50%);
		font-size: 0.75rem;
		font-weight: 600;
		line-height: 1.25;
		padding: 2px 7px;
		border-radius: 4px;
		cursor: pointer;
		white-space: nowrap;
		border: 1px solid rgba(0, 0, 0, 0.18);
		z-index: 10;
		transition: transform 0.1s ease, filter 0.1s ease;
	}
	.cockpit-bm-spot:hover {
		filter: brightness(1.1);
		transform: translateY(-50%) scale(1.05);
		z-index: 25;
	}
	.cockpit-bm-spot.is-selected {
		outline: 2px solid var(--bs-primary, #0d6efd);
		outline-offset: 1px;
		z-index: 26;
	}
	.cockpit-bm-spot.tone-dxcc { background: #f59e0b; color: #111; }
	.cockpit-bm-spot.tone-slot { background: #198754; color: #fff; }
	.cockpit-bm-spot.tone-pota { background: #0d6efd; color: #fff; }
	.cockpit-bm-spot.tone-worked { background: #6c757d; color: #fff; opacity: 0.75; }
	.cockpit-bm-spot.tone-dx { background: #dc3545; color: #fff; }
	.cockpit-bm-leader {
		position: absolute;
		left: 0;
		height: 1px;
		background: currentColor;
		opacity: 0.35;
		pointer-events: none;
		z-index: 5;
	}
	.cockpit-bm-swatch {
		display: inline-block;
		width: 10px;
		height: 10px;
		border-radius: 3px;
		vertical-align: -1px;
		border: 1px solid rgba(255, 255, 255, 0.28);
	}
	/* Solar & Propagation Widget */
	.cockpit-solar-strip {
		display: grid;
		grid-template-columns: repeat(5, minmax(0, 1fr));
		border: 1px solid var(--bs-border-color, rgba(128, 128, 128, 0.25));
		border-radius: 0.45rem;
		overflow: hidden;
		background: var(--bs-tertiary-bg, rgba(128, 128, 128, 0.06));
	}
	.cockpit-solar-stat {
		padding: 0.45rem 0.25rem;
		text-align: center;
		border-right: 1px solid var(--bs-border-color, rgba(128, 128, 128, 0.2));
	}
	.cockpit-solar-stat:last-child {
		border-right: 0;
	}
	.cockpit-solar-stat-label {
		font-size: 0.7rem;
		font-weight: 600;
		text-transform: uppercase;
		letter-spacing: 0.03em;
		color: var(--bs-secondary-color, #6c757d);
		line-height: 1.1;
	}
	.cockpit-solar-stat-val {
		font-size: 1.15rem;
		font-weight: 700;
		font-variant-numeric: tabular-nums;
		line-height: 1.25;
		margin-top: 2px;
	}
	.cockpit-solar-matrix {
		width: 100%;
		border-collapse: separate;
		border-spacing: 3px;
		table-layout: fixed;
	}
	.cockpit-solar-matrix th {
		font-size: 0.75rem;
		font-weight: 700;
		text-align: center;
		padding: 0.2rem 0.1rem;
		color: var(--bs-secondary-color, #6c757d);
	}
	.cockpit-solar-matrix th.is-active-band {
		color: var(--bs-primary, #0d6efd);
		border-bottom: 2px solid var(--bs-primary, #0d6efd);
	}
	.cockpit-solar-matrix td.cockpit-solar-rowlbl {
		font-size: 0.74rem;
		font-weight: 600;
		white-space: nowrap;
		padding: 0.25rem 0.35rem 0.25rem 0;
		color: var(--bs-secondary-color, #6c757d);
		width: 52px;
	}
	.cockpit-solar-matrix tr.is-now-row td.cockpit-solar-rowlbl {
		color: var(--bs-body-color, inherit);
		font-weight: 700;
	}
	.cockpit-solar-cell {
		text-align: center;
		border-radius: 0.3rem;
		padding: 0.28rem 0.1rem;
		font-size: 0.72rem;
		font-weight: 700;
		line-height: 1.1;
		opacity: 0.45;
	}
	.cockpit-solar-matrix tr.is-now-row .cockpit-solar-cell {
		opacity: 1;
	}
	.cockpit-solar-cell.is-good {
		background: #198754;
		color: #ffffff;
	}
	.cockpit-solar-cell.is-fair {
		background: #f59e0b;
		color: #111111;
	}
	.cockpit-solar-cell.is-poor {
		background: #dc3545;
		color: #ffffff;
	}
	.cockpit-solar-cell.is-active-band {
		box-shadow: 0 0 0 2px var(--bs-primary, #0d6efd);
		opacity: 1;
	}
</style>

<div class="container-fluid px-3 px-lg-4 cockpit-page" id="cockpitRoot">
	<!-- Top Cockpit Header Strip -->
	<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
		<div class="d-flex flex-wrap align-items-center gap-2">
			<h1 class="h5 mb-0 fw-bold">Operating Cockpit</h1>
			<button type="button" id="cockpitStationBtn" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2 py-1 px-2" data-bs-toggle="modal" data-bs-target="#cockpitStationModal" title="Click to change active Station Location">
				<i class="fas fa-map-marker-alt text-primary"></i>
				<span class="fw-semibold"><?php echo htmlspecialchars($station_profile_name, ENT_QUOTES, 'UTF-8'); ?></span>
				<span class="text-muted">&middot;</span>
				<span><?php echo qso_callsign_html($station_callsign); ?></span>
				<?php if ($station_grid !== '') { ?>
					<span class="text-muted">&middot;</span>
					<span><?php echo htmlspecialchars($station_grid, ENT_QUOTES, 'UTF-8'); ?></span>
				<?php } ?>
				<i class="fas fa-exchange-alt fa-xs opacity-75 ms-1"></i>
			</button>
			<span class="badge text-bg-light border text-body"><?php echo htmlspecialchars($logbook_name, ENT_QUOTES, 'UTF-8'); ?></span>
			<span id="cockpitCatPill" class="badge text-bg-secondary">CAT: Waiting</span>
		</div>

		<div class="d-flex flex-wrap align-items-center gap-2">
			<span id="cockpitUtcClock" class="badge text-bg-light border text-body fs-6 fw-semibold" style="font-variant-numeric: tabular-nums;">--:--:-- UTC</span>
			<div class="dropdown">
				<button type="button" id="cockpitProfileDropdownBtn" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Switch or save Cockpit layout profiles">
					<i class="fas fa-layer-group me-1"></i><span id="cockpitActiveProfileName">Default</span>
				</button>
				<ul class="dropdown-menu dropdown-menu-end" id="cockpitProfileMenu" aria-labelledby="cockpitProfileDropdownBtn" style="min-width: 220px;">
					<!-- Populated dynamically by cockpit.js -->
				</ul>
			</div>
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
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="cat" checked> <span class="form-check-label">Radio Control</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="rotator" checked> <span class="form-check-label">Rotator</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="qso" checked> <span class="form-check-label">QSO Entry</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="cw"> <span class="form-check-label">CW Keyer</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="remote_audio"> <span class="form-check-label">Remote Audio</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="session" checked> <span class="form-check-label">Recent QSOs</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="map" checked> <span class="form-check-label">Greyline Map</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="spots" checked> <span class="form-check-label">Live Spots</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="solar" checked> <span class="form-check-label">Solar</span></label>
					<label class="form-check form-check-inline mb-0"><input class="form-check-input cockpit-widget-toggle" type="checkbox" data-widget="bandmap"> <span class="form-check-label">Bandmap</span></label>
				</div>

				<div class="d-flex flex-wrap align-items-center gap-2">
					<div class="d-flex align-items-center gap-1 small">
						<span class="text-muted">Layout:</span>
						<select id="cockpitSplitSelect" class="form-select form-select-sm" style="width: auto;">
							<optgroup label="2 Columns">
								<option value="5-7">2 Col: 40% / 60%</option>
								<option value="6-6">2 Col: 50% / 50%</option>
								<option value="7-5">2 Col: 60% / 40%</option>
							</optgroup>
							<optgroup label="3 Columns">
								<option value="2-5-5">3 Col: 17% / 42% / 42%</option>
								<option value="3-4-5">3 Col: 25% / 33% / 42%</option>
								<option value="4-5-3">3 Col: 33% / 42% / 25%</option>
								<option value="5-5-2">3 Col: 42% / 42% / 17%</option>
								<option value="4-4-4">3 Col: 33% / 33% / 33%</option>
								<option value="3-6-3">3 Col: 25% / 50% / 25%</option>
							</optgroup>
						</select>
					</div>
					<button type="button" id="cockpit3ColBandmapBtn" class="btn btn-sm btn-outline-primary">3-Col + Bandmap</button>
					<button type="button" id="cockpitSwapColsBtn" class="btn btn-sm btn-outline-secondary">Rotate Columns</button>
					<button type="button" id="cockpitResetLayoutBtn" class="btn btn-sm btn-outline-secondary">Reset Default</button>
				</div>
			</div>
			<div class="small text-muted mt-1">Drag any widget by its <strong>⋮⋮</strong> handle or use the ↑ / ↓ / ← / → controls to arrange your operating desk. Saved automatically to your account.</div>
		</div>
	</div>

	<!-- Customisable 2- or 3-Column Workspace -->
	<div class="row g-3 align-items-stretch" id="cockpitGrid">
		<div class="col-12 col-lg-5 d-flex flex-column gap-3 cockpit-drop-zone" id="cockpitColLeft" data-col="left"></div>
		<div class="col-12 col-lg-5 d-none flex-column gap-3 cockpit-drop-zone" id="cockpitColMiddle" data-col="middle"></div>
		<div class="col-12 col-lg-7 d-flex flex-column gap-3 cockpit-drop-zone" id="cockpitColRight" data-col="right"></div>
	</div>
</div>

<!-- Station Location Switcher Modal -->
<div class="modal fade" id="cockpitStationModal" tabindex="-1" aria-labelledby="cockpitStationModalLabel" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header py-2 px-3">
				<h5 class="modal-title h6 fw-bold mb-0" id="cockpitStationModalLabel">
					<i class="fas fa-map-marker-alt text-primary me-2"></i>Change Station Location
				</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
			</div>
			<div class="modal-body p-3">
				<?php if (count($station_profiles) > 5) { ?>
					<div class="mb-2">
						<input type="text" id="cockpitStationFilter" class="form-control form-control-sm" placeholder="Filter by location name, callsign or grid..." autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
					</div>
				<?php } ?>
				<div class="list-group list-group-flush" id="cockpitStationList">
					<?php foreach ($station_profiles as $sp) {
						$is_act = ((int) $sp->station_id === (int) $station_id);
						$sp_name = trim((string) ($sp->station_profile_name ?? ''));
						$sp_call = strtoupper(trim((string) ($sp->station_callsign ?? '')));
						$sp_grid = strtoupper(trim((string) ($sp->station_gridsquare ?? '')));
						$sp_country = trim((string) ($sp->station_country ?? ''));
						$search_hay = strtolower($sp_name . ' ' . $sp_call . ' ' . $sp_grid . ' ' . $sp_country);
					?>
						<button type="button"
							class="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-2 py-2 px-2 rounded mb-1 border cockpit-station-pick<?php echo $is_act ? ' border-primary' : ''; ?>"
							data-station-id="<?php echo (int) $sp->station_id; ?>"
							data-search="<?php echo htmlspecialchars($search_hay, ENT_QUOTES, 'UTF-8'); ?>">
							<div class="text-start">
								<div class="fw-semibold"><?php echo htmlspecialchars($sp_name ?: $sp_call, ENT_QUOTES, 'UTF-8'); ?></div>
								<div class="small text-muted">
									<?php echo qso_callsign_html($sp_call); ?>
									<?php if ($sp_grid !== '') { ?> &middot; <?php echo htmlspecialchars($sp_grid, ENT_QUOTES, 'UTF-8'); ?><?php } ?>
									<?php if ($sp_country !== '') { ?> &middot; <?php echo htmlspecialchars(ucwords(strtolower($sp_country)), ENT_QUOTES, 'UTF-8'); ?><?php } ?>
								</div>
							</div>
							<?php if ($is_act) { ?>
								<span class="badge text-bg-primary">Active</span>
							<?php } else { ?>
								<span class="small text-muted">Select</span>
							<?php } ?>
						</button>
					<?php } ?>
				</div>
			</div>
			<div class="modal-footer py-2 px-3 d-flex justify-content-between">
				<a href="<?php echo site_url('station'); ?>" class="btn btn-sm btn-outline-secondary">Manage Locations</a>
				<button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
			</div>
		</div>
	</div>
</div>

<!-- Save / Rename Layout Profile Modal -->
<div class="modal fade" id="cockpitProfileModal" tabindex="-1" aria-labelledby="cockpitProfileModalLabel" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-sm">
		<div class="modal-content">
			<form id="cockpitProfileModalForm" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
				<div class="modal-header py-2 px-3">
					<h5 class="modal-title h6 fw-bold mb-0" id="cockpitProfileModalLabel">Save Layout Profile</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body p-3">
					<label for="cockpitProfileNameInput" class="form-label small text-muted mb-1">Profile Name</label>
					<input type="text" id="cockpitProfileNameInput" class="form-control form-control-sm" maxlength="40" placeholder="e.g. HF DX, CW, Satellite" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true" required>
					<div class="small text-muted mt-1">Stored in your Cloudlog account across all devices.</div>
				</div>
				<div class="modal-footer py-2 px-3">
					<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
					<button type="submit" class="btn btn-sm btn-primary" id="cockpitProfileModalSubmitBtn">Save</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Widget Bank (mounted dynamically into Left/Right columns) -->
<div id="cockpitWidgetBank" class="d-none">

	<!-- 1. Radio Control Widget -->
	<div class="card cockpit-widget" data-widget-id="cat">
		<div class="card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-1">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Radio Control</span>
			</div>
			<div class="d-flex align-items-center gap-2">
				<select id="cockpitRadioSelect" class="form-select form-select-sm radios" style="width: auto; max-width: 170px;">
					<option value="0">None (Manual)</option>
					<?php foreach ($radios as $r) { ?>
						<option value="<?php echo (int) $r->id; ?>"><?php echo htmlspecialchars((string) $r->radio, ENT_QUOTES, 'UTF-8'); ?></option>
					<?php } ?>
				</select>
				<button type="button" id="cockpitRadioBandsBtn" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Configure quick bands for this radio">
					<i class="fas fa-sliders-h fa-xs me-1"></i>Bands
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<!-- Collapsible Per-Radio Quick Bands Picker -->
		<div id="cockpitRadioBandsPanel" class="border-bottom px-3 py-2 bg-body-tertiary d-none">
			<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
				<span class="small fw-semibold text-muted">Quick Bands (<span id="cockpitRadioBandsLabel">Selected Radio</span>)</span>
				<div class="btn-group btn-group-sm" role="group" aria-label="Radio band presets">
					<button type="button" class="btn btn-outline-secondary py-0 px-2 cockpit-rband-preset" data-preset="hf">HF</button>
					<button type="button" class="btn btn-outline-secondary py-0 px-2 cockpit-rband-preset" data-preset="vhf">VHF/UHF</button>
					<button type="button" class="btn btn-outline-secondary py-0 px-2 cockpit-rband-preset" data-preset="all">All</button>
				</div>
			</div>
			<div class="d-flex flex-wrap gap-2 small">
				<?php foreach (array('160m', '80m', '60m', '40m', '30m', '20m', '17m', '15m', '12m', '10m', '6m', '4m', '2m', '70cm', '23cm') as $rb) { ?>
					<label class="form-check form-check-inline mb-0">
						<input class="form-check-input cockpit-rband-toggle" type="checkbox" data-band="<?php echo $rb; ?>">
						<span class="form-check-label"><?php echo $rb; ?></span>
					</label>
				<?php } ?>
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
			<div id="cockpitQuickBandsWrap" class="mt-3 d-flex flex-wrap gap-1"></div>
		</div>
	</div>

	<!-- 2. Rotator Control Widget (Az & Az/El) -->
	<div class="card cockpit-widget" data-widget-id="rotator">
		<div class="card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-2">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Rotator</span>
				<span id="cockpitRotElBadge" class="badge text-bg-info d-none">Az/El</span>
			</div>
			<div class="d-flex align-items-center gap-2">
				<select id="cockpitRotatorSelect" class="form-select form-select-sm" style="width: auto; max-width: 170px;">
					<option value="0">None</option>
					<?php foreach ($rotators as $rot) { ?>
						<option value="<?php echo (int) $rot->id; ?>"><?php echo htmlspecialchars((string) ($rot->rotator ?? ($rot->name ?? ('Rotator #' . (int) $rot->id))), ENT_QUOTES, 'UTF-8'); ?></option>
					<?php } ?>
				</select>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div class="card-body py-3 px-3">
			<div class="d-flex align-items-center gap-3 mb-2">
				<svg id="cockpitRotCompassSvg" viewBox="0 0 110 110" style="width: 78px; height: 78px; flex-shrink: 0; cursor: pointer;" role="img" aria-label="Rotator Azimuth (click to point)" title="Click compass ring to point rotator">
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
				<div class="flex-grow-1 min-w-0">
					<div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-1">
						<div class="d-flex align-items-baseline gap-2">
							<span class="h4 mb-0 fw-bold" style="font-variant-numeric: tabular-nums;"><span id="cockpitRotAz">0</span>&deg;</span>
							<span id="cockpitRotElReadout" class="small fw-semibold text-info d-none" style="font-variant-numeric: tabular-nums;">El <span id="cockpitRotEl">0</span>&deg;</span>
						</div>
						<span id="cockpitRotTargetText" class="small text-muted">Target: &mdash;</span>
					</div>
					<div class="d-flex flex-wrap align-items-center gap-1 mb-2">
						<button type="button" id="cockpitTurnSpBtn" class="btn btn-sm btn-primary py-0 px-2" disabled>Turn SP</button>
						<button type="button" id="cockpitTurnLpBtn" class="btn btn-sm btn-outline-secondary py-0 px-2" disabled>LP</button>
					</div>
					<div class="input-group input-group-sm">
						<input type="number" id="cockpitManualAz" class="form-control" min="0" max="359" placeholder="Az&deg;" aria-label="Manual Azimuth">
						<input type="number" id="cockpitManualEl" class="form-control d-none" min="0" max="90" placeholder="El&deg;" aria-label="Manual Elevation">
						<button type="button" id="cockpitManualGoBtn" class="btn btn-outline-primary px-3">Go</button>
					</div>
				</div>
			</div>
			<div id="cockpitContinentPresets" class="row g-1"></div>
		</div>
	</div>

	<!-- 3. Live QSO Entry Widget -->
	<div class="card cockpit-widget" data-widget-id="qso">
		<div class="card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-1 text-nowrap">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">QSO Entry</span>
			</div>
			<div class="d-flex align-items-center gap-2 min-w-0">
				<span id="cockpitCallBadge" class="small text-muted text-truncate" style="max-width: 170px;"></span>
				<button type="button" id="cockpitFieldsBtn" class="btn btn-sm btn-outline-secondary py-0 px-2 text-nowrap flex-shrink-0" title="Choose QSO entry fields">
					<i class="fas fa-list-check me-1 fa-xs"></i>Fields
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1 flex-shrink-0"></span>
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
		<form id="cockpitQsoForm" class="card-body py-3 px-3" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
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
					<input type="text" class="form-control fw-bold text-uppercase" id="cockpitCallsign" name="callsign" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true" placeholder="Enter callsign" required>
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
					<input type="text" class="form-control form-control-sm" id="cockpitName" name="name" placeholder="Operator" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
				</div>
				<div class="col-sm-6 cockpit-opt-field d-none" data-qso-field="qth">
					<label for="cockpitQth" class="form-label small text-muted mb-1">QTH</label>
					<input type="text" class="form-control form-control-sm" id="cockpitQth" name="qth" placeholder="City / Location" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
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

	<!-- 4. Recent QSOs / Callbook / DXCC Summary Widget -->
	<div class="card cockpit-widget" data-widget-id="session">
		<div class="card-header pt-2 pb-0 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-1">
				<span class="cockpit-drag-handle pb-2" title="Drag to reorder">⋮⋮</span>
				<ul class="nav nav-tabs card-header-tabs cockpit-info-tabs mb-0" id="cockpitInfoTabs" role="tablist">
					<li class="nav-item" role="presentation">
						<button class="nav-link active" id="cockpitTabRecentBtn" data-bs-toggle="tab" data-bs-target="#cockpitPaneRecent" type="button" role="tab">
							Recent <span id="cockpitTimesWorkedBadge" class="badge text-bg-secondary ms-1 d-none">0</span>
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link" id="cockpitTabCallbookBtn" data-bs-toggle="tab" data-bs-target="#cockpitPaneCallbook" type="button" role="tab">
							Callbook
						</button>
					</li>
					<li class="nav-item" role="presentation">
						<button class="nav-link" id="cockpitTabDxccBtn" data-bs-toggle="tab" data-bs-target="#cockpitPaneDxcc" type="button" role="tab">
							DXCC Summary
						</button>
					</li>
				</ul>
			</div>
			<div class="d-flex align-items-center gap-2 pb-2">
				<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" hx-get="<?php echo site_url('cockpit/recent_qsos'); ?>" hx-target="#cockpitRecentBody" hx-swap="innerHTML" title="Refresh recent QSOs">
					<i class="fas fa-sync-alt fa-xs"></i>
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div class="tab-content">
			<div class="tab-pane fade show active" id="cockpitPaneRecent" role="tabpanel">
				<div id="cockpitPartialView" class="table-responsive d-none"></div>
				<div id="cockpitRecentBody">
					<?php $this->load->view('cockpit/recent_qsos', array('recent_qsos' => $recent_qsos, 'recent_qso_markers' => $recent_qso_markers)); ?>
				</div>
			</div>
			<div class="tab-pane fade p-3 small" id="cockpitPaneCallbook" role="tabpanel">
				<div id="cockpitCallbookContent" class="text-muted">Enter a callsign to load callbook details.</div>
			</div>
			<div class="tab-pane fade p-0 small" id="cockpitPaneDxcc" role="tabpanel">
				<div id="cockpitDxccSummaryContent" class="table-responsive text-muted p-2">Enter a callsign to view DXCC band/mode summary.</div>
			</div>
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
		<div class="cockpit-resize-bar" data-resize-key="map" data-resize-target="cockpitMap" data-resize-min="180" data-resize-max="800" title="Drag to resize Greyline Map height"></div>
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
				<label class="form-check form-check-inline mb-0 small" title="Automatically filter Live Spots &amp; Bandmap to match your active band and mode">
					<input type="checkbox" id="cockpitSpotsFollowRig" class="form-check-input">
					<span class="form-check-label">Follow Rig</span>
				</label>
				<label class="form-check form-check-inline mb-0 small">
					<input type="checkbox" id="cockpitNeededOnly" class="form-check-input">
					<span class="form-check-label">Needed</span>
				</label>
				<label class="form-check form-check-inline mb-0 small">
					<input type="checkbox" id="cockpitHideRbn" class="form-check-input">
					<span class="form-check-label">Hide RBN</span>
				</label>
				<select id="cockpitSpotBand" class="form-select form-select-sm" style="width: auto;" aria-label="Filter spots by band">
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
				<select id="cockpitSpotMode" class="form-select form-select-sm" style="width: auto;" aria-label="Filter spots by mode">
					<option value="all">All Modes</option>
					<option value="cw">CW</option>
					<option value="ssb">SSB / Phone</option>
					<option value="digi">Digital</option>
				</select>
				<button type="button" id="cockpitRefreshSpotsBtn" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Refresh POTA/SOTA spots">
					<i class="fas fa-sync-alt fa-xs"></i>
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div class="cockpit-spots-wrap" id="cockpitSpotsWrap">
			<table class="table table-sm table-hover align-middle mb-0">
				<thead>
					<tr class="small text-muted">
						<th class="ps-3">Age</th>
						<th>Callsign</th>
						<th>Freq / Mode</th>
						<th>Need / Ref</th>
						<th class="d-none d-md-table-cell cockpit-spot-path-col">Entity / Path</th>
						<th class="pe-3 text-end">Action</th>
					</tr>
				</thead>
				<tbody id="cockpitSpotsBody" class="small">
					<tr><td colspan="6" class="text-center text-muted py-4">Connecting to DX Cluster &amp; loading POTA/SOTA spots&hellip;</td></tr>
				</tbody>
			</table>
		</div>
		<div class="cockpit-resize-bar" data-resize-key="spots" data-resize-target="cockpitSpotsWrap" data-resize-min="200" data-resize-max="1200" title="Drag to resize Live Spots height"></div>
	</div>

	<!-- 7. Bandmap Widget -->
	<div class="card cockpit-widget" data-widget-id="bandmap">
		<div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-2">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Bandmap</span>
				<span id="cockpitBmCount" class="small text-muted">0</span>
			</div>
			<div class="d-flex flex-wrap align-items-center gap-1">
				<select id="cockpitBmBand" class="form-select form-select-sm" style="width: auto;">
					<option value="160m">160m</option>
					<option value="80m">80m</option>
					<option value="60m">60m</option>
					<option value="40m">40m</option>
					<option value="30m">30m</option>
					<option value="20m" selected>20m</option>
					<option value="17m">17m</option>
					<option value="15m">15m</option>
					<option value="12m">12m</option>
					<option value="10m">10m</option>
					<option value="6m">6m</option>
					<option value="2m">2m</option>
				</select>
				<div class="btn-group btn-group-sm" role="group" aria-label="Bandmap zoom">
					<button type="button" id="cockpitBmZoomOut" class="btn btn-outline-secondary py-0 px-2" title="Zoom out">&minus;</button>
					<button type="button" id="cockpitBmZoomIn" class="btn btn-outline-secondary py-0 px-2" title="Zoom in">+</button>
				</div>
				<button type="button" id="cockpitBmFullHeightBtn" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Fit Bandmap to browser window height">
					<i class="fas fa-arrows-alt-v fa-xs"></i>
				</button>
				<a href="<?php echo site_url('dxcluster/bandmap'); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Open full standalone Bandmap">
					<i class="fas fa-external-link-alt fa-xs"></i>
				</a>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div class="cockpit-bm-display" id="cockpitBmDisplay">
			<div class="cockpit-bm-scale" id="cockpitBmScale"></div>
			<div class="cockpit-bm-canvas" id="cockpitBmCanvas"></div>
		</div>
		<div class="cockpit-resize-bar" data-resize-key="bandmap" data-resize-target="cockpitBmDisplay" data-resize-min="260" data-resize-max="1400" title="Drag to resize Bandmap height"></div>
		<div class="card-footer py-1 px-2 d-flex flex-wrap align-items-center justify-content-between gap-2 small text-muted">
			<div class="d-flex flex-wrap align-items-center gap-2">
				<span><span class="cockpit-bm-swatch" style="background:#f59e0b;"></span> New DXCC</span>
				<span><span class="cockpit-bm-swatch" style="background:#198754;"></span> New Band</span>
				<span><span class="cockpit-bm-swatch" style="background:#3b82f6;"></span> POTA/SOTA</span>
				<span><span class="cockpit-bm-swatch" style="background:#8c96a0;"></span> Worked</span>
			</div>
			<label class="form-check form-check-inline mb-0 small">
				<input type="checkbox" id="cockpitBmFollowRig" class="form-check-input" checked>
				<span class="form-check-label">Follow VFO</span>
			</label>
		</div>
	</div>

	<!-- 8. CW Keyer & Macros Widget -->
	<?php
	$cw_winkey_on = (bool) $this->session->userdata('isWinkeyEnabled');
	$cw_ws_on = $cw_winkey_on && (bool) $this->session->userdata('isWinkeyWebsocketEnabled');
	$cw_serial_on = $cw_winkey_on && !$cw_ws_on;
	?>
	<div <?php if ($cw_winkey_on) { ?>id="winkey"<?php } ?> class="card cockpit-widget<?php echo $cw_winkey_on ? ' winkey-settings' : ''; ?>" data-widget-id="cw">
		<div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
			<div class="d-flex flex-wrap align-items-center gap-2">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">CW Keyer &amp; Macros</span>
				<?php if ($cw_ws_on) { ?>
					<span id="cwRadioLabel" class="badge text-bg-secondary">No radio selected</span>
					<span id="cw_socket_status" class="badge text-bg-danger">Disconnected</span>
				<?php } ?>
			</div>
			<div class="d-flex flex-wrap align-items-center gap-1">
				<?php if ($cw_ws_on) { ?>
					<button type="button" id="toggleLogButton" onclick="window.toggleMessageLog()" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Toggle Message Log">
						<i class="fas fa-list fa-xs"></i>
					</button>
					<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2"
						hx-get="<?php echo site_url('qso/winkeysettings'); ?>"
						hx-target="#modals-here"
						hx-trigger="click"
						_="on htmx:afterOnLoad wait 10ms then add .show to #modal then add .show to #modal-backdrop"
						title="Edit CW Macros"><i class="fas fa-keyboard fa-xs me-1"></i>Macros</button>
					<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="window.openWinkeyRelaySettings()" title="CW Relay Settings">
						<i class="fas fa-network-wired fa-xs me-1"></i>Relay
					</button>
				<?php } elseif ($cw_serial_on) { ?>
					<button type="button" id="connectButton" class="btn btn-sm btn-primary py-0 px-2">Connect</button>
					<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2"
						hx-get="<?php echo site_url('qso/winkeysettings'); ?>"
						hx-target="#modals-here"
						hx-trigger="click"
						_="on htmx:afterOnLoad wait 10ms then add .show to #modal then add .show to #modal-backdrop"
						title="Edit CW Macros"><i class="fas fa-cog fa-xs me-1"></i>Macros</button>
				<?php } else { ?>
					<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2"
						hx-get="<?php echo site_url('qso/winkeysettings'); ?>"
						hx-target="#modals-here"
						hx-trigger="click"
						_="on htmx:afterOnLoad wait 10ms then add .show to #modal then add .show to #modal-backdrop"
						title="Edit CW Macros"><i class="fas fa-keyboard fa-xs me-1"></i>Macros</button>
				<?php } ?>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>

		<div id="modals-here"></div>

		<?php if ($cw_ws_on) { ?>
			<div class="modal fade" id="winkeyRelaySettingsModal" tabindex="-1" aria-labelledby="winkeyRelaySettingsLabel" aria-hidden="true">
				<div class="modal-dialog modal-dialog-centered">
					<div class="modal-content">
						<div class="modal-header">
							<h5 class="modal-title" id="winkeyRelaySettingsLabel">CW Relay Settings</h5>
							<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
						</div>
						<div class="modal-body">
							<form onsubmit="return false;" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
								<div class="form-check form-switch mb-3">
									<input class="form-check-input" type="checkbox" id="winkeyRelayEnabled">
									<label class="form-check-label" for="winkeyRelayEnabled">Use Relay Server</label>
								</div>
								<div class="mb-3">
									<label for="winkeyRelayUrl" class="form-label">Relay WebSocket URL</label>
									<input type="text" class="form-control" id="winkeyRelayUrl" placeholder="wss://relay.cloudlog.org/" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
								</div>
								<div class="mb-3">
									<label for="winkeyRelayToken" class="form-label">Relay Token</label>
									<input type="text" class="form-control" id="winkeyRelayToken" style="-webkit-text-security: disc;" autocomplete="off" spellcheck="false" data-bwignore="true" data-1p-ignore="true" data-lpignore="true" placeholder="Shared secret (min 8 chars)">
								</div>
								<div class="mb-2">
									<label for="winkeyRelayRoom" class="form-label">Relay Room</label>
									<input type="text" class="form-control" id="winkeyRelayRoom" placeholder="cw_room" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
								</div>
								<small class="text-muted">Relay settings are stored in your user account and follow your login across devices.</small>
							</form>
						</div>
						<div class="modal-footer">
							<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
							<button type="button" class="btn btn-primary" id="saveWinkeyRelaySettings">Save</button>
						</div>
					</div>
				</div>
			</div>
		<?php } ?>

		<?php if ($cw_winkey_on) { ?>
			<div id="winkey_buttons" class="card-body py-3 px-3">
				<div class="d-flex flex-wrap gap-1 mb-3" role="group" aria-label="CW Function Keys">
					<button type="button" id="morsekey_func1" onclick="<?php echo $cw_ws_on ? 'window.morsekey_func1()' : 'morsekey_func1()'; ?>" class="btn btn-sm btn-warning fw-semibold">F1</button>
					<button type="button" id="morsekey_func2" onclick="<?php echo $cw_ws_on ? 'window.morsekey_func2()' : 'morsekey_func2()'; ?>" class="btn btn-sm btn-warning fw-semibold">F2</button>
					<button type="button" id="morsekey_func3" onclick="<?php echo $cw_ws_on ? 'window.morsekey_func3()' : 'morsekey_func3()'; ?>" class="btn btn-sm btn-warning fw-semibold">F3</button>
					<button type="button" id="morsekey_func4" onclick="<?php echo $cw_ws_on ? 'window.morsekey_func4()' : 'morsekey_func4()'; ?>" class="btn btn-sm btn-warning fw-semibold">F4</button>
					<button type="button" id="morsekey_func5" onclick="<?php echo $cw_ws_on ? 'window.morsekey_func5()' : 'morsekey_func5()'; ?>" class="btn btn-sm btn-warning fw-semibold">F5</button>
				</div>

				<?php if ($cw_ws_on) { ?>
					<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 small">
						<div class="d-flex align-items-center gap-2">
							<span class="fw-semibold text-muted">Speed:</span>
							<div class="btn-group btn-group-sm" role="group" aria-label="Speed Control">
								<button id="cwSpeedDown" onclick="window.adjustCwSpeed(-1)" class="btn btn-outline-secondary py-0 px-2" type="button">&minus;</button>
								<button id="cwSpeedUp" onclick="window.adjustCwSpeed(1)" class="btn btn-outline-secondary py-0 px-2" type="button">+</button>
							</div>
							<span id="cwSpeedDisplay" class="badge text-bg-info">-- WPM</span>
						</div>
						<div class="d-flex align-items-center gap-2">
							<div class="form-check form-switch mb-0">
								<input class="form-check-input" type="checkbox" id="cwSidetoneEnabled">
								<label class="form-check-label" for="cwSidetoneEnabled">Sidetone</label>
							</div>
							<span id="cwSidetoneStatus" class="badge text-bg-secondary">Off</span>
						</div>
					</div>
				<?php } else { ?>
					<div class="d-flex align-items-center gap-2 mb-2 small">
						<div class="form-check form-switch mb-0">
							<input class="form-check-input" type="checkbox" id="cwSidetoneEnabled">
							<label class="form-check-label" for="cwSidetoneEnabled">Speaker Sidetone</label>
						</div>
						<span id="cwSidetoneStatus" class="badge text-bg-secondary">Off</span>
					</div>
				<?php } ?>

				<div class="row g-2 mb-3 small align-items-center">
					<div class="col-6 d-flex align-items-center gap-1">
						<label for="cwSidetoneFrequency" class="mb-0 text-muted text-nowrap">Tone</label>
						<input id="cwSidetoneFrequency" type="range" class="form-range flex-grow-1" min="300" max="1000" step="10">
						<span id="cwSidetoneFrequencyValue" class="badge text-bg-secondary text-nowrap">600 Hz</span>
					</div>
					<div class="col-6 d-flex align-items-center gap-1">
						<label for="cwSidetoneVolume" class="mb-0 text-muted text-nowrap">Vol</label>
						<input id="cwSidetoneVolume" type="range" class="form-range flex-grow-1" min="0.01" max="0.2" step="0.01">
						<span id="cwSidetoneVolumeValue" class="badge text-bg-secondary text-nowrap">5%</span>
					</div>
				</div>

				<div class="input-group input-group-sm">
					<input id="sendText" type="text" class="form-control" placeholder="Type CW message to send..." aria-label="CW Message" autocomplete="off" data-bwignore="true" data-1p-ignore="true" data-lpignore="true">
					<button onclick="<?php echo $cw_ws_on ? 'window.sendMyMessage()' : 'sendMyMessage()'; ?>" id="sendButton" type="button" class="btn btn-success">Send</button>
				</div>

				<?php if ($cw_ws_on) { ?>
					<div id="messageLogContainer" class="mt-2" style="display: none;">
						<label for="messageLog" class="form-label small fw-semibold mb-1">Message Log</label>
						<textarea id="messageLog" class="form-control form-control-sm" rows="3" readonly placeholder="WebSocket messages will appear here..."></textarea>
					</div>
				<?php } ?>
			</div>
		<?php } else { ?>
			<div class="card-body py-3 px-3 small text-muted">
				<div class="mb-2">Enable <strong>Winkey</strong> or <strong>CW WebSockets</strong> in your Cloudlog user account to key CW directly from the Cockpit.</div>
				<a href="<?php echo site_url('user/edit/' . (int) $this->session->userdata('user_id')); ?>" class="btn btn-sm btn-outline-primary">
					<i class="fas fa-user-cog me-1"></i>Account Settings
				</a>
			</div>
		<?php } ?>
	</div>

	<!-- 9. Remote Audio Widget -->
	<?php $remote_audio_on = (bool) $this->session->userdata('isRemoteOperationEnabled'); ?>
	<div <?php if ($remote_audio_on) { ?>id="remote_operation"<?php } ?> class="card cockpit-widget<?php echo $remote_audio_on ? ' remote-operation-settings' : ''; ?>" data-widget-id="remote_audio">
		<div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
			<div class="d-flex flex-wrap align-items-center gap-2">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Remote Audio</span>
				<?php if ($remote_audio_on) { ?>
					<span id="remote_operation_status" class="badge text-bg-secondary">Status: Disconnected</span>
					<span class="badge text-bg-danger"><?php echo lang('admin_experimental'); ?></span>
				<?php } ?>
			</div>
			<div class="d-flex flex-wrap align-items-center gap-1">
				<?php if ($remote_audio_on) { ?>
					<button type="button" class="btn btn-sm btn-primary py-0 px-2" id="remoteOperationConnectButton">Connect</button>
					<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2"
						id="remoteOperationSettingsButton"
						hx-get="<?php echo site_url('qso/remoteoperationsettings'); ?>"
						hx-target="#remote-modals-here"
						hx-trigger="click"
						_="on htmx:afterOnLoad wait 10ms then add .show to #modal then add .show to #modal-backdrop"><i class="fas fa-sliders-h fa-xs me-1"></i>Settings</button>
				<?php } ?>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>

		<?php if ($remote_audio_on) { ?>
			<audio id="remoteOperationRx" autoplay playsinline style="display:none;"></audio>
			<div id="remote-modals-here"></div>
			<div class="card-body py-2 px-3 small">
				<div id="remoteOperationDeviceWarning" class="alert alert-warning py-1 px-2 small mb-2 d-none" role="alert"></div>
				<div class="row g-2 align-items-center mb-2">
					<div class="col-6">
						<div class="text-muted mb-1" style="font-size: 0.78rem;">Mic level</div>
						<div class="progress" style="height: 14px;" role="progressbar" aria-label="Remote operation microphone level" aria-valuemin="0" aria-valuemax="100">
							<div id="remoteOperationMicLevel" class="progress-bar bg-primary" style="width: 0%">0%</div>
						</div>
					</div>
					<div class="col-6">
						<div class="text-muted mb-1" style="font-size: 0.78rem;">Receive level</div>
						<div class="progress" style="height: 14px;" role="progressbar" aria-label="Remote operation receive level" aria-valuemin="0" aria-valuemax="100">
							<div id="remoteOperationRxLevel" class="progress-bar bg-success" style="width: 0%">0%</div>
						</div>
					</div>
				</div>
				<div class="row g-2 align-items-center mb-2">
					<div class="col-12 col-sm-6">
						<label for="remoteOperationPlaybackVolume" class="form-label text-muted mb-0" style="font-size: 0.78rem;">Playback volume</label>
						<input id="remoteOperationPlaybackVolume" type="range" class="form-range" min="0" max="100" step="1" value="50">
					</div>
					<div class="col-12 col-sm-6 d-flex flex-wrap align-items-center gap-3">
						<div class="form-check mb-0">
							<input class="form-check-input" type="checkbox" id="remoteOperationMicMuteToggle" checked>
							<label class="form-check-label" for="remoteOperationMicMuteToggle">Mute mic</label>
						</div>
						<div class="form-check mb-0">
							<input class="form-check-input" type="checkbox" id="remoteOperationMuteToggle">
							<label class="form-check-label" for="remoteOperationMuteToggle">Mute RX</label>
						</div>
						<button type="button" id="remoteOperationEnableAudioButton" class="btn btn-sm btn-outline-warning py-0 px-2 d-none">Enable Audio</button>
					</div>
				</div>
				<div id="remoteOperationAudioUnlockHint" class="small text-warning mb-1 d-none"></div>
				<div id="remoteOperationQuickDiagnostics" class="text-muted" style="font-size: 0.75rem;">State: Disconnected | speaker: default | inbound packets: 0 | jitter: n/a | reconnects: 0</div>
			</div>
		<?php } else { ?>
			<div class="card-body py-3 px-3 small text-muted">
				<div class="mb-2">Enable <strong>Remote Operation</strong> in your Cloudlog user account to use the browser-based shack audio bridge.</div>
				<a href="<?php echo site_url('user/edit/' . (int) $this->session->userdata('user_id')); ?>" class="btn btn-sm btn-outline-primary">
					<i class="fas fa-user-cog me-1"></i>Account Settings
				</a>
			</div>
		<?php } ?>
	</div>

	<!-- 10. Solar & Propagation Widget -->
	<div class="card cockpit-widget" data-widget-id="solar">
		<div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
			<div class="d-flex align-items-center gap-2">
				<span class="cockpit-drag-handle" title="Drag to reorder">⋮⋮</span>
				<span class="fw-semibold">Solar &amp; Propagation</span>
				<span id="cockpitSolarDayBadge" class="badge text-bg-light border text-body d-none"></span>
			</div>
			<div class="d-flex align-items-center gap-2">
				<span id="cockpitSolarGrid" class="small text-muted"><?php echo htmlspecialchars($station_grid ?: 'IO91', ENT_QUOTES, 'UTF-8'); ?></span>
				<select id="cockpitSolarBandView" class="form-select form-select-sm" style="width: auto;" aria-label="Solar band display mode">
					<option value="all">All Bands</option>
					<option value="active">Active Band</option>
					<option value="none">Indices Only</option>
				</select>
				<button type="button" id="cockpitRefreshSolarBtn" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Refresh solar &amp; band conditions">
					<i class="fas fa-sync-alt fa-xs"></i>
				</button>
				<span class="cockpit-move-btns d-none align-items-center gap-1"></span>
			</div>
		</div>
		<div id="cockpitSolarBody" class="card-body py-2 px-3 small">
			<div class="text-muted py-2 text-center">Loading solar indices &amp; HF band conditions&hellip;</div>
		</div>
	</div>

</div>

<script>
var my_call = <?php echo json_encode($station_callsign); ?>;
var my_gridsquare = <?php echo json_encode($station_grid); ?>;
window.cloudlogCockpitConfig = <?php echo json_encode(array(
	'stationId' => (int) $station_id,
	'stationCallsign' => $station_callsign,
	'stationGrid' => $station_grid,
	'homeLat' => $home_lat,
	'homeLng' => $home_lng,
	'unitLabel' => $unit_label,
	'savedLayout' => $saved_layout,
	'savedProfiles' => $saved_profiles,
	'isWinkeyEnabled' => $cw_winkey_on,
	'isRemoteOperationEnabled' => $remote_audio_on,
	'tileServer' => $this->optionslib->get_option('option_map_tile_server'),
	'tileAttribution' => $this->optionslib->get_option('option_map_tile_server_copyright'),
	'urls' => array(
		'hardware' => site_url('cockpit/hardware_json'),
		'spots' => site_url('cockpit/spots_json'),
		'solar' => site_url('cockpit/solar_json'),
		'recentQsos' => site_url('cockpit/recent_qsos'),
		'saveLayout' => site_url('cockpit/save_layout'),
		'saveProfiles' => site_url('cockpit/save_profiles'),
		'switchStation' => site_url('cockpit/switch_station'),
		'saveQso' => site_url('qso/saveqso'),
		'qsy' => site_url('dxcluster/qsy'),
		'checkWorked' => site_url('dxcluster/check_worked'),
		'dxcWs' => 'wss://dxc.cloudlog.org',
		'rotatorPoint' => site_url('rotator/point'),
		'callLookupBase' => site_url('logbook/json'),
		'dxccSummary' => site_url('lookup/search'),
	),
	'showProfileImage' => (bool) $this->session->userdata('user_show_profile_image'),
)); ?>;
</script>
<?php if ($remote_audio_on) { ?>
<script defer src="<?php echo base_url(); ?>assets/js/remote-operation.js?v=<?php echo @filemtime(FCPATH . 'assets/js/remote-operation.js'); ?>"></script>
<?php } ?>
<?php if ($cw_winkey_on) { ?>
<script defer src="<?php echo base_url(); ?>assets/js/cw-sidetone.js?v=<?php echo @filemtime(FCPATH . 'assets/js/cw-sidetone.js'); ?>"></script>
<script defer src="<?php echo base_url(); ?>assets/js/cw-macros.js?v=<?php echo @filemtime(FCPATH . 'assets/js/cw-macros.js'); ?>"></script>
<?php if ($cw_ws_on) { ?>
<script defer src="<?php echo base_url(); ?>assets/js/cw-websocket.js?v=<?php echo @filemtime(FCPATH . 'assets/js/cw-websocket.js'); ?>"></script>
<?php } else { ?>
<script defer src="<?php echo base_url(); ?>assets/js/winkey.js?v=<?php echo @filemtime(FCPATH . 'assets/js/winkey.js'); ?>"></script>
<?php } ?>
<?php } ?>
<script defer src="<?php echo base_url(); ?>assets/js/dxcluster-utils.js?v=<?php echo @filemtime(FCPATH . 'assets/js/dxcluster-utils.js'); ?>"></script>
<script defer src="<?php echo base_url(); ?>assets/js/sections/cockpit.js?v=<?php echo @filemtime(FCPATH . 'assets/js/sections/cockpit.js'); ?>"></script>
