<?php

class Dxatlas_model extends CI_Model
{

	/*
	 *  Fetches worked and confirmed gridsquare from the logbook
	 */
	function get_gridsquares($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate) {
		$gridArray = $this->fetchGrids($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate);

		if (isset($gridArray)) {
			return $gridArray;
		} else {
			return 0;
		}
	}

	/*
	 * Builds the array for worked and confirmed gridsquares
	 */
	function fetchGrids($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate) {

		// Getting all the worked grids
		$col_gridsquare_worked = $this->get_grids($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate, 'none', 'single');
		if ($col_gridsquare_worked === null) {
			return 0;
		}

		$workedGridArray = array();
		foreach ($col_gridsquare_worked as $workedgrid) {
			array_push($workedGridArray, $workedgrid['gridsquare']);
		}

		$col_vucc_grids_worked = $this->get_grids($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate, 'none', 'multi');
		if ($col_vucc_grids_worked === null) {
			return 0;
		}

		foreach ($col_vucc_grids_worked as $gridSplit) {
			$grids = explode(",", $gridSplit['col_vucc_grids']);
			foreach($grids as $key) {
				$grid_four = strtoupper(substr(trim($key),0,4));

				if(!in_array($grid_four, $workedGridArray)){
					array_push($workedGridArray, $grid_four);
				}
			}
		}

		// Getting all the confirmed grids
		$col_gridsquare_confirmed = $this->get_grids($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate, 'both', 'single');
		if ($col_gridsquare_confirmed === null) {
			return 0;
		}

		$confirmedGridArray = array();
		foreach ($col_gridsquare_confirmed as $confirmedgrid) {
			array_push($confirmedGridArray, $confirmedgrid['gridsquare']);
			if(in_array($confirmedgrid['gridsquare'], $workedGridArray)){
				$index = array_search($confirmedgrid['gridsquare'],$workedGridArray);
				unset($workedGridArray[$index]);
			}
		}

		$col_vucc_grids_confirmed = $this->get_grids($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate, 'both', 'multi');

		foreach ($col_vucc_grids_confirmed as $gridSplit) {
			$grids = explode(",", $gridSplit['col_vucc_grids']);
			foreach($grids as $key) {
				$grid_four = strtoupper(substr(trim($key),0,4));

				if(!in_array($grid_four, $confirmedGridArray)){
					array_push($confirmedGridArray, $grid_four);
				}
				if(in_array($grid_four, $workedGridArray)){
					$index = array_search($grid_four,$workedGridArray);
					unset($workedGridArray[$index]);
				}
			}
		}

		$vuccArray['worked'] = $workedGridArray;
		$vuccArray['confirmed'] = $confirmedGridArray;

		return $vuccArray;
	}

	/*
	 * Gets the grids from the datbase
	 *
	 * Filters:
	 *
	 * $band = filter on band
	 * $mode = filter on mode
	 * $dxcc = filter on dxx
	 * $cqz = filter on cq zone
	 * $propagation = Filter on propagation
	 * $fromdate = Date range from
	 * $todate = Date range to
	 * $column = Chooses if we fetch from col_gridsquare (only single grids) or col_vucc_grids (multisquares)
	 * $confirmationMethod - qsl, lotw or both, use anything else to skip confirmed
	 *
	 */
	function get_grids($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate, $confirmationMethod, $column) {
		$station_id = $this->dxatlas_filter_value($station_id);
		$band = $this->dxatlas_filter_value($band);
		$mode = $this->dxatlas_filter_value($mode);
		$dxcc = $this->dxatlas_filter_value($dxcc);
		$cqz = $this->dxatlas_filter_value($cqz);
		$propagation = $this->dxatlas_filter_value($propagation);
		$fromdate = $this->dxatlas_filter_value($fromdate);
		$todate = $this->dxatlas_filter_value($todate);

		if ($fromdate !== '' && !$this->dxatlas_ymd_date($fromdate)) {
			return null;
		}
		if ($todate !== '' && !$this->dxatlas_ymd_date($todate)) {
			return null;
		}

		$table = $this->config->item('table_name');
		$binds = array();

		if ($column == 'single') {
			$sql = "select distinct upper(substring(col_gridsquare, 1, 4)) gridsquare
					from " . $table .
					' join station_profile on station_profile.station_id = ' . $table . '.station_id' .
				" where col_gridsquare <> ''";
		}
		else if ($column == 'multi') {
			$sql = "select col_vucc_grids
            	 from " . $table .
				 ' join station_profile on station_profile.station_id = ' . $table . '.station_id' .
				" where col_vucc_grids <> '' ";
		} else {
			return array();
		}

		if ($station_id != "All") {
			$sql .= ' and ' . $table . '.station_id = ?';
			$binds[] = (int) $station_id;
		}

		if ($confirmationMethod == 'both') {
			$sql .= " and (col_qsl_rcvd='Y' or col_lotw_qsl_rcvd='Y')";
		}
		else if ($confirmationMethod == 'qsl') {
			$sql .= " and col_qsl_rcvd='Y'";
		}
		else if ($confirmationMethod == 'lotw') {
			$sql .= " and col_lotw_qsl_rcvd='Y'";
		}

		if ($band != 'All') {
			if ($band == 'SAT') {
				$sql .= " and col_prop_mode = ?";
				$binds[] = $band;
			} else {
				$sql .= " and col_prop_mode !='SAT'";
				$sql .= " and col_band = ?";
				$binds[] = $band;
			}
		}

		if ($mode != 'All') {
			$sql .= " and (COL_MODE = ? or COL_SUBMODE = ?)";
			$binds[] = $mode;
			$binds[] = $mode;
		}

		if ($dxcc != 'All') {
			$sql .= " and COL_DXCC = ?";
			$binds[] = $dxcc;
		}

		if ($cqz != 'All') {
			$sql .= " and COL_CQZ = ?";
			$binds[] = $cqz;
		}

		if ($propagation != 'All') {
			$sql .= " and COL_PROP_MODE = ?";
			$binds[] = $propagation;
		}

		if ($this->dxatlas_ymd_date($fromdate)) {
			$sql .= " and date(COL_TIME_ON) >= ?";
			$binds[] = $fromdate;
		}
		if ($this->dxatlas_ymd_date($todate)) {
			$sql .= " and date(COL_TIME_ON) <= ?";
			$binds[] = $todate;
		}

		$sql .= ' and station_profile.user_id = ?';
		$binds[] = (int) $this->session->userdata('user_id');

		$query = $this->db->query($sql, $binds);
		if ($query === false) {
			return null;
		}

		return $query->result_array();
	}

	private function dxatlas_filter_value($value)
	{
		if (is_array($value) || is_object($value) || $value === null || $value === false) {
			return '';
		}
		return (string) $value;
	}

	private function dxatlas_ymd_date($value)
	{
		return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
	}
}
?>
