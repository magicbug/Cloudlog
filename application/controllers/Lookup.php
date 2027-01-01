<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/*

	Data lookup functions used within Cloudlog

*/

class Lookup extends CI_Controller {


	function __construct()
	{
		parent::__construct();

		$this->load->model('user_model');
		if(!$this->user_model->authorize(2)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}
	}

	public function index()
	{
		$data['page_title'] = "Quick Lookup";
		$this->load->model('logbook_model');
		$data['dxcc'] = $this->logbook_model->fetchDxcc();
		$data['iota'] = $this->logbook_model->fetchIota();
		$this->load->view('lookup/index', $data);
	}

	public function search() {
		$CI =& get_instance();
		$CI->load->model('logbooks_model');
		$logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

		$location_list = implode(',', array_map('intval', $logbooks_locations_array));

		$this->load->model('lookup_model');
		$this->load->model('bands');

		$data['bands'] = $this->bands->get_worked_bands(xss_clean($this->input->post('type')));

		$data['type'] = xss_clean($this->input->post('type'));
		$data['dxcc'] = xss_clean($this->input->post('dxcc'));
		$data['was']  = xss_clean($this->input->post('was'));
		$data['sota'] = xss_clean($this->input->post('sota'));
		$data['grid'] = xss_clean($this->input->post('grid'));
		$data['iota'] = xss_clean($this->input->post('iota'));
		$data['cqz']  = xss_clean($this->input->post('cqz'));
		$data['wwff'] = xss_clean($this->input->post('wwff'));
		$data['location_list'] = $location_list;

		$data['result'] = $this->lookup_model->getSearchResult($data);

		$this->load->view('lookup/result', $data);
	}

	public function scp() {
		$uppercase_callsign = isset($_POST['callsign']) ? strtoupper(trim($_POST['callsign'])) : '';
		if ($uppercase_callsign === '') {
			return;
		}

		// SCP results from logbook
		$this->load->model('logbook_model');

		$seen = array();

		$query = $this->logbook_model->get_callsigns($uppercase_callsign);
		foreach ($query->result() as $row) {
			$display = str_replace('0', 'Ø', (string) $row->COL_CALL);
			$seen[$display] = true;
		}

		// Stream SCP text files line-by-line instead of loading full arrays into memory
		$files = array('updates/clublog_scp.txt', 'updates/masterscp.txt');
		foreach ($files as $file) {
			if (!is_readable($file)) {
				continue;
			}
			$fh = @fopen($file, 'r');
			if ($fh === false) {
				continue;
			}
			while (($line = fgets($fh)) !== false) {
				if (stripos($line, $uppercase_callsign) !== false) {
					$call = trim($line);
					if ($call !== '') {
						$seen[str_replace('0', 'Ø', strtoupper($call))] = true;
					}
				}
			}
			fclose($fh);
		}

		$arCalls = array_keys($seen);
		sort($arCalls);

		foreach ($arCalls as $strCall) {
			echo " " . $strCall . " ";
		}
	}

	public function dok($call) {

		if($call) {
			$uppercase_callsign = strtoupper($call);
		}

		// DOK results from logbook
		$this->load->model('logbook_model');

		$query = $this->logbook_model->get_dok($uppercase_callsign);

		if ($query->row()) {
			echo $query->row()->COL_DARC_DOK;
		}
	}

}
