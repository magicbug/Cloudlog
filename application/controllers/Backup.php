<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Backup extends CI_Controller {
	function __construct()
	{
		parent::__construct();
	}

	/* ===== User-level JSON+ZIP backup with attached images ===== */
	public function user_export() {
		$this->load->model('user_model');
		if ($this->user_model->validate_session() == 0) { redirect('user/login'); }
		if(!$this->user_model->authorize(2)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }

		// Increase time limit for large databases
		ini_set('max_execution_time', '600');
		ini_set('memory_limit', '256M'); // Reduced since we're streaming
		$this->load->model('Stations');
		$this->load->model('Logbook_model');
		$this->load->model('Backup_files');
		$this->load->dbutil();

		$tmp_json = tempnam(sys_get_temp_dir(), 'cloudlog_backup_');
		$tmp_zip = tempnam(sys_get_temp_dir(), 'cloudlog_backup_');
		$zip = new ZipArchive();

		try {
			$user_id = $this->session->userdata('user_id');
			if (!$user_id) { show_error('User not authenticated.', 401); return; }
			if ($zip->open($tmp_zip, ZipArchive::OVERWRITE) !== TRUE) { throw new Exception('Could not create ZIP file'); }
			$attachments = $this->Backup_files->export($zip, $user_id);

			while (ob_get_level()) { ob_end_clean(); }

			// Open file handle for streaming JSON
			$fp = fopen($tmp_json, 'w');
			if (!$fp) { throw new Exception('Could not create temporary file'); }

			// Start JSON object
			fwrite($fp, "{\n");
			fwrite($fp, '  "schema_version": "1.1",'."\n");
			fwrite($fp, '  "attachments": '.json_encode($attachments, JSON_UNESCAPED_SLASHES).",\n");
			$logbook_ids = array_column($this->db->where('user_id', $user_id)->get('station_logbooks')->result_array(), 'logbook_id');
			$relationships = empty($logbook_ids) ? array() : $this->db->where_in('station_logbook_id', $logbook_ids)->get('station_logbooks_relationship')->result_array();
			fwrite($fp, '  "logbook_relationships": '.json_encode($relationships, JSON_UNESCAPED_SLASHES).",\n");
			fwrite($fp, '  "exported_at": "'.date('c').'",'."\n");

			// Stations for user
			$this->db->where('user_id', $user_id);
			$stations = $this->db->get('station_profile')->result_array();
			fwrite($fp, '  "stations": '.json_encode($stations, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).",\n");

			// QSOs per station - stream in chunks
			fwrite($fp, '  "station_qsos": {'."\n");
			$first_station = true;
			foreach ($stations as $station) {
				if (!isset($station['station_id'])) continue;
				$station_id = $station['station_id'];
				
				if (!$first_station) { fwrite($fp, ",\n"); }
				$first_station = false;
				
				fwrite($fp, '    "'.addslashes($station_id).'": ['."\n");
				
				$qso_chunk_size = 5000; // Smaller chunks for better memory efficiency
				$qso_offset = 0;
				$first_qso = true;
				
				do {
					$this->db->where('station_id', $station_id);
					$this->db->limit($qso_chunk_size, $qso_offset);
					$chunk = $this->db->get($this->config->item('table_name'))->result_array();
					
					foreach ($chunk as $qso) {
						if (!$first_qso) { fwrite($fp, ",\n"); }
						$first_qso = false;
						fwrite($fp, '      '.json_encode($qso, JSON_UNESCAPED_SLASHES));
					}
					
					$qso_offset += $qso_chunk_size;
					
					// Free memory
					unset($chunk);
					if ($qso_offset % 20000 == 0) {
						gc_collect_cycles();
					}
				} while (count($this->db->where('station_id', $station_id)->limit(1, $qso_offset)->get($this->config->item('table_name'))->result_array()) > 0);
				
				fwrite($fp, "\n".'    ]');
			}
			fwrite($fp, "\n".'  },'."\n");

			// Logbooks for user - stream QSOs
			fwrite($fp, '  "logbooks": ['."\n");
			$this->db->where('user_id', $user_id);
			$logbooks_result = $this->db->get('station_logbooks')->result_array();
			$first_logbook = true;
			
			foreach ($logbooks_result as $logbook) {
				if (!$first_logbook) { fwrite($fp, ",\n"); }
				$first_logbook = false;
				
				$station_id = isset($logbook['station_id']) ? $logbook['station_id'] : null;
				
				// Write logbook metadata
				fwrite($fp, '    {'."\n");
				foreach ($logbook as $key => $value) {
					fwrite($fp, '      "'.addslashes($key).'": '.json_encode($value, JSON_UNESCAPED_SLASHES).",\n");
				}
				fwrite($fp, '      "qsos": ['."\n");
				
				// Stream QSOs for this logbook
				if ($station_id) {
					$qso_chunk_size = 5000;
					$qso_offset = 0;
					$first_qso = true;
					
					do {
						$this->db->where('station_id', $station_id);
						$this->db->limit($qso_chunk_size, $qso_offset);
						$chunk = $this->db->get($this->config->item('table_name'))->result_array();
						
						foreach ($chunk as $qso) {
							if (!$first_qso) { fwrite($fp, ",\n"); }
							$first_qso = false;
							fwrite($fp, '        '.json_encode($qso, JSON_UNESCAPED_SLASHES));
						}
						
						$qso_offset += $qso_chunk_size;
						
						// Free memory
						unset($chunk);
						if ($qso_offset % 20000 == 0) {
							gc_collect_cycles();
						}
					} while (count($this->db->where('station_id', $station_id)->limit(1, $qso_offset)->get($this->config->item('table_name'))->result_array()) > 0);
				}
				
				fwrite($fp, "\n".'      ]'."\n");
				fwrite($fp, '    }');
			}
			fwrite($fp, "\n".'  ],'."\n");

			// Relationships if present
			$tables = $this->db->list_tables();
			if (in_array('station_logbooks_entity', $tables)) {
				$this->db->where('user_id', $user_id);
				$entities = $this->db->get('station_logbooks_entity')->result_array();
				fwrite($fp, '  "logbooks_entity": '.json_encode($entities, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
			} else {
				fwrite($fp, '  "logbooks_entity": []'."\n");
			}

			// Close JSON object
			fwrite($fp, "}\n");
			fclose($fp);

			// Create ZIP
			if (!$zip->addFile($tmp_json, 'cloudlog_backup.json') || !$zip->close()) { throw new Exception('Could not finish ZIP file'); }

			// Send to browser
			header('Content-Type: application/zip');
			header('Content-Disposition: attachment; filename="cloudlog_backup_'.date('Ymd_His').'.zip"');
			header('Content-Length: ' . filesize($tmp_zip));
			header('Cache-Control: no-store, no-cache');
			readfile($tmp_zip);
			
			// Cleanup
			@unlink($tmp_json); @unlink($tmp_zip); exit;
		} catch (Exception $e) {
			if (isset($fp) && is_resource($fp)) fclose($fp);
			@unlink($tmp_json); @unlink($tmp_zip);
			log_message('error', 'User export error: '.$e->getMessage());
			show_error('Export failed: '.$e->getMessage(), 500);
		}
	}

	public function user_import() {
		$this->load->model('user_model');
		if ($this->user_model->validate_session() == 0) { redirect('user/login'); }
		if(!$this->user_model->authorize(2)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }

		ini_set('memory_limit', '512M');
		$this->load->model('Stations');
		$this->load->model('Logbook_model');
		$this->load->library('session');

		if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) { $this->session->set_flashdata('notice', 'No file uploaded or upload error.'); redirect('backup'); return; }

		$uploaded_file = $_FILES['backup_file']['tmp_name'];
		$temp_json = tempnam(sys_get_temp_dir(), 'cloudlog_import_');
		$temp_archive = null;

		$finfo = finfo_open(FILEINFO_MIME_TYPE); $mime_type = finfo_file($finfo, $uploaded_file); finfo_close($finfo);
		if ($mime_type === 'application/zip') {
			$zip = new ZipArchive();
			if ($zip->open($uploaded_file) === TRUE) {
				$stat = $zip->statName('cloudlog_backup.json');
				if (!$stat || $stat['size'] > 256 * 1024 * 1024) { $zip->close(); @unlink($temp_json); $this->session->set_flashdata('notice', 'Missing or oversized backup JSON.'); redirect('backup'); return; }
				$json_content = $zip->getFromName('cloudlog_backup.json'); $zip->close();
				if ($json_content === false) { $this->session->set_flashdata('notice', 'Invalid backup file: JSON not found in ZIP.'); redirect('backup'); return; }
				file_put_contents($temp_json, $json_content); unset($json_content);
				$temp_archive = tempnam(sys_get_temp_dir(), 'cloudlog_import_zip_');
				if (!copy($uploaded_file, $temp_archive)) { @unlink($temp_json); @unlink($temp_archive); show_error('Could not stage backup archive.'); return; }
			} else { $this->session->set_flashdata('notice', 'Could not open ZIP file.'); redirect('backup'); return; }
		} else { copy($uploaded_file, $temp_json); }

		$json = file_get_contents($temp_json); $data = json_decode($json, true); unset($json);
		if (!$data || !isset($data['stations']) || !isset($data['logbooks'])) { @unlink($temp_json); if ($temp_archive) @unlink($temp_archive); $this->session->set_flashdata('notice', 'Invalid backup file.'); redirect('backup'); return; }
		$this->load->model('Backup_files');
		if (isset($data['attachments'])) {
			$archive = new ZipArchive();
			try {
				if (!$temp_archive || $archive->open($temp_archive) !== true) throw new RuntimeException('Image backups must be uploaded as ZIP files.');
				$this->Backup_files->validate($archive, $data['attachments']);
				$archive->close();
			} catch (Exception $e) {
				@unlink($temp_json); if ($temp_archive) @unlink($temp_archive);
				$this->session->set_flashdata('notice', $e->getMessage()); redirect('backup'); return;
			}
		}

		$station_qsos = isset($data['station_qsos']) ? $data['station_qsos'] : array();
		$import_preview = array(
			'images_count' => isset($data['attachments']['files']) ? count($data['attachments']['files']) : 0,
			'diary_count' => isset($data['attachments']['diary_entries']) ? count($data['attachments']['diary_entries']) : 0,
			'file_notices' => isset($data['attachments']['notices']) ? $data['attachments']['notices'] : array(),
			'stations' => array_map(function($station) use ($station_qsos) {
				$station_id = isset($station['station_id']) ? $station['station_id'] : null;
				$qso_count = ($station_id && isset($station_qsos[$station_id])) ? count($station_qsos[$station_id]) : 0;
				return array(
					'station_id' => $station_id,
					'station_callsign' => $station['station_callsign'],
					'station_profile_name' => $station['station_profile_name'],
					'qsos_count' => $qso_count,
				);
			}, $data['stations']),
			'logbooks' => array_map(function($logbook) {
				$qso_count = isset($logbook['qsos']) ? count($logbook['qsos']) : 0;
				return array(
					'logbook_id' => $logbook['logbook_id'],
					'logbook_name' => $logbook['logbook_name'],
					'station_id' => isset($logbook['station_id']) ? $logbook['station_id'] : null,
					'qsos_count' => $qso_count,
				);
			}, $data['logbooks']),
		);

		foreach (array('import_backup_file', 'import_backup_zip') as $key) {
			$old_file = $this->session->userdata($key);
			if ($old_file && is_file($old_file)) @unlink($old_file);
		}
		$this->session->set_userdata('import_backup_file', $temp_json);
		$this->session->set_userdata('import_backup_zip', $temp_archive);
		// HTMX partial
		$this->load->view('backup/import_preview', $import_preview);
	}

	public function user_do_import() {
		$this->load->model('user_model');
		if ($this->user_model->validate_session() == 0) { redirect('user/login'); }
		if(!$this->user_model->authorize(2)) { echo '<div class="alert alert-danger">Not authorized</div>'; return; }

		ini_set('memory_limit', '512M');
		$this->load->model('Stations');
		$this->load->model('Logbook_model');
		$this->load->library('session');

		$temp_file = $this->session->userdata('import_backup_file');
		if (!$temp_file || !file_exists($temp_file)) { echo '<div class="alert alert-danger">No import data found.</div>'; return; }
		$json = file_get_contents($temp_file); $data = json_decode($json, true); unset($json);
		if (!$data) { echo '<div class="alert alert-danger">Failed to parse backup data.</div>'; @unlink($temp_file); $this->session->unset_userdata('import_backup_file'); return; }

		$import_stations = $this->input->post('import_stations');
		$import_logbooks = $this->input->post('import_logbooks');
		$include_diary = $this->input->post('import_diary') === '1';
		$include_secrets = $this->input->post('import_secrets') === '1';
		if (!is_array($import_stations)) $import_stations = array();
		if (!is_array($import_logbooks)) $import_logbooks = array();
		if (empty($import_stations) && empty($import_logbooks) && !$include_diary) { echo '<div class="alert alert-warning">Please select at least one station, logbook or diary to import.</div>'; return; }

		$current_user_id = $this->session->userdata('user_id');
		if (!$current_user_id) { echo '<div class="alert alert-danger">User not authenticated.</div>'; return; }

		$total_stations = count($import_stations); $total_logbooks = count($import_logbooks); $total_qsos = 0;
		foreach ($data['logbooks'] as $logbook) { if (in_array($logbook['logbook_id'], $import_logbooks) && isset($logbook['qsos'])) { $total_qsos += count($logbook['qsos']); } }
		if (isset($data['station_qsos'])) { foreach ($data['station_qsos'] as $sid => $qsosArr) { if (in_array($sid, $import_stations)) { $total_qsos += count($qsosArr); } } }

		$imported = array('stations'=>0,'logbooks'=>0,'qsos'=>0,'conflicts'=>array(),'step'=>'','total_stations'=>$total_stations,'total_logbooks'=>$total_logbooks,'total_qsos'=>$total_qsos);
		$station_id_map = array();
		$qso_id_map = array();
		$logbook_id_map = array();
		$imported['images'] = 0;
		$this->load->model('Backup_files');
		$archive = null;
		$transaction_started = false;
		$created = array('stations' => array(), 'logbooks' => array(), 'relationships' => array(), 'qsos' => array());
		$previous_debug = $this->db->db_debug;
		$this->db->db_debug = false;
		try {
		if (isset($data['attachments'])) {
			$archive = new ZipArchive();
			$archive_file = $this->session->userdata('import_backup_zip');
			if (!$archive_file || $archive->open($archive_file) !== true) throw new RuntimeException('Backup archive is no longer available. Please upload it again.');
			$this->Backup_files->validate($archive, $data['attachments']);
		}
		if (!$this->db->trans_begin()) throw new RuntimeException('Could not start the restore transaction.');
		$transaction_started = true;

		$station_fields = array_flip($this->db->list_fields('station_profile'));
		$logbook_fields = array_flip($this->db->list_fields('station_logbooks'));
		$qso_table = $this->config->item('table_name');
		$qso_fields = array_flip($this->db->list_fields($qso_table));
		if (!$include_secrets && !empty($import_stations)) {
			$imported['conflicts'][] = 'Station third-party API keys were not restored (QRZ / WebADIF / HRDLog). Enable that option to import them.';
		}

		// Stations
		$imported['step'] = 'Importing stations';
		foreach ($data['stations'] as $station) {
			if (!in_array($station['station_id'], $import_stations)) continue;
			$old_station_id = $this->backup_id($station['station_id']);
			if ($old_station_id === null) throw new RuntimeException('Invalid station identifier in backup.');
			$this->db->where('station_callsign', $station['station_callsign']);
			$this->db->where('station_profile_name', $station['station_profile_name']);
			$this->db->where('user_id', $current_user_id);
			$conflict = $this->db->get('station_profile')->row_array();
			if ($conflict) { $imported['conflicts'][] = 'Station exists (reusing): '.$station['station_callsign'].' - '.$station['station_profile_name'].' (ID '.$conflict['station_id'].')'; $station_id_map[$old_station_id] = $conflict['station_id']; continue; }
			$station = $this->filter_backup_station_row($station, $station_fields, $include_secrets);
			$station['user_id'] = $current_user_id;
			$station['station_active'] = 0; // never active on import
			if ($this->db->insert('station_profile', $station) === false) throw new RuntimeException('Could not restore a station.');
			$new_station_id = $this->db->insert_id();
			if (!$new_station_id) throw new RuntimeException('Could not restore a station.');
			$created['stations'][] = $new_station_id;
			$station_id_map[$old_station_id] = $new_station_id; $imported['stations']++;
		}

		// Logbooks
		$imported['step'] = 'Importing logbooks';
		foreach ($data['logbooks'] as $logbook) {
			if (!in_array($logbook['logbook_id'], $import_logbooks)) continue;
			$old_logbook_id = $this->backup_id($logbook['logbook_id']);
			if ($old_logbook_id === null) throw new RuntimeException('Invalid logbook identifier in backup.');
			$this->db->where('logbook_name', $logbook['logbook_name']); $this->db->where('user_id', $current_user_id); $conflict = $this->db->get('station_logbooks')->row_array();
			if ($conflict) { $imported['conflicts'][] = 'Logbook exists (reusing): '.$logbook['logbook_name']; $logbook_id_map[$old_logbook_id] = $conflict['logbook_id']; continue; }
			$logbook_copy = $this->filter_backup_logbook_row($logbook, $logbook_fields);
			$logbook_copy['user_id'] = $current_user_id;
			$logbook_station = isset($logbook_copy['station_id']) ? $logbook_copy['station_id'] : null;
			if ($this->backup_id($logbook_station) !== null && isset($station_id_map[$logbook_station])) $logbook_copy['station_id'] = $station_id_map[$logbook_station];
			if ($this->db->insert('station_logbooks', $logbook_copy) === false) throw new RuntimeException('Could not restore a logbook.');
			$new_logbook_id = $this->db->insert_id();
			if (!$new_logbook_id) throw new RuntimeException('Could not restore a logbook.');
			$created['logbooks'][] = $new_logbook_id;
			$logbook_id_map[$old_logbook_id] = $new_logbook_id; $imported['logbooks']++;
		}
		foreach (isset($data['logbook_relationships']) ? $data['logbook_relationships'] : array() as $relation) {
			if (!is_array($relation)) throw new RuntimeException('Invalid logbook relationship.');
			$logbook_key = $this->backup_id(isset($relation['station_logbook_id']) ? $relation['station_logbook_id'] : null);
			$station_key = $this->backup_id(isset($relation['station_location_id']) ? $relation['station_location_id'] : null);
			if ($logbook_key === null || $station_key === null) throw new RuntimeException('Invalid logbook relationship.');
			if (!isset($logbook_id_map[$logbook_key], $station_id_map[$station_key])) continue;
			$record = array('station_logbook_id' => $logbook_id_map[$logbook_key], 'station_location_id' => $station_id_map[$station_key]);
			$existing_relations = $this->db->where($record)->count_all_results('station_logbooks_relationship');
			if ($existing_relations === false) throw new RuntimeException('Could not read logbook relationships.');
			if ($existing_relations > 0) continue;
			if ($this->db->insert('station_logbooks_relationship', $record) === false) throw new RuntimeException('Could not restore a logbook relationship.');
			$relation_id = $this->db->insert_id();
			if ($relation_id) $created['relationships'][] = $relation_id;
		}
		if (!empty($created['relationships'])) {
			$this->load->model('logbooks_model');
			foreach (array_unique(array_values($logbook_id_map)) as $restored_logbook_id) {
				$this->logbooks_model->invalidate_logbook_relationships_cache($restored_logbook_id);
			}
		}

		// QSOs from station_qsos
		$imported['step'] = 'Importing QSOs';
		if (isset($data['station_qsos'])) {
			foreach ($data['station_qsos'] as $old_station_id => $qsos) {
				if (!in_array($old_station_id, $import_stations)) continue; if (!isset($station_id_map[$old_station_id])) continue; $new_station_id = $station_id_map[$old_station_id];
				foreach (array_chunk($qsos, 1000) as $qso_chunk) {
					foreach ($qso_chunk as $qso) {
						$old_qso_id = $this->backup_id(isset($qso['COL_PRIMARY_KEY']) ? $qso['COL_PRIMARY_KEY'] : null);
						if ($old_qso_id === null) throw new RuntimeException('Invalid QSO identifier in backup.');
						$qso = $this->filter_backup_qso_row($qso, $qso_fields);
						$qso['station_id'] = $new_station_id;
						$this->db->where('COL_TIME_ON', $qso['COL_TIME_ON']); $this->db->where('COL_CALL', $qso['COL_CALL']); $this->db->where('station_id', $qso['station_id']);
						foreach (array('COL_BAND', 'COL_MODE', 'COL_SUBMODE', 'COL_SAT_NAME') as $field) {
							if (array_key_exists($field, $qso)) $this->db->where($field, $qso[$field]);
						}
						$conflict = $this->db->get($qso_table)->row_array(); if ($conflict) { $qso_id_map[$old_qso_id] = $conflict['COL_PRIMARY_KEY']; $imported['conflicts'][] = 'QSO conflict: '.$qso['COL_CALL'].' @ '.$qso['COL_TIME_ON']; continue; }
						if ($this->db->insert($qso_table, $qso) === false) throw new RuntimeException('Could not restore a QSO.');
						$new_qso_id = $this->db->insert_id();
						if (!$new_qso_id) throw new RuntimeException('Could not restore a QSO.');
						$created['qsos'][] = $new_qso_id;
						$qso_id_map[$old_qso_id] = $new_qso_id; $imported['qsos']++;
					}
				}
			}
		}
		// QSOs from logbooks (legacy)
		$skipped_qsos = 0;
		foreach ($data['logbooks'] as $logbook) {
			if (!in_array($logbook['logbook_id'], $import_logbooks)) continue; if (!isset($logbook['qsos'])) continue;
			foreach (array_chunk($logbook['qsos'], 1000) as $qso_chunk) {
				foreach ($qso_chunk as $qso) {
					$station_key = $this->backup_id(isset($qso['station_id']) ? $qso['station_id'] : null);
					if ($station_key === null) throw new RuntimeException('Invalid QSO station in backup.');
					if (!isset($station_id_map[$station_key])) { $skipped_qsos++; continue; }
					$old_qso_id = $this->backup_id(isset($qso['COL_PRIMARY_KEY']) ? $qso['COL_PRIMARY_KEY'] : null);
					if ($old_qso_id === null) throw new RuntimeException('Invalid QSO identifier in backup.');
					$qso = $this->filter_backup_qso_row($qso, $qso_fields);
					$qso['station_id'] = $station_id_map[$station_key];
					$this->db->where('COL_TIME_ON', $qso['COL_TIME_ON']); $this->db->where('COL_CALL', $qso['COL_CALL']); $this->db->where('station_id', $qso['station_id']);
					foreach (array('COL_BAND', 'COL_MODE', 'COL_SUBMODE', 'COL_SAT_NAME') as $field) {
						if (array_key_exists($field, $qso)) $this->db->where($field, $qso[$field]);
					}
					$conflict = $this->db->get($qso_table)->row_array(); if ($conflict) { $qso_id_map[$old_qso_id] = $conflict['COL_PRIMARY_KEY']; $imported['conflicts'][] = 'QSO conflict: '.$qso['COL_CALL'].' @ '.$qso['COL_TIME_ON']; continue; }
					if ($this->db->insert($qso_table, $qso) === false) throw new RuntimeException('Could not restore a QSO.');
					$new_qso_id = $this->db->insert_id();
					if (!$new_qso_id) throw new RuntimeException('Could not restore a QSO.');
					$created['qsos'][] = $new_qso_id;
					$qso_id_map[$old_qso_id] = $new_qso_id; $imported['qsos']++;
				}
			}
		}
		if ($skipped_qsos > 0) $imported['conflicts'][] = 'Skipped '.$skipped_qsos.' QSO(s) because their station was not selected. Select the related station to restore those QSOs and images.';

		if ($archive) {
			$imported['images'] = $this->Backup_files->restore($archive, $data['attachments'], $qso_id_map, $current_user_id, $logbook_id_map, $include_diary);
		}
		if ($this->db->trans_status() === false) throw new RuntimeException('Could not save restored backup data.');
		if (!$this->db->trans_commit()) throw new RuntimeException('Could not commit restored backup data.');
		if (!empty($created['stations']) || !empty($created['logbooks'])) {
			$this->load->model('setup_model');
			$this->setup_model->invalidate_user_setup_counts_cache($current_user_id);
		}
		if (!empty($created['stations'])) {
			$this->load->model('clublog_model');
			$this->clublog_model->invalidate_station_warning_cache($current_user_id);
		}
		} catch (Throwable $e) {
			$this->Backup_files->rollback_files();
			$this->undo_created($created);
			if ($transaction_started) $this->db->trans_rollback();
			log_message('error', 'Backup restore failed: '.$e->getMessage());
			echo '<div class="alert alert-danger">Import failed: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8').'</div>';
			return;
		} finally {
			if ($archive instanceof ZipArchive) $archive->close();
			$this->db->db_debug = $previous_debug;
		}

		$temp_file = $this->session->userdata('import_backup_file'); if ($temp_file && file_exists($temp_file)) { @unlink($temp_file); }
		$archive_file = $this->session->userdata('import_backup_zip'); if ($archive_file && file_exists($archive_file)) { @unlink($archive_file); }
		$this->session->unset_userdata('import_backup_zip');
		$this->session->unset_userdata('import_backup_file');

		$this->load->view('backup/import_progress', $imported);
	}
	
	/* User Facing Links to Backup URLs */
	public function index()
	{
		$this->load->model('user_model');
		// Allow all authenticated operators (level 2+) instead of only admins
		if(!$this->user_model->authorize(2)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }

		$data['page_title'] = "Backup";
		$data['zip_installed'] = in_array('zip', get_loaded_extensions());

		$this->load->view('interface_assets/header', $data);
		$this->load->view('backup/main');
		$this->load->view('interface_assets/footer');
	}

	/* Gets all QSOs and Dumps them to logbook.adi */
	public function adif($key = null){ 
		if ($key == null) {
			$this->load->model('user_model');
			if(!$this->user_model->authorize(99)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }
		}

		$this->load->helper('file');
		// Set memory limit to unlimited to allow heavy usage
		ini_set('memory_limit', '-1');
		
		$this->load->model('adif_data');

		$data['qsos'] = $this->adif_data->export_all($key);

		$data['filename'] = 'backup/logbook'. date('_Y_m_d_H_i_s') . '_' . bin2hex(random_bytes(16)) . '.adi';
		
		if ( ! write_file($data['filename'], $this->load->view('backup/exportall', $data, true)))
		{
			$data['status'] = false;
		}
		else
		{
			$data['status'] = true;
		}

		$data['page_title'] = "ADIF - Backup";
		

		$this->load->view('interface_assets/header', $data);
		$this->load->view('backup/adif_view');
		$this->load->view('interface_assets/footer');

	}

	/* Export the notes to XML */
	public function notes($key = null) {
		if ($key == null) {
			$this->load->model('user_model');
			if(!$this->user_model->authorize(99)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }
		}

		$this->load->helper('file');
		$this->load->model('note');

		$data['list_note'] = $this->note->list_all($key);

		$data['filename'] = 'backup/notes'. date('_Y_m_d_H_i_s') . '_' . bin2hex(random_bytes(16)) . '.xml';

		if ( ! write_file($data['filename'], $this->load->view('backup/notes', $data, true)))
		{
			$data['status'] = false;
		}
		else
		{
			$data['status'] = true;
		}

		$data['page_title'] = "Notes - Backup";

		$this->load->view('interface_assets/header', $data);
		$this->load->view('backup/notes_view');
		$this->load->view('interface_assets/footer');

	}

	private function backup_id($value) {
		if (is_bool($value) || is_array($value) || is_object($value) || !is_scalar($value)) return null;
		if (!preg_match('/^[0-9]+$/D', (string)$value)) return null;
		$id = (int)$value;
		return $id > 0 ? $id : null;
	}

	/**
	 * Third-party credentials stored on station_profile. Omitted unless import_secrets=1.
	 */
	private function backup_station_secret_columns() {
		return array(
			'qrzapikey',
			'webadifapikey',
			'webadifapiurl',
			'hrdlog_code',
			'hrdlog_username',
		);
	}

	private function filter_backup_station_row($station, array $allowed_fields, $include_secrets) {
		if (!is_array($station)) {
			throw new RuntimeException('Invalid station in backup.');
		}

		$out = array();
		$secrets = array_flip($this->backup_station_secret_columns());
		foreach ($station as $key => $value) {
			if ($key === 'station_id' || !isset($allowed_fields[$key])) {
				continue;
			}
			if (!$include_secrets && isset($secrets[$key])) {
				continue;
			}
			$out[$key] = $value;
		}

		// Never trust a backup-supplied WebADIF endpoint (SSRF). Match Stations model.
		if ($include_secrets && !empty($out['webadifapikey'])) {
			$out['webadifapiurl'] = 'https://qo100dx.club/api';
		} else {
			unset($out['webadifapiurl']);
		}

		return $out;
	}

	private function filter_backup_logbook_row($logbook, array $allowed_fields) {
		if (!is_array($logbook)) {
			throw new RuntimeException('Invalid logbook in backup.');
		}

		$deny = array('logbook_id' => true, 'qsos' => true, 'active_logbook' => true);
		$out = array();
		foreach ($logbook as $key => $value) {
			if (isset($deny[$key]) || !isset($allowed_fields[$key])) {
				continue;
			}
			$out[$key] = $value;
		}

		return $out;
	}

	private function filter_backup_qso_row($qso, array $allowed_fields) {
		if (!is_array($qso)) {
			throw new RuntimeException('Invalid QSO in backup.');
		}

		$out = array();
		foreach ($qso as $key => $value) {
			if ($key === 'COL_PRIMARY_KEY' || !isset($allowed_fields[$key])) {
				continue;
			}
			$out[$key] = $value;
		}

		if (!isset($out['COL_CALL']) || !isset($out['COL_TIME_ON'])) {
			throw new RuntimeException('QSO in backup is missing required fields.');
		}

		return $out;
	}

	// QSO and qsl_images tables are MyISAM on existing installs, so a transaction rollback does not remove them.
	private function undo_created($created) {
		$qso_table = $this->config->item('table_name');
		if (!empty($created['qsos'])) $this->db->where_in('COL_PRIMARY_KEY', $created['qsos'])->delete($qso_table);
		if (!empty($created['relationships'])) $this->db->where_in('logbook_relation_id', $created['relationships'])->delete('station_logbooks_relationship');
		if (!empty($created['logbooks'])) $this->db->where_in('logbook_id', $created['logbooks'])->delete('station_logbooks');
		if (!empty($created['stations'])) $this->db->where_in('station_id', $created['stations'])->delete('station_profile');
	}
}

/* End of file Backup.php */
