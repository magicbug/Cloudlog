<?php
if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/*
	This controller contains features for oqrs (Online QSL Request System)
*/

class Oqrs extends CI_Controller {

	function __construct() {
		parent::__construct();
		$this->lang->load('lotw');
		$this->lang->load('eqsl');
		// Commented out to get public access
		// $this->load->model('user_model');
		// if(!$this->user_model->authorize(2)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }
	}

	/*
	 * The controller is deliberately public (visitors use it to request QSLs),
	 * so authentication is enforced per management action instead of in the
	 * constructor. Anything that reads or changes requests for the logged in
	 * user must call this first.
	 */
	private function require_operator() {
		$this->load->model('user_model');
		if (!$this->user_model->authorize(2)) {
			$this->session->set_flashdata('notice', 'You\'re not allowed to do that!');
			redirect('dashboard');
		}
	}

	private function public_slug_from_request() {
		return trim((string) $this->input->post('slug', true));
	}

	/**
	 * Public OQRS endpoints may only touch stations with oqrs=1.
	 * When a public slug is posted, the station must belong to that logbook.
	 */
	private function require_public_oqrs_station($station_id) {
		$this->load->model('oqrs_model');
		return $this->oqrs_model->is_public_oqrs_station($station_id, $this->public_slug_from_request());
	}

	/**
	 * Public OQRS callsigns are letters, digits, and slash, max 32 characters.
	 * Returns the uppercased callsign, or FALSE after sending a 400.
	 */
	private function require_public_callsign($callsign) {
		if (is_array($callsign) || is_object($callsign)) {
			show_error('Invalid callsign format provided.', 400);
			return FALSE;
		}
		$callsign = strtoupper(trim((string) $callsign));
		if ($callsign === '' || !preg_match('/^[A-Z0-9\/]{1,32}$/', $callsign)) {
			show_error('Invalid callsign format provided.', 400);
			return FALSE;
		}
		return $callsign;
	}

	private function respond_oqrs_save(array $result) {
		$this->output->set_content_type('application/json');
		if ($result['saved'] < 1) {
			$this->output->set_status_header(400);
			$this->output->set_output(json_encode(array(
				'success' => false,
				'message' => 'No QSO lines could be saved. Check the date, time, band and mode values.',
				'saved' => 0,
				'rejected' => (int) $result['rejected'],
			)));
			return;
		}
		if ($result['rejected'] > 0) {
			$this->output->set_status_header(422);
			$this->output->set_output(json_encode(array(
				'success' => true,
				'partial' => true,
				'message' => 'Some QSO lines were saved, but others were skipped because they were invalid.',
				'saved' => (int) $result['saved'],
				'rejected' => (int) $result['rejected'],
			)));
			return;
		}
		$this->output->set_output(json_encode(array(
			'success' => true,
			'saved' => (int) $result['saved'],
			'rejected' => 0,
		)));
	}

	function _remap($method, $params = array()) {
		$reserved = array(
			'get_station_info',
			'get_qsos',
			'get_qsos_grouped',
			'not_in_log',
			'save_not_in_log',
			'request_form',
			'requests',
			'save_oqrs_request',
			'save_oqrs_request_grouped',
			'delete_oqrs_line',
			'search_log',
			'search_log_time_date',
			'mark_oqrs_line_as_done',
			'search'
		);

		if (in_array($method, $reserved) && method_exists($this, $method)) {
			return call_user_func_array(array($this, $method), $params);
		}

		$slug = ($method === 'index') ? (isset($params[0]) ? $params[0] : null) : $method;
		$this->index($slug);
	}

    public function index($slug = NULL) {
		$this->load->model('oqrs_model');
		$this->load->model('logbooks_model');

		$data = array(
			'slug' => '',
			'brand_name' => 'Cloudlog',
			'public_search_enabled' => false,
			'oqrs_enabled' => false,
		);

		if (!empty($slug) && $slug !== 'index') {
			$identity = $this->logbooks_model->public_identity_data($slug);
			if ($identity === false) {
				show_404('Unknown Public Page.');
				return;
			}
			$data = array_merge($data, $identity);
			$data['oqrs_enabled'] = true;
			$data['stations'] = $this->oqrs_model->get_oqrs_stations_for_logbook($identity['logbook_id']);
			if ($data['stations']->num_rows() === 0) {
				show_404('Unknown Public Page.');
				return;
			}
		} else {
			$data['stations'] = $this->oqrs_model->get_oqrs_stations();
		}

		$data['page_title'] = lang('visitor_request_qsl');
		$data['global_oqrs_text'] = $this->optionslib->get_option('global_oqrs_text');
		$data['groupedSearch'] = $this->optionslib->get_option('groupedSearch');

		$this->load->view('visitor/layout/header', $data);
		$this->load->view('oqrs/index');
		$this->load->view('visitor/layout/footer');
    }

