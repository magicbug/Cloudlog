<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/*
	Controller to interact with the hrdlog.net API
*/

class Hrdlog extends CI_Controller {

	function __construct()
	{
		parent::__construct();
		require_cron_or_operator($this);
	}

    /*
    * Upload QSO to hrdlog.net
    * When called from the url cloudlog/hrdlog/upload, the function loops through all station_id's with a hrdlog code defined.
    * All QSOs not previously uploaded, will then be uploaded, one at a time
    */
    public function upload() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('hrdlog_upload', function () {
        $this->setOptions();

        $this->load->model('logbook_model');

        $station_ids = $this->logbook_model->get_station_id_with_hrdlog_code();

        if ($station_ids) {
            foreach ($station_ids as $station) {
                $hrdlog_username = $station->hrdlog_username;
                $hrdlog_code = $station->hrdlog_code;
                if ($this->mass_upload_qsos($station->station_id, $hrdlog_username, $hrdlog_code)) {
                    echo "QSOs have been uploaded to hrdlog.net.";
                    log_message('info', 'QSOs have been uploaded to hrdlog.net.');
                } else {
                    echo "No QSOs found for upload.";
                    log_message('info', 'No QSOs found for upload.');
                }
            }
        } else {
            echo "No station profiles with a hrdlog Code found.";
            log_message('error', "No station profiles with a hrdlog Code found.");
        }

        });
    }

    function setOptions() {
        $this->config->load('config');
        ini_set('memory_limit', '-1');
    }

    /*
     * Function gets all QSOs from given station_id, that are not previously uploaded to hrdlog.
     * Adif is build for each qso, and then uploaded, one at a time
     * Uses batch fetching to prevent memory exhaustion with large datasets
     */
    function mass_upload_qsos($station_id, $hrdlog_username, $hrdlog_code) {
	    $i = 0;
	    $errormessages = array();
	    $batch_size = 1000;
	    $offset = 0;
	    $has_more_qsos = true;

	    $this->load->library('AdifHelper');
	    $this->load->helper('http_client');
	    $transport_failures = 0;

	    // Process QSOs in batches to prevent memory exhaustion
	    while ($has_more_qsos) {
		    $data['qsos'] = $this->logbook_model->get_hrdlog_qsos($station_id, $batch_size, $offset);
		    
		    if (!$data['qsos'] || $data['qsos']->num_rows() == 0) {
			    $has_more_qsos = false;
			    break;
		    }

		    foreach ($data['qsos']->result() as $qso) {
			    $adif = $this->adifhelper->getAdifLine($qso);

			    if ($qso->COL_HRDLOG_QSO_UPLOAD_STATUS == 'M') {
				    $result = $this->logbook_model->push_qso_to_hrdlog($hrdlog_username, $hrdlog_code, $adif, true);
			    } else {
				    $result = $this->logbook_model->push_qso_to_hrdlog($hrdlog_username, $hrdlog_code, $adif);
			    }

			    if (($result['status'] == 'OK') || (($result['status'] == 'error') || ($result['status'] == 'duplicate'))) {
				    $this->markqso($qso->COL_PRIMARY_KEY);
				    $i++;
				    $result['status'] = 'OK';
				    $transport_failures = 0;
			    } elseif ((substr($result['status'], 0, 11)  == 'auth_error')) {
				    log_message('error', 'hrdlog upload failed for qso: Call: ' . $qso->COL_CALL . ' Band: ' . $qso->COL_BAND . ' Mode: ' . $qso->COL_MODE . ' Time: ' . $qso->COL_TIME_ON);
				    log_message('error', 'hrdlog upload failed with the following message: ' . $result['message']);
				    log_message('error', 'hrdlog upload stopped for Station_ID: ' . $station_id);
				    $errormessages[] = $result['message'] . 'Invalid HRDLog-Code, stopped at Call: ' . $qso->COL_CALL . ' Band: ' . $qso->COL_BAND . ' Mode: ' . $qso->COL_MODE . ' Time: ' . $qso->COL_TIME_ON;
				    $result['status'] = 'Error';
				    break 2; /* If key is invalid, immediate stop syncing for more QSOs of this station */
			    } else {
				    log_message('error', 'hrdlog upload failed for qso: Call: ' . $qso->COL_CALL . ' Band: ' . $qso->COL_BAND . ' Mode: ' . $qso->COL_MODE . ' Time: ' . $qso->COL_TIME_ON);
				    log_message('error', 'hrdlog upload failed with the following message: ' . $result['message']);
				    $result['status'] = 'Error';
				    $errormessages[] = $result['message'] . ' Call: ' . $qso->COL_CALL . ' Band: ' . $qso->COL_BAND . ' Mode: ' . $qso->COL_MODE . ' Time: ' . $qso->COL_TIME_ON;
				    if (!empty($result['transport_failure'])) {
					    $transport_failures++;
					    if (cloudlog_http_should_abort_upload_loop($transport_failures)) {
						    log_message('error', 'HRDLog upload stopped for station_id ' . $station_id . ' after ' . $transport_failures . ' consecutive transport failures');
						    break 2;
					    }
				    }
			    }
		    }
		    
		    // Check if we got a full batch - if not, we've reached the end
		    if ($data['qsos']->num_rows() < $batch_size) {
			    $has_more_qsos = false;
		    } else {
			    $offset += $batch_size;
			    log_message('info', 'HRDLog batch upload: Processed ' . $offset . ' QSOs so far for station_id: ' . $station_id);
		    }
		}
		
		if ($i > 0) {
			log_message('info', 'HRDLog upload completed: Total of ' . $i . ' QSOs successfully uploaded for station_id: ' . $station_id);
		}
		
		if ($i == 0) {
			$result['status']='Error';
		}
		$result['count'] = $i;
		$result['errormessages'] = $errormessages;
		return $result;
    }

    /*
     * Function marks QSO with given primarykey as uploaded to hrdlog
     */
    function markqso($primarykey) {
        $this->logbook_model->mark_hrdlog_qsos_sent($primarykey);
    }

    /*
     * Used for displaying the uid for manually selecting log for upload to hrdlog
     */
    public function export() {
        $this->load->model('stations');

        $data['page_title'] = "HRDlog.net Logbook";

        $data['station_profiles'] = $this->stations->all_of_user();
        $data['station_profile'] = $this->stations->stations_with_hrdlog_code();

        $this->load->view('interface_assets/header', $data);
        $this->load->view('hrdlog/export');
        $this->load->view('interface_assets/footer');
    }

    /*
     * Used for ajax-function when selecting log for upload to hrdlog
     */
    public function upload_station() {
        $this->setOptions();
        $this->load->model('stations');

        $postData = $this->input->post();

        $this->load->model('logbook_model');
        $result = $this->logbook_model->exists_hrdlog_credentials($postData['station_id']);
        $hrdlog_username = $result->hrdlog_username;
        $hrdlog_code = $result->hrdlog_code;
        header('Content-type: application/json');
        $result = $this->mass_upload_qsos($postData['station_id'], $hrdlog_username, $hrdlog_code);
        if ($result['status'] == 'OK') {
            $stationinfo = $this->stations->stations_with_hrdlog_code();
            $info = $stationinfo->result();

            $data['status'] = 'OK';
            $data['info'] = $info;
            $data['infomessage'] = $result['count'] . " QSOs are now uploaded to hrdlog";
            $data['errormessages'] = $result['errormessages'];
            echo json_encode($data);
        } else {
            $data['status'] = 'Error';
            $data['info'] = 'No QSOs found to upload.';
            $data['errormessages'] = $result['errormessages'];
            echo json_encode($data);
        }
    }

    public function mark_hrdlog() {
        // Set memory limit to unlimited to allow heavy usage
        ini_set('memory_limit', '-1');

        $station_id = $this->security->xss_clean($this->input->post('station_profile'));

        $this->load->model('adif_data');

        $data['qsos'] = $this->adif_data->export_custom($this->input->post('from'), $this->input->post('to'), $station_id);

        $this->load->model('logbook_model');

        foreach ($data['qsos']->result() as $qso)
		{
            $this->logbook_model->mark_hrdlog_qsos_sent($qso->COL_PRIMARY_KEY);
        }

        $this->load->view('interface_assets/header', $data);
        $this->load->view('hrdlog/mark_hrdlog', $data);
        $this->load->view('interface_assets/footer');
    }
}
