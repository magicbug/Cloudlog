<?php defined('BASEPATH') or exit('No direct script access allowed');

// EqslImporter handle eQSL inboxes for multiple QTH locations.
// It can fetch confirmations from eqsl.cc or analyze a user-provided ADIF file
class EqslImporter
{
	private $name;
	private $callsign;
	private $qth_nickname;
	private $adif_file;
	private $station_id;

	// CodeIgniter super-ojbect
	private $CI;

	public function __construct() {
		// Assign the CodeIgniter super-object
		$this->CI =& get_instance();

		$this->CI->load->model('logbook_model');
		$this->CI->load->library('adif_parser');
		$this->CI->load->model('eqslmethods_model');
	}

	private function init($name, $adif_file) {
		$this->name = $name;
		$this->adif_file = $adif_file;
	}

	public function from_callsign_and_QTH($callsign, $qth, $upload_path, $station_id) {
		$this->init(
			$qth . " - " . $callsign,
			self::safe_filepath($callsign, $qth, $upload_path, $station_id)
		);

		$this->callsign = $callsign;
		$this->qth_nickname = $qth;
		$this->station_id = $station_id;
	}

	public function from_file($adif_file, $station_callsign, $station_id) {
		$this->init('ADIF upload', $adif_file);
		$this->callsign = $station_callsign;
		$this->station_id = $station_id;
	}

	// generate a sanitized file name from a callsign and a QTH nickname
	private static function safe_filepath($callsign, $qth, $upload_path, $station_id) {
		$eqsl_id = sprintf('%s-%s_%03d', $callsign, $qth, $station_id);

		// Replace anything which isn't a word, whitespace, number or any of the following caracters -_~,;[](). with a '.'
		$eqsl_id = mb_ereg_replace("([^\w\s\d\-_~,;\[\]\(\).])", '.', $eqsl_id);
		$eqsl_id = mb_ereg_replace("([\.]{2,})", '', $eqsl_id);

		return $upload_path . $eqsl_id . '-eqslreport_download.adi';
	}

