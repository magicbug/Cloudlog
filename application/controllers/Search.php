<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Search extends CI_Controller {

	/** @var array<string, true>|null */
	private $allowed_search_fields = null;

	/** @var array<string, true> */
	private $allowed_operators = array(
		'equal' => true,
		'not_equal' => true,
		'begins_with' => true,
		'contains' => true,
		'ends_with' => true,
		'is_empty' => true,
		'is_not_empty' => true,
		'is_null' => true,
		'is_not_null' => true,
		'less' => true,
		'less_or_equal' => true,
		'greater' => true,
		'greater_or_equal' => true,
	);

    function __construct()
    {
        parent::__construct();

        $this->load->helper(array('form', 'url'));
        $this->load->model('user_model');

        // Load language files
        $this->lang->load(array(
          'lotw',
          'eqsl',
          'search',
        ));
    }

	/**
	 * Require a logged-in operator for any Search action that reads/writes
	 * log data, stored queries, or exports. Public access (when enabled) is
	 * limited to index() — the simple callsign search page only.
	 */
    private function require_search_write_access()
    {
        if (!$this->user_model->authorize(2)) {
            $this->session->set_flashdata('notice', 'You\'re not allowed to do that!');
            redirect('dashboard');
        }
    }

	/**
	 * Allow anonymous viewing of the simple search page only when
	 * global_search is enabled. All other Search methods always require login.
	 */
	private function require_search_page_access()
	{
		if ($this->optionslib->get_option('global_search') == 'true') {
			return;
		}
		$this->require_search_write_access();
	}

	/**
	 * Allowlisted QSO table columns for advanced search filters.
	 *
	 * @return array<string, true>
	 */
	private function get_allowed_search_fields()
	{
		if ($this->allowed_search_fields !== null) {
			return $this->allowed_search_fields;
		}

		$this->load->model('Search_filter');
		$this->allowed_search_fields = $this->Search_filter->get_allowed_search_fields();
		return $this->allowed_search_fields;
	}

	public function index()
	{
		$this->require_search_page_access();

		$postedCallsign = trim((string) $this->security->xss_clean($this->input->post('callsign')));
		if ($postedCallsign !== '') {
			redirect('search?callsign=' . rawurlencode($postedCallsign));
			return;
		}

		$queryCallsign = trim((string) $this->security->xss_clean($this->input->get('callsign')));
		if ($queryCallsign === '') {
			$queryCallsign = trim((string) $this->security->xss_clean($this->input->get('q')));
		}
		$queryExact = $this->input->get('exact') === '1';

		$data['page_title'] = "Search";
		$data['initial_search'] = $queryCallsign;
		$data['initial_exact'] = $queryExact;

        $this->load->view('interface_assets/header', $data);
		$this->load->view('search/main');
        $this->load->view('interface_assets/footer');
	}

    // Filter is for advanced searching and filtering of the logbook
    public function filter() {
		$this->require_search_write_access();
        $data['page_title'] = "Search & Filter Logbook";

        $this->load->library('form_validation');

        $this->load->model('Search_filter');

        $data['get_table_names'] = $this->Search_filter->get_table_columns();
		$data['stored_queries'] = $this->Search_filter->get_stored_queries();

        //print_r($this->Search_filter->get_table_columns());

        if ($this->form_validation->run() == FALSE)
        {
            $this->load->view('interface_assets/header', $data);
            $this->load->view('search/filter');
            $this->load->view('interface_assets/footer');
        }
        else
        {
            $this->load->view('interface_assets/header', $data);
            $this->load->view('search/filter');
            $this->load->view('interface_assets/footer');
        }
    }

	// Searches for duplicate QSOs within 30m of time difference
    public function duplicates() {
		$this->require_search_write_access();
		$this->load->model('stations');

		$data['station_profile'] = $this->stations->all_of_user();
        $data['page_title'] = "Duplicate QSOs within 30m time difference";

		$this->load->view('interface_assets/header', $data);
		$this->load->view('search/duplicates');
		$this->load->view('interface_assets/footer');
    }

    public function merge()
    {
        $this->require_search_write_access();

        $ids_raw = $this->security->xss_clean($this->input->get('ids'));
        $ids = array_filter(array_map('intval', explode(',', (string) $ids_raw)));

        $this->load->model('Qso_merge_model', 'qso_merge_model');
        $this->load->library('Qso_merge_field_chooser', null, 'merge_chooser');

        $loaded = $this->qso_merge_model->load_merge_group($ids);
        if (!$loaded['ok']) {
            $this->session->set_flashdata('error', $loaded['message']);
            redirect('search/duplicates');
        }

        $qsos = $loaded['qsos'];
        $default_keeper = $this->merge_chooser->suggest_keeper_id($qsos);
        $default_choices = $this->merge_chooser->default_choices($qsos);
        $fields = $this->merge_chooser->mergeable_fields($qsos);

        $data['page_title'] = lang('search_merge_title');
        $data['qsos'] = $qsos;
        $data['fields'] = $fields;
        $data['default_keeper'] = $default_keeper;
        $data['default_choices'] = $default_choices;
        $data['qso_ids'] = implode(',', array_keys($qsos));

        $this->load->view('interface_assets/header', $data);
        $this->load->view('search/merge');
        $this->load->view('interface_assets/footer');
    }

    public function merge_preview()
    {
        $this->require_search_write_access();
        header('Content-Type: application/json');

        $ids = array_filter(array_map('intval', explode(',', (string) $this->input->post('ids'))));
        $keeper_id = (int) $this->input->post('keeper_id');
        $field_sources = $this->input->post('field_sources');
        if (!is_array($field_sources)) {
            $field_sources = [];
        }

        $this->load->model('Qso_merge_model', 'qso_merge_model');
        $loaded = $this->qso_merge_model->load_merge_group($ids);
        if (!$loaded['ok']) {
            echo json_encode(['ok' => false, 'message' => $loaded['message']]);
            return;
        }

        if (!isset($loaded['qsos'][$keeper_id])) {
            echo json_encode(['ok' => false, 'message' => 'Invalid keeper QSO.']);
            return;
        }

        $preview = $this->qso_merge_model->build_merged_preview($keeper_id, $loaded['qsos'], $field_sources);
        echo json_encode(['ok' => true, 'preview' => $preview]);
    }

    public function merge_confirm()
    {
        $this->require_search_write_access();
        header('Content-Type: application/json');

        $ids = array_filter(array_map('intval', explode(',', (string) $this->input->post('ids'))));
        $keeper_id = (int) $this->input->post('keeper_id');
        $field_sources = $this->input->post('field_sources');
        if (!is_array($field_sources)) {
            $field_sources = [];
        }

        $this->load->model('Qso_merge_model', 'qso_merge_model');
        $delete_ids = array_values(array_diff($ids, [$keeper_id]));
        $result = $this->qso_merge_model->execute_merge($keeper_id, $delete_ids, $field_sources);

        if (!$result['ok']) {
            echo json_encode($result);
            return;
        }

        echo json_encode([
            'ok' => true,
            'keeper_id' => $result['keeper_id'],
            'redirect' => site_url('logbook/view/' . $result['keeper_id']),
        ]);
    }

	// Searches for incorrect CQ Zones
	public function incorrect_cq_zones() {
		$this->require_search_write_access();
		$this->load->model('stations');

		$data['station_profile'] = $this->stations->all_of_user();
		$data['page_title'] = "Incorrectly logged CQ zones";

		$this->load->view('interface_assets/header', $data);
		$this->load->view('search/cqzones');
		$this->load->view('interface_assets/footer');
	}

	// Searches for unconfirmed Lotw QSOs where QSO partner has uploaded to LoTW after the QSO date
	public function lotw_unconfirmed() {
		$this->require_search_write_access();
		$this->load->model('stations');

		$data['station_profile'] = $this->stations->all_of_user();
		$data['page_title'] = "QSOs unconfirmed on LoTW, but the callsign has uploaded to LoTW after QSO date";

		$this->load->view('interface_assets/header', $data);
		$this->load->view('search/lotw_unconfirmed');
		$this->load->view('interface_assets/footer');
	}

    function json_result() {
		  $this->require_search_write_access();
          if(isset($_POST['search'])) {
			  $result = $this->fetchQueryResult($_POST['search'], false);
			  if ($result === false) {
				  echo json_encode(array());
				  return;
			  }
			  echo json_encode($result->result_array());
		  }
    }

	function get_stored_queries() {
		$this->require_search_write_access();
		$this->load->model('Search_filter');
		$data['result'] = $this->Search_filter->get_stored_queries();
		$this->load->view('search/stored_queries', $data);
	}

	function search_result() {
		$this->require_search_write_access();
		if(isset($_POST['search'])) {
			$results = $this->fetchQueryResult($_POST['search'], false);
			if ($results === false) {
				echo '<div class="alert alert-danger m-2">Invalid search filter.</div>';
				return;
			}
			$data['results'] = $results;
			$this->load->view('search/search_result_ajax', $data);
		}
	}

	function export_to_adif() {
		$this->require_search_write_access();
		if(isset($_POST['search'])) {
			$qsos = $this->fetchQueryResult($_POST['search'], false);
			if ($qsos === false) {
				show_error('Invalid search filter', 400);
				return;
			}
			$data['qsos'] = $qsos;
			$this->load->view('adif/data/exportall', $data);
		}
	}

	function export_stored_query_to_adif() {
		$this->require_search_write_access();
		$qsos = $this->run_owned_stored_query($this->input->post('id'));
		if ($qsos === null) {
			show_error('Stored query not found', 404);
			return;
		}
		$data['qsos'] = $qsos;
		$this->load->view('adif/data/exportall', $data);
	}

	function run_query() {
		$this->require_search_write_access();
		$results = $this->run_owned_stored_query($this->input->post('id'));
		if ($results === null) {
			echo '<div class="alert alert-danger m-2">Stored query not found or could not be run.</div>';
			return;
		}
		$data['results'] = $results;
		$this->load->view('search/search_result_ajax', $data);
	}

	/**
	 * Load a stored query owned by the session user and return results.
	 * Prefers query_json (rebuild via query builder); legacy SQL is only
	 * re-executed after ownership + SELECT-only checks.
	 *
	 * @return CI_DB_result|null
	 */
	private function run_owned_stored_query($id)
	{
		$this->load->model('Search_filter');
		$row = $this->Search_filter->get_owned_query($id);
		if ($row === null) {
			return null;
		}

		if (!empty($row->query_json)) {
			$result = $this->fetchQueryResult($row->query_json, false);
			return ($result === false) ? null : $result;
		}

		$legacy = $this->execute_legacy_stored_select(isset($row->query) ? $row->query : '');
		return ($legacy === false) ? null : $legacy;
	}

	/**
	 * Conservative gate for pre-query_json rows that still store compiled SQL.
	 *
	 * @return CI_DB_result|false
	 */
	private function execute_legacy_stored_select($sql)
	{
		$sql = trim((string) $sql);
		if ($sql === '') {
			return false;
		}

		if (!preg_match('/^SELECT\b/i', $sql)) {
			return false;
		}

		// Disallow multiple statements and common write/dangerous constructs.
		if (strpos($sql, ';') !== false) {
			return false;
		}

		if (preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE|REPLACE|GRANT|UNION|INTO\s+OUTFILE|LOAD_FILE|INFORMATION_SCHEMA|SLEEP\s*\(|BENCHMARK\s*\()/i', $sql)) {
			return false;
		}

		return $this->db->query($sql);
	}

	function save_query() {
		$this->require_search_write_access();
		if(isset($_POST['search'])) {
			$search_json = $_POST['search'];
			// Validate filters by compiling (allowlisted fields/operators).
			$query = $this->fetchQueryResult($search_json, true);
			if ($query === false) {
				header('Content-Type: application/json');
				http_response_code(400);
				echo json_encode(array('error' => 'Invalid search filter'));
				return;
			}

			$data = array(
				'userid' => xss_clean($this->session->userdata('user_id')),
				'query' => $query,
				'query_json' => $search_json,
				'description' => xss_clean($_POST['description'])
			);

			$this->db->insert('queries', $data);
			$last_id = $this->db->insert_id();
			header('Content-Type: application/json');
			echo json_encode(array('id' => $last_id, 'description' => xss_clean($_POST['description'])));
		}
	}

	function delete_query() {
		$this->require_search_write_access();
		$id = xss_clean($this->input->post('id'));
		$this->load->model('search_filter');
		$this->search_filter->delete_query($id);
	}

	function save_edited_query() {
		$this->require_search_write_access();
		$data = array(
			'description' => xss_clean($this->input->post('description')),
		);

		$this->db->where('id', xss_clean($this->input->post('id')));
		$this->db->where('userid', $this->session->userdata('user_id'));
		$this->db->update('queries', $data);
	}

	function buildWhere(array $object, ?string $condition = null): void
	{
		/*
		 * The $object is one of the following:
		 * - a group, with 'condition' and 'rules' keys
		 * - a condition, that is either 'AND' or 'OR' depending on the parent group setting
		 */
		$objectIsGroup = isset($object['condition']);
		if ($objectIsGroup) {
			$groupCondition = strtoupper((string) $object['condition']);
			if ($groupCondition !== 'AND' && $groupCondition !== 'OR') {
				throw new InvalidArgumentException('Invalid search group condition');
			}
			if (!isset($object['rules']) || !is_array($object['rules'])) {
				throw new InvalidArgumentException('Invalid search group rules');
			}
			if ($condition === null || $condition === 'AND') {
				$this->db->group_start();
			} else {
				$this->db->or_group_start();
			}
			foreach ($object['rules'] as $rule) {
				/*
				 * Now iterate over the children, that are either groups or conditions
				 */
				$this->buildWhere($rule, $groupCondition);
			}
			$this->db->group_end();
		} else {
			if (!isset($object['field'], $object['operator']) || !is_string($object['field']) || !is_string($object['operator'])) {
				throw new InvalidArgumentException('Invalid search rule');
			}

			$columnField = $object['field'];
			$allowed_fields = $this->get_allowed_search_fields();
			if (!isset($allowed_fields[$columnField])) {
				throw new InvalidArgumentException('Invalid search field');
			}

			if (!isset($this->allowed_operators[$object['operator']])) {
				throw new InvalidArgumentException('Invalid search operator');
			}

			$object['field'] = $this->config->item('table_name') . '.' . $columnField;

			if ($object['operator'] == "equal") {
				$qslStatusFields = array(
					'COL_QSL_SENT',
					'COL_QSL_RCVD',
					'COL_LOTW_QSL_SENT',
					'COL_LOTW_QSL_RCVD',
					'COL_EQSL_QSL_SENT',
					'COL_EQSL_QSL_RCVD',
					'COL_QRZCOM_QSO_UPLOAD_STATUS',
					'COL_QRZCOM_QSO_DOWNLOAD_STATUS',
					'COL_CLUBLOG_QSO_UPLOAD_STATUS',
				);
				if ($object['value'] === 'N' && in_array($columnField, $qslStatusFields, true)) {
					if ($condition == "AND") {
						$this->db->group_start();
					} else {
						$this->db->or_group_start();
					}
					$this->db->where($object['field'], $object['value']);
					$this->db->or_where($object['field'] . ' IS NULL');
					$this->db->or_where($object['field'], '');
					$this->db->group_end();
				} elseif ($condition == "AND") {
					$this->db->where($object['field'], $object['value']);
				} else {
					$this->db->or_where($object['field'], $object['value']);
				}
			}

			if ($object['operator'] == "not_equal") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' !=', $object['value']);
				} else {
					$this->db->or_where($object['field'] . ' !=', $object['value']);
				}
			}

			if ($object['operator'] == "begins_with") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' like ', $object['value'] . "%");
				} else {
					$this->db->or_where($object['field'] . ' like ', $object['value'] . "%");
				}
			}

			if ($object['operator'] == "contains") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' like ', "%" . $object['value'] . "%");
				} else {
					$this->db->or_where($object['field'] . ' like ', "%" . $object['value'] . "%");
				}
			}

			if ($object['operator'] == "ends_with") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' like ', "%" . $object['value']);
				} else {
					$this->db->or_where($object['field'] . ' like ', "%" . $object['value']);
				}
			}

			if ($object['operator'] == "is_empty") {
				if ($condition == "AND") {
					$this->db->where($object['field'], '');
				} else {
					$this->db->or_where($object['field'], '');
				}
			}

			if ($object['operator'] == "is_not_empty") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' !=', '');
				} else {
					$this->db->or_where($object['field'] . ' !=', '');
				}
			}

			if ($object['operator'] == "is_null") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' IS NULL');
				} else {
					$this->db->or_where($object['field'] . ' IS NULL');
				}
			}

			if ($object['operator'] == "is_not_null") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' IS NOT NULL');
				} else {
					$this->db->or_where($object['field'] . ' IS NOT NULL');
				}
			}


			if ($object['operator'] == "less") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' <', $object['value']);
				} else {
					$this->db->or_where($object['field'] . ' <', $object['value']);
				}
			}

			if ($object['operator'] == "less_or_equal") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' <=', $object['value']);
				} else {
					$this->db->or_where($object['field'] . ' <=', $object['value']);
				}
			}

			if ($object['operator'] == "greater") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' >', $object['value']);
				} else {
					$this->db->or_where($object['field'] . ' >', $object['value']);
				}
			}

			if ($object['operator'] == "greater_or_equal") {
				if ($condition == "AND") {
					$this->db->where($object['field'] . ' >=', $object['value']);
				} else {
					$this->db->or_where($object['field'] . ' >=', $object['value']);
				}
			}
		}
	}

	function fetchQueryResult($json, $returnquery) {
		$search_items = json_decode($json, true);
		if (!is_array($search_items)) {
			return false;
		}

		$this->db->select($this->config->item('table_name').'.*, station_profile.*, dxcc_entities.name as station_country, dxcc_entities.lat, dxcc_entities.`long`', false);

		try {
			$this->db->group_start();
			$this->buildWhere($search_items);
			$this->db->group_end();
		} catch (InvalidArgumentException $e) {
			$this->db->reset_query();
			return false;
		}

		$this->db->order_by('COL_TIME_ON', 'DESC');
		$this->db->join('station_profile', 'station_profile.station_id = '.$this->config->item('table_name').'.station_id');
		$this->db->join('dxcc_entities', $this->config->item('table_name').'.col_dxcc = dxcc_entities.adif', 'left');
		$this->db->where('station_profile.user_id', $this->session->userdata('user_id'));

		if ($returnquery) {
			$query = $this->db->get_compiled_select($this->config->item('table_name'));
		} else {
			$query = $this->db->get($this->config->item('table_name'));
		}
		return $query;
	}
}
