<?php

class Stations extends CI_Model {

	private $active_station_cache = array();

    function all_with_count() {

		$this->db->select('station_profile.*, dxcc_entities.name as station_country, dxcc_entities.end as dxcc_end, count('.$this->config->item('table_name').'.station_id) as qso_total');
        $this->db->from('station_profile');
        $this->db->join($this->config->item('table_name'),'station_profile.station_id = '.$this->config->item('table_name').'.station_id','left');
        $this->db->join('dxcc_entities','station_profile.station_dxcc = dxcc_entities.adif','left outer');
       	$this->db->group_by('station_profile.station_id');
		$this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
		$this->db->or_where('station_profile.user_id =', NULL);
		return $this->db->get();
	}

	private function normalize_pota_refs($value) {
		if ($value === null) {
			return '';
		}

		$parts = preg_split('/\s*,\s*/', strtoupper(trim((string)$value)));
		$parts = array_filter($parts, static function ($part) {
			return $part !== '';
		});

		return implode(',', $parts);
	}

	// Returns ALL station profiles regardless of user logged in
	// This is also used by LoTW sync so must not be changed.
	function all() {
		$this->db->select('station_profile.*, dxcc_entities.name as station_country');
		$this->db->from('station_profile');
		$this->db->join('dxcc_entities','station_profile.station_dxcc = dxcc_entities.adif','left outer');
		return $this->db->get();
	}

	function all_of_user($userid = null) {
		if ($userid == null) {
			$userid=$this->session->userdata('user_id'); // Fallback to session-uid, if userid is omitted
		}
		$this->db->select('station_profile.*, dxcc_entities.name as station_country, dxcc_entities.end as dxcc_end');
		$this->db->where('user_id', $userid);
		$this->db->join('dxcc_entities','station_profile.station_dxcc = dxcc_entities.adif','left outer');
		$this->db->order_by('station_profile.station_callsign');
		$this->db->order_by('station_profile.station_profile_name');
		return $this->db->get('station_profile');
	}

	function callsigns_of_user($userid = null) {
		if ($userid == null) {
			$userid=$this->session->userdata('user_id'); // Fallback to session-uid, if userid is omitted
		}
		$this->db->select('distinct(station_profile.station_callsign) as callsign');
		$this->db->where('user_id', $userid);
		return $this->db->get('station_profile');
	}

	/*
	 * Check if a specific station belongs to a specific user
	 * More efficient than fetching all stations and looping
	 */
	function user_owns_station($user_id, $station_id) {
		$this->db->where('station_id', $station_id);
		$this->db->where('user_id', $user_id);
		return $this->db->count_all_results('station_profile') > 0;
	}

	function profile($id) {
		// Clean ID
		$clean_id = $this->security->xss_clean($id);
		$this->db->where('station_id', $clean_id);
		return $this->db->get('station_profile');
	}

	function profile_clean($id) {
		// Clean ID
		$clean_id = $this->security->xss_clean($id);


		$this->db->where('station_id', $clean_id);
		$query = $this->db->get('station_profile');

		$row = $query->row();

		return $row;
	}

