<?php

/* user_model.php
 *
 * This model implements user authentication and authorization
 *
 */


// Uses 'phpass' from http://www.openwall.com/phpass/ to implement password hashing
// TODO migration away from this?
//require_once('application/third_party/PasswordHash.php');

class User_Model extends CI_Model {

	// Refresh full session options at most once per minute during validate_session();
	// explicit callers (login, profile edit, logbook switch, eQSL mappings) still
	// call update_session() directly for immediate updates.
	const SESSION_REFRESH_INTERVAL = 60;

	/** Password-reset codes expire after this many seconds. */
	const PASSWORD_RESET_TTL = 3600;

	/** Failed login attempts allowed per IP / username before a cool-down. */
	const LOGIN_RATE_LIMIT = 5;
	const LOGIN_RATE_WINDOW = 900;

	/** Forgot-password requests allowed per IP and per email. */
	const FORGOT_IP_RATE_LIMIT = 5;
	const FORGOT_IP_RATE_WINDOW = 900;
	const FORGOT_EMAIL_RATE_LIMIT = 3;
	const FORGOT_EMAIL_RATE_WINDOW = 3600;

	private $validated_user_id = null;
	private $validated_user_row = null;

	// FUNCTION: object get($username)
	// Retrieve a user
	function get($username) {
		// Clean ID
		$clean_username = $this->security->xss_clean($username);

		$this->db->where('user_name', $clean_username);
		$r = $this->db->get($this->config->item('auth_table'));
		return $r;
	}

	// FUNCTION: object get_by_id($id)
	// Retrieve a user by user ID
	function get_by_id($id) {
				// Clean ID
		$clean_id = $this->security->xss_clean($id);

		$this->db->where('user_id', $clean_id);
		$r = $this->db->get($this->config->item('auth_table'));
		return $r;
	}

	// FUNCTION: object get_all_lotw_users
	// Returns all users with lotw details
	function get_all_lotw_users() {
		$this->db->where('user_lotw_name !=', null);
		$this->db->where('user_lotw_name !=', "");
		$r = $this->db->get($this->config->item('auth_table'));
		return $r;
	}

	// FUNCTION: object get_by_email($email)
	// Retrieve a user by email address
	function get_by_email($email) {

		$clean_email = $this->security->xss_clean($email);

		$this->db->where('user_email', $clean_email);
		$r = $this->db->get($this->config->item('auth_table'));
		return $r;
	}

	// Case-insensitive, accent-sensitive email lookup without requiring utf8mb4_bin on the column
	function get_by_email_exact($email) {
		$email = trim((string) $email);
		if ($email === '') {
			return $this->db->get_where($this->config->item('auth_table'), array('user_id' => 0));
		}
		$clean_email = $this->security->xss_clean($email);
		$this->db->where('user_email', $clean_email);
		$query = $this->db->get($this->config->item('auth_table'));
		$typed_lower = mb_strtolower($email, 'UTF-8');
		$exact_match_user_id = null;
		foreach ($query->result() as $row) {
			if (mb_strtolower($row->user_email, 'UTF-8') === $typed_lower) {
				if ($exact_match_user_id !== null) {
					return $this->db->get_where($this->config->item('auth_table'), array('user_id' => 0));
				}
				$exact_match_user_id = (int) $row->user_id;
			}
		}
		if ($exact_match_user_id === null) {
			return $this->db->get_where($this->config->item('auth_table'), array('user_id' => 0));
		}
		return $this->db->get_where($this->config->item('auth_table'), array('user_id' => $exact_match_user_id));
	}

	// FUNCTION: object get_by_callsign($callsign)
	// Retrieve a user by callsign (case-insensitive)
	function get_by_callsign($callsign) {

		$clean_callsign = $this->security->xss_clean($callsign);

		$this->db->where('user_callsign', $clean_callsign);
		$r = $this->db->get($this->config->item('auth_table'));
		return $r;
	}

	/*
	 * Function: check_email_address
	 *
	 * Checks if an email address is already in use
	 *
	 * @param string $email
	 */
	function check_email_address($email) {
		return $this->get_by_email_exact($email)->num_rows() > 0;
	}

	private function hash_reset_code($reset_code) {
		return hash('sha256', (string) $reset_code);
	}

	private function is_hashed_reset_code($stored) {
		return (bool) preg_match('/^[a-f0-9]{64}$/i', (string) $stored);
	}

	private function is_legacy_reset_code($stored) {
		$stored = (string) $stored;
		return $stored !== '' && strlen($stored) === 50 && !$this->is_hashed_reset_code($stored);
	}

	private function reset_code_matches($stored, $submitted) {
		$submitted = trim((string) $submitted);
		$stored = (string) $stored;
		if ($submitted === '' || $stored === '') {
			return false;
		}
		if ($this->is_hashed_reset_code($stored)) {
			return hash_equals($stored, $this->hash_reset_code($submitted));
		}
		if ($this->is_legacy_reset_code($stored)) {
			return hash_equals($stored, $submitted);
		}
		return false;
	}

	private function apply_reset_code_lookup_where($submitted) {
		$submitted = trim((string) $submitted);
		$this->db->group_start();
		$this->db->where('reset_password_code', $this->hash_reset_code($submitted));
		if (!$this->is_hashed_reset_code($submitted)) {
			$this->db->or_where('reset_password_code', $submitted);
		}
		$this->db->group_end();
	}