	public function get_station_info() {
		$station_id = (int) $this->input->post('station_id');
		header('Content-Type: application/json');
		if (!$this->require_public_oqrs_station($station_id)) {
			echo json_encode((object) array('count' => 0, 'mindate' => null, 'maxdate' => null));
			return;
		}

		$this->load->model('oqrs_model');
		$result = $this->oqrs_model->get_station_info($station_id);
		echo json_encode($result);
	}

	public function get_qsos() {
		$station_id = (int) $this->input->post('station_id');
		if (!$this->require_public_oqrs_station($station_id)) {
			show_error('Invalid station.', 403);
			return;
		}

		$this->load->model('bands');
		$data['bands'] = $this->bands->get_worked_bands_oqrs($station_id);

		$callsign = $this->require_public_callsign($this->input->post('callsign'));
		if ($callsign === FALSE) {
			return;
		}

		$this->load->model('oqrs_model');
		$result = $this->oqrs_model->get_qsos($station_id, $callsign, $data['bands']);
		$data['callsign'] = $callsign;
		$data['result'] = $result['qsoarray'];
		$data['qsocount'] = $result['qsocount'];

		$this->load->view('oqrs/result', $data);
	}

	public function get_qsos_grouped() {
		$callsign = $this->require_public_callsign($this->input->post('callsign'));
		if ($callsign === FALSE) {
			return;
		}
		
		$this->load->model('oqrs_model');
		$slug = $this->security->xss_clean($this->input->post('slug'));
		$station_ids = null;
		if (!empty($slug)) {
			$this->load->model('logbooks_model');
			$identity = $this->logbooks_model->public_identity_data($slug);
			if ($identity === false) {
				show_error('Invalid public logbook.', 400);
				return;
			}
			$stations = $this->oqrs_model->get_oqrs_stations_for_logbook($identity['logbook_id']);
			$station_ids = array();
			foreach ($stations->result() as $station) {
				$station_ids[] = $station->station_id;
			}
		}
		$data['result'] = $this->oqrs_model->getQueryDataGrouped($callsign, $station_ids);
		$data['callsign'] = $callsign;

		$this->load->view('oqrs/request_grouped', $data);
	}

	public function not_in_log() {
		$data['page_title'] = "Log Search & OQRS";

		$this->load->model('bands');
		// $data['bands'] = $this->bands->get_worked_bands_oqrs($this->security->xss_clean($this->input->post('station_id')));

		$this->load->view('oqrs/notinlogform', $data);
	}

	public function save_not_in_log() {
		$station_id = (int) $this->input->post('station_id');
		if (!$this->require_public_oqrs_station($station_id)) {
			show_error('Invalid station.', 403);
			return;
		}

		$callsign = $this->require_public_callsign($this->input->post('callsign'));
		if ($callsign === FALSE) {
			return;
		}

		$postdata = $this->input->post();
		$postdata['callsign'] = $callsign;
		$this->load->model('oqrs_model');
		$result = $this->oqrs_model->save_not_in_log($postdata);
		if ($result['saved'] > 0) {
			$this->alert_oqrs_request($postdata, $result['station_ids']);
		}
		$this->respond_oqrs_save($result);
	}

	/*
	* Fetches data when the user wants to make a request form, and loads info via the view
	*/
	public function request_form() {
		// Validate inputs
		$station_id = $this->input->post('station_id');
		$callsign = $this->input->post('callsign');
		
		// Ensure station_id is a valid integer
		if (!is_numeric($station_id) || intval($station_id) <= 0) {
			show_error('Invalid station ID provided.', 400);
			return;
		}

		if (!$this->require_public_oqrs_station($station_id)) {
			show_error('Invalid station.', 403);
			return;
		}
		
		$callsign = $this->require_public_callsign($callsign);
		if ($callsign === FALSE) {
			return;
		}
		
		$this->load->model('oqrs_model');
		$data['result'] = $this->oqrs_model->getQueryData(intval($station_id), $callsign);
		$data['callsign'] = $callsign;
		$data['qslinfo'] =  $this->oqrs_model->getQslInfo(intval($station_id));

		$this->load->view('oqrs/request', $data);
	}

	public function requests() {
		$this->require_operator();
		$data['page_title'] = "OQRS Requests";

		$CI =& get_instance();
		$CI->load->model('logbooks_model');
		$logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        if ($logbooks_locations_array) {
			$location_list = implode(',', array_map('intval', $logbooks_locations_array));
		} else {
            $location_list = null;
        }

		$this->load->model('oqrs_model');
		$data['result'] = $this->oqrs_model->getOqrsRequests($location_list);
		$data['stations'] = $this->oqrs_model->get_oqrs_stations_for_user((int) $this->session->userdata('user_id'));

		$this->load->view('interface_assets/header', $data);
		$this->load->view('oqrs/showrequests');
		$this->load->view('interface_assets/footer');
	}

