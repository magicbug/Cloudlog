<?php
class Qsl_model extends CI_Model
{
    function getQsoWithQslList()
    {
        $CI = &get_instance();
        $CI->load->model('logbooks_model');
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        if (is_array($logbooks_locations_array) && !empty($logbooks_locations_array)) {
            $this->db->select('*');
            $this->db->from($this->config->item('table_name'));
            $this->db->join('qsl_images', 'qsl_images.qsoid = ' . $this->config->item('table_name') . '.col_primary_key');
            $this->db->where_in('station_id', $logbooks_locations_array);
            $this->db->order_by("id", "desc");

            return $this->db->get();
        } else {
            return false;
        }
    }

    function getQslForQsoId($id)
    {
        $clean_id = (int) $id;

        // be sure that QSO belongs to user
        $CI = &get_instance();
        $CI->load->model('logbook_model');
        if (!$CI->logbook_model->check_qso_is_accessible($clean_id)) {
            return;
        }

        $this->db->select('*');
        $this->db->from('qsl_images');
        $this->db->where('qsoid', $clean_id);

        return $this->db->get()->result();
    }

    function saveQsl($qsoid, $filename)
    {
        $clean_id = (int) $qsoid;

        // be sure that QSO belongs to user and user has write permission
        $CI = &get_instance();
        $CI->load->model('logbook_model');
        if (!$CI->logbook_model->check_qso_is_writable($clean_id)) {
            return;
        }

        $safe_filename = safe_media_basename($filename);
        if ($safe_filename === null) {
            return;
        }

        $data = array(
            'qsoid' => $clean_id,
            'filename' => $safe_filename
        );

        $this->db->insert('qsl_images', $data);

        return $this->db->insert_id();
    }

    function deleteQsl($id)
    {
        $clean_id = (int) $id;

        // be sure that QSO belongs to user and user has write permission
        $CI = &get_instance();
        $CI->load->model('logbook_model');
        $this->db->select('qsoid');
        $this->db->from('qsl_images');
        $this->db->where('id', $clean_id);
        $row = $this->db->get()->row();
        if ($row === null) {
            return;
        }
        $qsoid = (int) $row->qsoid;
        if (!$CI->logbook_model->check_qso_is_writable($qsoid)) {
            return;
        }

        // Delete Mode
        $this->db->delete('qsl_images', array('id' => $clean_id));
    }

    function getFilename($id)
    {
        $clean_id = (int) $id;

        // be sure that QSO belongs to user
        $CI = &get_instance();
        $CI->load->model('logbook_model');
        $this->db->select('qsoid');
        $this->db->from('qsl_images');
        $this->db->where('id', $clean_id);
        $row = $this->db->get()->row();
        if ($row === null) {
            return;
        }
        $qsoid = (int) $row->qsoid;
        if (!$CI->logbook_model->check_qso_is_writable($qsoid)) {
            return;
        }

        $this->db->select('filename');
        $this->db->from('qsl_images');
        $this->db->where('id', $clean_id);

        return $this->db->get();
    }

    function searchQsos($callsign)
    {
        $CI = &get_instance();
        $CI->load->model('logbooks_model');
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        $this->db->select($this->config->item('table_name') . '.*, station_profile.station_gridsquare, dxcc_entities.lat, dxcc_entities.`long`, dxcc_entities.name', false);
        $this->db->from($this->config->item('table_name'));
        $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id', 'left');
        $this->db->join('dxcc_entities', $this->config->item('table_name') . '.col_dxcc = dxcc_entities.adif', 'left');
        $this->db->where_in($this->config->item('table_name') . '.station_id', $logbooks_locations_array);
        $this->db->where('col_call', $callsign);

        return $this->db->get();
    }

    function addQsotoQsl($qsoid, $filename)
    {
        $clean_qsoid = (int) $qsoid;
        $safe_filename = safe_media_basename($filename);
        if ($safe_filename === null) {
            return;
        }

        // be sure that QSO belongs to user
        $CI = &get_instance();
        $CI->load->model('logbook_model');
        if (!$CI->logbook_model->check_qso_is_writable($clean_qsoid)) {
            return;
        }

        $data = array(
            'qsoid' => $clean_qsoid,
            'filename' => $safe_filename
        );

        $this->db->insert('qsl_images', $data);

        return $this->db->insert_id();
    }
}
