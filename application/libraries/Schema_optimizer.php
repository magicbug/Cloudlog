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

		// Avoid hammering the DB every cron tick if a previous step failed
		if (!$all && $this->in_cron_cooldown()) {
			return array('status' => 'cooldown', 'actions' => array());
		}

		// Acquire non-blocking MySQL lock so concurrent cron ticks never collide.
		$lock_query = $CI->db->query('SELECT GET_LOCK(?, 0) AS got_lock', array(self::LOCK_NAME));
		$got_lock = ($lock_query !== FALSE && $lock_query->num_rows() > 0 && (int) $lock_query->row()->got_lock === 1);
		if (!$got_lock) {
			if ($verbose) {
				echo "Another schema optimization is currently in progress (lock held).\n";
			}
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
				// Best-effort: relax innodb_strict_mode for this session when permitted
				// (MariaDB allows this for normal users; MySQL 8.0 requires SESSION_VARIABLES_ADMIN,
				// so ignore privilege errors and rely on the TEXT fallback if error 1118 occurs).
				$prev_strict = null;
				$strict_res = $this->safe_query($CI, 'SELECT @@SESSION.innodb_strict_mode AS val');
				if ($strict_res['ok'] && $strict_res['query']->num_rows() > 0) {
					$prev_strict = (int) $strict_res['query']->row()->val;
				}
				$relaxed_strict = $this->safe_query($CI, 'SET SESSION innodb_strict_mode = 0')['ok'];

				try {
					foreach ($status['myisam_tables'] as $tbl) {
						if ($verbose) {
							echo "Converting `{$tbl}` from MyISAM to InnoDB (ROW_FORMAT=DYNAMIC)...\n";
						}
						$res = $this->safe_query($CI, "ALTER TABLE `{$tbl}` ENGINE=InnoDB ROW_FORMAT=DYNAMIC");
						if ($res['ok']) {
							$actions[] = "Converted {$tbl} to InnoDB";
							log_message('info', "Schema_optimizer: converted `{$tbl}` to InnoDB (ROW_FORMAT=DYNAMIC).");
						} else {
							$err_code = $res['code'];
							$err_msg = $res['message'];

							// Error 1118 (Row size too large > 8126): convert unindexed wide
							// VARCHAR(>=32) columns to TEXT in the same ALTER so InnoDB accepts
							// the 160+ column QSO table on MariaDB 10.x / MySQL 5.7-8.0.
							if ($err_code === 1118 || stripos($err_msg, 'Row size too large') !== false) {
								$converted = $this->convert_wide_table_to_innodb($CI, $tbl, $verbose, $actions, $errors);
								if (!$converted && !$all) {
									$this->mark_cron_cooldown($CI);
								}
							} else {
								$msg = "Failed to convert `{$tbl}` to InnoDB: {$err_msg}";
								$errors[] = $msg;
								log_message('error', 'Schema_optimizer: ' . $msg);
								if (!$all) {
									$this->mark_cron_cooldown($CI);
								}
							}
						}

						if (!$all) {
							break;
						}
					}
				} finally {
					if ($relaxed_strict && $prev_strict !== null) {
						$this->safe_query($CI, 'SET SESSION innodb_strict_mode = ' . $prev_strict);
					}
				}
			}

			// 2. Align legacy lookup table charsets to utf8mb4
			if ($all || empty($actions)) {
				foreach ($status['non_utf8mb4_tables'] as $tbl) {
					if ($verbose) {
						echo "Converting `{$tbl}` charset to utf8mb4...\n";
					}
					$res = $this->safe_query($CI, "ALTER TABLE `{$tbl}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
					if ($res['ok']) {
						$actions[] = "Converted {$tbl} to utf8mb4";
						log_message('info', "Schema_optimizer: converted `{$tbl}` to utf8mb4.");
					} else {
						$msg = "Failed to convert `{$tbl}` to utf8mb4: " . $res['message'];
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
				$this->safe_query(
					$CI,
					"UPDATE `{$qso_table}`
					 SET `COL_DXCC` = NULL
					 WHERE `COL_DXCC` IS NOT NULL
					   AND (`COL_DXCC` = '' OR `COL_DXCC` NOT REGEXP '^[0-9]+$' OR CAST(`COL_DXCC` AS SIGNED) > 32767)"
				);

				$res = $this->safe_query($CI, "ALTER TABLE `{$qso_table}` MODIFY COLUMN `COL_DXCC` smallint(6) DEFAULT NULL");
				if ($res['ok']) {
					$actions[] = "Converted {$qso_table}.COL_DXCC to smallint(6)";
					log_message('info', "Schema_optimizer: converted `{$qso_table}`.COL_DXCC to smallint(6).");
				} else {
					$msg = "Failed to convert `{$qso_table}`.COL_DXCC: " . $res['message'];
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

	/**
	 * Fallback for wide tables (e.g. TABLE_HRD_CONTACTS_V01) that exceed InnoDB's
	 * 8126-byte static row size limit on MariaDB 10.x / MySQL. Converts unindexed
	 * VARCHAR(>=64) columns to TEXT in a single ALTER TABLE alongside ENGINE=InnoDB.
	 */
	private function convert_wide_table_to_innodb($CI, $tbl, $verbose, array &$actions, array &$errors)
	{
		$indexed = array();
		$idx_q = $CI->db->query("SHOW INDEX FROM `{$tbl}`");
		if ($idx_q !== FALSE) {
			foreach ($idx_q->result() as $row) {
				if (isset($row->Column_name)) {
					$indexed[strtolower((string) $row->Column_name)] = true;
				}
			}
		}

		$col_q = $CI->db->query(
			"SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH
			 FROM information_schema.COLUMNS
			 WHERE TABLE_SCHEMA = DATABASE()
			   AND TABLE_NAME = ?
			   AND DATA_TYPE = 'varchar'
			   AND CHARACTER_MAXIMUM_LENGTH >= 32
			 ORDER BY CHARACTER_MAXIMUM_LENGTH DESC, COLUMN_NAME ASC",
			array($tbl)
		);

		$modifies = array();
		if ($col_q !== FALSE) {
			foreach ($col_q->result() as $row) {
				$col = (string) $row->COLUMN_NAME;
				if (isset($indexed[strtolower($col)])) {
					continue;
				}
				$modifies[] = "MODIFY COLUMN `{$col}` TEXT DEFAULT NULL";
			}
		}

		if (empty($modifies)) {
			$msg = "Failed to convert `{$tbl}` to InnoDB: Row size too large and no unindexed wide VARCHAR columns available to convert to TEXT.";
			$errors[] = $msg;
			log_message('error', 'Schema_optimizer: ' . $msg);
			return false;
		}

		if ($verbose) {
			echo "Retrying `{$tbl}` with " . count($modifies) . " unindexed wide VARCHAR columns converted to TEXT + ENGINE=InnoDB ROW_FORMAT=DYNAMIC...\n";
		}

		$alter_sql = "ALTER TABLE `{$tbl}` " . implode(', ', $modifies) . ", ENGINE=InnoDB ROW_FORMAT=DYNAMIC";
		$res = $this->safe_query($CI, $alter_sql);
		if ($res['ok']) {
			$actions[] = "Converted {$tbl} to InnoDB (with " . count($modifies) . " wide VARCHAR columns as TEXT)";
			log_message('info', "Schema_optimizer: converted `{$tbl}` to InnoDB (with " . count($modifies) . " wide VARCHAR columns as TEXT).");
			return true;
		}

		$msg = "Failed to convert `{$tbl}` to InnoDB after TEXT fallback: " . $res['message'];
		$errors[] = $msg;
		log_message('error', 'Schema_optimizer: ' . $msg);
		return false;
	}

	/**
	 * Run a SQL query catching PHP 8.1+ mysqli_sql_exception cleanly.
	 */
	private function safe_query($CI, $sql, $binds = array())
	{
		try {
			$query = empty($binds) ? $CI->db->query($sql) : $CI->db->query($sql, $binds);
			if ($query === FALSE) {
				$err = $CI->db->error();
				return array(
					'ok' => false,
					'query' => false,
					'code' => isset($err['code']) ? (int) $err['code'] : 0,
					'message' => isset($err['message']) ? (string) $err['message'] : 'unknown error',
				);
			}
			return array(
				'ok' => true,
				'query' => $query,
				'code' => 0,
				'message' => '',
			);
		} catch (\Throwable $e) {
			return array(
				'ok' => false,
				'query' => false,
				'code' => (int) $e->getCode(),
				'message' => $e->getMessage(),
			);
		}
	}

	private function in_cron_cooldown()
	{
		$marker = APPPATH . 'cache/.schema_optimizer_retry_after';
		if (!is_file($marker)) {
			return false;
		}
		return (time() - (int) @filemtime($marker)) < 86400;
	}

	private function mark_cron_cooldown($CI)
	{
		$marker = APPPATH . 'cache/.schema_optimizer_retry_after';
		@touch($marker);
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
