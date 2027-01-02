<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Synccenter extends CI_Controller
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
		$data = $this->build_health_payload();
		$data['page_title'] = 'Logbook Health & Sync Centre';

		$is_htmx = (strtolower((string) $this->input->get_request_header('HX-Request')) === 'true')
			&& ($this->input->get_request_header('HX-Target') === 'syncCenterWrap');
		$data['is_htmx_partial'] = $is_htmx;

		if ($is_htmx) {
			$this->load->view('synccenter/index', $data);
			return;
		}

		$this->load->view('interface_assets/header', $data);
		$this->load->view('synccenter/index', $data);
		$this->load->view('interface_assets/footer');
	}

	public function status_json()
	{
		$payload = $this->build_health_payload();
		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array(
				'ok' => true,
				'summary' => $payload['summary'],
				'services' => $payload['services'],
				'lotw_certs' => $payload['lotw_certs'],
				'checked_at' => gmdate('Y-m-d H:i:s') . ' UTC',
			)));
	}

	public function pending($service = '')
	{
		$service = strtolower(trim((string) $service));
		$allowed = array(
			'lotw' => array(
				'name' => 'Logbook of the World (LoTW)',
				'status_col' => 'COL_LOTW_QSL_SENT',
				'pending_sql' => "(COL_LOTW_QSL_SENT IS NULL OR COL_LOTW_QSL_SENT NOT IN ('Y','I'))",
			),
			'qrz' => array(
				'name' => 'QRZ.com Logbook',
				'status_col' => 'COL_QRZCOM_QSO_UPLOAD_STATUS',
				'pending_sql' => "(COL_QRZCOM_QSO_UPLOAD_STATUS IS NULL OR COL_QRZCOM_QSO_UPLOAD_STATUS IN ('','N','M'))",
			),
			'eqsl' => array(
				'name' => 'eQSL.cc',
				'status_col' => 'COL_EQSL_QSL_SENT',
				'pending_sql' => "(COL_EQSL_QSL_SENT IS NULL OR COL_EQSL_QSL_SENT NOT IN ('Y','I'))",
			),
			'clublog' => array(
				'name' => 'Club Log',
				'status_col' => 'COL_CLUBLOG_QSO_UPLOAD_STATUS',
				'pending_sql' => "(COL_CLUBLOG_QSO_UPLOAD_STATUS IS NULL OR COL_CLUBLOG_QSO_UPLOAD_STATUS IN ('','N','M'))",
			),
			'hrdlog' => array(
				'name' => 'HRDLog.net',
				'status_col' => 'COL_HRDLOG_QSO_UPLOAD_STATUS',
				'pending_sql' => "(COL_HRDLOG_QSO_UPLOAD_STATUS IS NULL OR COL_HRDLOG_QSO_UPLOAD_STATUS IN ('','N','M'))",
			),
		);

		if (!isset($allowed[$service])) {
			show_404();
			return;
		}

		$this->load->model('logbooks_model');
		$this->load->model('stations');

		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');
		$locations = $this->logbooks_model->list_logbook_relationships($active_logbook_id);
		$cfg = $allowed[$service];
		$table = $this->config->item('table_name');

		// Filter to stations eligible for each service (keys, certs, and per-station sync flags)
		$station_meta = array();
		$eligible_locations = is_array($locations) ? $locations : array();
		$stations_q = $this->stations->all_of_user();
		$qrz_station_ids = array();
		$hrdlog_station_ids = array();
		$clublog_station_ids = array();
		$eqsl_station_ids = array();
		if ($stations_q && $stations_q->num_rows() > 0) {
			foreach ($stations_q->result() as $stn) {
				$sid = (int) $stn->station_id;
				$has_qrz = !empty(trim((string) ($stn->qrzapikey ?? '')));
				$has_hrd = !empty(trim((string) ($stn->hrdlog_code ?? ''))) && !empty(trim((string) ($stn->hrdlog_username ?? '')));
				$has_cl_sync = ((int) ($stn->clublogcron ?? 0) === 1) || ((int) ($stn->clublogrealtime ?? 0) === 1);
				$has_eqsl_nick = !empty(trim((string) ($stn->eqslqthnickname ?? '')));
				$station_meta[$sid] = array(
					'name' => (string) $stn->station_profile_name,
					'callsign' => strtoupper((string) $stn->station_callsign),
					'has_qrz' => $has_qrz,
					'has_hrdlog' => $has_hrd,
					'has_clublog' => $has_cl_sync,
					'has_eqsl' => $has_eqsl_nick,
				);
				if ($has_qrz) {
					$qrz_station_ids[] = $sid;
				}
				if ($has_hrd) {
					$hrdlog_station_ids[] = $sid;
				}
				if ($has_cl_sync) {
					$clublog_station_ids[] = $sid;
				}
				if ($has_eqsl_nick) {
					$eqsl_station_ids[] = $sid;
				}
			}
		}

		if ($service === 'qrz') {
			$eligible_locations = array_values(array_intersect($eligible_locations, $qrz_station_ids));
		} elseif ($service === 'hrdlog') {
			$eligible_locations = array_values(array_intersect($eligible_locations, $hrdlog_station_ids));
		} elseif ($service === 'clublog') {
			$eligible_locations = array_values(array_intersect($eligible_locations, $clublog_station_ids));
		} elseif ($service === 'eqsl') {
			$eligible_locations = array_values(array_intersect($eligible_locations, $eqsl_station_ids));
		} elseif ($service === 'lotw') {
			$this->load->model('LotwCert');
			$certs_q = $this->LotwCert->lotw_certs((int) $this->session->userdata('user_id'));
			$cert_calls = array();
			if ($certs_q && $certs_q->num_rows() > 0) {
				foreach ($certs_q->result() as $c) {
					if (empty($c->archived)) {
						$cert_calls[strtoupper(trim((string) $c->callsign))] = true;
					}
				}
			}
			if (!empty($cert_calls)) {
				$lotw_station_ids = array();
				foreach ($station_meta as $sid => $sm) {
					if (isset($cert_calls[$sm['callsign']])) {
						$lotw_station_ids[] = $sid;
					}
				}
				$eligible_locations = array_values(array_intersect($eligible_locations, $lotw_station_ids));
			}
		}

		$station_breakdown = array();
		$pending_qsos = array();
		$total_pending = 0;

		if (!empty($eligible_locations)) {
			// Per-station pending breakdown
			$this->db->select('station_id, COUNT(*) AS cnt', false);
			$this->db->from($table);
			$this->db->where_in('station_id', $eligible_locations);
			$this->db->where($cfg['pending_sql'], null, false);
			$this->db->group_by('station_id');
			$this->db->order_by('cnt', 'DESC');
			foreach ($this->db->get()->result() as $b) {
				$sid = (int) $b->station_id;
				$cnt = (int) $b->cnt;
				$total_pending += $cnt;
				$station_breakdown[] = array(
					'station_id' => $sid,
					'name' => $station_meta[$sid]['name'] ?? ('Station #' . $sid),
					'callsign' => $station_meta[$sid]['callsign'] ?? '',
					'count' => $cnt,
				);
			}

			// Most recent 50 pending QSOs
			$this->db->select('COL_PRIMARY_KEY, COL_TIME_ON, COL_CALL, COL_BAND, COL_MODE, COL_SUBMODE, COL_SAT_NAME, station_id, ' . $cfg['status_col'] . ' AS sync_status', false);
			$this->db->from($table);
			$this->db->where_in('station_id', $eligible_locations);
			$this->db->where($cfg['pending_sql'], null, false);
			$this->db->order_by('COL_TIME_ON', 'DESC');
			$this->db->limit(50);
			$pending_qsos = $this->db->get()->result();
		}

		$data = array(
			'service_key' => $service,
			'service_name' => $cfg['name'],
			'total_pending' => $total_pending,
			'station_breakdown' => $station_breakdown,
			'pending_qsos' => $pending_qsos,
			'station_meta' => $station_meta,
		);

		$this->load->view('synccenter/pending_modal', $data);
	}

	private function build_health_payload()
	{
		$this->load->model('logbooks_model');
		$this->load->model('stations');
		$this->load->model('LotwCert');

		$user_id = (int) $this->session->userdata('user_id');
		$user_row = $this->user_model->get_by_id($user_id)->row();
		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');
		$locations = $this->logbooks_model->list_logbook_relationships($active_logbook_id);
		$locations = is_array($locations) ? $locations : array();

		$active_logbook_name = '';
		if ($active_logbook_id > 0) {
			$lb_q = $this->logbooks_model->logbook($active_logbook_id);
			if ($lb_q && $lb_q->num_rows() > 0) {
				$active_logbook_name = (string) $lb_q->row()->logbook_name;
			}
		}

		// Inspect station profiles in this logbook for per-station keys & sync toggles
		$qrz_station_ids = array();
		$hrdlog_station_ids = array();
		$clublog_station_ids = array();
		$eqsl_station_ids = array();
		$logbook_station_calls = array();
		$stations_q = $this->stations->all_of_user();
		if ($stations_q && $stations_q->num_rows() > 0) {
			foreach ($stations_q->result() as $stn) {
				$sid = (int) $stn->station_id;
				if (!empty($locations) && !in_array($sid, $locations, false)) {
					continue;
				}
				$logbook_station_calls[$sid] = strtoupper(trim((string) $stn->station_callsign));
				if (!empty(trim((string) ($stn->qrzapikey ?? '')))) {
					$qrz_station_ids[] = $sid;
				}
				if (!empty(trim((string) ($stn->hrdlog_code ?? ''))) && !empty(trim((string) ($stn->hrdlog_username ?? '')))) {
					$hrdlog_station_ids[] = $sid;
				}
				if (((int) ($stn->clublogcron ?? 0) === 1) || ((int) ($stn->clublogrealtime ?? 0) === 1)) {
					$clublog_station_ids[] = $sid;
				}
				if (!empty(trim((string) ($stn->eqslqthnickname ?? '')))) {
					$eqsl_station_ids[] = $sid;
				}
			}
		}

		$has_qrz_key = count($qrz_station_ids) > 0;
		$has_hrdlog_key = count($hrdlog_station_ids) > 0;

		// Inspect LoTW certificates
		$lotw_certs = array();
		$expired_certs = 0;
		$expiring_soon_certs = 0;
		$certs_q = $this->LotwCert->lotw_certs($user_id);
		$now_ts = time();
		if ($certs_q && $certs_q->num_rows() > 0) {
			foreach ($certs_q->result() as $cert) {
				if (!empty($cert->archived)) {
					continue;
				}
				$exp_ts = !empty($cert->date_expires) ? strtotime($cert->date_expires) : false;
				$days_left = $exp_ts ? (int) floor(($exp_ts - $now_ts) / 86400) : null;
				$status = 'valid';
				if ($days_left !== null) {
					if ($days_left < 0) {
						$status = 'expired';
						$expired_certs++;
					} elseif ($days_left <= 45) {
						$status = 'expiring';
						$expiring_soon_certs++;
					}
				}
				$lotw_certs[] = array(
					'callsign' => strtoupper((string) $cert->callsign),
					'dxcc' => (string) ($cert->cert_dxcc ?? ''),
					'date_expires' => (string) ($cert->date_expires ?? ''),
					'last_upload' => (string) ($cert->last_upload ?? ''),
					'days_left' => $days_left,
					'status' => $status,
				);
			}
		}

		$has_lotw = !empty(trim((string) ($user_row->user_lotw_name ?? ''))) || count($lotw_certs) > 0;
		$has_eqsl = !empty(trim((string) ($user_row->user_eqsl_name ?? ''))) && !empty(trim((string) ($user_row->user_eqsl_password ?? '')));
		$has_clublog = !empty(trim((string) ($user_row->user_clublog_name ?? '')));

		// Determine which station profiles in this logbook have an active LoTW cert
		$lotw_station_ids = array();
		if (!empty($lotw_certs)) {
			$cert_calls = array();
			foreach ($lotw_certs as $lc) {
				$cert_calls[$lc['callsign']] = true;
			}
			foreach ($logbook_station_calls as $sid => $scall) {
				if (isset($cert_calls[$scall])) {
					$lotw_station_ids[] = $sid;
				}
			}
		}

		// Aggregate QSO sync metrics
		$table = $this->config->item('table_name');
		$stats = (object) array(
			'total_qsos' => 0,
			'lotw_sent' => 0,
			'lotw_rcvd' => 0,
			'lotw_pending' => 0,
			'lotw_last_sent' => null,
			'lotw_last_rcvd' => null,
			'qrz_total' => 0,
			'qrz_sent' => 0,
			'qrz_rcvd' => 0,
			'qrz_pending' => 0,
			'qrz_last_sent' => null,
			'eqsl_sent' => 0,
			'eqsl_rcvd' => 0,
			'eqsl_pending' => 0,
			'eqsl_last_sent' => null,
			'eqsl_last_rcvd' => null,
			'clublog_sent' => 0,
			'clublog_rcvd' => 0,
			'clublog_pending' => 0,
			'clublog_last_sent' => null,
			'hrdlog_total' => 0,
			'hrdlog_sent' => 0,
			'hrdlog_pending' => 0,
			'hrdlog_last_sent' => null,
		);

		if (!empty($locations)) {
			$this->db->select("
				COUNT(*) AS total_qsos,
				SUM(CASE WHEN COL_LOTW_QSL_SENT = 'Y' THEN 1 ELSE 0 END) AS lotw_sent,
				SUM(CASE WHEN COL_LOTW_QSL_RCVD = 'Y' THEN 1 ELSE 0 END) AS lotw_rcvd,
				SUM(CASE WHEN COL_LOTW_QSL_SENT IS NULL OR COL_LOTW_QSL_SENT NOT IN ('Y','I') THEN 1 ELSE 0 END) AS lotw_pending,
				MAX(COL_LOTW_QSLSDATE) AS lotw_last_sent,
				MAX(COL_LOTW_QSLRDATE) AS lotw_last_rcvd,

				SUM(CASE WHEN COL_QRZCOM_QSO_UPLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS qrz_sent,
				SUM(CASE WHEN COL_QRZCOM_QSO_DOWNLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS qrz_rcvd,
				SUM(CASE WHEN COL_QRZCOM_QSO_UPLOAD_STATUS IS NULL OR COL_QRZCOM_QSO_UPLOAD_STATUS IN ('','N','M') THEN 1 ELSE 0 END) AS qrz_pending,
				MAX(COL_QRZCOM_QSO_UPLOAD_DATE) AS qrz_last_sent,

				SUM(CASE WHEN COL_EQSL_QSL_SENT = 'Y' THEN 1 ELSE 0 END) AS eqsl_sent,
				SUM(CASE WHEN COL_EQSL_QSL_RCVD = 'Y' THEN 1 ELSE 0 END) AS eqsl_rcvd,
				SUM(CASE WHEN COL_EQSL_QSL_SENT IS NULL OR COL_EQSL_QSL_SENT NOT IN ('Y','I') THEN 1 ELSE 0 END) AS eqsl_pending,
				MAX(COL_EQSL_QSLSDATE) AS eqsl_last_sent,
				MAX(COL_EQSL_QSLRDATE) AS eqsl_last_rcvd,

				SUM(CASE WHEN COL_CLUBLOG_QSO_UPLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS clublog_sent,
				SUM(CASE WHEN COL_CLUBLOG_QSO_DOWNLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS clublog_rcvd,
				SUM(CASE WHEN COL_CLUBLOG_QSO_UPLOAD_STATUS IS NULL OR COL_CLUBLOG_QSO_UPLOAD_STATUS IN ('','N','M') THEN 1 ELSE 0 END) AS clublog_pending,
				MAX(COL_CLUBLOG_QSO_UPLOAD_DATE) AS clublog_last_sent,

				SUM(CASE WHEN COL_HRDLOG_QSO_UPLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS hrdlog_sent,
				SUM(CASE WHEN COL_HRDLOG_QSO_UPLOAD_STATUS IS NULL OR COL_HRDLOG_QSO_UPLOAD_STATUS IN ('','N','M') THEN 1 ELSE 0 END) AS hrdlog_pending,
				MAX(COL_HRDLOG_QSO_UPLOAD_DATE) AS hrdlog_last_sent
			", false);
			$this->db->from($table);
			$this->db->where_in('station_id', $locations);
			$row = $this->db->get()->row();
			if ($row) {
				$stats = $row;
				$stats->qrz_total = (int) $row->total_qsos;
				$stats->hrdlog_total = (int) $row->total_qsos;
			}

			// Scope LoTW pending to station profiles that have a matching LoTW certificate
			if (!empty($lotw_certs)) {
				if (empty($lotw_station_ids)) {
					$stats->lotw_pending = 0;
				} elseif (count($lotw_station_ids) < count($locations)) {
					$this->db->select("SUM(CASE WHEN COL_LOTW_QSL_SENT IS NULL OR COL_LOTW_QSL_SENT NOT IN ('Y','I') THEN 1 ELSE 0 END) AS lotw_pending", false);
					$this->db->from($table);
					$this->db->where_in('station_id', $lotw_station_ids);
					$lotw_p_row = $this->db->get()->row();
					if ($lotw_p_row) {
						$stats->lotw_pending = (int) $lotw_p_row->lotw_pending;
					}
				}
			}

			// Scope QRZ pending & totals strictly to station profiles with a QRZ API key
			if (!$has_qrz_key) {
				$stats->qrz_pending = 0;
			} elseif (count($qrz_station_ids) < count($locations)) {
				$this->db->select("
					COUNT(*) AS qrz_total,
					SUM(CASE WHEN COL_QRZCOM_QSO_UPLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS qrz_sent,
					SUM(CASE WHEN COL_QRZCOM_QSO_DOWNLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS qrz_rcvd,
					SUM(CASE WHEN COL_QRZCOM_QSO_UPLOAD_STATUS IS NULL OR COL_QRZCOM_QSO_UPLOAD_STATUS IN ('','N','M') THEN 1 ELSE 0 END) AS qrz_pending,
					MAX(COL_QRZCOM_QSO_UPLOAD_DATE) AS qrz_last_sent
				", false);
				$this->db->from($table);
				$this->db->where_in('station_id', $qrz_station_ids);
				$qrz_row = $this->db->get()->row();
				if ($qrz_row) {
					$stats->qrz_total = (int) $qrz_row->qrz_total;
					$stats->qrz_sent = (int) $qrz_row->qrz_sent;
					$stats->qrz_rcvd = (int) $qrz_row->qrz_rcvd;
					$stats->qrz_pending = (int) $qrz_row->qrz_pending;
					$stats->qrz_last_sent = $qrz_row->qrz_last_sent;
				}
			}

			// Scope HRDLog pending & totals strictly to station profiles with HRDLog credentials
			if (!$has_hrdlog_key) {
				$stats->hrdlog_pending = 0;
			} elseif (count($hrdlog_station_ids) < count($locations)) {
				$this->db->select("
					COUNT(*) AS hrdlog_total,
					SUM(CASE WHEN COL_HRDLOG_QSO_UPLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS hrdlog_sent,
					SUM(CASE WHEN COL_HRDLOG_QSO_UPLOAD_STATUS IS NULL OR COL_HRDLOG_QSO_UPLOAD_STATUS IN ('','N','M') THEN 1 ELSE 0 END) AS hrdlog_pending,
					MAX(COL_HRDLOG_QSO_UPLOAD_DATE) AS hrdlog_last_sent
				", false);
				$this->db->from($table);
				$this->db->where_in('station_id', $hrdlog_station_ids);
				$hrd_row = $this->db->get()->row();
				if ($hrd_row) {
					$stats->hrdlog_total = (int) $hrd_row->hrdlog_total;
					$stats->hrdlog_sent = (int) $hrd_row->hrdlog_sent;
					$stats->hrdlog_pending = (int) $hrd_row->hrdlog_pending;
					$stats->hrdlog_last_sent = $hrd_row->hrdlog_last_sent;
				}
			}

			// Scope eQSL pending strictly to stations with an eQSL QTH Nickname
			if (!$has_eqsl || empty($eqsl_station_ids)) {
				$stats->eqsl_pending = 0;
			} elseif (count($eqsl_station_ids) < count($locations)) {
				$this->db->select("
					COUNT(*) AS eqsl_total,
					SUM(CASE WHEN COL_EQSL_QSL_SENT = 'Y' THEN 1 ELSE 0 END) AS eqsl_sent,
					SUM(CASE WHEN COL_EQSL_QSL_RCVD = 'Y' THEN 1 ELSE 0 END) AS eqsl_rcvd,
					SUM(CASE WHEN COL_EQSL_QSL_SENT IS NULL OR COL_EQSL_QSL_SENT NOT IN ('Y','I') THEN 1 ELSE 0 END) AS eqsl_pending,
					MAX(COL_EQSL_QSLSDATE) AS eqsl_last_sent,
					MAX(COL_EQSL_QSLRDATE) AS eqsl_last_rcvd
				", false);
				$this->db->from($table);
				$this->db->where_in('station_id', $eqsl_station_ids);
				$eqsl_row = $this->db->get()->row();
				if ($eqsl_row) {
					$stats->eqsl_total = (int) $eqsl_row->eqsl_total;
					$stats->eqsl_sent = (int) $eqsl_row->eqsl_sent;
					$stats->eqsl_rcvd = (int) $eqsl_row->eqsl_rcvd;
					$stats->eqsl_pending = (int) $eqsl_row->eqsl_pending;
					$stats->eqsl_last_sent = $eqsl_row->eqsl_last_sent;
					$stats->eqsl_last_rcvd = $eqsl_row->eqsl_last_rcvd;
				}
			}

			// Scope Club Log pending strictly to stations enabled for Club Log upload (clublogcron or clublogrealtime)
			if (!$has_clublog || empty($clublog_station_ids)) {
				$stats->clublog_pending = 0;
			} elseif (count($clublog_station_ids) < count($locations)) {
				$this->db->select("
					COUNT(*) AS clublog_total,
					SUM(CASE WHEN COL_CLUBLOG_QSO_UPLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS clublog_sent,
					SUM(CASE WHEN COL_CLUBLOG_QSO_DOWNLOAD_STATUS = 'Y' THEN 1 ELSE 0 END) AS clublog_rcvd,
					SUM(CASE WHEN COL_CLUBLOG_QSO_UPLOAD_STATUS IS NULL OR COL_CLUBLOG_QSO_UPLOAD_STATUS IN ('','N','M') THEN 1 ELSE 0 END) AS clublog_pending,
					MAX(COL_CLUBLOG_QSO_UPLOAD_DATE) AS clublog_last_sent
				", false);
				$this->db->from($table);
				$this->db->where_in('station_id', $clublog_station_ids);
				$cl_row = $this->db->get()->row();
				if ($cl_row) {
					$stats->clublog_total = (int) $cl_row->clublog_total;
					$stats->clublog_sent = (int) $cl_row->clublog_sent;
					$stats->clublog_rcvd = (int) $cl_row->clublog_rcvd;
					$stats->clublog_pending = (int) $cl_row->clublog_pending;
					$stats->clublog_last_sent = $cl_row->clublog_last_sent;
				}
			}

			// Never report pending QSOs for unconfigured LoTW
			if (!$has_lotw) {
				$stats->lotw_pending = 0;
			}
		}

		$total = (int) $stats->total_qsos;
		$pct = function ($val, $denom = null) use ($total) {
			$d = ($denom !== null) ? (int) $denom : $total;
			return $d > 0 ? round(((int) $val / $d) * 100, 1) : 100;
		};

		$qrz_scope_note = ($has_qrz_key && count($qrz_station_ids) < count($locations))
			? ('Counting ' . count($qrz_station_ids) . ' of ' . count($locations) . ' stations with a QRZ API key')
			: '';
		$hrd_scope_note = ($has_hrdlog_key && count($hrdlog_station_ids) < count($locations))
			? ('Counting ' . count($hrdlog_station_ids) . ' of ' . count($locations) . ' stations with HRDLog configured')
			: '';

		$services = array(
			array(
				'key' => 'lotw',
				'name' => 'Logbook of the World (LoTW)',
				'icon' => 'fas fa-certificate',
				'configured' => $has_lotw,
				'sent' => (int) $stats->lotw_sent,
				'pending' => (int) $stats->lotw_pending,
				'confirmed' => (int) $stats->lotw_rcvd,
				'pct' => $pct($stats->lotw_sent),
				'last_sent' => $stats->lotw_last_sent,
				'last_rcvd' => $stats->lotw_last_rcvd,
				'scope_note' => '',
				'warning' => $expired_certs > 0
					? ($expired_certs . ' LoTW certificate(s) expired')
					: ($expiring_soon_certs > 0 ? ($expiring_soon_certs . ' LoTW certificate(s) expiring within 45 days') : ''),
				'primary_url' => site_url('lotw'),
				'primary_label' => 'Manage & Sync',
				'secondary_url' => site_url('lotw/cert_upload'),
				'secondary_label' => 'Upload Cert',
			),
			array(
				'key' => 'qrz',
				'name' => 'QRZ.com Logbook',
				'icon' => 'fas fa-address-book',
				'configured' => $has_qrz_key,
				'sent' => (int) $stats->qrz_sent,
				'pending' => (int) $stats->qrz_pending,
				'confirmed' => (int) $stats->qrz_rcvd,
				'pct' => $pct($stats->qrz_sent, $stats->qrz_total),
				'last_sent' => $stats->qrz_last_sent,
				'last_rcvd' => null,
				'scope_note' => $qrz_scope_note,
				'warning' => '',
				'primary_url' => site_url('qrz/export'),
				'primary_label' => 'Upload / Sync',
				'secondary_url' => site_url('station'),
				'secondary_label' => 'API Keys',
			),
			array(
				'key' => 'eqsl',
				'name' => 'eQSL.cc',
				'icon' => 'fas fa-at',
				'configured' => $has_eqsl,
				'sent' => (int) $stats->eqsl_sent,
				'pending' => (int) $stats->eqsl_pending,
				'confirmed' => (int) $stats->eqsl_rcvd,
				'pct' => $pct($stats->eqsl_sent, isset($stats->eqsl_total) ? $stats->eqsl_total : null),
				'last_sent' => $stats->eqsl_last_sent,
				'last_rcvd' => $stats->eqsl_last_rcvd,
				'scope_note' => ($has_eqsl && count($eqsl_station_ids) < count($locations))
					? ('Counting ' . count($eqsl_station_ids) . ' of ' . count($locations) . ' stations with an eQSL QTH Nickname')
					: '',
				'warning' => '',
				'primary_url' => site_url('eqsl/export'),
				'primary_label' => 'Upload',
				'secondary_url' => site_url('eqsl/import'),
				'secondary_label' => 'Download',
			),
			array(
				'key' => 'clublog',
				'name' => 'Club Log',
				'icon' => 'fas fa-globe',
				'configured' => $has_clublog,
				'sent' => (int) $stats->clublog_sent,
				'pending' => (int) $stats->clublog_pending,
				'confirmed' => (int) $stats->clublog_rcvd,
				'pct' => $pct($stats->clublog_sent, isset($stats->clublog_total) ? $stats->clublog_total : null),
				'last_sent' => $stats->clublog_last_sent,
				'last_rcvd' => null,
				'scope_note' => ($has_clublog && count($clublog_station_ids) < count($locations))
					? ('Counting ' . count($clublog_station_ids) . ' of ' . count($locations) . ' stations enabled for Club Log upload')
					: ($has_clublog ? 'Uploads automatically via scheduled Club Log cron' : ''),
				'warning' => '',
				'primary_url' => site_url('user/edit/' . $user_id),
				'primary_label' => 'Account Settings',
				'secondary_url' => site_url('adif'),
				'secondary_label' => 'ADIF Export',
			),
			array(
				'key' => 'hrdlog',
				'name' => 'HRDLog.net',
				'icon' => 'fas fa-cloud-upload-alt',
				'configured' => $has_hrdlog_key,
				'sent' => (int) $stats->hrdlog_sent,
				'pending' => (int) $stats->hrdlog_pending,
				'confirmed' => null,
				'pct' => $pct($stats->hrdlog_sent, $stats->hrdlog_total),
				'last_sent' => $stats->hrdlog_last_sent,
				'last_rcvd' => null,
				'scope_note' => $hrd_scope_note,
				'warning' => '',
				'primary_url' => site_url('hrdlog/export'),
				'primary_label' => 'Upload',
				'secondary_url' => site_url('station'),
				'secondary_label' => 'Station Keys',
			),
		);

		$configured_count = 0;
		$total_pending_configured = 0;
		foreach ($services as $svc) {
			if ($svc['configured']) {
				$configured_count++;
				$total_pending_configured += $svc['pending'];
			}
		}

		$overall_status = 'healthy';
		if ($expired_certs > 0) {
			$overall_status = 'action_required';
		} elseif ($expiring_soon_certs > 0 || $total_pending_configured > 0) {
			$overall_status = 'attention';
		}

		return array(
			'summary' => array(
				'logbook_name' => $active_logbook_name ?: 'Active Logbook',
				'total_qsos' => $total,
				'configured_services' => $configured_count,
				'total_pending_configured' => $total_pending_configured,
				'expired_certs' => $expired_certs,
				'expiring_soon_certs' => $expiring_soon_certs,
				'overall_status' => $overall_status,
			),
			'services' => $services,
			'lotw_certs' => $lotw_certs,
		);
	}
}