	public function save_oqrs_request() {
		$station_id = (int) $this->input->post('station_id');
		if (!$this->require_public_oqrs_station($station_id)) {
			show_error('Invalid station.', 403);
			return;
		}

		$callsign = $this->require_public_callsign($this->input->post('callsign'));
		if ($callsign === FALSE) {
			return;
		}

		$postdata = $this->input->post();
		$postdata['callsign'] = $callsign;
		$this->load->model('oqrs_model');
		$result = $this->oqrs_model->save_oqrs_request($postdata);
		if ($result['saved'] > 0) {
			$this->alert_oqrs_request($postdata, $result['station_ids']);
		}
		$this->respond_oqrs_save($result);
	}

	public function save_oqrs_request_grouped() {
		$callsign = $this->require_public_callsign($this->input->post('callsign'));
		if ($callsign === FALSE) {
			return;
		}

		$postdata = $this->input->post();
		$postdata['callsign'] = $callsign;
		$qsos = isset($postdata['qsos']) && is_array($postdata['qsos']) ? $postdata['qsos'] : array();
		$slug = $this->public_slug_from_request();
		$this->load->model('oqrs_model');

		foreach ($qsos as $qso) {
			$station_id = isset($qso[4]) ? (int) $qso[4] : 0;
			if (!$this->oqrs_model->is_public_oqrs_station($station_id, $slug)) {
				show_error('Invalid station.', 403);
				return;
			}
		}

		$result = $this->oqrs_model->save_oqrs_request_grouped($postdata);
		if ($result['saved'] > 0) {
			$this->alert_oqrs_request($postdata, $result['station_ids']);
		}
		$this->respond_oqrs_save($result);
	}

	public function delete_oqrs_line() {
		$this->require_operator();
		$id = (int) $this->input->post('id');
		$this->load->model('oqrs_model');
		$this->oqrs_model->delete_oqrs_line($id);
	}

	public function search_log() {
		$this->require_operator();
		$this->load->model('oqrs_model');
		$callsign = $this->input->post('callsign');

        $data['qsos'] = $this->oqrs_model->search_log($this->security->xss_clean($callsign));

		$this->load->view('qslprint/qsolist', $data);
	}

	public function search_log_time_date() {
		$this->require_operator();
		$this->load->model('oqrs_model');
		$time = $this->security->xss_clean($this->input->post('time'));
		$date = $this->security->xss_clean($this->input->post('date'));
		$mode = $this->security->xss_clean($this->input->post('mode'));
		$band = $this->security->xss_clean($this->input->post('band'));

        $data['qsos'] = $this->oqrs_model->search_log_time_date($time, $date, $band, $mode);

		$this->load->view('oqrs/qsolist', $data);
	}

	private function alert_oqrs_request($postdata, $station_ids) {
		$this->load->model('oqrs_model');
		$reply_to = isset($postdata['email']) ? $this->oqrs_model->sanitize_oqrs_email_for_reply($postdata['email']) : '';
		if (!is_array($station_ids)) {
			return;
		}
		foreach ($station_ids as $id) {
			$id = (int) $id;
			if ($id < 1) {
				continue;
			}
			$this->load->model('user_model');

			$email = $this->user_model->get_email_address($id);
			if (!is_string($email) || $email === '') {
				continue;
			}

			$sendEmail = $this->oqrs_model->getOqrsEmailSetting($id);

			if ($sendEmail == "1") {

				$data['callsign'] = is_array($postdata['callsign'] ?? null) ? '' : $this->security->xss_clean((string) $postdata['callsign']);
				$data['usermessage'] = is_array($postdata['message'] ?? null) ? '' : $this->security->xss_clean((string) $postdata['message']);

				$message = $this->load->view('email/oqrs_request', $data,  TRUE);

				$this->load->library('mailer');
				$result = $this->mailer->send(
					$email,
					'Cloudlog OQRS from ' . strtoupper($data['callsign']),
					$message,
					$reply_to,
					strtoupper($data['callsign'])
				);

				if (!$result['sent']) {
					log_message('error', 'OQRS Alert! Email settings are incorrect. ' . $result['error']);
				} else {
					log_message('info', 'An OQRS request is made.');
				}
			}
		}
	}

	public function mark_oqrs_line_as_done() {
		$this->require_operator();
		$this->load->model('oqrs_model');
		$id = (int) $this->input->post('id');

        $this->oqrs_model->mark_oqrs_line_as_done($id);
	}

	public function search() {
		$this->require_operator();
		$this->load->model('oqrs_model');

		$searchCriteria = array(
			'user_id' => (int)$this->session->userdata('user_id'),
			'de' => xss_clean($this->input->post('de')),
			'dx' => xss_clean($this->input->post('dx')),
			'status' => xss_clean($this->input->post('status')),
			'oqrsResults' => xss_clean($this->input->post('oqrsResults')),
		);

		$qsos = $this->oqrs_model->searchOqrs($searchCriteria);

		header("Content-Type: application/json");
		print json_encode($qsos);
	}
}