	/*
	*	Function: add
	*	Adds post material into the station profile table.
	*/
	function add() {
		// check if user has no active station profile yet
		$station_active = null;
		if ($this->find_active() === '0') {
			$station_active = 1;
		}

		// Check if the state is Canada and get the correct state
		if ($this->input->post('dxcc') == 1 && $this->input->post('station_ca_state') !="") {
			$state = xss_clean($this->input->post('station_ca_state', true));
		} else {
			$state = xss_clean($this->input->post('station_state', true));
		}

		// Create data array with field values
		$data = array(
			'user_id' => $this->session->userdata('user_id'),
			'station_active' => $station_active,
			'station_profile_name' => xss_clean($this->input->post('station_profile_name', true)),
			'station_gridsquare' =>  xss_clean(strtoupper($this->input->post('gridsquare', true))),
			'station_city' =>  xss_clean($this->input->post('city', true)),
			'station_iota' =>  xss_clean(strtoupper($this->input->post('iota', true))),
			'station_sota' =>  xss_clean(strtoupper($this->input->post('sota', true))),
			'station_wwff' =>  xss_clean(strtoupper($this->input->post('wwff', true))),
			'station_pota' =>  $this->normalize_pota_refs($this->input->post('pota', true)),
			'station_wab' =>  xss_clean(strtoupper($this->input->post('wab', true))),
			'station_sig' =>  xss_clean(strtoupper($this->input->post('sig', true))),
			'station_sig_info' =>  xss_clean(strtoupper($this->input->post('sig_info', true))),
			'station_callsign' =>  xss_clean($this->input->post('station_callsign', true)),
			'station_power' => is_numeric(xss_clean($this->input->post('station_power', true))) ? xss_clean($this->input->post('station_power', true)) : NULL,
			'station_dxcc' =>  xss_clean($this->input->post('dxcc', true)),
			'station_cnty' =>  xss_clean($this->input->post('station_cnty', true)),
			'station_cq' =>  xss_clean($this->input->post('station_cq', true)),
			'station_itu' =>  xss_clean($this->input->post('station_itu', true)),
			'state' =>  $state,
			'eqslqthnickname' => xss_clean($this->input->post('eqslnickname', true)),
			'hrdlog_username' => xss_clean($this->input->post('hrdlog_username', true)),
			'hrdlog_code' => xss_clean($this->input->post('hrdlog_code', true)),
			'hrdlogrealtime' => xss_clean($this->input->post('hrdlogrealtime', true)),
			'clublogrealtime' => xss_clean($this->input->post('clublogrealtime', true)),
			'clublogcron' => xss_clean($this->input->post('clublogcron', true)),
			'qrzapikey' => xss_clean($this->input->post('qrzapikey', true)),
			'qrzrealtime' => xss_clean($this->input->post('qrzrealtime', true)),
			'oqrs' => xss_clean($this->input->post('oqrs', true)),
			'oqrs_email' => xss_clean($this->input->post('oqrsemail', true)),
			'oqrs_text' => xss_clean($this->input->post('oqrstext', true)),
			'webadifapikey' => xss_clean($this->input->post('webadifapikey', true)),
			'webadifapiurl' => 'https://qo100dx.club/api',
			'webadifrealtime' => xss_clean($this->input->post('webadifrealtime', true)),
		);

		// Insert Records & return insert id //
		if ($this->db->insert('station_profile', $data)===true) {
			$this->invalidate_station_dashboard_caches($data['user_id']);
			$station_user_list = $this->all_of_user()->result();
			if ((count($station_user_list)>0) && (isset($station_user_list[intval(count($station_user_list)-1)]->station_id))) {
				return $station_user_list[intval(count($station_user_list)-1)]->station_id;
			}
		}
	}

	private function invalidate_station_dashboard_caches($user_ids) {
		$ids = is_array($user_ids) ? $user_ids : array($user_ids);
		$unique_ids = array();
		foreach ($ids as $id) {
			$uid = (int) $id;
			if ($uid > 0) {
				$unique_ids[$uid] = $uid;
			}
		}
		if (empty($unique_ids)) {
			return;
		}
		$CI =& get_instance();
		$CI->load->model('setup_model');
		$CI->load->model('clublog_model');
		foreach ($unique_ids as $uid) {
			$CI->setup_model->invalidate_user_setup_counts_cache($uid);
			$CI->clublog_model->invalidate_station_warning_cache($uid);
		}
	}

