<?php if (!defined('BASEPATH')) exit('No direct script access allowed'); ?>
<?php
$can_log = (($this->config->item('use_auth') && ($this->session->userdata('user_type') >= 2)) || $this->config->item('use_auth') === FALSE);

$dxcc_total = !empty($total_dxcc_count) ? (int) $total_dxcc_count : max(1, (int) $total_countries + (int) $total_countries_needed);
$dxcc_current = isset($current_countries) ? (int) $current_countries : (int) $total_countries;
$dxcc_pct = min(100, round(($dxcc_current / max(1, $dxcc_total)) * 100, 1));

$primary_qsl = null;
if ($can_log) {
	if (!empty($dashboard_lotw_card) && ($total_lotw_sent != 0 || $total_lotw_rcvd != 0)) {
		$primary_qsl = [
			'label' => lang('general_word_lotw'),
			'icon' => 'fas fa-certificate',
			'sent' => (int) $total_lotw_sent,
			'rcvd' => (int) $total_lotw_rcvd,
			'rcvd_today' => (int) $lotw_rcvd_today,
			'rcvd_fn' => "javascript:displayContacts('','all','all','LOTWRDATE','');",
		];
	} elseif ($total_qrz_sent != 0 || $total_qrz_rcvd != 0) {
		$primary_qsl = [
			'label' => 'QRZ.com',
			'icon' => 'fas fa-address-book',
			'sent' => (int) $total_qrz_sent,
			'rcvd' => (int) $total_qrz_rcvd,
			'rcvd_today' => (int) $qrz_rcvd_today,
			'rcvd_fn' => "javascript:displayContacts('','all','all','QRZRDATE','');",
		];
	} elseif (!empty($dashboard_eqslcard_card) && ($total_eqsl_sent != 0 || $total_eqsl_rcvd != 0)) {
		$primary_qsl = [
			'label' => lang('general_word_eqslcards'),
			'icon' => 'fas fa-at',
			'sent' => (int) $total_eqsl_sent,
			'rcvd' => (int) $total_eqsl_rcvd,
			'rcvd_today' => (int) $eqsl_rcvd_today,
			'rcvd_fn' => "javascript:displayContacts('','All','All','EQSLRDATE','');",
		];
	} elseif (!empty($dashboard_qslcard_card) && ($total_qsl_sent != 0 || $total_qsl_rcvd != 0 || $total_qsl_requested != 0)) {
		$primary_qsl = [
			'label' => lang('general_word_qslcards'),
			'icon' => 'fas fa-envelope',
			'sent' => (int) $total_qsl_sent,
			'rcvd' => (int) $total_qsl_rcvd,
			'rcvd_today' => (int) $qsl_rcvd_today,
			'rcvd_fn' => "javascript:displayContacts('','All','All','QSLRDATE','');",
		];
	}
}

