<?php

class Csv_model extends CI_Model
{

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
	 *
	 */
	function get_qsos($station_id, $band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate) {
		$station_id = $this->csv_filter_value($station_id);
		$band = $this->csv_filter_value($band);
		$mode = $this->csv_filter_value($mode);
		$dxcc = $this->csv_filter_value($dxcc);
		$cqz = $this->csv_filter_value($cqz);
		$propagation = $this->csv_filter_value($propagation);
		$fromdate = $this->csv_filter_value($fromdate);
		$todate = $this->csv_filter_value($todate);

		$table = $this->config->item('table_name');
		$binds = array();

		$sql = "SELECT station_callsign, COL_MY_SOTA_REF, COL_QSO_DATE, COL_TIME_ON, COL_BAND, COL_MODE, COL_CALL, COL_SOTA_REF, COL_COMMENT
			FROM ".$table.
			" JOIN station_profile on station_profile.station_id = ".$table.".station_id".
			" WHERE (COL_SOTA_REF <> '' OR COL_MY_SOTA_REF <> '')";

		if ($station_id != "All") {
			$sql .= ' and ' . $table . '.station_id = ?';
			$binds[] = (int) $station_id;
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

		if ($this->csv_ymd_date($fromdate)) {
			$sql .= " and date(COL_TIME_ON) >= ?";
			$binds[] = $fromdate;
		}
		if ($this->csv_ymd_date($todate)) {
			$sql .= " and date(COL_TIME_ON) <= ?";
			$binds[] = $todate;
		}

		$sql .= ' and station_profile.user_id = ?';
		$binds[] = (int) $this->session->userdata('user_id');

		$sql .= ' ORDER BY `COL_TIME_ON` ASC';

		$query = $this->db->query($sql, $binds);
		if ($query === false) {
			return array();
		}

		return $query->result_array();
	}

	private function csv_filter_value($value)
	{
		if (is_array($value) || is_object($value) || $value === null || $value === false) {
			return '';
		}
		return (string) $value;
	}

	private function csv_ymd_date($value)
	{
		return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
	}
}