	function edit() {

		// Check if the state is Canada and get the correct state
		if ($this->input->post('dxcc') == 1 && $this->input->post('station_ca_state') !="") {
			$state = xss_clean($this->input->post('station_ca_state', true));
		} else {
			$state =  xss_clean($this->input->post('station_state', true));
		}

		$data = array(
			'station_profile_name' => xss_clean($this->input->post('station_profile_name', true)),
			'station_gridsquare' => xss_clean(strtoupper($this->input->post('gridsquare', true))),
			'station_city' => xss_clean($this->input->post('city', true)),
			'station_iota' => xss_clean(strtoupper($this->input->post('iota', true))),
			'station_sota' => xss_clean($this->input->post('sota', true)),
			'station_wwff' => xss_clean($this->input->post('wwff', true)),
			'station_pota' => $this->normalize_pota_refs($this->input->post('pota', true)),
			'station_wab' => xss_clean($this->input->post('wab', true)),
			'station_sig' => xss_clean($this->input->post('sig', true)),
			'station_sig_info' => xss_clean($this->input->post('sig_info', true)),
			'station_callsign' => xss_clean($this->input->post('station_callsign', true)),
			'station_power' => is_numeric(xss_clean($this->input->post('station_power', true))) ? xss_clean($this->input->post('station_power', true)) : NULL,
			'station_dxcc' => xss_clean($this->input->post('dxcc', true)),
			'station_cnty' => xss_clean($this->input->post('station_cnty', true)),
			'station_cq' => xss_clean($this->input->post('station_cq', true)),
			'station_itu' => xss_clean($this->input->post('station_itu', true)),
			'state' => $state,
			'eqslqthnickname' => xss_clean($this->input->post('eqslnickname', true)),
			'hrdlog_username' => xss_clean($this->input->post('hrdlog_username', true)),
			'hrdlog_code' => xss_clean($this->input->post('hrdlog_code', true)),
			'hrdlogrealtime' => xss_clean($this->input->post('hrdlogrealtime', true)),
			'clublogrealtime' => xss_clean($this->input->post('clublogrealtime', true)),
			'clublogcron' => xss_clean($this->input->post('clublogcron', true)),
			'qrzapikey' => xss_clean($this->input->post('qrzapikey', true)),
			'qrzrealtime' => xss_clean($this->input->post('qrzrealtime', true)),
			'oqrs' => xss_clean($this->input->post('oqrs', true)),
			'oqrs_email' => xss_clean($this->input->post('oqrsemail', true)),
			'oqrs_text' => xss_clean($this->input->post('oqrstext', true)),
			'webadifapikey' => xss_clean($this->input->post('webadifapikey', true)),
			'webadifapiurl' => 'https://qo100dx.club/api',
			'webadifrealtime' => xss_clean($this->input->post('webadifrealtime', true)),
		);

		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->where('station_id', xss_clean($this->input->post('station_id', true)));
		$this->db->update('station_profile', $data);
		$this->invalidate_station_dashboard_caches($this->session->userdata('user_id'));
	}

	function delete($id) {
		// Clean ID
		$clean_id = $this->security->xss_clean($id);

		// do not delete active station
		if ($clean_id === $this->find_active()) {
			return;
		}

		$owner_row = $this->db->select('user_id')->where('station_id', $clean_id)->get('station_profile')->row();
		$owner_id = ($owner_row && isset($owner_row->user_id)) ? $owner_row->user_id : null;

		// Delete QSOs
		$this->db->where('station_id', $id);
		$this->db->delete($this->config->item('table_name'));

		// Delete Station Profile
		$this->db->delete('station_profile', array('station_id' => $clean_id));
		$this->invalidate_station_dashboard_caches(array($owner_id, $this->session->userdata('user_id')));
	}

	function deletelog($id) {
        // Delete QSOs
        $this->db->where('station_id', $id);
        $this->db->delete($this->config->item('table_name'));
    }

	/**
	 * Claim an orphan station location (no owner) for the current user.
	 * Stations already owned by anyone else cannot be claimed.
	 *
	 * @return bool True if ownership was assigned
	 */
	function claim_user($id) {
		$clean_id = (int) $this->security->xss_clean($id);
		if ($clean_id < 1) {
			return false;
		}

		$new_owner_id = $this->session->userdata('user_id');

		$data = array(
			'user_id' => $new_owner_id,
		);

		$this->db->where('station_id', $clean_id);
		$this->db->group_start();
		$this->db->where('user_id IS NULL', null, false);
		$this->db->or_where('user_id', '');
		$this->db->or_where('user_id', 0);
		$this->db->group_end();
		$this->db->update('station_profile', $data);

		if ($this->db->affected_rows() > 0) {
			$this->invalidate_station_dashboard_caches(array($new_owner_id));
			return true;
		}

		return false;
	}

	function ClaimAllStationLocations($id = NULL) {
		// if $id is empty then use session user_id
		if (empty($id)) {
			// Get the first USER ID from user table in the database
			$id = $this->db->get("users")->row()->user_id;
		}

		$affected_users = array($id);
		$existing_owners = $this->db->distinct()->select('user_id')->where('user_id IS NOT NULL', null, false)->get('station_profile')->result();
		foreach ($existing_owners as $owner) {
			$affected_users[] = $owner->user_id;
		}

		$data = array(
				'user_id' => $id,
		);

		$this->db->update('station_profile', $data);
		$this->invalidate_station_dashboard_caches($affected_users);
	}

	function CountAllStationLocations() {
		$this->db->where('user_id =', NULL);
		$query = $this->db->get('station_profile');
		return $query->num_rows();
	}

