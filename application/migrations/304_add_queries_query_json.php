<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Store advanced-search filter JSON alongside compiled SQL so runs can
 * rebuild via the query builder instead of re-executing raw SQL.
 */
class Migration_add_queries_query_json extends CI_Migration {

	public function up()
	{
		if (!$this->db->table_exists('queries')) {
			return;
		}

		if (!$this->db->field_exists('query_json', 'queries')) {
			$this->dbforge->add_column('queries', array(
				'query_json' => array(
					'type' => 'TEXT',
					'null' => TRUE,
				),
			));
		}
	}

	public function down()
	{
		if ($this->db->table_exists('queries') && $this->db->field_exists('query_json', 'queries')) {
			$this->dbforge->drop_column('queries', 'query_json');
		}
	}
}
