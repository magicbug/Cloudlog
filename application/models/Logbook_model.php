<?php

class Logbook_model extends CI_Model
{
  private $import_station_cache = array();
  private $submode_cache = array();
  private $dxcc_entity_cache = array();
  private $dxcc_lookup_cache = array();

  private function get_import_station_context($station_id, $apicall)
  {
    $cache_key = (string) $station_id . '|' . (string) $this->session->userdata('user_id') . '|' . ($apicall ? '1' : '0');
    if (array_key_exists($cache_key, $this->import_station_cache)) {
      return $this->import_station_cache[$cache_key];
    }

    $this->load->model('stations');
    $accessible = $apicall ? true : (bool) $this->stations->check_station_is_accessible($station_id);
    if (!$accessible) {
      $ctx = array('accessible' => false, 'profile' => null, 'station_row' => null);
      $this->import_station_cache[$cache_key] = $ctx;
      return $ctx;
    }

    $profile = $this->stations->profile_clean($station_id);
    $station_row = null;
    if ($station_id != "0") {
      $this->db->select('station_profile.*, dxcc_entities.name as station_country');
      $this->db->where('station_id', $station_id);
      $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');
      $station_result = $this->db->get('station_profile');
      if ($station_result->num_rows() > 0) {
        $station_row = $station_result->row_array();
      }
    }

    $ctx = array(
      'accessible' => true,
      'profile' => $profile,
      'station_row' => $station_row,
    );
    $this->import_station_cache[$cache_key] = $ctx;
    return $ctx;
  }

  private function normalize_pota_refs($value)
  {
    if ($value === null) {
      return '';
    }

    $parts = preg_split('/\s*,\s*/', strtoupper(trim((string)$value)));
    $parts = array_filter($parts, static function ($part) {
      return $part !== '';
    });

    return implode(',', $parts);
  }

  private function rda_code($value)
  {
    $this->load->library('rda_award');
    return $this->rda_award->normalize($value);
  }

  /*
   * ADIF keeps the RDA district in CNTY. Some Russian loggers write a separate RDA tag,
   * or SIG RDA with the code in SIG_INFO; those fill CNTY only when it is empty.
   */
  private function import_cnty($record)
  {
    if (!empty($record['cnty'])) {
      return $record['cnty'];
    }
    $code = $this->rda_code($record['rda'] ?? '');
    if ($code === null && strtoupper(trim((string)($record['sig'] ?? ''))) === 'RDA') {
      $code = $this->rda_code($record['sig_info'] ?? '');
    }
    return $code ?? '';
  }

  /**
   * Clear dashboard cache for all users with access to a station
   * This should be called whenever QSOs are added, edited, or deleted
   * to ensure dashboard statistics remain accurate
   * 
   * @param int $station_id The station ID affected by the change (optional)
   */
  private function clear_dashboard_cache($station_id = null)
  {
    $CI = &get_instance();
    $CI->load->driver('cache', array('adapter' => 'file'));
    
    // If station_id is provided, get all users with access to that station
    if ($station_id !== null) {
      // Get the station owner
      $this->db->select('user_id');
      $this->db->where('station_id', $station_id);
      $query = $this->db->get('station_profile');
      
      $user_ids = array();
      if ($query->num_rows() > 0) {
        $user_ids[] = $query->row()->user_id;
      }
      
      // Also get users with shared access via station_logbooks_permissions
      $this->db->distinct();
      $this->db->select('user_id');
      $this->db->join('station_logbooks_relationship', 'station_logbooks_relationship.station_logbook_id = station_logbooks_permissions.logbook_id');
      $this->db->where('station_logbooks_relationship.station_location_id', $station_id);
      $query = $this->db->get('station_logbooks_permissions');
      
      if ($query->num_rows() > 0) {
        foreach ($query->result() as $row) {
          if (!in_array($row->user_id, $user_ids)) {
            $user_ids[] = $row->user_id;
          }
        }
      }
      
      // Clear cache for each affected user
      foreach ($user_ids as $user_id) {
        // Get all logbooks for this user to clear all possible cache entries
        $this->db->select('logbook_id');
        $this->db->where('user_id', $user_id);
        $logbook_query = $this->db->get('station_logbooks');
        
        foreach ($logbook_query->result() as $logbook) {
          $cache_key = 'dashboard_stats_' . $user_id . '_' . $logbook->logbook_id;
          $CI->cache->delete($cache_key . '_qso');
          $CI->cache->delete($cache_key . '_countries');
          $CI->cache->delete($cache_key . '_vucc');
          $CI->cache->delete($cache_key . '_qsl');
        }
      }
    } else {
      // No station specified - clear all dashboard cache (nuclear option)
      // This is less efficient but ensures consistency
      $CI->cache->clean();
    }
  }

  /**
   * @param int|string $station_id
   * @param string $client_ref
   */
  public function qso_exists_for_client_ref($station_id, $client_ref)
  {
    if ($station_id === '' || $station_id === '0' || $client_ref === null || $client_ref === '') {
      return false;
    }

    $this->db->select('COL_PRIMARY_KEY');
    $this->db->where('station_id', $station_id);
    $this->db->where('COL_CLIENT_REF', $client_ref);
    $query = $this->db->get($this->config->item('table_name'), 1);

    return $query->num_rows() > 0;
  }

  /* Add QSO to Logbook */
  function create_qso()
  {
    $CI = &get_instance();
    $CI->load->helper('client_ref');

    $station_id = $this->input->post('station_profile');
    if ($station_id == "" || $station_id == "0") {
      $CI->load->model('stations');
      $station_id = $CI->stations->find_active();
    }

    $CI->load->model('stations');
    if (!$CI->stations->check_station_is_accessible($station_id)) {
      return 'station_not_accessible';
    }

    $client_ref = client_ref_normalize($this->input->post('client_ref'));

    if ($client_ref !== null && $this->qso_exists_for_client_ref($station_id, $client_ref)) {
      return 'duplicate';
    }

    $callsign = str_replace('Ø', '0', $this->input->post('callsign'));
    // Join date+time - Parse date according to user's format preference
    $parsed_date = $this->parse_user_date($this->input->post('start_date'));
    $datetime = $parsed_date . " " . $this->input->post('start_time');
    if ($this->input->post('end_time') != null) {
      $datetime_off = $parsed_date . " " . $this->input->post('end_time');
      // if time off < time on, and time off is on 00:xx >> add 1 day (concidering start and end are between 23:00 and 00:59) //
      $_tmp_datetime_off = strtotime($datetime_off);
      if (($_tmp_datetime_off < strtotime($datetime)) && (substr($this->input->post('end_time'), 0, 2) == "00")) {
        $datetime_off = date("Y-m-d H:i:s", ($_tmp_datetime_off + 60 * 60 * 24));
      }
    } else {
      $datetime_off = $datetime;
    }
    if ($this->input->post('prop_mode') != null) {
      $prop_mode = $this->input->post('prop_mode');
    } else {
      $prop_mode = "";
    }

    if ($this->input->post('sat_name')) {
      $prop_mode = "SAT";
    }

    // Contest exchange, need to separate between serial and other type of exchange
    if ($this->input->post('exchangetype')) {
      switch ($this->input->post('exchangetype')) {
        case 'Exchange':
          $srx_string = $this->input->post('exch_rcvd') == '' ? null : $this->input->post('exch_rcvd');
          $stx_string = $this->input->post('exch_sent') == '' ? null : $this->input->post('exch_sent');
          $srx = null;
          $stx = null;
          break;
        case 'Gridsquare':
          $srx_string = null;
          $stx_string = null;
          $srx = null;
          $stx = null;
          break;
        case 'Serial':
          $srx = $this->input->post('exch_serial_r') == '' ? null : $this->input->post('exch_serial_r');
          $stx = $this->input->post('exch_serial_s') == '' ? null : $this->input->post('exch_serial_s');
          $srx_string = null;
          $stx_string = null;
          break;
        case 'Serialexchange':
          $srx_string = $this->input->post('exch_rcvd') == '' ? null : $this->input->post('exch_rcvd');
          $stx_string = $this->input->post('exch_sent') == '' ? null : $this->input->post('exch_sent');
          $srx = $this->input->post('exch_serial_r') == '' ? null : $this->input->post('exch_serial_r');
          $stx = $this->input->post('exch_serial_s') == '' ? null : $this->input->post('exch_serial_s');
          break;
        case 'Serialgridsquare':
          $srx = $this->input->post('exch_serial_r') == '' ? null : $this->input->post('exch_serial_r');
          $stx = $this->input->post('exch_serial_s') == '' ? null : $this->input->post('exch_serial_s');
          $srx_string = null;
          $stx_string = null;
          break;
        case 'None':
          $srx_string = null;
          $stx_string = null;
          $srx = null;
          $stx = null;
          break;
      }
    } else {
      $srx_string = null;
      $stx_string = null;
      $srx = null;
      $stx = null;
    }

    if ($this->input->post('contestname')) {
      $contestid = $this->input->post('contestname');
    } else {
      $contestid = null;
    }

    if ($this->session->userdata('user_locator')) {
      $locator = $this->session->userdata('user_locator');
    } else {
      $locator = $this->config->item('locator');
    }

    if ($this->input->post('transmit_power')) {
      $tx_power = $this->input->post('transmit_power');
    } else {
      $tx_power = null;
    }

    if ($this->input->post('country') == "") {
      $dxcc = $this->check_dxcc_table(strtoupper(trim($callsign)), $datetime);
      $country = ucwords(strtolower($dxcc[1]), "- (/");
      $dxcc_id = $dxcc[0];
    } else {
      $country = $this->input->post('country');
    }



    if ($this->input->post('cqz') == "") {
      $dxcc = $this->check_dxcc_table(strtoupper(trim($callsign)), $datetime);
      if (empty($dxcc[2])) {
        $cqz = null;
      } else {
        $cqz = $dxcc[2];
      }
    } else {
      $cqz = $this->input->post('cqz');
    }

    if ($this->input->post('dxcc_id') == "") {
      $dxcc = $this->check_dxcc_table(strtoupper(trim($callsign)), $datetime);
      if (empty($dxcc[0])) {
        $dxcc_id = null;
      } else {
        $dxcc_id = $dxcc[0];
      }
    } else {
      // if $country isn't empty and dxcc_id is 0 use the DXCC ID from the callsign lookup
      if (!empty($country) && $this->input->post('dxcc_id') == "0") {
        $dxcc = $this->check_dxcc_table(strtoupper(trim($callsign)), $datetime);
        $dxcc_id = !empty($dxcc[0]) ? $dxcc[0] : 0;
      } else {
        $dxcc_id = $this->input->post('dxcc_id');
      }
    }

    if ($this->input->post('continent') == "") {

      $dxcc = $this->check_dxcc_table(strtoupper(trim($callsign)), $datetime);
      if (empty($dxcc[3])) {
        $continent = null;
      } else {
        $continent = $dxcc[3];
      }
    } else {
      $continent = $this->input->post('continent');
    }

    $mode = $this->get_main_mode_if_submode($this->input->post('mode'));
    if ($mode == null) {
      $mode = $this->input->post('mode');
      $submode = null;
    } else {
      $submode = $this->input->post('mode');
    }

    if ($this->input->post('county') && $this->input->post('usa_state')) {
      $clean_county_input = trim($this->input->post('usa_state')) . "," . trim($this->input->post('county'));
    } else {
      $clean_county_input = $this->rda_code($this->input->post('rda'));
    }

    if ($this->input->post('copyexchangetodok')) {
      $darc_dok = $this->input->post('exch_rcvd');
    } else {
      $darc_dok = $this->input->post('darc_dok');
    }

    //$darc_dok = $this->input->post('darc_dok');
    // Handle both single gridsquare (locator) and multiple gridsquares (vucc_grids) from SimpleFLE
    $qso_locator = strtoupper(trim(xss_clean($this->input->post('vucc_grids') ?? '') ?: xss_clean($this->input->post('locator') ?? '')));
    $qso_name = $this->input->post('name');
    $qso_age = null;
    $qso_usa_state = $this->input->post('usa_state') ?: ($this->input->post('ca_province') ?: '');
    $qso_rx_power = null;

    if ($this->input->post('copyexchangeto')) {
      switch ($this->input->post('copyexchangeto')) {
        case 'dok':
          $darc_dok = $srx_string;
          break;
        case 'locator':
          $qso_locator = strtoupper(trim(xss_clean($srx_string)));
          break;
        case 'name':
          $qso_name = $srx_string;
          break;
        case 'age':
          $qso_age = $srx_string;
          break;
        case 'state':
          $qso_usa_state = $srx_string;
          break;
        case 'power':
          $qso_rx_power = $srx_string;
          break;
        // Example for more sophisticated exchanges and their split into the db:
        //case 'name/power':
        //  if (strlen($srx_string) == 0) break;
        //  $exch_pt = explode(" ",$srx_string);
        //  $qso_name = $exch_pt[0];
        //  if (count($exch_pt)>1) $qso_power = $exch_pt[1];
        //  break;
        default:
      }
    }

    if ($this->input->post('qsl_sent')) {
      $qsl_sent = $this->input->post('qsl_sent');
    } else {
      $qsl_sent = 'N';
    }

    if ($this->input->post('qsl_rcvd')) {
      $qsl_rcvd = $this->input->post('qsl_rcvd');
    } else {
      $qsl_rcvd = 'N';
    }

    if ($qsl_sent == 'N') {
      $qslsdate = null;
    } else {
      $qslsdate = date('Y-m-d H:i:s');
    }

    if ($qsl_rcvd == 'N') {
      $qslrdate = null;
    } else {
      $qslrdate = date('Y-m-d H:i:s');
    }

    // Create array with QSO Data
    $data = array(
      'COL_TIME_ON' => $datetime,
      'COL_TIME_OFF' => $datetime_off,
      'COL_CALL' => strtoupper(trim($callsign)),
      'COL_BAND' => $this->input->post('band'),
      'COL_BAND_RX' => $this->input->post('band_rx'),
      'COL_FREQ' => $this->parse_frequency($this->input->post('freq_display')),
      'COL_MODE' => $mode,
      'COL_SUBMODE' => $submode,
      'COL_RST_RCVD' => $this->input->post('rst_rcvd'),
      'COL_RST_SENT' => $this->input->post('rst_sent'),
      'COL_NAME' => $qso_name,
      'COL_COMMENT' => $this->input->post('comment'),
      'COL_SAT_NAME' => $this->input->post('sat_name') == null ? '' : strtoupper($this->input->post('sat_name')),
      'COL_SAT_MODE' => $this->input->post('sat_mode') == null ? '' : strtoupper($this->input->post('sat_mode')),
      'COL_COUNTRY' => $country,
      'COL_CONT' => $continent,
      'COL_QSLSDATE' => $qslsdate,
      'COL_QSLRDATE' => $qslrdate,
      'COL_QSL_SENT' => $qsl_sent,
      'COL_QSL_RCVD' => $qsl_rcvd,
      'COL_QSL_SENT_VIA' => $this->input->post('qsl_sent_method'),
      'COL_QSL_RCVD_VIA' => $this->input->post('qsl_rcvd_method'),
      'COL_QSL_VIA' => $this->input->post('qsl_via'),
      'COL_QSLMSG' => $this->input->post('qslmsg'),
      'COL_OPERATOR' => $this->input->post('operator_callsign') ?? $this->session->userdata('operator_callsign'),
      'COL_QTH' => $this->input->post('qth'),
      'COL_PROP_MODE' => $prop_mode,
      'COL_IOTA' => $this->input->post('iota_ref')  == null ? '' : trim($this->input->post('iota_ref')),
      'COL_DISTANCE' => $this->input->post('distance'),
      'COL_FREQ_RX' => $this->parse_frequency($this->input->post('freq_display_rx')),
      'COL_ANT_AZ' => null,
      'COL_ANT_EL' => null,
      'COL_A_INDEX' => null,
      'COL_AGE' => $qso_age,
      'COL_TEN_TEN' => null,
      'COL_TX_PWR' => $tx_power,
      'COL_STX' => $stx,
      'COL_SRX' => $srx,
      'COL_STX_STRING' => $stx_string == null ? '' : strtoupper(trim($stx_string)),
      'COL_SRX_STRING' => $srx_string == null ? '' : strtoupper(trim($srx_string)),
      'COL_CONTEST_ID' => $contestid,
      'COL_NR_BURSTS' => null,
      'COL_NR_PINGS' => null,
      'COL_MAX_BURSTS' => null,
      'COL_K_INDEX' => null,
      'COL_SFI' => null,
      'COL_RX_PWR' => $qso_rx_power,
      'COL_LAT' => null,
      'COL_LON' => null,
      'COL_DXCC' => $dxcc_id,
      'COL_CQZ' => $cqz,
      'COL_STATE' => $qso_usa_state,
      'COL_CNTY' => $clean_county_input,
      'COL_SOTA_REF' => $this->input->post('sota_ref') == null ? '' : trim($this->input->post('sota_ref')),
      'COL_WWFF_REF' => $this->input->post('wwff_ref') == null ? '' : trim($this->input->post('wwff_ref')),
      'COL_POTA_REF' => $this->normalize_pota_refs($this->input->post('pota_ref')),
      'COL_SIG' => $this->input->post('sig') == null ? '' : trim($this->input->post('sig')),
      'COL_SIG_INFO' => $this->input->post('sig_info') == null ? '' : trim($this->input->post('sig_info')),
      'COL_DARC_DOK' => $darc_dok  == null ? '' : strtoupper(trim($darc_dok)),
      'COL_NOTES' => $this->input->post('notes'),
      'COL_CLIENT_REF' => $client_ref,
    );

    $CI = &get_instance();
    $CI->load->model('stations');


    $station = null;

    // If station profile has been provided fill in the fields
    if ($station_id != "0") {
      $station = $this->check_station($station_id);
      $data['station_id'] = $station_id;

      // [eQSL default msg] add info to QSO for Contest or SFLE //
      if (empty($data['COL_QSLMSG']) && (($this->input->post('isSFLE') == true) || (!empty($data['COL_CONTEST_ID'])))) {
        $this->load->model('user_options_model');
        $options_object = $this->user_options_model->get_options('eqsl_default_qslmsg', array('option_name' => 'key_station_id', 'option_key' => $station_id))->result();
        $data['COL_QSLMSG'] = (isset($options_object[0]->option_value)) ? $options_object[0]->option_value : '';
      }

      if (strpos(trim($station['station_gridsquare']), ',') !== false) {
        $data['COL_MY_VUCC_GRIDS'] = strtoupper(trim($station['station_gridsquare']));
      } else {
        $data['COL_MY_GRIDSQUARE'] = strtoupper(trim($station['station_gridsquare']));
      }

      if ($this->exists_hrdlog_credentials($station_id)) {
        $data['COL_HRDLOG_QSO_UPLOAD_STATUS'] = 'N';
      }

      if ($this->exists_qrz_api_key($station_id)) {
        $data['COL_QRZCOM_QSO_UPLOAD_STATUS'] = 'N';
      }

      $data['COL_MY_CITY'] = strtoupper(trim($station['station_city']));
      $data['COL_MY_IOTA'] = strtoupper(trim($station['station_iota']));
      $data['COL_MY_SOTA_REF'] = strtoupper(trim($station['station_sota']));
      $data['COL_MY_WWFF_REF'] = $station['station_wwff'] ? strtoupper(trim($station['station_wwff'])) : '';
      $data['COL_MY_POTA_REF'] = $station['station_pota'] == null ? '' : $this->normalize_pota_refs($station['station_pota']);

      $data['COL_STATION_CALLSIGN'] = strtoupper(trim($station['station_callsign']));
      $data['COL_MY_DXCC'] = strtoupper(trim($station['station_dxcc']));
      $data['COL_MY_COUNTRY'] = $station['station_country'] == null ? '' : strtoupper(trim($station['station_country']));

      $data['COL_MY_CNTY'] = strtoupper(trim($station['station_cnty']));
      $data['COL_MY_CQ_ZONE'] = strtoupper(trim($station['station_cq']));
      $data['COL_MY_ITU_ZONE'] = strtoupper(trim($station['station_itu']));
    }

    // Decide whether its single gridsquare or a multi which makes it vucc_grids
    if (strpos($qso_locator, ',') !== false) {
      $data['COL_VUCC_GRIDS'] = strtoupper(preg_replace('/\s+/', '', $qso_locator));
    } else {
      $data['COL_GRIDSQUARE'] = $qso_locator;
    }

    $this->ensure_qso_distance($data, isset($station['station_gridsquare']) ? $station['station_gridsquare'] : null);

    // if eQSL username set, default SENT & RCVD to 'N' else leave as null
    if ($this->session->userdata('user_eqsl_name')) {
      $data['COL_EQSL_QSL_SENT'] = 'N';
      $data['COL_EQSL_QSL_RCVD'] = 'N';
    }

    // if LoTW username set, default SENT & RCVD to 'N' else leave as null
    if ($this->session->userdata('user_lotw_name')) {
      $data['COL_LOTW_QSL_SENT'] = 'N';
      $data['COL_LOTW_QSL_RCVD'] = 'N';
    }

    $this->load->library('cloudlog_hooks');
    $filtered_data = $this->cloudlog_hooks->apply_filters('qso.filter.before_save', $data, array(
      'source' => 'manual',
      'station_id' => $station_id,
    ));

    if (is_array($filtered_data)) {
      $data = $filtered_data;
    }

    $add_result = $this->add_qso($data, false);
    if ($add_result === 'duplicate') {
      return 'duplicate';
    }

    return 'ok';
  }

  public function check_last_lotw($call)
  {  // Fetch difference in days when $call has last updated LotW

    $sql = "select datediff(now(),lastupload) as DAYS from lotw_users where callsign = ?";  // Use binding to prevent SQL-injection
    $query = $this->db->query($sql, $call);
    $row = $query->row();
    if (isset($row)) {
      return ($row->DAYS);
    }
  }

  public function check_station($id)
  {

    $this->db->select('station_profile.*, dxcc_entities.name as station_country');
    $this->db->join('dxcc_entities', 'station_profile.station_dxcc = dxcc_entities.adif', 'left outer');
    $this->db->where('station_id', $id);
    $query = $this->db->get('station_profile');

    if ($query->num_rows() > 0) {
      $row = $query->row_array();
      return ($row);
    }
  }
  /*
	 * Used to fetch QSOs from the logbook in the awards
	 */
  public function qso_details($searchphrase, $band, $mode, $type, $qsl, $searchmode = null)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->join('dxcc_entities', 'dxcc_entities.adif = ' . $this->config->item('table_name') . '.COL_DXCC', 'left outer');
    $this->db->join('lotw_users lotw', 'lotw.callsign = ' . $this->config->item('table_name') . '.col_call', 'left');
    switch ($type) {
      case 'DXCC':
        $this->db->where('COL_COUNTRY', $searchphrase);
        break;
      case 'DXCC2':
        $this->db->where('COL_DXCC', $searchphrase);
        break;
      case 'IOTA':
        $this->db->where('COL_IOTA', $searchphrase);
        break;
      case 'VUCC':
        if ($searchmode == 'activated') {
          $this->db->like('station_gridsquare', $searchphrase);
        } else {
          $this->db->group_start();
          $this->db->like('COL_GRIDSQUARE', $searchphrase, 'after');
          $this->db->or_like('COL_VUCC_GRIDS', $searchphrase);
          $this->db->group_end();
        }
        break;
      case 'CQZone':
        $this->db->where('COL_CQZ', $searchphrase);
        break;
      case 'WAS':
        $this->db->where('COL_STATE', $searchphrase);
        $this->db->where_in('COL_DXCC', ['291', '6', '110']);
        break;
      case 'SOTA':
        $this->db->where('COL_SOTA_REF', $searchphrase);
        break;
      case 'WWFF':
        $this->db->where('COL_WWFF_REF', $searchphrase);
        break;
      case 'POTA':
        $this->db->group_start();
        $this->db->where('COL_POTA_REF', $searchphrase);
        $this->db->or_where("CONCAT(',', COL_POTA_REF, ',') LIKE '%," . $this->db->escape_like_str($searchphrase) . ",%'", null, false);
        $this->db->group_end();
        break;
      case 'DOK':
        $this->db->where('COL_DARC_DOK', $searchphrase);
        break;
      case 'RDA':
        $this->db->where("UPPER(REPLACE(REPLACE(COL_CNTY, ' ', ''), '-', '')) =", strtoupper(str_replace(array(' ', '-'), '', $searchphrase)));
        break;
      case 'WAJA':
        $state = str_pad($searchphrase, 2, '0', STR_PAD_LEFT);
        $this->db->where('COL_STATE', $state);
        $this->db->where('COL_DXCC', '339');
        break;
      case 'QSLRDATE':
        $this->db->where('COL_QSLRDATE >= CURDATE() AND COL_QSLRDATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
      case 'QSLSDATE':
        $this->db->where('COL_QSLSDATE >= CURDATE() AND COL_QSLSDATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
      case 'EQSLRDATE':
        $this->db->where('COL_EQSL_QSLRDATE >= CURDATE() AND COL_EQSL_QSLRDATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
      case 'EQSLSDATE':
        $this->db->where('COL_EQSL_QSLSDATE >= CURDATE() AND COL_EQSL_QSLSDATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
      case 'LOTWRDATE':
        $this->db->where('COL_LOTW_QSLRDATE >= CURDATE() AND COL_LOTW_QSLRDATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
      case 'LOTWSDATE':
        $this->db->where('COL_LOTW_QSLSDATE >= CURDATE() AND COL_LOTW_QSLSDATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
      case 'QRZRDATE':
        $this->db->where('COL_QRZCOM_QSO_DOWNLOAD_DATE >= CURDATE() AND COL_QRZCOM_QSO_DOWNLOAD_DATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
      case 'QRZSDATE':
        $this->db->where('COL_QRZCOM_QSO_UPLOAD_DATE >= CURDATE() AND COL_QRZCOM_QSO_UPLOAD_DATE < CURDATE() + INTERVAL 1 DAY', NULL, FALSE);
        break;
    }

    $this->db->where_in($this->config->item('table_name') . '.station_id', $logbooks_locations_array);

    if (strtolower($band) != 'all') {
      if ($band != "SAT") {
        $this->db->where('COL_PROP_MODE !=', 'SAT');
        $this->db->where('COL_BAND', $band);
      } else {
        $this->db->where('COL_PROP_MODE', "SAT");
      }
    }

    if (!empty($qsl)) {
      $qslfilter = array();
      if (strpos($qsl, "Q") !== false) {
        $qslfilter[] = 'COL_QSL_RCVD = "Y"';
      }
      if (strpos($qsl, "L") !== false) {
        $qslfilter[] = 'COL_LOTW_QSL_RCVD = "Y"';
      }
      if (strpos($qsl, "E") !== false) {
        $qslfilter[] = 'COL_EQSL_QSL_RCVD = "Y"';
      }
      $sql = "(" . implode(' OR ', $qslfilter) . ")";
      $this->db->where($sql);
    }

    if (strtolower($mode) != 'all' && $mode != '') {
      $this->db->group_start();
      $this->db->where('COL_MODE', $mode);
      $this->db->or_where('COL_SUBMODE', $mode);
      $this->db->group_end();
    }
    $this->db->order_by("COL_TIME_ON", "desc");

    $this->db->limit(500);

    $result =  $this->db->get($this->config->item('table_name'));
    return $result;
    //return $this->db->get($this->config->item('table_name'));
  }

  public function activated_grids_qso_details($searchphrase, $band, $mode)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (empty($logbooks_locations_array)) {
      return $this->db->query("SELECT * FROM " . $this->config->item('table_name') . " WHERE 1=0");
    }

    $table = $this->config->item('table_name');
    $params = array();

    $inner_where = 'WHERE sp_filter.station_gridsquare LIKE ? ';
    $params[] = '%' . $this->db->escape_like_str($searchphrase) . '%';

    $location_ids = array_map('intval', $logbooks_locations_array);
    $inner_where .= 'AND qsos_inner.station_id IN (' . implode(',', array_fill(0, count($location_ids), '?')) . ') ';
    foreach ($location_ids as $location_id) {
      $params[] = $location_id;
    }

    if ($band != 'All') {
      if ($band != 'SAT') {
        $inner_where .= 'AND qsos_inner.COL_PROP_MODE != "SAT" AND qsos_inner.COL_BAND = ? ';
        $params[] = $band;
      } else {
        $inner_where .= 'AND qsos_inner.COL_PROP_MODE = "SAT" ';
      }
    }

    if ($mode != 'All') {
      $inner_where .= 'AND (qsos_inner.COL_MODE = ? OR qsos_inner.COL_SUBMODE = ?) ';
      $params[] = $mode;
      $params[] = $mode;
    }

    $sql = 'SELECT qsos.COL_FREQ, qsos.COL_SOTA_REF, qsos.COL_OPERATOR, qsos.COL_IOTA, qsos.COL_VUCC_GRIDS, qsos.COL_STATE, qsos.COL_GRIDSQUARE, qsos.COL_PRIMARY_KEY, qsos.COL_CALL, qsos.COL_TIME_ON, qsos.COL_BAND, qsos.COL_SAT_NAME, qsos.COL_MODE, qsos.COL_SUBMODE, qsos.COL_RST_SENT, ';
    $sql .= 'qsos.COL_RST_RCVD, qsos.COL_STX, qsos.COL_SRX, qsos.COL_STX_STRING, qsos.COL_SRX_STRING, qsos.COL_COUNTRY, qsos.COL_QSL_SENT, qsos.COL_QSL_SENT_VIA, ';
    $sql .= 'qsos.COL_QSLSDATE, qsos.COL_QSL_RCVD, qsos.COL_QSL_RCVD_VIA, qsos.COL_QSLRDATE, qsos.COL_EQSL_QSL_SENT, qsos.COL_EQSL_QSLSDATE, qsos.COL_EQSL_QSLRDATE, ';
    $sql .= 'qsos.COL_EQSL_QSL_RCVD, qsos.COL_LOTW_QSL_SENT, qsos.COL_LOTW_QSLSDATE, qsos.COL_LOTW_QSL_RCVD, qsos.COL_LOTW_QSLRDATE, qsos.COL_CONTEST_ID, station_profile.station_gridsquare, dxcc_entities.name as name, dxcc_entities.end as end, lotw_users.callsign, lotw_users.lastupload ';
    $sql .= 'FROM ( ';
    $sql .= 'SELECT qsos_inner.COL_PRIMARY_KEY FROM ' . $table . ' qsos_inner ';
    $sql .= 'INNER JOIN station_profile sp_filter ON qsos_inner.station_id = sp_filter.station_id ';
    $sql .= $inner_where;
    $sql .= 'ORDER BY qsos_inner.COL_TIME_ON DESC LIMIT 500 ';
    $sql .= ') AS FilteredIDs ';
    $sql .= 'INNER JOIN ' . $table . ' qsos ON qsos.COL_PRIMARY_KEY = FilteredIDs.COL_PRIMARY_KEY ';
    $sql .= 'JOIN `station_profile` ON station_profile.station_id = qsos.station_id ';
    $sql .= 'LEFT OUTER JOIN `dxcc_entities` ON dxcc_entities.adif = qsos.COL_DXCC ';
    $sql .= 'LEFT JOIN lotw_users lotw ON lotw.callsign = qsos.COL_CALL ';
    $sql .= 'ORDER BY qsos.COL_TIME_ON DESC';

    return $this->db->query($sql, $params);
  }

  public function vucc_qso_details($gridsquare, $band)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (empty($logbooks_locations_array)) {
      return $this->db->query("SELECT * FROM " . $this->config->item('table_name') . " WHERE 1=0"); // Return empty result
    }

    // Use parameterized query to prevent SQL injection
    $this->db->select('*');
    $this->db->from($this->config->item('table_name'));
    $this->db->where_in('station_id', $logbooks_locations_array);
    
    // Use parameterized LIKE queries for gridsquare matching
    $gridsquare_like = $gridsquare . '%';
    $gridsquare_contains = '%' . $gridsquare . '%';
    
    $this->db->group_start();
    $this->db->like('col_gridsquare', $gridsquare_like, 'after');
    $this->db->or_like('col_vucc_grids', $gridsquare_contains);
    $this->db->group_end();

    if ($band != 'All') {
      if ($band == 'SAT') {
        $this->db->where('col_prop_mode', $band);
      } else {
        $this->db->where('col_prop_mode !=', 'SAT');
        $this->db->where('col_band', $band);
      }
    }

    return $this->db->get();
  }

  public function activator_details($call, $band, $leogeo)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (is_array($call)) {
      $call = array_values(array_filter(array_unique($call)));
    } else {
      $call = array($call);
    }

    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->join('dxcc_entities', 'dxcc_entities.adif = ' . $this->config->item('table_name') . '.COL_DXCC', 'left outer');
    $this->db->join('lotw_users lotw', 'lotw.callsign = ' . $this->config->item('table_name') . '.col_call', 'left');
    $this->db->where_in('COL_CALL', $call);
    if ($band != 'All') {
      if ($band == 'SAT') {
        $this->db->where('col_prop_mode', $band);
        switch ($leogeo) {
          case 'leo':
            $this->db->where('COL_SAT_NAME !=', 'QO-100');
            break;
          case 'geo':
            $this->db->where('COL_SAT_NAME', 'QO-100');
            break;
        }
      } else {
        $this->db->where('COL_PROP_MODE !=', 'SAT');
        $this->db->where('col_band', $band);
      }
    }

    $this->db->where_in('station_profile.station_id', $logbooks_locations_array);
    $this->db->order_by('COL_TIME_ON', 'DESC');

    return $this->db->get($this->config->item('table_name'));
  }

  public function get_callsigns($callsign)
  {
    $this->db->select('COL_CALL');
    $this->db->distinct();
    $this->db->like('COL_CALL', $callsign);

    return $this->db->get($this->config->item('table_name'));
  }

  public function get_dok($callsign)
  {
    $this->db->select('COL_DARC_DOK');
    $this->db->where('COL_CALL', $callsign);
    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);

    return $this->db->get($this->config->item('table_name'));
  }

  function add_qso($data, $skipexport = false)
  {

    if ($data['COL_DXCC'] == "Not Found") {
      $data['COL_DXCC'] = NULL;
    }

    if (!is_null($data['COL_RX_PWR'])) {
      $data['COL_RX_PWR'] = str_replace("W", "", $data['COL_RX_PWR']);
    }

    // Add QSO to database. A repeated client reference is the offline queue
    // replaying a save that already landed, so treat that unique-key clash
    // as success instead of a server error.
    $client_ref = isset($data['COL_CLIENT_REF']) ? $data['COL_CLIENT_REF'] : null;
    if ($client_ref !== null && $client_ref !== '') {
      $previous_debug = $this->db->db_debug;
      $this->db->db_debug = false;
      $inserted = $this->db->insert($this->config->item('table_name'), $data);
      $error = $this->db->error();
      $this->db->db_debug = $previous_debug;
      if (!$inserted) {
        $message = isset($error['message']) ? $error['message'] : '';
        if ((int) ($error['code'] ?? 0) === 1062 && stripos($message, 'idx_station_client_ref') !== false) {
          return 'duplicate';
        }
        log_message('error', 'QSO insert failed: ' . $message);
        show_error('Unable to save QSO.');
      }
    } else {
      $this->db->insert($this->config->item('table_name'), $data);
    }

    $last_id = $this->db->insert_id();
    
    // Clear dashboard cache for affected station (skipped during bulk import - cleared once at end)
    if (!$skipexport) {
      $this->clear_dashboard_cache($data['station_id']);
    }

    if ($data['COL_PROP_MODE'] == "SAT") {
      if ($this->session->userdata('user_amsat_status_upload')) {
      $this->upload_amsat_status($data);
      }
      if ($this->session->userdata('user_oscarwatch_status_upload')) {
      $this->upload_oscarwatch_status($data);
      }
    }

    $this->load->library('cloudlog_hooks');
    $this->cloudlog_hooks->do_action('qso.action.after_save', array(
      'qso_id' => $last_id,
      'qso' => $data,
    ), array(
      'source' => $skipexport ? 'import' : 'manual',
      'station_id' => isset($data['station_id']) ? $data['station_id'] : null,
    ));

    if (!$skipexport) {
      $this->maybe_queue_qso_webhook('qso.created', $last_id, isset($data['station_id']) ? $data['station_id'] : 0);
    }

    // No point in fetching realtime upload credentials if we're skipping export
    if (!$skipexport) {
      $upload_cfg = $this->get_realtime_upload_config($data['station_id']);
      if ($upload_cfg) {
        $has_clublog = isset($upload_cfg->ucp, $upload_cfg->ucn)
          && (($upload_cfg->ucp ?? '') != '')
          && (($upload_cfg->ucn ?? '') != '')
          && ($upload_cfg->clublogrealtime == 1);
        $has_hrdlog = isset($upload_cfg->hrdlog_code, $upload_cfg->hrdlog_username)
          && ($upload_cfg->hrdlogrealtime == 1);
        $has_qrz = isset($upload_cfg->qrzapikey) && ($upload_cfg->qrzrealtime == 1);
        $has_webadif = isset($upload_cfg->webadifapikey) && ($upload_cfg->webadifrealtime == 1);

        if ($has_clublog || $has_hrdlog || $has_qrz || $has_webadif) {
          $station_callsign = isset($data['COL_STATION_CALLSIGN']) ? $data['COL_STATION_CALLSIGN'] : '';
          $model = $this;
          register_shutdown_function(function () use (
            $model, $last_id, $upload_cfg, $station_callsign,
            $has_clublog, $has_hrdlog, $has_qrz, $has_webadif
          ) {
            if (function_exists('fastcgi_finish_request')) {
              @fastcgi_finish_request();
            }
            $model->run_realtime_uploads($last_id, $upload_cfg, $station_callsign, $has_clublog, $has_hrdlog, $has_qrz, $has_webadif);
          });
        }
      }
    }
  }

  function get_realtime_upload_config($station_id)
  {
    $sql = 'SELECT prof.hrdlog_username, prof.hrdlog_code, prof.hrdlogrealtime,
                   prof.qrzapikey, prof.qrzrealtime,
                   prof.webadifapikey, prof.webadifapiurl, prof.webadifrealtime,
                   prof.clublogrealtime,
                   auth.user_id, auth.user_clublog_name AS ucn, auth.user_clublog_password AS ucp
            FROM station_profile prof
            LEFT JOIN ' . $this->config->item('auth_table') . ' auth ON auth.user_id = prof.user_id
            WHERE prof.station_id = ?
            LIMIT 1';

    $query = $this->db->query($sql, array($station_id));
    $result = $query->row();
    return $result ? $result : false;
  }

  function run_realtime_uploads($last_id, $upload_cfg, $station_callsign, $has_clublog, $has_hrdlog, $has_qrz, $has_webadif)
  {
    $CI = &get_instance();
    $CI->load->library('AdifHelper');
    $qso = $this->get_qso($last_id, true)->result();
    if (empty($qso)) {
      return;
    }

    if ($has_clublog) {
      if (!filter_var($upload_cfg->ucn, FILTER_VALIDATE_EMAIL)) {
        log_message('error', 'Clublog realtime upload failed for QSO ID: ' . $last_id . ' - Username must be a valid email address. Clublog no longer accepts callsigns as usernames.');
      } else {
        $adif_clublog = $CI->adifhelper->getAdifLine($qso[0], true);
        $CI->load->model('user_model');
        $clublog_password = $CI->user_model->decrypt_third_party_password($upload_cfg->ucp);
        $clublog_result = $this->push_qso_to_clublog($upload_cfg->ucn, $clublog_password, $station_callsign, $adif_clublog);

        if ($clublog_result['status'] == 'OK') {
          $this->mark_clublog_qsos_sent($last_id);
          log_message('info', 'Clublog realtime upload successful for QSO ID: ' . $last_id);
        } else {
          log_message('error', 'Clublog realtime upload failed for QSO ID: ' . $last_id . ' - ' . $clublog_result['status']);

          if (isset($clublog_result['http_code']) && $clublog_result['http_code'] == 403) {
            $CI->load->model('clublog_model');
            $CI->clublog_model->reset_clublog_user_fields($upload_cfg->user_id, true, 'Clublog realtime upload failed with HTTP 403 for station ' . $station_callsign . ' (QSO ID ' . $last_id . ').', true);
            log_message('error', 'Clublog API access denied - credentials reset for user ID: ' . $upload_cfg->user_id);
          }
        }
      }
    }

    $adif_standard = null;
    if ($has_hrdlog || $has_qrz || $has_webadif) {
      $adif_standard = $CI->adifhelper->getAdifLine($qso[0]);
    }

    if ($has_hrdlog) {
      $result = $this->push_qso_to_hrdlog($upload_cfg->hrdlog_username, $upload_cfg->hrdlog_code, $adif_standard);
      if (($result['status'] == 'OK') || (($result['status'] == 'error') || ($result['status'] == 'duplicate') || ($result['status'] == 'auth_error'))) {
        $this->mark_hrdlog_qsos_sent($last_id);
      }
    }

    if ($has_qrz) {
      $result = $this->push_qso_to_qrz($upload_cfg->qrzapikey, $adif_standard);
      if (($result['status'] == 'OK') || (($result['status'] == 'error') && ($result['message'] == 'STATUS=FAIL&REASON=Unable to add QSO to database: duplicate&EXTENDED='))) {
        $this->mark_qrz_qsos_sent($last_id);
      }
    }

    if ($has_webadif) {
      if ($this->push_qso_to_webadif(
        $upload_cfg->webadifapiurl,
        $upload_cfg->webadifapikey,
        $adif_standard
      )) {
        $this->mark_webadif_qsos_sent([$last_id]);
      }
    }
  }

  /*
   * Function checks if a HRDLog Code and Username exists in the table with the given station id
   */
  function exists_hrdlog_credentials($station_id)
  {
    $sql = 'select hrdlog_username, hrdlog_code, hrdlogrealtime from station_profile
		  where station_id = ?';

    $query = $this->db->query($sql, $station_id);

    $result = $query->row();

    if ($result) {
      return $result;
    } else {
      return false;
    }
  }

  /*
   * Function checks if a Clublog Credebtials exists in the table with the given station id
  */
  function exists_clublog_credentials($station_id)
  {
    $sql = 'select auth.user_clublog_name ucn, auth.user_clublog_password ucp, auth.user_id, prof.clublogrealtime from ' . $this->config->item('auth_table') . ' auth inner join station_profile prof on (auth.user_id=prof.user_id) where prof.station_id = ? and prof.clublogrealtime=1';

    $query = $this->db->query($sql, $station_id);

    $result = $query->row();

    if ($result) {
      return $result;
    } else {
      return false;
    }
  }


  /*
   * Function checks if a QRZ API Key exists in the table with the given station id
  */
  function exists_qrz_api_key($station_id)
  {
    $sql = 'select qrzapikey, qrzrealtime from station_profile
            where station_id = ?';

    $query = $this->db->query($sql, $station_id);

    $result = $query->row();

    if ($result) {
      return $result;
    } else {
      return false;
    }
  }

  /*
	 * Function checks if a WebADIF API Key exists in the table with the given station id
	*/
  function exists_webadif_api_key($station_id)
  {
    $sql = 'select webadifapikey, webadifapiurl, webadifrealtime from station_profile
		  where station_id = ?';

    $query = $this->db->query($sql, $station_id);

    $result = $query->row();

    if ($result) {
      return $result;
    } else {
      return false;
    }
  }

  function push_qso_to_clublog($cl_username, $cl_password, $station_callsign, $adif)
  {

    // Validate that username is an email address
    if (!filter_var($cl_username, FILTER_VALIDATE_EMAIL)) {
      return [
        'status' => 'ERROR',
        'message' => 'Username must be a valid email address. Clublog no longer accepts callsigns as usernames.'
      ];
    }

    $this->load->helper('http_client');

    // initialise the curl request
    $returner = [];
    $request = curl_init('https://clublog.org/realtime.php');

    curl_setopt($request, CURLOPT_POST, true);
    curl_setopt(
      $request,
      CURLOPT_POSTFIELDS,
      array(
        'email' => $cl_username,
        'password' => $cl_password,
        'callsign' => $station_callsign,
        'adif' => $adif,
        'api' => "a11c3235cd74b88212ce726857056939d52372bd",
      )
    );

    // output the response
    curl_setopt($request, CURLOPT_RETURNTRANSFER, true);
    cloudlog_http_apply_curl_timeouts($request);
    $response = curl_exec($request);
    $curl_errno = curl_errno($request);
    $info = curl_getinfo($request);

    if ($response === false || cloudlog_http_curl_errno_is_transport_failure($curl_errno)) {
      $returner['status'] = 'error';
      $returner['message'] = 'Curl error: ' . $curl_errno;
      $returner['transport_failure'] = true;
      $returner['http_code'] = isset($info['http_code']) ? $info['http_code'] : 0;
      curl_close($request);
      return $returner;
    }

    // If Clublog Accepts mark the QSOs
    if (preg_match('/\bOK\b/', $response)) {
      $returner['status'] = 'OK';
    } else {
      $returner['status'] = $response;
    }
    
    // Include HTTP status code for error handling
    $returner['http_code'] = $info['http_code'];
    $returner['transport_failure'] = false;
    
    curl_close($request);
    return ($returner);
  }

  /*
   * Function uploads a QSO to HRDLog with the API given.
   * $adif contains a line with the QSO in the ADIF format. QSO ends with an <EOR>
   */
  function push_qso_to_hrdlog($hrdlog_username, $apikey, $adif, $replaceoption = false)
  {
    $this->load->helper('http_client');
    $url = 'https://robot.hrdlog.net/newentry.aspx';

    $post_data['Code'] = $apikey;
    if ($replaceoption) {
      $post_data['Cmd'] = 'UPDATE';
      $post_data['ADIFKey'] = $adif;
    }
    $post_data['ADIFData'] = $adif;

    $post_data['Callsign'] = $hrdlog_username;


    $post_encoded = http_build_query($post_data);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_encoded);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_HEADER, 0);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/x-www-form-urlencoded'));
    cloudlog_http_apply_curl_timeouts($ch);
    $content = curl_exec($ch);
    $curl_errno = curl_errno($ch);
    if ($content) {
      if (stristr($content, '<insert>1')) {
        $result['status'] = 'OK';
        $result['transport_failure'] = false;
        curl_close($ch);
        return $result;
      } elseif (stristr($content, '<insert>0')) {
        $result['status'] = 'duplicate';
        $result['message'] = $content;
        $result['transport_failure'] = false;
        curl_close($ch);
        return $result;
      } elseif (stristr($content, 'Unknown user</error>')) {
        $result['status'] = 'auth_error';
        $result['message'] = $content;
        $result['transport_failure'] = false;
        curl_close($ch);
        return $result;
      } elseif (stristr($content, 'Invalid token</error>')) {
        $result['status'] = 'auth_error';
        $result['message'] = $content;
        $result['transport_failure'] = false;
        curl_close($ch);
        return $result;
      } else {
        $result['status'] = 'error';
        $result['message'] = $content;
        $result['transport_failure'] = false;
        curl_close($ch);
        return $result;
      }
    }
    if (curl_errno($ch)) {
      $result['status'] = 'error';
      $result['message'] = 'Curl error: ' . $curl_errno;
      $result['transport_failure'] = cloudlog_http_curl_errno_is_transport_failure($curl_errno);
      curl_close($ch);
      return $result;
    }
    curl_close($ch);
  }

