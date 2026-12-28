<?php

class Clublog_model extends CI_Model {

	function get_clublog_users() {
		$this->db->select('user_clublog_name, user_clublog_password, user_id');
		$this->db->where('coalesce(user_clublog_name, "") != ""');
		$this->db->where('coalesce(user_clublog_password, "") != ""');
		$query = $this->db->get($this->config->item('auth_table'));
		return $query->result();
	}

	function get_clublog_auth_info($username) {
		$this->db->select('user_name, user_clublog_name, user_clublog_password');
		$this->db->where('user_name', $username);
		$query = $this->db->get($this->config->item('auth_table'));
		return $row = $query->row_array();
	}

	function user_has_clublog_credentials($user_id) {
		$this->db->select('user_id');
		$this->db->from($this->config->item('auth_table'));
		$this->db->where('user_id', $user_id);
		$this->db->where('coalesce(user_clublog_name, "") != ""');
		$this->db->where('coalesce(user_clublog_password, "") != ""');

		return $this->db->count_all_results() > 0;
	}

	private function get_clublog_cache() {
		$CI =& get_instance();
		if (!isset($CI->cache)) {
			$CI->load->driver('cache', array('adapter' => 'file'));
		}
		return $CI->cache;
	}

	public function invalidate_station_warning_cache($user_id) {
		$uid = (int) $user_id;
		if ($uid > 0) {
			$this->get_clublog_cache()->delete('clublog_station_warning_' . $uid);
		}
	}

	function user_needs_clublogcron_station_warning($user_id) {
		$uid = (int) $user_id;
		$use_cache = !is_cli() && $uid > 0;
		if ($use_cache) {
			$cached = $this->get_clublog_cache()->get('clublog_station_warning_' . $uid);
			if (is_array($cached) && array_key_exists('warning', $cached)) {
				return (bool) $cached['warning'];
			}
		}

		$needs_warning = false;
		if ($this->user_has_clublog_credentials($user_id)) {
			$flag_col = $this->db->field_exists('clublogcron', 'station_profile') ? 'clublogcron' : 'clublogrealtime';
			$row = $this->db
				->select("COUNT(*) AS total_stations, SUM(CASE WHEN {$flag_col} = 1 THEN 1 ELSE 0 END) AS enabled_stations", FALSE)
				->from('station_profile')
				->where('user_id', $user_id)
				->get()
				->row();

			$needs_warning = ($row && (int) $row->total_stations > 0 && (int) $row->enabled_stations === 0);
		}

		if ($use_cache) {
			$this->get_clublog_cache()->save(
				'clublog_station_warning_' . $uid,
				array('warning' => $needs_warning),
				600
			);
		}

		return $needs_warning;
	}

	// function to reset clublog fields for the user in the auth table
	function reset_clublog_user_fields($user_id, $notify_user = false, $reset_context = '', $set_flash_warning = false) {
		$data = array(
			'user_clublog_name' => null,
			'user_clublog_password' => null,
		);

		$this->db->where('user_id', $user_id);
		$updated = $this->db->update($this->config->item('auth_table'), $data);

		if ($updated) {
			$this->invalidate_station_warning_cache($user_id);
		}

		if ($updated && $notify_user) {
			$this->send_clublog_credentials_reset_email($user_id, $reset_context);
		}

		if ($updated && $set_flash_warning && isset($this->session) && method_exists($this->session, 'userdata') && method_exists($this->session, 'set_flashdata')) {
			if ((int) $this->session->userdata('user_id') === (int) $user_id) {
				$this->session->set_flashdata('warning', 'Your Clublog credentials were cleared after an authorization failure. Please update your Clublog email and password in your account settings.');
			}
		}

		return $updated;
	}

