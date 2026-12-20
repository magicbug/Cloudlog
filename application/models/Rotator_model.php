<?php if (! defined('BASEPATH')) exit('No direct script access allowed');

class Rotator_model extends CI_Model {

	function update($result, $user_id) {
		$timestamp = gmdate('Y-m-d H:i:s');
		$name = isset($result['rotator']) ? trim((string) $result['rotator']) : '';
		if ($name === '') {
			return false;
		}

		$data = array(
			'timestamp' => $timestamp,
		);

		if (isset($result['azimuth']) && is_numeric($result['azimuth'])) {
			$data['azimuth'] = round((float) $result['azimuth'], 1);
		}
		if (isset($result['elevation']) && is_numeric($result['elevation'])) {
			$data['elevation'] = round((float) $result['elevation'], 1);
		}

		$this->db->where('rotator', $name);
		$this->db->where('user_id', $user_id);
		$query = $this->db->get('rotators');

		if ($query->num_rows() > 0) {
			$this->db->where('id', $query->row()->id);
			$this->db->where('user_id', $user_id);
			$this->db->update('rotators', $data);
			return true;
		}

		$data['rotator'] = $name;
		$data['user_id'] = $user_id;
		$this->db->insert('rotators', $data);
		return true;
	}

	function status() {
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->order_by('rotator', 'ASC');
		return $this->db->get('rotators');
	}

	function recent_status() {
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->where('timestamp > date_sub(UTC_TIMESTAMP(), interval 15 minute)', NULL, FALSE);
		$this->db->order_by('rotator', 'ASC');
		return $this->db->get('rotators');
	}

	function rotators() {
		$this->db->select('id, rotator');
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->order_by('rotator', 'ASC');
		return $this->db->get('rotators');
	}

	function rotator_status($id) {
		$this->db->where('id', (int) $id);
		$this->db->where('user_id', (int) $this->session->userdata('user_id'));
		return $this->db->get('rotators');
	}

	function delete($id) {
		$this->db->where('id', (int) $id);
		$this->db->where('user_id', $this->session->userdata('user_id'));
		$this->db->delete('rotators');
		return true;
	}

	function queue_command($command_data) {
		if (!isset($command_data['rotator_name']) && isset($command_data['rotator_id'])) {
			$rotator_query = $this->db->select('rotator')
				->where('id', $command_data['rotator_id'])
				->where('user_id', $command_data['user_id'])
				->get('rotators');

			if ($rotator_query->num_rows() > 0) {
				$command_data['rotator_name'] = $rotator_query->row()->rotator;
			}
		}

		if (!isset($command_data['expires_at'])) {
			$command_data['expires_at'] = date('Y-m-d H:i:s', strtotime('+30 minutes'));
		}
		$command_data['created_at'] = date('Y-m-d H:i:s');

		$this->db->insert('rotator_commands', $command_data);
		if ($this->db->affected_rows() > 0) {
			return $this->db->insert_id();
		}

		return FALSE;
	}

	function get_all_pending_commands($user_id = null) {
		$this->db->select('*');
		if ($user_id !== null) {
			$this->db->where('user_id', $user_id);
		}
		$this->db->where('status', 'PENDING');
		$this->db->where('expires_at >', date('Y-m-d H:i:s'));
		$this->db->order_by('created_at', 'ASC');
		return $this->db->get('rotator_commands')->result_array();
	}

	function get_command($command_id, $user_id = null) {
		$this->db->where('id', $command_id);
		if ($user_id !== null) {
			$this->db->where('user_id', $user_id);
		}
		$query = $this->db->get('rotator_commands');
		return $query->num_rows() > 0 ? $query->row_array() : null;
	}

	function update_command_status($command_id, $status, $error_message = null) {
		$data = array(
			'status' => $status,
			'processed_at' => date('Y-m-d H:i:s')
		);
		if ($error_message !== null) {
			$data['error_message'] = $error_message;
		}

		$this->db->where('id', $command_id);
		$this->db->update('rotator_commands', $data);
		return $this->db->affected_rows() > 0;
	}

	function get_recent_commands($user_id = null, $limit = 20) {
		if ($user_id === null) {
			$user_id = $this->session->userdata('user_id');
		}

		$this->db->where('user_id', $user_id);
		$this->db->order_by('created_at', 'DESC');
		$this->db->limit($limit);
		return $this->db->get('rotator_commands')->result_array();
	}

	function cleanup_expired_commands($user_id = null) {
		$this->db->where('expires_at <', date('Y-m-d H:i:s'));
		$this->db->where('status', 'PENDING');
		if ($user_id !== null) {
			$this->db->where('user_id', $user_id);
		}
		$this->db->delete('rotator_commands');
		return $this->db->affected_rows();
	}
}
