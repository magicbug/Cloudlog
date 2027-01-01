<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Cockpit extends CI_Controller
{
	function __construct()
	{
		parent::__construct();

		$this->load->model('user_model');
		if (!$this->user_model->authorize(2)) {
			$this->session->set_flashdata('notice', 'You\'re not allowed to do that!');
			redirect('dashboard');
		}
	}

	public function index()
	{
		$this->load->model('stations');
		$this->load->model('logbooks_model');
		$this->load->model('logbook_model');
		$this->load->model('cat');
		$this->load->model('bands');
		$this->load->model('modes');
		$this->load->model('user_options_model');
		$this->load->library('qra');

		$active_station_id = (int) $this->stations->find_active();
		$station_profile = null;
		if ($active_station_id > 0) {
			$sp_q = $this->stations->profile($active_station_id);
			if ($sp_q && $sp_q->num_rows() > 0) {
				$station_profile = $sp_q->row();
			}
		}

		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');
		$locations = $this->logbooks_model->list_logbook_relationships($active_logbook_id);
		$logbook_name = $this->logbooks_model->find_name($active_logbook_id);

		$station_callsign = ($station_profile && !empty($station_profile->station_callsign))
			? strtoupper((string) $station_profile->station_callsign)
			: strtoupper((string) $this->session->userdata('user_callsign'));
		$station_profile_name = ($station_profile && !empty($station_profile->station_profile_name))
			? trim((string) $station_profile->station_profile_name)
			: 'Active Station';
		$station_grid = ($station_profile && !empty($station_profile->station_gridsquare))
			? strtoupper(trim((string) $station_profile->station_gridsquare))
			: strtoupper(trim((string) $this->session->userdata('user_locator')));

		$station_profiles_q = $this->stations->all_of_user();
		$station_profiles = ($station_profiles_q && $station_profiles_q->num_rows() > 0) ? $station_profiles_q->result() : array();

		$home_lat = null;
		$home_lng = null;
		if (strlen($station_grid) >= 4) {
			$loc = $this->qra->qra2latlong($station_grid);
			if (is_array($loc) && count($loc) >= 2 && ($loc[0] != 0 || $loc[1] != 0)) {
				$home_lat = (float) $loc[0];
				$home_lng = (float) $loc[1];
			}
		}

		// Load saved cockpit layout & named profiles from user_options
		$saved_layout = null;
		$opt_q = $this->user_options_model->get_options('cockpit', array('option_name' => 'layout'));
		if ($opt_q && $opt_q->num_rows() > 0) {
			$decoded = json_decode((string) $opt_q->row()->option_value, true);
			if (is_array($decoded) && isset($decoded['left']) && isset($decoded['right'])) {
				$saved_layout = $decoded;
			}
		}

		$saved_profiles = null;
		$prof_q = $this->user_options_model->get_options('cockpit', array('option_name' => 'profiles'));
		if ($prof_q && $prof_q->num_rows() > 0) {
			$decoded_p = json_decode((string) $prof_q->row()->option_value, true);
			if (is_array($decoded_p) && !empty($decoded_p['profiles']) && is_array($decoded_p['profiles'])) {
				$saved_profiles = $decoded_p;
				$act_key = (string) ($decoded_p['active'] ?? '');
				if ($act_key !== '' && isset($decoded_p['profiles'][$act_key]['layout'])) {
					$saved_layout = $decoded_p['profiles'][$act_key]['layout'];
				}
			}
		}

		// Radios & Rotators
		$radios_q = $this->cat->radios();
		$radios = ($radios_q && $radios_q->num_rows() > 0) ? $radios_q->result() : array();

		$rotators = array();
		if ($this->db->table_exists('rotators')) {
			$this->load->model('rotator_model');
			$rot_q = $this->rotator_model->recent_status();
			if ($rot_q && $rot_q->num_rows() > 0) {
				$rotators = $rot_q->result();
			}
		}

		// Active bands & modes
		$bands_active = $this->bands->get_user_bands_for_qso_entry();
		$modes_q = $this->modes->active();
		$modes_active = ($modes_q && $modes_q->num_rows() > 0) ? $modes_q->result() : array();

		// Recent QSOs + map markers
		$recent_qsos = $this->logbook_model->get_last_qsos('12', $locations);
		$recent_qso_markers = $this->build_recent_qso_markers($recent_qsos);

		$measurement_base = $this->session->userdata('user_measurement_base') ?: $this->config->item('measurement_base') ?: 'K';
		$unit_label = ($measurement_base === 'M') ? 'mi' : (($measurement_base === 'N') ? 'nmi' : 'km');

		$data = array(
			'page_title' => 'Operating Cockpit',
			'station_id' => $active_station_id,
			'station_profile' => $station_profile,
			'station_profile_name' => $station_profile_name,
			'station_profiles' => $station_profiles,
			'station_callsign' => $station_callsign,
			'station_grid' => $station_grid,
			'logbook_name' => $logbook_name ?: 'Active Logbook',
			'home_lat' => $home_lat,
			'home_lng' => $home_lng,
			'unit_label' => $unit_label,
			'saved_layout' => $saved_layout,
			'saved_profiles' => $saved_profiles,
			'radios' => $radios,
			'rotators' => $rotators,
			'bands' => $bands_active,
			'modes' => $modes_active,
			'recent_qsos' => $recent_qsos,
			'recent_qso_markers' => $recent_qso_markers,
		);

		$this->load->view('interface_assets/header', $data);
		$this->load->view('cockpit/index', $data);
		$this->load->view('interface_assets/footer');
	}

	public function recent_qsos()
	{
		$this->load->model('logbooks_model');
		$this->load->model('logbook_model');
		$this->load->library('qra');
		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');
		$locations = $this->logbooks_model->list_logbook_relationships($active_logbook_id);
		$recent_qsos = $this->logbook_model->get_last_qsos('12', $locations);
		$data['recent_qsos'] = $recent_qsos;
		$data['recent_qso_markers'] = $this->build_recent_qso_markers($recent_qsos);
		$this->load->view('cockpit/recent_qsos', $data);
	}

	private function build_recent_qso_markers($recent_qsos)
	{
		$markers = array();
		if (empty($recent_qsos) || !is_object($recent_qsos) || $recent_qsos->num_rows() === 0) {
			return $markers;
		}
		foreach ($recent_qsos->result() as $row) {
			$grid = strtoupper(trim((string) ($row->COL_GRIDSQUARE ?? '')));
			if ($grid === '' && !empty($row->COL_VUCC_GRIDS)) {
				$vucc_parts = explode(',', (string) $row->COL_VUCC_GRIDS);
				$grid = strtoupper(trim((string) ($vucc_parts[0] ?? '')));
			}
			$lat = null;
			$lng = null;
			if (strlen($grid) >= 4) {
				$ll = $this->qra->qra2latlong($grid);
				if (is_array($ll) && count($ll) >= 2 && ($ll[0] != 0 || $ll[1] != 0)) {
					$lat = (float) $ll[0];
					$lng = (float) $ll[1];
				}
			} elseif (isset($row->lat) && isset($row->long) && is_numeric($row->lat) && is_numeric($row->long) && ((float) $row->lat != 0 || (float) $row->long != 0)) {
				$lat = (float) $row->lat;
				$lng = (float) $row->long;
			}
			if ($lat === null || $lng === null) {
				continue;
			}
			$mode_disp = !empty($row->COL_SUBMODE) ? (string) $row->COL_SUBMODE : (string) ($row->COL_MODE ?? '');
			$band_disp = !empty($row->COL_SAT_NAME) ? (string) $row->COL_SAT_NAME : (string) ($row->COL_BAND ?? '');
			$ts = strtotime((string) ($row->COL_TIME_ON ?? ''));
			$markers[] = array(
				'id' => (int) $row->COL_PRIMARY_KEY,
				'call' => strtoupper(trim((string) ($row->COL_CALL ?? ''))),
				'band' => $band_disp,
				'mode' => $mode_disp,
				'grid' => $grid,
				'lat' => round($lat, 4),
				'lng' => round($lng, 4),
				'time' => $ts ? date('H:i', $ts) . 'Z' : '',
			);
		}
		return $markers;
	}

	public function hardware_json()
	{
		$this->load->model('cat');

		$radios = array();
		$cat_q = $this->cat->status();
		$now_utc = time();
		if ($cat_q && $cat_q->num_rows() > 0) {
			foreach ($cat_q->result() as $r) {
				$freq_hz = is_numeric($r->frequency) ? (float) $r->frequency : 0;
				$ts_str = (string) ($r->timestamp ?? '');
				$ts_unix = $ts_str !== '' ? strtotime($ts_str . ' UTC') : 0;
				$is_online = ($ts_unix > 0 && ($now_utc - $ts_unix) <= 900);
				$radios[] = array(
					'id' => (int) $r->id,
					'name' => (string) $r->radio,
					'frequency_hz' => $freq_hz,
					'frequency_mhz' => $freq_hz > 0 ? number_format($freq_hz / 1000000, 3, '.', '') : '',
					'mode' => strtoupper((string) ($r->mode ?? '')),
					'power' => is_numeric($r->power) ? (float) $r->power : null,
					'timestamp' => $ts_str,
					'online' => $is_online,
				);
			}
		}

		$rotators = array();
		if ($this->db->table_exists('rotators')) {
			$this->load->model('rotator_model');
			$rot_q = $this->rotator_model->recent_status();
			if ($rot_q && $rot_q->num_rows() > 0) {
				foreach ($rot_q->result() as $rot) {
					$rotators[] = array(
						'id' => (int) $rot->id,
						'name' => (string) ($rot->rotator ?? ($rot->name ?? '')),
						'azimuth' => is_numeric($rot->azimuth) ? round((float) $rot->azimuth, 1) : 0,
						'elevation' => isset($rot->elevation) && is_numeric($rot->elevation) ? round((float) $rot->elevation, 1) : null,
						'timestamp' => (string) ($rot->timestamp ?? ''),
					);
				}
			}
		}

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array(
				'ok' => true,
				'radios' => $radios,
				'rotators' => $rotators,
			)));
	}

	public function switch_station()
	{
		require_post();
		$this->load->model('stations');

		$new_id = (int) $this->input->post('station_id');
		if ($new_id <= 0 || !$this->stations->check_station_is_accessible($new_id)) {
			$this->output
				->set_status_header(403)
				->set_content_type('application/json')
				->set_output(json_encode(array('ok' => false, 'error' => 'Invalid station location')));
			return;
		}

		$current_id = (int) $this->stations->find_active();
		if ($current_id !== $new_id) {
			$this->stations->set_active($current_id, $new_id);
		}
		$this->session->set_userdata('active_station_profile', $new_id);
		$this->session->set_userdata('station_profile_id', $new_id);

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array('ok' => true, 'station_id' => $new_id)));
	}

	private function sanitize_layout($decoded)
	{
		if (!is_array($decoded) || !isset($decoded['left']) || !isset($decoded['right'])) {
			return null;
		}

		$allowed_widgets = array('cat', 'rotator', 'qso', 'cw', 'remote_audio', 'session', 'map', 'spots', 'bandmap', 'solar');
		$clean_list = function ($arr) use ($allowed_widgets) {
			$out = array();
			if (is_array($arr)) {
				foreach ($arr as $item) {
					if (in_array($item, $allowed_widgets, true) && !in_array($item, $out, true)) {
						$out[] = $item;
					}
				}
			}
			return $out;
		};

		$allowed_fields = array('name', 'qth', 'locator', 'pota', 'sota', 'iota', 'wwff', 'tx_pwr', 'prop_mode', 'sat', 'freq_rx', 'comment', 'notes');
		$qso_fields = array();
		if (isset($decoded['qsoFields']) && is_array($decoded['qsoFields'])) {
			foreach ($decoded['qsoFields'] as $f) {
				if (in_array($f, $allowed_fields, true) && !in_array($f, $qso_fields, true)) {
					$qso_fields[] = $f;
				}
			}
		}

		$allowed_splits = array('5-7', '6-6', '7-5', '2-5-5', '3-4-5', '4-5-3', '5-5-2', '4-4-4', '3-6-3');
		$split = in_array($decoded['split'] ?? '5-7', $allowed_splits, true) ? $decoded['split'] : '5-7';

		$heights = array();
		$height_bounds = array(
			'bandmap' => array(260, 1400),
			'spots' => array(200, 1200),
			'map' => array(180, 800),
		);
		if (isset($decoded['heights']) && is_array($decoded['heights'])) {
			foreach ($height_bounds as $hk => $bounds) {
				if (isset($decoded['heights'][$hk]) && is_numeric($decoded['heights'][$hk])) {
					$hv = (int) $decoded['heights'][$hk];
					$heights[$hk] = max($bounds[0], min($bounds[1], $hv));
				}
			}
		}

		$allowed_qbands = array('160m', '80m', '60m', '40m', '30m', '20m', '17m', '15m', '12m', '10m', '6m', '4m', '2m', '70cm', '23cm');
		$radio_bands = array();
		if (isset($decoded['radioBands']) && is_array($decoded['radioBands'])) {
			foreach ($decoded['radioBands'] as $rk => $blist) {
				$rk_clean = preg_replace('/[^0-9a-zA-Z_-]/', '', (string) $rk);
				if ($rk_clean === '' || !is_array($blist)) {
					continue;
				}
				$clean_b = array();
				foreach ($blist as $b) {
					if (in_array($b, $allowed_qbands, true) && !in_array($b, $clean_b, true)) {
						$clean_b[] = $b;
					}
				}
				$radio_bands[$rk_clean] = $clean_b;
			}
		}

		return array(
			'left' => $clean_list($decoded['left']),
			'middle' => $clean_list($decoded['middle'] ?? array()),
			'right' => $clean_list($decoded['right']),
			'hidden' => $clean_list($decoded['hidden'] ?? array()),
			'split' => $split,
			'qsoFields' => $qso_fields,
			'heights' => $heights,
			'radioBands' => $radio_bands,
		);
	}

	public function save_layout()
	{
		require_post();
		$this->load->model('user_options_model');

		$raw = $this->input->post('layout');
		$decoded = is_string($raw) ? json_decode($raw, true) : null;
		$clean = $this->sanitize_layout($decoded);
		if ($clean === null) {
			$this->output
				->set_status_header(400)
				->set_content_type('application/json')
				->set_output(json_encode(array('ok' => false, 'error' => 'Invalid layout payload')));
			return;
		}

		$this->user_options_model->set_option('cockpit', 'layout', array('value' => json_encode($clean)));

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array('ok' => true, 'layout' => $clean)));
	}

	public function save_profiles()
	{
		require_post();
		$this->load->model('user_options_model');

		$raw = $this->input->post('profiles');
		$decoded = is_string($raw) ? json_decode($raw, true) : null;
		if (!is_array($decoded) || empty($decoded['profiles']) || !is_array($decoded['profiles'])) {
			$this->output
				->set_status_header(400)
				->set_content_type('application/json')
				->set_output(json_encode(array('ok' => false, 'error' => 'Invalid profiles payload')));
			return;
		}

		$clean_profiles = array();
		$count = 0;
		foreach ($decoded['profiles'] as $key => $entry) {
			if ($count >= 12) {
				break;
			}
			$clean_key = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $key);
			if ($clean_key === '' || !is_array($entry) || !isset($entry['layout'])) {
				continue;
			}
			$clean_layout = $this->sanitize_layout($entry['layout']);
			if ($clean_layout === null) {
				continue;
			}
			$name = trim(strip_tags((string) ($entry['name'] ?? $clean_key)));
			if ($name === '') {
				$name = $clean_key;
			}
			if (strlen($name) > 40) {
				$name = substr($name, 0, 40);
			}
			$clean_profiles[$clean_key] = array(
				'name' => $name,
				'layout' => $clean_layout,
			);
			$count++;
		}

		if (empty($clean_profiles)) {
			$this->output
				->set_status_header(400)
				->set_content_type('application/json')
				->set_output(json_encode(array('ok' => false, 'error' => 'No valid profiles supplied')));
			return;
		}

		$active = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($decoded['active'] ?? ''));
		if ($active === '' || !isset($clean_profiles[$active])) {
			$keys = array_keys($clean_profiles);
			$active = $keys[0];
		}

		$payload = array(
			'active' => $active,
			'profiles' => $clean_profiles,
		);

		$this->user_options_model->set_option('cockpit', 'profiles', array('value' => json_encode($payload)));
		$this->user_options_model->set_option('cockpit', 'layout', array('value' => json_encode($clean_profiles[$active]['layout'])));

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array('ok' => true, 'profiles' => $payload)));
	}

	public function spots_json()
	{
		$this->load->model('stations');
		$this->load->model('logbooks_model');
		$this->load->library('qra');
		$this->load->driver('cache', array('adapter' => 'file', 'backup' => 'file'));

		$active_station_id = (int) $this->stations->find_active();
		$station_grid = '';
		if ($active_station_id > 0) {
			$sp_q = $this->stations->profile($active_station_id);
			if ($sp_q && $sp_q->num_rows() > 0) {
				$station_grid = strtoupper(trim((string) ($sp_q->row()->station_gridsquare ?? '')));
			}
		}
		if ($station_grid === '') {
			$station_grid = strtoupper(trim((string) $this->session->userdata('user_locator')));
		}

		$home_lat = null;
		$home_lng = null;
		if (strlen($station_grid) >= 4) {
			$hloc = $this->qra->qra2latlong($station_grid);
			if (is_array($hloc) && count($hloc) >= 2 && ($hloc[0] != 0 || $hloc[1] != 0)) {
				$home_lat = (float) $hloc[0];
				$home_lng = (float) $hloc[1];
			}
		}

		$measurement_base = $this->session->userdata('user_measurement_base') ?: $this->config->item('measurement_base') ?: 'K';
		$unit_label = ($measurement_base === 'M') ? 'mi' : (($measurement_base === 'N') ? 'nmi' : 'km');

		// Cached upstream spot fetch (45s TTL)
		$raw_spots = $this->cache->get('cockpit_live_spots_v2');
		if (!is_array($raw_spots)) {
			$raw_spots = array();

			// 1. POTA Live Spots
			$pota_json = $this->fetch_url_fast('https://api.pota.app/spot/activator');
			if ($pota_json !== null) {
				$pota_rows = json_decode($pota_json, true);
				if (is_array($pota_rows)) {
					foreach (array_slice($pota_rows, 0, 35) as $p) {
						$call = strtoupper(trim((string) ($p['activator'] ?? '')));
						$freq_khz = is_numeric($p['frequency'] ?? null) ? (float) $p['frequency'] : 0;
						if ($call === '' || $freq_khz <= 0) {
							continue;
						}
						$freq_mhz = round($freq_khz / 1000, 4);
						$band = $this->freq_mhz_to_band($freq_mhz);
						$mode = strtoupper(trim((string) ($p['mode'] ?? 'SSB')));
						$grid = strtoupper(trim((string) ($p['grid6'] ?? ($p['grid4'] ?? ''))));
						$ts = !empty($p['spotTime']) ? strtotime((string) $p['spotTime'] . ' UTC') : time();
						$park_name = trim((string) ($p['name'] ?? ''));
						$pota_comment = trim((string) ($p['comments'] ?? ''));
						if ($pota_comment === '' && $park_name !== '') {
							$pota_comment = $park_name;
						}
						$raw_spots[] = array(
							'source' => 'pota',
							'call' => $call,
							'freq_mhz' => number_format($freq_mhz, 3, '.', ''),
							'band' => $band,
							'mode' => $mode,
							'grid' => $grid,
							'ref' => trim((string) ($p['reference'] ?? '')),
							'name' => '',
							'comment' => $pota_comment,
							'spotter' => strtoupper(trim((string) ($p['spotter'] ?? ''))),
							'timestamp' => $ts ?: time(),
						);
					}
				}
			}

			// 2. SOTA Live Spots (api-db2.sota.org.uk)
			$sota_json = $this->fetch_url_fast('https://api-db2.sota.org.uk/api/spots/25/all/all');
			if ($sota_json !== null) {
				$sota_rows = json_decode($sota_json, true);
				if (is_array($sota_rows)) {
					foreach (array_slice($sota_rows, 0, 25) as $s) {
						if (strtoupper((string) ($s['type'] ?? '')) === 'QRT') {
							continue;
						}
						$call = strtoupper(trim((string) ($s['activatorCallsign'] ?? '')));
						$freq_mhz = is_numeric($s['frequency'] ?? null) ? (float) $s['frequency'] : 0;
						if ($call === '' || $freq_mhz <= 0) {
							continue;
						}
						$band = $this->freq_mhz_to_band($freq_mhz);
						$mode = strtoupper(trim((string) ($s['mode'] ?? 'CW')));
						$summit_code = trim((string) ($s['summitCode'] ?? ''));
						$assoc_code = trim((string) ($s['associationCode'] ?? ''));
						$ref = (strpos($summit_code, '/') !== false || $assoc_code === '')
							? $summit_code
							: ($assoc_code . '/' . $summit_code);
						$ts_raw = trim((string) ($s['timeStamp'] ?? ''));
						if ($ts_raw !== '' && !preg_match('/(Z|UTC|[+\-]\d{2}:?\d{2})$/i', $ts_raw)) {
							$ts_raw .= ' UTC';
						}
						$ts = $ts_raw !== '' ? strtotime($ts_raw) : time();
						$sota_comment = trim((string) ($s['comments'] ?? ''));
						$summit_name = trim((string) ($s['summitName'] ?? ($s['summitDetails'] ?? '')));
						if ($sota_comment === '' && $summit_name !== '') {
							$sota_comment = $summit_name;
						}
						$raw_spots[] = array(
							'source' => 'sota',
							'call' => $call,
							'freq_mhz' => number_format($freq_mhz, 3, '.', ''),
							'band' => $band,
							'mode' => $mode,
							'grid' => '',
							'lat' => is_numeric($s['latitude'] ?? null) ? (float) $s['latitude'] : null,
							'lng' => is_numeric($s['longitude'] ?? null) ? (float) $s['longitude'] : null,
							'ref' => $ref !== '/' ? $ref : '',
							'name' => trim((string) ($s['activatorName'] ?? '')),
							'comment' => $sota_comment,
							'spotter' => strtoupper(trim((string) ($s['callsign'] ?? ''))),
							'timestamp' => $ts ?: time(),
						);
					}
				}
			}

			// 3. DX Cluster (configured dxcache_url if available)
			$dxc_url = trim((string) $this->optionslib->get_option('dxcache_url'));
			if ($dxc_url !== '') {
				$dxc_json = $this->fetch_url_fast(rtrim($dxc_url, '/') . '/spots/all');
				if ($dxc_json !== null) {
					$dxc_rows = json_decode($dxc_json, true);
					if (is_array($dxc_rows)) {
						foreach (array_slice($dxc_rows, 0, 35) as $d) {
							$call = strtoupper(trim((string) ($d['spotted'] ?? ($d['callsign'] ?? ''))));
							$freq_khz = is_numeric($d['frequency'] ?? null) ? (float) $d['frequency'] : 0;
							if ($call === '' || $freq_khz <= 0) {
								continue;
							}
							$freq_mhz = ($freq_khz > 1000) ? round($freq_khz / 1000, 4) : round($freq_khz, 4);
							$band = $this->freq_mhz_to_band($freq_mhz);
							$mode = strtoupper(trim((string) ($d['mode'] ?? '')));
							if ($mode === '') {
								$mode = $this->guess_mode_from_freq($freq_mhz);
							}
							$ts = !empty($d['when']) ? strtotime((string) $d['when']) : time();
							$raw_spots[] = array(
								'source' => 'dx',
								'call' => $call,
								'freq_mhz' => number_format($freq_mhz, 3, '.', ''),
								'band' => $band,
								'mode' => $mode,
								'grid' => strtoupper(trim((string) ($d['grid'] ?? ''))),
								'ref' => '',
								'name' => '',
								'comment' => trim((string) ($d['message'] ?? ($d['comment'] ?? ''))),
								'spotter' => strtoupper(trim((string) ($d['spotter'] ?? ''))),
								'timestamp' => $ts ?: time(),
							);
						}
					}
				}
			}

			usort($raw_spots, function ($a, $b) {
				return ((int) $b['timestamp']) - ((int) $a['timestamp']);
			});

			$this->cache->save('cockpit_live_spots_v2', $raw_spots, 45);
		}

		// Cross-check worked callsigns & band slots against active logbook
		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');
		$locations = $this->logbooks_model->list_logbook_relationships($active_logbook_id);
		$worked_calls = array();
		$worked_call_band = array();

		if (!empty($locations) && is_array($locations) && !empty($raw_spots)) {
			$calls_lookup = array();
			foreach ($raw_spots as $sp) {
				$calls_lookup[$sp['call']] = true;
			}
			$table = $this->config->item('table_name');
			$this->db->select('UPPER(COL_CALL) AS call_u, COL_BAND', false);
			$this->db->from($table);
			$this->db->where_in('station_id', $locations);
			$this->db->where_in('COL_CALL', array_keys($calls_lookup));
			foreach ($this->db->get()->result() as $w) {
				$cu = strtoupper(trim((string) $w->call_u));
				$worked_calls[$cu] = true;
				$worked_call_band[$cu . '|' . strtolower((string) $w->COL_BAND)] = true;
			}
		}

		$now = time();
		$enriched = array();
		foreach (array_slice($raw_spots, 0, 60) as $idx => $sp) {
			$age_min = max(0, (int) floor(($now - (int) $sp['timestamp']) / 60));
			$age_str = ($age_min < 60) ? ($age_min . 'm') : (floor($age_min / 60) . 'h');

			$lat = isset($sp['lat']) && is_numeric($sp['lat']) ? (float) $sp['lat'] : null;
			$lng = isset($sp['lng']) && is_numeric($sp['lng']) ? (float) $sp['lng'] : null;
			$dist = null;
			$dist_km = null;
			$bearing = null;
			if ($lat === null && !empty($sp['grid']) && strlen($sp['grid']) >= 4) {
				$gloc = $this->qra->qra2latlong($sp['grid']);
				if (is_array($gloc) && count($gloc) >= 2 && ($gloc[0] != 0 || $gloc[1] != 0)) {
					$lat = (float) $gloc[0];
					$lng = (float) $gloc[1];
				}
			}
			if ($lat !== null && $lng !== null) {
				if (!empty($sp['grid']) && $station_grid !== '' && strlen($station_grid) >= 4) {
					$d = $this->qra->distance($station_grid, $sp['grid'], $measurement_base);
					if (is_numeric($d) && (float) $d > 0) {
						$dist = round((float) $d, 0);
					}
					$dk = $this->qra->distance($station_grid, $sp['grid'], 'K');
					if (is_numeric($dk) && (float) $dk > 0) {
						$dist_km = round((float) $dk, 0);
					}
				} elseif ($home_lat !== null && $home_lng !== null && function_exists('distance')) {
					$d = distance($home_lat, $home_lng, $lat, $lng, $measurement_base);
					if (is_numeric($d) && (float) $d > 0) {
						$dist = round((float) $d, 0);
					}
					$dk = distance($home_lat, $home_lng, $lat, $lng, 'K');
					if (is_numeric($dk) && (float) $dk > 0) {
						$dist_km = round((float) $dk, 0);
					}
				}
				if ($home_lat !== null && $home_lng !== null && function_exists('get_bearing')) {
					$bearing = get_bearing($home_lat, $home_lng, $lat, $lng);
				}
			}

			$is_worked_call = isset($worked_calls[$sp['call']]);
			$is_worked_band = isset($worked_call_band[$sp['call'] . '|' . strtolower($sp['band'])]);

			$need = 'dx_covered';
			$need_label = 'DX';
			if ($sp['source'] === 'pota' && $sp['ref'] !== '') {
				$need = $is_worked_band ? 'worked' : 'pota';
				$need_label = 'POTA ' . $sp['ref'];
			} elseif ($sp['source'] === 'sota' && $sp['ref'] !== '') {
				$need = $is_worked_band ? 'worked' : 'sota';
				$need_label = 'SOTA ' . $sp['ref'];
			} elseif ($is_worked_band) {
				$need = 'worked';
				$need_label = 'Worked';
			}

			$enriched[] = array(
				'id' => 'api-' . ($idx + 1),
				'source' => $sp['source'],
				'call' => $sp['call'],
				'freq_mhz' => $sp['freq_mhz'],
				'band' => $sp['band'],
				'mode' => $sp['mode'],
				'grid' => $sp['grid'],
				'ref' => $sp['ref'],
				'name' => $sp['name'],
				'comment' => $sp['comment'],
				'spotter' => $sp['spotter'],
				'timestamp' => (int) $sp['timestamp'],
				'age' => $age_str,
				'lat' => $lat,
				'lng' => $lng,
				'distance' => $dist,
				'distance_km' => $dist_km,
				'unit' => $unit_label,
				'bearing' => $bearing,
				'need' => $need,
				'need_label' => $need_label,
			);
		}

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array(
				'ok' => true,
				'spots' => $enriched,
				'updated_at' => gmdate('H:i:s') . ' UTC',
			)));
	}

	public function solar_json()
	{
		$this->load->model('stations');
		$this->load->driver('cache', array('adapter' => 'file', 'backup' => 'file'));

		$active_station_id = (int) $this->stations->find_active();
		$station_grid = '';
		if ($active_station_id > 0) {
			$sp_q = $this->stations->profile($active_station_id);
			if ($sp_q && $sp_q->num_rows() > 0) {
				$station_grid = strtoupper(trim((string) ($sp_q->row()->station_gridsquare ?? '')));
			}
		}
		if ($station_grid === '') {
			$station_grid = strtoupper(trim((string) $this->session->userdata('user_locator')));
		}
		$grid_clean = preg_replace('/[^A-Z0-9]/', '', $station_grid);
		if (strlen($grid_clean) > 6) {
			$grid_clean = substr($grid_clean, 0, 6);
		}
		if (strlen($grid_clean) < 4) {
			$grid_clean = 'IO91';
		}

		$force = (string) $this->input->get('refresh') === '1';
		$cache_key = 'cockpit_solar_dxchronos_' . strtolower($grid_clean);
		$solar = $force ? false : $this->cache->get($cache_key);

		if (!is_array($solar)) {
			$url = 'http://37.27.191.168:8090/v1/solar?grid=' . rawurlencode($grid_clean);
			$raw = $this->fetch_url_fast($url);
			if ($raw !== null) {
				$decoded = json_decode($raw, true);
				if (is_array($decoded) && (isset($decoded['solarflux']) || isset($decoded['band_conditions']))) {
					$solar = $decoded;
					$this->cache->save($cache_key, $solar, 300);
				}
			}
		}

		if (!is_array($solar)) {
			$this->output
				->set_content_type('application/json')
				->set_output(json_encode(array(
					'ok' => false,
					'grid' => $grid_clean,
					'error' => 'Solar feed temporarily unavailable',
				)));
			return;
		}

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array(
				'ok' => true,
				'grid' => $grid_clean,
				'solar' => $solar,
			)));
	}

	private function fetch_url_fast($url)
	{
		if (!function_exists('curl_init')) {
			return null;
		}
		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 4,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_USERAGENT => 'Cloudlog-Cockpit/1.0',
		));
		$res = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		return ($res !== false && $code >= 200 && $code < 300) ? $res : null;
	}

	private function freq_mhz_to_band($mhz)
	{
		if ($mhz >= 1.8 && $mhz <= 2.0) return '160m';
		if ($mhz >= 3.5 && $mhz <= 4.0) return '80m';
		if ($mhz >= 5.0 && $mhz <= 5.5) return '60m';
		if ($mhz >= 7.0 && $mhz <= 7.3) return '40m';
		if ($mhz >= 10.1 && $mhz <= 10.15) return '30m';
		if ($mhz >= 14.0 && $mhz <= 14.35) return '20m';
		if ($mhz >= 18.068 && $mhz <= 18.168) return '17m';
		if ($mhz >= 21.0 && $mhz <= 21.45) return '15m';
		if ($mhz >= 24.89 && $mhz <= 24.99) return '12m';
		if ($mhz >= 28.0 && $mhz <= 29.7) return '10m';
		if ($mhz >= 50.0 && $mhz <= 54.0) return '6m';
		if ($mhz >= 70.0 && $mhz <= 70.5) return '4m';
		if ($mhz >= 144.0 && $mhz <= 148.0) return '2m';
		if ($mhz >= 430.0 && $mhz <= 440.0) return '70cm';
		return '20m';
	}

	private function guess_mode_from_freq($mhz)
	{
		$frac = $mhz - floor($mhz);
		if ($frac < 0.07) return 'CW';
		if ($frac < 0.11) return 'FT8';
		return 'SSB';
	}
}
