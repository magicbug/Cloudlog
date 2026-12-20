<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
$rotator_rows = isset($rotators) ? $rotators : array();
$rotator_context = isset($rotator_ui_context) ? $rotator_ui_context : 'qso';
$has_rotators = !empty($rotator_rows);
$show_header_beam = ($rotator_context !== 'qso');
if (!$has_rotators) {
	return;
}
?>
<div class="rotator-point-pill d-flex align-items-center gap-1 px-2 py-1" data-rotator-context="<?php echo htmlspecialchars($rotator_context, ENT_QUOTES, 'UTF-8'); ?>">
	<i class="fas fa-compass text-primary" title="Rotator"></i>
	<select class="form-select form-select-sm rotator-inline-select" id="rotator-select" aria-label="Rotator">
		<?php foreach ($rotator_rows as $row) { ?>
			<option value="<?php echo (int) $row->id; ?>"><?php echo htmlspecialchars($row->rotator, ENT_QUOTES, 'UTF-8'); ?></option>
		<?php } ?>
	</select>
	<span class="rotator-pill-sep">|</span>
	<span id="rotator-az-readout" class="font-monospace fw-bold small px-1" title="Current azimuth">&mdash;</span>
	<?php if ($show_header_beam) { ?>
	<button type="button" class="btn btn-sm btn-outline-primary" id="rotator-beam-btn" title="Beam to the station grid, or DXCC if no grid is known">
		<i class="fas fa-location-arrow me-1"></i>Beam
	</button>
	<?php } ?>
	<button type="button" class="btn btn-sm btn-outline-secondary" id="rotator-compass-btn" title="Open rotator compass">
		<i class="fas fa-compass me-1"></i>Compass
	</button>
</div>
<script>
	window.cloudlogRotators = <?php echo json_encode(array_map(function ($row) {
		return array('id' => (int) $row->id, 'rotator' => $row->rotator);
	}, $rotator_rows)); ?>;
	window.cloudlogRotatorContext = <?php echo json_encode($rotator_context); ?>;
</script>
