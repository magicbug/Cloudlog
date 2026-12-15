<?php

class Awards_model extends CI_Model {

	private function user_awards_cache_key($user_id) {
		$CI =& get_instance();
		$version_hash = substr(md5((string) $CI->optionslib->get_option('version')), 0, 8);
		return 'nav_user_awards_' . (int) $user_id . '_' . $version_hash;
	}

	private function invalidate_user_awards_cache($user_id = null) {
		if ($user_id === null) {
			$user_id = $this->session->userdata('user_id');
		}
		if (empty($user_id)) {
			return;
		}
		$CI =& get_instance();
		if (!isset($CI->cache)) {
			$CI->load->driver('cache', array('adapter' => 'file'));
		}
		$CI->cache->delete($this->user_awards_cache_key($user_id));
	}

	/**
	 * Get user's award preferences
	 * @return object|null Award preferences for current user
	 */
	function get_user_awards() {
		$user_id = $this->session->userdata('user_id');
		$CI =& get_instance();
		if (!empty($user_id)) {
			if (!isset($CI->cache)) {
				$CI->load->driver('cache', array('adapter' => 'file'));
			}
			$cached = $CI->cache->get($this->user_awards_cache_key($user_id));
			if ($cached !== FALSE && is_object($cached)) {
				return $cached;
			}
		}

		$this->db->from('awardxuser');
		$this->db->where('userid', $user_id);
		$result = $this->db->get();

		if ($result->num_rows() > 0) {
			$row = $result->row();
			if (!empty($user_id)) {
				$CI->cache->save($this->user_awards_cache_key($user_id), $row, 300);
			}
			return $row;
		}
		
		// If no preferences exist, create default ones
		$this->create_default_awards();
		return $this->get_user_awards();
	}

	/**
	 * Create default award preferences for current user
	 */
	function create_default_awards() {
		$data = array(
			'userid' => $this->session->userdata('user_id'),
			'cq' => 1,
			'dok' => 1,
			'dxcc' => 1,
			'ffma' => 1,
			'iota' => 1,
			'gridmaster_dl' => 1,
			'gridmaster_lx' => 1,
			'gridmaster_ja' => 1,
			'gridmaster_us' => 1,
			'gridmaster_uk' => 1,
			'gmdxsummer' => 1,
			'pota' => 1,
			'rac' => 1,
			'rda' => 1,
			'rsgb' => 1,
			'sig' => 1,
			'skcc' => 1,
			'sota' => 1,
			'uscounties' => 1,
			'vucc' => 1,
			'wab' => 1,
			'waja' => 1,
			'wac' => 1,
			'wae' => 1,
			'was' => 1,
			'wpx' => 1,
			'wwff' => 1,
		);

		$this->db->insert('awardxuser', $data);
		$this->invalidate_user_awards_cache();
	}

	/**
	 * Save a single award preference for current user
	 * @param string $award_type The award type (e.g., 'cq', 'dxcc', 'pota')
	 * @param mixed $value The value (true/false or 1/0)
	 */
	function save_single_award($award_type, $value) {
		// Validate award type to prevent SQL injection
		$valid_awards = array(
			'cq', 'dok', 'dxcc', 'ffma', 'iota',
			'gridmaster_dl', 'gridmaster_lx', 'gridmaster_ja', 'gridmaster_us', 'gridmaster_uk',
			'gmdxsummer', 'pota', 'rac', 'rda', 'rsgb', 'sig', 'skcc', 'sota', 'uscounties', 'vucc', 'wab', 'waja', 'wac', 'wae', 'was', 'wpx', 'wwff'
		);
		
		if (!in_array($award_type, $valid_awards)) {
			return false;
		}
		
		$data = array(
			$award_type => ($value == "true" || $value == "1" || $value === true) ? '1' : '0'
		);

		$this->db->where('userid', $this->session->userdata('user_id'));
		$this->db->update('awardxuser', $data);
		$this->invalidate_user_awards_cache();

		return true;
	}