	private function send_clublog_credentials_reset_email($user_id, $reset_context = '') {
		if ($this->optionslib->get_option('emailProtocol') == '') {
			log_message('info', 'Email not configured - skipping Clublog credentials reset notification for user ID: ' . $user_id);
			return false;
		}

		$this->db->select('user_email, user_callsign, user_firstname, user_lastname, user_name');
		$this->db->from($this->config->item('auth_table'));
		$this->db->where('user_id', $user_id);
		$query = $this->db->get();

		if ($query->num_rows() === 0) {
			log_message('error', 'Clublog credentials reset notification failed: user not found for user ID: ' . $user_id);
			return false;
		}

		$user = $query->row();
		if (empty($user->user_email) || !filter_var($user->user_email, FILTER_VALIDATE_EMAIL)) {
			log_message('error', 'Clublog credentials reset notification skipped: invalid or missing email for user ID: ' . $user_id);
			return false;
		}

		$email_data = array(
			'user_firstname' => $user->user_firstname,
			'user_lastname' => $user->user_lastname,
			'user_callsign' => $user->user_callsign,
			'user_name' => $user->user_name,
			'base_url' => base_url(),
			'reset_context' => $reset_context,
		);

		$message = $this->load->view('email/clublog_credentials_reset', $email_data, true);

		$this->load->library('mailer');
		$result = $this->mailer->send($user->user_email, 'Cloudlog - Clublog Credentials Reset', $message);

		if (!$result['sent']) {
			log_message('error', 'Failed to send Clublog credentials reset email to ' . $user->user_email . '. Error: ' . $result['error']);
			return false;
		}

		log_message('info', 'Clublog credentials reset notification sent to ' . $user->user_email);
		return true;
	}

