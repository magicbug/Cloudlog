<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Yearinreview extends CI_Controller
{
	public function index()
	{
		$this->load->model('user_model');
		if (!$this->user_model->authorize(2)) {
			$this->session->set_flashdata('notice', 'You\'re not allowed to do that!');
			redirect('dashboard');
			return;
		}

		$this->load->model('logbooks_model');
		$this->load->model('stations');

		$active_logbook_id = (int) $this->session->userdata('active_station_logbook');
		$locations = $this->logbooks_model->list_logbook_relationships($active_logbook_id);
		$logbook_row = null;
		if ($active_logbook_id > 0) {
			$lb_q = $this->logbooks_model->logbook($active_logbook_id);
			if ($lb_q && $lb_q->num_rows() > 0) {
				$logbook_row = $lb_q->row();
			}
		}

		$active_station_id = (int) $this->stations->find_active();
		$station_profile = null;
		if ($active_station_id > 0) {
			$sp_q = $this->stations->profile($active_station_id);
			if ($sp_q && $sp_q->num_rows() > 0) {
				$station_profile = $sp_q->row();
			}
		}

		$callsign = $station_profile && !empty($station_profile->station_callsign)
			? strtoupper((string) $station_profile->station_callsign)
			: strtoupper((string) $this->session->userdata('user_callsign'));
		$station_grid = $station_profile && !empty($station_profile->station_gridsquare)
			? strtoupper((string) $station_profile->station_gridsquare)
			: strtoupper((string) $this->session->userdata('user_locator'));
		$public_slug = ($logbook_row && !empty($logbook_row->public_slug)) ? (string) $logbook_row->public_slug : '';
		$logbook_name = ($logbook_row && !empty($logbook_row->logbook_name)) ? (string) $logbook_row->logbook_name : 'Logbook';

		$measurement_base = $this->session->userdata('user_measurement_base') ?: $this->config->item('measurement_base') ?: 'K';

		$data = $this->build_review_data($locations, $callsign, $station_grid, $logbook_name, $measurement_base, $public_slug, false);
		$data['page_title'] = 'Year in Review — ' . $data['selected_year'];

		$this->load->view('interface_assets/header', $data);
		$this->load->view('yearinreview/index', $data);
		$this->load->view('interface_assets/footer');
	}

	public function public_view($slug = '')
	{
		$slug = trim((string) $slug);
		if ($slug === '') {
			show_404();
			return;
		}

		$this->load->model('logbooks_model');
		$this->load->model('stations');

		$logbook_id = $this->logbooks_model->public_slug_exists_logbook_id($slug);
		if (!$logbook_id) {
			show_404();
			return;
		}

		$locations = $this->logbooks_model->list_logbook_relationships($logbook_id);
		$lb_q = $this->logbooks_model->logbook($logbook_id);
		$logbook_row = ($lb_q && $lb_q->num_rows() > 0) ? $lb_q->row() : null;
		$logbook_name = ($logbook_row && !empty($logbook_row->logbook_name)) ? (string) $logbook_row->logbook_name : 'Public Logbook';

		$callsign = $logbook_name;
		$station_grid = '';
		if (!empty($locations) && is_array($locations)) {
			$sp_q = $this->stations->profile((int) $locations[0]);
			if ($sp_q && $sp_q->num_rows() > 0) {
				$sp = $sp_q->row();
				if (!empty($sp->station_callsign)) {
					$callsign = strtoupper((string) $sp->station_callsign);
				}
				if (!empty($sp->station_gridsquare)) {
					$station_grid = strtoupper((string) $sp->station_gridsquare);
				}
			}
		}

		$measurement_base = $this->config->item('measurement_base') ?: 'K';
		$data = $this->build_review_data($locations, $callsign, $station_grid, $logbook_name, $measurement_base, $slug, true);
		$data['page_title'] = $callsign . ' — Year in Review ' . $data['selected_year'];

		$this->load->view('interface_assets/header', $data);
		$this->load->view('yearinreview/index', $data);
		$this->load->view('interface_assets/footer');
	}

	private function build_review_data($locations, $callsign, $station_grid, $logbook_name, $measurement_base, $public_slug, $is_public)
	{
		$this->load->library('qra');
		$table = $this->config->item('table_name');

		// Discover available years
		$available_years = array();
		if (!empty($locations) && is_array($locations)) {
			$this->db->select('DISTINCT YEAR(COL_TIME_ON) AS yr', false);
			$this->db->from($table);
			$this->db->where_in('station_id', $locations);
			$this->db->where('COL_TIME_ON IS NOT NULL', null, false);
			$this->db->order_by('yr', 'DESC');
			foreach ($this->db->get()->result() as $yr_row) {
				if (!empty($yr_row->yr)) {
					$available_years[] = (int) $yr_row->yr;
				}
			}
		}

		$current_year = (int) date('Y');
		$req_year = (int) $this->input->get('year');
		if ($req_year > 1900 && in_array($req_year, $available_years, true)) {
			$selected_year = $req_year;
		} elseif (!empty($available_years)) {
			$selected_year = $available_years[0];
		} else {
			$selected_year = $current_year;
			$available_years = array($current_year);
		}

		$req_month = (int) $this->input->get('month');
		$selected_month = ($req_month >= 1 && $req_month <= 12) ? $req_month : 0;

		if ($selected_month > 0) {
			$start_date = sprintf('%04d-%02d-01 00:00:00', $selected_year, $selected_month);
			$end_date = date('Y-m-t 23:59:59', strtotime($start_date));
			$period_label = date('F Y', strtotime($start_date));
		} else {
			$start_date = sprintf('%04d-01-01 00:00:00', $selected_year);
			$end_date = sprintf('%04d-12-31 23:59:59', $selected_year);
			$period_label = (string) $selected_year;
		}

		$unit_label = ($measurement_base === 'M') ? 'mi' : (($measurement_base === 'N') ? 'nmi' : 'km');

		// Home coordinates for map & distance fallback
		$home_lat = null;
		$home_lng = null;
		if (strlen($station_grid) >= 4) {
			$home_loc = $this->qra->qra2latlong($station_grid);
			if (is_array($home_loc) && count($home_loc) >= 2 && ($home_loc[0] != 0 || $home_loc[1] != 0)) {
				$home_lat = (float) $home_loc[0];
				$home_lng = (float) $home_loc[1];
			}
		}

		$total_qsos = 0;
		$unique_calls = array();
		$dxcc_set = array();
		$grid_set = array();
		$band_counts = array();
		$mode_counts = array();
		$day_counts = array();
		$month_counts = array_fill(1, 12, 0);
		$furthest = null;
		$map_points = array();
		$new_dxcc_count = 0;

		if (!empty($locations) && is_array($locations)) {
			// Previously worked DXCCs before this period (for "New DXCCs" count)
			$prior_dxcc = array();
			$this->db->select('DISTINCT COL_DXCC', false);
			$this->db->from($table);
			$this->db->where_in('station_id', $locations);
			$this->db->where('COL_TIME_ON <', $start_date);
			$this->db->where('COL_DXCC >', 0);
			foreach ($this->db->get()->result() as $p) {
				$prior_dxcc[(int) $p->COL_DXCC] = true;
			}

			// Fetch QSOs in selected period
			$this->db->select('COL_CALL, COL_BAND, COL_MODE, COL_SUBMODE, COL_TIME_ON, COL_GRIDSQUARE, COL_COUNTRY, COL_DXCC, COL_DISTANCE');
			$this->db->from($table);
			$this->db->where_in('station_id', $locations);
			$this->db->where('COL_TIME_ON >=', $start_date);
			$this->db->where('COL_TIME_ON <=', $end_date);
			$this->db->order_by('COL_TIME_ON', 'ASC');
			$rows = $this->db->get()->result();

			$total_qsos = count($rows);
			$grid_cache = array();
			$max_map_points = 180;
			$step = ($total_qsos > $max_map_points) ? (int) ceil($total_qsos / $max_map_points) : 1;

			foreach ($rows as $idx => $r) {
				$call = strtoupper(trim((string) $r->COL_CALL));
				if ($call !== '') {
					$unique_calls[$call] = true;
				}

				$dxcc_id = (int) $r->COL_DXCC;
				if ($dxcc_id > 0) {
					if (!isset($dxcc_set[$dxcc_id]) && !isset($prior_dxcc[$dxcc_id])) {
						$new_dxcc_count++;
					}
					$dxcc_set[$dxcc_id] = true;
				}

				$band = trim((string) $r->COL_BAND);
				if ($band !== '') {
					$band_counts[$band] = ($band_counts[$band] ?? 0) + 1;
				}

				$mode = trim((string) (!empty($r->COL_SUBMODE) ? $r->COL_SUBMODE : $r->COL_MODE));
				if ($mode !== '') {
					$mode_counts[$mode] = ($mode_counts[$mode] ?? 0) + 1;
				}

				$ts = strtotime((string) $r->COL_TIME_ON);
				if ($ts) {
					$day_key = date('Y-m-d', $ts);
					$day_counts[$day_key] = ($day_counts[$day_key] ?? 0) + 1;
					$m = (int) date('n', $ts);
					if ($m >= 1 && $m <= 12) {
						$month_counts[$m]++;
					}
				}

				$grid = strtoupper(trim((string) $r->COL_GRIDSQUARE));
				$grid4 = strlen($grid) >= 4 ? substr($grid, 0, 4) : '';
				if ($grid4 !== '') {
					$grid_set[$grid4] = true;
				}

				$dist_val = null;
				if (is_numeric($r->COL_DISTANCE) && (float) $r->COL_DISTANCE > 0) {
					$km = (float) $r->COL_DISTANCE;
					if ($measurement_base === 'M') {
						$dist_val = round($km * 0.621371, 1);
					} elseif ($measurement_base === 'N') {
						$dist_val = round($km * 0.539957, 1);
					} else {
						$dist_val = round($km, 1);
					}
				} elseif ($grid4 !== '' && strlen($station_grid) >= 4) {
					$d = $this->qra->distance($station_grid, $grid, $measurement_base);
					if (is_numeric($d) && (float) $d > 0) {
						$dist_val = round((float) $d, 1);
					}
				}

				if ($dist_val !== null && ($furthest === null || $dist_val > $furthest['distance'])) {
					$furthest = array(
						'call' => $call,
						'country' => ucwords(strtolower((string) $r->COL_COUNTRY)),
						'band' => $band,
						'mode' => $mode,
						'grid' => $grid,
						'date' => $ts ? date('Y-m-d', $ts) : '',
						'distance' => $dist_val,
						'unit' => $unit_label,
					);
				}

				// Sample points for the animated QSO map
				if ($grid4 !== '' && ($idx % $step === 0 || count($map_points) < 20)) {
					if (!isset($grid_cache[$grid])) {
						$loc = $this->qra->qra2latlong($grid);
						$grid_cache[$grid] = (is_array($loc) && count($loc) >= 2 && ($loc[0] != 0 || $loc[1] != 0))
							? array((float) $loc[0], (float) $loc[1])
							: false;
					}
					if ($grid_cache[$grid] !== false) {
						$map_points[] = array(
							'lat' => $grid_cache[$grid][0],
							'lng' => $grid_cache[$grid][1],
							'call' => $call,
							'band' => $band,
							'mode' => $mode,
							'grid' => $grid,
							'date' => $ts ? date('Y-m-d', $ts) : '',
						);
					}
				}
			}
		}

		arsort($band_counts);
		arsort($mode_counts);
		$top_bands = array_slice($band_counts, 0, 6, true);
		$top_modes = array_slice($mode_counts, 0, 6, true);

		// Longest operating streak (consecutive days) & busiest day
		$longest_streak = 0;
		$busiest_day = null;
		if (!empty($day_counts)) {
			$dates = array_keys($day_counts);
			sort($dates);
			$curr_streak = 0;
			$prev_ts = null;
			foreach ($dates as $d_str) {
				$d_ts = strtotime($d_str);
				if ($prev_ts !== null && (($d_ts - $prev_ts) === 86400)) {
					$curr_streak++;
				} else {
					$curr_streak = 1;
				}
				if ($curr_streak > $longest_streak) {
					$longest_streak = $curr_streak;
				}
				$prev_ts = $d_ts;

				if ($busiest_day === null || $day_counts[$d_str] > $busiest_day['count']) {
					$busiest_day = array('date' => $d_str, 'count' => $day_counts[$d_str]);
				}
			}
		}

		return array(
			'callsign' => $callsign,
			'station_grid' => $station_grid,
			'logbook_name' => $logbook_name,
			'public_slug' => $public_slug,
			'is_public' => $is_public,
			'available_years' => $available_years,
			'selected_year' => $selected_year,
			'selected_month' => $selected_month,
			'period_label' => $period_label,
			'unit_label' => $unit_label,
			'total_qsos' => $total_qsos,
			'unique_callsigns' => count($unique_calls),
			'active_days' => count($day_counts),
			'dxcc_worked' => count($dxcc_set),
			'new_dxcc_count' => $new_dxcc_count,
			'grids_worked' => count($grid_set),
			'longest_streak' => $longest_streak,
			'busiest_day' => $busiest_day,
			'furthest' => $furthest,
			'top_bands' => $top_bands,
			'top_modes' => $top_modes,
			'month_counts' => $month_counts,
			'home_lat' => $home_lat,
			'home_lng' => $home_lng,
			'map_points' => $map_points,
		);
	}
}
