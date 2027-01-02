<?php

class Oqrs_model extends CI_Model {
	const OQRS_TIME_MATCH_SECONDS = 1800;
	const OQRS_BAND_MAX_LENGTH = 10;
	const OQRS_MODE_MAX_LENGTH = 12;
	const OQRS_EMAIL_MAX_LENGTH = 254;

	private function normalize_location_ids($location_list) {
		if (empty($location_list)) {
			return array();
		}

		$ids = array();
		$parts = explode(',', $location_list);
		foreach ($parts as $part) {
			$trimmed = trim($part, " \t\n\r\0\x0B'\"");
			if (is_numeric($trimmed)) {
				$ids[] = (int) $trimmed;
			}
		}

		return array_values(array_unique($ids));
	}

	/*
	 * Restrict a query on the oqrs table to requests made against station
	 * locations owned by the logged in user.
	 */
	private function limit_to_own_stations() {
		$user_id = (int) $this->session->userdata('user_id');
		$this->db->where('oqrs.station_id IN (SELECT station_id FROM station_profile WHERE user_id = ' . $user_id . ')', NULL, FALSE);
	}

    function get_oqrs_stations() {
        $this->db->where('oqrs', "1");
		return $this->db->get('station_profile');
	}

	function get_oqrs_stations_for_user($user_id) {
		$user_id = (int) $user_id;
		if ($user_id < 1) {
			return $this->db->get_where('station_profile', array('station_id' => 0));
		}
		$this->db->where('oqrs', '1');
		$this->db->where('user_id', $user_id);
		return $this->db->get('station_profile');
	}

	function get_oqrs_stations_for_logbook($logbook_id) {
		$this->db->select('station_profile.*');
		$this->db->from('station_logbooks_relationship');
		$this->db->join('station_profile', 'station_logbooks_relationship.station_location_id = station_profile.station_id');
		$this->db->where('station_profile.oqrs', 1);
		$this->db->where('station_logbook_id', (int) $logbook_id);
		return $this->db->get();
	}

	/**
	 * Public OQRS may only touch stations with oqrs enabled.
	 * When $slug is set, the station must also belong to that public logbook.
	 */
	function is_public_oqrs_station($station_id, $slug = null) {
		$station_id = (int) $station_id;
		if ($station_id < 1) {
			return false;
		}

		// Resolve the slug before building the station query on the shared Query Builder.
		$slug = trim((string) $slug);
		if ($slug !== '') {
			$CI =& get_instance();
			$CI->load->model('logbooks_model');
			$identity = $CI->logbooks_model->public_identity_data($slug);
			if ($identity === false) {
				return false;
			}
		}

		$this->db->select('station_profile.station_id');
		$this->db->from('station_profile');
		$this->db->where('station_profile.station_id', $station_id);
		$this->db->where('station_profile.oqrs', 1);

		if ($slug !== '') {
			$this->db->join(
				'station_logbooks_relationship',
				'station_logbooks_relationship.station_location_id = station_profile.station_id'
			);
			$this->db->where('station_logbooks_relationship.station_logbook_id', (int) $identity['logbook_id']);
		}

		return $this->db->get()->num_rows() > 0;
	}

	public function clean_oqrs_email_for_storage($email) {
		if (is_array($email) || is_object($email)) {
			return '';
		}
		$email = str_replace(array("\r", "\n", "\0"), '', trim((string) $email));
		if (strlen($email) > self::OQRS_EMAIL_MAX_LENGTH) {
			$email = substr($email, 0, self::OQRS_EMAIL_MAX_LENGTH);
		}
		return xss_clean($email);
	}

