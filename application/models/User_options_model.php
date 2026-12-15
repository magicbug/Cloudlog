<?php

class User_options_model extends CI_Model {

	public function options($option_type) {
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->where('option_type', $option_type);
		return $this->db->get('user_options');
	}

	private function get_cache() {
		$CI =& get_instance();
		if (!isset($CI->cache)) {
			$CI->load->driver('cache', array('adapter' => 'file'));
		}
		return $CI->cache;
	}

	private function version_dialog_cache_key($uid) {
		$CI =& get_instance();
		$cache = $this->get_cache();
		$epoch = $cache->get('nav_vd_epoch');
		if ($epoch === FALSE) {
			$epoch = '0';
		}
		$version_hash = md5((string) $CI->optionslib->get_option('version'));
		return 'nav_vd_confirmed_' . (int) $uid . '_' . $version_hash . '_' . $epoch;
	}

	public function invalidate_version_dialog_cache($uid = null) {
		$cache = $this->get_cache();
		if ($uid === null) {
			$cache->save('nav_vd_epoch', str_replace('.', '', uniqid('', true)), 86400);
		} else {
			$cache->delete($this->version_dialog_cache_key($uid));
		}
	}

	public function get_version_dialog_confirmed($uid = null) {
		if (($uid ?? '') == '') {
			$uid = $this->session->userdata('user_id');
		}
		if (empty($uid)) {
			return 'false';
		}

		$cache = $this->get_cache();
		$cache_key = $this->version_dialog_cache_key($uid);
		$cached = $cache->get($cache_key);
		if ($cached !== FALSE) {
			return (string) $cached;
		}

		$confirmed = $this->get_options('version_dialog', array('option_name' => 'confirmed'), $uid)->result();
		$value = isset($confirmed[0]->option_value) ? (string) $confirmed[0]->option_value : 'false';
		$cache->save($cache_key, $value, 600);
		return $value;
	}

	public function get_plugin_award_visibility($uid = null) {
		if (($uid ?? '') == '') {
			$uid = $this->session->userdata('user_id');
		}
		if (empty($uid)) {
			return array();
		}

		$cache = $this->get_cache();
		$cache_key = 'nav_plugin_award_vis_' . (int) $uid;
		$cached = $cache->get($cache_key);
		if ($cached !== FALSE && is_array($cached)) {
			return $cached;
		}

		$visibility = array();
		$query = $this->get_options('plugin_awards_menu', null, $uid);
		foreach ($query->result() as $row) {
			if ($row->option_key === 'show') {
				$visibility[$row->option_name] = (string) $row->option_value === '1';
			}
		}

		$cache->save($cache_key, $visibility, 300);
		return $visibility;
	}

	public function get_dashboard_options_map($uid = null) {
		if (($uid ?? '') == '') {
			$uid = $this->session->userdata('user_id');
		}
		$int_uid = (int) $uid;
		if ($int_uid <= 0) {
			return array();
		}

		$use_cache = !is_cli();
		$cache_key = 'dashboard_opts_' . $int_uid;
		if ($use_cache) {
			$cached = $this->get_cache()->get($cache_key);
			if ($cached !== FALSE && is_array($cached)) {
				return $cached;
			}
		}

		$dashboard_options = $this->get_options('dashboard', null, $int_uid)->result();
		$options_map = array();
		foreach ($dashboard_options as $item) {
			$options_map[$item->option_name][$item->option_key] = $item->option_value;
		}

		if ($use_cache) {
			$this->get_cache()->save($cache_key, $options_map, 600);
		}
		return $options_map;
	}

	public function set_option($option_type, $option_name, $option_array, $uid = null) {
		if (($uid ?? '') == '') {
			$uid=$this->session->userdata('user_id');
		}
		$sql='insert into user_options (user_id,option_type,option_name,option_key,option_value) values (?,?,?,?,?) ON DUPLICATE KEY UPDATE option_value=?';
		foreach($option_array as $option_key => $option_value) { 
			$query = $this->db->query($sql, array($uid, $option_type, $option_name, $option_key, $option_value, $option_value));
		}
		if ($option_type === 'version_dialog') {
			$this->invalidate_version_dialog_cache($uid);
		} elseif ($option_type === 'plugin_awards_menu' && !empty($uid)) {
			$this->get_cache()->delete('nav_plugin_award_vis_' . (int) $uid);
		} elseif ($option_type === 'dashboard' && !empty($uid)) {
			$this->get_cache()->delete('dashboard_opts_' . (int) $uid);
		}
	}

	public function set_option_at_all_users($option_type, $option_name, $option_array) {
		$query = $this->db->select('user_id')->get('users');
		if ($query->num_rows() > 0) {
			foreach ($query->result() as $row) {
				$user_id = $row->user_id;
				$sql = 'INSERT INTO user_options (user_id, option_type, option_name, option_key, option_value) VALUES (?, ?, ?, ?, ?)
						ON DUPLICATE KEY UPDATE option_value = ?';
				foreach ($option_array as $option_key => $option_value) {
					$this->db->query($sql, array($user_id, $option_type, $option_name, $option_key, $option_value, $option_value));
				}
				if ($option_type === 'dashboard') {
					$this->get_cache()->delete('dashboard_opts_' . (int) $user_id);
				}
			}
			if ($option_type === 'version_dialog') {
				$this->invalidate_version_dialog_cache(null);
			}
			return true;
		} else {
			log_message('error','set_option_at_all_users() failed because users table is empty');
		}
	}	

	public function get_options($option_type, $option_array=null, $uid=null) {
		if (($uid ?? '') == '') {
			$uid=$this->session->userdata('user_id');
		}
		$sql_more = "";
		$array_sql_value = array($uid, $option_type);
		if (is_array($option_array)) {
			foreach ($option_array as $key => $value) {
				$sql_more .= ' and '.$key.'=?';
				$array_sql_value[] = $value;
			}
		}
		$sql='select option_name,option_key,option_value from user_options where user_id=? and option_type=?'.$sql_more;
		return $this->db->query($sql, $array_sql_value);
	}

	public function del_option($option_type, $option_name, $option_array=null) {
		$uid=$this->session->userdata('user_id');
		$sql_more = "";
		$array_sql_value = array($uid, $option_type, $option_name);
		if (is_array($option_array)) {
			foreach ($option_array as $key => $value) {
				$sql_more .= ' and '.$key.'=?';
				$array_sql_value[] = $value;
			}
		}		
		$sql='delete from user_options where user_id=? and option_type=? and option_name=?'.$sql_more;
		$result = $this->db->query($sql, $array_sql_value);
		if ($option_type === 'version_dialog') {
			$this->invalidate_version_dialog_cache($uid);
		} elseif ($option_type === 'plugin_awards_menu' && !empty($uid)) {
			$this->get_cache()->delete('nav_plugin_award_vis_' . (int) $uid);
		} elseif ($option_type === 'dashboard' && !empty($uid)) {
			$this->get_cache()->delete('dashboard_opts_' . (int) $uid);
		}
		return $result;
	}

}

?>
