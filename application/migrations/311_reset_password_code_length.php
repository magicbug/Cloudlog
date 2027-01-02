<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Widen users.reset_password_code for SHA-256 hashes (64 hex characters).
 */
class Migration_reset_password_code_length extends CI_Migration {

	public function up()
	{
		if ($this->db->field_exists('reset_password_code', 'users')) {
			$this->db->query('ALTER TABLE `users` MODIFY `reset_password_code` VARCHAR(64) DEFAULT NULL');
		}
	}

	public function down()
	{
		if ($this->db->field_exists('reset_password_code', 'users')) {
			$this->db->query('ALTER TABLE `users` MODIFY `reset_password_code` VARCHAR(50) DEFAULT NULL');
		}
	}
}