	public function sanitize_oqrs_email_for_reply($email) {
		$email = $this->clean_oqrs_email_for_storage($email);
		if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			return '';
		}
		return $email;
	}

	private function oqrs_scalar_string($value, $max_length) {
		if (is_array($value) || is_object($value)) {
			return false;
		}
		$string = trim((string) $value);
		if ($string === '' || strlen($string) > $max_length) {
			return false;
		}
		return $string;
	}

	private function clean_oqrs_note($message) {
		if (is_array($message) || is_object($message)) {
			return '';
		}
		return xss_clean((string) $message);
	}

	private function normalize_qsl_route($route) {
		if (is_array($route) || is_object($route)) {
			return 'B';
		}
		$route = strtoupper(substr(trim((string) $route), 0, 1));
		if (!in_array($route, array('B', 'D', 'E'), true)) {
			$route = 'B';
		}
		return $route;
	}

	public function normalize_oqrs_time_value($time) {
		if (is_array($time) || is_object($time)) {
			return false;
		}
		$raw = trim((string) $time);
		if ($raw === '') {
			return false;
		}
		if (preg_match('/^(\d):([0-5]\d)$/', $raw, $matches)) {
			$raw = '0' . $matches[1] . ':' . $matches[2];
		}
		if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $raw, $matches)) {
			return sprintf('%02d:%02d:00', (int) $matches[1], (int) $matches[2]);
		}
		if (preg_match('/^([01]\d|2[0-3])([0-5]\d)$/', $raw, $matches)) {
			return sprintf('%02d:%02d:00', (int) $matches[1], (int) $matches[2]);
		}
		if (preg_match('/^([01]?\d)([0-5]\d)$/', $raw, $matches)) {
			return sprintf('%02d:%02d:00', (int) $matches[1], (int) $matches[2]);
		}
		if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $raw, $matches)) {
			return sprintf('%02d:%02d:%02d', (int) $matches[1], (int) $matches[2], (int) $matches[3]);
		}
		return false;
	}

	public function oqrs_time_match_sql($time_expression, $time_value) {
		$normalized = $this->normalize_oqrs_time_value($time_value);
		if ($normalized === false) {
			return '1 = 0';
		}
		$escaped_time = $this->db->escape($normalized);
		return 'ABS(TIME_TO_SEC(TIMEDIFF(' . $time_expression . ', ' . $escaped_time . '))) <= ' . (int) self::OQRS_TIME_MATCH_SECONDS;
	}

	private function empty_save_result() {
		return array(
			'saved' => 0,
			'rejected' => 0,
			'station_ids' => array(),
		);
	}

	private function record_oqrs_request_row(array $data, array &$result) {
		$station_id = (int) $data['station_id'];
		$match_ids = $this->find_oqrs_match_ids($data);
		$qsoid = empty($match_ids) ? 0 : (int) end($match_ids);
		if ($qsoid > 0) {
			$data['status'] = '2';
		}
		$data['qsoid'] = $qsoid;

		if (!$this->db->insert('oqrs', $data) || $this->db->affected_rows() < 1) {
			$result['rejected']++;
			return false;
		}

		$result['saved']++;
		if (!in_array($station_id, $result['station_ids'], true)) {
			$result['station_ids'][] = $station_id;
		}
		foreach ($match_ids as $matched_qso_id) {
			$this->paperqsl_requested($matched_qso_id, $data['qslroute'], $station_id);
		}
		return true;
	}

	public function parse_qso_row($qso) {
		if (!is_array($qso) || !array_key_exists(0, $qso) || !array_key_exists(1, $qso) || !array_key_exists(2, $qso) || !array_key_exists(3, $qso)) {
			return false;
		}
		$date = $this->oqrs_scalar_string($qso[0], 10);
		if ($date === false) {
			return false;
		}
		$date_obj = DateTime::createFromFormat('Y-m-d', $date);
		if ($date_obj === false || $date_obj->format('Y-m-d') !== $date) {
			return false;
		}
		$time = $this->normalize_oqrs_time_value($qso[1]);
		if ($time === false) {
			return false;
		}
		$band = $this->oqrs_scalar_string($qso[2], self::OQRS_BAND_MAX_LENGTH);
		$mode = $this->oqrs_scalar_string($qso[3], self::OQRS_MODE_MAX_LENGTH);
		if ($band === false || $mode === false) {
			return false;
		}
		return array(
			'date' => $date,
			'time' => $time,
			'band' => xss_clean($band),
			'mode' => xss_clean($mode),
		);
	}

    function get_station_info($station_id) {
		$station_id = (int) $station_id;
		if ($station_id < 1) {
			return (object) array('count' => 0, 'mindate' => null, 'maxdate' => null);
		}

		$this->db->select('count(*) as count, min(col_time_on) as mindate, max(col_time_on) as maxdate', false);
		$this->db->from($this->config->item('table_name') . ' qsos');
		$this->db->join('station_profile', 'station_profile.station_id = qsos.station_id');
		$this->db->where('qsos.station_id', $station_id);
		$this->db->where('station_profile.oqrs', 1);
		$query = $this->db->get();

        return $query->row();
    }

    function get_qsos($station_id, $callsign, $bands){
		$modes = $this->get_worked_modes($station_id);

		if (empty($modes)) {
			return array(
				'qsocount' => 0,
				'qsoarray' => array(),
			);
		}

		$resultArray = array();

		// Creating an empty array with all the bands and modes from the database
		foreach ($modes as $mode) {
			foreach ($bands as $band) {
				$resultArray[$mode][$band] = '-';
			}
		}

		// Populating array with worked band/mode combinations
		$worked = $this->getQueryData($station_id, $callsign);
		foreach ($worked as $w) {
			$resultArray[$w->col_mode][$w->col_band] = '<i class="fa fa-check" aria-hidden="true"></i>';
		}

		$result['qsocount'] = count($worked);
		$result['qsoarray'] = $resultArray;

		return $result;
	}

	/*
	 * Builds query depending on what we are searching for
	 */
	function getQueryData($station_id, $callsign) {
        $station_id = (int) $station_id;
		if ($station_id < 1 || !$this->is_public_oqrs_station($station_id)) {
			return array();
		}

        $sql = 'select lower(q.col_mode) col_mode, coalesce(q.col_submode, "") col_submode, q.col_band from ' . $this->config->item('table_name') . ' q'
			. ' join station_profile sp on sp.station_id = q.station_id'
			. ' where q.station_id = ? and sp.oqrs = 1 and q.col_call = ? and coalesce(q.col_prop_mode, \'\') != "SAT"';
        $sql .= ' union all select lower(q.col_mode) col_mode, coalesce(q.col_submode, "") col_submode, "SAT" col_band from ' . $this->config->item('table_name') . ' q'
			. ' join station_profile sp on sp.station_id = q.station_id'
			. ' where q.station_id = ? and sp.oqrs = 1 and q.col_call = ? and q.col_prop_mode = "SAT"';

        $query = $this->db->query($sql, array($station_id, $callsign, $station_id, $callsign));

        return $query->result();
	}

	/*
	 * Builds query depending on what we are searching for
	 */
	function getQueryDataGrouped($callsign, $station_ids = null) {
		$station_filter = '';
		if (is_array($station_ids)) {
			$ids = array_values(array_filter(array_map('intval', $station_ids)));
			if (empty($ids)) {
				return array();
			}
			$station_filter = ' and l.station_id in (' . implode(',', $ids) . ')';
		}

        // Use parameterized query to prevent SQL injection
        $sql = 'select lower(col_mode) col_mode, coalesce(col_submode, "") col_submode, col_band, station_callsign, station_profile_name, l.station_id from ' . $this->config->item('table_name') . ' as l join station_profile on l.station_id = station_profile.station_id where station_profile.oqrs = "1" and l.col_call = ? and coalesce(l.col_prop_mode, \'\') != "SAT"' . $station_filter;

		$sql .= ' union all select lower(col_mode) col_mode, coalesce(col_submode, "") col_submode, "SAT" col_band, station_callsign, station_profile_name, l.station_id from ' .
			$this->config->item('table_name') . ' l' .
			' join station_profile on l.station_id = station_profile.station_id where station_profile.oqrs = "1" and col_call = ? and col_prop_mode = "SAT"' . $station_filter;

        $query = $this->db->query($sql, [$callsign, $callsign]);

		if ($query) {
			return $query->result();
		}

		return array();
	}

	/*
	 * Get's the worked modes from the log
	 */
	function get_worked_modes($station_id)
	{
		$station_id = (int) $station_id;
		if ($station_id < 1 || !$this->is_public_oqrs_station($station_id)) {
			return array();
		}

		// get all worked modes from database
		$this->db->distinct();
		$this->db->select('LOWER(`COL_MODE`) as `COL_MODE`', false);
		$this->db->from($this->config->item('table_name') . ' qsos');
		$this->db->join('station_profile', 'station_profile.station_id = qsos.station_id');
		$this->db->where('qsos.station_id', $station_id);
		$this->db->where('station_profile.oqrs', 1);
		$this->db->order_by('COL_MODE', 'ASC');
		$data = $this->db->get();
		$results = array();
		foreach ($data->result() as $row) {
			array_push($results, $row->COL_MODE);
		}

		$this->db->distinct();
		$this->db->select('LOWER(`COL_SUBMODE`) as `COL_SUBMODE`', false);
		$this->db->from($this->config->item('table_name') . ' qsos');
		$this->db->join('station_profile', 'station_profile.station_id = qsos.station_id');
		$this->db->where('qsos.station_id', $station_id);
		$this->db->where('station_profile.oqrs', 1);
		$this->db->where("coalesce(COL_SUBMODE, '') <> ''", NULL, false);
		$this->db->order_by('COL_SUBMODE', 'ASC');
		$data = $this->db->get();
		foreach ($data->result() as $row) {
			if (!in_array($row->COL_SUBMODE, $results, true)) {
				array_push($results, $row->COL_SUBMODE);
			}
		}

		return $results;
	}

	function getOqrsRequests($location_list) {
		$location_ids = $this->normalize_location_ids($location_list);
		if (empty($location_ids)) {
			return array();
		}

		$this->db->select('oqrs.id, oqrs.requestcallsign, oqrs.date, oqrs.time, oqrs.band, oqrs.mode, oqrs.status, oqrs.note, oqrs.email, oqrs.qslroute, station_profile.station_callsign, station_profile.station_profile_name');
		$this->db->from('oqrs');
		$this->db->join('station_profile', 'oqrs.station_id = station_profile.station_id');
		$this->db->where_in('oqrs.station_id', $location_ids);
		$query = $this->db->get();

        return $query->result();
	}

	private function get_oqrs_cache() {
		$CI =& get_instance();
		if (!isset($CI->cache)) {
			$CI->load->driver('cache', array('adapter' => 'file'));
		}
		return $CI->cache;
	}

	private function invalidate_oqrs_count_cache() {
		$this->get_oqrs_cache()->save('nav_oqrs_epoch', str_replace('.', '', uniqid('', true)), 86400);
	}

	function save_oqrs_request($postdata) {
		$station_id = isset($postdata['station_id']) ? (int) $postdata['station_id'] : 0;
		$slug = isset($postdata['slug']) ? $postdata['slug'] : null;
		if (!$this->is_public_oqrs_station($station_id, $slug)) {
			return $this->empty_save_result();
		}

		$result = $this->empty_save_result();
		$qsos = isset($postdata['qsos']) && is_array($postdata['qsos']) ? $postdata['qsos'] : array();
		$request_email = $this->clean_oqrs_email_for_storage(isset($postdata['email']) ? $postdata['email'] : '');
		$qslroute = $this->normalize_qsl_route(isset($postdata['qslroute']) ? $postdata['qslroute'] : '');
		$callsign = isset($postdata['callsign']) && !is_array($postdata['callsign']) ? xss_clean((string) $postdata['callsign']) : '';
		$note = $this->clean_oqrs_note(isset($postdata['message']) ? $postdata['message'] : '');

		foreach ($qsos as $qso) {
			$row = $this->parse_qso_row($qso);
			if ($row === false) {
				$result['rejected']++;
				continue;
			}
			$data = array(
				'date' 				=> $row['date'],
				'time'	 			=> $row['time'],
				'band' 				=> $row['band'],
				'mode' 				=> $row['mode'],
				'requestcallsign' 	=> $callsign,
				'station_id' 		=> $station_id,
				'note' 				=> $note,
				'email' 			=> $request_email,
				'qslroute' 			=> $qslroute,
				'status' 			=> '0',
			);

			$this->record_oqrs_request_row($data, $result);
		}

		if ($result['saved'] > 0) {
			$this->invalidate_oqrs_count_cache();
		}
		return $result;
	}

	function save_oqrs_request_grouped($postdata) {
		$result = $this->empty_save_result();
		$qsos = isset($postdata['qsos']) && is_array($postdata['qsos']) ? $postdata['qsos'] : array();
		$slug = isset($postdata['slug']) ? $postdata['slug'] : null;

		$request_email = $this->clean_oqrs_email_for_storage(isset($postdata['email']) ? $postdata['email'] : '');
		$qslroute = $this->normalize_qsl_route(isset($postdata['qslroute']) ? $postdata['qslroute'] : '');
		$callsign = isset($postdata['callsign']) && !is_array($postdata['callsign']) ? xss_clean((string) $postdata['callsign']) : '';
		$note = $this->clean_oqrs_note(isset($postdata['message']) ? $postdata['message'] : '');

		foreach ($qsos as $qso) {
			$station_id = (is_array($qso) && isset($qso[4]) && !is_array($qso[4])) ? (int) $qso[4] : 0;
			if (!$this->is_public_oqrs_station($station_id, $slug)) {
				$result['rejected']++;
				continue;
			}
			$row = $this->parse_qso_row($qso);
			if ($row === false) {
				$result['rejected']++;
				continue;
			}

			$data = array(
				'date' 				=> $row['date'],
				'time'	 			=> $row['time'],
				'band' 				=> $row['band'],
				'mode' 				=> $row['mode'],
				'requestcallsign' 	=> $callsign,
				'station_id' 		=> $station_id,
				'note' 				=> $note,
				'email' 			=> $request_email,
				'qslroute' 			=> $qslroute,
				'status' 			=> '0',
			);

			$this->record_oqrs_request_row($data, $result);
		}
		if ($result['saved'] > 0) {
			$this->invalidate_oqrs_count_cache();
		}
		return $result;
	}

	function delete_oqrs_line($id) {
		$this->db->where('id', (int) $id);
		$this->limit_to_own_stations();
		$this->db->delete('oqrs');

		$deleted = $this->db->affected_rows() > 0;
		if ($deleted) {
			$this->invalidate_oqrs_count_cache();
		}
		return $deleted;
	}


	// Status:
	// 0 = open request
	// 1 = not in log request
	// 2 = request done, means we found a match in the log
	function save_not_in_log($postdata) {
		$station_id = isset($postdata['station_id']) ? (int) $postdata['station_id'] : 0;
		$slug = isset($postdata['slug']) ? $postdata['slug'] : null;
		if (!$this->is_public_oqrs_station($station_id, $slug)) {
			return $this->empty_save_result();
		}

		$result = $this->empty_save_result();
		$qsos = isset($postdata['qsos']) && is_array($postdata['qsos']) ? $postdata['qsos'] : array();
		$request_email = $this->clean_oqrs_email_for_storage(isset($postdata['email']) ? $postdata['email'] : '');
		$callsign = isset($postdata['callsign']) && !is_array($postdata['callsign']) ? xss_clean((string) $postdata['callsign']) : '';
		$note = $this->clean_oqrs_note(isset($postdata['message']) ? $postdata['message'] : '');

		foreach ($qsos as $qso) {
			$row = $this->parse_qso_row($qso);
			if ($row === false) {
				$result['rejected']++;
				continue;
			}
			$data = array(
				'date' 				=> $row['date'],
				'time'	 			=> $row['time'],
				'band' 				=> $row['band'],
				'mode' 				=> $row['mode'],
				'requestcallsign' 	=> $callsign,
				'station_id' 		=> $station_id,
				'note' 				=> $note,
				'email' 			=> $request_email,
				'qslroute' 			=> '',
				'status' 			=> '1',
				'qsoid' 			=> '0',
			);

			$this->record_oqrs_request_row($data, $result);
		}
		if ($result['saved'] > 0) {
			$this->invalidate_oqrs_count_cache();
		}
		return $result;
	}

	private function build_oqrs_match_query($qsodata) {
		$this->db->select('COL_PRIMARY_KEY');
		$this->db->from($this->config->item('table_name'));
		$this->db->group_start();
		$this->db->where('col_band', $qsodata['band']);
		$this->db->or_where('col_prop_mode', $qsodata['band']);
		$this->db->group_end();
		$this->db->where('col_call', $qsodata['requestcallsign']);
		$this->db->where('date(col_time_on)', $qsodata['date']);
		$this->db->group_start();
		$this->db->where('col_mode', $qsodata['mode']);
		$this->db->or_where('col_submode', $qsodata['mode']);
		$this->db->group_end();
		$this->db->where($this->oqrs_time_match_sql('TIME(col_time_on)', $qsodata['time']), NULL, false);
		$this->db->where('station_id', (int) $qsodata['station_id']);
	}

	function find_oqrs_match_ids($qsodata) {
		$this->build_oqrs_match_query($qsodata);
		$query = $this->db->get();
		$ids = array();
		if ($result = $query->result()) {
			foreach ($result as $qso) {
				$ids[] = (int) $qso->COL_PRIMARY_KEY;
			}
		}
		return $ids;
	}

	function find_oqrs_match($qsodata) {
		$ids = $this->find_oqrs_match_ids($qsodata);
		return empty($ids) ? 0 : (int) end($ids);
	}

	// Set Paper to requested
	function paperqsl_requested($qso_id, $method, $station_id) {
		$qso_id = (int) $qso_id;
		$station_id = (int) $station_id;
		if ($qso_id < 1 || $station_id < 1) {
			return;
		}
		$method = $this->normalize_qsl_route($method);
		$data = array(
			'COL_QSLSDATE' => date('Y-m-d H:i:s'),
			'COL_QSL_SENT' => 'R',
			'COL_QSL_SENT_VIA' => $method,
		);

		$this->db->where('COL_PRIMARY_KEY', $qso_id);
		$this->db->where('station_id', $station_id);
		$this->db->where('(COL_QSL_SENT IS NULL OR COL_QSL_SENT != \'Y\')', null, false);

		$this->db->update($this->config->item('table_name'), $data);
	}

	function search_log($callsign) {
		$this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
		// always filter user. this ensures that no inaccesible QSOs will be returned
		$this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
		$this->db->like('COL_CALL', $callsign);
		$this->db->order_by("COL_TIME_ON", "ASC");
		$query = $this->db->get($this->config->item('table_name'));

		return $query;
	}

	function search_log_time_date($time, $date, $band, $mode) {
		$time = $this->normalize_oqrs_time_value($time);
		if ($time === false) {
			$this->db->select('thcv.COL_PRIMARY_KEY', false);
			$this->db->from($this->config->item('table_name') . ' thcv');
			$this->db->where('thcv.COL_PRIMARY_KEY', 0);
			return $this->db->get();
		}
		$this->db->select('thcv.COL_PRIMARY_KEY, thcv.COL_CALL, thcv.COL_BAND, thcv.COL_MODE, thcv.COL_TIME_ON, station_profile.station_callsign');
		$this->db->from($this->config->item('table_name') . ' thcv');
		$this->db->join('station_profile', 'thcv.station_id = station_profile.station_id');
		$this->db->group_start();
		$this->db->where('thcv.col_band', $band);
		$this->db->or_where('thcv.col_prop_mode', $band);
		$this->db->group_end();
		$this->db->where('date(thcv.col_time_on)', $date);
		$this->db->group_start();
		$this->db->where('thcv.col_mode', $mode);
		$this->db->or_where('thcv.col_submode', $mode);
		$this->db->group_end();
		$this->db->where($this->oqrs_time_match_sql('TIME(thcv.col_time_on)', $time), NULL, false);
		$this->db->where('station_profile.user_id', (int) $this->session->userdata('user_id'));

		return $this->db->get();
	}

	function mark_oqrs_line_as_done($id) {
		$data = array(
			'status' => '2',
	   );
   
	   $this->db->where('id', (int) $id);
	   $this->limit_to_own_stations();
	   $this->db->update('oqrs', $data);

	   $updated = $this->db->affected_rows() > 0;
	   if ($updated) {
		   $this->invalidate_oqrs_count_cache();
	   }
	   return $updated;
	}

	function getQslInfo($station_id) {
		$station_id = (int) $station_id;
		if ($station_id < 1 || !$this->is_public_oqrs_station($station_id)) {
			return '';
		}
		$this->db->select('oqrs_text');
		$this->db->where('station_id', $station_id);
		$this->db->where('oqrs', 1);
		$query = $this->db->get('station_profile');

		if ($query->num_rows() > 0)
		{
			$row = $query->row(); 
			return $row->oqrs_text;
		}

		return '';
	}

	function getOqrsEmailSetting($station_id) {
		$this->db->select('oqrs_email');
		$this->db->where('station_id', (int) $station_id);
		$query = $this->db->get('station_profile');

		if ($query->num_rows() > 0)
		{
			$row = $query->row(); 
			return $row->oqrs_email;
		}

		return '';
	}

	/*
   * @param array $searchCriteria
   * @return array
   */
  public function searchOqrs($searchCriteria) : array {
		$conditions = [];
		$binding = [$searchCriteria['user_id']];

		if ($searchCriteria['de'] !== '') {
			$conditions[] = "station_profile.station_id = ?";
			$binding[] = trim($searchCriteria['de']);
		}
		if ($searchCriteria['dx'] !== '') {
			$conditions[] = "oqrs.requestcallsign LIKE ?";
			$binding[] = '%' . trim($searchCriteria['dx']) . '%';
		}
		if ($searchCriteria['status'] !== '') {
			$conditions[] = "oqrs.status = ?";
			$binding[] = $searchCriteria['status'];
		}

		$where = trim(implode(" AND ", $conditions));
		if ($where != "") {
			$where = "AND $where";
		}

		$limit = $searchCriteria['oqrsResults'];
		// Ensure limit has a valid value, default to 50 if empty or invalid
		if (empty($limit) || (!is_numeric($limit) && $limit !== 'All') || (is_numeric($limit) && $limit <= 0)) {
			$limit = 50;
		}

		if ($limit !== 'All') {
			$limit = (int) $limit;
			if ($limit < 1) {
				$limit = 50;
			}
		}
		$limitClause = ($limit === 'All') ? '' : 'LIMIT ' . (int) $limit;
		
		$sql = "
			SELECT *, DATE_FORMAT(requesttime, \"%Y-%m-%d %H:%i\") as requesttime, DATE_FORMAT(time, \"%H:%i\") as time
			FROM oqrs
			INNER JOIN station_profile ON oqrs.station_id=station_profile.station_id
			WHERE station_profile.user_id =  ?
			$where
			ORDER BY oqrs.id
			$limitClause
		";

		$data = $this->db->query($sql, $binding);

		return $data->result('array');
	}

	public function oqrs_requests($location_list) {
		$location_ids = $this->normalize_location_ids($location_list);
		if (!empty($location_ids)) {
			sort($location_ids, SORT_NUMERIC);
			$cache = $this->get_oqrs_cache();
			$epoch = $cache->get('nav_oqrs_epoch');
			if ($epoch === FALSE) {
				$epoch = '0';
			}
			$cache_key = 'nav_oqrs_count_' . $epoch . '_' . md5(implode(',', $location_ids));
			$cached = $cache->get($cache_key);
			if ($cached !== FALSE) {
				return (int) $cached;
			}

			$this->db->select('COUNT(*) AS number', false);
			$this->db->from('oqrs');
			$this->db->join('station_profile', 'oqrs.station_id = station_profile.station_id');
			$this->db->where_in('oqrs.station_id', $location_ids);
			$this->db->where('status <', 2);
			$query = $this->db->get();
			$row = $query->row();
			$count = $row ? (int) $row->number : 0;
			$cache->save($cache_key, $count, 60);
			return $count;
		} else {
			return 0;
		}
	}

	function getOqrsStationsFromSlug($logbook_id) {
		$this->db->select('station_callsign');
		$this->db->from('station_logbooks_relationship');
		$this->db->join('station_profile', 'station_logbooks_relationship.station_location_id = station_profile.station_id');
		$this->db->where('station_profile.oqrs', 1);
		$this->db->where('station_logbook_id', (int) $logbook_id);
		$query = $this->db->get();

		if ($query->num_rows() > 0) {
			return true;
		} else {
			return false;
		}
	}
}