	/**
	 * Save award preferences for current user
	 * @param array $awards Array of award settings
	 */
	function save_awards($awards) {
		$data = array(
			'cq' 			=> $awards['cq'] 			== "true" ? '1' : '0',
			'dok' 			=> $awards['dok'] 			== "true" ? '1' : '0',
			'dxcc' 			=> $awards['dxcc'] 			== "true" ? '1' : '0',
			'ffma' 			=> $awards['ffma'] 			== "true" ? '1' : '0',
			'iota' 			=> $awards['iota'] 			== "true" ? '1' : '0',
			'gridmaster_dl' => $awards['gridmaster_dl'] == "true" ? '1' : '0',
			'gridmaster_lx' => $awards['gridmaster_lx'] == "true" ? '1' : '0',
			'gridmaster_ja' => $awards['gridmaster_ja'] == "true" ? '1' : '0',
			'gridmaster_us' => $awards['gridmaster_us'] == "true" ? '1' : '0',
			'gridmaster_uk' => $awards['gridmaster_uk'] == "true" ? '1' : '0',
			'gmdxsummer' 	=> $awards['gmdxsummer'] 	== "true" ? '1' : '0',
			'pota' 			=> $awards['pota'] 			== "true" ? '1' : '0',
			'rac' 			=> ($awards['rac'] ?? '') 	== "true" ? '1' : '0',
			'rda' 			=> ($awards['rda'] ?? '') 	== "true" ? '1' : '0',
			'rsgb' 			=> ($awards['rsgb'] ?? '') 	== "true" ? '1' : '0',
			'sig' 			=> $awards['sig'] 			== "true" ? '1' : '0',
			'skcc' 			=> ($awards['skcc'] ?? '') 	== "true" ? '1' : '0',
			'sota' 			=> $awards['sota'] 			== "true" ? '1' : '0',
			'uscounties' 	=> $awards['uscounties'] 	== "true" ? '1' : '0',
			'vucc' 			=> $awards['vucc'] 			== "true" ? '1' : '0',
			'wab' 			=> $awards['wab'] 			== "true" ? '1' : '0',
			'waja' 			=> $awards['waja'] 			== "true" ? '1' : '0',
			'wac' 			=> ($awards['wac'] ?? '') 	== "true" ? '1' : '0',
			'wae' 			=> ($awards['wae'] ?? '') 	== "true" ? '1' : '0',
			'was' 			=> $awards['was'] 			== "true" ? '1' : '0',
			'wpx' 			=> ($awards['wpx'] ?? '') 	== "true" ? '1' : '0',
			'wwff' 			=> $awards['wwff'] 			== "true" ? '1' : '0',
		);

		$this->db->where('userid', $this->session->userdata('user_id'));
		$this->db->update('awardxuser', $data);
		$this->invalidate_user_awards_cache();

		return true;
	}

	/**
	 * Activate all awards for current user
	 */
	function activateall() {
		$data = array(
			'cq' => 1,
			'dok' => 1,
			'dxcc' => 1,
			'ffma' => 1,
			'iota' => 1,
			'gridmaster_dl' => 1,
			'gridmaster_lx' => 1,
			'gridmaster_ja' => 1,
			'gridmaster_us' => 1,
			'gridmaster_uk' => 1,
			'gmdxsummer' => 1,
			'pota' => 1,
			'rac' => 1,
			'rda' => 1,
			'rsgb' => 1,
			'sig' => 1,
			'skcc' => 1,
			'sota' => 1,
			'uscounties' => 1,
			'vucc' => 1,
			'wab' => 1,
			'waja' => 1,
			'wac' => 1,
			'wae' => 1,
			'was' => 1,
			'wpx' => 1,
			'wwff' => 1,
		);

		$this->db->where('userid', $this->session->userdata('user_id'));
		$this->db->update('awardxuser', $data);
		$this->invalidate_user_awards_cache();

		return true;
	}

	/**
	 * Deactivate all awards for current user
	 */
	function deactivateall() {
		$data = array(
			'cq' => 0,
			'dok' => 0,
			'dxcc' => 0,
			'ffma' => 0,
			'iota' => 0,
			'gridmaster_dl' => 0,
			'gridmaster_lx' => 0,
			'gridmaster_ja' => 0,
			'gridmaster_us' => 0,
			'gridmaster_uk' => 0,
			'gmdxsummer' => 0,
			'pota' => 0,
			'rac' => 0,
			'rda' => 0,
			'rsgb' => 0,
			'sig' => 0,
			'skcc' => 0,
			'sota' => 0,
			'uscounties' => 0,
			'vucc' => 0,
			'wab' => 0,
			'waja' => 0,
			'wac' => 0,
			'wae' => 0,
			'was' => 0,
			'wpx' => 0,
			'wwff' => 0,
		);

		$this->db->where('userid', $this->session->userdata('user_id'));
		$this->db->update('awardxuser', $data);
		$this->invalidate_user_awards_cache();

		return true;
	}
}
