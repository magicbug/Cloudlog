<?php if (!defined('BASEPATH')) exit('No direct script access allowed'); ?>
<?php
$status_labels = array(
	'' => 'Not sent',
	'N' => 'Not sent',
	'M' => 'Modified (needs re-upload)',
	'Q' => 'Queued',
	'R' => 'Requested',
);
?>
<div class="modal-header">
	<div>
		<h5 class="modal-title mb-0">
			<i class="fas fa-clock text-warning me-2"></i><?php echo htmlspecialchars($service_name, ENT_QUOTES, 'UTF-8'); ?> — Pending Queue
		</h5>
		<div class="small text-muted"><?php echo number_format((int) $total_pending); ?> pending QSO<?php echo ((int) $total_pending === 1) ? '' : 's'; ?> in active logbook</div>
	</div>
	<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<div class="modal-body">
	<?php if ((int) $total_pending === 0) { ?>
		<div class="alert alert-success mb-0">
			<i class="fas fa-check-circle me-1"></i>No pending QSOs for <?php echo htmlspecialchars($service_name, ENT_QUOTES, 'UTF-8'); ?>!
		</div>
	<?php } else { ?>
		<!-- Breakdown by Station Profile -->
		<?php if (!empty($station_breakdown)) { ?>
			<div class="mb-3">
				<div class="small fw-semibold text-uppercase text-muted mb-2">Pending by Station Location</div>
				<div class="d-flex flex-wrap gap-2">
					<?php foreach ($station_breakdown as $sb) { ?>
						<span class="badge text-bg-light border text-body py-2 px-2">
							<strong><?php echo htmlspecialchars($sb['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
							<?php if ($sb['callsign'] !== '') { ?>
								<span class="text-muted">(<?php echo str_replace('0', '&Oslash;', htmlspecialchars($sb['callsign'], ENT_QUOTES, 'UTF-8')); ?>)</span>
							<?php } ?>
							: <span class="text-warning fw-bold"><?php echo number_format((int) $sb['count']); ?></span>
						</span>
					<?php } ?>
				</div>
			</div>
		<?php } ?>

		<!-- Recent Pending QSOs Table -->
		<div class="d-flex align-items-center justify-content-between mb-2">
			<span class="small fw-semibold text-uppercase text-muted">
				Most Recent Pending QSOs <?php echo ((int) $total_pending > count($pending_qsos)) ? ('(showing ' . count($pending_qsos) . ' of ' . number_format((int) $total_pending) . ')') : ''; ?>
			</span>
			<span class="small text-muted">Click a callsign to inspect</span>
		</div>

		<div class="table-responsive" style="max-height: 380px; overflow-y: auto;">
			<table class="table table-sm table-hover align-middle mb-0">
				<thead>
					<tr class="small text-muted">
						<th>Date / UTC</th>
						<th>Callsign</th>
						<th>Band / Sat</th>
						<th>Mode</th>
						<th>Station</th>
						<th>Status</th>
					</tr>
				</thead>
				<tbody class="small">
					<?php foreach ($pending_qsos as $q) {
						$ts = strtotime((string) $q->COL_TIME_ON);
						$mode = !empty($q->COL_SUBMODE) ? $q->COL_SUBMODE : $q->COL_MODE;
						$band_disp = !empty($q->COL_SAT_NAME) ? $q->COL_SAT_NAME : $q->COL_BAND;
						$sid = (int) $q->station_id;
						$stn_label = $station_meta[$sid]['name'] ?? ('#' . $sid);
						$st_key = strtoupper(trim((string) ($q->sync_status ?? '')));
						$st_text = $status_labels[$st_key] ?? ($st_key !== '' ? $st_key : 'Not sent');
					?>
						<tr>
							<td class="text-nowrap text-muted"><?php echo $ts ? date('Y-m-d H:i', $ts) : '—'; ?></td>
							<td class="text-nowrap">
								<a href="javascript:displayQso(<?php echo (int) $q->COL_PRIMARY_KEY; ?>)" class="fw-bold text-decoration-none">
									<?php echo str_replace('0', '&Oslash;', htmlspecialchars(strtoupper((string) $q->COL_CALL), ENT_QUOTES, 'UTF-8')); ?>
								</a>
							</td>
							<td class="text-nowrap"><?php echo htmlspecialchars((string) $band_disp, ENT_QUOTES, 'UTF-8'); ?></td>
							<td class="text-nowrap"><?php echo htmlspecialchars((string) $mode, ENT_QUOTES, 'UTF-8'); ?></td>
							<td class="text-nowrap text-muted"><?php echo htmlspecialchars($stn_label, ENT_QUOTES, 'UTF-8'); ?></td>
							<td class="text-nowrap"><span class="badge text-bg-warning bg-opacity-25 text-warning border border-warning-subtle"><?php echo htmlspecialchars($st_text, ENT_QUOTES, 'UTF-8'); ?></span></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>

<div class="modal-footer py-2">
	<button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
</div>