	function set_active($current, $new) {
		// Clean inputs
		$clean_current = $this->security->xss_clean($current);
		$clean_new = $this->security->xss_clean($new);

		// be sure that stations belong to user
		if ($clean_current != 0) {
			if (!$this->check_station_is_accessible($clean_current)) {
				return;
			}
		}
		if (!$this->check_station_is_accessible($clean_new)) {
			return;
		}

		// Deselect current default
		$current_default = array(
			'station_active' => null,
		);
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->update('station_profile', $current_default);

		// Deselect current default
		$newdefault = array(
			'station_active' => 1,
		);
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->where('station_id', $clean_new);
		$this->db->update('station_profile', $newdefault);

		// QSO entry remembers the last station it saved. Set Active replaces that.
		$this->remember_qso_station($clean_new);
		$this->active_station_cache = array();
	}

	/**
	 * Remember which station QSO entry should open on.
	 * The id lives in the session and in a cookie. Login refreshes the session
	 * from that cookie on every request, and older saves stored the cookie on
	 * the QSO URL only, so a write from Station Locations never replaced it.
	 */
	public function remember_qso_station($station_id) {
		$station_id = (string) $station_id;
		if ($station_id === '' || $station_id === '0') {
			return;
		}

		$this->session->set_userdata('station_profile_id', $station_id);
		$_COOKIE['station_profile_id'] = $station_id;

		$expires = time() + 3600 * 24 * 99;
		foreach ($this->qso_station_cookie_paths() as $path) {
			setcookie('station_profile_id', $station_id, $expires, $path);
		}
	}

	/**
	 * Paths a station_profile_id cookie may already exist on.
	 * setcookie() with no path uses the request directory, so a save from
	 * /index.php/qso and a save from /index.php/qso/ajax_saveqso are different cookies.
	 */
	private function qso_station_cookie_paths() {
		$paths = array('/');

		$configured = $this->config->item('cookie_path');
		if (is_string($configured) && $configured !== '') {
			$paths[] = $configured;
		}

		$script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';
		if ($script !== '' && $script !== '/') {
			$paths[] = $script;
			$paths[] = rtrim($script, '/') . '/qso';
		}

		$base = parse_url((string) $this->config->item('base_url'), PHP_URL_PATH);
		$base = is_string($base) ? rtrim($base, '/') : '';
		$index = trim((string) $this->config->item('index_page'), '/');
		if ($base !== '' && $base !== '/') {
			$paths[] = $base . '/qso';
			if ($index !== '') {
				$paths[] = $base . '/' . $index;
				$paths[] = $base . '/' . $index . '/qso';
			}
		} else {
			$paths[] = '/qso';
			if ($index !== '') {
				$paths[] = '/' . $index;
				$paths[] = '/' . $index . '/qso';
			}
		}

		$clean = array();
		foreach ($paths as $path) {
			if (!is_string($path) || $path === '' || $path[0] !== '/') {
				continue;
			}
			$clean[$path] = true;
		}

		return array_keys($clean);
	}

	private function get_active_station_summary() {
		$user_id = $this->session->userdata('user_id');
		$cache_key = (string) $user_id;
		if (array_key_exists($cache_key, $this->active_station_cache)) {
			return $this->active_station_cache[$cache_key];
		}

		$this->db->select('station_id, station_gridsquare, station_profile_name');
		$this->db->where('user_id', $user_id);
		$this->db->where('station_active', 1);
		$this->db->limit(1);
		$query = $this->db->get('station_profile');

		$row = ($query->num_rows() >= 1) ? $query->row() : null;
		$this->active_station_cache[$cache_key] = $row;
		return $row;
	}

	public function find_active() {
		$row = $this->get_active_station_summary();
		return ($row !== null) ? $row->station_id : "0";
	}

	public function find_gridsquare() {
		$row = $this->get_active_station_summary();
		return ($row !== null) ? $row->station_gridsquare : "0";
	}

	public function find_name() {
		$row = $this->get_active_station_summary();
		return ($row !== null) ? $row->station_profile_name : "0";
	}

