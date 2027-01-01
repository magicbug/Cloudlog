<?php if (!defined('BASEPATH')) exit('No direct script access allowed'); ?>
<?php
$rows = (!empty($recent_qsos) && is_object($recent_qsos) && $recent_qsos->num_rows() > 0) ? $recent_qsos->result() : array();
?>
<?php if (empty($rows)) { ?>
	<div class="p-3 text-center text-muted small">No QSOs logged yet in this logbook.</div>
<?php } else { ?>
	<div class="table-responsive">
		<table class="table table-sm table-hover align-middle mb-0">
			<tbody class="small">
				<?php foreach ($rows as $row) {
					$ts = strtotime((string) $row->COL_TIME_ON);
					$mode_disp = !empty($row->COL_SUBMODE) ? $row->COL_SUBMODE : $row->COL_MODE;
					$band_disp = !empty($row->COL_SAT_NAME) ? $row->COL_SAT_NAME : $row->COL_BAND;
				?>
					<tr>
						<td class="ps-3 text-muted text-nowrap"><?php echo $ts ? date('H:i', $ts) . 'Z' : '—'; ?></td>
						<td class="text-nowrap">
							<a href="javascript:displayQso(<?php echo (int) $row->COL_PRIMARY_KEY; ?>)" class="fw-bold text-decoration-none">
								<?php echo str_replace('0', '&Oslash;', htmlspecialchars(strtoupper((string) $row->COL_CALL), ENT_QUOTES, 'UTF-8')); ?>
							</a>
						</td>
						<td class="text-nowrap"><span class="badge text-bg-light border text-body"><?php echo htmlspecialchars((string) $band_disp, ENT_QUOTES, 'UTF-8'); ?></span></td>
						<td class="text-nowrap text-muted"><?php echo htmlspecialchars((string) $mode_disp, ENT_QUOTES, 'UTF-8'); ?></td>
						<td class="pe-3 text-end text-muted text-nowrap"><?php echo htmlspecialchars((string) $row->COL_RST_SENT . '/' . (string) $row->COL_RST_RCVD, ENT_QUOTES, 'UTF-8'); ?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
<?php } ?>
<script type="application/json" id="cockpitRecentQsoMarkers"><?php echo json_encode(isset($recent_qso_markers) && is_array($recent_qso_markers) ? $recent_qso_markers : array()); ?></script>
