<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * CLI-only incremental database schema optimizer for existing Cloudlog installs.
 *
 * Safely upgrades older installs without risking web/proxy timeouts:
 * - Converts legacy MyISAM core tables (users, timezones, qsl_images, iota,
 *   queries, and the main QSO table) to InnoDB.
 * - Sanitizes and aligns COL_DXCC from varchar(6) to smallint(6) to match
 *   dxcc_entities.adif on hot JOINs.
 * - Aligns legacy utf8/latin1 lookup tables (dxcc_entities, dxcc_exceptions,
 *   dxcc_prefixes, api) to utf8mb4.
 *
 * Protected by MySQL GET_LOCK and strictly gated on is_cli(). In cron tick
 * mode ($all = false) it executes at most one step per tick; once complete it
 * persists `schema_optimizer_version` in `options` so future ticks are no-ops.
 */
class Schema_optimizer {

	const CURRENT_VERSION = '1';
	const OPTION_NAME = 'schema_optimizer_version';
	const LOCK_NAME = 'cloudlog_schema_optimizer';

	private function get_core_tables($CI)
	{
		$tables = array(
			'users',
			'timezones',
			'qsl_images',
			'iota',
			'queries',
		);

		$qso_table = (string) $CI->config->item('table_name');
		if ($qso_table !== '' && !in_array($qso_table, $tables, true)) {
			// Put the main QSO table last so small tables finish first.
			$tables[] = $qso_table;
		}

		return $tables;
	}

	private function get_charset_tables()
	{
		return array(
			'dxcc_entities',
			'dxcc_exceptions',
			'dxcc_prefixes',
			'api',
		);
	}

	/**
	 * Read-only inspection of current schema optimization state.
	 *
	 * @return array
	 */
	public function get_status()
	{
		$CI =& get_instance();
		$qso_table = (string) $CI->config->item('table_name');
		$core_tables = $this->get_core_tables($CI);
		$charset_tables = $this->get_charset_tables();

		$myisam_tables = array();
		$non_utf8mb4_tables = array();
		$col_dxcc_needs_int = false;

		$saved_db_debug = $CI->db->db_debug;
		$CI->db->db_debug = FALSE;

		try {
			$all_tables = array_values(array_unique(array_merge($core_tables, $charset_tables)));
			if (!empty($all_tables)) {
				$placeholders = implode(',', array_fill(0, count($all_tables), '?'));
				$sql = "SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
				        FROM information_schema.TABLES
				        WHERE TABLE_SCHEMA = DATABASE()
				          AND TABLE_NAME IN ({$placeholders})";
				$query = $CI->db->query($sql, $all_tables);

				if ($query !== FALSE) {
					$by_name = array();
					foreach ($query->result() as $row) {
						$by_name[$row->TABLE_NAME] = $row;
					}

					foreach ($core_tables as $tbl) {
						if (isset($by_name[$tbl]) && strcasecmp((string) $by_name[$tbl]->ENGINE, 'MyISAM') === 0) {
							$myisam_tables[] = $tbl;
						}
					}

					foreach ($charset_tables as $tbl) {
						if (isset($by_name[$tbl])) {
							$collation = strtolower((string) $by_name[$tbl]->TABLE_COLLATION);
							if ($collation !== '' && strpos($collation, 'utf8mb4_') !== 0) {
								$non_utf8mb4_tables[] = $tbl;
							}
						}
					}
				}
			}

			if ($qso_table !== '') {
				$col_query = $CI->db->query(
					"SELECT DATA_TYPE
					 FROM information_schema.COLUMNS
					 WHERE TABLE_SCHEMA = DATABASE()
					   AND TABLE_NAME = ?
					   AND COLUMN_NAME = 'COL_DXCC'
					 LIMIT 1",
					array($qso_table)
				);
				if ($col_query !== FALSE && $col_query->num_rows() > 0) {
					$data_type = strtolower((string) $col_query->row()->DATA_TYPE);
					if (!in_array($data_type, array('smallint', 'int', 'mediumint', 'bigint'), true)) {
						$col_dxcc_needs_int = true;
					}
				}
			}
		} finally {
			$CI->db->db_debug = $saved_db_debug;
		}

		$needs_optimization = !empty($myisam_tables) || !empty($non_utf8mb4_tables) || $col_dxcc_needs_int;

		return array(
			'needs_optimization' => $needs_optimization,
			'myisam_tables' => $myisam_tables,
			'non_utf8mb4_tables' => $non_utf8mb4_tables,
			'col_dxcc_needs_int' => $col_dxcc_needs_int,
		);
	}

