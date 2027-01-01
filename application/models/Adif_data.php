<?php

class adif_data extends CI_Model {

    function export_all($api_key = null) {
        $CI =& get_instance();
        $CI->load->model('logbooks_model');
        if ($api_key != null) {
            $CI->load->model('api_model');
            if (strpos($this->api_model->access($api_key), 'r') !== false) {
                $this->api_model->update_last_used($api_key);
                $user_id = $this->api_model->key_userid($api_key);
                $logbooks_locations_array = $this->list_station_locations($user_id);
            }
        } else {
            $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
        }

        $this->db->select($this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
        $this->db->order_by("COL_TIME_ON", "ASC");
        $this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
        $this->db->where_in('station_profile.station_id', $logbooks_locations_array);
        $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif');
        $query = $this->db->get($this->config->item('table_name'));

        return $query;
    }

    function list_station_locations($user_id) {
        $this->db->where('user_id', $user_id);
		$query = $this->db->get('station_profile');
		
		if ($query->num_rows() == 0) {
            return array();
		}
        
        $locations_array = array();
        foreach ($query->result() as $row) {
            array_push($locations_array, $row->station_id);
        }

        return $locations_array;
	}

    function export_printrequested($station_id = NULL) {
        $this->load->model('stations');
        $active_station_id = $this->stations->find_active();

        $this->db->select($this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);

		if ($station_id == NULL) {
			$this->db->where($this->config->item('table_name').'.station_id', $active_station_id);
		} else if ($station_id != 'All') {
			$this->db->where($this->config->item('table_name').'.station_id', $station_id);
		}

        $this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
        $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif');
        // always filter user. this ensures that even if the station_id is from another user no inaccesible QSOs will be returned
        $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
        $this->db->where_in('COL_QSL_SENT', array('R', 'Q'));
        $this->db->order_by("COL_TIME_ON", "ASC");
        $query = $this->db->get($this->config->item('table_name'));

        return $query;
    }

    function sat_all() {
        $this->load->model('stations');
        $active_station_id = $this->stations->find_active();

        $this->db->select(''.$this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
        $this->db->from($this->config->item('table_name'));
        $this->db->where($this->config->item('table_name').'.station_id', $active_station_id);
        $this->db->where($this->config->item('table_name').'.COL_PROP_MODE', 'SAT');

        $this->db->order_by($this->config->item('table_name').".COL_TIME_ON", "ASC");

        $this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
        $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');

        return $this->db->get();
    }

    function satellte_lotw() {
        $this->load->model('stations');
        $active_station_id = $this->stations->find_active();

        $this->db->select(''.$this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
        $this->db->from($this->config->item('table_name'));
        $this->db->where($this->config->item('table_name').'.station_id', $active_station_id);
        $this->db->where($this->config->item('table_name').'.COL_PROP_MODE', 'SAT');

        $where = $this->config->item('table_name').".COL_LOTW_QSLRDATE IS NOT NULL";
        $this->db->where($where);

        $this->db->order_by($this->config->item('table_name').".COL_TIME_ON", "ASC");


        $this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
        $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');

        return $this->db->get();
    }

    function export_custom($from, $to, $station_id, $exportLotw = false) {
        // be sure that station belongs to user
        $CI =& get_instance();
        $CI->load->model('Stations');
        if (!$CI->Stations->check_station_is_accessible($station_id)) {
            return;
        }

        $this->db->select(''.$this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
        $this->db->from($this->config->item('table_name'));
        $this->db->where($this->config->item('table_name').'.station_id', $station_id);

        // If date is set, use sargable datetime bounds so MySQL can use the COL_TIME_ON index
        if ($from) {
			$this->db->where($this->config->item('table_name').'.COL_TIME_ON >=', $from . ' 00:00:00');
        }
        if ($to) {
			$this->db->where($this->config->item('table_name').'.COL_TIME_ON <=', $to . ' 23:59:59');
        }
        if ($exportLotw) {
            $this->db->group_start();
            $this->db->where($this->config->item('table_name').".COL_LOTW_QSL_SENT != 'Y'");
            $this->db->or_where($this->config->item('table_name').".COL_LOTW_QSL_SENT", NULL);
            $this->db->group_end();
        }

        $this->db->order_by($this->config->item('table_name').".COL_TIME_ON", "ASC");

        $this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
        $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');

        return $this->db->get();
    }

    /**
     * QSOs of ONE station location owned by ONE user, with an internal QSO ID
     * strictly greater than $after_id, oldest ID first. Used by the incremental
     * api/get_contacts_adif endpoint.
     *
     * Ownership is enforced in the query itself (station_profile.user_id), so a
     * station_id belonging to another user can never match, regardless of what
     * the caller checked beforehand.
     *
     * @param int $station_id Station location ID (station_profile.station_id)
     * @param int $user_id    Owner of the station (the API key owner)
     * @param int $after_id   Return only COL_PRIMARY_KEY > $after_id
     * @param int $limit      Maximum number of rows
     */
    function export_station_after_id($station_id, $user_id, $after_id, $limit) {
        $table = $this->config->item('table_name');

        $this->db->select($table.'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
        $this->db->from($table);
        $this->db->join('station_profile', 'station_profile.station_id = '.$table.'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
        $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');
        $this->db->where($table.'.station_id', (int)$station_id);
        $this->db->where('station_profile.user_id', (int)$user_id);
        $this->db->where($table.'.COL_PRIMARY_KEY >', (int)$after_id);
        $this->db->order_by($table.'.COL_PRIMARY_KEY', 'ASC');
        $this->db->limit((int)$limit);

        return $this->db->get();
    }

    function export_lotw() {
        $this->load->model('stations');
        $active_station_id = $this->stations->find_active();


        $this->db->select(''.$this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
        $this->db->from($this->config->item('table_name'));
        $this->db->where($this->config->item('table_name').'.station_id', $active_station_id);
        $this->db->group_start();
        $this->db->where($this->config->item('table_name').".COL_LOTW_QSL_SENT != 'Y'");
        $this->db->or_where($this->config->item('table_name').".COL_LOTW_QSL_SENT", NULL);
        $this->db->group_end();

        $this->db->order_by($this->config->item('table_name').".COL_TIME_ON", "ASC");

        $this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
        $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');

        return $this->db->get();
    }

    function mark_lotw_sent($id) {
       $data = array(
       		'COL_LOTW_QSL_SENT' => 'Y'
    	  );

		$this->db->set('COL_LOTW_QSLSDATE', 'now()', FALSE);
    	$this->db->where('COL_PRIMARY_KEY', $id);
    	$this->db->update($this->config->item('table_name'), $data);
    }

    function mark_lotw_sent_batch(array $ids) {
        if (empty($ids)) {
            return;
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        foreach (array_chunk($ids, 1000) as $chunk) {
            $this->db->set('COL_LOTW_QSL_SENT', 'Y');
            $this->db->set('COL_LOTW_QSLSDATE', 'now()', FALSE);
            $this->db->where_in('COL_PRIMARY_KEY', $chunk);
            $this->db->update($this->config->item('table_name'));
        }
    }

	function sig_all($type) {
		$CI =& get_instance();
		$CI->load->model('logbooks_model');
		$logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        $this->db->select(''.$this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country');
        $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
		$this->db->from($this->config->item('table_name'));
		$this->db->where_in($this->config->item('table_name').'.station_id', $logbooks_locations_array);
		$this->db->where($this->config->item('table_name').'.COL_SIG', $type);

		$this->db->order_by($this->config->item('table_name').".COL_TIME_ON", "ASC");

		$this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
        $this->db->join($this->config->item('auth_table').' users', 'station_profile.user_id = users.user_id', 'left');
		$this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');

		return $this->db->get();
	}
}

?>
