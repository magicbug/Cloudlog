<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Encrypt existing LoTW and Club Log passwords at rest (enc:…), matching eQSL.
 */
class Migration_encrypt_lotw_clublog_passwords extends CI_Migration
{
	public function up()
	{
		$this->load->library('encryption');
		$this->db->db_debug = false;

		// Encrypted values are larger than legacy varchar lengths.
		$this->db->query('ALTER TABLE users MODIFY COLUMN user_lotw_password TEXT DEFAULT NULL');
		$this->db->query('ALTER TABLE users MODIFY COLUMN user_clublog_password TEXT DEFAULT NULL');

		$this->encrypt_column('user_lotw_password');
		$this->encrypt_column('user_clublog_password');

		$this->db->db_debug = true;
	}

	private function encrypt_column($column)
	{
		$query = $this->db->query(
			'SELECT user_id, ' . $column . ' AS stored_password FROM users WHERE COALESCE(' . $column . ', "") <> ""'
		);

		foreach ($query->result() as $row) {
			$stored = (string) $row->stored_password;
			if (strpos($stored, 'enc:') === 0) {
				continue;
			}

			$encrypted = $this->encryption->encrypt($stored);
			if ($encrypted === false || $encrypted === null) {
				continue;
			}

			$this->db->where('user_id', (int) $row->user_id);
			$this->db->update('users', array($column => 'enc:' . $encrypted));
		}
	}

	public function down()
	{
		$this->db->db_debug = false;

		// Keep TEXT sizes on rollback to avoid truncation.
		// Values remain encrypted and decrypt helpers still accept enc:… rows.

		$this->db->db_debug = true;
	}
}