	private function find_user_by_reset_code($reset_code) {
		$reset_code = trim((string) $reset_code);
		if ($reset_code === '') {
			return false;
		}
		$this->db->select('user_id, reset_password_code, reset_password_date');
		$this->apply_reset_code_lookup_where($reset_code);
		$query = $this->db->get($this->config->item('auth_table'));
		if ($query->num_rows() !== 1) {
			return false;
		}
		$row = $query->row();
		if (!$this->reset_code_matches($row->reset_password_code, $reset_code)) {
			return false;
		}
		return $row;
	}

	function get_user_email_by_id($id) {

		$clean_id = $this->security->xss_clean($id);

		$this->db->where('user_id', $clean_id);
		$query = $this->db->get($this->config->item('auth_table'));

		$r = $query->row();
		return $r->user_email;
	}

	function hasQrzKey($user_id) {
		$user_id = (int) $user_id;
		$this->db->where('station_profile.qrzapikey is not null');
		$this->db->where('station_profile.qrzapikey != ""');
		$this->db->join('station_profile', 'station_profile.user_id = '.$this->config->item('auth_table').'.user_id');
		$this->db->where('station_profile.user_id', $user_id);
		$query = $this->db->get($this->config->item('auth_table'));

		$ret = $query->row();
		if ($ret->user_email ?? '' != '') {
			return $ret->user_email;
		} else {
			return '';
		}
	}

	function get_email_address($station_id) {
		$this->db->where('station_id', (int) $station_id);
		$this->db->join('station_profile', 'station_profile.user_id = '.$this->config->item('auth_table').'.user_id');
		$query = $this->db->get($this->config->item('auth_table'));

		$ret = $query->row();
		return $ret->user_email;
	}

	// FUNCTION: bool exists($username)
	// Check if a user exists (by username)
	function exists($username) {
		$clean_username = $this->security->xss_clean($username);
		if($this->get($clean_username)->num_rows() == 0) {
			return 0;
		} else {
			return 1;
		}
	}

	// FUNCTION: bool exists_by_id($id)
	// Check if a user exists (by user ID)
	function exists_by_id($id) {
		$clean_id = $this->security->xss_clean($id);

		if($this->get_by_id($clean_id)->num_rows() == 0) {
			return 0;
		} else {
			return 1;
		}
	}

	// FUNCTION: bool exists_by_email($email)
	// Check if a user exists (by email address)
	function exists_by_email($email) {
		if($this->get_by_email($email)->num_rows() == 0) {
			return 0;
		} else {
			return 1;
		}
	}

	// FUNCTION: bool exists_by_callsign($callsign, $exclude_user_id = NULL)
	// Check if a user exists (by callsign), optionally excluding one user ID
	function exists_by_callsign($callsign, $exclude_user_id = NULL) {
		$clean_callsign = $this->security->xss_clean($callsign);

		$this->db->where('user_callsign', $clean_callsign);
		if ($exclude_user_id !== NULL && $exclude_user_id !== '') {
			$this->db->where('user_id !=', $this->security->xss_clean($exclude_user_id));
		}

		$query = $this->db->get($this->config->item('auth_table'));

		if($query->num_rows() == 0) {
			return 0;
		} else {
			return 1;
		}
	}

	function count_admin_users() {
		$this->db->where('user_type', 99);
		return $this->db->count_all_results($this->config->item('auth_table'));
	}

	function would_remove_last_admin($user_id, $new_user_type) {
		if ((string) $new_user_type === '99') {
			return false;
		}

		$user = $this->get_by_id($user_id);
		if ($user->num_rows() === 0) {
			return false;
		}

		if ((int) $user->row()->user_type !== 99) {
			return false;
		}

		return $this->count_admin_users() <= 1;
	}

