<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Drop redundant secondary indexes on the main QSO table.
 *
 * Each dropped index is either an exact duplicate or a strict left-prefix
 * duplicate of an existing index, so removing them reduces write overhead on
 * QSO saves, ADIF imports, and QSL syncs without changing query plans.
 *
 * Each drop verifies via SHOW INDEX that the covering index exists and its
 * leading columns actually cover the index being dropped.
 */
class Migration_drop_redundant_qso_indexes extends CI_Migration {

	private function get_redundant_indexes()
	{
		return array(
			// Left-prefix of idx_efficient_sort (station_id, COL_TIME_ON, COL_PRIMARY_KEY)
			'idx_station_time_on' => array(
				'covered_by' => 'idx_efficient_sort',
				'columns' => '(`station_id`, `COL_TIME_ON`)',
			),
			// Left-prefix of idx_lotw_upload (station_id, COL_LOTW_QSL_SENT, COL_TIME_ON, COL_PROP_MODE)
			'idx_lotw_qsos_to_upload' => array(
				'covered_by' => 'idx_lotw_upload',
				'columns' => '(`station_id`, `COL_LOTW_QSL_SENT`, `COL_TIME_ON`)',
			),
			// Left-prefix of idx_qrz_upload_status (station_id, COL_QRZCOM_QSO_UPLOAD_STATUS, COL_TIME_ON)
			'idx_qrz_upload' => array(
				'covered_by' => 'idx_qrz_upload_status',
				'columns' => '(`station_id`, `COL_QRZCOM_QSO_UPLOAD_STATUS`)',
			),
			// Exact duplicate of HRD_IDX_COL_MODE (COL_MODE)
			'idx_mode' => array(
				'covered_by' => 'HRD_IDX_COL_MODE',
				'columns' => '(`COL_MODE`)',
			),
			// Exact duplicate of HRD_IDX_COL_CONT (COL_CONT)
			'idx_continent' => array(
				'covered_by' => 'HRD_IDX_COL_CONT',
				'columns' => '(`COL_CONT`)',
			),
		);
	}

	private function get_existing_indexes($table)
	{
		$indexes = array();
		$query = $this->db->query("SHOW INDEX FROM `{$table}`");
		if ($query !== FALSE) {
			foreach ($query->result() as $row) {
				if (!isset($row->Key_name, $row->Seq_in_index, $row->Column_name)) {
					continue;
				}
				$seq = (int) $row->Seq_in_index;
				$indexes[$row->Key_name][$seq] = array(
					'column' => strtolower((string) $row->Column_name),
					'sub_part' => isset($row->Sub_part) ? $row->Sub_part : null,
				);
			}
		}
		return $indexes;
	}

	private function index_covers($covering_cols, $target_cols)
	{
		if (empty($target_cols) || count($covering_cols) < count($target_cols)) {
			return false;
		}
		foreach ($target_cols as $seq => $col) {
			if (!isset($covering_cols[$seq])) {
				return false;
			}
			if ($covering_cols[$seq]['column'] !== $col['column'] || $covering_cols[$seq]['sub_part'] != $col['sub_part']) {
				return false;
			}
		}
		return true;
	}

	public function up()
	{
		$table = $this->config->item('table_name');
		if (empty($table) || !$this->db->table_exists($table)) {
			return;
		}

		$saved_db_debug = $this->db->db_debug;
		$this->db->db_debug = false;

		try {
			$existing = $this->get_existing_indexes($table);
			$drops = array();

			foreach ($this->get_redundant_indexes() as $index_name => $meta) {
				$covering_name = $meta['covered_by'];
				if (isset($existing[$index_name], $existing[$covering_name])
					&& $this->index_covers($existing[$covering_name], $existing[$index_name])) {
					$drops[] = "DROP INDEX `{$index_name}`";
				}
			}

			if (!empty($drops)) {
				$this->db->query("ALTER TABLE `{$table}` " . implode(', ', $drops));
			}
		} finally {
			$this->db->db_debug = $saved_db_debug;
		}
	}

	public function down()
	{
		$table = $this->config->item('table_name');
		if (empty($table) || !$this->db->table_exists($table)) {
			return;
		}

		$saved_db_debug = $this->db->db_debug;
		$this->db->db_debug = false;

		try {
			$existing = $this->get_existing_indexes($table);
			$adds = array();

			foreach ($this->get_redundant_indexes() as $index_name => $meta) {
				if (!isset($existing[$index_name])) {
					$adds[] = "ADD INDEX `{$index_name}` {$meta['columns']}";
				}
			}

			if (!empty($adds)) {
				$this->db->query("ALTER TABLE `{$table}` " . implode(', ', $adds));
			}
		} finally {
			$this->db->db_debug = $saved_db_debug;
		}
	}
}
