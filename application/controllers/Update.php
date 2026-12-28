<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Reference-data and maintenance updaters (DXCC, LoTW users, SOTA, etc.).
 *
 * Web access requires an admin session (user_type 99) or
 * GET ?key=<cron_scheduler_key>. CLI is always allowed so cron and
 * install/CI can run: php index.php update dxcc
 *
 * Schema migrations are NOT run here — use Migrate / OptionsLib / login
 * auto-current() instead.
 */
class Update extends CI_Controller {

	/*
		Controls Updating Elements of Cloudlog
		Functions:
			dxcc - imports the latest clublog cty.xml data
			lotw_users - imports lotw users
	*/

	function __construct()
	{
		parent::__construct();
		require_cron_or_operator($this, 99);
	}

	public function index()
	{
	    $data['page_title'] = "Updates";
	    $this->load->view('interface_assets/header', $data);
	    $this->load->view('update/index');
	    $this->load->view('interface_assets/footer');

	}

    /*
     * Create a path to a file in the updates folder, respecting the datadir
     * configuration option.
     */
    private function make_update_path($path) {
        $path = "updates/" . $path;
        $datadir = $this->config->item('datadir');
        if(!$datadir) {
            return $path;
        }
        return $datadir . "/" . $path;
    }

    /*
     * Load the dxcc entities
     */
	public function dxcc_entities($xml_data = null) {
		// Load Database connectors
		$this->load->model('dxcc_entities');

		// Load the cty file if not already parsed by caller
		if ($xml_data === null) {
			$xml_data = simplexml_load_file($this->make_update_path("cty.xml"));
		}

        $count = 0;
        $batch = array();
		foreach ($xml_data->entities->entity as $entity) {
			$startinfo = strtotime($entity->start);
            $endinfo = strtotime($entity->end);
            
            $start_date = ($startinfo) ? date('Y-m-d H:i:s',$startinfo) : null;
            $end_date = ($endinfo) ? date('Y-m-d H:i:s',$endinfo) : null;
        
            if(!$entity->cqz) {
                if (!empty($batch)) {
                    $this->db->insert_batch('dxcc_entities', $batch);
                    $batch = array();
                }
                $this->db->insert('dxcc_entities', array(
                    'prefix' => (string) $entity->call,
                    'name' =>  (string) $entity->entity,
                ));
            } else {
                $batch[] = array(
                    'adif' => (int) $entity->adif,
                    'name' =>  (string) $entity->name,
                    'prefix' => (string)  $entity->prefix,
                    'ituz' => (float) $entity->ituz,
                    'cqz' => (int) $entity->cqz,
                    'cont' => (string) $entity->cont,
                    'long' => (float) $entity->long,
                    'lat' => (float) $entity->lat,
                	'start' => $start_date,
                    'end' => $end_date,
                );	
            }
        
            $count += 1;
            if (count($batch) >= 500) {
                $this->db->insert_batch('dxcc_entities', $batch);
                $batch = array();
                $this->update_status();
            }
		}

        if (!empty($batch)) {
            $this->db->insert_batch('dxcc_entities', $batch);
        }

        $this->update_status();
        $this->load->model('dxcc');
        $this->dxcc->invalidate_dxcc_count_cache();
        $this->load->model('setup_model');
        $this->setup_model->invalidate_country_count_cache();
	    return $count;	
	}