	function mark_qsos_sent($station_id) {
		$data = array(
	        'COL_CLUBLOG_QSO_UPLOAD_DATE' => date('Y-m-d'),
	        'COL_CLUBLOG_QSO_UPLOAD_STATUS' => "Y",
		);

		$this->db->where("station_id", $station_id);
		$this->db->group_start();
		$this->db->where("COL_CLUBLOG_QSO_UPLOAD_STATUS", null);
		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "");
	    		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "N");
	    		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "M");
		$this->db->group_end();
		$this->db->update($this->config->item('table_name'), $data);
	}

	function mark_qso_sent($qso_id) {
		$data = array(
	        'COL_CLUBLOG_QSO_UPLOAD_DATE' => date('Y-m-d'),
	        'COL_CLUBLOG_QSO_UPLOAD_STATUS' => "Y",
		);

		$this->db->where("COL_PRIMARY_KEY", $qso_id);
		$this->db->update($this->config->item('table_name'), $data);
	}

	function get_last_five($station_id) {
		$this->db->where('station_id', $station_id);
		$this->db->group_start();
	    $this->db->where("COL_CLUBLOG_QSO_UPLOAD_STATUS", null);
	    $this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "");
	    $this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "N");
		$this->db->group_end();
	    $this->db->limit(5); 
	    $query = $this->db->get($this->config->item('table_name'));

	    return $query;
	}

	function mark_all_qsos_notsent($station_id) {
		$data = array(
	        'COL_CLUBLOG_QSO_UPLOAD_DATE' => null,
	        'COL_CLUBLOG_QSO_UPLOAD_STATUS' => "M",
	        'COL_CLUBLOG_QSO_UPLOAD_STATUS' => "N",
		);

		$this->db->where("station_id", $station_id);
		$this->db->where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "Y");
		$this->db->update($this->config->item('table_name'), $data);
	}

	function get_clublog_qsos($station_id){
		$this->db->select('*, dxcc_entities.name as station_country');
		$this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
		$this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');
		$this->db->where($this->config->item('table_name').'.station_id', $station_id);
		$this->db->group_start();
		$this->db->where("COL_CLUBLOG_QSO_UPLOAD_STATUS", null);
		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "");
		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "M");
		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "N");
		$this->db->group_end();
	
		$query = $this->db->get($this->config->item('table_name'));

		return $query;
	  }

	  function all_with_count($userid) {
		$this->db->select('station_profile.station_id, station_profile.station_callsign, station_profile.user_id, count('.$this->config->item('table_name').'.station_id) as qso_total');
        $this->db->from('station_profile');
        $this->db->join($this->config->item('table_name'),'station_profile.station_id = '.$this->config->item('table_name').'.station_id','left');
       	$this->db->group_by('station_profile.station_id');
		$this->db->where('station_profile.user_id', $userid);
		if ($this->db->field_exists('clublogcron', 'station_profile')) {
			$this->db->where('station_profile.clublogcron', 1);
		} else {
			$this->db->where('station_profile.clublogrealtime', 1);
		}
		$this->db->group_start();
		$this->db->where("COL_CLUBLOG_QSO_UPLOAD_STATUS", null);
		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "");
		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "M");
		$this->db->or_where("COL_CLUBLOG_QSO_UPLOAD_STATUS", "N");
		$this->db->group_end();
		
        return $this->db->get();
	}

	// Station callsigns the user sends to Club Log, each with the station ids that use it.
	function download_callsigns($userid) {
		$this->db->select('UPPER(TRIM(station_callsign)) AS callsign, GROUP_CONCAT(station_id) AS station_ids', FALSE);
		$this->db->from('station_profile');
		$this->db->where('user_id', $userid);
		$this->db->where('COALESCE(station_callsign, "") != ""', NULL, FALSE);
		if ($this->db->field_exists('clublogcron', 'station_profile')) {
			$this->db->group_start();
			$this->db->where('clublogcron', 1);
			$this->db->or_where('clublogrealtime', 1);
			$this->db->group_end();
		} else {
			$this->db->where('clublogrealtime', 1);
		}
		$this->db->group_by('UPPER(TRIM(station_callsign))');
		$rows = array();
		foreach ($this->db->get()->result() as $row) {
			$rows[] = array('callsign' => $row->callsign, 'station_ids' => array_map('intval', explode(',', $row->station_ids)));
		}
		return $rows;
	}

	// Day of the newest match already stored for these stations, or null for a first download.
	function last_download_date($station_ids) {
		$this->db->select_max('COL_CLUBLOG_QSO_DOWNLOAD_DATE', 'last');
		$this->db->where_in('station_id', $station_ids);
		$this->db->where('COL_CLUBLOG_QSO_DOWNLOAD_STATUS', 'Y');
		$row = $this->db->get($this->config->item('table_name'))->row();
		return ($row && $row->last) ? $row->last : null;
	}

	// QSOs with this callsign within the match window, as ['id', 'time', 'band', 'status'].
	function match_candidates($callsign, $time, $station_ids, $window_seconds) {
		$at = strtotime($time . ' UTC');
		$this->db->select('COL_PRIMARY_KEY, COL_TIME_ON, COL_BAND, COL_CLUBLOG_QSO_DOWNLOAD_STATUS');
		$this->db->where('COL_CALL', $callsign);
		$this->db->where_in('station_id', $station_ids);
		$this->db->where('COL_TIME_ON >=', gmdate('Y-m-d H:i:s', $at - $window_seconds));
		$this->db->where('COL_TIME_ON <=', gmdate('Y-m-d H:i:s', $at + $window_seconds));
		$rows = array();
		foreach ($this->db->get($this->config->item('table_name'))->result() as $row) {
			$rows[] = array('id' => (int) $row->COL_PRIMARY_KEY, 'time' => $row->COL_TIME_ON, 'band' => $row->COL_BAND, 'status' => $row->COL_CLUBLOG_QSO_DOWNLOAD_STATUS);
		}
		return $rows;
	}

	// Marks the QSO each match belongs to. Returns how many were newly confirmed.
	function apply_matches($matches, $station_ids) {
		$this->load->library('clublog_matches');
		$ids_to_mark = array();
		foreach ($matches as $match) {
			$candidates = $this->match_candidates($match['call'], $match['time'], $station_ids, Clublog_matches::WINDOW_SECONDS);
			$id = $this->clublog_matches->pick($match, $candidates);
			if ($id !== null && !isset($ids_to_mark[$id])) {
				foreach ($candidates as $c) {
					if ($c['id'] === $id && $c['status'] !== 'Y') {
						$ids_to_mark[$id] = true;
						break;
					}
				}
			}
		}

		if (!empty($ids_to_mark)) {
			$this->mark_qsos_matched_batch(array_keys($ids_to_mark));
		}

		return count($ids_to_mark);
	}

	function mark_qso_matched($qso_id) {
		$this->db->where('COL_PRIMARY_KEY', $qso_id);
		$this->db->update($this->config->item('table_name'), array(
			'COL_CLUBLOG_QSO_DOWNLOAD_STATUS' => 'Y',
			'COL_CLUBLOG_QSO_DOWNLOAD_DATE' => gmdate('Y-m-d H:i:s'),
		));
	}

	function mark_qsos_matched_batch(array $qso_ids) {
		if (empty($qso_ids)) {
			return;
		}
		$now = gmdate('Y-m-d H:i:s');
		$qso_ids = array_values(array_unique(array_map('intval', $qso_ids)));
		foreach (array_chunk($qso_ids, 1000) as $chunk) {
			$this->db->where_in('COL_PRIMARY_KEY', $chunk);
			$this->db->update($this->config->item('table_name'), array(
				'COL_CLUBLOG_QSO_DOWNLOAD_STATUS' => 'Y',
				'COL_CLUBLOG_QSO_DOWNLOAD_DATE' => $now,
			));
		}
	}
}

?>