	// FUNCTION: bool add($username, $password, $email, $type)
	// Add a user
	function add($username, $password, $email, $type, $firstname, $lastname, $callsign, $locator, $timezone,
		$measurement, $user_date_format, $user_stylesheet, $user_qth_lookup, $user_sota_lookup, $user_wwff_lookup,
		$user_pota_lookup, $user_show_notes, $user_column1, $user_column2, $user_column3, $user_column4, $user_column5,
		$user_show_profile_image, $user_previous_qsl_type, $user_amsat_status_upload, $user_mastodon_url,
		$user_default_band, $user_default_confirmation, $user_qso_end_times, $user_quicklog, $user_quicklog_enter,
		$language, $user_hamsat_key, $user_hamsat_workable_only, $callbook_type, $callbook_username, $callbook_password,
		$user_winkey = 0, $user_winkey_websocket = 0, $user_remote_operation = 0) {
		// Check that the user isn't already used
		if(!$this->exists($username)) {
			$data = array(
				'user_name' => xss_clean($username),
				'user_password' => $this->_hash($password),
				'user_email' => xss_clean($email),
				'user_type' => xss_clean($type),
			'user_firstname' => xss_clean($firstname),
			'user_lastname' => xss_clean($lastname),
			'user_callsign' => strtoupper(xss_clean($callsign)),
			'user_locator' => xss_clean($locator),
			'user_timezone' => (int)$timezone,
				'user_measurement_base' => xss_clean($measurement),
				'user_date_format' => xss_clean($user_date_format),
				'user_stylesheet' => $this->optionslib->normalize_theme(xss_clean($user_stylesheet)),
				'user_qth_lookup' => (int)$user_qth_lookup,
				'user_sota_lookup' => (int)$user_sota_lookup,
				'user_wwff_lookup' => (int)$user_wwff_lookup,
				'user_pota_lookup' => (int)$user_pota_lookup,
				'user_show_notes' => (int)$user_show_notes,
				'user_column1' => xss_clean($user_column1),
				'user_column2' => xss_clean($user_column2),
				'user_column3' => xss_clean($user_column3),
				'user_column4' => xss_clean($user_column4),
				'user_column5' => xss_clean($user_column5),
				'user_show_profile_image' => (int)$user_show_profile_image,
				'user_previous_qsl_type' => (int)$user_previous_qsl_type,
				'user_amsat_status_upload' => (int)$user_amsat_status_upload,
				'user_mastodon_url' => xss_clean($user_mastodon_url),
				'user_default_band' => xss_clean($user_default_band),
				'user_default_confirmation' => xss_clean($user_default_confirmation),
				'user_qso_end_times' => (int)$user_qso_end_times,
				'user_quicklog' => (int)$user_quicklog,
				'user_quicklog_enter' => xss_clean($user_quicklog_enter),
				'language' => xss_clean($language),
				'winkey' => (int)$user_winkey,
				'winkey_websocket' => (int)$user_winkey_websocket,
				'remote_operation' => (int)$user_remote_operation,
				'user_eqsl_qth_nickname' => "",
			);

			// Check the password is valid
			if($data['user_password'] == EPASSWORDINVALID) {
				return EPASSWORDINVALID;
			}

			// Check the email address isn't in use
			if($this->exists_by_email($email)) {
				return EEMAILEXISTS;
			}

			// Check the callsign isn't in use
			if($this->exists_by_callsign($callsign)) {
				return ECALLSIGNEXISTS;
			}

			// Add user and insert bandsettings for user
			$this->db->insert($this->config->item('auth_table'), $data);
			$insert_id = (int) $this->db->insert_id();
			$this->db->query("insert into bandxuser (bandid, userid, active, cq, dok, dxcc, iota, pota, sig, sota, uscounties, was, wwff, vucc) select bands.id, ?, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1 from bands;", array($insert_id));
			$this->db->query("insert into awardxuser (userid, cq, dok, dxcc, ffma, iota, gridmaster_dl, gridmaster_lx, gridmaster_ja, gridmaster_us, gridmaster_uk, gmdxsummer, pota, sig, sota, uscounties, vucc, wab, waja, was, wwff) values (?, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1);", array($insert_id));
			$this->db->query("insert into paper_types (user_id,paper_name,metric,width,orientation,height) SELECT ?, paper_name, metric, width, orientation,height FROM paper_types where user_id = -1;", array($insert_id));

			$this->upsert_user_option($insert_id, 'hamsat', 'hamsat_key', 'api', (string) $user_hamsat_key);
			$this->upsert_user_option($insert_id, 'hamsat', 'hamsat_key', 'workable', (string) $user_hamsat_workable_only);
			$this->upsert_user_option($insert_id, 'oscarwatch', 'api_token', 'value', '');
			$this->upsert_user_option($insert_id, 'oscarwatch', 'status_upload', 'enabled', '0');
			$this->upsert_user_option($insert_id, 'oscarwatch', 'force_amsat', 'enabled', '0');
			$this->upsert_user_option($insert_id, 'callbook', 'callbook_type', 'value', (string) $callbook_type);
			$this->upsert_user_option($insert_id, 'callbook', 'callbook_username', 'value', (string) $callbook_username);

			$this->load->library('encryption');
			$encrypted_password = $this->encryption->encrypt($callbook_password);
			$this->upsert_user_option($insert_id, 'callbook', 'callbook_password', 'value', (string) $encrypted_password);

			return OK;
		} else {
			return EUSERNAMEEXISTS;
		}
	}

