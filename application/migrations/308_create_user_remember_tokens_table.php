<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_create_user_remember_tokens_table extends CI_Migration {

	public function up()
	{
		if (!$this->db->table_exists('user_remember_tokens')) {
			$this->dbforge->add_field(array(
				'id' => array(
					'type' => 'INT',
					'constraint' => 11,
					'unsigned' => TRUE,
					'auto_increment' => TRUE,
				),
				'user_id' => array(
					'type' => 'INT',
					'constraint' => 11,
					'null' => FALSE,
				),
				'selector' => array(
					'type' => 'CHAR',
					'constraint' => 32,
					'null' => FALSE,
				),
				'validator_hash' => array(
					'type' => 'CHAR',
					'constraint' => 64,
					'null' => FALSE,
				),
				'expires_at' => array(
					'type' => 'DATETIME',
					'null' => FALSE,
				),
				'last_used_at' => array(
					'type' => 'DATETIME',
					'null' => TRUE,
				),
				'created_at' => array(
					'type' => 'DATETIME',
					'null' => FALSE,
				),
			));

			$this->dbforge->add_key('id', TRUE);
			$this->dbforge->add_key('user_id');
			$this->dbforge->add_key('expires_at');
			$this->dbforge->create_table('user_remember_tokens');

			$table = $this->db->dbprefix('user_remember_tokens');
			$this->db->query("ALTER TABLE `{$table}` ADD UNIQUE KEY selector (`selector`)");
		}
	}

	public function down()
	{
		if ($this->db->table_exists('user_remember_tokens')) {
			$this->dbforge->drop_table('user_remember_tokens');
		}
	}
}