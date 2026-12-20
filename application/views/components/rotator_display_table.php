<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
if ($rotator_status->num_rows()) {
?><div class="card">
	<div class="card-header">
		<span class="card-header-title">
			<span class="radio-live-dot" aria-hidden="true"></span>
			<span>Rotator Status</span>
		</span>
		<span class="badge text-bg-success fw-normal">Live</span>
	</div>
	<div class="table-responsive">
		<table class="table table-sm dashboard-stat-table mb-0">
			<tbody>
				<?php foreach ($rotator_status->result_array() as $row) { ?>
					<tr>
						<td class="fw-semibold"><?php echo htmlspecialchars($row['rotator'], ENT_QUOTES, 'UTF-8'); ?></td>
						<td class="text-end">
							<span class="fw-semibold"><?php echo htmlspecialchars($row['azimuth'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>°</span>
							<span class="text-muted ms-1">AZ</span>
							<span class="fw-semibold ms-2"><?php echo htmlspecialchars($row['elevation'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>°</span>
							<span class="text-muted ms-1">EL</span>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
</div><?php } ?>