	// FUNCTION: bool edit()
	// Edit a user
	function edit($fields) {

		// Check user privileges
		if(($this->session->userdata('user_type') == 99) || ($this->session->userdata('user_id') == $fields['id'])) {
			if($this->exists_by_id($fields['id'])) {
				$data = array(
				'user_name' => xss_clean($fields['user_name']),
				'user_email' => xss_clean($fields['user_email']),
				'user_callsign' => strtoupper(xss_clean($fields['user_callsign'])),
				'user_locator' => xss_clean($fields['user_locator']),
				'user_firstname' => xss_clean($fields['user_firstname']),
					'user_lastname' => xss_clean($fields['user_lastname']),
					'user_timezone' => xss_clean($fields['user_timezone']),
					'user_lotw_name' => xss_clean($fields['user_lotw_name']),
					'user_eqsl_name' => xss_clean($fields['user_eqsl_name']),
					'user_clublog_name' => xss_clean($fields['user_clublog_name']), // Must be a valid email address - Clublog no longer accepts callsigns
					'user_measurement_base' => xss_clean($fields['user_measurement_base']),
					'user_date_format' => xss_clean($fields['user_date_format']),
					'user_stylesheet' => $this->optionslib->normalize_theme(xss_clean($fields['user_stylesheet'])),
					'user_qth_lookup' => xss_clean($fields['user_qth_lookup']),
					'user_sota_lookup' => xss_clean($fields['user_sota_lookup']),
					'user_wwff_lookup' => xss_clean($fields['user_wwff_lookup']),
					'user_pota_lookup' => xss_clean($fields['user_pota_lookup']),
					'user_show_notes' => xss_clean($fields['user_show_notes']),
					'user_column1' => xss_clean($fields['user_column1']),
					'user_column2' => xss_clean($fields['user_column2']),
					'user_column3' => xss_clean($fields['user_column3']),
					'user_column4' => xss_clean($fields['user_column4']),
					'user_column5' => xss_clean($fields['user_column5']),
					'user_show_profile_image' => xss_clean($fields['user_show_profile_image']),
					'user_previous_qsl_type' => (int)$fields['user_previous_qsl_type'],
					'user_amsat_status_upload' => (int)$fields['user_amsat_status_upload'],
					'user_mastodon_url' => xss_clean($fields['user_mastodon_url']),
					'user_default_band' => xss_clean($fields['user_default_band']),
					'user_default_confirmation' => (isset($fields['user_default_confirmation_qsl']) ? 'Q' : '').(isset($fields['user_default_confirmation_lotw']) ? 'L' : '').(isset($fields['user_default_confirmation_eqsl']) ? 'E' : '').(isset($fields['user_default_confirmation_qrz']) ? 'Z' : ''),
					'user_qso_end_times' => xss_clean($fields['user_qso_end_times']),
					'user_quicklog' => xss_clean($fields['user_quicklog']),
					'user_quicklog_enter' => xss_clean($fields['user_quicklog_enter']),
					'language' => xss_clean($fields['language']),
					'winkey' => (isset($fields['user_winkey']) && is_numeric($clean = xss_clean($fields['user_winkey'])) && $clean !== '') ? intval($clean) : 0,
					'winkey_websocket' => isset($fields['user_winkey_websocket']) ? xss_clean($fields['user_winkey_websocket']) : 0,
					'remote_operation' => isset($fields['user_remote_operation']) ? xss_clean($fields['user_remote_operation']) : 0,
				);

				$user_id = (int) $fields['id'];
				$this->upsert_user_option($user_id, 'hamsat', 'hamsat_key', 'api', (string) ($fields['user_hamsat_key'] ?? ''));
				$this->upsert_user_option($user_id, 'hamsat', 'hamsat_key', 'workable', (string) ($fields['user_hamsat_workable_only'] ?? ''));
				$this->upsert_user_option($user_id, 'oscarwatch', 'api_token', 'value', (string) ($fields['user_oscarwatch_token'] ?? ''));
				$this->upsert_user_option($user_id, 'oscarwatch', 'status_upload', 'enabled', (string) (int) ($fields['user_oscarwatch_status_upload'] ?? 0));
				$this->upsert_user_option($user_id, 'oscarwatch', 'force_amsat', 'enabled', (string) (int) ($fields['user_force_amsat_status_upload'] ?? 0));

				// Check to see if the user is allowed to change user levels
				if($this->session->userdata('user_type') == 99) {
					if ($this->would_remove_last_admin($fields['id'], $fields['user_type'])) {
						return ELASTADMIN;
					}
					$data['user_type'] = $fields['user_type'];
				}

				// Check to see if username is used already
				if($this->exists($fields['user_name']) && $this->get($fields['user_name'])->row()->user_id != $fields['id']) {
					return EUSERNAMEEXISTS;
				}
				// Check to see if email address is used already
				if($this->exists_by_email($fields['user_email']) && $this->get_by_email($fields['user_email'])->row()->user_id != $fields['id']) {
					return EEMAILEXISTS;
				}
				// Check to see if callsign is used already
				if($this->exists_by_callsign($fields['user_callsign'], $fields['id'])) {
					return ECALLSIGNEXISTS;
				}

				$password_changed = ($fields['user_password'] != NULL);

				// Hash password
				if($password_changed)
				{
					$data['user_password'] = $this->_hash($fields['user_password']);
					if($data['user_password'] == EPASSWORDINVALID) {
						return EPASSWORDINVALID;
					}
				}

				if($fields['user_lotw_password'] != NULL)
				{
					$encrypted_lotw = $this->encrypt_third_party_password($fields['user_lotw_password']);
					if ($encrypted_lotw !== null) {
						$data['user_lotw_password'] = $encrypted_lotw;
					}
				}

				if($fields['user_clublog_password'] != NULL)
				{
					$encrypted_clublog = $this->encrypt_third_party_password($fields['user_clublog_password']);
					if ($encrypted_clublog !== null) {
						$data['user_clublog_password'] = $encrypted_clublog;
					}
				}

				if($fields['user_eqsl_password'] != NULL)
				{
					$encrypted_eqsl = $this->encrypt_third_party_password($fields['user_eqsl_password']);
					if ($encrypted_eqsl !== null) {
						$data['user_eqsl_password'] = $encrypted_eqsl;
					}
				}

				// Update the user
				$this->db->where('user_id', $fields['id']);
				$this->db->update($this->config->item('auth_table'), $data);
				if ($password_changed) {
					$CI =& get_instance();
					$CI->load->model('remember_me_model');
					$CI->remember_me_model->revoke_all_for_user($fields['id']);
				}
				$CI =& get_instance();
				$CI->load->model('clublog_model');
				$CI->clublog_model->invalidate_station_warning_cache($fields['id']);
				return OK;
			} else {
				return ENOSUCHUSER;
			}
		} else {
			return EFORBIDDEN;
		}
	}