  /*
   * Function uploads a QSO to QRZ with the API given.
   * $adif contains a line with the QSO in the ADIF format. QSO ends with an <EOR>
   */
  function push_qso_to_qrz($apikey, $adif, $replaceoption = false)
  {
    $this->load->helper('http_client');
    $url = 'https://logbook.qrz.com/api';

    // Build compliant User-Agent using helper for reuse across future calls
    $this->load->helper('useragent');
    $ua = cloudlog_user_agent();

    $post_data['KEY'] = $apikey;
    $post_data['ACTION'] = 'INSERT';
    $post_data['ADIF'] = $adif;

    if ($replaceoption) {
      $post_data['OPTION'] = 'REPLACE';
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_HEADER, 0);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, $ua);
    cloudlog_http_apply_curl_timeouts($ch, CLOUDLOG_HTTP_CONNECT_TIMEOUT, 300);

    $content = curl_exec($ch);
    $curl_errno = curl_errno($ch);
    if ($content) {
      if (stristr($content, 'RESULT=OK') || stristr($content, 'RESULT=REPLACE')) {
        $result['status'] = 'OK';
        $result['transport_failure'] = false;
        curl_close($ch);
        return $result;
      } else {
        $result['status'] = 'error';
        $result['message'] = $content;
        $result['transport_failure'] = false;
        curl_close($ch);
        return $result;
      }
    }
    if (curl_errno($ch)) {
      $result['status'] = 'error';
      $result['message'] = 'Curl error: ' . $curl_errno;
      $result['transport_failure'] = cloudlog_http_curl_errno_is_transport_failure($curl_errno);
      curl_close($ch);
      return $result;
    }
    curl_close($ch);
  }

  /*
	 * Function uploads a QSO to WebADIF consumer with the API given.
	 * $adif contains a line with the QSO in the ADIF format.
	 */
  function push_qso_to_webadif($url, $apikey, $adif, &$transport_failure = null): bool
  {
    $this->load->helper('http_client');

    $headers = array(
      'Content-Type: text/plain',
      'X-API-Key: ' . $apikey
    );

    if (substr($url, -1) !== "/") {
      $url .= "/";
    }

    $ch = curl_init($url . "qso");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, (string)$adif);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_HEADER, 0);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    cloudlog_http_apply_curl_timeouts($ch);

    $content = curl_exec($ch);
    $curl_errno = curl_errno($ch);
    $errors = curl_error($ch);
    $response = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === 200) {
      if ($transport_failure !== null) {
        $transport_failure = false;
      }
      return true;
    }

    $failed_transport = cloudlog_http_curl_errno_is_transport_failure($curl_errno) || $content === false;
    if ($transport_failure !== null) {
      $transport_failure = $failed_transport;
    }
    if ($failed_transport) {
      log_message('error', 'webADIF upload transport failure: ' . ($errors !== '' ? $errors : 'HTTP ' . $response));
    }

    return false;
  }

  /*
   * Function marks QSOs as uploaded to Clublog
   * $primarykey is the unique id for that QSO in the logbook
   */
  function mark_clublog_qsos_sent($primarykey)
  {
    $data = array(
      'COL_CLUBLOG_QSO_UPLOAD_DATE' => date("Y-m-d H:i:s", strtotime("now")),
      'COL_CLUBLOG_QSO_UPLOAD_STATUS' => 'Y',
    );

    $this->db->where('COL_PRIMARY_KEY', $primarykey);

    $this->db->update($this->config->item('table_name'), $data);

    return true;
  }


  /*
   * Function marks QSOs as uploaded to HRDLog.
   * $primarykey is the unique id for that QSO in the logbook
   */
  function mark_hrdlog_qsos_sent($primarykey)
  {
    $data = array(
      'COL_HRDLOG_QSO_UPLOAD_DATE' => date("Y-m-d H:i:s", strtotime("now")),
      'COL_HRDLOG_QSO_UPLOAD_STATUS' => 'Y',
    );

    $this->db->where('COL_PRIMARY_KEY', $primarykey);

    $this->db->update($this->config->item('table_name'), $data);

    return true;
  }

  /*
   * Function marks QSOs as uploaded to QRZ.
   * $primarykey is the unique id for that QSO in the logbook
   */
  function mark_qrz_qsos_sent($primarykey)
  {
    $data = array(
      'COL_QRZCOM_QSO_UPLOAD_DATE' => date("Y-m-d H:i:s", strtotime("now")),
      'COL_QRZCOM_QSO_UPLOAD_STATUS' => 'Y',
    );

    $this->db->where('COL_PRIMARY_KEY', $primarykey);

    $this->db->update($this->config->item('table_name'), $data);

    return true;
  }

  /*
   * Function marks multiple QSOs as uploaded to QRZ in a single batch operation.
   * $primarykeys is an array of unique ids for the QSOs in the logbook
   * This provides much better performance than individual updates
   */
  function mark_qrz_qsos_sent_batch($primarykeys)
  {
    if (empty($primarykeys) || !is_array($primarykeys)) {
      return false;
    }

    $upload_date = date("Y-m-d H:i:s", strtotime("now"));
    
    // Use a single UPDATE query with IN clause for maximum performance
    $primarykeys_str = implode(',', array_map('intval', $primarykeys));
    
    $sql = "UPDATE " . $this->config->item('table_name') . " 
            SET COL_QRZCOM_QSO_UPLOAD_DATE = ?, 
                COL_QRZCOM_QSO_UPLOAD_STATUS = 'Y' 
            WHERE COL_PRIMARY_KEY IN (" . $primarykeys_str . ")";
            
    $this->db->query($sql, array($upload_date));

    return true;
  }

  /*
	* Function marks QSOs as uploaded to WebADIF.
	* $qsoIDs is an arroy of unique id for the QSOs in the logbook
	*/
  function mark_webadif_qsos_sent(array $qsoIDs)
  {
    $data = [];
    $now = date("Y-m-d H:i:s", strtotime("now"));
    foreach ($qsoIDs as $qsoID) {
      $data[] = [
        'upload_date' => $now,
        'qso_id' => $qsoID,
      ];
    }
    $this->db->insert_batch('webadif', $data);
    return true;
  }

  function upload_amsat_status($data)
  {
    $satellite = trim((string)($data['COL_SAT_NAME'] ?? ''));
    if ($satellite === '') {
      return;
    }

    // POST /api/v1/reports.php stores this value as the report name and the
    // status grid joins it to satellite_name.html_element_name.
    $api_name = $this->amsat_status_api_name($data);
    $used_raw_satellite_name = ($api_name === '');
    $sat_name = $used_raw_satellite_name ? $satellite : $api_name;

    $callsign = strtoupper(trim((string)($data['COL_STATION_CALLSIGN'] ?? '')));
    if ($callsign === '') {
      log_message('error', 'AMSAT status upload skipped: missing station callsign for ' . $satellite);
      return;
    }

    $observed_at = (string)($data['COL_TIME_ON'] ?? '');
    if ($observed_at === '') {
      return;
    }

    try {
      $observed_dt = new DateTime($observed_at, new DateTimeZone('UTC'));
      $reported_at = $observed_dt->format('Y-m-d\\TH:i:s\\Z');
    } catch (Exception $e) {
      log_message('error', 'AMSAT status upload skipped: invalid time for ' . $satellite . ' - ' . $e->getMessage());
      return;
    }

    $payload = array(
      'name' => $sat_name,
      'report' => 'Heard',
      'callsign' => $callsign,
      'reported_at' => $reported_at,
    );

    $gridsquare = $this->amsat_status_grid($data);
    if ($gridsquare !== '') {
      $payload['grid_square'] = $gridsquare;
    }

    $this->load->helper('useragent');
    $user_agent = cloudlog_user_agent() . ' (+https://github.com/magicbug/Cloudlog)';
    $body = json_encode($payload);
    $errors = array();

    $endpoints = $this->amsat_status_endpoints();
    foreach ($endpoints as $index => $url) {
      $started_at = microtime(true);
      $result = $this->amsat_status_post($url, $body, $user_agent);
      if ($result['ok']) {
        return;
      }
      $errors[] = $result['error'];
      if (empty($result['retry'])) {
        break;
      }
      if ($used_raw_satellite_name && ($result['error_code'] ?? '') === 'unknown_satellite') {
        log_message('info', 'AMSAT status upload stopped: unknown satellite for raw name ' . $sat_name);
        return;
      }
      if ($index >= count($endpoints) - 1) {
        break;
      }
      $elapsed = microtime(true) - $started_at;
      if ($elapsed >= 2.0 && empty($result['connect_failed'])) {
        break;
      }
    }

    log_message('error', 'AMSAT status upload failed for ' . $sat_name . ': ' . implode(' | ', $errors));
  }

  /**
   * Current host until the announced cutover, then https://status.amsat.org.
   * The other host is only a fallback while the catalog is moving.
   *
   * @return array<int, string>
   */
  private function amsat_status_endpoints()
  {
    $new_api = 'https://status.amsat.org/api/v1/reports.php';
    $current_api = 'https://www.amsat.org/status/api/v1/reports.php';

    try {
      $now = new DateTime('now', new DateTimeZone('UTC'));
      $cutover = new DateTime('2026-11-04 14:00:00', new DateTimeZone('UTC'));
    } catch (Exception $e) {
      return array($new_api);
    }

    if ($now >= $cutover) {
      return array($new_api, $current_api);
    }

    return array($current_api, $new_api);
  }

  /**
   * @return array{ok: bool, retry: bool, connect_failed: bool, error_code: string, error: string}
   */
  private function amsat_status_post($url, $body, $user_agent)
  {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 4);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
      'Accept: application/json',
      'Content-Type: application/json',
    ));

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
      $errno = curl_errno($ch);
      $error = curl_error($ch);
      curl_close($ch);
      $connect_failed = in_array($errno, array(CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY), true);
      return array(
        'ok' => false,
        'retry' => true,
        'connect_failed' => $connect_failed,
        'error_code' => '',
        'error' => $url . ' curl: ' . $error,
      );
    }

    $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code === 200 || $http_code === 201) {
      return array('ok' => true, 'retry' => false, 'connect_failed' => false, 'error_code' => '', 'error' => '');
    }

    $retry = ($http_code === 404 || $http_code === 408 || $http_code === 429 || $http_code >= 500 || ($http_code >= 300 && $http_code < 400));
    $error_code = '';
    $decoded = json_decode((string)$response, true);
    if (is_array($decoded) && isset($decoded['error']['code'])) {
      $error_code = (string)$decoded['error']['code'];
      if ($error_code === 'unknown_satellite') {
        // Empty catalog during the host move, or a name the other host still lists.
        $retry = true;
      }
    }

    $detail = 'HTTP ' . $http_code;
    if ($error_code !== '') {
      $detail .= ' ' . $error_code;
    }
    if (is_string($response) && $response !== '') {
      $detail .= ' ' . substr($response, 0, 300);
    }

    return array(
      'ok' => false,
      'retry' => $retry,
      'connect_failed' => false,
      'error_code' => $error_code,
      'error' => $url . ' ' . $detail,
    );
  }

  private function amsat_status_grid($data)
  {
    $gridsquare = strtoupper(trim((string)($data['COL_MY_GRIDSQUARE'] ?? '')));
    if ($gridsquare === '' && !empty($data['COL_MY_VUCC_GRIDS'])) {
      $parts = explode(',', (string)$data['COL_MY_VUCC_GRIDS']);
      $gridsquare = strtoupper(trim((string)($parts[0] ?? '')));
    }

    $gridsquare = preg_replace('/[^A-Z0-9]/', '', $gridsquare);
    if (!is_string($gridsquare) || preg_match('/^[A-R]{2}[0-9]{2}([A-X]{2})?$/', $gridsquare) !== 1) {
      return '';
    }

    return $gridsquare;
  }

  /**
   * AMSAT API name (satellite_name.html_element_name), not the LoTW name.
   */
  private function amsat_status_api_name($data)
  {
    $satellite = strtoupper(trim((string)($data['COL_SAT_NAME'] ?? '')));
    $mode = strtoupper(trim((string)($data['COL_MODE'] ?? '')));
    $sat_mode = strtoupper(str_replace(' ', '', (string)($data['COL_SAT_MODE'] ?? '')));
    $band = strtolower(trim((string)($data['COL_BAND'] ?? '')));
    $band_rx = strtolower(trim((string)($data['COL_BAND_RX'] ?? '')));

    if ($satellite === '') {
      return '';
    }

    $raw = trim((string)($data['COL_SAT_NAME'] ?? ''));
    if (preg_match('/_\[[^]]+\]$/', $raw) === 1) {
      return $raw;
    }

    if ($satellite === 'AO-7' || $satellite === 'AO-07') {
      if (($band === '2m' && $band_rx === '10m') || $sat_mode === 'V/A' || $sat_mode === 'VA') {
        return 'AO-7_[V/a]';
      }
      if (($band === '70cm' && $band_rx === '2m') || $sat_mode === 'U/V' || $sat_mode === 'UV') {
        return 'AO-7_[U/v]';
      }
      return '';
    }

    if ($satellite === 'ISS' || $satellite === 'ARISS') {
      if ($mode === 'SSTV' || $sat_mode === 'SSTV') {
        return 'ISS_[SSTV]';
      }
      if ($mode === 'DATV' || $sat_mode === 'DATV') {
        return 'ISS_[DATV]';
      }
      if ($mode === 'PKT' || $mode === 'APRS' || $sat_mode === 'PKT' || $sat_mode === 'APRS') {
        if ($band === '70cm' || $band_rx === '70cm' || $sat_mode === 'U') {
          return 'ISS_[UHF_Digi]';
        }
        return 'ISS_[VHF_Digi]';
      }
      if ($mode === 'FM' || $sat_mode === 'FM' || $sat_mode === 'V/U' || $sat_mode === 'U/V') {
        return 'ISS_[FM]';
      }
      return '';
    }

    if ($satellite === 'AO-123') {
      if ($mode === 'SSTV' || $mode === 'SSDV' || $sat_mode === 'SSDV' || $sat_mode === 'SSTV') {
        return 'AO-123_[SSDV]';
      }
      return 'AO-123_[FM]';
    }

    if ($satellite === 'IO-86') {
      if ($mode === 'SSTV' || $sat_mode === 'SSTV') {
        return 'IO-86_[SSTV]';
      }
      if ($mode === 'SSDV' || $sat_mode === 'SSDV') {
        return 'IO-86_[SSDV]';
      }
      if ($mode === 'PKT' || $sat_mode === 'PKT' || $sat_mode === 'APRS') {
        return 'IO-86_[VHF_Digi]';
      }
      return 'IO-86_[FM]';
    }

    if ($satellite === 'QO-100') {
      if ($mode === 'DATV' || $sat_mode === 'WB' || $sat_mode === 'DATV') {
        return 'QO-100_[WB]';
      }
      return 'QO-100_[NB]';
    }

    if ($satellite === 'SONATE-2') {
      if ($mode === 'SSTV' || $sat_mode === 'SSTV') {
        return 'SONATE-2_[SSTV]';
      }
      if ($mode === 'PKT' || $sat_mode === 'PKT' || $sat_mode === 'APRS') {
        return 'SONATE-2_[VHF_Digi]';
      }
      return '';
    }

    if ($satellite === 'QMR-KWT-2' || $satellite === 'RS95S') {
      if ($mode === 'SSTV' || $sat_mode === 'SSTV') {
        return 'RS95S_[SSTV]';
      }
      return 'RS95S_[FM]';
    }

    if ($satellite === 'LOBACHEVSKY' || $satellite === 'RS83S') {
      if ($mode === 'SSTV' || $sat_mode === 'SSTV') {
        return 'RS83S_[SSTV]';
      }
      if ($mode === 'SSDV' || $sat_mode === 'SSDV') {
        return 'RS83S_[SSDV]';
      }
      return 'RS83S_[FM]';
    }

    if ($satellite === 'PO-101') {
      if ($mode === 'PKT' || $mode === 'APRS' || $sat_mode === 'PKT' || $sat_mode === 'APRS') {
        return 'PO-101_[APRS]';
      }
      return 'PO-101_[FM]';
    }

    if ($satellite === 'MESAT-1' || $satellite === 'MESAT1') {
      return 'MESAT1';
    }

    if ($satellite === 'BOTAN') {
      if ($mode === 'PKT' || $sat_mode === 'PKT' || $sat_mode === 'APRS') {
        return 'BOTAN APRS';
      }
      return '';
    }

    if ($satellite === 'FO-118') {
      if ($band === '2m') {
        if ($mode === 'FM') {
          return 'FO-118[V/u FM]';
        }
        if ($mode === 'SSB') {
          return 'FO-118[V/u]';
        }
      }
      if ($band === '15m') {
        return 'FO-118[H/u]';
      }
      return '';
    }

    if ($satellite === 'AO-92') {
      if ($band === '70cm' && $band_rx === '2m') {
        return 'AO-92_U/v';
      }
      if ($band === '23cm' && $band_rx === '2m') {
        return 'AO-92_L/v';
      }
      return '';
    }

    if ($satellite === 'AO-95') {
      if ($band === '70cm' && $band_rx === '2m') {
        return 'AO-95_U/v';
      }
      if ($band === '23cm' && $band_rx === '2m') {
        return 'AO-95_L/v';
      }
      return '';
    }

    $single = array(
      'SO-50' => 'SO-50_[FM]',
      'SO-125' => 'SO-125_[FM]',
      'RS-44' => 'RS-44_[V/u]',
      'NO-44' => 'NO-44_[VHF_Digi]',
      'JO-97' => 'JO-97_[U/v]',
      'FO-29' => 'FO-29_[V/u]',
      'AO-91' => 'AO-91_[FM]',
      'AO-73' => 'AO-73_[U/v]',
      'CAS-3H' => 'CAS-3H_[FM]',
      'TO-108' => 'TO-108_[U/v]',
    );

    if (isset($single[$satellite])) {
      return $single[$satellite];
    }

    return '';
  }

  function upload_oscarwatch_status($data)
  {
    $this->load->model('user_options_model');
    $token_option = $this->user_options_model->get_options('oscarwatch', array('option_name' => 'api_token', 'option_key' => 'value'))->row();
    $token = trim((string)($token_option->option_value ?? ''));

    if ($token === '') {
      return;
    }

    $satellite = trim((string)($data['COL_SAT_NAME'] ?? ''));
    if ($satellite === '') {
      return;
    }

    $sat_mode = trim((string)($data['COL_SAT_MODE'] ?? ''));
    if ($sat_mode === '') {
      log_message('error', 'OscarWatch upload skipped: missing SAT mode for SAT QSO on ' . $satellite);
      return;
    }

    $mode = $this->remap_oscarwatch_mode(
      $satellite,
      $sat_mode,
      trim((string)($data['COL_BAND'] ?? '')),
      trim((string)($data['COL_BAND_RX'] ?? ''))
    );

    if ($mode === '') {
      log_message('error', 'OscarWatch upload skipped: could not map SAT mode "' . $sat_mode . '" for ' . $satellite);
      return;
    }

    $observed_at = (string)($data['COL_TIME_ON'] ?? '');
    if ($observed_at === '') {
      return;
    }

    try {
      $observed_dt = new DateTime($observed_at, new DateTimeZone('UTC'));
      $observed_at_utc = $observed_dt->format('Y-m-d\\TH:i:s\\Z');
    } catch (Exception $e) {
      log_message('error', 'OscarWatch upload skipped: invalid observed time for SAT QSO - ' . $e->getMessage());
      return;
    }

    $gridsquare = trim((string)($data['COL_MY_GRIDSQUARE'] ?? ''));
    if ($gridsquare === '' && !empty($data['COL_MY_VUCC_GRIDS'])) {
      $gridsquare_parts = explode(',', (string)$data['COL_MY_VUCC_GRIDS']);
      $gridsquare = strtoupper(trim((string)($gridsquare_parts[0] ?? '')));
    }

    $payload = array(
      'satellite' => $satellite,
      'mode' => $mode,
      'status' => 'on',
      'observed_at' => $observed_at_utc,
      'client' => 'Cloudlog/' . ($this->optionslib->get_option('version') ?? 'unknown'),
    );

    if ($gridsquare !== '') {
      $payload['gridsquare'] = $gridsquare;
    }

    $request = curl_init('https://oscarwatch.org/api/v1/satellite-status/reports');
    curl_setopt($request, CURLOPT_POST, true);
    curl_setopt($request, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($request, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($request, CURLOPT_TIMEOUT, 10);
    curl_setopt($request, CURLOPT_HTTPHEADER, array(
      'Authorization: Bearer ' . $token,
      'Accept: application/json',
      'Content-Type: application/json',
    ));

    $response = curl_exec($request);
    $http_code = curl_getinfo($request, CURLINFO_HTTP_CODE);

    if (curl_errno($request)) {
      log_message('error', 'OscarWatch upload failed (curl): ' . curl_error($request));
      curl_close($request);
      return;
    }

    curl_close($request);

    if ($http_code !== 200 && $http_code !== 201) {
      log_message('error', 'OscarWatch upload failed (HTTP ' . $http_code . '): ' . $response);
    }
  }

  private function remap_oscarwatch_mode($satellite, $sat_mode, $band, $band_rx)
  {
    $satellite_normalized = strtoupper(trim((string)$satellite));
    $sat_mode_normalized = strtoupper(trim((string)$sat_mode));
    $band_normalized = strtolower(trim((string)$band));
    $band_rx_normalized = strtolower(trim((string)$band_rx));

    // AO-07 is commonly logged as direction shorthand; map to catalog Mode A/B.
    if ($satellite_normalized === 'AO-07' || $satellite_normalized === 'AO-7') {
      if ($band_normalized === '70cm' && $band_rx_normalized === '2m') {
        return 'Mode B';
      }
      if ($band_normalized === '2m' && $band_rx_normalized === '10m') {
        return 'Mode A';
      }
    }

    if ($satellite_normalized === 'CSS' && $sat_mode_normalized === 'FM') {
      if ($band_normalized === '70cm' && $band_rx_normalized === '2m') {
        return 'Cross Band Repeater U/V';
      }
      if ($band_normalized === '2m' && $band_rx_normalized === '70cm') {
        return 'Cross Band Repeater V/U';
      }
    }

    $explicit_mode_map = array(
      'AO-73' => array('U/V' => 'Voice U/V'),
      'AO-91' => array('U/V' => 'Voice U/V'),
      'RADFXSAT (FOX-1B)' => array('U/V' => 'Voice U/V'),
      'SO-50' => array(
        'FM' => 'FM VOICE',
        'V/U' => 'FM VOICE',
        'U/V' => 'FM VOICE',
      ),
      'SO-124' => array(
        'FM' => 'FM Voice',
        'V/U' => 'FM Voice',
        'U/V' => 'FM Voice',
      ),
      'SO-125' => array(
        'FM' => 'FM Voice',
        'V/U' => 'FM Voice',
        'U/V' => 'FM Voice',
      ),
      'PO-101' => array(
        'FM' => 'FM',
        'V/U' => 'FM',
        'U/V' => 'FM',
      ),
      'FO-29' => array('V/U' => 'SSB Transponder'),
      'RS-44' => array('V/U' => 'SSB Transponder'),
      'JO-97' => array('U/V' => 'SSB Transponder'),
      'MO-122' => array('V/U' => 'SSB Transponder'),
      'TEN-KOH2' => array('V/U' => 'SSB Transponder'),
      'CSS' => array(
        'FM' => 'Cross Band Repeater V/U',
        'V/U' => 'Cross Band Repeater V/U',
        'U/V' => 'Cross Band Repeater U/V',
      ),
      'ISS' => array(
        'FM' => 'Cross band repeater',
        'V/U' => 'Cross band repeater',
        'U/V' => 'Cross band repeater',
        'V' => 'Packet',
        'PKT' => 'Packet',
        'APRS' => 'Packet',
      ),
      'ARISS' => array(
        'FM' => 'Cross band repeater',
        'V/U' => 'Cross band repeater',
        'U/V' => 'Cross band repeater',
        'V' => 'Packet',
        'PKT' => 'Packet',
        'APRS' => 'Packet',
      ),
    );

    if (isset($explicit_mode_map[$satellite_normalized][$sat_mode_normalized])) {
      return $explicit_mode_map[$satellite_normalized][$sat_mode_normalized];
    }

    // Common shorthand direction-only values.
    if ($sat_mode_normalized === 'U/V') {
      return 'Voice U/V';
    }
    if ($sat_mode_normalized === 'V/U') {
      return 'Voice V/U';
    }

    // Keep known OscarWatch catalog labels intact.
    return trim((string)$sat_mode);
  }

  /**
   * Fields LoTW uses to match a QSO. If any of these change on edit, the QSO
   * must be re-uploaded (sent status reset to N). Comment-only edits should not.
   */
  private function qso_requires_qsl_reupload($qso, $data)
  {
    $norm = static function ($value) {
      return strtoupper(trim((string)$value));
    };
    $norm_grid = static function ($value) use ($norm) {
      return $norm(preg_replace('/\s+/', '', (string)$value));
    };

    return $norm($qso->COL_CALL) !== $norm($data['COL_CALL'])
      || $norm($qso->COL_BAND) !== $norm($data['COL_BAND'])
      || $norm($qso->COL_MODE) !== $norm($data['COL_MODE'])
      || $norm($qso->COL_SUBMODE) !== $norm($data['COL_SUBMODE'])
      || (int)$this->parse_frequency($qso->COL_FREQ) !== (int)$data['COL_FREQ']
      || (int)$qso->COL_DXCC !== (int)$data['COL_DXCC']
      || $norm($qso->COL_SAT_NAME) !== $norm($data['COL_SAT_NAME'])
      || $norm($qso->COL_SAT_MODE) !== $norm($data['COL_SAT_MODE'])
      || $norm($qso->COL_PROP_MODE) !== $norm($data['COL_PROP_MODE'])
      || $norm($qso->COL_BAND_RX) !== $norm($data['COL_BAND_RX'])
      || (int)$this->parse_frequency($qso->COL_FREQ_RX) !== (int)$data['COL_FREQ_RX']
      || $norm($qso->COL_GRIDSQUARE) !== $norm($data['COL_GRIDSQUARE'])
      || $norm_grid($qso->COL_VUCC_GRIDS) !== $norm_grid($data['COL_VUCC_GRIDS'])
      || strtotime((string)$qso->COL_TIME_ON) !== strtotime((string)$data['COL_TIME_ON']);
  }

  private function sanitize_adif_gridsquare_field($gridsquare)
  {
    if ($gridsquare === null || trim((string) $gridsquare) === '') {
      return '';
    }
    $record = array('gridsquare' => (string) $gridsquare);
    $a_grids = explode(',', $record['gridsquare']);
    foreach ($a_grids as $singlegrid) {
      $singlegrid = strtoupper(trim($singlegrid));
      if (strlen($singlegrid) == 4) {
        $singlegrid .= 'LL';
      }
      if (strlen($singlegrid) == 6) {
        $singlegrid .= '55';
      }
      if (strlen($singlegrid) == 8) {
        $singlegrid .= 'LL';
      }
      if (strlen($singlegrid) % 2 != 0) {
        $record['gridsquare'] = '';
      } else {
        if (!preg_match('/^[A-R]{2}[0-9]{2}[A-X]{2}[0-9]{2}[A-X]{2}$/', $singlegrid)) {
          $record['gridsquare'] = '';
        }
      }
    }

    return strtoupper(trim($record['gridsquare']));
  }

  private function sanitize_adif_vucc_grids_field($vucc_grids)
  {
    if ($vucc_grids === null || trim((string) $vucc_grids) === '') {
      return '';
    }
    $record = array('vucc_grids' => (string) $vucc_grids);
    $a_grids = explode(',', $record['vucc_grids']);
    foreach ($a_grids as $singlegrid) {
      $singlegrid = strtoupper(trim($singlegrid));
      if (strlen($singlegrid) == 4) {
        $singlegrid .= 'LL';
      }
      if (strlen($singlegrid) == 6) {
        $singlegrid .= '55';
      }
      if (strlen($singlegrid) == 8) {
        $singlegrid .= 'LL';
      }
      if (strlen($singlegrid) % 2 != 0) {
        $record['vucc_grids'] = '';
      } else {
        if (!preg_match('/^[A-R]{2}[0-9]{2}[A-X]{2}[0-9]{2}[A-X]{2}$/', $singlegrid)) {
          $record['vucc_grids'] = '';
        }
      }
    }

    return strtoupper(preg_replace('/\s+/', '', $record['vucc_grids']));
  }

  /* Edit QSO */
  function edit()
  {
    if (!$this->check_qso_is_writable($this->input->post('id'))) {
      return;
    }

    $qso = $this->get_qso($this->input->post('id'))->row();

    $entity = $this->get_entity($this->input->post('dxcc_id'));
    $stationId = $this->input->post('station_profile');

    if (is_array($entity)) {
      $rawCountry = $entity['name'] ?? '';
    } elseif (is_object($entity)) {
      $rawCountry = $entity->name ?? '';
    } else {
      $rawCountry = (string)$entity;
    }
    $country = ucwords(strtolower($rawCountry), "- (/");

    // be sure that station belongs to user
    $CI = &get_instance();
    $CI->load->model('stations');
    if (!$CI->stations->check_station_is_accessible($stationId)) {
      return;
    }

    if (trim($this->input->post('callsign')) == '') {
      return;
    }

    $station_profile = $CI->stations->profile_clean($stationId);
    $stationCallsign = $station_profile->station_callsign;
    $iotaRef = $station_profile->station_iota;
    $sotaRef = $station_profile->station_sota;
    $wwffRef = $station_profile->station_wwff;
    $potaRef = $this->normalize_pota_refs($station_profile->station_pota);

    $mode = $this->get_main_mode_if_submode($this->input->post('mode'));
    if ($mode == null) {
      $mode = $this->input->post('mode');
      $submode = null;
    } else {
      $submode = $this->input->post('mode');
    }

    if ($this->input->post('transmit_power')) {
      $txpower = $this->input->post('transmit_power');
    } else {
      $txpower = null;
    }

    if ($this->input->post('stx')) {
      $stx_string = $this->input->post('stx');
    } else {
      $stx_string = null;
    }

    if ($this->input->post('srx')) {
      $srx_string = $this->input->post('srx');
    } else {
      $srx_string = null;
    }

    if ($this->input->post('usa_county') && $this->input->post('usa_state')) {
      $edit_state = trim($this->input->post('usa_state'));
      $edit_county = trim($this->input->post('usa_county'));
      if (stripos($edit_county, $edit_state . ',') === 0) {
        $edit_county = trim(substr($edit_county, strlen($edit_state) + 1));
      }
      $uscounty = $edit_state . "," . $edit_county;
    } else {
      $uscounty = $this->rda_code($this->input->post('rda'));
    }

    if ($this->input->post('qsl_sent')) {
      $qsl_sent = $this->input->post('qsl_sent');
    } else {
      $qsl_sent = 'N';
    }

    if ($this->input->post('qsl_rcvd')) {
      $qsl_rcvd = $this->input->post('qsl_rcvd');
    } else {
      $qsl_rcvd = 'N';
    }

    if ($this->input->post('eqsl_sent')) {
      $eqsl_sent = $this->input->post('eqsl_sent');
    } else {
      $eqsl_sent = 'N';
    }

    if ($this->input->post('eqsl_rcvd')) {
      $eqsl_rcvd = $this->input->post('eqsl_rcvd');
    } else {
      $eqsl_rcvd = 'N';
    }

    if ($this->input->post('lotw_sent')) {
      $lotw_sent = $this->input->post('lotw_sent');
    } else {
      $lotw_sent = 'N';
    }

    if ($this->input->post('lotw_rcvd')) {
      $lotw_rcvd = $this->input->post('lotw_rcvd');
    } else {
      $lotw_rcvd = 'N';
    }

    if ($qsl_sent == 'N') {
      $qslsdate = null;
    } elseif (!$qso->COL_QSLSDATE || $qso->COL_QSL_SENT != $qsl_sent) {
      $qslsdate = date('Y-m-d H:i:s');
    } else {
      $qslsdate = $qso->COL_QSLSDATE;
    }

    if ($qsl_rcvd == 'N') {
      $qslrdate = null;
    } elseif (!$qso->COL_QSLRDATE || $qso->COL_QSL_RCVD != $qsl_rcvd) {
      $qslrdate = date('Y-m-d H:i:s');
    } else {
      $qslrdate = $qso->COL_QSLRDATE;
    }

    if ($eqsl_sent == 'N') {
      $eqslsdate = null;
    } elseif (!$qso->COL_EQSL_QSLSDATE || $qso->COL_EQSL_QSL_SENT != $eqsl_sent) {
      $eqslsdate = date('Y-m-d H:i:s');
    } else {
      $eqslsdate = $qso->COL_EQSL_QSLSDATE;
    }

    if ($eqsl_rcvd == 'N') {
      $eqslrdate = null;
    } elseif (!$qso->COL_EQSL_QSLRDATE || $qso->COL_EQSL_QSL_RCVD != $eqsl_rcvd) {
      $eqslrdate = date('Y-m-d H:i:s');
    } else {
      $eqslrdate = $qso->COL_EQSL_QSLRDATE;
    }

    if ($lotw_sent == 'N') {
      $lotwsdate = null;
    } elseif (!$qso->COL_LOTW_QSLSDATE || $qso->COL_LOTW_QSL_SENT != $lotw_sent) {
      $lotwsdate = date('Y-m-d H:i:s');
    } else {
      $lotwsdate = $qso->COL_LOTW_QSLSDATE;
    }

    if ($lotw_rcvd == 'N') {
      $lotwrdate = null;
    } elseif (!$qso->COL_LOTW_QSLRDATE || $qso->COL_LOTW_QSL_RCVD != $lotw_rcvd) {
      $lotwrdate = date('Y-m-d H:i:s');
    } else {
      $lotwrdate = $qso->COL_LOTW_QSLRDATE;
    }

    $data = array(
      'COL_TIME_ON' => $this->input->post('time_on'),
      'COL_TIME_OFF' => $this->input->post('time_off'),
      'COL_CALL' => strtoupper(trim($this->input->post('callsign'))),
      'COL_BAND' => $this->input->post('band'),
      'COL_BAND_RX' => $this->input->post('band_rx'),
      'COL_FREQ' => $this->parse_frequency($this->input->post('freq')),
      'COL_MODE' => $mode,
      'COL_SUBMODE' => $submode,
      'COL_RST_RCVD' => $this->input->post('rst_rcvd'),
      'COL_RST_SENT' => $this->input->post('rst_sent'),
      'COL_GRIDSQUARE' => $this->sanitize_adif_gridsquare_field($this->input->post('locator')),
      'COL_VUCC_GRIDS' => $this->sanitize_adif_vucc_grids_field($this->input->post('vucc_grids')),
      'COL_DISTANCE' => $this->input->post('distance'),
      'COL_COMMENT' => $this->input->post('comment'),
      'COL_NAME' => $this->input->post('name'),
      'COL_COUNTRY' => $country,
      'COL_CONT' => $this->input->post('continent'),
      'COL_DXCC' => $this->input->post('dxcc_id'),
      'COL_CQZ' => $this->input->post('cqz'),
      'COL_SAT_NAME' => $this->input->post('sat_name'),
      'COL_SAT_MODE' => $this->input->post('sat_mode'),
      'COL_NOTES' => $this->input->post('notes'),
      'COL_QSLSDATE' => $qslsdate,
      'COL_QSLRDATE' => $qslrdate,
      'COL_QSL_SENT' => $qsl_sent,
      'COL_QSL_RCVD' => $qsl_rcvd,
      'COL_QSL_SENT_VIA' => $this->input->post('qsl_sent_method'),
      'COL_QSL_RCVD_VIA' => $this->input->post('qsl_rcvd_method'),
      'COL_EQSL_QSLSDATE' => $eqslsdate,
      'COL_EQSL_QSLRDATE' => $eqslrdate,
      'COL_EQSL_QSL_SENT' => $this->input->post('eqsl_sent'),
      'COL_EQSL_QSL_RCVD' => $this->input->post('eqsl_rcvd'),
      'COL_QSLMSG' => $this->input->post('qslmsg'),
      'COL_LOTW_QSLSDATE' => $lotwsdate,
      'COL_LOTW_QSLRDATE' => $lotwrdate,
      'COL_LOTW_QSL_SENT' => $this->input->post('lotw_sent'),
      'COL_LOTW_QSL_RCVD' => $this->input->post('lotw_rcvd'),
      'COL_IOTA' => $this->input->post('iota_ref'),
      'COL_SOTA_REF' => $this->input->post('sota_ref'),
      'COL_WWFF_REF' => $this->input->post('wwff_ref'),
      'COL_POTA_REF' => $this->normalize_pota_refs($this->input->post('pota_ref')),
      'COL_TX_PWR' => $txpower,
      'COL_SIG' => $this->input->post('sig'),
      'COL_SIG_INFO' => $this->input->post('sig_info'),
      'COL_DARC_DOK' => strtoupper($this->input->post('darc_dok')),
      'COL_QTH' => $this->input->post('qth'),
      'COL_PROP_MODE' => $this->input->post('prop_mode'),
      'COL_FREQ_RX' => $this->parse_frequency($this->input->post('freq_display_rx')),
      'COL_STX_STRING' => strtoupper(trim($this->input->post('stx_string'))),
      'COL_SRX_STRING' => strtoupper(trim($this->input->post('srx_string'))),
      'COL_STX' => $stx_string,
      'COL_SRX' => $srx_string,
      'COL_CONTEST_ID' => $this->input->post('contest_name'),
      'COL_QSL_VIA' => $this->input->post('qsl_via_callsign'),
      'station_id' => $stationId,
      'COL_STATION_CALLSIGN' => $stationCallsign,
      'COL_MY_IOTA' => $iotaRef,
      'COL_MY_SOTA_REF' => $sotaRef,
      'COL_MY_WWFF_REF' => $wwffRef,
      'COL_MY_POTA_REF' => $potaRef,
      'COL_OPERATOR' => $this->input->post('operator_callsign'),
      'COL_STATE' => $this->input->post('usa_state') ?: ($this->input->post('ca_province') ?: ''),
      'COL_CNTY' => $uscounty
    );

    $this->ensure_qso_distance($data, $station_profile->station_gridsquare ?? null);

    if ($this->exists_hrdlog_credentials($data['station_id'])) {
      $data['COL_HRDLOG_QSO_UPLOAD_STATUS'] = 'M';
    }

    if ($this->exists_qrz_api_key($data['station_id'])) {
      $data['COL_QRZCOM_QSO_UPLOAD_STATUS'] = 'M';
    }

    if ($this->exists_clublog_credentials($data['station_id'])) {
      $data['COL_CLUBLOG_QSO_UPLOAD_STATUS'] = 'M';
    }

    // Reset LoTW/eQSL sent status only when LoTW-identity fields changed
    // (call, band, mode, freq, DXCC, satellite, grid/VUCC, QSO time)
    if ($this->qso_requires_qsl_reupload($qso, $data)) {
      if ($qso->COL_LOTW_QSL_SENT == 'Y' && $lotw_sent == 'Y') {
        $data['COL_LOTW_QSL_SENT'] = 'N';
        $data['COL_LOTW_QSLSDATE'] = null;
      }

      if ($qso->COL_EQSL_QSL_SENT == 'Y' && $eqsl_sent == 'Y') {
        $data['COL_EQSL_QSL_SENT'] = 'N';
        $data['COL_EQSL_QSLSDATE'] = null;
      }
    }

    $this->db->where('COL_PRIMARY_KEY', $this->input->post('id'));
    $this->db->update($this->config->item('table_name'), $data);
    
    // Clear dashboard cache for affected station
    $this->clear_dashboard_cache($stationId);

    $this->load->library('cloudlog_hooks');
    $this->cloudlog_hooks->do_action('qso.action.after_edit', array(
      'qso_id' => (int)$this->input->post('id'),
      'qso' => $data,
    ), array(
      'station_id' => $stationId,
    ));

    $this->maybe_queue_qso_webhook('qso.updated', (int)$this->input->post('id'), $stationId);
  }

  /* QSL received */
  function qsl_rcvd()
  {
    $qso_id = $this->input->post('id');
    if (!$this->check_qso_is_writable($qso_id)) {
      return;
    }

    $data = array(
      'COL_QSLRDATE' => date('Y-m-d H:i:s'),
      'COL_QSL_RCVD' => "Y"
    );

    $this->db->where('COL_PRIMARY_KEY', $qso_id);
    $this->db->update($this->config->item('table_name'), $data);
  }

  /* Return last 10 QSOs */
  function last_ten()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    $this->db->select('COL_CALL, COL_BAND, COL_FREQ, COL_TIME_ON, COL_RST_RCVD, COL_RST_SENT, COL_MODE, COL_SUBMODE, COL_NAME, COL_COUNTRY, COL_PRIMARY_KEY, COL_SAT_NAME');
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(10);

    return $this->db->get($this->config->item('table_name'));
  }

  /* Show custom number of qsos */
  function last_custom($num)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('COL_CALL, COL_BAND, COL_FREQ, COL_TIME_ON, COL_RST_RCVD, COL_RST_SENT, COL_MODE, COL_SUBMODE, COL_NAME, COL_COUNTRY, COL_DXCC, COL_PRIMARY_KEY, COL_SAT_NAME, COL_SRX, COL_SRX_STRING, COL_STX, COL_STX_STRING, COL_VUCC_GRIDS, COL_GRIDSQUARE, COL_MY_GRIDSQUARE, COL_MY_VUCC_GRIDS, COL_OPERATOR, COL_IOTA, COL_WWFF_REF, COL_POTA_REF, COL_STATE, COL_CNTY, COL_DISTANCE, COL_SOTA_REF, COL_CONTEST_ID, dxcc_entities.end AS end, dxcc_entities.lat AS dxcc_lat, dxcc_entities.`long` AS dxcc_long', false);
      $this->db->join('dxcc_entities', $this->config->item('table_name') . '.col_dxcc = dxcc_entities.adif', 'left outer');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->order_by("COL_TIME_ON", "desc");
      $this->db->limit($num);

      return $this->db->get($this->config->item('table_name'));
    } else {
      return false;
    }
  }

  /**
   * Station locations for dashboard / previous-contacts lists.
   * Active logbook relationships, plus the active station and any extra
   * station currently selected for logging (so SOTA/portable QSOs still appear
   * even if that location was not linked to the logbook yet).
   */
  private function locations_for_recent_qsos($extra_station_id = null)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $CI->load->model('stations');

    $locations = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    if (!is_array($locations)) {
      $locations = array();
    }

    $candidates = array();
    $active = $CI->stations->find_active();
    if (!empty($active) && $active !== '0') {
      $candidates[] = $active;
    }
    if (!empty($extra_station_id) && $extra_station_id !== '0') {
      $candidates[] = $extra_station_id;
    }

    foreach ($candidates as $station_id) {
      $station_id = (int) $station_id;
      if ($station_id <= 0) {
        continue;
      }
      $already_included = false;
      foreach ($locations as $existing) {
        if ((int) $existing === $station_id) {
          $already_included = true;
          break;
        }
      }
      if (!$already_included && $CI->stations->check_station_is_accessible($station_id)) {
        $locations[] = $station_id;
      }
    }

    return $locations;
  }

  function last_custom_paginated($limit = 6, $offset = 0, $extra_station_id = null)
  {
    $logbooks_locations_array = $this->locations_for_recent_qsos($extra_station_id);

    if (!empty($logbooks_locations_array)) {
      $this->db->select('COL_CALL, COL_BAND, COL_FREQ, COL_TIME_ON, COL_RST_RCVD, COL_RST_SENT, COL_MODE, COL_SUBMODE, COL_NAME, COL_COUNTRY, COL_DXCC, COL_PRIMARY_KEY, COL_SAT_NAME, COL_SRX, COL_SRX_STRING, COL_STX, COL_STX_STRING, COL_VUCC_GRIDS, COL_GRIDSQUARE, COL_MY_GRIDSQUARE, COL_MY_VUCC_GRIDS, COL_OPERATOR, COL_IOTA, COL_WWFF_REF, COL_POTA_REF, COL_STATE, COL_CNTY, COL_DISTANCE, COL_SOTA_REF, COL_CONTEST_ID, dxcc_entities.end AS end, dxcc_entities.lat AS dxcc_lat, dxcc_entities.`long` AS dxcc_long', false);
      $this->db->join('dxcc_entities', $this->config->item('table_name') . '.col_dxcc = dxcc_entities.adif', 'left outer');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->order_by("COL_TIME_ON", "desc");
      $this->db->limit($limit, $offset);

      return $this->db->get($this->config->item('table_name'));
    } else {
      return false;
    }
  }

  function last_custom_count($extra_station_id = null)
  {
    $logbooks_locations_array = $this->locations_for_recent_qsos($extra_station_id);

    if (!empty($logbooks_locations_array)) {
      $this->db->select('COUNT(*) as count');
      $this->db->where_in('station_id', $logbooks_locations_array);

      return $this->db->get($this->config->item('table_name'))->row()->count;
    } else {
      return 0;
    }
  }

  /*
  *
  * Function: call_lookup_result
  *
  * Usage: Callsign lookup data for the QSO panel and API/callsign_lookup
  *
  */
  function call_lookup_result($callsign)
  {
    $this->db->select('COL_CALL, COL_NAME, COL_QSL_VIA, COL_GRIDSQUARE, COL_QTH, COL_IOTA, COL_TIME_ON, COL_STATE, COL_CNTY');
    $this->db->where('COL_CALL', $callsign);
    $where = "COL_NAME != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $name = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
    }

    return $data;
  }

  /**
   * Get recent callsign details for a user in a single query and derive the
   * latest non-empty value per field in PHP.
   */
  function get_recent_callsign_details($callsign, $user_id, $limit = 100)
  {
    $details = array(
      'name' => '',
      'gridsquare' => '',
      'qth' => '',
      'iota' => '',
      'qsl_via' => '',
      'state' => '',
      'us_county' => null,
    );

    $this->db->select('COL_NAME, COL_GRIDSQUARE, COL_QTH, COL_IOTA, COL_QSL_VIA, COL_STATE, COL_CNTY, COL_TIME_ON');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('station_profile.user_id', $user_id);
    $this->db->order_by('COL_TIME_ON', 'desc');
    $this->db->limit($limit);
    $query = $this->db->get($this->config->item('table_name'));

    if ($query->num_rows() === 0) {
      return $details;
    }

    foreach ($query->result() as $row) {
      if ($details['name'] === '' && !empty($row->COL_NAME)) {
        $details['name'] = $row->COL_NAME;
      }
      if ($details['gridsquare'] === '' && !empty($row->COL_GRIDSQUARE)) {
        $details['gridsquare'] = strtoupper($row->COL_GRIDSQUARE);
      }
      if ($details['qth'] === '' && !empty($row->COL_QTH)) {
        $details['qth'] = $row->COL_QTH;
      }
      if ($details['iota'] === '' && !empty($row->COL_IOTA)) {
        $details['iota'] = $row->COL_IOTA;
      }
      if ($details['qsl_via'] === '' && !empty($row->COL_QSL_VIA)) {
        $details['qsl_via'] = $row->COL_QSL_VIA;
      }
      if ($details['state'] === '' && !empty($row->COL_STATE)) {
        $details['state'] = $row->COL_STATE;
      }
      if ($details['us_county'] === null && !empty($row->COL_CNTY)) {
        $county_parts = explode(',', $row->COL_CNTY, 2);
        $details['us_county'] = isset($county_parts[1]) ? trim($county_parts[1]) : trim($county_parts[0]);
      }

      if (
        $details['name'] !== '' &&
        $details['gridsquare'] !== '' &&
        $details['qth'] !== '' &&
        $details['iota'] !== '' &&
        $details['qsl_via'] !== '' &&
        $details['state'] !== '' &&
        $details['us_county'] !== null
      ) {
        break;
      }
    }

    return $details;
  }

  /* Callsign QRA */
  function call_qra($callsign)
  {
    $this->db->select('COL_CALL, COL_GRIDSQUARE, COL_TIME_ON');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $where = "COL_GRIDSQUARE != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $callsign = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $callsign = strtoupper($data->COL_GRIDSQUARE);
    }

    return $callsign;
  }

  function call_name($callsign)
  {
    $this->db->select('COL_CALL, COL_NAME, COL_TIME_ON');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $where = "COL_NAME != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $name = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $name = $data->COL_NAME;
    }

    return $name;
  }

  function times_worked($callsign)
  {
    $logbooks_locations_array = $this->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    $this->db->select('count(1) as TWKED');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->group_start();
    $this->db->where($this->config->item('table_name') . '.COL_CALL', $callsign);
    $this->db->or_like($this->config->item('table_name') . '.COL_CALL', '/' . $callsign, 'before');
    $this->db->or_like($this->config->item('table_name') . '.COL_CALL', $callsign . '/', 'after');
    $this->db->or_like($this->config->item('table_name') . '.COL_CALL', '/' . $callsign . '/');

    $this->db->group_end();
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $this->db->where_in('station_profile.station_id', $logbooks_locations_array);
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $name = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $times_worked = $data->TWKED;
    }

    return $times_worked;
  }

  function call_qslvia($callsign)
  {
    $this->db->select('COL_CALL, COL_QSL_VIA, COL_TIME_ON');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $where = "COL_QSL_VIA != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $qsl_via = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $qsl_via = $data->COL_QSL_VIA;
    }

    return $qsl_via;
  }

  function call_state($callsign)
  {
    $this->db->select('COL_CALL, COL_STATE');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $where = "COL_STATE != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $qsl_state = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $qsl_state = $data->COL_STATE;
    }

    return $qsl_state;
  }

  function call_us_county($callsign)
  {
    $this->db->select('COL_CALL, COL_CNTY');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $where = "COL_CNTY != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $qsl_county = $data->COL_CNTY;
      $qsl_county = substr($qsl_county, (strpos($qsl_county, ',') + 1));
      return $qsl_county;
    } else {
      return NULL;
    }
  }

  function call_qth($callsign)
  {
    $this->db->select('COL_CALL, COL_QTH, COL_TIME_ON');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $where = "COL_QTH != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $name = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $name = $data->COL_QTH;
    }

    return $name;
  }

  function call_iota($callsign)
  {
    $this->db->select('COL_CALL, COL_IOTA, COL_TIME_ON');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where('COL_CALL', $callsign);
    $where = "COL_IOTA != \"\"";

    $this->db->where($where);

    $this->db->order_by("COL_TIME_ON", "desc");
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));
    $name = "";
    if ($query->num_rows() > 0) {
      $data = $query->row();
      $name = $data->COL_IOTA;
    }

    return $name;
  }
  /* Return QSO Info */
  function qso_info($id)
  {
    if ($this->logbook_model->check_qso_is_accessible($id)) {
      $this->db->where('COL_PRIMARY_KEY', $id);

      return $this->db->get($this->config->item('table_name'));
    } else {
      return;
    }
  }


  private function scopeQsosToUser($user_id)
  {
    $this->db->where("station_id IN (SELECT station_id FROM station_profile WHERE user_id = " . $this->db->escape($user_id) . ")", null, false);
  }

  // Set Paper to received
  function paperqsl_update($qso_id, $method)
  {
    if (!$this->check_qso_is_writable($qso_id)) {
      return false;
    }

    $data = array(
      'COL_QSLRDATE' => date('Y-m-d H:i:s'),
      'COL_QSL_RCVD' => 'Y',
      'COL_QSL_RCVD_VIA' => $method
    );

    $this->db->where('COL_PRIMARY_KEY', $qso_id);
    $this->db->update($this->config->item('table_name'), $data);

    return $this->db->affected_rows() > 0;
  }


  // Set Paper to sent
  function paperqsl_update_sent($qso_id, $method)
  {
    if ($method != '') {
      $data = array(
        'COL_QSLSDATE' => date('Y-m-d H:i:s'),
        'COL_QSL_SENT' => 'Y',
        'COL_QSL_SENT_VIA' => $method
      );
    } else {
      $data = array(
        'COL_QSLSDATE' => date('Y-m-d H:i:s'),
        'COL_QSL_SENT' => 'Y'
      );
    }

    if (!$this->check_qso_is_writable($qso_id)) {
      return false;
    }

    $this->db->where('COL_PRIMARY_KEY', $qso_id);
    $this->db->update($this->config->item('table_name'), $data);

    return $this->db->affected_rows() > 0;
  }


  // Set Paper to requested
  function paperqsl_requested($qso_id, $method)
  {
    if ($this->check_qso_is_writable($qso_id)) {

      $data = array(
        'COL_QSLSDATE' => date('Y-m-d H:i:s'),
        'COL_QSL_SENT' => 'R',
        'COL_QSL_SENT_VIA' => $method
      );

      $this->db->where('COL_PRIMARY_KEY', $qso_id);

      $this->db->update($this->config->item('table_name'), $data);
    } else {
      return;
    }
  }


  function paperqsl_ignore($qso_id, $method)
  {
    if ($this->check_qso_is_writable($qso_id)) {

      $data = array(
        'COL_QSLSDATE' => date('Y-m-d H:i:s'),
        'COL_QSL_SENT' => 'I'
      );

      $this->db->where('COL_PRIMARY_KEY', $qso_id);

      $this->db->update($this->config->item('table_name'), $data);
    } else {
      return;
    }
  }

  function get_qsos_for_printing($station_id2 = null)
  {

    $CI = &get_instance();
    $CI->load->model('stations');
    $station_id = (int) $CI->stations->find_active();
    $user_id = (int) $this->session->userdata('user_id');

    $sql = 'SELECT
				STATION_CALLSIGN,
				COL_PRIMARY_KEY,
				COL_CALL,
				COL_QSL_VIA,
				COL_TIME_ON,
				COL_MODE,
				COL_SUBMODE,
				COL_FREQ,
				UPPER(COL_BAND) as COL_BAND,
				COL_RST_SENT,
				COL_SAT_NAME,
				COL_SAT_MODE,
				COL_QSL_RCVD,
				COL_COMMENT,
				(select adif from dxcc_prefixes where  (CASE WHEN COL_QSL_VIA != \'\' THEN COL_QSL_VIA ELSE COL_CALL END) like concat(dxcc_prefixes.`call`,\'%\') order by end limit 1) as ADIF,
				(select entity from dxcc_prefixes where  (CASE WHEN COL_QSL_VIA != \'\' THEN COL_QSL_VIA ELSE COL_CALL END) like concat(dxcc_prefixes.`call`,\'%\') order by end limit 1) as ENTITY,
       			(CASE WHEN COL_QSL_VIA != \'\' THEN COL_QSL_VIA ELSE COL_CALL END) AS COL_ROUTING
			FROM ' . $this->config->item('table_name') . ' thcv
				join station_profile on thcv.station_id = station_profile.station_id
			WHERE
				COL_QSL_SENT in (\'R\', \'Q\')';

    if ($station_id2 === null || $station_id2 === '') {
      $sql .= ' and thcv.station_id = ' . $station_id;
    } else if (strcasecmp((string) $station_id2, 'All') !== 0) {
      $filter_station_id = (int) $station_id2;
      if ($filter_station_id < 1) {
        return $this->db->query($sql . ' and 1 = 0');
      }
      $sql .= ' and thcv.station_id = ' . $filter_station_id;
    }

    // always filter user. this ensures that even if the station_id is from another user no inaccesible QSOs will be returned
    $sql .= ' and station_profile.user_id = ' . $user_id;

    $sql .= ' ORDER BY ADIF, COL_ROUTING';

    $query = $this->db->query($sql);
    return $query;
  }

  function get_qsos($num, $offset, $StationLocationsArray = null)
  {
    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if (empty($logbooks_locations_array)) {
      return array();
    }

    // Convert array to quoted string list for SQL
    $location_list = "'" . implode("','", $logbooks_locations_array) . "'";
    
    // Use optimized subquery approach for better performance
    $sql = "SELECT qsos.*, station_profile.*, dxcc_entities.*, lotw.callsign, lotw.lastupload
            FROM (
                SELECT COL_PRIMARY_KEY, COL_TIME_ON
                FROM " . $this->config->item('table_name') . " qsos_inner
                WHERE qsos_inner.station_id IN (" . $location_list . ")
                ORDER BY qsos_inner.COL_TIME_ON DESC, qsos_inner.COL_PRIMARY_KEY DESC
                LIMIT " . intval($num) . " OFFSET " . intval($offset) . "
            ) AS FilteredIDs
            INNER JOIN " . $this->config->item('table_name') . " qsos ON qsos.COL_PRIMARY_KEY = FilteredIDs.COL_PRIMARY_KEY
            INNER JOIN station_profile ON qsos.station_id = station_profile.station_id
            LEFT JOIN dxcc_entities ON qsos.col_dxcc = dxcc_entities.adif
            LEFT JOIN lotw_users lotw ON lotw.callsign = qsos.COL_CALL
            ORDER BY qsos.COL_TIME_ON DESC, qsos.COL_PRIMARY_KEY DESC";
    
    return $this->db->query($sql);
  }

  function get_qso($id, $trusted = false)
  {
    if ($trusted || ($this->logbook_model->check_qso_is_accessible($id))) {
      $this->db->select($this->config->item('table_name') . '.*, station_profile.*, dxcc_entities.*, coalesce(dxcc_entities_2.name, "- NONE -") as station_country, dxcc_entities_2.end as station_end, eQSL_images.image_file as eqsl_image_file, lotw.callsign as lotwuser, lotw.lastupload');
      $this->db->select("TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name", false);
      $this->db->from($this->config->item('table_name'));
      $this->db->join('dxcc_entities', $this->config->item('table_name') . '.col_dxcc = dxcc_entities.adif', 'left');
      $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id', 'left');
      $this->db->join($this->config->item('auth_table') . ' users', 'station_profile.user_id = users.user_id', 'left');
      $this->db->join('dxcc_entities as dxcc_entities_2', 'station_profile.station_dxcc = dxcc_entities_2.adif', 'left outer');
      $this->db->join('eQSL_images', $this->config->item('table_name') . '.COL_PRIMARY_KEY = eQSL_images.qso_id', 'left outer');
      $this->db->join('lotw_users lotw', $this->config->item('table_name') . '.COL_CALL = lotw.callsign', 'left');
      $this->db->where('COL_PRIMARY_KEY', $id);

      return $this->db->get();
    } else {
      return;
    }
  }

  /*
     * Function returns the QSOs from the logbook, which have not been either marked as uploaded to hrdlog, or has been modified with an edit
     * Batch processing with LIMIT and OFFSET to prevent memory exhaustion
     */
  function get_hrdlog_qsos($station_id, $limit = 1000, $offset = 0)
  {
    $sql = "select thcv.*, station_profile.*, dxcc_entities.name as station_country, TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name from " . $this->config->item('table_name') . ' thcv ' .
      ' left join station_profile on thcv.station_id = station_profile.station_id' .
      ' left join ' . $this->config->item('auth_table') . ' users on station_profile.user_id = users.user_id' .
      ' left outer join dxcc_entities on thcv.col_my_dxcc = dxcc_entities.adif' .
      ' where thcv.station_id = ' . intval($station_id) .
      ' and (COL_HRDLOG_QSO_UPLOAD_STATUS is NULL
            or COL_HRDLOG_QSO_UPLOAD_STATUS = ""
            or COL_HRDLOG_QSO_UPLOAD_STATUS = "M"
            or COL_HRDLOG_QSO_UPLOAD_STATUS = "N")' .
      ' ORDER BY thcv.COL_PRIMARY_KEY ASC' .
      ' LIMIT ' . intval($limit) . ' OFFSET ' . intval($offset);

    $query = $this->db->query($sql);
    return $query;
  }

  /*
     * Function returns the QSOs from the logbook, which have not been either marked as uploaded to qrz, or has been modified with an edit
     * Batch processing with LIMIT and OFFSET to prevent memory exhaustion
     */
  function get_qrz_qsos($station_id, $trusted = false, $limit = 1000, $offset = 0)
  {
    $CI = &get_instance();
    $CI->load->model('stations');
    if ((!$trusted) && (!$CI->stations->check_station_is_accessible($station_id))) {
      return;
    }
    // Must include station_profile.* — AdifHelper expects station_callsign, station_city, etc.
    $sql = "select thcv.*, station_profile.*, dxcc_entities.name as station_country, TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name from " . $this->config->item('table_name') . ' thcv ' .
      ' left join station_profile on thcv.station_id = station_profile.station_id' .
      ' left join ' . $this->config->item('auth_table') . ' users on station_profile.user_id = users.user_id' .
      ' left outer join dxcc_entities on thcv.col_my_dxcc = dxcc_entities.adif' .
      ' where thcv.station_id = ' . intval($station_id) .
      ' and (COL_QRZCOM_QSO_UPLOAD_STATUS is NULL
		  or COL_QRZCOM_QSO_UPLOAD_STATUS = ""
		  or COL_QRZCOM_QSO_UPLOAD_STATUS = "M"
		  or COL_QRZCOM_QSO_UPLOAD_STATUS = "N")' .
      ' ORDER BY thcv.COL_PRIMARY_KEY ASC' .
      ' LIMIT ' . intval($limit) . ' OFFSET ' . intval($offset);

    $query = $this->db->query($sql);
    return $query;
  }

  /*
     * Function returns the QSOs from the logbook, which have not been either marked as uploaded to webADIF
     */
  function get_webadif_qsos($station_id, $from = null, $to = null, $trusted = false)
  {
    $CI = &get_instance();
    $CI->load->model('stations');
    if ((!$trusted) && (!$CI->stations->check_station_is_accessible($station_id))) {
      return;
    }
    $sql = "
        SELECT qsos.*, station_profile.*, dxcc_entities.name as station_country,
        TRIM(COALESCE(NULLIF(CONCAT_WS(' ', users.user_firstname, users.user_lastname), ''), users.user_name, '')) as export_my_name
			FROM %s qsos
			INNER JOIN station_profile ON qsos.station_id = station_profile.station_id
        LEFT JOIN " . $this->config->item('auth_table') . " users ON station_profile.user_id = users.user_id
			LEFT JOIN dxcc_entities on qsos.col_my_dxcc = dxcc_entities.adif
			LEFT OUTER JOIN webadif ON qsos.COL_PRIMARY_KEY = webadif.qso_id
			WHERE qsos.station_id = %d
	AND qsos.COL_SAT_NAME = 'QO-100'
			  AND webadif.upload_date IS NULL
		";
    $sql = sprintf(
      $sql,
      $this->config->item('table_name'),
      $station_id
    );
    if ($from) {
      $from = DateTime::createFromFormat('d/m/Y', $from);
      $from = $from->format('Y-m-d');

      $sql .= "  AND qsos.COL_TIME_ON >= %s";
      $sql = sprintf(
        $sql,
        $this->db->escape($from)
      );
    }
    if ($to) {
      $to = DateTime::createFromFormat('d/m/Y', $to);
      $to = $to->format('Y-m-d');

      $sql .= "  AND qsos.COL_TIME_ON <= %s";
      $sql = sprintf(
        $sql,
        $this->db->escape($to)
      );
    }

    return $this->db->query($sql);
  }

  /*
     * Function returns all the station_id's with QRZ API Key's
     */
  function get_station_id_with_qrz_api()
  {
    $sql = 'select station_id, qrzapikey from station_profile
		  where coalesce(qrzapikey, "") <> ""';

    $query = $this->db->query($sql);

    $result = $query->result();

    if ($result) {
      return $result;
    } else {
      return null;
    }
  }

  /*
     * Function returns all the station_id's with HRDLOG Code
     */
  function get_station_id_with_hrdlog_code()
  {
    $sql = 'SELECT station_id, hrdlog_username, hrdlog_code
                FROM station_profile
                WHERE coalesce(hrdlog_username, "") <> ""
                AND coalesce(hrdlog_code, "") <> ""';

    $query = $this->db->query($sql);

    $result = $query->result();

    if ($result) {
      return $result;
    } else {
      return null;
    }
  }

  /*
     * Function returns all the station_id's with QRZ API Key's
     */
  function get_qrz_apikeys()
  {
    $sql = 'select distinct qrzapikey, user_id from station_profile
            where coalesce(qrzapikey, "") <> "" order by qrzapikey';

    $query = $this->db->query($sql);

    $result = $query->result();

    if ($result) {
      return $result;
    } else {
      return null;
    }
  }

  /*
     * Function returns all the station_id's with QRZ API Key's
     */
  function get_station_id_with_webadif_api()
  {
    $sql = "
			SELECT station_id, webadifapikey, webadifapiurl
			FROM station_profile
            WHERE COALESCE(webadifapikey, '') <> ''
              AND COALESCE(webadifapiurl, '') <> ''
		";

    $query = $this->db->query($sql);
    $result = $query->result();
    if ($result) {
      return $result;
    } else {
      return null;
    }
  }

  function get_last_qsos($num, $StationLocationsArray = null)
  {
    // Ensure $num is always an integer to prevent SQL injection
    $num = intval($num);
    
    if ($StationLocationsArray == null) {
      $logbooks_locations_array = $this->locations_for_recent_qsos();
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if ($logbooks_locations_array) {
      $location_list = "'" . implode("','", $logbooks_locations_array) . "'";

      $sql = "SELECT hrd.*, station_profile.*, dxcc_entities.*
            FROM (
                SELECT COL_PRIMARY_KEY
                FROM " . $this->config->item('table_name') . "
                WHERE station_id IN(" . $location_list . ")
                ORDER BY col_time_on desc, col_primary_key desc
                LIMIT " . $num . "
            ) AS FilteredIDs
            INNER JOIN " . $this->config->item('table_name') . " hrd ON hrd.COL_PRIMARY_KEY = FilteredIDs.COL_PRIMARY_KEY
            LEFT JOIN station_profile ON station_profile.station_id = hrd.station_id
            LEFT JOIN dxcc_entities ON hrd.col_dxcc = dxcc_entities.adif
            ORDER BY hrd.col_time_on desc, hrd.col_primary_key desc";

      $query = $this->db->query($sql);

      return $query;
    } else {
      return null;
    }
  }

  function check_if_callsign_cnfmd_in_logbook($callsign, $StationLocationsArray = null, $band = null)
  {
    $user_default_confirmation = $this->session->userdata('user_default_confirmation');

    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    $extrawhere = '';
    if (isset($user_default_confirmation) && strpos($user_default_confirmation, 'Q') !== false) {
      $extrawhere = "COL_QSL_RCVD='Y'";
    }
    if (isset($user_default_confirmation) && strpos($user_default_confirmation, 'L') !== false) {
      if ($extrawhere != '') {
        $extrawhere .= " OR";
      }
      $extrawhere .= " COL_LOTW_QSL_RCVD='Y'";
    }
    if (isset($user_default_confirmation) && strpos($user_default_confirmation, 'E') !== false) {
      if ($extrawhere != '') {
        $extrawhere .= " OR";
      }
      $extrawhere .= " COL_EQSL_QSL_RCVD='Y'";
    }

    if (isset($user_default_confirmation) && strpos($user_default_confirmation, 'Z') !== false) {
      if ($extrawhere != '') {
        $extrawhere .= " OR";
      }
      $extrawhere .= " COL_QRZCOM_QSO_DOWNLOAD_STATUS='Y'";
    }


    $this->db->select('COL_CALL');
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_CALL', $callsign);

    if ($band != null && $band != 'SAT') {
      $this->db->where('COL_BAND', $band);
    } else if ($band == 'SAT') {
      // Where col_sat_name is not empty
      $this->db->where('COL_SAT_NAME !=', '');
    }
    if ($extrawhere != '') {
      $this->db->where('(' . $extrawhere . ')');
    } else {
      $this->db->where("1=0");
    }
    $this->db->limit('2');
    $query = $this->db->get($this->config->item('table_name'));

    return $query->num_rows();
  }

  function check_if_callsign_worked_in_logbook($callsign, $StationLocationsArray = null, $band = null)
  {

    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    $this->db->select('COL_CALL');
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_CALL', $callsign);

    if ($band != null && $band != 'SAT') {
      $this->db->where('COL_BAND', $band);
    } else if ($band == 'SAT') {
      // Where col_sat_name is not empty
      $this->db->where('COL_SAT_NAME !=', '');
    }
    $this->db->limit('2');
    $query = $this->db->get($this->config->item('table_name'));

    return $query->num_rows();
  }

  /**
   * Check if a DXCC entity (by ADIF number) has been worked on a specific band.
   *
   * @param  int        $dxcc                  ADIF DXCC number
   * @param  array      $StationLocationsArray  Array of station_id values to scope to
   * @param  string|null $band                  Band name, or null to check all bands
   * @return bool
   */
  function check_if_dxcc_worked_in_logbook($dxcc, $StationLocationsArray, $band = null)
  {
    if (!$dxcc || empty($StationLocationsArray)) {
      return false;
    }

    $this->db->select('COL_DXCC');
    $this->db->where_in('station_id', $StationLocationsArray);
    $this->db->where('COL_DXCC', $dxcc);
    if ($band !== null) {
      $this->db->where('COL_BAND', $band);
    }
    $this->db->limit(1);
    $query = $this->db->get($this->config->item('table_name'));

    return $query->num_rows() > 0;
  }

  function check_if_grid_worked_in_logbook($grid, $StationLocationsArray = null, $band = null)
  {

    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    // Only take the first 4 characters of the grid
    $grid = substr($grid, 0, 4);

    $this->db->select('COL_GRIDSQUARE');
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->group_start();
    $this->db->like('COL_GRIDSQUARE', $grid, 'after');
    $this->db->or_like('COL_VUCC_GRIDS', $grid);
    $this->db->group_end();

    if ($band != null && $band != 'SAT') {
      $this->db->where('COL_BAND', $band);
    } else if ($band == 'SAT') {
      // Where col_sat_name is not empty
      $this->db->where('COL_SAT_NAME !=', '');
    }
    $this->db->limit('2');

    $query = $this->db->get($this->config->item('table_name'));

    return $query->num_rows();
  }

  function check_if_grid_4char_worked_in_logbook($grid, $StationLocationsArray = null, $band = null)
  {
    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    $this->db->select('COL_GRIDSQUARE');
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->group_start();
    $this->db->like('COL_GRIDSQUARE', substr($grid, 0, 4), 'after');
    $this->db->or_like('COL_VUCC_GRIDS', substr($grid, 0, 4));
    $this->db->group_end();

    if ($band != null && $band != 'SAT') {
      $this->db->where('COL_BAND', $band);
    } else if ($band == 'SAT') {
      // Where col_sat_name is not empty
      $this->db->where('COL_SAT_NAME !=', '');
    }
    $this->db->limit('2');

    $query = $this->db->get($this->config->item('table_name'));

    return $query->num_rows();
  }


  /* Get all QSOs with a valid grid for use in the KML export */
  function kml_get_all_qsos($band, $mode, $dxcc, $cqz, $propagation, $fromdate, $todate)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('COL_CALL, COL_BAND, COL_TIME_ON, COL_RST_RCVD, COL_RST_SENT, COL_MODE, COL_SUBMODE, COL_NAME, COL_COUNTRY, COL_PRIMARY_KEY, COL_SAT_NAME, COL_GRIDSQUARE');
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where("coalesce(COL_GRIDSQUARE, '') <> ''");

    if ($band != 'All') {
      if ($band == 'SAT') {
        $this->db->where('COL_PROP_MODE', 'SAT');
      } else {
        $this->db->where('COL_PROP_MODE !=', 'SAT');
        $this->db->where('COL_BAND', $band);
      }
    }

    if ($mode != 'All') {
      $this->db->where('COL_MODE', $mode);
    }

    if ($dxcc != 'All') {
      $this->db->where('COL_DXCC', $dxcc);
    }

    if ($cqz != 'All') {
      $this->db->where('COL_CQZ', $cqz);
    }

    if ($propagation != 'All') {
      $this->db->where('COL_PROP_MODE', $propagation);
    }

    $table = $this->config->item('table_name');
    if (($fromdate != "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fromdate))
      || ($todate != "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $todate))) {
      return null;
    }
    // If date is set, we add it to the where-statement (sargable range)
    if ($fromdate != "") {
      $this->db->where($table . ".COL_TIME_ON >=", $fromdate . " 00:00:00");
    }
    if ($todate != "") {
      $this->db->where($table . ".COL_TIME_ON <=", $todate . " 23:59:59");
    }

    $query = $this->db->get($this->config->item('table_name'));
    return $query;
  }

  function totals_year()
  {

    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('DATE_FORMAT(COL_TIME_ON, \'%Y\') as \'year\',COUNT(COL_PRIMARY_KEY) as \'total\'', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->group_by('DATE_FORMAT(COL_TIME_ON, \'%Y\')');
    $this->db->order_by('year', 'DESC');

    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  /* Return total number of qsos */
  function total_qsos($StationLocationsArray = null, $api_key = null)
  {
    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      if ($api_key != null) {
        $CI->load->model('api_model');
        if (strpos($this->api_model->access($api_key), 'r') !== false) {
          $this->api_model->update_last_used($api_key);
          $user_id = $this->api_model->key_userid($api_key);
          $active_station_logbook = $CI->logbooks_model->find_active_station_logbook_from_userid($user_id);
          $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($active_station_logbook);
        } else {
          $logbooks_locations_array = [];
        }
      } else {
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
      }
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if ($logbooks_locations_array) {
      $this->db->select('COUNT( * ) as count', FALSE);
      $this->db->where_in('station_id', $logbooks_locations_array);
      $query = $this->db->get($this->config->item('table_name'));

      if ($query->num_rows() > 0) {
        foreach ($query->result() as $row) {
          return $row->count;
        }
      }
    } else {
      return null;
    }
  }

  /* Return number of QSOs had today */
  function todays_qsos($StationLocationsArray = null, $api_key = null)
  {
    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      if ($api_key != null) {
        $CI->load->model('api_model');
        if (strpos($this->api_model->access($api_key), 'r') !== false) {
          $this->api_model->update_last_used($api_key);
          $user_id = $this->api_model->key_userid($api_key);
          $active_station_logbook = $CI->logbooks_model->find_active_station_logbook_from_userid($user_id);
          $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($active_station_logbook);
        } else {
          $logbooks_locations_array = [];
        }
      } else {
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
      }
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if ($logbooks_locations_array) {
      $morning = date('Y-m-d 00:00:00');
      $night = date('Y-m-d 23:59:59');

      $this->db->select('COUNT( * ) as count', FALSE);
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_TIME_ON >=', $morning);
      $this->db->where('COL_TIME_ON <=', $night);
      $query = $this->db->get($this->config->item('table_name'));

      if ($query->num_rows() > 0) {
        foreach ($query->result() as $row) {
          return $row->count;
        }
      }
    } else {
      return null;
    }
  }

  /* Return QSOs over a period of days */
  function map_week_qsos($start, $end)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    $this->db->where("COL_TIME_ON BETWEEN '" . $start . "' AND '" . $end . "'");
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->order_by("COL_TIME_ON", "ASC");
    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  /* used to return custom qsos requires start, end date plus a band */
  function map_custom_qsos($start, $end, $band, $mode, $propagation)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $table = $this->config->item('table_name');
    $this->db->join('dxcc_entities', $table . '.col_dxcc = dxcc_entities.adif', 'left');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $end)) {
      return null;
    }
    $this->db->where($table . '.COL_TIME_ON >=', $start . ' 00:00:00');
    $this->db->where($table . '.COL_TIME_ON <=', $end . ' 23:59:59');
    $this->db->where_in("station_id", $logbooks_locations_array);

    if ($band != "All" && $band != "SAT") {
      $this->db->where("COL_BAND", $band);
    }

    if ($band == "SAT") {
      $this->db->where("COL_PROP_MODE", "SAT");
    }

    if ($mode != 'All') {
      $this->db->group_start();
      $this->db->where("COL_MODE", $mode);
      $this->db->or_where("COL_SUBMODE", $mode);
      $this->db->group_end();
    }

    if ($propagation != 'All') {
      $this->db->where("COL_PROP_MODE", $propagation);
    }

    $this->db->order_by("COL_TIME_ON", "ASC");
    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  /* Returns QSOs for the date sent eg 2011-09-30 */
  function map_day($date)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    $start = $date . " 00:00:00";
    $end = $date . " 23:59:59";

    $this->db->where("COL_TIME_ON BETWEEN '" . $start . "' AND '" . $end . "'");
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->order_by("COL_TIME_ON", "ASC");
    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  // Return QSOs made during the current month
  function month_qsos($StationLocationsArray = null, $api_key = null)
  {
    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      if ($api_key != null) {
        $CI->load->model('api_model');
        if (strpos($this->api_model->access($api_key), 'r') !== false) {
          $this->api_model->update_last_used($api_key);
          $user_id = $this->api_model->key_userid($api_key);
          $active_station_logbook = $CI->logbooks_model->find_active_station_logbook_from_userid($user_id);
          $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($active_station_logbook);
        } else {
          $logbooks_locations_array = [];
        }
      } else {
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
      }
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if ($logbooks_locations_array) {

      $morning = date('Y-m-01 00:00:00');

      $date = new DateTime('now');
      $date->modify('last day of this month');

      $night = $date->format('Y-m-d') . " 23:59:59";

      $this->db->select('COUNT( * ) as count', FALSE);
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_TIME_ON >=', $morning);
      $this->db->where('COL_TIME_ON <=', $night);
      $query = $this->db->get($this->config->item('table_name'));

      if ($query->num_rows() > 0) {
        foreach ($query->result() as $row) {
          return $row->count;
        }
      }
    } else {
      return null;
    }
  }

  /* Return QSOs made during the current Year */
  function year_qsos($StationLocationsArray = null, $api_key = null)
  {

    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      if ($api_key != null) {
        $CI->load->model('api_model');
        if (strpos($this->api_model->access($api_key), 'r') !== false) {
          $this->api_model->update_last_used($api_key);
          $user_id = $this->api_model->key_userid($api_key);
          $active_station_logbook = $CI->logbooks_model->find_active_station_logbook_from_userid($user_id);
          $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($active_station_logbook);
        } else {
          $logbooks_locations_array = [];
        }
      } else {
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
      }
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if ($logbooks_locations_array) {

      $morning = date('Y-01-01 00:00:00');
      $night = date('Y-12-31 23:59:59');

      $this->db->select('COUNT( * ) as count', FALSE);
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_TIME_ON >=', $morning);
      $this->db->where('COL_TIME_ON <=', $night);
      $query = $this->db->get($this->config->item('table_name'));

      if ($query->num_rows() > 0) {
        foreach ($query->result() as $row) {
          return $row->count;
        }
      }
    } else {
      return null;
    }
  }

  /* Return total amount of SSB QSOs logged */
  function total_ssb()
  {

    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }
    $mode[] = 'SSB';
    $mode[] = 'LSB';
    $mode[] = 'USB';

    $this->db->select('COUNT( * ) as count', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where_in('COL_MODE', $mode);

    $query = $this->db->get($this->config->item('table_name'));

    if ($query->num_rows() > 0) {
      foreach ($query->result() as $row) {
        return $row->count;
      }
    }
  }

  /* Return total number of satellite QSOs */
  function total_sat()
  {

    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('COL_SAT_NAME, COUNT( * ) as count', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_SAT_NAME is not null');
    $this->db->where('COL_SAT_NAME !=', '');
    $this->db->order_by('count DESC');
    $this->db->group_by('COL_SAT_NAME');
    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  /* Return total number of QSOs per continent */
  function total_continents($searchCriteria)
  {

    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('COL_CONT, COUNT( * ) as count', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_CONT is not null');
    $this->db->where('COL_CONT !=', '');

    if ($searchCriteria['mode'] !== '') {
      $this->db->group_start();
      $this->db->where('COL_MODE', $searchCriteria['mode']);
      $this->db->or_where('COL_SUBMODE', $searchCriteria['mode']);
      $this->db->group_end();
    }

    if ($searchCriteria['band'] !== '') {
      if ($searchCriteria['band'] != "SAT") {
        $this->db->where('COL_BAND', $searchCriteria['band']);
        $this->db->where('COL_PROP_MODE != "SAT"');
      } else {
        $this->db->where('COL_PROP_MODE', 'SAT');
      }
    }

    $this->db->order_by('count DESC');
    $this->db->group_by('COL_CONT');
    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  /*
   * QSO and confirmed counts per continent for the WAC award.
   * $filters: band ('All', 'SAT', or a band), mode ('All' or a mode/submode),
   * and qsl, lotw, eqsl (truthy when that confirmation counts).
   * Returns an array keyed by continent code, each with qsos and confirmed.
   */
  function wac_continent_summary($filters)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return array();
    }

    $confirmed = array();
    if (!empty($filters['qsl'])) {
      $confirmed[] = "COL_QSL_RCVD = 'Y'";
    }
    if (!empty($filters['lotw'])) {
      $confirmed[] = "COL_LOTW_QSL_RCVD = 'Y'";
    }
    if (!empty($filters['eqsl'])) {
      $confirmed[] = "COL_EQSL_QSL_RCVD = 'Y'";
    }
    $confirmed_sql = $confirmed ? 'SUM(CASE WHEN ' . implode(' OR ', $confirmed) . ' THEN 1 ELSE 0 END)' : '0';

    $this->db->select('UPPER(COL_CONT) AS cont, COUNT(*) AS qsos, ' . $confirmed_sql . ' AS confirmed', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_CONT is not null');
    $this->db->where('COL_CONT !=', '');

    if (isset($filters['mode']) && $filters['mode'] !== 'All' && $filters['mode'] !== '') {
      $this->db->group_start();
      $this->db->where('COL_MODE', $filters['mode']);
      $this->db->or_where('COL_SUBMODE', $filters['mode']);
      $this->db->group_end();
    }

    if (isset($filters['band']) && $filters['band'] !== 'All' && $filters['band'] !== '') {
      if ($filters['band'] != 'SAT') {
        $this->db->where('COL_BAND', $filters['band']);
        $this->db->where('(COL_PROP_MODE IS NULL OR COL_PROP_MODE != "SAT")', NULL, FALSE);
      } else {
        $this->db->where('COL_PROP_MODE', 'SAT');
      }
    }

    $this->db->group_by('UPPER(COL_CONT)');
    $query = $this->db->get($this->config->item('table_name'));

    $summary = array();
    foreach ($query->result() as $row) {
      $summary[$row->cont] = array(
        'qsos' => (int) $row->qsos,
        'confirmed' => (int) $row->confirmed,
      );
    }

    return $summary;
  }

  /* Return total number of CW QSOs */
  function total_cw()
  {

    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('COUNT( * ) as count', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_MODE', 'CW');
    $query = $this->db->get($this->config->item('table_name'));

    if ($query->num_rows() > 0) {
      foreach ($query->result() as $row) {
        return $row->count;
      }
    }
  }

  /* Return total number of FM QSOs */
  function total_fm()
  {

    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('COUNT( * ) as count', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_MODE', 'FM');
    $query = $this->db->get($this->config->item('table_name'));

    if ($query->num_rows() > 0) {
      foreach ($query->result() as $row) {
        return $row->count;
      }
    }
  }

  /* Return total number of Digital QSOs */
  function total_digi()
  {

    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('COUNT( * ) as count', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->where('COL_MODE !=', 'SSB');
    $this->db->where('COL_MODE !=', 'LSB');
    $this->db->where('COL_MODE !=', 'USB');
    $this->db->where('COL_MODE !=', 'CW');
    $this->db->where('COL_MODE !=', 'FM');
    $this->db->where('COL_MODE !=', 'AM');

    $query = $this->db->get($this->config->item('table_name'));

    if ($query->num_rows() > 0) {
      foreach ($query->result() as $row) {
        return $row->count;
      }
    }
  }

  /* Return the list of modes in the logbook */
  function get_modes()
  {
    // Use index on COL_MODE for better performance
    $this->db->distinct();
    $this->db->select('COL_MODE');
    $this->db->from($this->config->item('table_name'));
    $this->db->where('COL_MODE IS NOT NULL');
    $this->db->where('COL_MODE !=', '');
    $this->db->order_by('COL_MODE', 'ASC');
    return $this->db->get();
  }

  /*
   * Personal Propagation Advisor helpers
   */
  public function get_propagation_hourly(array $filters, array $stationIds)
  {
    if (empty($stationIds) || empty($filters['dxcc'])) {
      return array();
    }

    $this->db->select('HOUR(COL_TIME_ON) AS hour_bucket, COUNT(*) AS total', false);
    $this->db->where_in('station_id', $stationIds);
    $this->db->where('COL_DXCC', $filters['dxcc']);
    $this->apply_propagation_filters($filters);
    $this->db->group_by('hour_bucket');
    $this->db->order_by('hour_bucket', 'asc');

    return $this->db->get($this->config->item('table_name'))->result();
  }

  public function get_propagation_hourly_by_band(array $filters, array $stationIds)
  {
    if (empty($stationIds) || empty($filters['dxcc'])) {
      return array();
    }

    $this->db->select('COL_BAND AS band, HOUR(COL_TIME_ON) AS hour_bucket, COUNT(*) AS total', false);
    $this->db->where_in('station_id', $stationIds);
    $this->db->where('COL_DXCC', $filters['dxcc']);
    $this->apply_propagation_filters($filters);
    $this->db->group_by('band, hour_bucket');
    $this->db->order_by('band', 'asc');
    $this->db->order_by('hour_bucket', 'asc');

    return $this->db->get($this->config->item('table_name'))->result();
  }

  public function get_propagation_band_breakdown(array $filters, array $stationIds)
  {
    if (empty($stationIds) || empty($filters['dxcc'])) {
      return array();
    }

    $this->db->select('COL_BAND AS band, COUNT(*) AS total', false);
    $this->db->where_in('station_id', $stationIds);
    $this->db->where('COL_DXCC', $filters['dxcc']);
    $this->apply_propagation_filters($filters);
    $this->db->group_by('band');
    $this->db->order_by('total', 'desc');

    return $this->db->get($this->config->item('table_name'))->result();
  }

  public function get_propagation_mode_breakdown(array $filters, array $stationIds)
  {
    if (empty($stationIds) || empty($filters['dxcc'])) {
      return array();
    }

    $this->db->select("COALESCE(NULLIF(COL_SUBMODE, ''), NULLIF(COL_MODE, ''), 'Unspecified') AS mode, COUNT(*) AS total", false);
    $this->db->where_in('station_id', $stationIds);
    $this->db->where('COL_DXCC', $filters['dxcc']);
    $this->apply_propagation_filters($filters);
    $this->db->group_by('mode');
    $this->db->order_by('total', 'desc');

    return $this->db->get($this->config->item('table_name'))->result();
  }

  public function get_propagation_activity_trend(array $filters, array $stationIds, $days = 90)
  {
    if (empty($stationIds) || empty($filters['dxcc'])) {
      return array();
    }

    $this->db->select('DATE(COL_TIME_ON) AS day, COUNT(*) AS total', false);
    $this->db->where_in('station_id', $stationIds);
    $this->db->where('COL_DXCC', $filters['dxcc']);
    $this->apply_propagation_filters($filters);
    $this->db->where('COL_TIME_ON >=', date('Y-m-d 00:00:00', strtotime('-' . ((int)$days - 1) . ' days')));
    $this->db->group_by('day');
    $this->db->order_by('day', 'asc');

    return $this->db->get($this->config->item('table_name'))->result();
  }

  public function get_propagation_last_worked(array $filters, array $stationIds)
  {
    if (empty($stationIds) || empty($filters['dxcc'])) {
      return null;
    }

    $this->db->select('MAX(COL_TIME_ON) AS last_worked');
    $this->db->where_in('station_id', $stationIds);
    $this->db->where('COL_DXCC', $filters['dxcc']);
    $this->apply_propagation_filters($filters);

    $query = $this->db->get($this->config->item('table_name'));
    $row = $query->row();

    return $row ? $row->last_worked : null;
  }

  private function apply_propagation_filters(array $filters, $includeBand = true)
  {
    // Exclude propagation modes that don't follow typical patterns
    $excluded_prop_modes = array('SAT', 'INTERNET', 'EME', 'RPT');
    $this->db->group_start();
    $this->db->where_not_in('COL_PROP_MODE', $excluded_prop_modes);
    $this->db->or_where('COL_PROP_MODE IS NULL', null, false);
    $this->db->group_end();

    if ($includeBand && !empty($filters['band'])) {
      $this->db->where('COL_BAND', $filters['band']);
    }

    if (!empty($filters['mode'])) {
      $this->db->group_start();
      $this->db->where('COL_MODE', $filters['mode']);
      $this->db->or_where('COL_SUBMODE', $filters['mode']);
      $this->db->group_end();
    }
  }

  /* Return total number of QSOs per band */
  function total_bands()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!$logbooks_locations_array) {
      return null;
    }

    $this->db->select('COL_BAND AS band, count( * ) AS count', FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $this->db->group_by('band');
    $this->db->order_by('count', 'DESC');

    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  function get_QSLStats($StationLocationsArray = null)
  {

    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if (!empty($logbooks_locations_array)) {
      // Pre-calculate today's date for better performance
      $today_date = date('Y-m-d');

      $this->db->select("
	  COUNT(IF(COL_QSL_SENT='Y',COL_QSL_SENT,null)) as QSL_Sent,
	  COUNT(IF(COL_QSL_RCVD='Y',COL_QSL_RCVD,null)) as QSL_Received,
	  COUNT(IF(COL_QSL_SENT IN('Q', 'R') ,COL_QSL_SENT,null)) as QSL_Requested,
	  COUNT(IF(COL_EQSL_QSL_SENT='Y',COL_EQSL_QSL_SENT,null)) as eQSL_Sent,
	  COUNT(IF(COL_EQSL_QSL_RCVD='Y',COL_EQSL_QSL_RCVD,null)) as eQSL_Received,
	  COUNT(IF(COL_LOTW_QSL_SENT='Y',COL_LOTW_QSL_SENT,null)) as LoTW_Sent,
	  COUNT(IF(COL_LOTW_QSL_RCVD='Y',COL_LOTW_QSL_RCVD,null)) as LoTW_Received,
	  COUNT(IF(COL_QRZCOM_QSO_UPLOAD_STATUS='Y',COL_QRZCOM_QSO_UPLOAD_STATUS,null)) as QRZ_Sent,
	  COUNT(IF(COL_QRZCOM_QSO_DOWNLOAD_STATUS='Y',COL_QRZCOM_QSO_DOWNLOAD_STATUS,null)) as QRZ_Received,
	  COUNT(IF(COL_QSL_SENT='Y' and DATE(COL_QSLSDATE)='$today_date',COL_QSL_SENT,null)) as QSL_Sent_today,
	  COUNT(IF(COL_QSL_RCVD='Y' and DATE(COL_QSLRDATE)='$today_date',COL_QSL_RCVD,null)) as QSL_Received_today,
	  COUNT(IF(COL_QSL_SENT IN('Q', 'R') and DATE(COL_QSLSDATE)='$today_date' ,COL_QSL_SENT,null)) as QSL_Requested_today,
	  COUNT(IF(COL_EQSL_QSL_SENT='Y' and DATE(COL_EQSL_QSLSDATE)='$today_date',COL_EQSL_QSL_SENT,null)) as eQSL_Sent_today,
	  COUNT(IF(COL_EQSL_QSL_RCVD='Y' and DATE(COL_EQSL_QSLRDATE)='$today_date',COL_EQSL_QSL_RCVD,null)) as eQSL_Received_today,
	  COUNT(IF(COL_LOTW_QSL_SENT='Y' and DATE(COL_LOTW_QSLSDATE)='$today_date',COL_LOTW_QSL_SENT,null)) as LoTW_Sent_today,
	  COUNT(IF(COL_LOTW_QSL_RCVD='Y' and DATE(COL_LOTW_QSLRDATE)='$today_date',COL_LOTW_QSL_RCVD,null)) as LoTW_Received_today,
	  COUNT(IF(COL_QRZCOM_QSO_UPLOAD_STATUS='Y' and DATE(COL_QRZCOM_QSO_UPLOAD_DATE)='$today_date',COL_QRZCOM_QSO_UPLOAD_STATUS,null)) as QRZ_Sent_today,
	  COUNT(IF(COL_QRZCOM_QSO_DOWNLOAD_STATUS='Y' and DATE(COL_QRZCOM_QSO_DOWNLOAD_DATE)='$today_date',COL_QRZCOM_QSO_DOWNLOAD_STATUS,null)) as QRZ_Received_today
	", FALSE);
      $this->db->where_in('station_id', $logbooks_locations_array);

      if ($query = $this->db->get($this->config->item('table_name'))) {
        if ($query->num_rows() > 0) {
          $row = $query->row();
          return array(
            'QSL_Sent' => (int)$row->QSL_Sent,
            'QSL_Received' => (int)$row->QSL_Received,
            'QSL_Requested' => (int)$row->QSL_Requested,
            'eQSL_Sent' => (int)$row->eQSL_Sent,
            'eQSL_Received' => (int)$row->eQSL_Received,
            'LoTW_Sent' => (int)$row->LoTW_Sent,
            'LoTW_Received' => (int)$row->LoTW_Received,
            'QRZ_Sent' => (int)$row->QRZ_Sent,
            'QRZ_Received' => (int)$row->QRZ_Received,
            'QSL_Sent_today' => (int)$row->QSL_Sent_today,
            'QSL_Received_today' => (int)$row->QSL_Received_today,
            'QSL_Requested_today' => (int)$row->QSL_Requested_today,
            'eQSL_Sent_today' => (int)$row->eQSL_Sent_today,
            'eQSL_Received_today' => (int)$row->eQSL_Received_today,
            'LoTW_Sent_today' => (int)$row->LoTW_Sent_today,
            'LoTW_Received_today' => (int)$row->LoTW_Received_today,
            'QRZ_Sent_today' => (int)$row->QRZ_Sent_today,
            'QRZ_Received_today' => (int)$row->QRZ_Received_today
          );
        }
      }

      // Return default values if no results
      return array(
        'QSL_Sent' => 0,
        'QSL_Received' => 0,
        'QSL_Requested' => 0,
        'eQSL_Sent' => 0,
        'eQSL_Received' => 0,
        'LoTW_Sent' => 0,
        'LoTW_Received' => 0,
        'QRZ_Sent' => 0,
        'QRZ_Received' => 0,
        'QSL_Sent_today' => 0,
        'QSL_Received_today' => 0,
        'QSL_Requested_today' => 0,
        'eQSL_Sent_today' => 0,
        'eQSL_Received_today' => 0,
        'LoTW_Sent_today' => 0,
        'LoTW_Received_today' => 0,
        'QRZ_Sent_today' => 0,
        'QRZ_Received_today' => 0
      );
    } else {
      return array(
        'QSL_Sent' => 0,
        'QSL_Received' => 0,
        'QSL_Requested' => 0,
        'eQSL_Sent' => 0,
        'eQSL_Received' => 0,
        'LoTW_Sent' => 0,
        'LoTW_Received' => 0,
        'QRZ_Sent' => 0,
        'QRZ_Received' => 0,
        'QSL_Sent_today' => 0,
        'QSL_Received_today' => 0,
        'QSL_Requested_today' => 0,
        'eQSL_Sent_today' => 0,
        'eQSL_Received_today' => 0,
        'LoTW_Sent_today' => 0,
        'LoTW_Received_today' => 0,
        'QRZ_Sent_today' => 0,
        'QRZ_Received_today' => 0
      );
    }
  }

  /* Return total number of QSL Cards sent */
  function total_qsl_sent()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('count(COL_QSL_SENT) AS count');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_QSL_SENT =', 'Y');

      $query = $this->db->get($this->config->item('table_name'));

      $row = $query->row();

      if ($row == null) {
        return 0;
      } else {
        return $row->count;
      }
    } else {
      return 0;
    }
  }

  /* Return total number of QSL Cards requested for printing - that means "requested" or "queued" */
  function total_qsl_requested()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('count(COL_QSL_SENT) AS count');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where_in('COL_QSL_SENT', array('Q', 'R'));

      $query = $this->db->get($this->config->item('table_name'));

      $row = $query->row();

      if ($row == null) {
        return 0;
      } else {
        return $row->count;
      }
    } else {
      return 0;
    }
  }

  /* Return total number of QSL Cards received */
  function total_qsl_rcvd()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('count(COL_QSL_RCVD) AS count');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_QSL_RCVD =', 'Y');

      $query = $this->db->get($this->config->item('table_name'));

      $row = $query->row();

      if ($row == null) {
        return 0;
      } else {
        return $row->count;
      }
    } else {
      return 0;
    }
  }

  /* Return total number of eQSL Cards sent */
  function total_eqsl_sent()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('count(COL_EQSL_QSL_SENT) AS count');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_EQSL_QSL_SENT =', 'Y');

      $query = $this->db->get($this->config->item('table_name'));

      $row = $query->row();

      if ($row == null) {
        return 0;
      } else {
        return $row->count;
      }
    } else {
      return 0;
    }
  }

  /* Return total number of eQSL Cards received */
  function total_eqsl_rcvd()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('count(COL_EQSL_QSL_RCVD) AS count');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_EQSL_QSL_RCVD =', 'Y');

      $query = $this->db->get($this->config->item('table_name'));

      $row = $query->row();

      if ($row == null) {
        return 0;
      } else {
        return $row->count;
      }
    } else {
      return 0;
    }
  }

  /* Return total number of LoTW sent */
  function total_lotw_sent()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('count(COL_LOTW_QSL_SENT) AS count');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_LOTW_QSL_SENT =', 'Y');

      $query = $this->db->get($this->config->item('table_name'));

      $row = $query->row();

      if ($row == null) {
        return 0;
      } else {
        return $row->count;
      }
    } else {
      return 0;
    }
  }

  /* Return total number of LoTW received */
  function total_lotw_rcvd()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('count(COL_LOTW_QSL_RCVD) AS count');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_LOTW_QSL_RCVD =', 'Y');

      $query = $this->db->get($this->config->item('table_name'));

      $row = $query->row();

      if ($row == null) {
        return 0;
      } else {
        return $row->count;
      }
    } else {
      return 0;
    }
  }

  /* Return total number of countries worked */
  function total_countries()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('DISTINCT (COL_COUNTRY)');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_COUNTRY !=', 'Invalid');
      $this->db->where('COL_DXCC >', '0');
      $query = $this->db->get($this->config->item('table_name'));

      return $query->num_rows();
    } else {
      return 0;
    }
  }

  /* Return total number of countries worked */
  function total_countries_current($StationLocationsArray = null)
  {
    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if (!empty($logbooks_locations_array)) {
      $this->db->select('DISTINCT (' . $this->config->item('table_name') . '.COL_COUNTRY)');
      $this->db->join('dxcc_entities', 'dxcc_entities.adif = ' . $this->config->item('table_name') . '.col_dxcc');
      $this->db->where_in($this->config->item('table_name') . '.station_id', $logbooks_locations_array);
      $this->db->where($this->config->item('table_name') . '.COL_COUNTRY !=', 'Invalid');
      $this->db->where('dxcc_entities.end is null');
      $query = $this->db->get($this->config->item('table_name'));

      return $query->num_rows();
    } else {
      return 0;
    }
  }

  /* Return total number of countries confirmed with along with qsl types confirmed */
  function total_countries_confirmed($StationLocationsArray = null)
  {

    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if (!empty($logbooks_locations_array)) {
      $this->db->select('COUNT(DISTINCT COL_COUNTRY) as Countries_Worked,
            COUNT(DISTINCT IF(COL_QSL_RCVD = "Y", COL_COUNTRY, NULL)) as Countries_Worked_QSL,
            COUNT(DISTINCT IF(COL_EQSL_QSL_RCVD = "Y", COL_COUNTRY, NULL)) as Countries_Worked_EQSL,
            COUNT(DISTINCT IF(COL_LOTW_QSL_RCVD = "Y", COL_COUNTRY, NULL)) as Countries_Worked_LOTW');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_COUNTRY !=', 'Invalid');
      $this->db->where('COL_DXCC >', '0');

      if ($query = $this->db->get($this->config->item('table_name'))) {
        foreach ($query->result() as $row) {
          $CountriesBreakdown['Countries_Worked'] = $row->Countries_Worked;
          $CountriesBreakdown['Countries_Worked_QSL'] =  $row->Countries_Worked_QSL;
          $CountriesBreakdown['Countries_Worked_EQSL'] =  $row->Countries_Worked_EQSL;
          $CountriesBreakdown['Countries_Worked_LOTW'] =  $row->Countries_Worked_LOTW;
        }

        return $CountriesBreakdown;
      } else {
        $CountriesBreakdown['Countries_Worked'] = 0;
        $CountriesBreakdown['Countries_Worked_QSL'] = 0;
        $CountriesBreakdown['Countries_Worked_EQSL'] = 0;
        $CountriesBreakdown['Countries_Worked_LOTW'] = 0;
        return $CountriesBreakdown;
      }
    } else {
      $CountriesBreakdown['Countries_Worked'] = 0;
      $CountriesBreakdown['Countries_Worked_QSL'] = 0;
      $CountriesBreakdown['Countries_Worked_EQSL'] = 0;
      $CountriesBreakdown['Countries_Worked_LOTW'] = 0;
      return $CountriesBreakdown;
    }
  }

  // Consolidated method to get all country statistics in one query
  function get_countries_statistics_consolidated($StationLocationsArray = null)
  {
    if ($StationLocationsArray == null) {
      $CI = &get_instance();
      $CI->load->model('logbooks_model');
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if (!empty($logbooks_locations_array)) {
      // Get both confirmed countries and current countries in one query
      $this->db->select('
        COUNT(DISTINCT COL_COUNTRY) as Countries_Worked,
        COUNT(DISTINCT IF(COL_QSL_RCVD = "Y", COL_COUNTRY, NULL)) as Countries_Worked_QSL,
        COUNT(DISTINCT IF(COL_EQSL_QSL_RCVD = "Y", COL_COUNTRY, NULL)) as Countries_Worked_EQSL,
        COUNT(DISTINCT IF(COL_LOTW_QSL_RCVD = "Y", COL_COUNTRY, NULL)) as Countries_Worked_LOTW,
        COUNT(DISTINCT IF(dxcc_entities.end IS NULL, COL_COUNTRY, NULL)) as Countries_Current
      ');
      $this->db->join('dxcc_entities', 'dxcc_entities.adif = ' . $this->config->item('table_name') . '.col_dxcc', 'left');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_COUNTRY !=', 'Invalid');
      $this->db->where('COL_DXCC >', '0');

      if ($query = $this->db->get($this->config->item('table_name'))) {
        if ($query->num_rows() > 0) {
          $row = $query->row();
          return array(
            'Countries_Worked' => $row->Countries_Worked,
            'Countries_Worked_QSL' => $row->Countries_Worked_QSL,
            'Countries_Worked_EQSL' => $row->Countries_Worked_EQSL,
            'Countries_Worked_LOTW' => $row->Countries_Worked_LOTW,
            'Countries_Current' => $row->Countries_Current
          );
        }
      }
    }

    return array(
      'Countries_Worked' => 0,
      'Countries_Worked_QSL' => 0,
      'Countries_Worked_EQSL' => 0,
      'Countries_Worked_LOTW' => 0,
      'Countries_Current' => 0
    );
  }

  /* Return total number of countries confirmed with paper QSL */
  function total_countries_confirmed_paper()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('DISTINCT (COL_COUNTRY)');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_COUNTRY !=', 'Invalid');
      $this->db->where('COL_DXCC >', '0');
      $this->db->where('COL_QSL_RCVD =', 'Y');
      $query = $this->db->get($this->config->item('table_name'));

      return $query->num_rows();
    } else {
      return 0;
    }
  }

  /* Return total number of countries confirmed with eQSL */
  function total_countries_confirmed_eqsl()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('DISTINCT (COL_COUNTRY)');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_COUNTRY !=', 'Invalid');
      $this->db->where('COL_DXCC >', '0');
      $this->db->where('COL_EQSL_QSL_RCVD =', 'Y');
      $query = $this->db->get($this->config->item('table_name'));

      return $query->num_rows();
    } else {
      return 0;
    }
  }

  /* Return total number of countries confirmed with LoTW */
  function total_countries_confirmed_lotw()
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (!empty($logbooks_locations_array)) {
      $this->db->select('DISTINCT (COL_COUNTRY)');
      $this->db->where_in('station_id', $logbooks_locations_array);
      $this->db->where('COL_COUNTRY !=', 'Invalid');
      $this->db->where('COL_DXCC >', '0');
      $this->db->where('COL_LOTW_QSL_RCVD =', 'Y');
      $query = $this->db->get($this->config->item('table_name'));

      return $query->num_rows();
    } else {
      return 0;
    }
  }

  /* Delete QSO based on the QSO ID */
  function delete($id)
  {
    $station_id = $this->remove_qso_record($id);
    if ($station_id !== null) {
      $this->clear_dashboard_cache($station_id);
    }
  }

  /**
   * Remove a QSO row (hooks only). Caller clears dashboard cache when appropriate.
   *
   * @return int|null station_id when the QSO was removed
   */
  public function remove_qso_record($id)
  {
    if (!$this->check_qso_is_accessible($id)) {
      return null;
    }

    $this->db->select('station_id, COL_CALL, COL_TIME_ON, COL_BAND, COL_MODE, COL_SUBMODE');
    $this->db->where('COL_PRIMARY_KEY', $id);
    $qso_query = $this->db->get($this->config->item('table_name'));
    if ($qso_query->num_rows() === 0) {
      return null;
    }

    $qso_row = $qso_query->row_array();
    $station_id = $qso_row['station_id'];

    $this->load->library('cloudlog_hooks');
    $this->cloudlog_hooks->do_action('qso.action.before_delete', array(
      'qso_id' => (int)$id,
      'qso' => $qso_row,
    ), array(
      'station_id' => $station_id,
    ));

    $this->db->where('COL_PRIMARY_KEY', $id);
    $this->db->delete($this->config->item('table_name'));

    return $station_id;
  }

  /**
   * @param object $group Row from duplicate search (call, mode, band, etc.)
   * @param int[] $station_location_ids
   * @return int[]
   */
  public function duplicate_group_primary_keys($group, array $station_location_ids)
  {
    if ($station_location_ids === []) {
      return [];
    }

    $table = $this->config->item('table_name');
    $this->db->select($table . '.COL_PRIMARY_KEY');
    $this->db->where_in($table . '.station_id', $station_location_ids);
    $this->db->where($table . '.COL_CALL', $group->COL_CALL);
    $this->db->where($table . '.COL_MODE', $group->COL_MODE);
    $this->db->where($table . '.COL_BAND', $group->COL_BAND);
    $station_callsign = $group->COL_STATION_CALLSIGN ?? $group->station_callsign ?? '';
    $this->db->where($table . '.COL_STATION_CALLSIGN', $station_callsign);

    if ($group->COL_SUBMODE === null || $group->COL_SUBMODE === '') {
      $this->db->group_start();
      $this->db->where($table . '.COL_SUBMODE IS NULL', null, false);
      $this->db->or_where($table . '.COL_SUBMODE', '');
      $this->db->group_end();
    } else {
      $this->db->where($table . '.COL_SUBMODE', $group->COL_SUBMODE);
    }

    if ($group->COL_SAT_NAME === null || $group->COL_SAT_NAME === '') {
      $this->db->group_start();
      $this->db->where($table . '.COL_SAT_NAME IS NULL', null, false);
      $this->db->or_where($table . '.COL_SAT_NAME', '');
      $this->db->group_end();
    } else {
      $this->db->where($table . '.COL_SAT_NAME', $group->COL_SAT_NAME);
    }

    $this->db->order_by($table . '.COL_TIME_ON', 'ASC');
    $query = $this->db->get($table);

    $ids = [];
    foreach ($query->result() as $row) {
      $ids[] = (int) $row->COL_PRIMARY_KEY;
    }

    return $ids;
  }

  public function invalidate_dashboard_cache($station_id = null)
  {
    $this->clear_dashboard_cache($station_id);
  }

  /*
   * LoTW upload mode (same rules as Lotw::mode_map) for confirmation matching.
   */
  private function lotw_export_mode($mode, $submode)
  {
    if (!isset($this->lotw_modes)) {
      $this->load->library('lotw_modes');
    }
    $mode = $mode === null ? '' : strtoupper((string)$mode);
    $submode = $submode === null ? '' : strtoupper((string)$submode);
    return strtoupper($this->lotw_modes->mode_map($mode, $submode));
  }

  /*
   * Modes to try when looking up a logged QSO for a LoTW confirmation mode.
   */
  private function lotw_confirmation_lookup_modes($confirmation_mode)
  {
    $confirmation_mode = strtoupper(trim((string)$confirmation_mode));
    $modes = array($confirmation_mode);
    if ($confirmation_mode === 'MFSK') {
      $modes[] = 'FT4';
    } elseif ($confirmation_mode === 'FT4') {
      $modes[] = 'MFSK';
    }
    return array_values(array_unique($modes));
  }

  private function lotw_logged_mode_keys($col_mode, $col_submode)
  {
    $col_mode = strtoupper(trim((string)$col_mode));
    $col_submode = strtoupper(trim((string)$col_submode));
    $modes = array($col_mode);
    $export = $this->lotw_export_mode($col_mode, $col_submode);
    if ($export !== '' && $export !== $col_mode) {
      $modes[] = $export;
    }
    if ($col_mode === 'MFSK' && $col_submode === 'FT4') {
      $modes[] = 'FT4';
    } elseif ($col_mode === 'FT4') {
      $modes[] = 'MFSK';
    }
    return array_values(array_unique($modes));
  }

  private function lotw_sort_confirmation_candidates(array $candidates, $confirm_time)
  {
    usort($candidates, function ($a, $b) use ($confirm_time) {
      $diff_a = abs((int)$a['time'] - (int)$confirm_time);
      $diff_b = abs((int)$b['time'] - (int)$confirm_time);
      if ($diff_a !== $diff_b) {
        return $diff_a <=> $diff_b;
      }
      return $a['COL_PRIMARY_KEY'] <=> $b['COL_PRIMARY_KEY'];
    });
    return $candidates;
  }

  /*
   * Apply LoTW grid only when the log has none, or LoTW refines a shorter prefix.
   */
  private function lotw_should_apply_gridsquare($logged, $incoming)
  {
    $logged = strtoupper(trim((string)$logged));
    $incoming = strtoupper(trim((string)$incoming));
    if ($incoming === '') {
      return false;
    }
    if ($logged === '') {
      return true;
    }
    return strlen($incoming) > strlen($logged) && strpos($incoming, $logged) === 0;
  }

  /*
   * Match a LoTW confirmation download to logged QSOs in a few queries.
   * Returns record index => COL_PRIMARY_KEY for confirmations that found a QSO.
   * County-line contacts stay apart: a confirmation is applied to the QSO with
   * that county, or to one that has no county yet, and each QSO is used once.
   */
  function match_lotw_confirmations(array $records, $user_id, $verbose = false)
  {
    $this->load->library('logged_county');
    $empty = array();
    if ($records === array()) {
      return $empty;
    }

    $mode_map = array();
    $mode_query = $this->db->select('mode, submode')->get('adif_modes');
    foreach ($mode_query->result() as $row) {
      $submode = strtoupper(trim((string)$row->submode));
      if ($submode !== '') {
        $mode_map[$submode] = strtoupper(trim((string)$row->mode));
      }
    }

    $prepared = array();
    $calls = array();
    foreach ($records as $index => $record) {
      $call = strtoupper(trim((string)($record['call'] ?? '')));
      $band = strtolower(trim((string)($record['band'] ?? '')));
      $station = strtoupper(trim((string)($record['station_callsign'] ?? '')));
      $raw_mode = strtoupper(trim((string)($record['mode'] ?? '')));
      $mode = isset($mode_map[$raw_mode]) ? $mode_map[$raw_mode] : $raw_mode;
      $confirm_time = strtotime((string)($record['datetime'] ?? ''));
      if ($call === '' || $band === '' || $mode === '' || $station === '' || $confirm_time === false) {
        continue;
      }
      $prepared[$index] = array(
        'call' => $call,
        'band' => $band,
        'mode' => $mode,
        'station' => $station,
        'time' => $confirm_time,
        'cnty' => $record['cnty'] ?? '',
      );
      $calls[$call] = true;
    }

    if ($prepared === array()) {
      return $empty;
    }

    $buckets = array();
    $data_buckets = array();
    $table = $this->config->item('table_name');
    $call_list = array_keys($calls);
    if ($verbose && function_exists('is_cli') && is_cli()) {
      echo 'Looking up ' . count($call_list) . " calls in the log\n";
    }
    $loaded_calls = 0;
    foreach (array_chunk($call_list, 400) as $chunk) {
      $this->db->select('COL_PRIMARY_KEY, COL_TIME_ON, COL_CALL, COL_BAND, COL_MODE, COL_SUBMODE, COL_STATION_CALLSIGN, COL_CNTY');
      $this->scopeQsosToUser($user_id);
      $this->db->where_in('COL_CALL', $chunk);
      $query = $this->db->get($table);
      $loaded_calls += count($chunk);
      if ($verbose && function_exists('is_cli') && is_cli()) {
        echo '  checked ' . $loaded_calls . ' of ' . count($call_list) . " calls\n";
      }
      foreach ($query->result() as $row) {
        $call = strtoupper((string)$row->COL_CALL);
        $band = strtolower((string)$row->COL_BAND);
        $station = strtoupper((string)$row->COL_STATION_CALLSIGN);
        $col_mode = strtoupper(trim((string)$row->COL_MODE));
        $col_submode = strtoupper(trim((string)($row->COL_SUBMODE ?? '')));
        $qso = array(
          'COL_PRIMARY_KEY' => (int)$row->COL_PRIMARY_KEY,
          'COL_CNTY' => $row->COL_CNTY,
          'time' => strtotime((string)$row->COL_TIME_ON),
        );
        foreach ($this->lotw_logged_mode_keys($col_mode, $col_submode) as $mode_key) {
          $key = $call . '|' . $band . '|' . $mode_key . '|' . $station;
          $buckets[$key][] = $qso;
        }
        if ($this->lotw_export_mode($col_mode, $col_submode) === 'DATA') {
          $data_key = $call . '|' . $band . '|' . $station;
          $data_buckets[$data_key][] = $qso;
        }
      }
    }

    if ($verbose && function_exists('is_cli') && is_cli()) {
      echo 'Loaded logged QSOs for ' . count($call_list) . " calls\n";
    }

    $claimed = array();
    $matches = array();
    $seen = 0;
    $total = count($prepared);
    foreach ($prepared as $index => $record) {
      $seen++;
      if ($verbose && function_exists('is_cli') && is_cli() && $seen % 5000 === 0) {
        echo '  matched ' . $seen . ' of ' . $total . " confirmations\n";
      }
      $candidates = array();
      $candidate_ids = array();
      $data_key = $record['call'] . '|' . $record['band'] . '|' . $record['station'];
      $lists = array();
      if ($record['mode'] === 'DATA' && isset($data_buckets[$data_key])) {
        $lists[] = $data_buckets[$data_key];
      } else {
        foreach ($this->lotw_confirmation_lookup_modes($record['mode']) as $mode_key) {
          $key = $record['call'] . '|' . $record['band'] . '|' . $mode_key . '|' . $record['station'];
          if (isset($buckets[$key])) {
            $lists[] = $buckets[$key];
          }
        }
      }
      foreach ($lists as $list) {
        foreach ($list as $qso) {
          if (isset($claimed[$qso['COL_PRIMARY_KEY']]) || isset($candidate_ids[$qso['COL_PRIMARY_KEY']])) {
            continue;
          }
          if ($qso['time'] === false || !Logged_county::within_minutes($qso['time'], $record['time'])) {
            continue;
          }
          $candidate_ids[$qso['COL_PRIMARY_KEY']] = true;
          $candidates[] = $qso;
        }
      }
      $candidates = $this->lotw_sort_confirmation_candidates($candidates, $record['time']);
      $primary_key = Logged_county::pick_match($candidates, $record['cnty']);
      if ($primary_key !== null) {
        $claimed[$primary_key] = true;
        $matches[$index] = $primary_key;
      }
    }

    return $matches;
  }

  /*
   * Used to check if the qso is already in the database.
   * $cnty, when passed, keeps a county-line pair apart: the confirmation is
   * applied to the QSO with that county, or to one that has no county yet.
   * $exclude_ids are matches already used by an earlier record in the same file.
   */
  function import_check($datetime, $callsign, $band, $mode, $station_callsign, $station_id = null, $cnty = null, $exclude_ids = array())
  {
    $mode = $this->get_main_mode_from_mode($mode);

    $this->db->select('COL_PRIMARY_KEY, COL_TIME_ON, COL_CALL, COL_BAND, COL_CNTY');
    $this->db->where('COL_TIME_ON >= DATE_ADD(DATE_FORMAT("' . $datetime . '", \'%Y-%m-%d %H:%i\' ), INTERVAL -15 MINUTE )');
    $this->db->where('COL_TIME_ON <= DATE_ADD(DATE_FORMAT("' . $datetime . '", \'%Y-%m-%d %H:%i\' ), INTERVAL 15 MINUTE )');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('COL_STATION_CALLSIGN', $station_callsign);
    $this->db->where('COL_BAND', $band);
    $this->db->where('COL_MODE', $mode);

    if (isset($station_id) && $station_id > 0) {
      $this->db->where('station_id', $station_id);
    }

    $this->db->order_by('COL_PRIMARY_KEY', 'ASC');
    $query = $this->db->get($this->config->item('table_name'));

    if ($query->num_rows() > 0) {
      $this->load->library('logged_county');
      $primary_key = Logged_county::pick_match($query->result(), $cnty, $exclude_ids);
      if ($primary_key !== null) {
        return ["Found", $primary_key];
      }
    }
    return ["No Match", 0];
  }

  function qrz_update($datetime, $callsign, $band, $qsl_date, $qsl_status, $station_callsign)
  {

    $data = array(
      'COL_QRZCOM_QSO_DOWNLOAD_DATE' => $qsl_date,
      'COL_QRZCOM_QSO_DOWNLOAD_STATUS' => $qsl_status,
    );


    $this->db->where('date_format(COL_TIME_ON, \'%Y-%m-%d %H:%i\') = "' . $datetime . '"');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('COL_BAND', $band);
    $this->db->where('COL_STATION_CALLSIGN', $station_callsign);

    if ($this->db->update($this->config->item('table_name'), $data)) {
      unset($data);
      return "Updated";
    } else {
      unset($data);
      return "Not updated";
    }
  }

  function lotw_update($datetime, $callsign, $band, $qsl_date, $qsl_status, $state, $qsl_gridsquare, $qsl_vucc_grids, $iota, $cnty, $cqz, $ituz, $station_callsign)
  {

    $data = array(
      'COL_LOTW_QSLRDATE' => $qsl_date,
      'COL_LOTW_QSL_RCVD' => $qsl_status,
      'COL_LOTW_QSL_SENT' => 'Y'
    );
    if ($state != "") {
      $data['COL_STATE'] = $state;
    }
    if ($iota != "") {
      $data['COL_IOTA'] = $iota;
    }

    if ($cnty != "") {
      $data['COL_CNTY'] = $cnty;
    }

    if ($cqz != "") {
      $data['COL_CQZ'] = $cqz;
    }

    if ($ituz != "") {
      $data['COL_ITUZ'] = $ituz;
    }

    // Check if QRZ or ClubLog is already uploaded. If so, set qso to reupload to qrz.com (M) or clublog
    $qsql = "select COL_CLUBLOG_QSO_UPLOAD_STATUS as CL_STATE, COL_QRZCOM_QSO_UPLOAD_STATUS as QRZ_STATE from " . $this->config->item('table_name') . " where COL_BAND=? and COL_CALL=? and COL_STATION_CALLSIGN=? and date_format(COL_TIME_ON, '%Y-%m-%d %H:%i') = ?";
    $query = $this->db->query($qsql, array($band, $callsign, $station_callsign, $datetime));
    $row = $query->row();
    if (($row->QRZ_STATE ?? '') == 'Y') {
      $data['COL_QRZCOM_QSO_UPLOAD_STATUS'] = 'M';
    }
    if (($row->CL_STATE ?? '') == 'Y') {
      $data['COL_CLUBLOG_QSO_UPLOAD_STATUS'] = 'M';
    }

    $this->db->where('date_format(COL_TIME_ON, \'%Y-%m-%d %H:%i\') = "' . $datetime . '"');
    $this->db->where('COL_CALL', $callsign);
    $this->db->where('COL_BAND', $band);
    $this->db->where('ifnull(COL_LOTW_QSL_RCVD,\'\') !=', $qsl_status); // Prevent QSO from beeing updated twice (or more)
    $this->db->where('COL_STATION_CALLSIGN', $station_callsign);

    $this->db->update($this->config->item('table_name'), $data);
    unset($data);

    if ($qsl_gridsquare != "" || $qsl_vucc_grids != "") {
      $data = array(
        'COL_DISTANCE' => 0
      );
      $this->db->select('station_profile.station_gridsquare as station_gridsquare');
      $this->db->where('date_format(COL_TIME_ON, \'%Y-%m-%d %H:%i\') = "' . $datetime . '"');
      $this->db->where('COL_CALL', $callsign);
      $this->db->where('COL_BAND', $band);
      $this->db->join('station_profile', $this->config->item('table_name') . '.station_id = station_profile.station_id', 'left outer');
      $this->db->limit(1);
      $query = $this->db->get($this->config->item('table_name'));
      $row = $query->row();
      $station_gridsquare = '';
      if (isset($row)) {
        $station_gridsquare = $row->station_gridsquare;
      }
      if (!$this->load->is_loaded('Qra')) {
        $this->load->library('Qra');
      }
      if ($qsl_gridsquare != "") {
        $data['COL_GRIDSQUARE'] = $qsl_gridsquare;
        $data['COL_DISTANCE'] = $this->qra->distance($station_gridsquare, $qsl_gridsquare, 'K');
      } elseif ($qsl_vucc_grids != "") {
        $data['COL_VUCC_GRIDS'] = $qsl_vucc_grids;
        $data['COL_DISTANCE'] = $this->qra->distance($station_gridsquare, $qsl_vucc_grids, 'K');
      }

      $this->db->where('date_format(COL_TIME_ON, \'%Y-%m-%d %H:%i\') = "' . $datetime . '"');
      $this->db->where('COL_CALL', $callsign);
      $this->db->where('COL_BAND', $band);

      $this->db->update($this->config->item('table_name'), $data);
    }

    return "Updated";
  }

  /*
   * Batch update multiple QSOs from LoTW confirmation downloads
   * Replaces N individual lotw_update() calls with batch operations
   * Provides massive performance improvement for large LOTW downloads
   * 
   * @param array $records Array of LOTW confirmation records with keys:
   *                       datetime, callsign, band, qsl_date, qsl_status, 
   *                       state, qsl_gridsquare, qsl_vucc_grids, iota, 
   *                       cnty, cqz, ituz, station_callsign
   * @return array Statistics array with 'updated', 'gridsquare_updated', 'county_updated', 'errors' counts
   */
  function lotw_update_batch($records, $allow_chunk = true)
  {
    $empty_result = array('updated' => 0, 'gridsquare_updated' => 0, 'county_updated' => 0, 'errors' => 0);
    if ($allow_chunk && is_array($records) && count($records) > 400) {
      $totals = $empty_result;
      foreach (array_chunk($records, 400) as $slice) {
        $part = $this->lotw_update_batch($slice, false);
        $totals['updated'] += $part['updated'];
        $totals['gridsquare_updated'] += $part['gridsquare_updated'];
        $totals['county_updated'] += $part['county_updated'];
        $totals['errors'] += $part['errors'];
      }
      log_message('info', 'LoTW batch update: finished ' . count($records) . ' records, updated ' . $totals['updated'] . ', counties ' . $totals['county_updated']);
      return $totals;
    }
    if (empty($records) || !is_array($records)) {
      log_message('debug', 'LoTW batch update: No records provided');
      return $empty_result;
    }

    $record_count = count($records);
    log_message('info', "LoTW batch update: Processing {$record_count} confirmation records");

    $table_name = $this->config->item('table_name');
    
    // Step 1: Build WHERE conditions to find all matching QSOs and their current upload status
    $match_conditions = array();
    $primary_keys = array();
    foreach ($records as $record) {
      if (!empty($record['primary_key'])) {
        $primary_keys[] = (int)$record['primary_key'];
        continue;
      }

      $match_conditions[] = sprintf(
        "(date_format(COL_TIME_ON, '%%Y-%%m-%%d %%H:%%i') = '%s' AND COL_CALL = '%s' AND COL_BAND = '%s' AND COL_STATION_CALLSIGN = '%s')",
        $this->db->escape_str($record['datetime']),
        $this->db->escape_str($record['callsign']),
        $this->db->escape_str($record['band']),
        $this->db->escape_str($record['station_callsign'])
      );
    }

    $where_parts = array();
    if (!empty($primary_keys)) {
      $where_parts[] = 'COL_PRIMARY_KEY IN (' . implode(',', array_unique($primary_keys)) . ')';
    }
    if (!empty($match_conditions)) {
      $where_parts[] = '(' . implode(' OR ', $match_conditions) . ')';
    }

    if (empty($where_parts)) {
      log_message('warning', 'LoTW batch update: No usable keys provided');
      return $empty_result;
    }
    
    // Step 2: Get all matching QSOs with their current upload status and gridsquare
    $sql = "SELECT COL_PRIMARY_KEY, 
                   date_format(COL_TIME_ON, '%Y-%m-%d %H:%i') as fmt_time,
                   COL_CALL, COL_BAND, COL_STATION_CALLSIGN,
                   COL_CLUBLOG_QSO_UPLOAD_STATUS as CL_STATE,
                   COL_QRZCOM_QSO_UPLOAD_STATUS as QRZ_STATE,
                   COL_LOTW_QSL_RCVD,
                   COL_CNTY,
                   COL_STATE,
                   COL_GRIDSQUARE,
                   station_profile.station_gridsquare,
                   station_profile.station_id
            FROM {$table_name}
            LEFT JOIN station_profile ON {$table_name}.station_id = station_profile.station_id
            WHERE " . implode(' OR ', $where_parts);
    
    $query = $this->db->query($sql);
    
    if ($query->num_rows() == 0) {
      log_message('warning', 'LoTW batch update: No matching QSOs found in database');
      return $empty_result;
    }
    
    // Step 3: Build lookup map and batch update array
    $qso_map = array();
    $qso_map_by_id = array();
    foreach ($query->result() as $qso) {
      $qso_map_by_id[$qso->COL_PRIMARY_KEY] = $qso;
      $key = $qso->fmt_time . '|' . $qso->COL_CALL . '|' . $qso->COL_BAND . '|' . $qso->COL_STATION_CALLSIGN;
      $qso_map[$key] = $qso;
    }
    
    $batch_updates = array();
    $gridsquare_updates = array();
    $county_count = 0;
    $this->load->library('logged_county');
    
    foreach ($records as $record) {
      $qso = null;
      if (!empty($record['primary_key']) && isset($qso_map_by_id[(int)$record['primary_key']])) {
        $qso = $qso_map_by_id[(int)$record['primary_key']];
      } else {
        $key = $record['datetime'] . '|' . $record['callsign'] . '|' . $record['band'] . '|' . $record['station_callsign'];
        if (isset($qso_map[$key])) {
          $qso = $qso_map[$key];
        }
      }

      if ($qso === null) {
        continue; // QSO not found in database
      }

      $incoming_cnty = trim((string)($record['cnty'] ?? ''));
      $existing_cnty = trim((string)($qso->COL_CNTY ?? ''));
      // Fill a blank county from the confirmation. Leave a logged county alone
      // so a county-line QSO cannot be overwritten by its partner.
      $write_cnty = $incoming_cnty !== '' && Logged_county::key($existing_cnty) === '';
      $already_confirmed = ($qso->COL_LOTW_QSL_RCVD == $record['qsl_status']);
      if ($already_confirmed && !$write_cnty) {
        continue;
      }
      
      $update_data = array(
        'COL_PRIMARY_KEY' => $qso->COL_PRIMARY_KEY,
      );

      if (!$already_confirmed) {
        $update_data['COL_LOTW_QSLRDATE'] = $record['qsl_date'];
        $update_data['COL_LOTW_QSL_RCVD'] = $record['qsl_status'];
        $update_data['COL_LOTW_QSL_SENT'] = 'Y';

        if (!empty($record['state'])) {
          $update_data['COL_STATE'] = $record['state'];
        }
        if (!empty($record['iota'])) {
          $update_data['COL_IOTA'] = $record['iota'];
        }
        if (!empty($record['cqz'])) {
          $update_data['COL_CQZ'] = $record['cqz'];
        }
        if (!empty($record['ituz'])) {
          $update_data['COL_ITUZ'] = $record['ituz'];
        }
      }

      if ($write_cnty) {
        $update_data['COL_CNTY'] = $incoming_cnty;
        $county_count++;
        if ($already_confirmed && !empty($record['state']) && trim((string)($qso->COL_STATE ?? '')) === '') {
          $update_data['COL_STATE'] = $record['state'];
        }
      }
      
      // Mark for re-upload to QRZ/ClubLog if already uploaded
      if ($qso->QRZ_STATE == 'Y') {
        $update_data['COL_QRZCOM_QSO_UPLOAD_STATUS'] = 'M';
      }
      if ($qso->CL_STATE == 'Y') {
        $update_data['COL_CLUBLOG_QSO_UPLOAD_STATUS'] = 'M';
      }
      
      $batch_updates[] = $update_data;
      
      // Handle gridsquare updates separately (need distance calculation)
      if (!$already_confirmed && (!empty($record['qsl_gridsquare']) || !empty($record['qsl_vucc_grids']))) {
        $gridsquare_updates[] = array(
          'COL_PRIMARY_KEY' => $qso->COL_PRIMARY_KEY,
          'station_gridsquare' => $qso->station_gridsquare,
          'logged_gridsquare' => $qso->COL_GRIDSQUARE ?? '',
          'qsl_gridsquare' => $record['qsl_gridsquare'] ?? '',
          'qsl_vucc_grids' => $record['qsl_vucc_grids'] ?? ''
        );
      }
    }
    
    // Step 4: Execute batch update
    $updated_count = 0;
    if (!empty($batch_updates)) {
      $this->db->update_batch($table_name, $batch_updates, 'COL_PRIMARY_KEY');
      $updated_count = $this->db->affected_rows();
      log_message('info', "LoTW batch update: Updated {$updated_count} QSO records");
    }
    
    // Step 5: Handle gridsquare updates with distance calculation
    $gridsquare_count = 0;
    if (!empty($gridsquare_updates)) {
      if (!$this->load->is_loaded('Qra')) {
        $this->load->library('Qra');
      }
      
      $grid_batch = array();
      foreach ($gridsquare_updates as $grid_update) {
        $data = array('COL_PRIMARY_KEY' => $grid_update['COL_PRIMARY_KEY']);
        
        if (!empty($grid_update['qsl_gridsquare'])) {
          if (!$this->lotw_should_apply_gridsquare($grid_update['logged_gridsquare'] ?? '', $grid_update['qsl_gridsquare'])) {
            continue;
          }
          $data['COL_GRIDSQUARE'] = $grid_update['qsl_gridsquare'];
          $data['COL_DISTANCE'] = $this->qra->distance(
            $grid_update['station_gridsquare'], 
            $grid_update['qsl_gridsquare'], 
            'K'
          );
        } elseif (!empty($grid_update['qsl_vucc_grids'])) {
          $data['COL_VUCC_GRIDS'] = $grid_update['qsl_vucc_grids'];
          $data['COL_DISTANCE'] = $this->qra->distance(
            $grid_update['station_gridsquare'], 
            $grid_update['qsl_vucc_grids'], 
            'K'
          );
        }
        
        $grid_batch[] = $data;
      }
      
      if (!empty($grid_batch)) {
        $this->db->update_batch($table_name, $grid_batch, 'COL_PRIMARY_KEY');
        $gridsquare_count = $this->db->affected_rows();
        log_message('info', "LoTW batch update: Updated {$gridsquare_count} gridsquare/distance records");
      }
    }
    
    return array(
      'updated' => $updated_count,
      'gridsquare_updated' => $gridsquare_count,
      'county_updated' => $county_count,
      'errors' => 0
    );
  }

  function qrz_last_qsl_date($user_id)
  {
    $sql = "SELECT date_format(MAX(COALESCE(COL_QRZCOM_QSO_DOWNLOAD_DATE, str_to_date('1900-01-01','%Y-%m-%d'))),'%Y-%m-%d') MAXDATE
		    FROM " . $this->config->item('table_name') . " INNER JOIN station_profile ON (" . $this->config->item('table_name') . ".station_id = station_profile.station_id)
		    WHERE station_profile.user_id=? and station_profile.qrzapikey is not null and COL_QRZCOM_QSO_DOWNLOAD_DATE is not null";
    $query = $this->db->query($sql, $user_id);
    $row = $query->row();
    if (isset($row) && ($row->MAXDATE ?? '' != '')) {
      return $row->MAXDATE;
    } else {
      return '1900-01-01';
    }
  }

  /*
   * True when the user has at least one QSO in any of their station locations.
   */
  function user_has_qsos($user_id)
  {
    $sql = "SELECT 1
		    FROM " . $this->config->item('table_name') . " INNER JOIN station_profile ON (" . $this->config->item('table_name') . ".station_id = station_profile.station_id)
		    WHERE station_profile.user_id = ? LIMIT 1";
    $query = $this->db->query($sql, array($user_id));

    return $query->num_rows() > 0;
  }

  function lotw_last_qsl_date($user_id)
  {
    $sql = "SELECT MAX(COALESCE(COL_LOTW_QSLRDATE, '1900-01-01 00:00:00')) MAXDATE
		    FROM " . $this->config->item('table_name') . " INNER JOIN station_profile ON (" . $this->config->item('table_name') . ".station_id = station_profile.station_id)
		    WHERE station_profile.user_id=" . $user_id . " and COL_LOTW_QSLRDATE is not null";
    $query = $this->db->query($sql);
    $row = $query->row();

    if (isset($row)) {
      return $row->MAXDATE;
    }

    return '1900-01-01 00:00:00.000';
  }

  function import_bulk($records, $station_id = "0", $skipDuplicate = false, $markClublog = false, $markLotw = false, $dxccAdif = false, $markQrz = false, $markHrd = false, $skipexport = false, $operatorName = false, $apicall = false, $skipStationCheck = false)
  {
    $custom_errors = '';
    $this->load->library('cloudlog_hooks');
    $can_batch_insert = (
      $skipexport
      && !$this->cloudlog_hooks->has_handlers('qso.action.after_save')
      && !$this->session->userdata('user_amsat_status_upload')
      && !$this->session->userdata('user_oscarwatch_status_upload')
    );

    // Group InnoDB inserts into 250-row chunks/transactions
    foreach (array_chunk($records, 250) as $chunk) {
      $this->db->trans_start();
      if ($can_batch_insert) {
        $batch_rows = array();
        $batch_seen = array();
        foreach ($chunk as $record) {
          $one_error = $this->logbook_model->import($record, $station_id, $skipDuplicate, $markClublog, $markLotw, $dxccAdif, $markQrz, $markHrd, $skipexport, $operatorName, $apicall, $skipStationCheck, true, $batch_rows, $batch_seen);
          if ($one_error != '') {
            $custom_errors .= $one_error . "<br/>";
          }
        }
        $this->flush_import_batch($batch_rows);
      } else {
        foreach ($chunk as $record) {
          $one_error = $this->logbook_model->import($record, $station_id, $skipDuplicate, $markClublog, $markLotw, $dxccAdif, $markQrz, $markHrd, $skipexport, $operatorName, $apicall, $skipStationCheck, true);
          if ($one_error != '') {
            $custom_errors .= $one_error . "<br/>";
          }
        }
      }
      $this->db->trans_complete();
    }
    // Clear dashboard cache once after all records are imported, rather than after every single QSO
    $this->clear_dashboard_cache($station_id);
    return $custom_errors;
  }

  private function flush_import_batch(array &$batch_rows)
  {
    if (empty($batch_rows)) {
      return;
    }

    // Normalize keys across all rows so CI insert_batch() always receives identical column lists
    $all_keys = array();
    foreach ($batch_rows as $row) {
      foreach ($row as $k => $_) {
        $all_keys[$k] = true;
      }
    }
    $key_list = array_keys($all_keys);
    $normalized = array();
    foreach ($batch_rows as $row) {
      $norm = array();
      foreach ($key_list as $k) {
        $norm[$k] = array_key_exists($k, $row) ? $row[$k] : null;
      }
      $normalized[] = $norm;
    }

    $this->db->insert_batch($this->config->item('table_name'), $normalized);
    $batch_rows = array();
  }
  /*
     * $skipDuplicate - used in ADIF import to skip duplicate checking when importing QSOs
     * $markLoTW - used in ADIF import to mark QSOs as exported to LoTW when importing QSOs
     * $dxccAdif - used in ADIF import to determine if DXCC From ADIF is used, or if Cloudlog should try to guess
     * $markQrz - used in ADIF import to mark QSOs as exported to QRZ Logbook when importing QSOs
     * $markHrd - used in ADIF import to mark QSOs as exported to HRDLog.net Logbook when importing QSOs
     * $skipexport - used in ADIF import to skip the realtime upload to QRZ Logbook when importing QSOs from ADIF
     */
  function import($record, $station_id = "0", $skipDuplicate = false, $markClublog = false, $markLotw = false, $dxccAdif = false, $markQrz = false, $markHrd = false, $skipexport = false, $operatorName = false, $apicall = false, $skipStationCheck = false, $skipCacheClear = false, &$batch_rows = null, &$batch_seen = null)
  {
    // Fetch & memoize station accessibility, profile, and country once per station_id
    $station_ctx = $this->get_import_station_context($station_id, $apicall);
    if (!$station_ctx['accessible']) {
      return 'Station not accessible<br>';
    }

    $station_profile = $station_ctx['profile'];
    $station_profile_call = $station_profile->station_callsign;

    if (($station_id != 0) && (!(isset($record['station_callsign'])))) {
      $record['station_callsign'] = $station_profile_call;
    }

    if ((!$skipStationCheck) && ($station_id != 0) && (strtoupper($record['station_callsign']) != strtoupper($station_profile_call))) {     // Check if station_call from import matches profile ONLY when submitting via GUI.
      return "Wrong station callsign <b>\"" . htmlentities($record['station_callsign']) . "\"</b> while importing QSO with " . $record['call'] . " for <b>" . $station_profile_call . "</b> : SKIPPED" .
        "<br>See the <a target=\"_blank\" href=\"https://docs.cloudlog.org/guide/adif/\">Cloudlog documentation</a> for hints about errors in ADIF files.";
    }

    $this->load->library('frequency');
    $my_error = "";

    // Join date+time
    $time_on = date('Y-m-d', strtotime($record['qso_date'])) . " " . date('H:i:s', strtotime($record['time_on']));

    if (isset($record['time_off'])) {
      if (isset($record['date_off'])) {
        // date_off and time_off set
        $time_off = date('Y-m-d', strtotime($record['date_off'])) . ' ' . date('H:i:s', strtotime($record['time_off']));
      } elseif (strtotime($record['time_off']) < strtotime($record['time_on'])) {
        // date_off is not set, QSO ends next day
        $time_off = date('Y-m-d', strtotime($record['qso_date'] . ' + 1 day')) . ' ' . date('H:i:s', strtotime($record['time_off']));
      } else {
        // date_off is not set, QSO ends same day
        $time_off = date('Y-m-d', strtotime($record['qso_date'])) . ' ' . date('H:i:s', strtotime($record['time_off']));
      }
    } else {
      // date_off and time_off not set, QSO end == QSO start
      $time_off = $time_on;
    }

    // Store Freq
    // Check if 'freq' is defined in the import?
    if (isset($record['freq'])) { // record[freq] in MHz
      $freq = floatval($record['freq']) * 1E6; // store in Hz
    } else {
      $freq = 0;
    }

    // Check for RX Freq
    // Check if 'freq' is defined in the import?
    if (isset($record['freq_rx'])) { // record[freq] in MHz
      $freqRX = floatval($record['freq_rx']) * 1E6; // store in Hz
    } else {
      $freqRX = NULL;
    }

    // Store Band
    if (isset($record['band'])) {
      $band = strtolower($record['band']);
    } else {
      if (isset($record['freq'])) {
        if ($freq != "0") {
          $band = $this->frequency->GetBand($freq);
        }
      }
    }

    if (isset($record['band_rx'])) {
      $band_rx = strtolower($record['band_rx']);
    } else {
      if (isset($record['freq_rx'])) {
        if ($freq != "0") {
          $band_rx = $this->frequency->GetBand($freqRX);
        }
      } else {
        $band_rx = "";
      }
    }

    if (isset($record['mode'])) {
      $input_mode = $record['mode'];
    } else {
      $input_mode = '';
    }

    $mode = $this->get_main_mode_if_submode($input_mode);
    if ($mode == null) {
      $submode = null;
    } else {
      $submode = $input_mode;
      $input_mode = $mode;
    }

    if (empty($submode)) {
      $input_submode = (!empty($record['submode'])) ? $record['submode'] : '';
    } else {
      $input_submode = $submode;
    }


    // Check if QSO is already in the database
    if ($skipDuplicate != NULL) {
      $skip = false;
    } else {
      if (isset($record['call'])) {
        $this->db->where('COL_CALL', $record['call']);
      }
      // Sargable 1-minute bounds so MySQL uses idx_call_time_band instead of DATE_FORMAT()
      $minute_prefix = substr($time_on, 0, 16);
      $this->db->where('COL_TIME_ON >=', $minute_prefix . ':00');
      $this->db->where('COL_TIME_ON <=', $minute_prefix . ':59');
      $this->db->where('COL_BAND', $band);
      $this->db->where('COL_MODE', $input_mode);
      $this->db->where('station_id', $station_id);
      $this->db->select('COL_CNTY, COL_MY_CNTY');
      $check = $this->db->get($this->config->item('table_name'));

      // Same time is still a new QSO when the logged county differs (county line).
      $this->load->library('logged_county');
      $skip = Logged_county::is_duplicate(
        $check->result(),
        $record['cnty'] ?? '',
        $record['my_cnty'] ?? ''
      );

      // Also check intra-batch duplicates when buffering rows for insert_batch()
      if (!$skip && is_array($batch_seen)) {
        $batch_key = strtoupper((string) ($record['call'] ?? '')) . '|' . $minute_prefix . '|' . strtoupper((string) $band) . '|' . strtoupper((string) $input_mode) . '|' . (string) $station_id . '|' . strtoupper((string) ($record['cnty'] ?? '')) . '|' . strtoupper((string) ($record['my_cnty'] ?? ''));
        if (isset($batch_seen[$batch_key])) {
          $skip = true;
        }
      }
    }

    if (!($skip)) {
      // DXCC id
      if (isset($record['call'])) {
        if ($dxccAdif != NULL) {
          if (isset($record['dxcc'])) {
            $entity = $this->get_entity($record['dxcc']);
            $dxcc = array($record['dxcc'], $entity['name']);
          } else {
            $dxcc = $this->check_dxcc_table($record['call'], $time_off);
          }
        } else {
          $dxcc = $this->check_dxcc_table($record['call'], $time_off);
        }
      } else {
        $dxcc = NULL;
      }

      // Store or find country name
      // dxcc has higher priority to be consistent with qso create and edit
      if (isset($dxcc[1])) {
        $country = ucwords(strtolower($dxcc[1]), "- (/");
      } else if (isset($record['country'])) {
        $country = $record['country'];
      }

      // RST recevied
      if (isset($record['rst_rcvd'])) {
        $rst_rx = $record['rst_rcvd'];
      } else {
        $rst_rx = "59";
      }

      // RST Sent
      if (isset($record['rst_sent'])) {
        $rst_tx = $record['rst_sent'];
      } else {
        $rst_tx = "59";
      }

      if (isset($record['cqz'])) {
        $cq_zone = $record['cqz'];
      } elseif (isset($dxcc[2])) {
        $cq_zone = $dxcc[2];
      } else {
        $cq_zone = NULL;
      }

      // Sanitise gridsquare input to make sure its a gridsquare
      if (isset($record['gridsquare'])) {
        $a_grids = explode(',', $record['gridsquare']);  // Split at , if there are junctions
        foreach ($a_grids as $singlegrid) {
          $singlegrid = strtoupper($singlegrid);
          if (strlen($singlegrid) == 4)  $singlegrid .= "LL";     // Only 4 Chars? Fill with center "LL" as only A-R allowed
          if (strlen($singlegrid) == 6)  $singlegrid .= "55";     // Only 6 Chars? Fill with center "55"
          if (strlen($singlegrid) == 8)  $singlegrid .= "LL";     // Only 8 Chars? Fill with center "LL" as only A-R allowed
          if (strlen($singlegrid) % 2 != 0) {  // Check if grid is structually valid
            $record['gridsquare'] = '';  // If not: Set to ''
          } else {
            if (!preg_match('/^[A-R]{2}[0-9]{2}[A-X]{2}[0-9]{2}[A-X]{2}$/', $singlegrid)) $record['gridsquare'] = '';
          }
        }
        $input_gridsquare = $record['gridsquare'];
      } else {
        $input_gridsquare = NULL;
      }

      // Sanitise vucc-gridsquare input to make sure its a gridsquare
      if (isset($record['vucc_grids'])) {
        $a_grids = explode(',', $record['vucc_grids']);  // Split at , if there are junctions
        foreach ($a_grids as $singlegrid) {
          $singlegrid = strtoupper(trim($singlegrid));
          if (strlen($singlegrid) == 4)  $singlegrid .= "LL";     // Only 4 Chars? Fill with center "LL" as only A-R allowed
          if (strlen($singlegrid) == 6)  $singlegrid .= "55";     // Only 6 Chars? Fill with center "55"
          if (strlen($singlegrid) == 8)  $singlegrid .= "LL";     // Only 8 Chars? Fill with center "LL" as only A-R allowed
          if (strlen($singlegrid) % 2 != 0) {  // Check if grid is structually valid
            $record['vucc_grids'] = '';  // If not: Set to ''
          } else {
            if (!preg_match('/^[A-R]{2}[0-9]{2}[A-X]{2}[0-9]{2}[A-X]{2}$/', $singlegrid)) $record['vucc_grids'] = '';
          }
        }
        $input_vucc_grids = preg_replace('/\s+/', '', $record['vucc_grids']);
      } else {
        $input_vucc_grids = NULL;
      }

      // Sanitise lat input to make sure its 11 chars
      if (isset($record['lat'])) {
        $input_lat = mb_strimwidth($record['lat'], 0, 11);
      } else {
        $input_lat = NULL;
      }

      // Sanitise lon input to make sure its 11 chars
      if (isset($record['lon'])) {
        $input_lon = mb_strimwidth($record['lon'], 0, 11);
      } else {
        $input_lon = NULL;
      }

      // Sanitise my_lat input to make sure its 11 chars
      if (isset($record['my_lat'])) {
        $input_my_lat = mb_strimwidth($record['my_lat'], 0, 11);
      } else {
        $input_my_lat = NULL;
      }

      // Sanitise my_lon input to make sure its 11 chars
      if (isset($record['my_lon'])) {
        $input_my_lon = mb_strimwidth($record['my_lon'], 0, 11);
      } else {
        $input_my_lon = NULL;
      }

      // Sanitise TX_POWER
      if (isset($record['tx_pwr'])) {
        $tx_pwr = filter_var($record['tx_pwr'], FILTER_VALIDATE_FLOAT);
      } else {
        $tx_pwr = NULL;
      }

      // Sanitise RX Power
      if (isset($record['rx_pwr'])) {
        // Check if RX_PWR is "K" which N1MM+ uses to indicate 1000W
        if ($record['rx_pwr'] == "K") {
          $rx_pwr = 1000;
        } elseif ($record['rx_pwr'] == "KW") {
          $rx_pwr = 1000;
        } else {
          if (isset($record['rx_pwr']) && is_numeric($record['rx_pwr'])) {
            $rx_pwr = $record['rx_pwr'];
          } else {
            $rx_pwr = null;
            $my_error .= "Error QSO: Date: " . $time_on . " Callsign: " . $record['call'] . " RX_PWR (" . $record['rx_pwr'] . ") is not a number<br>";
          }
        }
      } else {
        $rx_pwr = NULL;
      }

      if (isset($record['a_index']) && $record['a_index'] !== '') {
        $input_a_index = filter_var($record['a_index'], FILTER_SANITIZE_NUMBER_INT);
        if ($input_a_index === '' || $input_a_index === false) {
          $input_a_index = NULL;
        }
      } else {
        $input_a_index = NULL;
      }

      if (isset($record['age']) && $record['age'] !== '') {
        $input_age = filter_var($record['age'], FILTER_SANITIZE_NUMBER_INT);
        if ($input_age === '' || $input_age === false) {
          $input_age = NULL;
        }
      } else {
        $input_age = NULL;
      }

      if (isset($record['ant_az'])) {
        $input_ant_az = filter_var($record['ant_az'], FILTER_VALIDATE_FLOAT);
        $input_ant_az = fmod($input_ant_az, 360);
      } else {
        $input_ant_az = NULL;
      }

      if (isset($record['ant_el'])) {
        $input_ant_el = filter_var($record['ant_el'], FILTER_VALIDATE_FLOAT);
        $input_ant_el = fmod($input_ant_el, 90);
      } else {
        $input_ant_el = NULL;
      }

      if (isset($record['ant_path'])) {
        $input_ant_path = mb_strimwidth($record['ant_path'], 0, 1);
      } else {
        $input_ant_path = NULL;
      }

      /*
	  Validate QSL Fields
	 qslrdate, qslsdate
	 */

      if (isset($record['qslrdate'])) {
        if (validateADIFDate($record['qslrdate']) == true) {
          $input_qslrdate = $record['qslrdate'];
        } else {
          $input_qslrdate = NULL;
          $my_error .= "Error QSO: Date: " . $time_on . " Callsign: " . $record['call'] . " the qslrdate is invalid (YYYYMMDD): " . $record['qslrdate'] . "<br>";
        }
      } else {
        $input_qslrdate = NULL;
      }

      if (isset($record['qslsdate'])) {
        if (validateADIFDate($record['qslsdate']) == true) {
          $input_qslsdate = $record['qslsdate'];
        } else {
          $input_qslsdate = NULL;
          $my_error .= "Error QSO: Date: " . $time_on . " Callsign: " . $record['call'] . " the qslsdate is invalid (YYYYMMDD): " . $record['qslsdate'] . "<br>";
        }
      } else {
        $input_qslsdate = NULL;
      }

      if (isset($record['qsl_rcvd'])) {
        $input_qsl_rcvd = mb_strimwidth($record['qsl_rcvd'], 0, 1);
      } else {
        $input_qsl_rcvd = "N";
      }

      if (isset($record['qsl_rcvd_via'])) {
        $input_qsl_rcvd_via = mb_strimwidth($record['qsl_rcvd_via'], 0, 1);
      } else {
        $input_qsl_rcvd_via = "";
      }

      if (isset($record['qsl_sent'])) {
        $input_qsl_sent = mb_strimwidth($record['qsl_sent'], 0, 1);
      } else {
        $input_qsl_sent = "N";
      }

      if (isset($record['qsl_sent_via'])) {
        $input_qsl_sent_via = mb_strimwidth($record['qsl_sent_via'], 0, 1);
      } else {
        $input_qsl_sent_via = "";
      }

      // Validate Clublog-Fields
      if (isset($record['clublog_qso_upload_status'])) {
        $input_clublog_qsl_sent = mb_strimwidth($record['clublog_qso_upload_status'], 0, 1);
      } else if ($markClublog != NULL) {
        $input_clublog_qsl_sent = "Y";
      } else {
        $input_clublog_qsl_sent = NULL;
      }

      if (isset($record['clublog_qso_upload_date'])) {
        if (validateADIFDate($record['clublog_qso_upload_date']) == true) {
          $input_clublog_qslsdate = $record['clublog_qso_upload_date'];
        } else {
          $input_clublog_qslsdate = NULL;
          $my_error .= "Error QSO: Date: " . $time_on . " Callsign: " . $record['call'] . " the clublog_qso_upload_date is invalid (YYYYMMDD): " . $record['clublog_qso_upload_date'] . "<br>";
        }
      } else {
        $input_clublog_qslsdate = NULL;
      }

      /*
	  Validate LoTW Fields
	 */
      if (isset($record['lotw_qsl_rcvd'])) {
        $input_lotw_qsl_rcvd = mb_strimwidth($record['lotw_qsl_rcvd'], 0, 1);
      } else {
        $input_lotw_qsl_rcvd = NULL;
      }

      if (isset($record['lotw_qslrdate'])) {
        if (validateADIFDate($record['lotw_qslrdate']) == true) {
          $input_lotw_qslrdate = $record['lotw_qslrdate'];
        } else {
          $input_lotw_qslrdate = NULL;
          $my_error .= "Error QSO: Date: " . $time_on . " Callsign: " . $record['call'] . " the lotw_qslrdate is invalid (YYYYMMDD): " . $record['lotw_qslrdate'] . "<br>";
        }
      } else {
        $input_lotw_qslrdate = NULL;
      }

      if (isset($record['lotw_qsl_sent'])) {
        $input_lotw_qsl_sent = mb_strimwidth($record['lotw_qsl_sent'], 0, 1);
      } else if ($markLotw != NULL) {
        $input_lotw_qsl_sent = "Y";
      } else {
        $input_lotw_qsl_sent = NULL;
      }

      if (isset($record['lotw_qslsdate'])) {
        if (validateADIFDate($record['lotw_qslsdate']) == true) {
          $input_lotw_qslsdate = $record['lotw_qslsdate'];
        } else {
          $input_lotw_qslsdate = NULL;
          $my_error .= "Error QSO: Date: " . $time_on . " Callsign: " . $record['call'] . " the lotw_qslsdate is invalid (YYYYMMDD): " . $record['lotw_qslsdate'] . "<br>";
        }
      } else if ($markLotw != NULL) {
        $input_lotw_qslsdate = $date = date("Y-m-d H:i:s", strtotime("now"));
      } else {
        $input_lotw_qslsdate = NULL;
      }

      // Get active station_id from station profile if one hasn't been provided
      if ($station_id == "" || $station_id == "0") {
        $this->load->model('stations');
        $station_id = $this->stations->find_active();
      }


      if ($operatorName != false) {
        $operatorName = $this->session->userdata('user_callsign');
      } else {
        $operatorName = (!empty($record['operator'])) ? $record['operator'] : '';
      }

      // If user checked to mark QSOs as uploaded to QRZ or HRDLog Logbook, or else we try to find info in ADIF import.
      if ($markHrd != null) {
        $input_hrdlog_qso_upload_status = 'Y';
        $input_hrdlog_qso_upload_date = $date = date("Y-m-d H:i:s", strtotime("now"));
      } else {
        $input_hrdlog_qso_upload_date = (!empty($record['hrdlog_qso_upload_date'])) ? $record['hrdlog_qso_upload_date'] : null;
        $input_hrdlog_qso_upload_status = (!empty($record['hrdlog_qso_upload_status'])) ? $record['hrdlog_qso_upload_status'] : '';
      }

      if ($markQrz != null) {
        $input_qrzcom_qso_upload_status = 'Y';
        $input_qrzcom_qso_upload_date = $date = date("Y-m-d H:i:s", strtotime("now"));
      } else {
        $input_qrzcom_qso_upload_date = (!empty($record['qrzcom_qso_upload_date'])) ? $record['qrzcom_qso_upload_date'] : null;
        $input_qrzcom_qso_upload_status = (!empty($record['qrzcom_qso_upload_status'])) ? $record['qrzcom_qso_upload_status'] : '';
      }

      // Create array with QSO Data use ?:
      $data = array(
        'COL_A_INDEX' => $input_a_index,
        'COL_ADDRESS' => (!empty($record['address'])) ? $record['address'] : '',
        'COL_ADDRESS_INTL' => (!empty($record['address_intl'])) ? $record['address_intl'] : '',
        'COL_AGE' => $input_age,
        'COL_ANT_AZ' => $input_ant_az,
        'COL_ANT_EL' => $input_ant_el,
        'COL_ANT_PATH' => $input_ant_path,
        'COL_ARRL_SECT' => (!empty($record['arrl_sect'])) ? $record['arrl_sect'] : '',
        'COL_AWARD_GRANTED' => (!empty($record['award_granted'])) ? $record['award_granted'] : '',
        'COL_AWARD_SUBMITTED' => (!empty($record['award_submitted'])) ? $record['award_submitted'] : '',
        'COL_BAND' => $band,
        'COL_BAND_RX' => $band_rx,
        'COL_BIOGRAPHY' => (!empty($record['biography'])) ? $record['biography'] : '',
        'COL_CALL' => (!empty($record['call'])) ? strtoupper($record['call']) : '',
        'COL_CHECK' => (!empty($record['check'])) ? $record['check'] : '',
        'COL_CLASS' => (!empty($record['class'])) ? $record['class'] : '',
        'COL_CLUBLOG_QSO_UPLOAD_DATE' => $input_clublog_qslsdate,
        'COL_CLUBLOG_QSO_UPLOAD_STATUS' => $input_clublog_qsl_sent,
        'COL_CNTY' => $this->import_cnty($record),
        'COL_COMMENT' => (!empty($record['comment'])) ? $record['comment'] : '',
        'COL_COMMENT_INTL' => (!empty($record['comment_intl'])) ? $record['comment_intl'] : '',
        'COL_CONT' => (!empty($record['cont'])) ? $record['cont'] : '',
        'COL_CONTACTED_OP' => (!empty($record['contacted_op'])) ? $record['contacted_op'] : '',
        'COL_CONTEST_ID' => (!empty($record['contest_id'])) ? $record['contest_id'] : '',
        'COL_COUNTRY' => $country,
        'COL_COUNTRY_INTL' => (!empty($record['country_intl'])) ? $record['country_intl'] : '',
        'COL_CQZ' => $cq_zone,
        'COL_CREDIT_GRANTED' => (!empty($record['credit_granted'])) ? $record['credit_granted'] : '',
        'COL_CREDIT_SUBMITTED' => (!empty($record['credit_submitted'])) ? $record['credit_submitted'] : '',
        'COL_DARC_DOK' => (!empty($record['darc_dok'])) ? strtoupper($record['darc_dok']) : '',
        'COL_DISTANCE' => (!empty($record['distance'])) ? $record['distance'] : null,
        'COL_DXCC' => $dxcc[0],
        'COL_EMAIL' => (!empty($record['email'])) ? $record['email'] : '',
        'COL_EQ_CALL' => (!empty($record['eq_call'])) ? $record['eq_call'] : '',
        'COL_EQSL_QSL_RCVD' => (!empty($record['eqsl_qsl_rcvd'])) ? $record['eqsl_qsl_rcvd'] : null,
        'COL_EQSL_QSL_SENT' => (!empty($record['eqsl_qsl_sent'])) ? $record['eqsl_qsl_sent'] : null,
        'COL_EQSL_QSLRDATE' => (!empty($record['eqsl_qslrdate'])) ? $record['eqsl_qslrdate'] : null,
        'COL_EQSL_QSLSDATE' => (!empty($record['eqsl_qslsdate'])) ? $record['eqsl_qslsdate'] : null,
        'COL_EQSL_STATUS' => (!empty($record['eqsl_status'])) ? $record['eqsl_status'] : '',
        'COL_FISTS' => (!empty($record['fists'])) ? $record['fists'] : null,
        'COL_FISTS_CC' => (!empty($record['fists_cc'])) ? $record['fists_cc'] : null,
        'COL_FORCE_INIT' => (!empty($record['force_init'])) ? $record['force_init'] : null,
        'COL_FREQ' => $freq,
        'COL_FREQ_RX' => (!empty($record['freq_rx'])) ? $freqRX : null,
        'COL_GRIDSQUARE' => $input_gridsquare,
        'COL_HEADING' => (!empty($record['heading'])) ? $record['heading'] : null,
        'COL_HRDLOG_QSO_UPLOAD_DATE' => (!empty($record['hrdlog_qso_upload_date'])) ? $record['hrdlog_qso_upload_date'] : null,
        'COL_HRDLOG_QSO_UPLOAD_STATUS' => (!empty($record['hrdlog_qso_upload_status'])) ? $record['hrdlog_qso_upload_status'] : '',
        'COL_IOTA' => (!empty($record['iota'])) ? $record['iota'] : '',
        'COL_ITUZ' => (!empty($record['ituz'])) ? $record['ituz'] : null,
        'COL_K_INDEX' => (!empty($record['k_index'])) ? $record['k_index'] : null,
        'COL_LAT' => $input_lat,
        'COL_LON' => $input_lon,
        'COL_LOTW_QSL_RCVD' => $input_lotw_qsl_rcvd,
        'COL_LOTW_QSL_SENT' => $input_lotw_qsl_sent,
        'COL_LOTW_QSLRDATE' => $input_lotw_qslrdate,
        'COL_LOTW_QSLSDATE' => $input_lotw_qslsdate,
        'COL_LOTW_STATUS' => (!empty($record['lotw_status'])) ? $record['lotw_status'] : '',
        'COL_MAX_BURSTS' => (!empty($record['max_bursts'])) ? $record['max_bursts'] : null,
        'COL_MODE' => $input_mode,
        'COL_MS_SHOWER' => (!empty($record['ms_shower'])) ? $record['ms_shower'] : '',
        'COL_MY_ANTENNA' => (!empty($record['my_antenna'])) ? $record['my_antenna'] : '',
        'COL_MY_ANTENNA_INTL' => (!empty($record['my_antenna_intl'])) ? $record['my_antenna_intl'] : '',
        'COL_MY_CITY' => (!empty($record['my_city'])) ? $record['my_city'] : '',
        'COL_MY_CITY_INTL' => (!empty($record['my_city_intl'])) ? $record['my_city_intl'] : '',
        'COL_MY_CNTY' => (!empty($record['my_cnty'])) ? $record['my_cnty'] : '',
        'COL_MY_COUNTRY' => (!empty($record['my_country'])) ? $record['my_country'] : '',
        'COL_MY_COUNTRY_INTL' => (!empty($record['my_country_intl'])) ? $record['my_country_intl'] : null,
        'COL_MY_CQ_ZONE' => (!empty($record['my_dxcc'])) ? $record['my_dxcc'] : null,
        'COL_MY_DXCC' => (!empty($record['my_dxcc'])) ? $record['my_dxcc'] : null,
        'COL_MY_FISTS' => (!empty($record['my_fists'])) ? $record['my_fists'] : null,
        'COL_MY_GRIDSQUARE' => (!empty($record['my_gridsquare'])) ? $record['my_gridsquare'] : '',
        'COL_MY_IOTA' => (!empty($record['my_iota'])) ? $record['my_iota'] : '',
        'COL_MY_IOTA_ISLAND_ID' => (!empty($record['my_iota_island_id'])) ? $record['my_iota_island_id'] : '',
        'COL_MY_ITU_ZONE' => (!empty($record['my_itu_zone'])) ? $record['my_itu_zone'] : null,
        'COL_MY_LAT' => $input_my_lat,
        'COL_MY_LON' => $input_my_lon,
        'COL_MY_NAME' => (!empty($record['my_name'])) ? $record['my_name'] : '',
        'COL_MY_NAME_INTL' => (!empty($record['my_name_intl'])) ? $record['my_name_intl'] : '',
        'COL_MY_POSTAL_CODE' => (!empty($record['my_postal_code'])) ? $record['my_postal_code'] : '',
        'COL_MY_POSTCODE_INTL' => (!empty($record['my_postcode_intl'])) ? $record['my_postcode_intl'] : '',
        'COL_MY_RIG' => (!empty($record['my_rig'])) ? $record['my_rig'] : '',
        'COL_MY_RIG_INTL' => (!empty($record['my_rig_intl'])) ? $record['my_rig_intl'] : '',
        'COL_MY_SIG' => (!empty($record['my_sig'])) ? $record['my_sig'] : '',
        'COL_MY_SIG_INFO' => (!empty($record['my_sig_info'])) ? $record['my_sig_info'] : '',
        'COL_MY_SIG_INFO_INTL' => (!empty($record['my_sig_info_intl'])) ? $record['my_sig_info_intl'] : '',
        'COL_MY_SIG_INTL' => (!empty($record['my_sig_intl'])) ? $record['my_sig_intl'] : '',
        'COL_MY_SOTA_REF' => (!empty($record['my_sota_ref'])) ? $record['my_sota_ref'] : '',
        'COL_MY_WWFF_REF' => (!empty($record['my_wwff_ref'])) ? $record['my_wwff_ref'] : '',
        'COL_MY_POTA_REF' => (!empty($record['my_pota_ref'])) ? $record['my_pota_ref'] : '',
        'COL_MY_STATE' => (!empty($record['my_state'])) ? $record['my_state'] : '',
        'COL_MY_STREET' => (!empty($record['my_street'])) ? $record['my_street'] : '',
        'COL_MY_STREET_INTL' => (!empty($record['my_street_intl'])) ? $record['my_street_intl'] : '',
        'COL_MY_USACA_COUNTIES' => (!empty($record['my_usaca_counties'])) ? $record['my_usaca_counties'] : '',
        'COL_MY_VUCC_GRIDS' => (!empty($record['my_vucc_grids'])) ? $record['my_vucc_grids'] : '',
        'COL_NAME' => (!empty($record['name'])) ? $record['name'] : '',
        'COL_NAME_INTL' => (!empty($record['name_intl'])) ? $record['name_intl'] : '',
        'COL_NOTES' => (!empty($record['notes'])) ? $record['notes'] : '',
        'COL_NOTES_INTL' => (!empty($record['notes_intl'])) ? $record['notes_intl'] : '',
        'COL_NR_BURSTS' => (!empty($record['nr_bursts'])) ? $record['nr_bursts'] : null,
        'COL_NR_PINGS' => (!empty($record['nr_pings'])) ? $record['nr_pings'] : null,
        'COL_OPERATOR' => $operatorName,
        'COL_OWNER_CALLSIGN' => (!empty($record['owner_callsign'])) ? $record['owner_callsign'] : '',
        'COL_PFX' => (!empty($record['pfx'])) ? $record['pfx'] : '',
        'COL_PRECEDENCE' => (!empty($record['precedence'])) ? $record['precedence'] : '',
        'COL_PROP_MODE' => (!empty($record['prop_mode'])) ? $record['prop_mode'] : '',
        'COL_PUBLIC_KEY' => (!empty($record['public_key'])) ? $record['public_key'] : '',
        'COL_HRDLOG_QSO_UPLOAD_DATE' => $input_hrdlog_qso_upload_date,
        'COL_HRDLOG_QSO_UPLOAD_STATUS' => $input_hrdlog_qso_upload_status,
        'COL_QRZCOM_QSO_UPLOAD_DATE' => $input_qrzcom_qso_upload_date,
        'COL_QRZCOM_QSO_UPLOAD_STATUS' => $input_qrzcom_qso_upload_status,
        'COL_QSL_RCVD' => $input_qsl_rcvd,
        'COL_QSL_RCVD_VIA' => $input_qsl_rcvd_via,
        'COL_QSL_SENT' => $input_qsl_sent,
        'COL_QSL_SENT_VIA' => $input_qsl_sent_via,
        'COL_QSL_VIA' => (!empty($record['qsl_via'])) ? $record['qsl_via'] : '',
        'COL_QSLMSG' => (!empty($record['qslmsg'])) ? $record['qslmsg'] : '',
        'COL_QSLRDATE' => $input_qslrdate,
        'COL_QSLSDATE' => $input_qslsdate,
        'COL_QSO_COMPLETE' => (!empty($record['qso_complete'])) ? $record['qso_complete'] : '',
        'COL_QSO_DATE' => (!empty($record['qso_date'])) ? $record['qso_date'] : null,
        'COL_QSO_DATE_OFF' => (!empty($record['qso_date_off'])) ? $record['qso_date_off'] : null,
        'COL_QTH' => (!empty($record['qth'])) ? $record['qth'] : '',
        'COL_QTH_INTL' => (!empty($record['qth_intl'])) ? $record['qth_intl'] : '',
        'COL_REGION' => (!empty($record['region'])) ? $record['region'] : '',
        'COL_RIG' => (!empty($record['rig'])) ? $record['rig'] : '',
        'COL_RIG_INTL' => (!empty($record['rig_intl'])) ? $record['rig_intl'] : '',
        'COL_RST_RCVD' => $rst_rx,
        'COL_RST_SENT' => $rst_tx,
        'COL_RX_PWR' => $rx_pwr,
        'COL_SAT_MODE' => (!empty($record['sat_mode'])) ? $record['sat_mode'] : '',
        'COL_SAT_NAME' => (!empty($record['sat_name'])) ? $record['sat_name'] : '',
        'COL_SFI' => (!empty($record['sfi'])) ? $record['sfi'] : null,
        'COL_SIG' => (!empty($record['sig'])) ? $record['sig'] : '',
        'COL_SIG_INFO' => (!empty($record['sig_info'])) ? $record['sig_info'] : '',
        'COL_SIG_INFO_INTL' => (!empty($record['sig_info_intl'])) ? $record['sig_info_intl'] : '',
        'COL_SIG_INTL' => (!empty($record['sig_intl'])) ? $record['sig_intl'] : '',
        'COL_SILENT_KEY' => (!empty($record['silent_key'])) ? $record['silent_key'] : '',
        'COL_SKCC' => (!empty($record['skcc'])) ? $record['skcc'] : '',
        'COL_SOTA_REF' => (!empty($record['sota_ref'])) ? $record['sota_ref'] : '',
        'COL_WWFF_REF' => (!empty($record['wwff_ref'])) ? $record['wwff_ref'] : '',
        'COL_POTA_REF' => (!empty($record['pota_ref'])) ? $record['pota_ref'] : '',
        'COL_SRX' => (!empty($record['srx'])) ? (int)$record['srx'] : null,
        //convert to integer to make sure no invalid entries are imported
        'COL_SRX_STRING' => (!empty($record['srx_string'])) ? $record['srx_string'] : '',
        'COL_STATE' => (!empty($record['state'])) ? strtoupper($record['state']) : '',
        'COL_STATION_CALLSIGN' => (!empty($record['station_callsign'])) ? $record['station_callsign'] : '',
        //convert to integer to make sure no invalid entries are imported
        'COL_STX' => (!empty($record['stx'])) ? (int)$record['stx'] : null,
        'COL_STX_STRING' => (!empty($record['stx_string'])) ? $record['stx_string'] : '',
        'COL_SUBMODE' => $input_submode,
        'COL_SWL' => (!empty($record['swl'])) ? $record['swl'] : null,
        'COL_TEN_TEN' => (!empty($record['ten_ten'])) ? $record['ten_ten'] : null,
        'COL_TIME_ON' => $time_on,
        'COL_TIME_OFF' => $time_off,
        'COL_TX_PWR' => (!empty($tx_pwr)) ? $tx_pwr : null,
        'COL_UKSMG' => (!empty($record['uksmg'])) ? $record['uksmg'] : '',
        'COL_USACA_COUNTIES' => (!empty($record['usaca_counties'])) ? $record['usaca_counties'] : '',
        'COL_VUCC_GRIDS' => $input_vucc_grids,
        'COL_WEB' => (!empty($record['web'])) ? $record['web'] : ''
      );

      // Apply memoized station profile fields required for the QSO
      if ($station_id != "0" && !empty($station_ctx['station_row'])) {
        $data['station_id'] = $station_id;
        $row = $station_ctx['station_row'];

        if (strpos(trim($row['station_gridsquare']), ',') !== false) {
          $data['COL_MY_VUCC_GRIDS'] = strtoupper(trim($row['station_gridsquare']));
        } else {
          $data['COL_MY_GRIDSQUARE'] = strtoupper(trim($row['station_gridsquare']));
        }

        $data['COL_MY_CITY'] = trim($row['station_city']);
        $data['COL_MY_IOTA'] = strtoupper(trim($row['station_iota']));
        $data['COL_MY_SOTA_REF'] = strtoupper(trim($row['station_sota']));
        $data['COL_MY_WWFF_REF'] = strtoupper(trim($row['station_wwff']));
        $data['COL_MY_POTA_REF'] = $row['station_pota'] == null ? '' : $this->normalize_pota_refs($row['station_pota']);

        $data['COL_STATION_CALLSIGN'] = strtoupper(trim($row['station_callsign']));
        $data['COL_MY_DXCC'] = strtoupper(trim($row['station_dxcc']));
        $data['COL_MY_COUNTRY'] = strtoupper(trim($row['station_country']));
        $data['COL_MY_CNTY'] = strtoupper(trim($row['station_cnty']));
        $data['COL_MY_CQ_ZONE'] = strtoupper(trim($row['station_cq']));
        $data['COL_MY_ITU_ZONE'] = strtoupper(trim($row['station_itu']));
      }

      $this->ensure_qso_distance($data, $station_profile->station_gridsquare ?? null);

      // Save QSO (buffer into insert_batch() when bulk-importing without hooks)
      if (is_array($batch_rows)) {
        $batch_rows[] = $data;
        if (is_array($batch_seen) && $skipDuplicate == NULL) {
          $batch_key = strtoupper((string) ($record['call'] ?? '')) . '|' . substr($time_on, 0, 16) . '|' . strtoupper((string) $band) . '|' . strtoupper((string) $input_mode) . '|' . (string) $station_id . '|' . strtoupper((string) ($record['cnty'] ?? '')) . '|' . strtoupper((string) ($record['my_cnty'] ?? ''));
          $batch_seen[$batch_key] = true;
        }
      } else {
        $this->add_qso($data, $skipexport);
      }
    } else {
      $my_error .= "Date/Time: " . $time_on . " Callsign: " . $record['call'] . " Band: " . $band . "  Duplicate<br>";
    }

    return $my_error;
  }

  private function dcl_dok_cell_html($dok)
  {
    $dok = (string) $dok;
    if ($dok === '') {
      return 'n/a';
    }
    if (preg_match('/^[A-Y]\d{2}$/', $dok)) {
      $safe = htmlspecialchars($dok, ENT_QUOTES, 'UTF-8');
      return '<a href="https://www.darc.de/' . $safe . '" target="_blank">' . $safe . '</a>';
    }
    if (preg_match('/^Z\d{2}$/', $dok)) {
      $safe = htmlspecialchars($dok, ENT_QUOTES, 'UTF-8');
      return '<a href="https://' . $safe . '.vfdb.org" target="_blank">' . $safe . '</a>';
    }
    return htmlspecialchars($dok, ENT_QUOTES, 'UTF-8');
  }

  function update_dok($record, $ignoreAmbiguous, $onlyConfirmed, $overwriteDok)
  {
    $this->load->model('logbooks_model');
    $custom_date_format = $this->session->userdata('user_date_format');
    $logbooks_locations_array = $this->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    if (isset($record['call'])) {
      $call = strtoupper($record['call']);
    } else {
      return array(3, 'Callsign not found');
    }

    // Join date+time
    $time_on = date('Y-m-d', strtotime($record['qso_date'])) . " " . date('H:i', strtotime($record['time_on']));

    // Store Band
    if (isset($record['band'])) {
      $band = strtolower($record['band']);
    } else {
      if (isset($record['freq'])) {
        if ($record['freq'] != "0") {
          $band = $this->frequency->GetBand($record['freq']);
        }
      }
    }

    if (isset($record['mode'])) {
      $mode = $record['mode'];
    } else {
      $mode = '';
    }

    if (isset($record['darc_dok'])) {
      $darc_dok = $record['darc_dok'];
    } else {
      $darc_dok = '';
    }

    if ($darc_dok != '') {
      $this->db->select('COL_PRIMARY_KEY, COL_DARC_DOK');
      $this->db->where('COL_CALL', $call);
      $this->db->like('COL_TIME_ON', $time_on, 'after');
      $this->db->where('COL_BAND', $band);
      $this->db->where('COL_MODE', $mode);
      $this->db->where_in('station_id', $logbooks_locations_array);
      $check = $this->db->get($this->config->item('table_name'));
      if ($check->num_rows() != 1) {
        if ($ignoreAmbiguous == '1') {
          return array();
        } else {
          return array(2, $result['message'] = "<tr><td>" . date($custom_date_format, strtotime($record['qso_date'])) . "</td><td>" . date('H:i', strtotime($record['time_on'])) . "</td><td>" . qso_callsign_html($call) . "</td><td>" . html_escape((string) ($band ?? '')) . "</td><td>" . html_escape((string) $mode) . "</td><td></td><td>" . $this->dcl_dok_cell_html($darc_dok) . "</td><td>" . lang('dcl_no_match') . "</td></tr>");
        }
      } else {
        $dcl_qsl_status = '';
        switch ($record['app_dcl_status']) {
          case 'c':
            $dcl_qsl_status = lang('dcl_qsl_status_c');
            break;
          case 'm':
          case 'n':
          case 'o':
            $dcl_qsl_status = lang('dcl_qsl_status_mno');
            break;
          case 'i':
            $dcl_qsl_status = lang('dcl_qsl_status_i');
            break;
          case 'w':
            $dcl_qsl_status = lang('dcl_qsl_status_w');
            break;
          case 'x':
            $dcl_qsl_status = lang('dcl_qsl_status_x');
            break;
          default:
            $dcl_qsl_status = lang('dcl_qsl_status_unknown');
        }
        if ($check->row()->COL_DARC_DOK != $darc_dok) {
          $dcl_cnfm = array('c', 'm', 'n', 'o', 'i');
          // Ref https://confluence.darc.de/pages/viewpage.action?pageId=21037270
          if ($onlyConfirmed == '1') {
            if (in_array($record['app_dcl_status'], $dcl_cnfm)) {
              if ($check->row()->COL_DARC_DOK == '' || $overwriteDok == '1') {
                $this->set_dok($check->row()->COL_PRIMARY_KEY, $darc_dok);
                return array(0, '');
              } else {
                return array(1, $result['message'] = "<tr><td>" . date($custom_date_format, strtotime($record['qso_date'])) . "</td><td>" . date('H:i', strtotime($record['time_on'])) . "</td><td><a id=\"edit_qso\" href=\"javascript:displayQso(" . $check->row()->COL_PRIMARY_KEY . ")\">" . qso_callsign_html($call) . "</a></td><td>" . html_escape((string) ($band ?? '')) . "</td><td>" . html_escape((string) $mode) . "</td><td>" . $this->dcl_dok_cell_html($check->row()->COL_DARC_DOK) . "</td><td>" . $this->dcl_dok_cell_html($darc_dok) . "</td><td>" . $dcl_qsl_status . "</td></tr>");
              }
            } else {
              return array(1, $result['message'] = "<tr><td>" . date($custom_date_format, strtotime($record['qso_date'])) . "</td><td>" . date('H:i', strtotime($record['time_on'])) . "</td><td><a id=\"edit_qso\" href=\"javascript:displayQso(" . $check->row()->COL_PRIMARY_KEY . ")\">" . qso_callsign_html($call) . "</a></td><td>" . html_escape((string) ($band ?? '')) . "</td><td>" . html_escape((string) $mode) . "</td><td>" . $this->dcl_dok_cell_html($check->row()->COL_DARC_DOK) . "</td><td>" . $this->dcl_dok_cell_html($darc_dok) . "</td><td>" . $dcl_qsl_status . "</td></tr>");
            }
          } else {
            if ($check->row()->COL_DARC_DOK == '' || $overwriteDok == '1') {
              $this->set_dok($check->row()->COL_PRIMARY_KEY, $darc_dok);
              return array(0, '');
            } else {
              return array(1, $result['message'] = "<tr><td>" . date($custom_date_format, strtotime($record['qso_date'])) . "</td><td>" . date('H:i', strtotime($record['time_on'])) . "</td><td><a id=\"edit_qso\" href=\"javascript:displayQso(" . $check->row()->COL_PRIMARY_KEY . ")\">" . qso_callsign_html($call) . "</a></td><td>" . html_escape((string) ($band ?? '')) . "</td><td>" . html_escape((string) $mode) . "</td><td>" . $this->dcl_dok_cell_html($check->row()->COL_DARC_DOK) . "</td><td>" . $this->dcl_dok_cell_html($darc_dok) . "</td><td>" . $dcl_qsl_status . "</td></tr>");
            }
          }
        }
      }
    }
  }

  function set_dok($key, $dok)
  {
    $data = array(
      'COL_DARC_DOK' => $dok,
    );

    $this->db->where(array('COL_PRIMARY_KEY' => $key));
    $this->db->update($this->config->item('table_name'), $data);
    return;
  }

  function get_main_mode_from_mode($mode)
  {
    $main = $this->get_main_mode_if_submode($mode);
    return ($main === null ? $mode : $main);
  }

  function get_main_mode_if_submode($mode)
  {
    $cache_key = (string) $mode;
    if (array_key_exists($cache_key, $this->submode_cache)) {
      return $this->submode_cache[$cache_key];
    }

    $this->db->select('mode');
    $this->db->where('submode', $mode);
    $this->db->limit(1);

    $query = $this->db->get('adif_modes');
    $result = ($query->num_rows() > 0) ? $query->row_array()['mode'] : null;
    $this->submode_cache[$cache_key] = $result;
    return $result;
  }
 
  /*
     * Check the dxxc_prefixes table and return (dxcc, country)
     */
  public function check_dxcc_table($call, $date)
  {
    $cache_key = strtoupper((string) $call) . '|' . substr((string) $date, 0, 10);
    if (array_key_exists($cache_key, $this->dxcc_lookup_cache)) {
      return $this->dxcc_lookup_cache[$cache_key];
    }

    $result = $this->check_dxcc_table_uncached($call, $date);
    if (count($this->dxcc_lookup_cache) >= 10000) {
      $this->dxcc_lookup_cache = array();
    }
    $this->dxcc_lookup_cache[$cache_key] = $result;
    return $result;
  }

  private function check_dxcc_table_uncached($call, $date)
  {

    $csadditions = '/^P$|^R$|^A$|^M$|^B$/';

    $dxcc_exceptions = $this->db->select('`entity`, `adif`, `cqz`, `cont`,`lat`,`long`')
      ->where('call', $call)
      ->where('(start <= ', $date)
      ->or_where('start is null)', NULL, false)
      ->where('(end >= ', $date)
      ->or_where('end is null)', NULL, false)
      ->get('dxcc_exceptions');

    if ($dxcc_exceptions->num_rows() > 0) {
      $row = $dxcc_exceptions->row_array();
      return array($row['adif'], $row['entity'], $row['cqz'], $row['cont'], $row['lat'], $row['long']);
    }
    if (preg_match('/(^KG4)[A-Z09]{3}/', $call)) {      // KG4/ and KG4 5 char calls are Guantanamo Bay. If 4 or 6 char, it is USA
      $call = "K";
    } elseif (preg_match('/(^OH\/)|(\/OH[1-9]?$)/', $call)) {   # non-Aland prefix!
      $call = "OH";                                             # make callsign OH = finland
    } elseif (preg_match('/(^CX\/)|(\/CX[1-9]?$)/', $call)) {   # non-Antarctica prefix!
      $call = "CX";                                             # make callsign CX = Uruguay
    } elseif (preg_match('/(^3D2R)|(^3D2.+\/R)/', $call)) {     # seems to be from Rotuma
      $call = "3D2/R";                                          # will match with Rotuma
    } elseif (preg_match('/^3D2C/', $call)) {                   # seems to be from Conway Reef
      $call = "3D2/C";                                          # will match with Conway
    } elseif (preg_match('/(^LZ\/)|(\/LZ[1-9]?$)/', $call)) {   # LZ/ is LZ0 by DXCC but this is VP8h
      $call = "LZ";
    } elseif (preg_match('/(^KG4)[A-Z09]{2}/', $call)) {
      $call = "KG4";
    } elseif (preg_match('/(^KG4)[A-Z09]{1}/', $call)) {
      $call = "K";
    } elseif (preg_match('/\w\/\w/', $call)) {
      if (preg_match_all('/^((\d|[A-Z])+\/)?((\d|[A-Z]){3,})(\/(\d|[A-Z])+)?(\/(\d|[A-Z])+)?$/', $call, $matches)) {
        $prefix = $matches[1][0];
        $callsign = $matches[3][0];
        $suffix = $matches[5][0];
        if ($prefix) {
          $prefix = substr($prefix, 0, -1); # Remove the / at the end
        }
        if ($suffix) {
          $suffix = substr($suffix, 1); # Remove the / at the beginning
        };
        if (preg_match($csadditions, $suffix)) {
          if ($prefix) {
            $call = $prefix;
          } else {
            $call = $callsign;
          }
        } else {
          $result = $this->wpx($call, 1);                       # use the wpx prefix instead
          if ($result == '') {
            $row['adif'] = 0;
            $row['entity'] = '- NONE -';
            $row['cqz'] = 0;
            $row['cont'] = '';
            return array($row['adif'], $row['entity'], $row['cqz'], $row['cont']);
          } else {
            $call = $result . "AA";
          }
        }
      }
    }

    $len = strlen($call);

    // Query all candidate prefixes in a single round-trip, preferring the longest match
    if ($len > 0) {
      $prefixes = array();
      for ($i = $len; $i > 0; $i--) {
        $prefixes[] = substr($call, 0, $i);
      }

      $dxcc_result = $this->db->select('`call`, `entity`, `adif`, `cqz`, `cont`,`lat`,`long`')
        ->where_in('call', $prefixes)
        ->group_start()
          ->where('start <=', $date)
          ->or_where('start IS NULL', NULL, false)
        ->group_end()
        ->group_start()
          ->where('end >=', $date)
          ->or_where('end IS NULL', NULL, false)
        ->group_end()
        ->order_by('CHAR_LENGTH(`call`)', 'DESC', false)
        ->limit(1)
        ->get('dxcc_prefixes');

      if ($dxcc_result->num_rows() > 0) {
        $row = $dxcc_result->row_array();
        return array($row['adif'], $row['entity'], $row['cqz'], $row['cont'], $row['lat'], $row['long']);
      }
    }

    return array("Not Found", "Not Found");
  }

  public function dxcc_lookup($call, $date)
  {

    $csadditions = '/^P$|^R$|^A$|^M$|^B$/';

    $dxcc_exceptions = $this->db->select('`entity`, `adif`, `cqz`')
      ->where('call', $call)
      ->where('(start <= ', $date)
      ->or_where('start is null)', NULL, false)
      ->where('(end >= ', $date)
      ->or_where('end is null)', NULL, false)
      ->get('dxcc_exceptions');

    if ($dxcc_exceptions->num_rows() > 0) {
      $row = $dxcc_exceptions->row_array();
      return $row;
    } else {

      if (preg_match('/(^KG4)[A-Z09]{3}/', $call)) {       // KG4/ and KG4 5 char calls are Guantanamo Bay. If 4 or 6 char, it is USA
        $call = "K";
      } elseif (preg_match('/(^OH\/)|(\/OH[1-9]?$)/', $call)) {   # non-Aland prefix!
        $call = "OH";                                             # make callsign OH = finland
      } elseif (preg_match('/(^CX\/)|(\/CX[1-9]?$)/', $call)) {   # non-Antarctica prefix!
        $call = "CX";                                             # make callsign CX = Uruguay
      } elseif (preg_match('/(^3D2R)|(^3D2.+\/R)/', $call)) {     # seems to be from Rotuma
        $call = "3D2/R";                                          # will match with Rotuma
      } elseif (preg_match('/^3D2C/', $call)) {                   # seems to be from Conway Reef
        $call = "3D2/C";                                          # will match with Conway
      } elseif (preg_match('/(^LZ\/)|(\/LZ[1-9]?$)/', $call)) {   # LZ/ is LZ0 by DXCC but this is VP8h
        $call = "LZ";
      } elseif (preg_match('/(^KG4)[A-Z09]{2}/', $call)) {
        $call = "KG4";
      } elseif (preg_match('/(^KG4)[A-Z09]{1}/', $call)) {
        $call = "K";
      } elseif (preg_match('/\w\/\w/', $call)) {
        if (preg_match_all('/^((\d|[A-Z])+\/)?((\d|[A-Z]){3,})(\/(\d|[A-Z])+)?(\/(\d|[A-Z])+)?$/', $call, $matches)) {
          $prefix = $matches[1][0];
          $callsign = $matches[3][0];
          $suffix = $matches[5][0];
          if ($prefix) {
            $prefix = substr($prefix, 0, -1); # Remove the / at the end
          }
          if ($suffix) {
            $suffix = substr($suffix, 1); # Remove the / at the beginning
          };
          if (preg_match($csadditions, $suffix)) {
            if ($prefix) {
              $call = $prefix;
            } else {
              $call = $callsign;
            }
          } else {
            $result = $this->wpx($call, 1);                       # use the wpx prefix instead
            if ($result == '') {
              $row['adif'] = 0;
              $row['entity'] = '- NONE -';
              $row['cqz'] = 0;
              $row['long'] = '0';
              $row['lat'] = '0';
              return $row;
            } else {
              $call = $result . "AA";
            }
          }
        }
      }

      $len = strlen($call);

      // Query all candidate prefixes in a single round-trip, preferring the longest match
      if ($len > 0) {
        $prefixes = array();
        for ($i = $len; $i > 0; $i--) {
          $prefixes[] = substr($call, 0, $i);
        }

        $dxcc_result = $this->db->select('*')
          ->where_in('call', $prefixes)
          ->group_start()
            ->where('start <=', $date)
            ->or_where('start IS NULL', NULL, false)
          ->group_end()
          ->group_start()
            ->where('end >=', $date)
            ->or_where('end IS NULL', NULL, false)
          ->group_end()
          ->order_by('CHAR_LENGTH(`call`)', 'DESC', false)
          ->limit(1)
          ->get('dxcc_prefixes');

        if ($dxcc_result->num_rows() > 0) {
          $row = $dxcc_result->row_array();
          return $row;
        }
      }
    }

    return array("Not Found", "Not Found");
  }

  function wpx($testcall, $i)
  {
    $prefix = '';
    $a = '';
    $b = '';
    $c = '';

    $lidadditions = '/^QRP$|^LGT$/';
    $csadditions = '/^P$|^R$|^A$|^M$|^LH$|^B$/';
    $noneadditions = '/^MM$|^AM$/';

    # First check if the call is in the proper format, A/B/C where A and C
    # are optional (prefix of guest country and P, MM, AM etc) and B is the
    # callsign. Only letters, figures and "/" is accepted, no further check if the
    # callsign "makes sense".
    # 23.Apr.06: Added another "/X" to the regex, for calls like RV0AL/0/P
    # as used by RDA-DXpeditions....

    if (preg_match_all('/^((\d|[A-Z])+\/)?((\d|[A-Z]){3,})(\/(\d|[A-Z])+)?(\/(\d|[A-Z])+)?$/', $testcall, $matches)) {

      # Now $1 holds A (incl /), $3 holds the callsign B and $5 has C
      # We save them to $a, $b and $c respectively to ensure they won't get
      # lost in further Regex evaluations.
      $a = $matches[1][0];
      $b = $matches[3][0];
      $c = $matches[5][0];

      if ($a) {
        $a = substr($a, 0, -1); # Remove the / at the end
      }
      if ($c) {
        $c = substr($c, 1); # Remove the / at the beginning
      };

      # In some cases when there is no part A but B and C, and C is longer than 2
      # letters, it happens that $a and $b get the values that $b and $c should
      # have. This often happens with liddish callsign-additions like /QRP and
      # /LGT, but also with calls like DJ1YFK/KP5. ~/.yfklog has a line called
      # "lidadditions", which has QRP and LGT as defaults. This sorts out half of
      # the problem, but not calls like DJ1YFK/KH5. This is tested in a second
      # try: $a looks like a call (.\d[A-Z]) and $b doesn't (.\d), they are
      # swapped. This still does not properly handle calls like DJ1YFK/KH7K where
      # only the OP's experience says that it's DJ1YFK on KH7K.

      if (!$c && $a && $b) {                          # $a and $b exist, no $c
        if (preg_match($lidadditions, $b)) {        # check if $b is a lid-addition
          $b = $a;
          $a = null;                              # $a goes to $b, delete lid-add
        } elseif ((preg_match('/\d[A-Z]+$/', $a)) && (preg_match('/\d$/', $b))) {   # check for call in $a
          $temp = $b;
          $b = $a;
          $a = $temp;
        }
      }

      # *** Added later ***  The check didn't make sure that the callsign
      # contains a letter. there are letter-only callsigns like RAEM, but not
      # figure-only calls.

      if (preg_match('/^[0-9]+$/', $b)) {            # Callsign only consists of numbers. Bad!
        return null;            # exit, undef
      }

      # Depending on these values we have to determine the prefix.
      # Following cases are possible:
      #
      # 1.    $a and $c undef --> only callsign, subcases
      # 1.1   $b contains a number -> everything from start to number
      # 1.2   $b contains no number -> first two letters plus 0
      # 2.    $a undef, subcases:
      # 2.1   $c is only a number -> $a with changed number
      # 2.2   $c is /P,/M,/MM,/AM -> 1.
      # 2.3   $c is something else and will be interpreted as a Prefix
      # 3.    $a is defined, will be taken as PFX, regardless of $c

      if (($a == null) && ($c == null)) {                     # Case 1
        if (preg_match('/\d/', $b)) {                       # Case 1.1, contains number
          preg_match('/(.+\d)[A-Z]*/', $b, $matches);     # Prefix is all but the last
          $prefix = $matches[1];                          # Letters
        } else {                                            # Case 1.2, no number
          $prefix = substr($b, 0, 2) . "0";               # first two + 0
        }
      } elseif (($a == null) && (isset($c))) {                # Case 2, CALL/X
        if (preg_match('/^(\d)/', $c)) {                    # Case 2.1, number
          preg_match('/(.+\d)[A-Z]*/', $b, $matches);     # regular Prefix in $1
          # Here we need to find out how many digits there are in the
          # prefix, because for example A45XR/0 is A40. If there are 2
          # numbers, the first is not deleted. If course in exotic cases
          # like N66A/7 -> N7 this brings the wrong result of N67, but I
          # think that's rather irrelevant cos such calls rarely appear
          # and if they do, it's very unlikely for them to have a number
          # attached.   You can still edit it by hand anyway..
          if (preg_match('/^([A-Z]\d)\d$/', $matches[1])) {        # e.g. A45   $c = 0
            $prefix = $matches[1] . $c;  # ->   A40
          } else {                         # Otherwise cut all numbers
            preg_match('/(.*[A-Z])\d+/', $matches[1], $match); # Prefix w/o number in $1
            $prefix = $match[1] . $c; # Add attached number
          }
        } elseif (preg_match($csadditions, $c)) {
          preg_match('/(.+\d)[A-Z]*/', $b, $matches);     # Known attachment -> like Case 1.1
          $prefix = $matches[1];
        } elseif (preg_match($noneadditions, $c)) {
          return '';
        } elseif (preg_match('/^\d\d+$/', $c)) {            # more than 2 numbers -> ignore
          preg_match('/(.+\d)[A-Z]* /', $b, $matches);    # see above
          $prefix = $matches[1][0];
        } else {                                            # Must be a Prefix!
          if (preg_match('/\d$/', $c)) {                  # ends in number -> good prefix
            $prefix = $c;
          } else {                                        # Add Zero at the end
            $prefix = $c . "0";
          }
        }
      } elseif (($a) && (preg_match($noneadditions, $c))) {                # Case 2.1, X/CALL/X ie TF/DL2NWK/MM - DXCC none
        return '';
      } elseif ($a) {
        # $a contains the prefix we want
        if (preg_match('/\d$/', $a)) {                      # ends in number -> good prefix
          $prefix = $a;
        } else {                                            # add zero if no number
          $prefix = $a . "0";
        }
      }
      # In very rare cases (right now I can only think of KH5K and KH7K and FRxG/T
      # etc), the prefix is wrong, for example KH5K/DJ1YFK would be KH5K0. In this
      # case, the superfluous part will be cropped. Since this, however, changes the
      # DXCC of the prefix, this will NOT happen when invoked from with an
      # extra parameter $_[1]; this will happen when invoking it from &dxcc.

      if (preg_match('/(\w+\d)[A-Z]+\d/', $prefix, $matches) && $i == null) {
        $prefix = $matches[1][0];
      }
      return $prefix;
    } else {
      return '';
    }
  }

  public function get_entity($dxcc)
  {
    $cache_key = (string) $dxcc;
    if (array_key_exists($cache_key, $this->dxcc_entity_cache)) {
      return $this->dxcc_entity_cache[$cache_key];
    }

    $sql = "SELECT name, cqz, lat, `long` FROM dxcc_entities WHERE adif = ?";
    $query = $this->db->query($sql, array($dxcc));

    $result = ($query->num_rows() > 0) ? $query->row_array() : '';
    $this->dxcc_entity_cache[$cache_key] = $result;
    return $result;
  }

  /*
     * Same as check_dxcc_table, but the functionality is in
     * a stored procedure which we call.
     * Callsign/date are validated and bound — never concatenated into SQL.
     */
  public function check_dxcc_stored_proc($call, $date)
  {
    $call = strtoupper(trim((string) $call));
    if ($call === '' || !preg_match('/^[A-Z0-9\/]{1,32}$/', $call)) {
      return array('country' => '', 'adif' => 0, 'cqz' => 0);
    }

    $date = trim((string) $date);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
      $date = date('Y-m-d');
    }

    $this->db->query('CALL find_country(?, ?, @country, @adif, @cqz)', array($call, $date));
    $res = $this->db->query('SELECT @country AS country, @adif AS adif, @cqz AS cqz');
    if ($res === false || $res->num_rows() === 0) {
      return array('country' => '', 'adif' => 0, 'cqz' => 0);
    }

    // Should only be one result.
    // NOTE: might cause unexpected data if there's an
    // error with clublog.org data.
    return $res->row_array();
  }

  public function check_missing_dxcc_id($all)
  {
    // get all records with no COL_DXCC
    $this->db->select("COL_PRIMARY_KEY, COL_CALL, COL_TIME_ON, COL_TIME_OFF");

    // check which to update - records with no dxcc or all records
    if (!$all) {
      $this->db->where("COL_DXCC is NULL");
    }

    $r = $this->db->get($this->config->item('table_name'));

    $count = 0;
    $this->db->trans_start();
    //query dxcc_prefixes - use batch update for better performance
    if ($r->num_rows() > 0) {
      $batch_data = [];
      foreach ($r->result_array() as $row) {
        $qso_date = $row['COL_TIME_OFF'] == '' ? $row['COL_TIME_ON'] : $row['COL_TIME_OFF'];
        $qso_date = date("Y-m-d", strtotime($qso_date));

        // Manual call
        $d = $this->check_dxcc_table($row['COL_CALL'], $qso_date);

        // Stored procedure call
        //$d = $this->check_dxcc_stored_proc($row["COL_CALL"], $qso_date);

        if ($d[0] != 'Not Found') {
          $batch_data[] = [
            'COL_PRIMARY_KEY' => $row['COL_PRIMARY_KEY'],
            'COL_COUNTRY' => ucwords(strtolower($d[1]), "- (/"),
            'COL_DXCC' => $d[0]
          ];
          printf("Updating %s to %s and %s\n<br/>", $row['COL_PRIMARY_KEY'], ucwords(strtolower($d[1]), "- (/"), $d[0]);
          $count++;
        }
      }
      
      // Batch update all rows at once instead of individual queries
      if (!empty($batch_data)) {
        $this->db->update_batch($this->config->item('table_name'), $batch_data, 'COL_PRIMARY_KEY');
      }
    }
    $this->db->trans_complete();

    print("$count updated\n");
  }

  public function check_missing_continent()
  {
    // get all records with no COL_CONT
    $this->db->trans_start();
    $sql = "UPDATE " . $this->config->item('table_name') . " JOIN dxcc_entities ON " . $this->config->item('table_name') . ".col_dxcc = dxcc_entities.adif SET col_cont = dxcc_entities.cont WHERE COALESCE(" . $this->config->item('table_name') . ".col_cont, '') = ''";

    $query = $this->db->query($sql);
    print($this->db->affected_rows() . " updated\n");
    $this->db->trans_complete();
  }

  public function check_missing_grid_id($all)
  {
    // get all records with no COL_GRIDSQUARE
    $this->db->select("COL_PRIMARY_KEY, COL_CALL, COL_TIME_ON, COL_TIME_OFF");

    $this->db->where("(COL_GRIDSQUARE is NULL or COL_GRIDSQUARE = '') AND (COL_VUCC_GRIDS is NULL or COL_VUCC_GRIDS = '')");

    $r = $this->db->get($this->config->item('table_name'));

    $count = 0;
    $this->db->trans_start();
    if ($r->num_rows() > 0) {
      foreach ($r->result_array() as $row) {
        $callsign = $row['COL_CALL'];
        if ($this->session->userdata('callbook_type') == "QRZ") {
          // Lookup using QRZ
          $this->load->library('qrz');

          // Load the encryption library
          $this->load->library('encryption');

          // Decrypt the password
          $decrypted_password = $this->encryption->decrypt($this->session->userdata('callbook_password'));

          if (!$this->session->userdata('qrz_session_key')) {
            $qrz_session_key = $this->qrz->session($this->session->userdata('callbook_username'), $decrypted_password);
            $this->session->set_userdata('qrz_session_key', $qrz_session_key);
          }

          $callbook = $this->qrz->search($callsign, $this->session->userdata('qrz_session_key'));
        }

        if ($this->session->userdata('callbook_type') == "HamQTH") {
          // Load the HamQTH library
          $this->load->library('hamqth');

          // Load the encryption library
          $this->load->library('encryption');

          // Decrypt the password
          $decrypted_password = $this->encryption->decrypt($this->session->userdata('callbook_password'));

          if (!$this->session->userdata('hamqth_session_key')) {
            $hamqth_session_key = $this->hamqth->session($this->session->userdata('callbook_username'), $decrypted_password);
            $this->session->set_userdata('hamqth_session_key', $hamqth_session_key);
          }

          $callbook = $this->hamqth->search($callsign, $this->session->userdata('hamqth_session_key'));

          // If HamQTH session has expired, start a new session and retry the search.
          if ($callbook['error'] == "Session does not exist or expired") {
            $hamqth_session_key = $this->hamqth->session($this->config->item('hamqth_username'), $this->config->item('hamqth_password'));
            $this->session->set_userdata('hamqth_session_key', $hamqth_session_key);
            $callbook = $this->hamqth->search($callsign, $this->session->userdata('hamqth_session_key'));
          }
        }
        if (isset($callbook)) {
          if (isset($callbook['error'])) {
            printf("Error: " . $callbook['error'] . "<br />");
          } else {
            $return['callsign_qra'] = $callbook['gridsquare'];
            if ($return['callsign_qra'] != '') {
              $sql = sprintf(
                "update %s set COL_GRIDSQUARE = '%s' where COL_PRIMARY_KEY=%d",
                $this->config->item('table_name'),
                $return['callsign_qra'],
                $row['COL_PRIMARY_KEY']
              );
              $this->db->query($sql);
              printf("Updating %s to %s\n<br/>", $row['COL_PRIMARY_KEY'], $return['callsign_qra']);
              $count++;
            }
          }
        }
      }
    }
    $this->db->trans_complete();

    print("$count updated\n");
  }

  public function update_distances()
  {
    $this->db->select("COL_PRIMARY_KEY, COL_GRIDSQUARE, COL_VUCC_GRIDS, station_gridsquare");
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->where("((COL_DISTANCE is NULL) or (COL_DISTANCE = 0))");
    $this->db->where("((COL_GRIDSQUARE is NOT NULL AND COL_GRIDSQUARE != '') OR (COL_VUCC_GRIDS is NOT NULL AND COL_VUCC_GRIDS != ''))", null, false);
    $this->db->trans_start();
    $query = $this->db->get($this->config->item('table_name'));

    $count = 0;
    if ($query->num_rows() > 0) {
      print("Affected QSOs: " . $this->db->affected_rows() . " <br />");
      $this->load->library('Qra');
      foreach ($query->result() as $row) {
        $their_grid = !empty($row->COL_GRIDSQUARE) ? $row->COL_GRIDSQUARE : $row->COL_VUCC_GRIDS;
        if (empty($their_grid) || $their_grid == $row->station_gridsquare) {
          continue;
        }
        $distance = $this->qra->distance($row->station_gridsquare, $their_grid, 'K');
        if ($distance <= 0) {
          continue;
        }
        $data = array(
          'COL_DISTANCE' => $distance,
        );

        $this->db->where(array('COL_PRIMARY_KEY' => $row->COL_PRIMARY_KEY));
        $this->db->update($this->config->item('table_name'), $data);
        $count++;
      }
      print("QSOs updated: " . $count);
    } else {
      print "No QSOs affected.";
    }
    $this->db->trans_complete();
  }

  /**
   * Fill COL_DISTANCE from gridsquares when it was not supplied (ADIF DISTANCE is km).
   */
  public function ensure_qso_distance(&$data, $station_gridsquare = null)
  {
    $existing = $data['COL_DISTANCE'] ?? null;
    if ($existing !== null && $existing !== '' && (float)$existing > 0) {
      return;
    }

    $their = trim((string)($data['COL_GRIDSQUARE'] ?? ''));
    if ($their === '') {
      $their = trim((string)($data['COL_VUCC_GRIDS'] ?? ''));
    }

    $mine = trim((string)($station_gridsquare ?? ''));
    if ($mine === '') {
      $mine = trim((string)($data['COL_MY_GRIDSQUARE'] ?? ''));
    }
    if ($mine === '') {
      $mine = trim((string)($data['COL_MY_VUCC_GRIDS'] ?? ''));
    }

    if ($mine === '' || $their === '' || strlen(preg_replace('/\s+/', '', $their)) < 4) {
      return;
    }

    $this->load->library('Qra');
    $distance = $this->qra->distance($mine, $their, 'K');
    if ($distance > 0) {
      $data['COL_DISTANCE'] = $distance;
    }
  }

  public function calls_without_station_id()
  {
    // Limit results to prevent UI hangs with large datasets
    $query = $this->db->query("select distinct COL_STATION_CALLSIGN from " . $this->config->item('table_name') . " where station_id is null or station_id = '' LIMIT 500");
    $result = $query->result_array();
    return $result;
  }

  public function check_for_station_id()
  {
    $this->db->select('COL_PRIMARY_KEY, COL_TIME_ON, COL_CALL, COL_MODE, COL_BAND');
    $this->db->where('station_id =', NULL);
    $query = $this->db->get($this->config->item('table_name'));
    if ($query->num_rows() >= 1) {
      return $query->result();
    } else {
      return 0;
    }
  }

  // This should be in a helper? copied from Logbook controller
  function get_plaincall($callsign)
  {
    $split_callsign = explode('/', $callsign);
    if (count($split_callsign) == 1) {        // case F0ABC --> return cel 0 //
      $lookupcall = $split_callsign[0];
    } else if (count($split_callsign) == 3) {      // case EA/F0ABC/P --> return cel 1 //
      $lookupcall = $split_callsign[1];
    } else {                    // case F0ABC/P --> return cel 0 OR  case EA/FOABC --> retunr 1  (normaly not exist) //
      if (in_array(strtoupper($split_callsign[1]), array('P', 'M', 'MM', 'QRP', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'))) {
        $lookupcall = $split_callsign[0];
      } else if (strlen($split_callsign[1]) > 3) {  // Last Element longer than 3 chars? Take that as call
        $lookupcall = $split_callsign[1];
      } else {                  // Last Element up to 3 Chars? Take first element as Call
        $lookupcall = $split_callsign[0];
      }
    }
    return $lookupcall;
  }


  public function loadCallBook($callsign, $use_fullname = false)
  {
    $callbook = null;
    try {
      if ($this->session->userdata('callbook_type') == "QRZ") {
        // Lookup using QRZ
        $this->load->library('qrz');

        // Load the encryption library
        $this->load->library('encryption');

        // Decrypt the password
        $decrypted_password = $this->encryption->decrypt($this->session->userdata('callbook_password'));

        if (!$this->session->userdata('qrz_session_key')) {
          $qrz_session_key = $this->qrz->session($this->session->userdata('callbook_username'), $decrypted_password);
          if ($qrz_session_key !== '') {
            $this->session->set_userdata('qrz_session_key', $qrz_session_key);
          }
        }

        if ($this->session->userdata('qrz_session_key')) {
          $callbook = $this->qrz->search($callsign, $this->session->userdata('qrz_session_key'), $use_fullname);
        } else {
          $callbook = array('error' => 'request_failed');
        }

        // if we got nothing, it's probably because our session key is invalid, try again
        if (!$this->qrz->request_failed($callbook) && ($callbook['callsign'] ?? '') == '') {
          $qrz_session_key = $this->qrz->session($this->session->userdata('callbook_username'), $decrypted_password);
          if ($qrz_session_key !== '') {
            $this->session->set_userdata('qrz_session_key', $qrz_session_key);
            $callbook = $this->qrz->search($callsign, $this->session->userdata('qrz_session_key'), $use_fullname);
            // if we still got nothing, and it's a compound callsign, then try a search for the base call
            if (!$this->qrz->request_failed($callbook) && ($callbook['callsign'] ?? '') == '' && strpos($callsign, "/") !== false) {
              $callbook = $this->qrz->search($this->get_plaincall($callsign), $this->session->userdata('qrz_session_key'), $use_fullname);
            }
          }
        }
      }

      if ($this->session->userdata('callbook_type') == "HamQTH") {
        // Load the HamQTH library
        $this->load->library('hamqth');

        // Load the encryption library
        $this->load->library('encryption');

        // Decrypt the password
        $decrypted_password = $this->encryption->decrypt($this->session->userdata('callbook_password'));

        if (!$this->session->userdata('hamqth_session_key')) {
          $hamqth_session_key = $this->hamqth->session($this->session->userdata('callbook_username'), $decrypted_password);
          if ($hamqth_session_key !== '') {
            $this->session->set_userdata('hamqth_session_key', $hamqth_session_key);
          }
        }

        if ($this->session->userdata('hamqth_session_key')) {
          $callbook = $this->hamqth->search($callsign, $this->session->userdata('hamqth_session_key'));
        } else {
          $callbook = array('error' => 'request_failed');
        }

        // If HamQTH session has expired, start a new session and retry the search.
        if (is_array($callbook) && ($callbook['error'] ?? '') == "Session does not exist or expired") {
          $hamqth_session_key = $this->hamqth->session($this->session->userdata('callbook_username'), $decrypted_password);
          if ($hamqth_session_key !== '') {
            $this->session->set_userdata('hamqth_session_key', $hamqth_session_key);
            $callbook = $this->hamqth->search($callsign, $this->session->userdata('hamqth_session_key'));
          }
        }
      }
    } finally {
      return $callbook;
    }
  }

  public function update_station_ids($station_id, $station_callsign, $qsoids)
  {

    if (!empty($qsoids)) {
      $data = array(
        'station_id' => $station_id,
      );

      $this->db->where_in('COL_PRIMARY_KEY', $qsoids);
      $this->db->where(array('station_id' => NULL));
      if ($station_callsign == '') {
        $this->db->where(array('col_station_callsign' => NULL));
      } else {
        $this->db->where('col_station_callsign', $station_callsign);
      }
      $this->db->update($this->config->item('table_name'), $data);
      if ($this->db->affected_rows() > 0) {
        return TRUE;
      } else {
        return FALSE;
      }
    } else {
      return FALSE;
    }
  }

  public function parse_frequency($frequency)
  {
    if (is_int($frequency))
      return $frequency;

    if (is_string($frequency)) {
      $frequency = strtoupper($frequency);
      $frequency = str_replace(" ", "", $frequency);
      $frequency = str_replace("HZ", "", $frequency);
      $frequency = str_replace(["K", "M", "G", "T"], ["E3", "E6", "E9", "E12"], $frequency);

      // this double conversion will take a string like "3700e3" and convert it into 3700000
      return (int)(float) $frequency;
    }

    return 0;
  }

  /*
     * This function returns the the whole list of dxcc_entities used in various places
     */
  function fetchDxcc()
  {
    $sql = "select adif, prefix, name, date(end) Enddate, date(start) Startdate from dxcc_entities";

    $sql .= ' order by prefix';
    $query = $this->db->query($sql);

    return $query->result();
  }

  /*
     * This function returns the whole list of iotas used in various places
     */
  function fetchIota()
  {
    $sql = "select tag, name from iota";

    $sql .= ' order by tag';
    $query = $this->db->query($sql);

    return $query->result();
  }

  function get_lotw_qsos_to_upload($station_id, $start_date, $end_date, $limit = null)
  {

    // Missing in tqsl 2.7.3 config.xml
    $lotw_unsupported_modes = array('INTERNET', 'RPT');

    $this->db->select('COL_PRIMARY_KEY,COL_CALL, COL_BAND, COL_BAND_RX, COL_TIME_ON, COL_RST_RCVD, COL_RST_SENT, COL_MODE, COL_SUBMODE, COL_FREQ, COL_FREQ_RX, COL_GRIDSQUARE, COL_SAT_NAME, COL_PROP_MODE, COL_LOTW_QSL_SENT, station_id');

    $this->db->where("station_id", $station_id);
    $this->db->group_start();
    $this->db->where('COL_LOTW_QSL_SENT', NULL);
    $this->db->or_where('COL_LOTW_QSL_SENT !=', "Y");
    $this->db->group_end();
    $this->db->group_start();
    $this->db->where('COL_PROP_MODE IS NULL', null, false);
    $this->db->or_where_not_in('COL_PROP_MODE', $lotw_unsupported_modes);
    $this->db->group_end();
    $this->db->where('COL_TIME_ON >=', $start_date);
    $this->db->where('COL_TIME_ON <=', $end_date);
    $this->db->order_by("COL_TIME_ON", "desc");

    if ($limit !== null) {
      $this->db->limit((int) $limit);
    }

    $query = $this->db->get($this->config->item('table_name'));

    return $query;
  }

  /*
   * Mark a single QSO as sent to LoTW
   * @deprecated Use mark_lotw_sent_batch() for better performance when updating multiple QSOs
   * 
   * @param int $qso_id QSO primary key
   * @return string Status message
   */
  function mark_lotw_sent($qso_id)
  {

    $data = array(
      'COL_LOTW_QSLSDATE' => date("Y-m-d H:i:s"),
      'COL_LOTW_QSL_SENT' => 'Y',
    );


    $this->db->where('COL_PRIMARY_KEY', $qso_id);

    $this->db->update($this->config->item('table_name'), $data);

    return "Updated";
  }

  /*
   * Batch update multiple QSOs to mark as sent to LoTW
   * This replaces multiple individual UPDATE queries with a single batch operation
   * Provides significant performance improvement for large QSO uploads
   * 
   * @param array $qso_ids Array of QSO primary keys to mark as sent
   * @return int Number of rows affected
   */
  function mark_lotw_sent_batch($qso_ids)
  {
    // Return early if no QSOs to update
    if (empty($qso_ids) || !is_array($qso_ids)) {
      log_message('debug', 'LoTW batch update: No QSO IDs provided');
      return 0;
    }

    // Sanitize the QSO IDs to prevent SQL injection
    $qso_ids = array_map('intval', $qso_ids);
    $qso_ids = array_filter($qso_ids, function($id) { return $id > 0; });

    if (empty($qso_ids)) {
      log_message('warning', 'LoTW batch update: All QSO IDs were invalid');
      return 0;
    }

    $qso_count = count($qso_ids);
    log_message('info', "LoTW batch update: Processing {$qso_count} QSOs");

    // Use CodeIgniter's query builder for safe batch update
    $this->db->set('COL_LOTW_QSLSDATE', date("Y-m-d H:i:s"));
    $this->db->set('COL_LOTW_QSL_SENT', 'Y');
    $this->db->where_in('COL_PRIMARY_KEY', $qso_ids);
    
    $this->db->update($this->config->item('table_name'));

    $affected_rows = $this->db->affected_rows();
    
    if ($affected_rows != $qso_count) {
      log_message('warning', "LoTW batch update: Expected to update {$qso_count} QSOs but affected {$affected_rows}");
    } else {
      log_message('info', "LoTW batch update: Successfully marked {$affected_rows} QSOs as sent");
    }

    return $affected_rows;
  }

  /*
   * QSOs in a state whose logged county (text after the state prefix, lower case) is one of $county_names.
   */
  function county_qso_details($state, $county_names, $satellite = null)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $CI->load->model('counties');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    $normalizedState = strtoupper(trim((string)$state));
    $countyList = empty($county_names) ? "''" : implode(',', array_map(array($this->db, 'escape'), $county_names));

    $this->db->select($this->config->item('table_name') . '.*');
    $this->db->select('station_profile.*');
    $this->db->select('lotw.callsign, lotw.lastupload');
    $this->db->select('dxcc_entities.name as name, dxcc_entities.end as end');
    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->join('dxcc_entities', 'dxcc_entities.adif = ' . $this->config->item('table_name') . '.COL_DXCC', 'left outer');
    $this->db->join('lotw_users lotw', 'lotw.callsign = ' . $this->config->item('table_name') . '.col_call', 'left');
    $this->db->where_in($this->config->item('table_name') . '.station_id', $logbooks_locations_array);
    $this->db->where(Counties::STATE_EXPRESSION . ' = ' . $this->db->escape($normalizedState), null, false);
    $this->db->where('LOWER(' . Counties::COUNTY_EXPRESSION . ') IN (' . $countyList . ')', null, false);
    $this->db->where_in('COL_DXCC', array('291', '6', '110'));
    if ($satellite === null || $satellite === '') {
      $this->db->where('COL_BAND !=', 'SAT');
      $this->db->where("COALESCE(COL_PROP_MODE, '') != 'SAT'", null, false);
    } else {
      $this->db->where("(COL_BAND = 'SAT' OR COALESCE(COL_PROP_MODE, '') = 'SAT')", null, false);
      if ($satellite !== 'All') {
        if ($satellite === 'Unknown') {
          $this->db->where("COALESCE(COL_SAT_NAME, '') = ''", null, false);
        } else {
          $this->db->where('COL_SAT_NAME', $satellite);
        }
      }
    }

    return $this->db->get($this->config->item('table_name'));
  }

  function wab_qso_details($wab)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

    $this->db->join('station_profile', 'station_profile.station_id = ' . $this->config->item('table_name') . '.station_id');
    $this->db->join('lotw_users lotw', 'lotw.callsign = ' . $this->config->item('table_name') . '.col_call', 'left');
    $this->db->where_in($this->config->item('table_name') . '.station_id', $logbooks_locations_array);
    $this->db->where('COL_SIG', "WAB");
    $this->db->where('COL_SIG_INFO', $wab);

    return $this->db->get($this->config->item('table_name'));
  }

  public function check_qso_is_accessible($id)
  {
    // Allow access if QSO belongs to current user OR
    // if QSO's station is part of the user's active logbook (including shared permissions)

    // First: owner check (current behavior)
    $this->db->select($this->config->item('table_name') . '.COL_PRIMARY_KEY');
    $this->db->join('station_profile', $this->config->item('table_name') . '.station_id = station_profile.station_id');
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $this->db->where($this->config->item('table_name') . '.COL_PRIMARY_KEY', $id);
    $ownerQuery = $this->db->get($this->config->item('table_name'));
    if ($ownerQuery->num_rows() == 1) {
      return true;
    }

    // Second: shared-logbook check via active logbook relationships
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $activeLogbookId = $this->session->userdata('active_station_logbook');

    // Ensure user has at least read access to the active logbook
    if ($activeLogbookId && $CI->logbooks_model->check_logbook_is_accessible($activeLogbookId, 'read')) {
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($activeLogbookId);

      if (!empty($logbooks_locations_array)) {
        $this->db->select($this->config->item('table_name') . '.COL_PRIMARY_KEY');
        $this->db->where_in($this->config->item('table_name') . '.station_id', $logbooks_locations_array);
        $this->db->where($this->config->item('table_name') . '.COL_PRIMARY_KEY', $id);
        $sharedQuery = $this->db->get($this->config->item('table_name'));
        if ($sharedQuery->num_rows() == 1) {
          return true;
        }
      }
    }

    return false;
  }

  public function check_qso_is_writable($id)
  {
    // Check if user has WRITE permission to modify this QSO
    // Allows write if: QSO belongs to current user OR user has write/admin access to shared logbook

    // First: owner check (current behavior - owners can always write)
    $this->db->select($this->config->item('table_name') . '.COL_PRIMARY_KEY');
    $this->db->join('station_profile', $this->config->item('table_name') . '.station_id = station_profile.station_id');
    $this->db->where('station_profile.user_id', $this->session->userdata('user_id'));
    $this->db->where($this->config->item('table_name') . '.COL_PRIMARY_KEY', $id);
    $ownerQuery = $this->db->get($this->config->item('table_name'));
    if ($ownerQuery->num_rows() == 1) {
      return true;
    }

    // Second: shared-logbook check with write permission
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $activeLogbookId = $this->session->userdata('active_station_logbook');

    // Ensure user has at least WRITE access to the active logbook
    if ($activeLogbookId && $CI->logbooks_model->check_logbook_is_accessible($activeLogbookId, 'write')) {
      $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($activeLogbookId);

      if (!empty($logbooks_locations_array)) {
        $this->db->select($this->config->item('table_name') . '.COL_PRIMARY_KEY');
        $this->db->where_in($this->config->item('table_name') . '.station_id', $logbooks_locations_array);
        $this->db->where($this->config->item('table_name') . '.COL_PRIMARY_KEY', $id);
        $sharedQuery = $this->db->get($this->config->item('table_name'));
        if ($sharedQuery->num_rows() == 1) {
          return true;
        }
      }
    }

    return false;
  }

  // [JSON PLOT] return array for plot qso for map //
  public function get_plot_array_for_map($qsos_result, $isVisitor = false)
  {
    $this->load->library('qra');
    $CI = &get_instance();
    $CI->load->library('DxccFlag');

    $json["markers"] = array();

    foreach ($qsos_result as $row) {
      $plot = array('lat' => 0, 'lng' => 0, 'html' => '', 'label' => '', 'flag' => '', 'confirmed' => 'N');

      $plot['label'] = $row->COL_CALL;
      $plot['callsign'] = $row->COL_CALL;
      $flag = strtolower($CI->dxccflag->getISO($row->COL_DXCC));
      $plot['flag'] = '<span data-bs-toggle="tooltip" title="' . ucwords(strtolower(($row->name == null ? "- NONE -" : $row->name))) . '"><span class="fi fi-' . $flag . '"></span></span> ';
      if ($row->COL_GRIDSQUARE != null) {
        $plot['html'] = "<b>Grid:</b> " . $row->COL_GRIDSQUARE . "<br />";
      } elseif (!empty($row->COL_VUCC_GRIDS)) {
        $plot['html'] = "<b>VUCC:</b> " . $row->COL_VUCC_GRIDS . "<br />";
      } else {
        $plot['html'] = "";
      }
      $plot['html'] .= "<b>Date/Time:</b> " . $row->COL_TIME_ON . "<br />";
      $plot['html'] .= ($row->COL_SAT_NAME != null) ? ("<b>SAT:</b> " . $row->COL_SAT_NAME . "<br />") : ("<b>Band:</b> " . $row->COL_BAND . " ");
      $plot['html'] .= "<b>Mode:</b> " . ($row->COL_SUBMODE == null ? $row->COL_MODE : $row->COL_SUBMODE) . "<br />";

      // check if qso is confirmed //
      if (!$isVisitor) {
        if (($row->COL_EQSL_QSL_RCVD == 'Y') || ($row->COL_LOTW_QSL_RCVD == 'Y') || ($row->COL_QSL_RCVD == 'Y')) {
          $plot['confirmed'] = "Y";
        }
      }
      // check lat / lng (depend info source) //
      $stn_loc = array(0, 0); // Default fallback
      if ($row->COL_GRIDSQUARE != null) {
        $stn_loc = $this->qra->qra2latlong($row->COL_GRIDSQUARE);
      } elseif ($row->COL_VUCC_GRIDS != null) {
        $grids = explode(",", $row->COL_VUCC_GRIDS);
        if (count($grids) == 2) {
          $grid1 = $this->qra->qra2latlong(trim($grids[0]));
          $grid2 = $this->qra->qra2latlong(trim($grids[1]));

          $coords[] = array('lat' => $grid1[0], 'lng' => $grid1[1]);
          $coords[] = array('lat' => $grid2[0], 'lng' => $grid2[1]);

          $stn_loc = $this->qra->get_midpoint($coords);
        }
        if (count($grids) == 4) {
          $grid1 = $this->qra->qra2latlong(trim($grids[0]));
          $grid2 = $this->qra->qra2latlong(trim($grids[1]));
          $grid3 = $this->qra->qra2latlong(trim($grids[2]));
          $grid4 = $this->qra->qra2latlong(trim($grids[3]));

          $coords[] = array('lat' => $grid1[0], 'lng' => $grid1[1]);
          $coords[] = array('lat' => $grid2[0], 'lng' => $grid2[1]);
          $coords[] = array('lat' => $grid3[0], 'lng' => $grid3[1]);
          $coords[] = array('lat' => $grid4[0], 'lng' => $grid4[1]);

          $stn_loc = $this->qra->get_midpoint($coords);
        }
      } elseif (isset($row->lat) && isset($row->long)) {
        $stn_loc = array($row->lat, $row->long);
      }
      list($plot['lat'], $plot['lng']) = $stn_loc;
      // Skip markers with no valid location
      if ($plot['lat'] == 0 && $plot['lng'] == 0) {
        continue;
      }
      // add plot //
      $json["markers"][] = $plot;
    }
    return $json;
  }

  public function get_oldest_qso_date()
  {
    $query = $this->db->query('SELECT DATE(min(col_time_on)) as oldest_qso_date FROM TABLE_HRD_CONTACTS_V01');
    $row = $query->row();
    if (isset($row)) {
      return $row->oldest_qso_date;
    }
  }

  /**
   * Processes a batch of QRZ ADIF records for efficient database updates.
   * Uses temporary table approach for optimal performance with large batches.
   *
   * @param array $batch_data Array of records from the ADIF file.
   * @return string HTML table rows for the processed batch.
   */
  public function process_qrz_batch($batch_data)
  {
    $table = "";
    $update_batch_data = [];
    $temp_table_created = false;
    
    if (empty($batch_data)) {
      return '';
    }

    try {
      // Step 1: Create temporary table for batch processing
      $temp_table_name = 'temp_qrz_batch_' . uniqid();
      $this->create_qrz_temp_table($temp_table_name);
      $temp_table_created = true;

      // Step 2: Insert batch data into temporary table
      $this->insert_qrz_batch_data($temp_table_name, $batch_data);

      // Step 3: Find matches using efficient JOIN operation
      $matches = $this->find_qrz_matches_via_join($temp_table_name);

      // Step 4: Process results and build table HTML + update data
      foreach ($batch_data as $record) {
        $match_key = $record['call'] . '|' . $record['time_on'] . '|' . $record['band'];
        $log_status = '<span class="badge text-bg-danger">Not Found</span>';
        
        if (isset($matches[$match_key])) {
          $primary_key = $matches[$match_key];
          $log_status = '<span class="badge text-bg-success">Confirmed</span>';

          // Prepare data for batch update
          $update_batch_data[] = [
            'COL_PRIMARY_KEY' => $primary_key,
            'COL_QRZCOM_QSO_DOWNLOAD_DATE' => $record['qsl_date'],
            'COL_QRZCOM_QSO_DOWNLOAD_STATUS' => $record['qsl_rcvd']
          ];
        }

        // Build table row
        $table .= "<tr>";
        $table .= "<td>" . htmlspecialchars($record['station_callsign']) . "</td>";
        $table .= "<td>" . htmlspecialchars($record['time_on']) . "</td>";
        $table .= "<td>" . htmlspecialchars($record['call']) . "</td>";
        $table .= "<td>" . htmlspecialchars($record['mode']) . "</td>";
        $table .= "<td>" . htmlspecialchars($record['qsl_date']) . "</td>";
        $table .= "<td>" . ($record['qsl_rcvd'] == 'Y' ? '<span class="badge text-bg-success">Yes</span>' : '<span class="badge text-bg-danger">No</span>') . "</td>";
        $table .= "</tr>";
      }

      // Step 5: Execute batch update if we have matches
      if (!empty($update_batch_data)) {
        $this->db->update_batch($this->config->item('table_name'), $update_batch_data, 'COL_PRIMARY_KEY');
        log_message('info', 'QRZ download: Updated ' . count($update_batch_data) . ' QSO confirmations via batch processing');
      }

    } catch (Exception $e) {
      log_message('error', 'QRZ batch processing error: ' . $e->getMessage());
      // Continue with empty table on error
    } finally {
      // Step 6: Always clean up temporary table
      if ($temp_table_created) {
        $this->drop_qrz_temp_table($temp_table_name);
      }
    }

    return $table;
  }

  /**
   * Creates temporary table for QRZ batch processing
   * @param string $temp_table_name Name of the temporary table to create
   */
  private function create_qrz_temp_table($temp_table_name)
  {
    $sql = "CREATE TEMPORARY TABLE `{$temp_table_name}` (
      `callsign` VARCHAR(20) NOT NULL,
      `time_on` VARCHAR(19) NOT NULL,
      `band` VARCHAR(10) NOT NULL,
      `qsl_date` DATE NOT NULL,
      `qsl_rcvd` CHAR(1) DEFAULT NULL,
      INDEX `idx_lookup` (`callsign`, `time_on`, `band`)
    ) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    
    $this->db->query($sql);
  }

  /**
   * Inserts batch data into temporary table efficiently
   * @param string $temp_table_name Name of the temporary table
   * @param array $batch_data Array of QRZ records to insert
   */
  private function insert_qrz_batch_data($temp_table_name, $batch_data)
  {
    // Prepare data for batch insert
    $insert_data = [];
    foreach ($batch_data as $record) {
      $insert_data[] = [
        'callsign' => $record['call'],
        'time_on' => $record['time_on'],
        'band' => $record['band'],
        'qsl_date' => $record['qsl_date'],
        'qsl_rcvd' => $record['qsl_rcvd']
      ];
    }

    // Use batch insert for efficiency
    if (!empty($insert_data)) {
      $this->db->insert_batch($temp_table_name, $insert_data);
    }
  }

  /**
   * Find QSO matches using efficient JOIN operation instead of complex OR queries
   * @param string $temp_table_name Name of the temporary table containing batch data
   * @return array Associative array of matches keyed by call|time|band
   */
  private function find_qrz_matches_via_join($temp_table_name)
  {
    $table_name = $this->config->item('table_name');
    
    $sql = "SELECT 
              qso.COL_PRIMARY_KEY,
              qso.COL_CALL,
              qso.COL_TIME_ON,
              qso.COL_BAND
            FROM `{$table_name}` qso
            INNER JOIN `{$temp_table_name}` temp ON (
              qso.COL_CALL = temp.callsign 
              AND qso.COL_TIME_ON LIKE CONCAT(temp.time_on, '%')
              AND qso.COL_BAND = temp.band
            )";
    
    $query = $this->db->query($sql);
    $results = $query->result_array();
    
    // Index results by call|time|band for fast lookup
    $indexed_results = [];
    foreach ($results as $row) {
      $time = substr($row['COL_TIME_ON'], 0, 16); // Match the format used in batch_data
      $key = $row['COL_CALL'] . '|' . $time . '|' . $row['COL_BAND'];
      $indexed_results[$key] = $row['COL_PRIMARY_KEY'];
    }
    
    return $indexed_results;
  }

  /**
   * Safely drops the temporary table
   * @param string $temp_table_name Name of the temporary table to drop
   */
  private function drop_qrz_temp_table($temp_table_name)
  {
    try {
      $this->db->query("DROP TEMPORARY TABLE IF EXISTS `{$temp_table_name}`");
    } catch (Exception $e) {
      // Log but don't throw - temporary tables are automatically cleaned up on connection close
      log_message('warning', 'Could not drop temporary table ' . $temp_table_name . ': ' . $e->getMessage());
    }
  }

  /**
   * Parse date from user input according to user's preferred date format
   * @param string $date_input The date string from user input
   * @param string $user_format The user's preferred date format (e.g., 'd/m/Y', 'Y-m-d')
   * @return string Returns date in Y-m-d format for database storage, or original input if parsing fails
   */
  private function parse_user_date($date_input, $user_format = null)
  {
    if (empty($date_input)) {
      return $date_input;
    }

    // If no user format provided, try to get it from session or config
    if ($user_format === null) {
      if ($this->session->userdata('user_date_format')) {
        $user_format = $this->session->userdata('user_date_format');
      } else {
        $user_format = $this->config->item('qso_date_format');
      }
    }

    // Try to parse with the user's format first.
    // A 2-digit year cannot represent 1967: PHP reads 67 as 2067. A typed
    // 4-digit year is honoured even when the account format uses `y`.
    $date = DateTime::createFromFormat($user_format, $date_input);
    $two_digit_year = false;
    if ($date !== false) {
      $two_digit_year = strpos($user_format, 'y') !== false;
    } elseif (strpos($user_format, 'y') !== false && preg_match('/\d{4}/', $date_input)) {
      $date = DateTime::createFromFormat(str_replace('y', 'Y', $user_format), $date_input);
    }

    if ($date === false) {
      // Fallback to strtotime for formats it can handle (mostly Y-m-d, m/d/Y, etc.)
      $timestamp = strtotime($date_input);
      if ($timestamp === false) {
        return $date_input;
      }
      $normalized = date('Y-m-d', $timestamp);
      if (!preg_match('/\d{4}/', $date_input)) {
        $normalized = $this->roll_back_implausible_future_year($normalized);
      }
      return $normalized;
    }

    $normalized = $date->format('Y-m-d');
    if ($two_digit_year) {
      $normalized = $this->roll_back_implausible_future_year($normalized);
    }
    return $normalized;
  }

  /**
   * Two-digit years 00-69 parse as 2000-2069. A log date more than a year
   * ahead is the previous century (07/05/67 is 1967, not 2067).
   */
  private function roll_back_implausible_future_year($ymd)
  {
    $date = DateTime::createFromFormat('Y-m-d', $ymd);
    if ($date === false) {
      return $ymd;
    }
    $limit = new DateTime('today');
    $limit->modify('+1 year');
    if ($date > $limit) {
      $date->modify('-100 years');
      return $date->format('Y-m-d');
    }
    return $ymd;
  }

  /**
   * QSO date from the logging form, normalised to Y-m-d for DXCC lookups.
   * Falls back to today when the input cannot be parsed.
   */
  public function normalize_qso_date($date_input)
  {
    $parsed = $this->parse_user_date($date_input);
    if (is_string($parsed) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $parsed)) {
      return $parsed;
    }
    return date('Y-m-d');
  }

  /* Consolidated QSO Statistics - Get all basic counts in a single query */
  function get_qso_statistics_consolidated($StationLocationsArray = null)
  {
    if ($StationLocationsArray == null) {
      $this->load->model('logbooks_model');
      $logbooks_locations_array = $this->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));
    } else {
      $logbooks_locations_array = $StationLocationsArray;
    }

    if (!$logbooks_locations_array) {
      return array(
        'total_qsos' => 0,
        'todays_qsos' => 0,
        'month_qsos' => 0,
        'prev_month_mtd_qsos' => 0,
        'year_qsos' => 0
      );
    }

    // Calculate date ranges
    $today_morning = date('Y-m-d 00:00:00');
    $today_night = date('Y-m-d 23:59:59');
    $month_morning = date('Y-m-01 00:00:00');
    $date = new DateTime('now');
    $date->modify('last day of this month');
    $month_night = $date->format('Y-m-d') . " 23:59:59";
    $prev_month_start_dt = new DateTime('first day of last month 00:00:00');
    $prev_month_morning = $prev_month_start_dt->format('Y-m-d H:i:s');
    $prev_month_day = min((int) date('j'), (int) $prev_month_start_dt->format('t'));
    $prev_month_mtd_night = $prev_month_start_dt->format('Y-m-') . sprintf('%02d', $prev_month_day) . ' 23:59:59';
    $year_morning = date('Y-01-01 00:00:00');
    $year_night = date('Y-12-31 23:59:59');

    // Build the consolidated query
    $this->db->select("
      COUNT(*) as total_qsos,
      COUNT(CASE WHEN COL_TIME_ON >= '$today_morning' AND COL_TIME_ON <= '$today_night' THEN 1 END) as todays_qsos,
      COUNT(CASE WHEN COL_TIME_ON >= '$month_morning' AND COL_TIME_ON <= '$month_night' THEN 1 END) as month_qsos,
      COUNT(CASE WHEN COL_TIME_ON >= '$prev_month_morning' AND COL_TIME_ON <= '$prev_month_mtd_night' THEN 1 END) as prev_month_mtd_qsos,
      COUNT(CASE WHEN COL_TIME_ON >= '$year_morning' AND COL_TIME_ON <= '$year_night' THEN 1 END) as year_qsos
    ", FALSE);
    $this->db->where_in('station_id', $logbooks_locations_array);
    $query = $this->db->get($this->config->item('table_name'));

    if ($query->num_rows() > 0) {
      $row = $query->row();
      return array(
        'total_qsos' => (int)$row->total_qsos,
        'todays_qsos' => (int)$row->todays_qsos,
        'month_qsos' => (int)$row->month_qsos,
        'prev_month_mtd_qsos' => (int)$row->prev_month_mtd_qsos,
        'year_qsos' => (int)$row->year_qsos
      );
    }

    return array(
      'total_qsos' => 0,
      'todays_qsos' => 0,
      'month_qsos' => 0,
      'prev_month_mtd_qsos' => 0,
      'year_qsos' => 0
    );
  }

  /**
   * Get QSOs for public station diary map display
   * Uses date range and optionally filters by logbook/satellite
   * 
   * @param string $dateFrom Start date (Y-m-d format)
   * @param string $dateTo End date (Y-m-d format)
   * @param int $logbookId Logbook ID (0 for all user logbooks)
   * @param bool $satOnly Filter for satellite QSOs only
   * @param int $userId User ID (derived from logbook if not specified)
   * @return object Query result with QSO records
   */
  public function get_qsos_for_public_map($dateFrom, $dateTo, $logbookId = 0, $satOnly = false, $userId = null)
  {
    $CI = &get_instance();
    $CI->load->model('logbooks_model');
    $CI->load->model('Stations');

    // Get station IDs for the logbook or user
    $stationIds = array();
    if ($logbookId > 0) {
      $logbookLocations = $CI->logbooks_model->list_logbook_relationships($logbookId);
      if (!empty($logbookLocations)) {
        $stationIds = $logbookLocations;
      }

      // Get user_id from logbook if not provided
      if ($userId === null) {
        $logbookData = $CI->logbooks_model->logbook($logbookId)->row();
        if ($logbookData) {
          $userId = (int)$logbookData->user_id;
        }
      }

      // Never trust client logbook_id alone: keep only stations owned by $userId
      if ($userId !== null && !empty($stationIds)) {
        $this->db->select('station_id');
        $this->db->from('station_profile');
        $this->db->where('user_id', (int)$userId);
        $this->db->where_in('station_id', $stationIds);
        $verifiedIds = array();
        foreach ($this->db->get()->result() as $row) {
          $verifiedIds[] = (int)$row->station_id;
        }
        $stationIds = $verifiedIds;
      } else if ($userId === null) {
        // No owner context: refuse to query by logbook alone
        $stationIds = array();
      }
    } else if ($userId !== null) {
      // Get all station IDs for the user
      $stations = $CI->Stations->all_of_user((int)$userId);
      foreach ($stations->result() as $station) {
        $stationIds[] = (int)$station->station_id;
      }
    }

    if (empty($stationIds)) {
      return $this->db->limit(0)->get($this->config->item('table_name'));
    }

    // Build query for QSOs with necessary fields for map plotting
    $this->db->select($this->config->item('table_name') . '.COL_CALL, COL_BAND, COL_MODE, COL_SUBMODE, COL_TIME_ON, COL_GRIDSQUARE, COL_VUCC_GRIDS, COL_SAT_NAME, COL_SAT_MODE, COL_PROP_MODE, COL_DXCC, COL_COUNTRY, COL_EQSL_QSL_RCVD, COL_LOTW_QSL_RCVD, COL_QSL_RCVD, dxcc_entities.name, dxcc_entities.lat, dxcc_entities.long');
    $this->db->join('dxcc_entities', $this->config->item('table_name') . '.COL_DXCC = dxcc_entities.adif', 'left');
    $this->db->where("DATE(COL_TIME_ON) BETWEEN '" . $this->db->escape_str($dateFrom) . "' AND '" . $this->db->escape_str($dateTo) . "'");
    $this->db->where_in('station_id', $stationIds);

    // Filter for satellite QSOs if requested
    if ($satOnly) {
      $this->db->where('COL_PROP_MODE', 'SAT');
    }

    $this->db->order_by('COL_TIME_ON', 'ASC');
    
    return $this->db->get($this->config->item('table_name'));
  }

  private function maybe_queue_qso_webhook($event_type, $qso_id, $station_id)
  {
    $qso_id = (int) $qso_id;
    if ($qso_id <= 0) {
      return;
    }

    $this->load->library('qso_webhook');

    $user_id = $this->qso_webhook->user_id_for_station($station_id);
    if ($user_id <= 0) {
      $session_user = $this->session->userdata('user_id');
      if ($session_user) {
        $user_id = (int) $session_user;
      }
    }

    if ($user_id <= 0) {
      return;
    }

    $this->qso_webhook->queue_qso_event($user_id, $qso_id, $event_type);
  }
}

// Function to validate ADIF date format
// This function checks if the date is in the correct format (YYYYMMDD) and is a valid date.
// It uses the DateTime class to create a date object from the given date string and format. If the date is valid, it returns true; otherwise, it returns false.
// The function also allows specifying a different format if needed, defaulting to 'Ymd' (YYYYMMDD).
function validateADIFDate($date, $format = 'Ymd')
{
  $d = DateTime::createFromFormat($format, $date);
  return $d && $d->format($format) == $date;
}
