<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Commandpalette extends CI_Controller
{
	function __construct()
	{
		parent::__construct();

		$this->load->model('user_model');
		if (!$this->user_model->authorize(2)) {
			$this->output
				->set_status_header(401)
				->set_content_type('application/json')
				->set_output(json_encode(array('ok' => false, 'error' => 'Unauthorized')));
			exit;
		}
	}

	public function context()
	{
		$this->load->model('stations');
		$this->load->model('logbooks_model');

		$active_station_id = (int) $this->stations->find_active();
		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');

		$stations = array();
		$stations_q = $this->stations->all_of_user();
		if ($stations_q && $stations_q->num_rows() > 0) {
			foreach ($stations_q->result() as $row) {
				$stations[] = array(
					'id' => (int) $row->station_id,
					'name' => (string) $row->station_profile_name,
					'callsign' => strtoupper((string) $row->station_callsign),
					'grid' => strtoupper((string) ($row->station_gridsquare ?? '')),
					'active' => ((int) $row->station_id === $active_station_id),
				);
			}
		}

		$logbooks = array();
		$logbooks_q = $this->logbooks_model->show_all();
		if ($logbooks_q && $logbooks_q->num_rows() > 0) {
			foreach ($logbooks_q->result() as $row) {
				$logbooks[] = array(
					'id' => (int) $row->logbook_id,
					'name' => (string) $row->logbook_name,
					'active' => ((int) $row->logbook_id === $active_logbook_id),
				);
			}
		}

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array(
				'ok' => true,
				'active_station_id' => $active_station_id,
				'active_logbook_id' => $active_logbook_id,
				'stations' => $stations,
				'logbooks' => $logbooks,
			)));
	}

	public function switch_station()
	{
		require_post();

		$this->load->model('stations');
		$this->load->model('logbooks_model');

		$station_id = (int) $this->input->post('station_id');
		if ($station_id <= 0 || !$this->stations->check_station_is_accessible($station_id)) {
			$this->output
				->set_status_header(403)
				->set_content_type('application/json')
				->set_output(json_encode(array('ok' => false, 'error' => 'Station not accessible')));
			return;
		}

		$current_active = (int) $this->stations->find_active();
		$this->stations->set_active($current_active, $station_id);

		$active_logbook = (int) $this->session->userdata('active_station_logbook');
		if ($active_logbook > 0) {
			$this->logbooks_model->save_last_location($active_logbook, $station_id);
		}

		$this->user_model->update_session($this->session->userdata('user_id'));

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array('ok' => true, 'station_id' => $station_id)));
	}

	public function switch_logbook()
	{
		require_post();

		$this->load->model('logbooks_model');

		$logbook_id = (int) $this->input->post('logbook_id');
		if ($logbook_id <= 0 || !$this->logbooks_model->check_logbook_is_accessible($logbook_id)) {
			$this->output
				->set_status_header(403)
				->set_content_type('application/json')
				->set_output(json_encode(array('ok' => false, 'error' => 'Logbook not accessible')));
			return;
		}

		$result = $this->logbooks_model->switch_logbook($logbook_id);
		$this->user_model->update_session($this->session->userdata('user_id'));

		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array(
				'ok' => !empty($result['success']),
				'logbook_id' => $logbook_id,
			)));
	}
}
