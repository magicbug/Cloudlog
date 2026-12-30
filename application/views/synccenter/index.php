<?php if (!defined('BASEPATH')) exit('No direct script access allowed'); ?>
<?php
$status_badge = array(
	'healthy' => array('label' => 'All Synced & Healthy', 'class' => 'text-bg-success', 'icon' => 'fas fa-check-circle'),
	'attention' => array('label' => 'Pending Uploads / Attention', 'class' => 'text-bg-warning', 'icon' => 'fas fa-exclamation-triangle'),
	'action_required' => array('label' => 'Action Required', 'class' => 'text-bg-danger', 'icon' => 'fas fa-times-circle'),
);
$badge = $status_badge[$summary['overall_status']] ?? $status_badge['healthy'];

$format_dt = function ($val) {
	if (empty($val) || strpos((string) $val, '0000-00-00') === 0 || strpos((string) $val, '1970-01-01') === 0) {
		return 'Never';
	}
	$ts = strtotime((string) $val);
	return $ts ? date('Y-m-d H:i', $ts) . ' UTC' : htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};
?>

<div class="container py-4" id="syncCenterWrap">
	<!-- Header -->
	<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-3 mb-4 border-bottom">
		<div>
			<div class="d-flex align-items-center gap-2 flex-wrap">
				<h2 class="h4 mb-0 fw-bold"><i class="fas fa-heartbeat text-primary me-2"></i>Logbook Health &amp; Sync Centre</h2>
				<span class="badge <?php echo $badge['class']; ?>">
					<i class="<?php echo $badge['icon']; ?> me-1"></i><?php echo $badge['label']; ?>
				</span>
			</div>
			<p class="text-muted small mb-0 mt-1">
				Logbook: <strong><?php echo htmlspecialchars($summary['logbook_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
				&middot; <?php echo number_format($summary['total_qsos']); ?> QSOs
				&middot; <?php echo (int) $summary['configured_services']; ?> of 5 services configured
			</p>
		</div>
		<div class="d-flex align-items-center gap-2 flex-wrap">
			<span id="syncCenterLoading" class="htmx-indicator small text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Refreshing&hellip;</span>
			<button type="button" id="syncCenterRefreshBtn" class="btn btn-sm btn-outline-secondary" hx-get="<?php echo site_url('synccenter'); ?>" hx-target="#syncCenterWrap" hx-swap="outerHTML" hx-indicator="#syncCenterLoading">
				<i class="fas fa-sync-alt me-1"></i>Refresh Status
			</button>
		</div>
	</div>

	<!-- KPI Row -->
	<div class="row g-3 mb-4">
		<div class="col-6 col-md-3">
			<div class="card h-100">
				<div class="card-body py-3">
					<div class="small text-muted text-uppercase fw-semibold">Total QSOs</div>
					<div class="h3 fw-bold mb-0 mt-1"><?php echo number_format($summary['total_qsos']); ?></div>
				</div>
			</div>
		</div>
		<div class="col-6 col-md-3">
			<div class="card h-100">
				<div class="card-body py-3">
					<div class="small text-muted text-uppercase fw-semibold">Configured Services</div>
					<div class="h3 fw-bold mb-0 mt-1"><?php echo (int) $summary['configured_services']; ?> <span class="fs-6 fw-normal text-muted">/ 5</span></div>
				</div>
			</div>
		</div>
		<div class="col-6 col-md-3">
			<div class="card h-100">
				<div class="card-body py-3">
					<div class="small text-muted text-uppercase fw-semibold">Pending Queue</div>
					<div class="h3 fw-bold mb-0 mt-1 <?php echo $summary['total_pending_configured'] > 0 ? 'text-warning' : 'text-success'; ?>">
						<?php echo number_format($summary['total_pending_configured']); ?>
					</div>
				</div>
			</div>
		</div>
		<div class="col-6 col-md-3">
			<div class="card h-100">
				<div class="card-body py-3">
					<div class="small text-muted text-uppercase fw-semibold">LoTW Cert Health</div>
					<div class="h3 fw-bold mb-0 mt-1 <?php echo $summary['expired_certs'] > 0 ? 'text-danger' : ($summary['expiring_soon_certs'] > 0 ? 'text-warning' : 'text-success'); ?>">
						<?php
						if ($summary['expired_certs'] > 0) {
							echo (int) $summary['expired_certs'] . ' Expired';
						} elseif ($summary['expiring_soon_certs'] > 0) {
							echo (int) $summary['expiring_soon_certs'] . ' Expiring';
						} else {
							echo count($lotw_certs) > 0 ? 'Valid' : 'None';
						}
						?>
					</div>
				</div>
			</div>
		</div>
	</div>

	<!-- Expiring / Active LoTW Certs Panel -->
	<?php if (!empty($lotw_certs)) { ?>
		<div class="card mb-4 <?php echo $summary['expired_certs'] > 0 ? 'border-danger' : ($summary['expiring_soon_certs'] > 0 ? 'border-warning' : ''); ?>">
			<div class="card-header d-flex align-items-center justify-content-between">
				<span class="fw-semibold small text-uppercase"><i class="fas fa-key me-2 text-primary"></i>LoTW Certificates</span>
				<a href="<?php echo site_url('lotw/cert_upload'); ?>" class="btn btn-sm btn-outline-primary py-0 px-2">Upload Cert</a>
			</div>
			<div class="table-responsive">
				<table class="table table-sm table-hover mb-0 align-middle">
					<thead>
						<tr class="small text-muted">
							<th class="ps-3">Callsign</th>
							<th>DXCC</th>
							<th>Expires</th>
							<th>Last Upload</th>
							<th class="text-end pe-3">Status</th>
						</tr>
					</thead>
					<tbody class="small">
						<?php foreach ($lotw_certs as $cert) { ?>
							<tr>
								<td class="ps-3 font-monospace fw-bold"><?php echo str_replace('0', '&Oslash;', htmlspecialchars($cert['callsign'], ENT_QUOTES, 'UTF-8')); ?></td>
								<td><?php echo htmlspecialchars($cert['dxcc'], ENT_QUOTES, 'UTF-8'); ?></td>
								<td class="font-monospace"><?php echo htmlspecialchars($cert['date_expires'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
								<td class="text-muted"><?php echo $format_dt($cert['last_upload']); ?></td>
								<td class="text-end pe-3">
									<?php if ($cert['status'] === 'expired') { ?>
										<span class="badge text-bg-danger">Expired <?php echo abs((int) $cert['days_left']); ?>d ago</span>
									<?php } elseif ($cert['status'] === 'expiring') { ?>
										<span class="badge text-bg-warning">Expires in <?php echo (int) $cert['days_left']; ?>d</span>
									<?php } else { ?>
										<span class="badge text-bg-success">Valid<?php echo $cert['days_left'] !== null ? ' (' . (int) $cert['days_left'] . 'd)' : ''; ?></span>
									<?php } ?>
								</td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php } ?>

	<!-- 5 Service Cards -->
	<div class="row g-3" id="syncServiceCards">
		<?php foreach ($services as $svc) { ?>
			<?php
			$pill_class = 'text-bg-secondary';
			$pill_text = 'Not Configured';
			if ($svc['configured']) {
				if (!empty($svc['warning'])) {
					$pill_class = 'text-bg-danger';
					$pill_text = 'Attention';
				} elseif ($svc['pending'] > 0) {
					$pill_class = 'text-bg-warning';
					$pill_text = number_format($svc['pending']) . ' Pending';
				} else {
					$pill_class = 'text-bg-success';
					$pill_text = 'Up to Date';
				}
			}
			?>
			<div class="col-12 col-md-6 col-xl-4">
				<div class="card h-100 sync-service-card" data-sync-configured="<?php echo $svc['configured'] ? '1' : '0'; ?>" data-sync-pending="<?php echo (int) $svc['pending']; ?>" data-sync-url="<?php echo htmlspecialchars($svc['primary_url'], ENT_QUOTES, 'UTF-8'); ?>">
					<div class="card-body d-flex flex-column">
						<div class="d-flex align-items-start justify-content-between gap-2 mb-2">
							<div class="d-flex align-items-center gap-2">
								<span class="badge rounded-pill text-bg-light border p-2 text-primary"><i class="<?php echo $svc['icon']; ?>"></i></span>
								<h3 class="h6 mb-0 fw-bold"><?php echo htmlspecialchars($svc['name'], ENT_QUOTES, 'UTF-8'); ?></h3>
							</div>
							<?php if ($svc['configured'] && $svc['pending'] > 0) { ?>
								<button type="button" class="badge <?php echo $pill_class; ?> border-0" style="cursor: pointer;" title="Inspect pending QSOs" data-bs-toggle="modal" data-bs-target="#syncPendingModal" hx-get="<?php echo site_url('synccenter/pending/' . $svc['key']); ?>" hx-target="#syncPendingModalContent" hx-swap="innerHTML">
									<?php echo $pill_text; ?> <i class="fas fa-search ms-1 fa-xs"></i>
								</button>
							<?php } else { ?>
								<span class="badge <?php echo $pill_class; ?>"><?php echo $pill_text; ?></span>
							<?php } ?>
						</div>

						<?php if (!empty($svc['scope_note'])) { ?>
							<div class="small text-muted mb-2"><i class="fas fa-info-circle me-1"></i><?php echo htmlspecialchars($svc['scope_note'], ENT_QUOTES, 'UTF-8'); ?></div>
						<?php } ?>

						<?php if (!empty($svc['warning'])) { ?>
							<div class="alert alert-danger py-1 px-2 small mb-2">
								<i class="fas fa-exclamation-circle me-1"></i><?php echo htmlspecialchars($svc['warning'], ENT_QUOTES, 'UTF-8'); ?>
							</div>
						<?php } ?>

						<div class="mb-3">
							<div class="d-flex justify-content-between small text-muted mb-1">
								<span>Uploaded</span>
								<span class="font-monospace fw-semibold"><?php echo number_format($svc['pct'], 1); ?>%</span>
							</div>
							<div class="progress" style="height: 6px;">
								<div class="progress-bar <?php echo $svc['configured'] ? ($svc['pending'] > 0 ? 'bg-warning' : 'bg-success') : 'bg-secondary'; ?>" role="progressbar" style="width: <?php echo min(100, max(0, (float) $svc['pct'])); ?>%;"></div>
							</div>
						</div>

						<div class="row g-2 text-center mb-3">
							<div class="col-4">
								<div class="p-2 rounded border bg-body-tertiary">
									<div class="text-muted fw-semibold" style="font-size: 0.78rem;">UPLOADED</div>
									<div class="fw-bold"><?php echo number_format($svc['sent']); ?></div>
								</div>
							</div>
							<div class="col-4">
								<div class="p-2 rounded border bg-body-tertiary">
									<div class="text-muted fw-semibold" style="font-size: 0.78rem;">PENDING</div>
									<div class="fw-bold <?php echo ($svc['configured'] && $svc['pending'] > 0) ? 'text-warning' : ''; ?>"><?php echo number_format($svc['pending']); ?></div>
								</div>
							</div>
							<div class="col-4">
								<div class="p-2 rounded border bg-body-tertiary">
									<div class="text-muted fw-semibold" style="font-size: 0.78rem;">CONFIRMED</div>
									<div class="fw-bold"><?php echo $svc['confirmed'] !== null ? number_format($svc['confirmed']) : '—'; ?></div>
								</div>
							</div>
						</div>

						<div class="small text-muted mb-3">
							<div><i class="fas fa-upload fa-fw me-1"></i>Last upload: <span class="font-monospace"><?php echo $format_dt($svc['last_sent']); ?></span></div>
							<?php if ($svc['last_rcvd'] !== null) { ?>
								<div><i class="fas fa-download fa-fw me-1"></i>Last confirmed: <span class="font-monospace"><?php echo $format_dt($svc['last_rcvd']); ?></span></div>
							<?php } ?>
						</div>

						<div class="mt-auto d-flex align-items-center gap-2">
							<?php if ($svc['configured'] && $svc['pending'] > 0) { ?>
								<button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#syncPendingModal" hx-get="<?php echo site_url('synccenter/pending/' . $svc['key']); ?>" hx-target="#syncPendingModalContent" hx-swap="innerHTML" title="See which QSOs are pending">
									<i class="fas fa-list me-1"></i>Pending
								</button>
							<?php } ?>
							<a href="<?php echo htmlspecialchars($svc['primary_url'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm <?php echo ($svc['configured'] && $svc['pending'] > 0) ? 'btn-primary' : 'btn-outline-primary'; ?> flex-grow-1">
								<?php echo htmlspecialchars($svc['primary_label'], ENT_QUOTES, 'UTF-8'); ?>
							</a>
							<a href="<?php echo htmlspecialchars($svc['secondary_url'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-secondary">
								<?php echo htmlspecialchars($svc['secondary_label'], ENT_QUOTES, 'UTF-8'); ?>
							</a>
						</div>
					</div>
				</div>
			</div>
		<?php } ?>
	</div>
</div>

<?php if (empty($is_htmx_partial)) { ?>
<!-- Pending QSOs Inspector Modal -->
<div class="modal fade" id="syncPendingModal" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content" id="syncPendingModalContent">
			<div class="modal-body text-center py-5 text-muted">
				<div class="spinner-border spinner-border-sm me-2" role="status"></div>Loading pending QSOs&hellip;
			</div>
		</div>
	</div>
</div>

<script>
document.body.addEventListener('htmx:afterSwap', function(e) {
	if (e.detail && e.detail.target && e.detail.target.id === 'syncCenterWrap') {
		if (typeof window.cloudlogToast === 'function') {
			window.cloudlogToast('Sync status refreshed', 'success');
		}
	}
});
</script>
<?php } ?>