	/**
	 * Attach orphan QSOs (no station_id) that match this profile's identity
	 * fields onto the given station. Target station must belong to the
	 * current user — never rewrite another user's QSOs.
	 *
	 * @return bool True if the update ran
	 */
	public function reassign($id) {
		$clean_id = $this->security->xss_clean($id);

		if (!$this->check_station_is_accessible($clean_id)) {
			return false;
		}

		$this->db->select('station_profile.*, dxcc_entities.name as station_country');
		$this->db->where('station_profile.station_id', $clean_id);
		$this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
		$this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');
		$query = $this->db->get('station_profile');

		$row = $query->row();
		if (!$row) {
			return false;
		}

		$data = array(
			'station_id' => $clean_id,
		);

		$this->db->where('COL_STATION_CALLSIGN', $row->station_callsign);

		if ($row->station_iota != "") {
			$this->db->where('COL_MY_IOTA', $row->station_iota);
		}

		if ($row->station_sota != "") {
			$this->db->where('COL_MY_SOTA_REF', $row->station_sota);
		}

		if ($row->station_wwff != "") {
			$this->db->where('COL_MY_WWFF_REF', $row->station_wwff);
		}

		if ($row->station_pota != "") {
			$this->db->where('COL_MY_POTA_REF', $row->station_pota);
		}

		if ($row->station_sig != "") {
			$this->db->where('COL_MY_SIG', $row->station_sig);
		}

		if ($row->station_sig_info != "") {
			$this->db->where('COL_MY_SIG_INFO', $row->station_sig_info);
		}

		$this->db->where('COL_MY_COUNTRY', $row->station_country);

		if (strpos($row->station_gridsquare, ',') !== false) {
			$this->db->where('COL_MY_VUCC_GRIDS', $row->station_gridsquare);
		} else {
			$this->db->where('COL_MY_GRIDSQUARE', $row->station_gridsquare);
		}

		// Only QSOs that still have no station — never re-point another user's log.
		$this->db->group_start();
		$this->db->where('station_id IS NULL', null, false);
		$this->db->or_where('station_id', '');
		$this->db->group_end();

		$this->db->update($this->config->item('table_name'), $data);

		return true;
	}

    function profile_exists() {
	    $query = $this->db->get('station_profile');
		if($query->num_rows() >= 1) {
	    	return 1;
	    } else {
	    	return 0;
	    }
    }

    function stations_with_hrdlog_code() {
       $sql = "SELECT station_profile.station_id, station_profile.station_profile_name, station_profile.station_callsign, modc.modcount, notc.notcount, totc.totcount
                FROM station_profile
                LEFT OUTER JOIN (
                            SELECT count(*) modcount, station_id
                    FROM ". $this->config->item('table_name') .
                    " WHERE COL_HRDLOG_QSO_UPLOAD_STATUS = 'M'
                    group by station_id
                ) as modc on station_profile.station_id = modc.station_id
                LEFT OUTER JOIN (
                            SELECT count(*) notcount, station_id
                    FROM " . $this->config->item('table_name') .
                    " WHERE (coalesce(COL_HRDLOG_QSO_UPLOAD_STATUS, '') = ''
                    or COL_HRDLOG_QSO_UPLOAD_STATUS = 'N')
                    group by station_id
                ) as notc on station_profile.station_id = notc.station_id
                LEFT OUTER JOIN (
                    SELECT count(*) totcount, station_id
                    FROM " . $this->config->item('table_name') .
                    " WHERE COL_HRDLOG_QSO_UPLOAD_STATUS = 'Y'
                    group by station_id
                ) as totc on station_profile.station_id = totc.station_id
                WHERE coalesce(station_profile.hrdlog_code, '') <> '' AND coalesce(station_profile.hrdlog_username, '') <> ''
				 AND station_profile.user_id = " . $this->session->userdata('user_id');
        $query = $this->db->query($sql);