	// Download confirmed QSO from eQSL inbox and import them
	public function fetch($password, $eqsl_force_from_date = false) {
		if (empty($password) || empty($this->callsign)) {
			return $this->result('Missing username and/or password');
		}

		// Get URL for downloading the eqsl.cc inbox
		$query = $this->CI->db->query('SELECT eqsl_download_url FROM config');
		$q = $query->row();
		$eqsl_url = $q->eqsl_download_url;

		// Query the logbook to determine when the last eQSL confirmation was / Or use date input from form //
		$eqsl_last_qsl_date = (strtotime($eqsl_force_from_date)!==false)?date("Ymd",strtotime($eqsl_force_from_date)):$this->CI->eqslmethods_model->eqsl_last_qsl_rcvd_date($this->callsign, $this->qth_nickname);

		// Build parameters for eQSL inbox file
		$eqsl_params = http_build_query(array(
			'UserName' => $this->callsign,
			'Password' => $password,
			'RcvdSince' => $eqsl_last_qsl_date,
			'QTHNickname' => $this->qth_nickname,
			'ConfirmedOnly' => 1
		));

		// At this point, what we get isn't the ADI file we need, but rather
		// an HTML page, which contains a link to the generated ADI file that we want.
		// Adapted from Original PHP code by Chirp Internet: www.chirp.com.au (regex)

		$this->CI->load->helper('http_client');
		$this->CI->load->library('electronicqsl');

		// Let's use cURL instead of file_get_contents
		// begin script
		$ch = curl_init();
		try {
			// basic curl options for all requests
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($ch, CURLOPT_HEADER, 1);
			cloudlog_http_apply_curl_timeouts($ch);

			// use the URL and params we built
			curl_setopt($ch, CURLOPT_URL, $eqsl_url);
			curl_setopt($ch, CURLOPT_POST, 1);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $eqsl_params);

			$input = curl_exec($ch);
			$curl_errno = curl_errno($ch);
			$chi = curl_getinfo($ch);

			if ($input === false || cloudlog_http_curl_errno_is_transport_failure($curl_errno)) {
				log_message('error', 'eQSL inbox request failed (cURL errno ' . $curl_errno . ')');
				return $this->result('eQSL.cc is not responding. Please try importing QSOs later.');
			}

			// "You have no log entries" -> Nothing else to do here
			// "Your ADIF log file has been built" -> We've got an ADIF file we need to grab.

			if ($chi['http_code'] == "200") {
				if (stristr($input, "You have no log entries")) {
					return $this->result('There are no QSLs waiting for download at eQSL.cc.'); // success
				} else if (stristr($input, "Error: No such Username/Password found")) {
					return $this->result('No such Username/Password found This could mean the wrong callsign or the wrong password, or the user does not exist.'); // warning
				} else {
					if (stristr($input, "Your ADIF log file has been built")) {
						// Get all the links on the page and grab the URL for the ADI file.
						$regexp = "<a\s[^>]*href=(\"??)([^\" >]*?)\\1[^>]*>(.*)<\/a>";
						if (preg_match_all("/$regexp/siU", $input, $matches)) {
							foreach ($matches[2] as $match) {
								// Look for the link that has the .adi file, and download it to $file
								if (substr($match, -4, 4) == ".adi") {
									$adi_url = $this->CI->electronicqsl->resolve_eqsl_url($match, $eqsl_url);
									if ($adi_url === false) {
										log_message('error', 'eQSL ADIF link rejected: ' . $match);
										return $this->result('eQSL.cc is not responding. Please try importing QSOs later.');
									}
									$adi_body = $this->CI->electronicqsl->fetch_eqsl_url($adi_url);
									if ($adi_body === false) {
										log_message('error', 'eQSL ADIF download failed for ' . $adi_url);
										return $this->result('eQSL.cc is not responding. Please try importing QSOs later.');
									}
									file_put_contents($this->adif_file, $adi_body);
									return $this->import();
								}
							}
						}
					}
				}
			} else {
				if ($chi['http_code'] == "500") {
					return $this->result('eQSL.cc is experiencing issues. Please try importing QSOs later.'); // warning
				}
			}

			return $this->result('It seems that the eQSL site has changed. Please open up an issue on GitHub.');
		} finally {
			// Close cURL handle
			curl_close($ch);
		}
	}

	// Read the ADIF file and set QSO confirmation status according to the settings
	public function import(): array {
		// Figure out how we should be marking QSLs confirmed via eQSL
		$query = $this->CI->db->query('SELECT eqsl_rcvd_mark FROM config');
		$q = $query->row();
		$config['eqsl_rcvd_mark'] = $q->eqsl_rcvd_mark;
		$station_callsign = $this->callsign;
		$station_id = $this->station_id;

		$this->CI->adif_parser->load_from_file($this->adif_file);
		$this->CI->adif_parser->initialize();

		$qsos = array();
		$batch_updates = array(); // Collect updates for batch processing
		$records = $not_found = 0;
		
		// First pass: collect all records for batch checking
		while ($record = $this->CI->adif_parser->get_record()) {
			$records += 1;
			$time_on = date('Y-m-d', strtotime($record['qso_date'])) . " " . date('H:i', strtotime($record['time_on']));

			// If we have a positive match from eQSL, record it in the DB according to the user's preferences
			$qsl_rcvd = ($record['eqsl_qsl_rcvd'] == "Y") ? $config['eqsl_rcvd_mark'] : '';

			$status = $this->CI->logbook_model->import_check($time_on, $record['call'], $record['band'], $record['mode'], $station_callsign, $station_id);
			$qsoid = 0;
			
			if ($status[0] == "Found") {
				$qsoid = $status[1];
				
				// Add to batch update array using the primary key already found by import_check
				// (avoids re-querying with the raw/un-normalized mode from the ADIF file)
				$batch_updates[] = array(
					'qso_id'     => $qsoid,
					'qsl_status' => $qsl_rcvd,
				);
				
				$eqsl_status = "Queued for batch update";
			} else {
				$not_found += 1;
				$eqsl_status = "QSO not found";
			}

			$qsos[] = array(
				'date' => $time_on,
				'call' => str_replace("0", "&Oslash;", $record['call']),
				'mode' => $record['mode'],
				'submode' => $record['submode'] ?? null,
				'status' => $status[0],
				'eqsl_status' => $eqsl_status,
				'qsoid' => $qsoid,
			);
		}

		// Batch update all eQSL confirmations in one operation
		$updated = 0;
		$dupes = 0;
		if (!empty($batch_updates)) {
			$result = $this->CI->eqslmethods_model->eqsl_update_batch($batch_updates);
			$updated = $result['updated'];
			$dupes = $result['duplicates'];
			log_message('info', 'eQSL Import: Batch updated ' . $updated . ' QSOs, ' . $dupes . ' duplicates skipped');
			
			// Update display status for each QSO using its primary key
			foreach ($qsos as &$qso) {
				if ($qso['eqsl_status'] == "Queued for batch update") {
					if (in_array($qso['qsoid'], $result['updated_ids'])) {
						$qso['eqsl_status'] = "Updated";
					} elseif (in_array($qso['qsoid'], $result['duplicate_ids'])) {
						$qso['eqsl_status'] = "Already received an eQSL for this QSO.";
					}
				}
			}
		}

		unlink($this->adif_file);

		return $this->result("$records QSO: $updated updated / $dupes duplicates / $not_found not found", $qsos);
	}

	private function result($status, $qsos = array()): array {
		return array(
			'name' => $this->name,
			'adif_file' => $this->adif_file,
			'qsos' => $qsos,
			'status' => $status,
		);
	}
}
