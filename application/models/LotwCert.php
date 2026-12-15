<?php

class LotwCert extends CI_Model {

	/*
	|--------------------------------------------------------------------------
	| Function: lotw_certs
	|--------------------------------------------------------------------------
	|
	| Returns all lotw_certs for a selected user via the $user_id parameter
	|
	*/
	function lotw_certs($user_id) {

		$this->db->select('lotw_certs.lotw_cert_id as lotw_cert_id, lotw_certs.callsign as callsign, dxcc_entities.name as cert_dxcc, dxcc_entities.end as cert_dxcc_end, lotw_certs.qso_start_date as qso_start_date, lotw_certs.qso_end_date as qso_end_date, lotw_certs.date_created as date_created, lotw_certs.date_expires as date_expires, lotw_certs.last_upload as last_upload, lotw_certs.archived as archived');
		$this->db->where('user_id', $user_id);
		$this->db->join('dxcc_entities','lotw_certs.cert_dxcc_id = dxcc_entities.adif','left');
		$this->db->order_by('cert_dxcc', 'ASC');
		$query = $this->db->get('lotw_certs');

		return $query;
	}

	function lotw_cert_details($callsign, $dxcc) {
		$this->db->where('cert_dxcc_id', $dxcc);
		$this->db->where('callsign', $callsign);
		$query = $this->db->get('lotw_certs');

		return $query->row();
	}

	function find_cert($callsign, $dxcc, $user_id) {
		$this->db->where('user_id', $user_id);
		$this->db->where('cert_dxcc_id', $dxcc);
		$this->db->where('callsign', $callsign);
		$query = $this->db->get('lotw_certs');

		return $query->num_rows();
	}

	function store_certificate($user_id, $callsign, $dxcc, $date_created, $date_expires, $qso_start_date, $qso_end_date, $cert_key, $general_cert) {
		$data = array(
		    'user_id' => $user_id,
		    'callsign' => $callsign,
		    'cert_dxcc_id' => $dxcc,
		    'date_created' => $date_created,
		    'date_expires' => $date_expires,
		    'qso_start_date' => $qso_start_date,
		    'qso_end_date' => $qso_end_date . ' 23:59:59',
		    'cert_key' => $cert_key,
		    'cert' => $general_cert,
		);

		$this->db->insert('lotw_certs', $data);
		$this->invalidate_cert_status_cache($user_id);
	}

	function update_certificate($user_id, $callsign, $dxcc, $date_created, $date_expires, $qso_start_date, $qso_end_date, $cert_key, $general_cert) {
		$data = array(
		    'cert_dxcc_id' => $dxcc,
		    'date_created' => $date_created,
		    'date_expires' => $date_expires,
		    'qso_start_date' => $qso_start_date,
		    'qso_end_date' => $qso_end_date . ' 23:59:59',
		    'cert_key' => $cert_key,
		    'cert' => $general_cert
		);

		$this->db->where('user_id', $user_id);
		$this->db->where('callsign', $callsign);
		$this->db->where('cert_dxcc_id', $dxcc);
		$this->db->update('lotw_certs', $data);
		$this->invalidate_cert_status_cache($user_id);
	}

	function delete_certificate($user_id, $lotw_cert_id) {
		$this->db->where('lotw_cert_id', $lotw_cert_id);
		$this->db->where('user_id', $user_id);
		$this->db->delete('lotw_certs');
		$this->invalidate_cert_status_cache($user_id);
	}

	function toggle_archive_certificate($user_id, $lotw_cert_id) {
		// Use single UPDATE with calculated toggle instead of SELECT+UPDATE
		// archived = 1 - archived toggles between 0 and 1
		$this->db->set('archived', '1 - archived', FALSE);
		$this->db->where('lotw_cert_id', $lotw_cert_id);
		$this->db->where('user_id', $user_id);
		$this->db->update('lotw_certs');
		
		if ($this->db->affected_rows() == 0) {
			return false;
		}

		$this->invalidate_cert_status_cache($user_id);
		
		// Get final status to return
		$this->db->select('archived');
		$this->db->where('lotw_cert_id', $lotw_cert_id);
		$this->db->where('user_id', $user_id);
		$query = $this->db->get('lotw_certs');
		
		if($query->num_rows() > 0) {
			return array('archived' => $query->row()->archived);
		}
		
		return false;
	}

	function last_upload($certID) {

      $data = array(
           'last_upload' => date("Y-m-d H:i:s"),
      );


    $this->db->where('lotw_cert_id', $certID);

    $this->db->update('lotw_certs', $data);

    return "Updated";
  }

	function empty_table($table) {
		$this->db->empty_table($table);
		if ($table === 'lotw_certs') {
			$this->lotw_cert_status_cache = array();
			$CI =& get_instance();
			$cache_path = $CI->config->item('cache_path');
			$dir = ($cache_path === '' || $cache_path === FALSE || $cache_path === NULL)
				? APPPATH . 'cache/'
				: rtrim($cache_path, '/\\') . DIRECTORY_SEPARATOR;
			$files = @glob($dir . 'lotw_cert_dates_*');
			if (is_array($files)) {
				foreach ($files as $file) {
					if (is_file($file)) {
						@unlink($file);
					}
				}
			}
		}
	}

   private $lotw_cert_status_cache = array();

   private function get_lotw_cache() {
      $CI =& get_instance();
      if (!isset($CI->cache)) {
         $CI->load->driver('cache', array('adapter' => 'file'));
      }
      return $CI->cache;
   }

   public function invalidate_cert_status_cache($user_id = null) {
      $this->lotw_cert_status_cache = array();
      $uid = (int) $user_id;
      if ($uid > 0) {
         $this->get_lotw_cache()->delete('lotw_cert_dates_' . $uid);
      }
   }

   function lotw_cert_status($user_id, $date) {
      $cache_key = $user_id . '|' . $date;
      if (isset($this->lotw_cert_status_cache[$cache_key])) {
         return $this->lotw_cert_status_cache[$cache_key];
      }

      $uid = (int) $user_id;
      $use_cache = !is_cli() && $uid > 0;
      $expiry_dates = FALSE;
      if ($use_cache) {
         $cached = $this->get_lotw_cache()->get('lotw_cert_dates_' . $uid);
         if (is_array($cached)) {
            $expiry_dates = $cached;
         }
      }

      if ($expiry_dates === FALSE) {
         $this->db->select('date_expires');
         $this->db->where('user_id', $user_id);
         $this->db->where('archived', 0);
         $certs = $this->db->get('lotw_certs')->result();

         $expiry_dates = array();
         foreach ($certs as $cert) {
            $expiry_dates[] = $cert->date_expires;
         }

         if ($use_cache) {
            $this->get_lotw_cache()->save('lotw_cert_dates_' . $uid, $expiry_dates, 900);
         }
      }

      $expired = false;
      $expiring = false;
      $now = strtotime($date);
      $soon = $now + (30 * 86400);

      foreach ($expiry_dates as $date_expires) {
         $expires = strtotime($date_expires);
         if ($expires < $now) {
            $expired = true;
         } elseif ($expires > $now && $expires < $soon) {
            $expiring = true;
         }
      }

      $status = array('expired' => $expired, 'expiring' => $expiring);
      $this->lotw_cert_status_cache[$cache_key] = $status;
      return $status;
   }

   function lotw_cert_expired($user_id, $date) {
      return $this->lotw_cert_status($user_id, $date)['expired'];
   }

   function lotw_cert_expiring($user_id, $date) {
      return $this->lotw_cert_status($user_id, $date)['expiring'];
   }

}
?>
