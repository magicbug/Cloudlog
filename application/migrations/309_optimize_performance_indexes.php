<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Add missing high-value composite indexes and drop verified redundant
 * left-prefix / exact duplicate indexes across hot tables.
 *
 * Every addition checks SHOW INDEX first so the migration is idempotent.
 * Every drop verifies via SHOW INDEX that the covering index exists and
 * its leading columns actually cover the index being dropped.
 */
class Migration_optimize_performance_indexes extends CI_Migration {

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

	private function add_index_if_missing($table, $index_name, $columns_sql)
	{
		if (!$this->db->table_exists($table)) {
			return;
		}
		$existing = $this->get_existing_indexes($table);
		if (!isset($existing[$index_name])) {
			$this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$index_name}` ({$columns_sql})");
		}
	}

	private function drop_redundant_indexes($table, array $redundant_map)
	{
		if (!$this->db->table_exists($table)) {
			return;
		}
		$existing = $this->get_existing_indexes($table);
		$drops = array();
		foreach ($redundant_map as $index_name => $covering_name) {
			if (isset($existing[$index_name], $existing[$covering_name])
				&& $this->index_covers($existing[$covering_name], $existing[$index_name])) {
				$drops[] = "DROP INDEX `{$index_name}`";
			}
		}
		if (!empty($drops)) {
			$this->db->query("ALTER TABLE `{$table}` " . implode(', ', $drops));
		}
	}

	public function up()
	{
		$qso_table = $this->config->item('table_name');
		$saved_db_debug = $this->db->db_debug;
		$this->db->db_debug = false;

		try {
			// 1. Add missing composite indexes
			if (!empty($qso_table) && $this->db->table_exists($qso_table)) {
				if ($this->db->field_exists('COL_CLUBLOG_QSO_UPLOAD_STATUS', $qso_table)) {
					$this->add_index_if_missing($qso_table, 'idx_station_clublog_upload', '`station_id`, `COL_CLUBLOG_QSO_UPLOAD_STATUS`');
				}
				if ($this->db->field_exists('COL_CLUBLOG_QSO_DOWNLOAD_STATUS', $qso_table)
					&& $this->db->field_exists('COL_CLUBLOG_QSO_DOWNLOAD_DATE', $qso_table)) {
					$this->add_index_if_missing($qso_table, 'idx_station_clublog_download', '`station_id`, `COL_CLUBLOG_QSO_DOWNLOAD_STATUS`, `COL_CLUBLOG_QSO_DOWNLOAD_DATE`');
				}

				// 2. Drop verified redundant indexes on QSO table
				$this->drop_redundant_indexes($qso_table, array(
					'HRD_IDX_COL_CALL' => 'idx_call_time_band',
				));
			}

			$this->add_index_if_missing('station_profile', 'idx_user_station_active', '`user_id`, `station_active`');

			// 3. Drop verified redundant indexes on support tables
			$this->drop_redundant_indexes('lotw_users', array(
				'idx_callsign' => 'callsign_UNIQUE',
			));
			$this->drop_redundant_indexes('cat', array(
				'idx_user_id' => 'idx_user_timestamp',
			));
			$this->drop_redundant_indexes('options', array(
				'idx_autoload' => 'idx_autoload_name',
			));
			$this->drop_redundant_indexes('station_profile', array(
				'idx_hrdlog_username' => 'idx_hrdlog_complete',
			));
			$this->drop_redundant_indexes('adif_modes', array(
				'idx_active' => 'idx_active_mode_submode',
				'idx_mode' => 'idx_mode_submode',
			));
			$this->drop_redundant_indexes('bandxuser', array(
				'idx_userid' => 'idx_userid_active',
			));
		} finally {
			$this->db->db_debug = $saved_db_debug;
		}
	}

	public function down()
	{
		$qso_table = $this->config->item('table_name');
		$saved_db_debug = $this->db->db_debug;
		$this->db->db_debug = false;

		try {
			if (!empty($qso_table) && $this->db->table_exists($qso_table)) {
				$existing = $this->get_existing_indexes($qso_table);
				if (isset($existing['idx_station_clublog_upload'])) {
					$this->db->query("ALTER TABLE `{$qso_table}` DROP INDEX `idx_station_clublog_upload`");
				}
				if (isset($existing['idx_station_clublog_download'])) {
					$this->db->query("ALTER TABLE `{$qso_table}` DROP INDEX `idx_station_clublog_download`");
				}
			}
			if ($this->db->table_exists('station_profile')) {
				$existing = $this->get_existing_indexes('station_profile');
				if (isset($existing['idx_user_station_active'])) {
					$this->db->query("ALTER TABLE `station_profile` DROP INDEX `idx_user_station_active`");
				}
			}
		} finally {
			$this->db->db_debug = $saved_db_debug;
		}
	}
}
