<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Serialize schema migrations across concurrent requests.
 *
 * The first page load after install or upgrade can overlap with another
 * request. Without a lock, both processes apply the same migration and
 * MariaDB/MySQL returns errors such as duplicate columns or tables.
 */
class MY_Migration extends CI_Migration {

	const LOCK_NAME_PREFIX = 'cloudlog_schema_migration_';
	const LOCK_WAIT_SECONDS = 120;

	public function version($target_version)
	{
		$lock_name = self::LOCK_NAME_PREFIX . $this->db->database;
		$lock_row = $this->db->query(
			'SELECT GET_LOCK(?, ?) AS acquired',
			array($lock_name, self::LOCK_WAIT_SECONDS)
		)->row();

		if (!$lock_row || (int) $lock_row->acquired !== 1) {
			$this->_error_string = 'Could not acquire the schema migration lock.';
			return FALSE;
		}

		try {
			return parent::version($target_version);
		} finally {
			$this->db->query('SELECT RELEASE_LOCK(?)', array($lock_name));
		}
	}
}
