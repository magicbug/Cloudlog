<?php

class Search_filter extends CI_Model {

	function get_table_columns() {
		$query = $this->db->query('DESCRIBE '.$this->config->item('table_name'));

		return $query;
	}

	/**
	 * Column names from the QSO table that may appear in advanced search filters.
	 *
	 * @return array<string, true>
	 */
	function get_allowed_search_fields() {
		$allowed = array();
		foreach ($this->get_table_columns()->result() as $row) {
			if (!empty($row->Field)) {
				$allowed[$row->Field] = true;
			}
		}
		return $allowed;
	}

	function get_stored_queries() {
		$this->db->where('userid', $this->session->userdata('user_id'));
		return $this->db->get('queries')->result();
	}

	/**
	 * Load one stored query owned by the current user, or null.
	 */
	function get_owned_query($id) {
		$this->db->where('id', (int) $id);
		$this->db->where('userid', $this->session->userdata('user_id'));
		$query = $this->db->get('queries', 1);
		if ($query->num_rows() !== 1) {
			return null;
		}
		return $query->row();
	}

	function delete_query($id) {
		$this->db->delete('queries', array('id' => xss_clean($id), 'userid' =>$this->session->userdata('user_id')));
	}

}