	/**
	 * Execute schema optimization steps (CLI only).
	 *
	 * @param bool $all     When true, runs all pending steps; when false, runs at most one step per cron tick.
	 * @param bool $verbose When true, echoes progress lines to stdout.
	 * @return array Summary of actions performed.
	 */
	public function run_cli_step($all = false, $verbose = false)
	{
		if (!is_cli()) {
			return array('status' => 'forbidden', 'actions' => array());
		}

		$CI =& get_instance();

		// Fast path: already completed on a previous CLI run.
		if (!$all && (string) $CI->config->item('option_' . self::OPTION_NAME) === self::CURRENT_VERSION) {
			return array('status' => 'up_to_date', 'actions' => array());
		}

		// Acquire non-blocking MySQL lock so concurrent cron ticks never collide.
		$lock_query = $CI->db->query('SELECT GET_LOCK(?, 0) AS got_lock', array(self::LOCK_NAME));
		$got_lock = ($lock_query !== FALSE && $lock_query->num_rows() > 0 && (int) $lock_query->row()->got_lock === 1);
		if (!$got_lock) {
			return array('status' => 'locked', 'actions' => array());
		}

		$actions = array();
		$errors = array();
		$saved_db_debug = $CI->db->db_debug;
		$CI->db->db_debug = FALSE;

		try {
			$status = $this->get_status();

			if (!$status['needs_optimization']) {
				$this->mark_completed($CI);
				if ($verbose) {
					echo "Schema is already optimized (InnoDB, utf8mb4, numeric COL_DXCC).\n";
				}
				return array('status' => 'up_to_date', 'actions' => array());
			}

			$qso_table = (string) $CI->config->item('table_name');

			// 1. Convert MyISAM tables to InnoDB (small tables first, QSO table last)
			if (!empty($status['myisam_tables'])) {
				// Wide tables like TABLE_HRD_CONTACTS_V01 (160+ columns) exceed InnoDB's
				// static 8126-byte strict-mode DDL check on MariaDB 10.x / MySQL even
				// though actual rows fit easily with ROW_FORMAT=DYNAMIC.
				$prev_strict = null;
				$strict_q = $CI->db->query('SELECT @@SESSION.innodb_strict_mode AS val');
				if ($strict_q !== FALSE && $strict_q->num_rows() > 0) {
					$prev_strict = (int) $strict_q->row()->val;
				}
				$CI->db->query('SET SESSION innodb_strict_mode = 0');

				try {
					foreach ($status['myisam_tables'] as $tbl) {
						if ($verbose) {
							echo "Converting `{$tbl}` from MyISAM to InnoDB (ROW_FORMAT=DYNAMIC)...\n";
						}
						if ($CI->db->query("ALTER TABLE `{$tbl}` ENGINE=InnoDB ROW_FORMAT=DYNAMIC")) {
							$actions[] = "Converted {$tbl} to InnoDB";
							log_message('info', "Schema_optimizer: converted `{$tbl}` to InnoDB (ROW_FORMAT=DYNAMIC).");
						} else {
							$err = $CI->db->error();
							$msg = "Failed to convert `{$tbl}` to InnoDB: " . ($err['message'] ?? 'unknown error');
							$errors[] = $msg;
							log_message('error', 'Schema_optimizer: ' . $msg);
						}

						if (!$all) {
							break;
						}
					}
				} finally {
					if ($prev_strict !== null) {
						$CI->db->query('SET SESSION innodb_strict_mode = ' . $prev_strict);
					}
				}
			}

			// 2. Align legacy lookup table charsets to utf8mb4
			if ($all || empty($actions)) {
				foreach ($status['non_utf8mb4_tables'] as $tbl) {
					if ($verbose) {
						echo "Converting `{$tbl}` charset to utf8mb4...\n";
					}
					if ($CI->db->query("ALTER TABLE `{$tbl}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
						$actions[] = "Converted {$tbl} to utf8mb4";
						log_message('info', "Schema_optimizer: converted `{$tbl}` to utf8mb4.");
					} else {
						$err = $CI->db->error();
						$msg = "Failed to convert `{$tbl}` to utf8mb4: " . ($err['message'] ?? 'unknown error');
						$errors[] = $msg;
						log_message('error', 'Schema_optimizer: ' . $msg);
					}

					if (!$all) {
						break;
					}
				}
			}

			// 3. Sanitize and convert COL_DXCC to smallint(6)
			if (($all || empty($actions)) && $status['col_dxcc_needs_int'] && $qso_table !== '') {
				if ($verbose) {
					echo "Sanitizing and converting `{$qso_table}`.`COL_DXCC` to smallint(6)...\n";
				}
				$CI->db->query(
					"UPDATE `{$qso_table}`
					 SET `COL_DXCC` = NULL
					 WHERE `COL_DXCC` IS NOT NULL
					   AND (`COL_DXCC` = '' OR `COL_DXCC` NOT REGEXP '^[0-9]+$' OR CAST(`COL_DXCC` AS SIGNED) > 32767)"
				);

				if ($CI->db->query("ALTER TABLE `{$qso_table}` MODIFY COLUMN `COL_DXCC` smallint(6) DEFAULT NULL")) {
					$actions[] = "Converted {$qso_table}.COL_DXCC to smallint(6)";
					log_message('info', "Schema_optimizer: converted `{$qso_table}`.COL_DXCC to smallint(6).");
				} else {
					$err = $CI->db->error();
					$msg = "Failed to convert `{$qso_table}`.COL_DXCC: " . ($err['message'] ?? 'unknown error');
					$errors[] = $msg;
					log_message('error', 'Schema_optimizer: ' . $msg);
				}
			}

			// Re-check status and mark complete when everything is optimized
			$after = $this->get_status();
			if (!$after['needs_optimization']) {
				$this->mark_completed($CI);
				if ($verbose) {
					echo "Schema optimization complete.\n";
				}
			} elseif ($verbose) {
				echo "Step complete. Remaining items will run on the next run.\n";
			}
		} finally {
			$CI->db->db_debug = $saved_db_debug;
			$CI->db->query('SELECT RELEASE_LOCK(?)', array(self::LOCK_NAME));
		}

		return array(
			'status' => empty($errors) ? 'ok' : 'partial_error',
			'actions' => $actions,
			'errors' => $errors,
		);
	}

	private function mark_completed($CI)
	{
		$exists = $CI->db->select('option_id')
			->where('option_name', self::OPTION_NAME)
			->limit(1)
			->get('options');

		if ($exists !== FALSE && $exists->num_rows() > 0) {
			$CI->db->where('option_name', self::OPTION_NAME)
				->update('options', array(
					'option_value' => self::CURRENT_VERSION,
					'autoload' => 'yes',
				));
		} else {
			$CI->db->insert('options', array(
				'option_name' => self::OPTION_NAME,
				'option_value' => self::CURRENT_VERSION,
				'autoload' => 'yes',
			));
		}

		$CI->config->set_item('option_' . self::OPTION_NAME, self::CURRENT_VERSION);
		if (class_exists('OptionsLib', FALSE)) {
			OptionsLib::invalidate_autoloads_cache($CI);
		}
	}
}