        return $query;
    }

    function stations_with_qrz_api_key() {
       $sql = "SELECT station_profile.station_id, station_profile.station_profile_name, station_profile.station_callsign, modc.modcount, notc.notcount, totc.totcount
                FROM station_profile
                LEFT OUTER JOIN (
                            SELECT count(*) modcount, station_id
                    FROM ". $this->config->item('table_name') .
                    " WHERE COL_QRZCOM_QSO_UPLOAD_STATUS = 'M'
                    group by station_id
                ) as modc on station_profile.station_id = modc.station_id
                LEFT OUTER JOIN (
                            SELECT count(*) notcount, station_id
                    FROM " . $this->config->item('table_name') .
                    " WHERE (coalesce(COL_QRZCOM_QSO_UPLOAD_STATUS, '') = ''
                    or COL_QRZCOM_QSO_UPLOAD_STATUS = 'N')
                    group by station_id
                ) as notc on station_profile.station_id = notc.station_id
                LEFT OUTER JOIN (
                    SELECT count(*) totcount, station_id
                    FROM " . $this->config->item('table_name') .
                    " WHERE COL_QRZCOM_QSO_UPLOAD_STATUS = 'Y'
                    group by station_id
                ) as totc on station_profile.station_id = totc.station_id
                WHERE coalesce(station_profile.qrzapikey, '') <> ''
				 AND station_profile.user_id = " . $this->session->userdata('user_id');
        $query = $this->db->query($sql);

        return $query;
    }

	function stations_with_webadif_api_key() {
		$sql="
			SELECT station_profile.station_id, station_profile.station_profile_name, station_profile.station_callsign, notc.c notcount, totc.c totcount
			FROM station_profile
			LEFT OUTER JOIN (
				SELECT qsos.station_id, COUNT(qsos.COL_PRIMARY_KEY) c
				FROM %s qsos
				LEFT JOIN webadif ON qsos.COL_PRIMARY_KEY = webadif.qso_id
				WHERE webadif.qso_id IS NULL AND qsos.COL_SAT_NAME = 'QO-100'
				GROUP BY qsos.station_id
			) notc ON station_profile.station_id = notc.station_id
			LEFT JOIN (
				SELECT qsos.station_id, COUNT(qsos.COL_PRIMARY_KEY) c
				FROM %s qsos
				WHERE qsos.COL_SAT_NAME = 'QO-100'
				GROUP BY qsos.station_id
			) totc ON station_profile.station_id = totc.station_id
			WHERE COALESCE(station_profile.webadifapikey, '') <> ''
			AND COALESCE(station_profile.webadifapiurl, '') <> ''
			AND station_profile.user_id = %d
		";
		$sql=sprintf(
			$sql,
			$this->config->item('table_name'),
			$this->config->item('table_name'),
			$this->session->userdata('user_id')
		);
		return $this->db->query($sql);
	}

    /*
	*	Function: are_eqsl_nicks_defined
	*	Description: Returns number of station profiles with eqslnicknames
    */
    function are_eqsl_nicks_defined() {
    	$this->db->select('eqslqthnickname');
    	$this->db->where('eqslqthnickname IS NOT NULL');
    	$this->db->where('eqslqthnickname !=', '');
		$this->db->from('station_profile');
		$query = $this->db->get();

		return $query->num_rows();
    }

	public function check_station_is_accessible($id) {
		// check if station belongs to user
		$this->db->select('station_id');
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->where('station_id', $id);
		$query = $this->db->get('station_profile');
		if ($query->num_rows() == 1) {
			return true;
		}
		return false;
	}

	public function get_station_power($id) {
		$this->db->select('station_power');
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->where('station_id', $id);
		$query = $this->db->get('station_profile');
		if($query->num_rows() >= 1) {
			foreach ($query->result() as $row)
			{
				return $row->station_power;
			}
		} else {
			return null;
		}
	}

	public function check_station_against_user($stationid, $userid) {
		$this->db->select('station_id');
		$this->db->where('user_id', $userid);
		$this->db->where('station_id', $stationid);
		$query = $this->db->get('station_profile');
		if ($query->num_rows() == 1) {
			return true;
		}
		return false;
	}

	public function check_station_against_callsign($stationid, $callsign) {
		$this->db->select('station_id');
		$this->db->where('station_callsign', $callsign);
		$this->db->where('station_id', $stationid);
		$query = $this->db->get('station_profile');
		if ($query->num_rows() == 1) {
			return true;
		}
		return false;
	}

	// [MAP Custom] get array for json structure (for map) about info's station  //
	public function get_station_array_for_map() {
		$_jsonresult = array();
		list($station_lat, $station_lng) = array(0,0);
		$station_active = $this->profile($this->find_active())->row();

		$CI = &get_instance();
		$CI->load->library('DxccFlag');
		$flag = "";
		if (!empty($station_active)) { 
			$flag = strtolower($CI->dxccflag->getISO($station_active->station_dxcc));
			$flag = '<span class="fi fi-' . $flag .'"></span> ';
			list($station_lat, $station_lng) = $this->qra->qra2latlong($station_active->station_gridsquare); 
		}
		if (($station_lat!=0)&&($station_lng!=0)) { $_jsonresult = array('lat'=>$station_lat,'lng'=>$station_lng,'html'=>$station_active->station_gridsquare,'label'=>$station_active->station_profile_name,'icon'=>'stationIcon','flag'=>$flag); }
		return (count($_jsonresult)>0)?(array('station'=>$_jsonresult)):array();
	}
}

?>
