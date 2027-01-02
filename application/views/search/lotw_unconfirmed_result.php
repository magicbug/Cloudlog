<?php
if ($qsos->result() != NULL) {
	echo '<table style="width:100%" class="qsolist table-sm table-bordered table-hover table-striped table-condensed">
	<thead>
	<tr>
		<th style=\'text-align: center\'>'.lang('gen_hamradio_callsign').'</th>
		<th style=\'text-align: center\'>Date / time</th>
		<th style=\'text-align: center\'>' . lang('gen_hamradio_mode') . '</th>
		<th style=\'text-align: center\'>' . lang('gen_hamradio_band') . '</th>
		<th style=\'text-align: center\'>Last LoTW upload</th>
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
		echo '<td style=\'text-align: center\'><form id="searchcall_'.$i.'" method="POST" action="'.site_url('search'). '"><input type="hidden" value="'. qso_attr(strtoupper((string) $qso->COL_CALL)) .'" name="callsign"><a href="javascript:$(\'#searchcall_'.$i++.'\').submit()">' . qso_callsign_html($qso->COL_CALL) . '</a></form></td>';
		echo '<td style=\'text-align: center\'>' . qso_e($qso->COL_TIME_ON) . '</td>';
		echo '<td style=\'text-align: center\'>'; echo qso_e($qso->COL_SUBMODE == null ? $qso->COL_MODE : $qso->COL_SUBMODE); echo '</td>';
		echo '<td style=\'text-align: center\'>'; if($qso->COL_SAT_NAME != null) { echo qso_e($qso->COL_SAT_NAME); } else { echo qso_e(strtolower((string) $qso->COL_BAND)); }; echo '</td>';
		echo '<td style=\'text-align: center\'>' . qso_e($qso->lastupload) . '</td>';
		echo '<td style=\'text-align: center\'><span class="badge text-bg-light">' . qso_e($qso->station_callsign) . '</span></td>';
		echo '</tr>';
	}

	echo '</tbody></table>';
	?>

	<?php
} else {
	echo '<div class="alert alert-success">No QSOs with outstanding LoTW upload were found.</div>';
}
?>