    /*
     * Load the dxcc exceptions
     */
	public function dxcc_exceptions($xml_data = null) {
		// Load Database connectors
		$this->load->model('dxcc_exceptions');
		// Load the cty file if not already parsed by caller
		if ($xml_data === null) {
			$xml_data = simplexml_load_file($this->make_update_path("cty.xml"));
		}
		
        $count = 0;
        $batch = array();
		foreach ($xml_data->exceptions->exception as $record) {
			$startinfo = strtotime($record->start);
            $endinfo = strtotime($record->end);
            
            $start_date = ($startinfo) ? date('Y-m-d H:i:s',$startinfo) : null;
            $end_date = ($endinfo) ? date('Y-m-d H:i:s',$endinfo) : null;

            $batch[] = array(
            	'record' => (int) $record->attributes()->record,
            	'call' => (string) $record->call,
            	'entity' =>  (string) $record->entity,
                'adif' => (int) $record->adif,
                'cqz' => (int) $record->cqz,
                'cont' => (string) $record->cont,
                'long' => (float) $record->long,
                'lat' => (float) $record->lat,
                'start' => $start_date,
                'end' => $end_date,
            );
       
            $count += 1;
            if (count($batch) >= 500) {
                $this->db->insert_batch('dxcc_exceptions', $batch);
                $batch = array();
                $this->update_status();
            }
		}

        if (!empty($batch)) {
            $this->db->insert_batch('dxcc_exceptions', $batch);
        }

        $this->update_status();
	    return $count;	
	}

    /*
     * Load the dxcc prefixes
     */
	public function dxcc_prefixes($xml_data = null) {
		// Load Database connectors
		$this->load->model('dxcc_prefixes');
		// Load the cty file if not already parsed by caller
		if ($xml_data === null) {
			$xml_data = simplexml_load_file($this->make_update_path("cty.xml"));
		}
		
        $count = 0;
        $batch = array();
		foreach ($xml_data->prefixes->prefix as $record) {
			$startinfo = strtotime($record->start);
            $endinfo = strtotime($record->end);
            
            $start_date = ($startinfo) ? date('Y-m-d H:i:s',$startinfo) : null;
            $end_date = ($endinfo) ? date('Y-m-d H:i:s',$endinfo) : null;
            
            $batch[] = array(
            	'record' => (int) $record->attributes()->record,
            	'call' => (string) $record->call,
            	'entity' =>  (string) $record->entity,
                'adif' => (int) $record->adif,
                'cqz' => (int) $record->cqz,
                'cont' => (string) $record->cont,
                'long' => (float) $record->long,
                'lat' => (float) $record->lat,
                'start' => $start_date,
                'end' => $end_date,
            );
       
            $count += 1;
            if (count($batch) >= 500) {
                $this->db->insert_batch('dxcc_prefixes', $batch);
                $batch = array();
                $this->update_status();
            }
		}

        if (!empty($batch)) {
            $this->db->insert_batch('dxcc_prefixes', $batch);
        }

        $this->update_status();
	    return $count;	
	}

