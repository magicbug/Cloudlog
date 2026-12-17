<?php

class Setup_model extends CI_Model {

	function getCountryCount() {
		$sql = 'select count(*) as count from dxcc_entities';
		$query = $this->db->query($sql);

		return $query->row()->count;
	}

	function getLogbookCount() {
		$userid = (int) $this->session->userdata('user_id');
		// Count logbooks the user owns OR has been granted permissions to
		$this->db->select('COUNT(DISTINCT sl.logbook_id) AS count', false);
		$this->db->from('station_logbooks sl');
		$this->db->join('station_logbooks_permissions slp', 'slp.logbook_id = sl.logbook_id AND slp.user_id = '.$this->db->escape($userid), 'left', false);
		$this->db->group_start();
		$this->db->where('sl.user_id', $userid);
		$this->db->or_where('slp.user_id', $userid);
		$this->db->group_end();
		$query = $this->db->get();

		return $query->row()->count;
	}

	function getLocationCount() {
		$userid = (int) $this->session->userdata('user_id');
		$this->db->select('count(*) as count', false);
		$this->db->where('user_id', $userid);
		$query = $this->db->get('station_profile');

		return $query->row()->count;
	}

	private function get_setup_cache() {
		$CI =& get_instance();
		if (!isset($CI->cache)) {
			$CI->load->driver('cache', array('adapter' => 'file'));
		}
		return $CI->cache;
	}

	public function invalidate_country_count_cache() {
		$this->get_setup_cache()->delete('setup_country_count');
	}

	public function invalidate_user_setup_counts_cache($user_id = null) {
		if ($user_id === null) {
			$user_id = $this->session->userdata('user_id');
		}
		$uid = (int) $user_id;
		if ($uid > 0) {
			$this->get_setup_cache()->delete('setup_user_counts_' . $uid);
		}
	}

	// Consolidated method to get all setup counts in one query
	function getAllSetupCounts() {
		$userid = (int) $this->session->userdata('user_id');
		$use_cache = !is_cli() && $userid > 0;
		$cache = $use_cache ? $this->get_setup_cache() : null;

		$country_count = FALSE;
		$user_counts = FALSE;
		if ($use_cache) {
			$country_count = $cache->get('setup_country_count');
			$user_counts = $cache->get('setup_user_counts_' . $userid);
			if ($country_count !== FALSE && is_array($user_counts) && isset($user_counts['logbook_count'], $user_counts['location_count'])) {
				return array(
					'country_count' => $country_count,
					'logbook_count' => $user_counts['logbook_count'],
					'location_count' => $user_counts['location_count'],
				);
			}
		}

		$userid_escaped = $this->db->escape($userid);

		if ($country_count === FALSE && $user_counts !== FALSE && is_array($user_counts) && isset($user_counts['logbook_count'], $user_counts['location_count'])) {
			$country_count = $this->getCountryCount();
			if ($use_cache && (int) $country_count > 0) {
				$cache->save('setup_country_count', $country_count, 3600);
			}
			return array(
				'country_count' => $country_count,
				'logbook_count' => $user_counts['logbook_count'],
				'location_count' => $user_counts['location_count'],
			);
		}

		if ($country_count !== FALSE) {
			$sql = "SELECT
				(SELECT COUNT(DISTINCT sl.logbook_id) FROM station_logbooks sl
					LEFT JOIN station_logbooks_permissions slp
						ON slp.logbook_id = sl.logbook_id AND slp.user_id = {$userid_escaped}
					WHERE sl.user_id = {$userid_escaped} OR slp.user_id = {$userid_escaped}) as logbook_count,
				(SELECT COUNT(*) FROM station_profile WHERE user_id = {$userid_escaped}) as location_count";

			$query = $this->db->query($sql);
			$row = $query->row();

			if ($use_cache) {
				$cache->save(
					'setup_user_counts_' . $userid,
					array(
						'logbook_count' => $row->logbook_count,
						'location_count' => $row->location_count,
					),
					600
				);
			}

			return array(
				'country_count' => $country_count,
				'logbook_count' => $row->logbook_count,
				'location_count' => $row->location_count,
			);
		}

		$sql = "SELECT 
			(SELECT COUNT(*) FROM dxcc_entities) as country_count,
			(SELECT COUNT(DISTINCT sl.logbook_id) FROM station_logbooks sl
				LEFT JOIN station_logbooks_permissions slp
					ON slp.logbook_id = sl.logbook_id AND slp.user_id = {$userid_escaped}
				WHERE sl.user_id = {$userid_escaped} OR slp.user_id = {$userid_escaped}) as logbook_count,
			(SELECT COUNT(*) FROM station_profile WHERE user_id = {$userid_escaped}) as location_count";
		
		$query = $this->db->query($sql);
		$row = $query->row();

		if ($use_cache) {
			if ((int) $row->country_count > 0) {
				$cache->save('setup_country_count', $row->country_count, 3600);
			}
			$cache->save(
				'setup_user_counts_' . $userid,
				array(
					'logbook_count' => $row->logbook_count,
					'location_count' => $row->location_count,
				),
				600
			);
		}
		
		return array(
			'country_count' => $row->country_count,
			'logbook_count' => $row->logbook_count,
			'location_count' => $row->location_count
		);
	}
}

?>
