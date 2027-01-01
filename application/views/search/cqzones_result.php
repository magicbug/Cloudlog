<?php
if ($qsos->result() != NULL) {
	Echo 'The following QSOs were found to have an incorrect CQ zone that this DXCC normally has:';
	echo '<table style="width:100%" class="qsolist table-sm table-bordered table-hover table-striped table-condensed">
	<thead>
	<tr>
	<th style=\'text-align: center\'>Date</th>
	<th style=\'text-align: center\'>Time</th>
	<th style=\'text-align: center\'>'.lang('gen_hamradio_callsign').'</th>
	<th style=\'text-align: center\'>' . lang('gen_hamradio_mode') . '</th>
	<th style=\'text-align: center\'>' . lang('gen_hamradio_band') . '</th>
	<th style=\'text-align: center\'>' . lang('gen_hamradio_gridsquare') . '</th>
	<th style=\'text-align: center\'>CQ Zone</th>
	<th style=\'text-align: center\'>DXCC CQ Zone</th>
	<th style=\'text-align: center\'>DXCC</th>
	<th style=\'text-align: center\'>' . lang('gen_hamradio_station') . '</th>
	</tr>
	</thead><tbody>';

	// Get Date format
	if($this->session->userdata('user_date_format')) {
		// If Logged in and session exists
		$custom_date_format = $this->session->userdata('user_date_format');
	} else {
		// Get Default date format from /config/cloudlog.php
		$custom_date_format = $this->config->item('qso_date_format');
	}

	$i = 0;

	foreach ($qsos->result() as $qso) {
		echo '<tr>';
		echo '<td style=\'text-align: center\'>'; $timestamp = strtotime($qso->COL_TIME_ON); echo date($custom_date_format, $timestamp); echo '</td>';
		echo '<td style=\'text-align: center\'>'; $timestamp = strtotime($qso->COL_TIME_ON); echo date('H:i', $timestamp); echo '</td>';
		echo '<td style=\'text-align: center\'><a id="edit_qso" href="javascript:displayQso(' . (int) $qso->COL_PRIMARY_KEY . ')">' . qso_callsign_html($qso->COL_CALL) . '</a></td>';
		echo '<td style=\'text-align: center\'>' . qso_e($qso->COL_SUBMODE == null ? $qso->COL_MODE : $qso->COL_SUBMODE) . '</td>';
		echo '<td style=\'text-align: center\'>' . qso_e($qso->COL_SAT_NAME != null ? $qso->COL_SAT_NAME : strtolower((string) $qso->COL_BAND)) . '</td>';
		$grid_cell = strlen((string) $qso->COL_GRIDSQUARE) == 0 ? $qso->COL_VUCC_GRIDS : $qso->COL_GRIDSQUARE;
		echo '<td style=\'text-align: center\'>' . qso_e($grid_cell) . '</td>';
		echo '<td style=\'text-align: center\'>' . qso_e($qso->COL_CQZ) . '</td>';
		echo '<td style=\'text-align: center\'>' . qso_e($qso->correctcqzone) . '</td>';
		echo '<td style=\'text-align: center\'>' . qso_e(ucwords(strtolower((string) $qso->COL_COUNTRY), "- (/")) . '</td>';
		echo '<td style=\'text-align: center\'><span class="badge text-bg-light">' . qso_e($qso->station_callsign) . '</span></td>';
		echo '</tr>';
	}

	echo '</tbody></table>';
	?>

	<?php
} else {
	echo '<div class="alert alert-success">No incorrect CQ Zones were found.</div>';
}
?>