	// Updates the DXCC & Exceptions from the Club Log Cty.xml file.
	public function dxcc() {
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}
		$this->load->library('cron_runner');
		$this->cron_runner->run_guarded('update_dxcc', function () {
	    $this->update_status("Downloading file");

	    // give it 10 minutes...
	    set_time_limit(600);

		$this->load->helper('http_client');
		$this->load->helper('useragent');

		// Club Log serves raw .gz bytes without Content-Encoding; inflate after fetch.
		$url = "https://cdn.clublog.org/cty.php?api=a11c3235cd74b88212ce726857056939d52372bd";
		$raw = cloudlog_http_fetch_url($url, array(
			'timeout' => CLOUDLOG_HTTP_TIMEOUT_BULK,
			'user_agent' => cloudlog_user_agent(),
		));
		if ($raw === false) {
            // If the download from clublog.org fails, try cloudlog.org CDN.
            $url = "https://cdn.cloudlog.org/clublogxml.gz";
            log_message('info', 'Failed to download cty.xml from clublog.org, trying cloudlog.org CDN');
			$raw = cloudlog_http_fetch_url($url, array(
				'timeout' => CLOUDLOG_HTTP_TIMEOUT_BULK,
				'user_agent' => cloudlog_user_agent(),
			));

            if ($raw === false) {
                $this->update_status("FAILED: Could not download from clublog.org or cloudlog.org");
                log_message('error', 'FAILED: Could not download exceptions from clublog.org or cloudlog.org');
                return;
            }
		}

		$data = cloudlog_http_inflate_fetched_body($raw);
		if ($data === false) {
			$this->update_status("FAILED: Could not decompress DXCC data from Club Log");
			log_message('error', 'FAILED: gzip decompression failed for cty.xml download');
			return;
		}

		if (file_put_contents($this->make_update_path("cty.xml"), $data) === FALSE) {
			$this->update_status("FAILED: Could not write to cty.xml file");
			return;
		}
	
	    // Clear the tables, ready for new data
		$this->db->empty_table("dxcc_entities");
		$this->db->empty_table("dxcc_exceptions");
		$this->db->empty_table("dxcc_prefixes");
		$this->load->model('dxcc');
		$this->dxcc->invalidate_dxcc_count_cache();
		$this->load->model('setup_model');
		$this->setup_model->invalidate_country_count_cache();
		$this->update_status();

	    // Parse cty.xml once and batch-insert the three sections
	    $xml_data = simplexml_load_file($this->make_update_path("cty.xml"));
	    $this->db->trans_start();
		$this->dxcc_entities($xml_data);
		$this->dxcc_exceptions($xml_data);
		$this->dxcc_prefixes($xml_data);
		$this->db->trans_complete();

		$this->dxcc->invalidate_dxcc_count_cache();
		$this->setup_model->invalidate_country_count_cache();

		$this->update_status("DONE");
		});
	}

	public function get_status() {
		$status_file = $this->make_update_path("status.html");
		if (file_exists($status_file)) {
			$content = file_get_contents($status_file);
			// Status is plain text written by update_status(); escape on output.
			echo nl2br(html_escape($content), false);
		} else {
			echo "No status available";
		}
	}

	public function update_status($done=""){

        if ($done != "Downloading file"){
            // Check that everything is done?
            if ($done == ""){
                $done = "Updating...";
            }
            // Store plain text; get_status() escapes for HTML display.
            $html = $done."\n";
            $html .= "Dxcc Entities: ".(int) $this->db->count_all('dxcc_entities')."\n";
            $html .= "Dxcc Exceptions: ".(int) $this->db->count_all('dxcc_exceptions')."\n";
            $html .= "Dxcc Prefixes: ".(int) $this->db->count_all('dxcc_prefixes')."\n";
        }else{
            $html = $done."....\n";
        }

        $status_file = $this->make_update_path("status.html");
        if (file_put_contents($status_file, $html) === FALSE) {
            log_message('error', 'Failed to write status file: ' . $status_file);
            // Try to create the directory if it doesn't exist
            $dir = dirname($status_file);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
                file_put_contents($status_file, $html);
            }
        }
	}


	public function check_missing_dxcc($all = false){
	    $this->load->model('logbook_model');
        $this->logbook_model->check_missing_dxcc_id($all);

	}
	
	public function check_missing_continent() {
		$this->load->model('logbook_model');
		$this->logbook_model->check_missing_continent();
	}

	public function update_distances() {
		$this->load->model('logbook_model');
		$this->logbook_model->update_distances();
	}

	public function check_missing_grid($all = false){
	    $this->load->model('logbook_model');
        $this->logbook_model->check_missing_grid_id($all);
	}

    public function update_clublog_scp() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('update_clublog_scp', function () {
        $this->load->helper('http_client');
        $this->load->helper('useragent');
        $strFile = $this->make_update_path("clublog_scp.txt");
        $url = "https://cdn.clublog.org/clublog.scp.gz";
        set_time_limit(300);
        echo "Downloading Club Log SCP file...<br>";
        $raw = cloudlog_http_fetch_url($url, array(
            'timeout' => CLOUDLOG_HTTP_TIMEOUT_BULK,
            'user_agent' => cloudlog_user_agent(),
        ));
        if ($raw !== false)
        {
            $data = cloudlog_http_inflate_fetched_body($raw);
            if ($data === false) {
                echo "FAILED: Could not decompress Club Log SCP data";
                log_message('error', 'FAILED: gzip decompression failed for clublog.scp.gz');
                return;
            }
            if (file_put_contents($strFile, $data) !== FALSE)
            {
                $nCount = count(file($strFile));
                if ($nCount > 0)
                {
                    echo "DONE: " . number_format($nCount) . " callsigns loaded";
                } else {
                    echo "FAILED: Empty file";
                }
            } else {
                echo "FAILED: Could not write to Club Log SCP file";
            }
        } else {
            echo "FAILED: Could not connect to Club Log";
        }
        });
    }

    public function download_lotw_users() {
        $this->load->helper('http_client');
        $this->load->helper('useragent');
        $contents = cloudlog_http_fetch_url('https://lotw.arrl.org/lotw-user-activity.csv', array(
            'timeout' => CLOUDLOG_HTTP_TIMEOUT_BULK,
            'user_agent' => cloudlog_user_agent(),
        ));

        if($contents === FALSE) { 
            echo "Something went wrong with fetching the LoTW users file.";
        } else {
            $file = './updates/lotw_users.csv';

            if (file_put_contents($file, $contents) !== FALSE) {     // Save our content to the file.
                echo "LoTW User Data Saved.";
            } else {
                echo "FAILED: Could not write to LoTW users file";
            }
        }

    }

    public function lotw_users() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('update_lotw_users', function () {
        $mtime = microtime(); 
        $mtime = explode(" ",$mtime); 
        $mtime = $mtime[1] + $mtime[0]; 
        $starttime = $mtime; 

        $file = 'https://lotw.arrl.org/lotw-user-activity.csv';

        // Date of the LoTW file we last imported completely. Ask LoTW for the file only if it
        // has changed since then, and only while the table still holds that import.
        $last_modified = (int)($this->optionslib->get_option('lotw_users_last_modified') ?? 0);
        if ($last_modified > 0 && $this->db->limit(1)->get('lotw_users')->num_rows() == 0) {
            $last_modified = 0;
        }

        // Download the file once, into a temporary stream. An empty CURLOPT_ENCODING accepts a
        // compressed transfer, which curl decompresses.
        $handle = fopen('php://temp', 'w+');
        if ($handle === FALSE) {
            echo "FAILED: Could not create a temporary file for the LoTW users list";
            return;
        }
        $this->load->helper('http_client');
        $ch = curl_init($file);
        curl_setopt($ch, CURLOPT_FILE, $handle);
        cloudlog_http_apply_curl_timeouts($ch, CLOUDLOG_HTTP_CONNECT_TIMEOUT, 60);
        // Identify Cloudlog and its version to LoTW.
        $this->load->helper('useragent');
        curl_setopt($ch, CURLOPT_USERAGENT, cloudlog_user_agent());
        curl_setopt($ch, CURLOPT_ENCODING, '');
        curl_setopt($ch, CURLOPT_FILETIME, true);
        if ($last_modified > 0) {
            curl_setopt($ch, CURLOPT_TIMECONDITION, CURL_TIMECOND_IFMODSINCE);
            curl_setopt($ch, CURLOPT_TIMEVALUE, $last_modified);
        }
        $ok = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $file_time = curl_getinfo($ch, CURLINFO_FILETIME);

        // 304, or a 200 that curl recognized as not newer: the table is already current
        if ($ok !== FALSE && ($http_code == 304 || curl_getinfo($ch, CURLINFO_CONDITION_UNMET))) {
            fclose($handle);
            echo "LoTW users file unchanged since " . gmdate('Y-m-d H:i', $last_modified) . " UTC; update skipped.";
            return;
        }
        if ($ok === FALSE || $http_code != 200) {
            fclose($handle);
            echo "FAILED: Could not connect to LoTW server";
            log_message('error', 'Failed to download LoTW user activity CSV (HTTP ' . $http_code . ')');
            return;
        }
        rewind($handle);

        // Read and validate the first few lines to ensure we have valid data
        $line_count = 0;
        $sample_data = array();
        while ($line_count < 5 && ($line = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if ($line[0]) { // Skip empty lines
                $sample_data[] = $line;
                $line_count++;
            }
        }

        // Validate we have enough sample data
        if ($line_count < 2) {
            fclose($handle);
            echo "FAILED: LoTW file appears to be empty or invalid";
            log_message('error', 'LoTW user activity CSV appears empty or invalid');
            return;
        }

        // Back to the start of the downloaded copy (no second request to LoTW)
        rewind($handle);

        // Forget the stored file date until this import has completed
        $this->optionslib->update('lotw_users_last_modified', '0', 'no');

        // Only truncate table AFTER we've validated the remote file
        $this->db->query("TRUNCATE TABLE lotw_users"); 
        
        $i = 0; // raw rows read
        $batch_count = 0;
        // Use a map to deduplicate by callsign and keep the latest timestamp
        $lotw_map = array();
        $batch_size = 500; // Smaller batch size for better performance and memory usage
        
        // Skip CSV header row
        $data = fgetcsv($handle,1000,",");
        
        while (($data = fgetcsv($handle,1000,",")) !== FALSE) {
            if ($data[0] && isset($data[1]) && isset($data[2])) {
                // Normalize callsign to uppercase before validation
                $callsign = strtoupper($data[0]);
                // Validate callsign format (basic check)
                if (preg_match('/^[A-Z0-9\/]+$/', $callsign)) {
                    $i++;
                    // Compose timestamp string and compare; keep the latest per callsign
                    $ts = $data[1] . ' ' . $data[2];
                    // If we haven't seen this callsign, or this row is newer, store it
                    if (!isset($lotw_map[$callsign]) || strtotime($ts) > strtotime($lotw_map[$callsign])) {
                        $lotw_map[$callsign] = $ts;
                    }
                }
            }
        }
        fclose($handle);
        
        // Insert deduplicated records in batches
        if (!empty($lotw_map)) {
            $lotwdata = array();
            foreach ($lotw_map as $cs => $lu) {
                $lotwdata[] = array('callsign' => $cs, 'lastupload' => $lu);
                if (count($lotwdata) >= $batch_size) {
                    if (!$this->db->insert_batch('lotw_users', $lotwdata)) {
                        echo "FAILED: Database error during batch insert";
                        log_message('error', 'Database error during LoTW batch insert while inserting deduped map');
                        return;
                    }
                    $batch_count++;
                    $lotwdata = array();
                }
            }
            // Final batch
            if (!empty($lotwdata)) {
                if (!$this->db->insert_batch('lotw_users', $lotwdata)) {
                    echo "FAILED: Database error during final batch insert";
                    log_message('error', 'Database error during LoTW final batch insert while inserting deduped map');
                    return;
                }
                $batch_count++;
            }
        }

        // Verify we actually imported data
        $final_count = $this->db->count_all('lotw_users');
        if ($final_count == 0) {
            echo "FAILED: No records were imported - possible data corruption";
            log_message('error', 'LoTW import completed but no records in database');
            return;
        }

        if ($i < 50000) { // Sanity check - LoTW should have at least 50k users
            echo "WARNING: Only imported " . $i . " records - this seems unusually low";
            log_message('warning', 'LoTW import record count unusually low: ' . $i);
        } 

        // Import complete: remember the file's date for the next conditional request
        if ($file_time > 0) {
            $this->optionslib->update('lotw_users_last_modified', (string)$file_time, 'no');
        }

        $mtime = microtime(); 
        $mtime = explode(" ",$mtime); 
        $mtime = $mtime[1] + $mtime[0]; 
        $endtime = $mtime; 
        $totaltime = ($endtime - $starttime); 
        echo "This page was created in ".$totaltime." seconds <br />"; 
        echo "Records read: " . $i . " <br/>";
        echo "Unique callsigns inserted: " . $final_count . " <br/>";
        });
    }

    public function lotw_check() {
        $f = fopen('./updates/lotw_users.csv', "r");
        $result = false;
        while ($row = fgetcsv($f)) {
            if ($row[0] == '2M0SQL/MM') {
                $result = $row[0];
                echo "found";
                break;
            }
        }
        fclose($f);
    }

    /*
     * Used for autoupdating the DOK file which is used in the QSO entry dialog for autocompletion.
     */
    public function update_dok() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('update_dok', function () {
        $this->load->helper('http_client');
        $contents = cloudlog_http_fetch_url('https://www.df2et.de/cqrlog/dok_and_sdok.txt', array(
            'timeout' => CLOUDLOG_HTTP_TIMEOUT_BULK,
            'user_agent' => 'Cloudlog Updater',
        ));

        if($contents === FALSE) {
            echo "Something went wrong with fetching the DOK file.";
        } else {
            $file = './assets/json/dok.txt';

            if (file_put_contents($file, $contents) !== FALSE) {     // Save our content to the file.
                $nCount = count(file($file));
                if ($nCount > 0)
                {
                    echo "DONE: " . number_format($nCount) . " DOKs and SDOKs saved";
                } else {
                    echo"FAILED: Empty file";
                }
            } else {
                echo"FAILED: Could not write to dok.txt file";
            }
        }
        });
    }

    /*
     * Refreshes assets/json/rda.json, the Russian Districts Award list used by the RDA award page.
     */
    public function update_rda() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('update_rda', function () {
        $this->load->library('rda_award');
        $this->load->helper('http_client');
        $contents = cloudlog_http_fetch_url(Rda_award::LIST_URL, array(
            'timeout' => CLOUDLOG_HTTP_TIMEOUT_BULK,
            'user_agent' => 'Cloudlog Updater',
        ));

        if ($contents === FALSE) {
            echo "Something went wrong with fetching the RDA list.";
            return;
        }

        $reference = $this->rda_award->parse_list($contents);
        $current = $this->rda_award->current_count($reference);
        if ($current < Rda_award::MIN_CURRENT_DISTRICTS) {
            echo "FAILED: Only " . number_format($current) . " districts found, kept the existing list";
            return;
        }

        $json = json_encode($reference, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        if (file_put_contents('./assets/json/rda.json', $json) !== FALSE) {
            echo "DONE: " . number_format($current) . " RDA districts saved (list of " . $reference['updated'] . ")";
        } else {
            echo "FAILED: Could not write to rda.json file";
        }
        });
    }

    /*
     * Used for autoupdating the SOTA file which is used in the QSO entry dialog for autocompletion.
     */
    public function update_sota() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('update_sota', function () {
        $this->load->library('sota');
        $result = $this->sota->refreshFiles(true);

        if (!$result['ok']) {
            echo $result['message'];
            return;
        }

        $details = [];
        $details[] = number_format($result['saved_refs']) . " SOTA refs saved";
        if (!empty($result['csv_saved'])) {
            $details[] = "full CSV cached";
        }

        echo "DONE: " . implode('; ', $details);
        });
    }

    /*
     * Pulls the WWFF directory for autocompletion in QSO dialogs
     */
    public function update_wwff() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('update_wwff', function () {
        $csvfile = 'https://wwff.co/wwff-data/wwff_directory.csv';
        $wwfffile = './assets/json/wwff.txt';

        // Use stream context to fetch data without loading entire file into memory
        $context = stream_context_create([
            'http' => [
                'timeout' => 60,
                'user_agent' => 'Cloudlog Updater'
            ]
        ]);

        $handle = fopen($csvfile, "r", false, $context);
        if ($handle === FALSE) {
            echo "Something went wrong with fetching the WWFF file";
            return;
        }

        $wwfffilehandle = fopen($wwfffile, 'w');
        if ($wwfffilehandle === FALSE) {
            fclose($handle);
            echo "FAILED: Could not write to wwff.txt file";
            return;
        }

        $nCount = 0;
        $isFirstLine = true;
        
        // Process CSV line by line to avoid memory issues
        while (($row = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if ($isFirstLine) {
                $isFirstLine = false;
                continue; // Skip header line
            }
            
            if (isset($row[0]) && $row[0]) {
                fwrite($wwfffilehandle, $row[0] . PHP_EOL);
                $nCount++;
            }
        }

        fclose($handle);
        fclose($wwfffilehandle);

        if ($nCount > 0) {
            echo "DONE: " . number_format($nCount) . " WWFF's saved";
        } else {
            echo "FAILED: Empty file";
        }
        });
    }

    public function update_pota() {
        $this->load->library('cron_runner');
        $this->cron_runner->run_guarded('update_pota', function () {
        $csvfile = 'https://pota.app/all_parks.csv';

        // Text file used for autocomplete in QSO entry
        $potafile = './assets/json/pota.txt';
        // Persist the full upstream CSV alongside for richer awards features
        $potaCsvLocal = './assets/json/pota_parks.csv';

        $this->load->helper('http_client');
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $csvfile);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Cloudlog Updater');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        cloudlog_http_apply_curl_timeouts($ch, CLOUDLOG_HTTP_CONNECT_TIMEOUT, CLOUDLOG_HTTP_TIMEOUT_BULK);
        $csv = curl_exec($ch);
        curl_close($ch);
        if ($csv === FALSE) {
            echo "Something went wrong with fetching the POTA file";
            return;
        }

        // Try to also save a verbatim copy of the CSV for later lookups (park name/coords)
        $savedCsvOk = @file_put_contents($potaCsvLocal, $csv) !== FALSE;

        $potafilehandle = fopen($potafile, 'w');
        if ($potafilehandle === FALSE) {
            echo"FAILED: Could not write to pota.txt file";
            return;
        }
        $data = str_getcsv($csv,"\n");
        $nCount = 0;
        foreach ($data as $idx => $row) {
           if ($idx == 0) continue; // Skip line we are not interested in
           $row = str_getcsv($row, ',');
           if ($row[0]) {
              fwrite($potafilehandle, $row[0].PHP_EOL);
              $nCount++;
           }
        }

        fclose($potafilehandle);

        if ($nCount > 0)
        {
            echo "DONE: " . number_format($nCount) . " POTA refs saved";
            if ($savedCsvOk) {
                echo ", CSV cached to assets/json/pota_parks.csv";
            } else {
                echo ", but failed to cache full CSV";
            }
        } else {
            echo"FAILED: Empty file";
        }
        });
    }

    // UI-friendly wrapper methods with authorization for use from maintenance page
    
    public function update_clublog_scp_ui() {
        $this->load->model('user_model');
        if(!$this->user_model->authorize(99)) {
            echo '<div class="alert alert-danger">You are not authorized to perform this action.</div>';
            return;
        }
        
        echo '<div class="alert alert-info">';
        $this->update_clublog_scp();
        echo '</div>';
    }

    public function lotw_users_ui() {
        $this->load->model('user_model');
        if(!$this->user_model->authorize(99)) {
            echo '<div class="alert alert-danger">You are not authorized to perform this action.</div>';
            return;
        }
        
        echo '<div class="alert alert-info">';
        $this->lotw_users();
        echo '</div>';
    }

    public function update_dok_ui() {
        $this->load->model('user_model');
        if(!$this->user_model->authorize(99)) {
            echo '<div class="alert alert-danger">You are not authorized to perform this action.</div>';
            return;
        }
        
        echo '<div class="alert alert-info">';
        $this->update_dok();
        echo '</div>';
    }

    public function update_rda_ui() {
        $this->load->model('user_model');
        if(!$this->user_model->authorize(99)) {
            echo '<div class="alert alert-danger">You are not authorized to perform this action.</div>';
            return;
        }

        echo '<div class="alert alert-info">';
        $this->update_rda();
        echo '</div>';
    }

    public function update_sota_ui() {
        $this->load->model('user_model');
        if(!$this->user_model->authorize(99)) {
            echo '<div class="alert alert-danger">You are not authorized to perform this action.</div>';
            return;
        }
        
        echo '<div class="alert alert-info">';
        $this->update_sota();
        echo '</div>';
    }

    public function update_wwff_ui() {
        $this->load->model('user_model');
        if(!$this->user_model->authorize(99)) {
            echo '<div class="alert alert-danger">You are not authorized to perform this action.</div>';
            return;
        }
        
        echo '<div class="alert alert-info">';
        $this->update_wwff();
        echo '</div>';
    }

    public function update_pota_ui() {
        $this->load->model('user_model');
        if(!$this->user_model->authorize(99)) {
            echo '<div class="alert alert-danger">You are not authorized to perform this action.</div>';
            return;
        }
        
        echo '<div class="alert alert-info">';
        $this->update_pota();
        echo '</div>';
    }

}
?>