$show_vucc_kpi = ($can_log && !empty($dashboard_vuccgrids_card) && isset($vucc));
$kpi_count = 2 + ($show_vucc_kpi ? 1 : 0) + ($primary_qsl ? 1 : 0);
$kpi_col_class = ($kpi_count === 4) ? 'col-6 col-xl-3' : (($kpi_count === 3) ? 'col-6 col-md-4' : 'col-6');
?>
<div class="row g-3 mb-4">
	<!-- KPI 1: Total QSOs -->
	<div class="<?php echo $kpi_col_class; ?>">
		<div class="card kpi-card">
			<div class="card-body">
				<div class="kpi-label">
					<span><?php echo lang('dashboard_qso_breakdown'); ?></span>
					<i class="fas fa-chart-bar"></i>
				</div>
				<div class="kpi-value"><?php echo number_format((int) $total_qsos); ?></div>
				<?php
				$cur_month_qsos = (int) $month_qsos;
				$prev_mtd_qsos = isset($prev_month_mtd_qsos) ? (int) $prev_month_mtd_qsos : 0;
				$month_delta = $cur_month_qsos - $prev_mtd_qsos;
				$month_trend_title = number_format($cur_month_qsos) . ' this month vs ' . number_format($prev_mtd_qsos) . ' by this point last month';
				?>
				<div class="kpi-sub text-muted">
					<span><?php echo lang('general_word_year'); ?>: <strong class="text-body"><?php echo number_format((int) $year_qsos); ?></strong></span>
					<span class="d-inline-flex align-items-center gap-1">
						<span><?php echo lang('general_word_month'); ?>: <strong class="text-body"><?php echo number_format($cur_month_qsos); ?></strong></span>
						<?php if ($month_delta > 0) { ?>
							<span class="text-success" data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($month_trend_title . ' (+' . number_format($month_delta) . ')', ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($month_trend_title, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-caret-up"></i></span>
						<?php } elseif ($month_delta < 0) { ?>
							<span class="text-muted opacity-75" data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($month_trend_title . ' (' . number_format($month_delta) . ')', ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($month_trend_title, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-caret-down"></i></span>
						<?php } ?>
					</span>
				</div>
			</div>
		</div>
	</div>

	<!-- KPI 2: DXCC Countries -->
	<div class="<?php echo $kpi_col_class; ?>">
		<div class="card kpi-card">
			<div class="card-body">
				<div class="kpi-label">
					<span><?php echo lang('dashboard_countries_breakdown'); ?></span>
					<i class="fas fa-globe-europe"></i>
				</div>
				<div class="d-flex align-items-baseline justify-content-between gap-2">
					<div class="kpi-value"><?php echo number_format((int) $total_countries); ?></div>
					<small class="text-muted"><?php echo number_format((int) $total_countries_needed); ?> <?php echo strtolower(lang('general_word_needed')); ?></small>
				</div>
				<div class="progress kpi-progress" role="progressbar" aria-label="DXCC countries worked progress" aria-valuenow="<?php echo $dxcc_pct; ?>" aria-valuemin="0" aria-valuemax="100">
					<div class="progress-bar" style="width: <?php echo $dxcc_pct; ?>%;"></div>
				</div>
				<div class="kpi-sub text-muted">
					<span title="Confirmed via LoTW">LoTW: <strong class="text-body"><?php echo number_format((int) $total_countries_confirmed_lotw); ?></strong></span>
					<span title="Confirmed via eQSL">eQSL: <strong class="text-body"><?php echo number_format((int) $total_countries_confirmed_eqsl); ?></strong></span>
					<span title="Confirmed via QSL Cards">QSL: <strong class="text-body"><?php echo number_format((int) $total_countries_confirmed_paper); ?></strong></span>
				</div>
			</div>
		</div>
	</div>

	<!-- KPI 3: Primary QSL Service (if any enabled with data) -->
	<?php if ($primary_qsl) { ?>
		<div class="<?php echo $kpi_col_class; ?>">
			<div class="card kpi-card">
				<div class="card-body">
					<div class="kpi-label">
						<span><?php echo $primary_qsl['label']; ?></span>
						<i class="<?php echo $primary_qsl['icon']; ?>"></i>
					</div>
					<div class="d-flex align-items-baseline justify-content-between gap-2">
						<div class="kpi-value"><?php echo number_format($primary_qsl['rcvd']); ?></div>
						<small class="text-muted"><?php echo strtolower(lang('general_word_received')); ?></small>
					</div>
					<div class="kpi-sub text-muted">
						<span><?php echo lang('general_word_sent'); ?>: <strong class="text-body"><?php echo number_format($primary_qsl['sent']); ?></strong></span>
						<span><?php echo lang('general_word_today'); ?>: <a href="<?php echo $primary_qsl['rcvd_fn']; ?>"><?php echo number_format($primary_qsl['rcvd_today']); ?></a></span>
					</div>
				</div>
			</div>
		</div>
	<?php } ?>

	<!-- KPI 4: VUCC Grids (if enabled) -->
	<?php if ($show_vucc_kpi) { ?>
		<div class="<?php echo $kpi_col_class; ?>">
			<div class="card kpi-card">
				<div class="card-body">
					<div class="kpi-label">
						<span>VUCC Grids</span>
						<i class="fas fa-th-large"></i>
					</div>
					<div class="d-flex align-items-baseline justify-content-between gap-2">
						<div class="kpi-value"><?php echo number_format((int) ($vucc['All']['worked'] ?? 0)); ?></div>
						<small class="text-muted"><?php echo number_format((int) ($vucc['All']['confirmed'] ?? 0)); ?> conf.</small>
					</div>
					<div class="kpi-sub text-muted">
						<span>SAT: <strong class="text-body"><?php echo number_format((int) ($vuccSAT['SAT']['worked'] ?? 0)); ?></strong> worked &middot; <strong class="text-body"><?php echo number_format((int) ($vuccSAT['SAT']['confirmed'] ?? 0)); ?></strong> conf.</span>
					</div>
				</div>
			</div>
		</div>
	<?php } ?>
</div>
