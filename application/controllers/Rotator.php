<?php if (! defined('BASEPATH')) exit('No direct script access allowed');

class Rotator extends CI_Controller {

	function __construct()
	{
		parent::__construct();
		$this->load->model('user_model');
		if (!$this->user_model->authorize(2)) {
			$this->session->set_flashdata('notice', 'You\'re not allowed to do that!');
			redirect('dashboard');
		}
		$this->load->model('rotator_model');
	}

	function status() {
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}
		$query = $this->rotator_model->status();
		if ($query->num_rows() > 0) {
			echo '<tr class="titles">';
			echo '<td>Rotator</td>';
			echo '<td>Azimuth</td>';
			echo '<td>Elevation</td>';
			echo '<td>Timestamp</td>';
			echo '<td>Options</td>';
			echo '</tr>';
			foreach ($query->result() as $row) {
				echo '<tr>';
				echo '<td>' . htmlspecialchars($row->rotator, ENT_QUOTES, 'UTF-8') . '</td>';
				echo '<td>' . ($row->azimuth === null ? '—' : htmlspecialchars($row->azimuth, ENT_QUOTES, 'UTF-8') . '°') . '</td>';
				echo '<td>' . ($row->elevation === null ? '—' : htmlspecialchars($row->elevation, ENT_QUOTES, 'UTF-8') . '°') . '</td>';
				$phpdate = strtotime($row->timestamp);
				echo '<td>' . date('H:i:s d-m-y', $phpdate) . '</td>';
				echo '<td><a href="' . site_url('rotator/delete') . '/' . $row->id . '" class="btn btn-danger"> <i class="fas fa-trash-alt"></i> Delete</a></td>';
				echo '</tr>';
			}
		} else {
			echo '<tr>';
			echo '<td colspan="5">No rotators found. Start Cloudlog Aurora with a configured rotator to populate this list.</td>';
			echo '</tr>';
		}
	}

	function delete($id) {
		if (!$this->user_model->authorize(3)) {
			$this->session->set_flashdata('notice', 'You\'re not allowed to do that!');
			redirect('dashboard');
		}

		$this->rotator_model->delete($id);
		$this->session->set_flashdata('message', 'Rotator Deleted');
		redirect('radio');
	}

	function compass() {
		$data['page_title'] = 'Rotator Compass';
		$data['rotators'] = $this->db->table_exists('rotators') ? $this->rotator_model->rotators()->result() : array();
		$this->load->view('rotator/compass', $data);
	}

	function json($id = null) {
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}
		$this->output->set_header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
		$this->output->set_header('Pragma: no-cache');
		header('Content-Type: application/json');

		if (!$this->db->table_exists('rotators')) {
			echo json_encode(array('ok' => false, 'error' => 'rotators_unavailable'));
			return;
		}

		if ($id === null || $id === '') {
			$rows = array();
			foreach ($this->rotator_model->rotators()->result() as $row) {
				$rows[] = array(
					'id' => (int) $row->id,
					'rotator' => $row->rotator,
				);
			}
			echo json_encode(array('ok' => true, 'rotators' => $rows));
			return;
		}

		$query = $this->rotator_model->rotator_status($id);
		if ($query->num_rows() == 0) {
			echo json_encode(array('ok' => false, 'error' => 'not_found'));
			return;
		}

		$row = $query->row();
		echo json_encode(array(
			'ok' => true,
			'id' => (int) $row->id,
			'rotator' => $row->rotator,
			'azimuth' => $row->azimuth === null ? null : (float) $row->azimuth,
			'elevation' => $row->elevation === null ? null : (float) $row->elevation,
			'timestamp' => $row->timestamp,
		));
	}

	function target() {
		header('Content-Type: application/json');

		$callsign = strtoupper(trim((string) xss_clean($this->input->post('callsign'))));
		$locator = strtoupper(trim((string) xss_clean($this->input->post('locator'))));
		$station_id = xss_clean($this->input->post('stationProfile'));
		$my_grid = strtoupper(trim((string) xss_clean($this->input->post('my_grid'))));

		$home = $this->resolve_home_grid($station_id, $my_grid);
		if ($home === '' || strlen($home) < 4) {
			echo json_encode(array('ok' => false, 'error' => 'no_home_grid', 'message' => 'No home grid is set for this station.'));
			return;
		}

		$this->load->library('Qra');
		$home_ll = qra2latlong($home);
		if ($home_ll === false) {
			echo json_encode(array('ok' => false, 'error' => 'no_home_grid', 'message' => 'Home grid could not be converted to a position.'));
			return;
		}

		$result = array(
			'ok' => false,
			'bearing' => null,
			'distance' => null,
			'source' => '',
			'label' => '',
			'locator' => '',
			'entity' => '',
			'home_grid' => $home,
		);

		if ($locator !== '' && strlen($locator) >= 4) {
			$their_ll = qra2latlong($locator);
			if ($their_ll !== false) {
				$result['ok'] = true;
				$result['bearing'] = (int) get_bearing($home_ll[0], $home_ll[1], $their_ll[0], $their_ll[1]);
				$result['distance'] = round(distance($home_ll[0], $home_ll[1], $their_ll[0], $their_ll[1], 'K'), 0);
				$result['source'] = 'grid';
				$result['locator'] = $locator;
				$result['label'] = 'Grid ' . $locator;
				echo json_encode($result);
				return;
			}
		}

		if ($callsign === '' || strlen($callsign) < 3) {
			$result['error'] = 'no_target';
			$result['message'] = 'Enter a callsign or gridsquare to find a heading.';
			echo json_encode($result);
			return;
		}

		$this->load->model('logbook_model');
		$logged_qra = strtoupper(trim((string) $this->logbook_model->call_qra($callsign)));
		if ($logged_qra !== '' && strlen($logged_qra) >= 4) {
			$their_ll = qra2latlong($logged_qra);
			if ($their_ll !== false) {
				$result['ok'] = true;
				$result['bearing'] = (int) get_bearing($home_ll[0], $home_ll[1], $their_ll[0], $their_ll[1]);
				$result['distance'] = round(distance($home_ll[0], $home_ll[1], $their_ll[0], $their_ll[1], 'K'), 0);
				$result['source'] = 'logged_grid';
				$result['locator'] = $logged_qra;
				$result['label'] = 'Logged grid ' . $logged_qra;
				echo json_encode($result);
				return;
			}
		}

		$dxcc = $this->logbook_model->check_dxcc_table($callsign, date('Y-m-d'));
		if ($dxcc && isset($dxcc[4]) && isset($dxcc[5]) && $dxcc[4] !== '' && $dxcc[5] !== '') {
			$result['ok'] = true;
			$result['bearing'] = (int) get_bearing($home_ll[0], $home_ll[1], (float) $dxcc[4], (float) $dxcc[5]);
			$result['distance'] = round(distance($home_ll[0], $home_ll[1], (float) $dxcc[4], (float) $dxcc[5], 'K'), 0);
			$result['source'] = 'dxcc';
			$result['entity'] = isset($dxcc[1]) ? $dxcc[1] : '';
			$result['label'] = $result['entity'] !== '' ? 'DXCC ' . $result['entity'] : 'DXCC';
			echo json_encode($result);
			return;
		}

		$result['error'] = 'no_target';
		$result['message'] = 'No gridsquare or DXCC position found for this station.';
		echo json_encode($result);
	}

	function point() {
		header('Content-Type: application/json');

		if (!$this->db->table_exists('rotators') || !$this->db->table_exists('rotator_commands')) {
			echo json_encode(array('success' => false, 'message' => 'Rotator tables are not installed yet'));
			return;
		}

		$rotator_id = $this->input->post('rotator_id');
		$azimuth = $this->input->post('azimuth');
		if (!$rotator_id || !is_numeric($rotator_id)) {
			echo json_encode(array('success' => false, 'message' => 'Select a rotator first.'));
			return;
		}
		if ($azimuth === '' || !is_numeric($azimuth)) {
			echo json_encode(array('success' => false, 'message' => 'A heading is required.'));
			return;
		}

		$azimuth = fmod(((float) $azimuth) + 360.0, 360.0);
		$rotator = $this->rotator_model->rotator_status($rotator_id);
		if ($rotator->num_rows() == 0) {
			echo json_encode(array('success' => false, 'message' => 'Invalid rotator selected'));
			return;
		}

		$elevation_raw = $this->input->post('elevation');
		$has_elevation = ($elevation_raw !== null && $elevation_raw !== '' && is_numeric($elevation_raw));
		$elevation = null;
		if ($has_elevation) {
			$elevation = max(0.0, min(90.0, (float) $elevation_raw));
		}

		$cmd_payload = array(
			'rotator_id' => (int) $rotator_id,
			'user_id' => $this->session->userdata('user_id'),
			'station_id' => $this->session->userdata('active_station_profile'),
			'command_type' => $has_elevation ? 'SET_AZ_EL' : 'SET_AZ',
			'azimuth' => round($azimuth, 1),
			'expires_at' => date('Y-m-d H:i:s', strtotime('+30 minutes')),
		);
		if ($has_elevation) {
			$cmd_payload['elevation'] = round($elevation, 1);
		}

		$command_id = $this->rotator_model->queue_command($cmd_payload);

		if ($command_id) {
			$resp = array(
				'success' => true,
				'message' => 'Rotator command queued',
				'command_id' => $command_id,
				'azimuth' => round($azimuth, 1),
			);
			if ($has_elevation) {
				$resp['elevation'] = round($elevation, 1);
			}
			echo json_encode($resp);
			return;
		}

		echo json_encode(array('success' => false, 'message' => 'Failed to queue rotator command'));
	}

	private function resolve_home_grid($station_id, $my_grid) {
		if ($my_grid !== '' && strlen($my_grid) >= 4) {
			return $my_grid;
		}

		if ($station_id !== null && $station_id !== '') {
			$this->load->model('stations');
			if ($this->stations->check_station_is_accessible($station_id)) {
				$profile = $this->stations->profile_clean($station_id);
				if ($profile && !empty($profile->station_gridsquare)) {
					return strtoupper(trim($profile->station_gridsquare));
				}
			}
		}

		if ($this->session->userdata('user_locator')) {
			return strtoupper(trim($this->session->userdata('user_locator')));
		}

		$this->load->model('stations');
		$active = $this->stations->find_gridsquare();
		if ($active && $active !== '0') {
			return strtoupper(trim($active));
		}

		$fallback = $this->config->item('locator');
		return $fallback ? strtoupper(trim($fallback)) : '';
	}
}
