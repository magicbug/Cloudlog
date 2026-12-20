<?php
$compass_theme = ($this->optionslib->get_theme() === 'darkly') ? 'dark' : 'light';
$rotator_rows = isset($rotators) ? $rotators : array();
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo $compass_theme; ?>">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Rotator Compass - Cloudlog</title>
	<link rel="icon" href="<?php echo base_url(); ?>favicon.ico">
	<style>
		:root {
			color-scheme: light;
			--rc-bg: #f4f6f9;
			--rc-surface: #ffffff;
			--rc-border: rgba(15, 23, 42, 0.12);
			--rc-text: #0f172a;
			--rc-muted: #64748b;
			--rc-accent: #0d6efd;
			--rc-current: #0d6efd;
			--rc-target: #d97706;
			--rc-preview: #198754;
			--rc-ring: #e2e8f0;
			--rc-face: #f8fafc;
		}
		[data-theme="dark"] {
			color-scheme: dark;
			--rc-bg: #1c1c1c;
			--rc-surface: #252525;
			--rc-border: rgba(255, 255, 255, 0.14);
			--rc-text: #f1f3f5;
			--rc-muted: #adb5bd;
			--rc-accent: #7ab3ef;
			--rc-current: #7ab3ef;
			--rc-target: #f59e0b;
			--rc-preview: #00bc8c;
			--rc-ring: #3a3f46;
			--rc-face: #1e1e1e;
		}
		* { box-sizing: border-box; }
		body {
			margin: 0;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
			background: var(--rc-bg);
			color: var(--rc-text);
			min-height: 100vh;
		}
		.rc-shell {
			min-height: 100vh;
			display: flex;
			flex-direction: column;
			padding: 12px;
			gap: 10px;
		}
		.rc-header, .rc-panel {
			background: var(--rc-surface);
			border: 1px solid var(--rc-border);
			border-radius: 10px;
			padding: 10px 12px;
		}
		.rc-header {
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 8px;
		}
		.rc-brand {
			display: flex;
			align-items: center;
			gap: 8px;
			font-weight: 700;
		}
		.rc-brand img { height: 22px; }
		.rc-muted { color: var(--rc-muted); font-size: 12px; }
		.rc-row {
			display: flex;
			align-items: center;
			gap: 8px;
			flex-wrap: wrap;
		}
		label { font-size: 12px; color: var(--rc-muted); }
		select, input[type="number"] {
			background: var(--rc-face);
			color: var(--rc-text);
			border: 1px solid var(--rc-border);
			border-radius: 6px;
			padding: 4px 8px;
			font: inherit;
		}
		select { min-width: 140px; }
		input[type="number"] { width: 78px; }
		button {
			border: 1px solid var(--rc-border);
			background: var(--rc-face);
			color: var(--rc-text);
			border-radius: 6px;
			padding: 5px 10px;
			cursor: pointer;
			font: inherit;
		}
		button.primary {
			background: var(--rc-accent);
			border-color: var(--rc-accent);
			color: #fff;
		}
		button:disabled { opacity: 0.5; cursor: default; }
		.rc-compass-wrap {
			display: flex;
			justify-content: center;
			padding: 6px 0 2px;
		}
		#compass {
			width: min(340px, 86vw);
			height: min(340px, 86vw);
			cursor: crosshair;
			touch-action: none;
			user-select: none;
		}
		.rc-readouts {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 8px;
		}
		.rc-stat {
			background: var(--rc-face);
			border: 1px solid var(--rc-border);
			border-radius: 8px;
			padding: 8px 10px;
		}
		.rc-stat strong {
			display: block;
			font-variant-numeric: tabular-nums;
			font-size: 1.15rem;
		}
		.rc-legend {
			display: flex;
			gap: 12px;
			flex-wrap: wrap;
			font-size: 12px;
			color: var(--rc-muted);
		}
		.swatch {
			display: inline-block;
			width: 10px;
			height: 10px;
			border-radius: 50%;
			margin-right: 4px;
		}
		.rc-status {
			min-height: 1.2em;
			font-size: 12px;
		}
		.rc-status.error { color: #dc3545; }
		.rc-status.ok { color: #198754; }
	</style>
</head>
<body>
	<div class="rc-shell">
		<div class="rc-header">
			<div class="rc-brand">
				<img src="<?php echo base_url(); ?>CloudLog_logo.png" alt="Cloudlog">
				<span>Compass</span>
			</div>
			<div class="rc-muted" id="rc-target-label">Waiting for QSO or Contest</div>
		</div>

		<div class="rc-panel">
			<div class="rc-row">
				<label for="rc-rotator">Rotator</label>
				<select id="rc-rotator" <?php echo empty($rotator_rows) ? 'disabled' : ''; ?>>
					<?php if (empty($rotator_rows)) { ?>
						<option value="">No rotator</option>
					<?php } else { ?>
						<?php foreach ($rotator_rows as $row) { ?>
							<option value="<?php echo (int) $row->id; ?>"><?php echo htmlspecialchars($row->rotator, ENT_QUOTES, 'UTF-8'); ?></option>
						<?php } ?>
					<?php } ?>
				</select>
				<button type="button" class="primary" id="rc-beam" <?php echo empty($rotator_rows) ? 'disabled' : ''; ?>>Beam</button>
				<button type="button" id="rc-longpath" <?php echo empty($rotator_rows) ? 'disabled' : ''; ?>>Long path</button>
			</div>
		</div>

		<div class="rc-panel">
			<div class="rc-compass-wrap">
				<svg id="compass" viewBox="0 0 320 320" role="img" aria-label="Rotator compass. Click to point.">
					<circle cx="160" cy="160" r="148" fill="var(--rc-face)" stroke="var(--rc-ring)" stroke-width="2"></circle>
					<circle cx="160" cy="160" r="118" fill="none" stroke="var(--rc-ring)" stroke-width="1"></circle>
					<g id="rc-ticks"></g>
					<text x="160" y="28" text-anchor="middle" fill="var(--rc-text)" font-size="14" font-weight="700">N</text>
					<text x="292" y="165" text-anchor="middle" fill="var(--rc-text)" font-size="14" font-weight="700">E</text>
					<text x="160" y="304" text-anchor="middle" fill="var(--rc-text)" font-size="14" font-weight="700">S</text>
					<text x="28" y="165" text-anchor="middle" fill="var(--rc-text)" font-size="14" font-weight="700">W</text>
					<line id="rc-target-needle" x1="160" y1="160" x2="160" y2="52" stroke="var(--rc-target)" stroke-width="3" stroke-linecap="round" visibility="hidden"></line>
					<line id="rc-preview-needle" x1="160" y1="160" x2="160" y2="46" stroke="var(--rc-preview)" stroke-width="2" stroke-dasharray="5 4" stroke-linecap="round" visibility="hidden"></line>
					<line id="rc-current-needle" x1="160" y1="160" x2="160" y2="42" stroke="var(--rc-current)" stroke-width="4" stroke-linecap="round"></line>
					<circle cx="160" cy="160" r="7" fill="var(--rc-text)"></circle>
				</svg>
			</div>
			<div class="rc-legend">
				<span><i class="swatch" style="background:var(--rc-current)"></i>Current</span>
				<span><i class="swatch" style="background:var(--rc-target)"></i>Target</span>
				<span><i class="swatch" style="background:var(--rc-preview)"></i>Click heading</span>
			</div>
		</div>

		<div class="rc-readouts">
			<div class="rc-stat"><span class="rc-muted">Azimuth</span><strong id="rc-az">&mdash;</strong></div>
			<div class="rc-stat"><span class="rc-muted">Elevation</span><strong id="rc-el">&mdash;</strong></div>
			<div class="rc-stat"><span class="rc-muted">Target</span><strong id="rc-target">&mdash;</strong></div>
			<div class="rc-stat"><span class="rc-muted">Distance</span><strong id="rc-distance">&mdash;</strong></div>
		</div>

		<div class="rc-panel">
			<div class="rc-row">
				<label for="rc-heading">Point to</label>
				<input type="number" id="rc-heading" min="0" max="359" step="1" value="0">
				<button type="button" class="primary" id="rc-point" <?php echo empty($rotator_rows) ? 'disabled' : ''; ?>>Point</button>
			</div>
			<div class="rc-status rc-muted" id="rc-status">Click the compass dial to move the beam heading. Beam uses the gridsquare when known, otherwise the DXCC position.</div>
		</div>
	</div>

	<script>
		window.base_url = <?php echo json_encode(base_url()); ?>;
		window.cloudlogRotators = <?php echo json_encode(array_map(function ($row) {
			return array('id' => (int) $row->id, 'rotator' => $row->rotator);
		}, $rotator_rows)); ?>;
	</script>
	<script src="<?php echo base_url(); ?>assets/js/jquery-3.3.1.min.js"></script>
	<script src="<?php echo base_url(); ?>assets/js/sections/rotator-compass.js?<?php echo filemtime(FCPATH . 'assets/js/sections/rotator-compass.js'); ?>"></script>
</body>
</html>
