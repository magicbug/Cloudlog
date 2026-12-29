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

	private function build_health_payload()
	{
		$this->load->model('logbooks_model');
		$this->load->model('stations');
		$this->load->model('LotwCert');

		$user_id = (int) $this->session->userdata('user_id');
		$user_row = $this->user_model->get_by_id($user_id)->row();
		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');
		$locations = $this->logbooks_model->list_logbook_relationships($active_logbook_id);

		$active_logbook_name = '';
		if ($active_logbook_id > 0) {
			$lb_q = $this->logbooks_model->logbook($active_logbook_id);
			if ($lb_q && $lb_q->num_rows() > 0) {
				$active_logbook_name = (string) $lb_q->row()->logbook_name;
			}
		}

		// Inspect station profiles for QRZ API key & HRDLog credentials
		$has_qrz_key = false;
		$has_hrdlog_key = false;
		$stations_q = $this->stations->all_of_user();
		if ($stations_q && $stations_q->num_rows() > 0) {
			foreach ($stations_q->result() as $stn) {
				if (!empty(trim((string) ($stn->qrzapikey ?? '')))) {
					$has_qrz_key = true;
				}
				if (!empty(trim((string) ($stn->hrdlog_code ?? ''))) && !empty(trim((string) ($stn->hrdlog_username ?? '')))) {
					$has_hrdlog_key = true;
				}
			}
		}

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

		// Aggregate QSO sync metrics in a single query
		$table = $this->config->item('table_name');
		$stats = (object) array(
			'total_qsos' => 0,
			'lotw_sent' => 0,
			'lotw_rcvd' => 0,
			'lotw_pending' => 0,
			'lotw_last_sent' => null,
			'lotw_last_rcvd' => null,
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
			'hrdlog_sent' => 0,
			'hrdlog_pending' => 0,
			'hrdlog_last_sent' => null,
		);

		if (!empty($locations) && is_array($locations)) {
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
			}
		}

		$total = (int) $stats->total_qsos;
		$pct = function ($val) use ($total) {
			return $total > 0 ? round(((int) $val / $total) * 100, 1) : 100;
		};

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
				'warning' => $expired_certs > 0
					? ($expired_certs . ' LoTW certificate(s) expired')
					: ($expiring_soon_certs > 0 ? ($expiring_soon_certs . ' LoTW certificate(s) expiring within 45 days') : ''),
				'primary_url' => site_url('lotw'),
				'primary_label' => 'Manage LoTW',
				'secondary_url' => site_url('lotw/import'),
				'secondary_label' => 'Download',
			),
			array(
				'key' => 'qrz',
				'name' => 'QRZ.com Logbook',
				'icon' => 'fas fa-address-book',
				'configured' => $has_qrz_key,
				'sent' => (int) $stats->qrz_sent,
				'pending' => (int) $stats->qrz_pending,
				'confirmed' => (int) $stats->qrz_rcvd,
				'pct' => $pct($stats->qrz_sent),
				'last_sent' => $stats->qrz_last_sent,
				'last_rcvd' => null,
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
				'pct' => $pct($stats->eqsl_sent),
				'last_sent' => $stats->eqsl_last_sent,
				'last_rcvd' => $stats->eqsl_last_rcvd,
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
				'pct' => $pct($stats->clublog_sent),
				'last_sent' => $stats->clublog_last_sent,
				'last_rcvd' => null,
				'warning' => '',
				'primary_url' => site_url('clublog/export'),
				'primary_label' => 'Sync Club Log',
				'secondary_url' => site_url('user/edit/' . $user_id),
				'secondary_label' => 'Credentials',
			),
			array(
				'key' => 'hrdlog',
				'name' => 'HRDLog.net',
				'icon' => 'fas fa-cloud-upload-alt',
				'configured' => $has_hrdlog_key,
				'sent' => (int) $stats->hrdlog_sent,
				'pending' => (int) $stats->hrdlog_pending,
				'confirmed' => null,
				'pct' => $pct($stats->hrdlog_sent),
				'last_sent' => $stats->hrdlog_last_sent,
				'last_rcvd' => null,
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