	/**
	 * Insert or update a user_options row without interpolating values into SQL.
	 */
	private function upsert_user_option($user_id, $option_type, $option_name, $option_key, $option_value)
	{
		$sql = 'INSERT INTO user_options (user_id, option_type, option_name, option_key, option_value)
			VALUES (?, ?, ?, ?, ?)
			ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)';
		$this->db->query($sql, array(
			(int) $user_id,
			(string) $option_type,
			(string) $option_name,
			(string) $option_key,
			(string) $option_value,
		));
	}

	// FUNCTION: bool delete()
	// Deletes a user
	function delete($user_id) {

		if($this->exists_by_id($user_id)) {
			$user_id = (int) $user_id;
			$CI =& get_instance();
			$CI->load->model('remember_me_model');
			$CI->remember_me_model->revoke_all_for_user($user_id);
			$this->db->where('user_id', $user_id);
			$this->db->delete($this->config->item('auth_table'));
			$this->db->where('user_id', $user_id);
			$this->db->delete('user_options');
			$CI =& get_instance();
			$CI->load->model('clublog_model');
			$CI->clublog_model->invalidate_station_warning_cache($user_id);
			$CI->load->model('setup_model');
			$CI->setup_model->invalidate_user_setup_counts_cache($user_id);

			return 1;
		} else {
			return 0;
		}
	}

	// FUNCTION: bool login()
	// Validates a username/password combination
	// This is really just a wrapper around User_Model::authenticate
	function login() {

		$username = $this->input->post('user_name', true);
		$password = $this->input->post('user_password', true);

		return $this->authenticate($username, $password);
	}

	// FUNCTION: void clear_session()
	// Clears a user's login session
	// Nothing is returned - it can be assumed that if this is called, the user's
	// login session *will* be cleared, no matter what state it is in
	function clear_session() {
		$this->validated_user_id = null;
		$this->validated_user_row = null;
		$this->session->sess_destroy();
	}

	// FUNCTION: void update_session()
	// Updates a user's login session after they've logged in
	// TODO: This should return bool TRUE/FALSE or 0/1
	function update_session($id, $u = null) {

		$options_query = $this->db
			->select('option_type, option_name, option_key, option_value')
			->from('user_options')
			->where('user_id', (int) $id)
			->where_in('option_type', array('callbook', 'remote_operation', 'menu', 'oscarwatch'))
			->get();

		$callbook_options = array();
		$remote_operation_value = null;
		$show_qsl_cards_value = null;
		$show_sstv_images_value = null;
		$oscarwatch_status_value = null;

		foreach ($options_query->result() as $opt_row) {
			if ($opt_row->option_type === 'callbook') {
				$callbook_options[$opt_row->option_name] = $opt_row->option_value;
			} elseif ($opt_row->option_type === 'remote_operation' && $opt_row->option_name === 'enabled' && $opt_row->option_key === 'value') {
				$remote_operation_value = $opt_row->option_value;
			} elseif ($opt_row->option_type === 'menu' && $opt_row->option_name === 'show_qsl_cards' && $opt_row->option_key === 'enabled') {
				$show_qsl_cards_value = $opt_row->option_value;
			} elseif ($opt_row->option_type === 'menu' && $opt_row->option_name === 'show_sstv_images' && $opt_row->option_key === 'enabled') {
				$show_sstv_images_value = $opt_row->option_value;
			} elseif ($opt_row->option_type === 'oscarwatch' && $opt_row->option_name === 'status_upload' && $opt_row->option_key === 'enabled') {
				$oscarwatch_status_value = $opt_row->option_value;
			}
		}

		$callbook_type = $callbook_options['callbook_type'] ?? 'None';
		if ($callbook_type === '') {
			$callbook_type = 'None';
		}
		$callbook_username = $callbook_options['callbook_username'] ?? '';
		$callbook_password = $callbook_options['callbook_password'] ?? '';

		if ($u === null) {
			$u = $this->get_by_id($id);
		}
		$user_row = $u->row();
		$user_row->active_station_logbook = $this->resolve_active_logbook($user_row->user_id, $user_row->active_station_logbook);

		$has_eqsl_credentials = ($user_row->user_eqsl_name != '' && $user_row->user_eqsl_password != '');
		if (!$has_eqsl_credentials) {
			$this->load->model('eqsl_mappings_model');
			$has_eqsl_credentials = $this->eqsl_mappings_model->has_mappings_for_user($id);
		}
		$show_qsl_cards = true;
		if ($show_qsl_cards_value !== null) {
			$show_qsl_cards = ($show_qsl_cards_value == 'true');
		}
		$show_sstv_images = false;
		if ($show_sstv_images_value !== null) {
			$show_sstv_images = ($show_sstv_images_value == 'true');
		}
		$oscarwatch_status_upload = 0;
		if ($oscarwatch_status_value !== null) {
			$oscarwatch_status_upload = (int) $oscarwatch_status_value;
		}

		$userdata = array(
			'user_id'		 => $user_row->user_id,
			'user_name'		 => $user_row->user_name,
			'user_type'		 => $user_row->user_type,
			'user_callsign'		 => $user_row->user_callsign,
			'operator_callsign'	 => ((($this->session->userdata('operator_callsign') ?? '') == '') ? $user_row->user_callsign : $this->session->userdata('operator_callsign')),
			'user_locator'		 => $user_row->user_locator,
			'user_lotw_name'	 => $user_row->user_lotw_name,
			'user_eqsl_name'	 => $user_row->user_eqsl_name,
			'user_eqsl_qth_nickname' => $user_row->user_eqsl_qth_nickname,
			'has_eqsl_credentials' => $has_eqsl_credentials,
			'user_show_qsl_cards' => $show_qsl_cards,
			'user_show_sstv_images' => $show_sstv_images,
			'user_hash'		 => $this->_session_hash($user_row->user_id."-".$user_row->user_type),
			'session_refreshed_at' => time(),
			'radio' => isset($_COOKIE["radio"])?$_COOKIE["radio"]:"",
			'station_profile_id' => isset($_COOKIE["station_profile_id"])?$_COOKIE["station_profile_id"]:"",
			'user_measurement_base' => $user_row->user_measurement_base,
			'user_date_format' => $user_row->user_date_format,
			'user_stylesheet' => $this->optionslib->normalize_theme($user_row->user_stylesheet),
			'user_qth_lookup' => isset($user_row->user_qth_lookup) ? $user_row->user_qth_lookup : 0,
			'user_sota_lookup' => isset($user_row->user_sota_lookup) ? $user_row->user_sota_lookup : 0,
			'user_wwff_lookup' => isset($user_row->user_wwff_lookup) ? $user_row->user_wwff_lookup : 0,
			'user_pota_lookup' => isset($user_row->user_pota_lookup) ? $user_row->user_pota_lookup : 0,
			'user_show_notes' => isset($user_row->user_show_notes) ? $user_row->user_show_notes : 1,
			'user_show_profile_image' => isset($user_row->user_show_profile_image) ? $user_row->user_show_profile_image : 0,
			'user_column1' => isset($user_row->user_column1) ? $user_row->user_column1: 'Mode',
			'user_column2' => isset($user_row->user_column2) ? $user_row->user_column2: 'RSTS',
			'user_column3' => isset($user_row->user_column3) ? $user_row->user_column3: 'RSTR',
			'user_column4' => isset($user_row->user_column4) ? $user_row->user_column4: 'Band',
			'user_column5' => isset($user_row->user_column5) ? $user_row->user_column5: 'Country',
			'user_previous_qsl_type' => isset($user_row->user_previous_qsl_type) ? $user_row->user_previous_qsl_type: 0,
			'user_amsat_status_upload' => isset($user_row->user_amsat_status_upload) ? $user_row->user_amsat_status_upload: 0,
			'user_oscarwatch_status_upload' => $oscarwatch_status_upload,
			'user_mastodon_url'	 => $user_row->user_mastodon_url,
			'user_default_band'	 => $user_row->user_default_band,
			'user_default_confirmation'	 => $user_row->user_default_confirmation,
			'user_qso_end_times' => isset($user_row->user_qso_end_times) ? $user_row->user_qso_end_times : 1,
			'user_quicklog' => isset($user_row->user_quicklog) ? $user_row->user_quicklog : 1,
			'user_quicklog_enter' => isset($user_row->user_quicklog_enter) ? $user_row->user_quicklog_enter : 1,
			'active_station_logbook' => $user_row->active_station_logbook,
			'language' => isset($user_row->language) ? $user_row->language: 'english',
			'isWinkeyEnabled' => $user_row->winkey,
			'isWinkeyWebsocketEnabled' => isset($user_row->winkey_websocket) ? (bool)$user_row->winkey_websocket : false,
			'isRemoteOperationEnabled' => ($remote_operation_value !== null ? ((string)$remote_operation_value === 'true' || (string)$remote_operation_value === '1') : (isset($user_row->remote_operation) ? (bool)$user_row->remote_operation : false)),
			'hasQrzKey' => $this->hasQrzKey($user_row->user_id),
			'callbook_type' => $callbook_type,
			'callbook_username' => $callbook_username,
			'callbook_password' => $callbook_password,
		);

		$this->session->set_userdata($userdata);
		$this->validated_user_id = (int) $user_row->user_id;
		$this->validated_user_row = $user_row;
	}

	// FUNCTION: bool validate_session()
	// Validate a user's login session
	// If the user's session is corrupted in any way, it will clear the session
	function validate_session() {

		$user_id = $this->session->userdata('user_id');
		if (!$user_id) {
			return 0;
		}

		// Reuse validated user state within the same PHP request so repeated
		// validate_session()/authorize() calls avoid duplicate DB work.
		if ($this->validated_user_row !== null && $this->validated_user_id === (int) $user_id) {
			return 1;
		}

		$user_hash = $this->session->userdata('user_hash');

		if (empty($user_hash)) {
			$this->clear_session();
			return 0;
		}

		// Re-read the user from the database and validate against persisted state.
		$u = $this->get_by_id($user_id);
		if ($u->num_rows() !== 1) {
			$this->clear_session();
			return 0;
		}

		$user_row = $u->row();
		$db_user_type = $user_row->user_type;

		if ($this->_verify_session_hash($user_id."-".$db_user_type, $user_hash)) {
			$this->validated_user_id = (int) $user_id;
			$this->validated_user_row = $user_row;

			$is_legacy_hash = (strpos($user_hash, 'hmac:') !== 0);
			$last_refreshed = (int) $this->session->userdata('session_refreshed_at');
			if ($is_legacy_hash || (time() - $last_refreshed) >= self::SESSION_REFRESH_INTERVAL) {
				// Freshen full session data (and upgrade any legacy bcrypt user_hash to HMAC)
				$this->update_session($user_id, $u);
			} else {
				// Active logbook is copied into the session and then trusted by log reads.
				// Re-check it on every request so a revocation applies before the next full refresh.
				$resolved_logbook = $this->resolve_active_logbook($user_id, $this->session->userdata('active_station_logbook'));
				if ((string) $resolved_logbook !== (string) $this->session->userdata('active_station_logbook')) {
					$this->session->set_userdata('active_station_logbook', $resolved_logbook);
					$user_row->active_station_logbook = $resolved_logbook;
				}

				// Keep cookie-backed radio/station selections immediately in sync when changed
				$cookie_radio = isset($_COOKIE['radio']) ? $_COOKIE['radio'] : '';
				$cookie_station_profile_id = isset($_COOKIE['station_profile_id']) ? $_COOKIE['station_profile_id'] : '';
				if ($this->session->userdata('radio') !== $cookie_radio || $this->session->userdata('station_profile_id') !== $cookie_station_profile_id) {
					$this->session->set_userdata(array(
						'radio' => $cookie_radio,
						'station_profile_id' => $cookie_station_profile_id,
					));
				}
			}

			return 1;
		}

		$this->clear_session();
		return 0;
	}

	// FUNCTION: bool authenticate($username, $password)
	// Authenticate a user against the users table
	function authenticate($username, $password) {
		$u = $this->get($username);
		if($u->num_rows() != 0)
		{
			if($this->_auth($password, $u->row()->user_password)) {
				return 1;
			}
		}
		return 0;
	}

	// FUNCTION: set's the last-login timestamp in user table
	function set_last_login($user_id) {
		$data = array(
			'last_login_date' => date('Y-m-d H:i:s')
		);
		
		$this->db->where('user_id', $user_id);
		$this->db->update('users', $data);
	}

	// Drop a stored active logbook the user no longer owns or is shared on.
	// An empty session value is not a selected logbook: read the stored one instead of replacing it.
	private function resolve_active_logbook($user_id, $active_logbook_id) {
		$this->load->model('logbooks_model');
		if ($active_logbook_id === null || $active_logbook_id === '' || $active_logbook_id === false) {
			return $this->logbooks_model->ensure_active_logbook_accessible((int) $user_id);
		}
		return $this->logbooks_model->ensure_active_logbook_accessible((int) $user_id, $active_logbook_id);
	}

	// FUNCTION: bool authorize($level)
	// Checks a user's level of access against the given $level
	function authorize($level) {
		// Check to see if the minimum level of access is higher than
		// the user's own level. If it is, use that.
		if($this->config->item('auth_mode') > $level) {
			$level = $this->config->item('auth_mode');
		}
		if($this->config->item('use_auth') == FALSE || $level == 0) {
			return 1;
		}
		if($this->validate_session() && $this->validated_user_row !== null && $this->validated_user_row->user_type >= $level) {
			return 1;
		} else {
			return 0;
		}
	}

	// FUNCTION: bool set($username, $data)
	// Updates a user's record in the database
	// TODO: This returns TRUE/1 no matter what at the moment - should
	// TODO: return TRUE/FALSE or 0/1 depending on success/failure
	function set($username, $data) {
		$this->db->where('user_name', $username);
		$this->db->update($this->config->item('auth_table', $data));
		return 1;
	}

	// FUNCTION: object users()
	// Returns a list of users
	function users() {
		$r = $this->db->get($this->config->item('auth_table'));
		return $r;
	}

	// FUNCTION: array timezones()
	// Returns a list of timezones
	function timezones() {
		$r = $this->db->query('SELECT id, name FROM timezones ORDER BY `offset`');
		$ts = array();
		foreach ($r->result_array() as $t) {
			$ts[$t['id']] = $t['name'];
		}
		return $ts;
	}

	// FUNCTION: array getThemes()
	// Returns the supported Light and Dark theme options
	function getThemes() {
		return array(
			(object) array('id' => 1, 'name' => 'Light', 'foldername' => 'default'),
			(object) array('id' => 2, 'name' => 'Dark', 'foldername' => 'darkly'),
		);
	}

	/*
	 * FUNCTION: set_password_reset_code
	 *
	 * Stores generated password reset code in the database and sets the date to exactly
	 * when the sql query runs.
	 *
	 * @param string $user_email
	 * @return string $reset_code
	 */
	function set_password_reset_code($user_email, $reset_code) {
		$query = $this->get_by_email_exact($user_email);
		if ($query->num_rows() !== 1) {
			return;
		}
		$data = array(
			'reset_password_code' => $this->hash_reset_code($reset_code),
			'reset_password_date' => date('Y-m-d H:i:s')
		);

		$this->db->where('user_id', (int) $query->row()->user_id);
		$this->db->update('users', $data);
	}

	/**
	 * Whether a password-reset code is present and still within PASSWORD_RESET_TTL.
	 * Expired codes are cleared so they cannot be reused.
	 */
	function is_password_reset_code_valid($reset_code) {
		$row = $this->find_user_by_reset_code($reset_code);
		if ($row === false) {
			return false;
		}
		if ($this->password_reset_code_is_expired($row->reset_password_date)) {
			$this->clear_password_reset_code($row->user_id);
			return false;
		}

		return true;
	}

	/*
	 * FUNCTION: reset_password
	 *
	 * Sets a new password when the reset code matches and is still within TTL,
	 * then clears the code (single-use). Returns true on success.
	 */
	function reset_password($password, $reset_code) {
		$row = $this->find_user_by_reset_code($reset_code);
		if ($row === false) {
			return false;
		}
		$reset_code = trim((string) $reset_code);
		if ($this->password_reset_code_is_expired($row->reset_password_date)) {
			$this->clear_password_reset_code($row->user_id);
			return false;
		}

		$hashed = $this->_hash($password);
		if ($hashed === EPASSWORDINVALID) {
			return false;
		}

		$data = array(
			'user_password' => $hashed,
			'reset_password_code' => NULL,
			'reset_password_date' => NULL
		);

		$this->db->where('user_id', (int) $row->user_id);
		$this->apply_reset_code_lookup_where($reset_code);
		$this->db->update($this->config->item('auth_table'), $data);

		if ($this->db->affected_rows() > 0) {
			$CI =& get_instance();
			$CI->load->model('remember_me_model');
			$CI->remember_me_model->revoke_all_for_user((int) $row->user_id);
			return true;
		}

		return false;
	}

	private function password_reset_code_is_expired($reset_password_date) {
		if ($reset_password_date === null || $reset_password_date === '') {
			return true;
		}

		$issued = strtotime((string) $reset_password_date);
		if ($issued === false) {
			return true;
		}

		return (time() - $issued) > self::PASSWORD_RESET_TTL;
	}

	private function clear_password_reset_code($user_id) {
		$this->db->where('user_id', (int) $user_id);
		$this->db->update($this->config->item('auth_table'), array(
			'reset_password_code' => NULL,
			'reset_password_date' => NULL,
		));
	}

	private function get_auth_cache() {
		$CI =& get_instance();
		if (!isset($CI->cache)) {
			$CI->load->driver('cache', array('adapter' => 'file'));
		}
		return $CI->cache;
	}

	private function auth_throttle_key($action, $identifier) {
		return 'auth_throttle_' . $action . '_' . md5(strtolower(trim((string) $identifier)));
	}

	/**
	 * True when the bucket has already hit max attempts inside the window.
	 */
	public function is_auth_throttled($action, $identifier, $max_attempts, $window_seconds) {
		$identifier = trim((string) $identifier);
		if ($identifier === '') {
			return false;
		}

		$key = $this->auth_throttle_key($action, $identifier);
		$entry = $this->get_auth_cache()->get($key);
		if (!is_array($entry) || !isset($entry['count'], $entry['start'])) {
			return false;
		}

		if ((time() - (int) $entry['start']) >= (int) $window_seconds) {
			$this->get_auth_cache()->delete($key);
			return false;
		}

		return (int) $entry['count'] >= (int) $max_attempts;
	}

	/**
	 * Record one attempt against a throttle bucket.
	 */
	public function record_auth_throttle($action, $identifier, $window_seconds) {
		$identifier = trim((string) $identifier);
		if ($identifier === '') {
			return;
		}

		$key = $this->auth_throttle_key($action, $identifier);
		$cache = $this->get_auth_cache();
		$entry = $cache->get($key);
		$now = time();

		if (!is_array($entry) || !isset($entry['count'], $entry['start']) || ($now - (int) $entry['start']) >= (int) $window_seconds) {
			$entry = array('count' => 1, 'start' => $now);
		} else {
			$entry['count'] = (int) $entry['count'] + 1;
		}

		$cache->save($key, $entry, (int) $window_seconds);
	}

	public function clear_auth_throttle($action, $identifier) {
		$identifier = trim((string) $identifier);
		if ($identifier === '') {
			return;
		}

		$this->get_auth_cache()->delete($this->auth_throttle_key($action, $identifier));
	}

	public function client_ip_for_throttle() {
		$ip = $this->input->ip_address();
		return is_string($ip) && $ip !== '' ? $ip : 'unknown';
	}

	// Derive a per-install secret for fast HMAC session integrity tokens.
	private function _session_secret() {
		$key = (string) $this->config->item('encryption_key');
		if ($key !== '' && $key !== '%encryption_key%') {
			return $key;
		}
		return 'cloudlog-session|' . FCPATH . '|' . (string) $this->db->database . '|' . (string) $this->db->username;
	}

	private function _session_hash($payload) {
		return 'hmac:' . hash_hmac('sha256', $payload, $this->_session_secret());
	}

	private function _verify_session_hash($payload, $stored_hash) {
		if (!is_string($stored_hash) || $stored_hash === '') {
			return false;
		}
		if (strpos($stored_hash, 'hmac:') === 0) {
			return hash_equals($this->_session_hash($payload), $stored_hash);
		}
		// Backward compatibility for existing sessions created with bcrypt user_hash.
		return password_verify($payload, $stored_hash);
	}

	/**
	 * Encrypt a third-party credential (LoTW / Club Log / eQSL) for storage.
	 * Stored form is enc:<cipher> using CI Encryption, matching eQSL mappings.
	 *
	 * @return string|null Encrypted value, or null if empty / encryption failed
	 */
	public function encrypt_third_party_password($password)
	{
		$password = trim((string) $password);
		if ($password === '') {
			return null;
		}

		$this->load->library('encryption');
		$encrypted = $this->encryption->encrypt($password);
		if ($encrypted === false || $encrypted === null) {
			return null;
		}

		return 'enc:' . $encrypted;
	}

	/**
	 * Decrypt a stored third-party credential.
	 * Accepts enc:… rows and legacy plaintext until migration has rewritten them.
	 */
	public function decrypt_third_party_password($stored_password)
	{
		$stored_password = (string) $stored_password;
		if ($stored_password === '') {
			return '';
		}

		if (strpos($stored_password, 'enc:') === 0) {
			$this->load->library('encryption');
			$cipher = substr($stored_password, 4);
			$decrypted = $this->encryption->decrypt($cipher);
			if ($decrypted !== false && $decrypted !== null) {
				return $decrypted;
			}
			return '';
		}

		return $stored_password;
	}

	// FUNCTION: bool _auth($password, $hash)
	// Checks a password against the stored hash
	private function _auth($password, $hash) {
		if(password_verify($password, $hash)) {
			return 1;
		} else {
			return 0;
		}
	}

	// FUNCTION: string _hash($password)
	// Returns a hashed version of the supplied $password
	// Will return '0' in the event of problems with the
	// hashing function
	private function _hash($password) {
        $hash = password_hash($password, PASSWORD_DEFAULT);

		if(strlen($hash) < 20) {
			return EPASSWORDINVALID;
		} else {
			return $hash;
		}
	}

}

?>
