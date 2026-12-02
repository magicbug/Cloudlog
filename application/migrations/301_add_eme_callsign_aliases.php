<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_add_eme_callsign_aliases extends CI_Migration {

    public function up()
    {
        if (!$this->db->table_exists('eme_callsign_aliases')) {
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
                    'unsigned' => TRUE,
                    'null' => FALSE,
                ),
                'alias_callsign' => array(
                    'type' => 'VARCHAR',
                    'constraint' => 32,
                    'null' => FALSE,
                ),
                'canonical_callsign' => array(
                    'type' => 'VARCHAR',
                    'constraint' => 32,
                    'null' => FALSE,
                ),
                'note' => array(
                    'type' => 'VARCHAR',
                    'constraint' => 255,
                    'null' => TRUE,
                ),
                'created_at' => array(
                    'type' => 'DATETIME',
                    'null' => FALSE,
                ),
            ));

            $this->dbforge->add_key('id', TRUE);
            $this->dbforge->create_table('eme_callsign_aliases');

            $this->db->query('ALTER TABLE eme_callsign_aliases ADD UNIQUE KEY idx_eme_alias_user_call (user_id, alias_callsign)');
            $this->db->query('ALTER TABLE eme_callsign_aliases ADD KEY idx_eme_alias_user_canonical (user_id, canonical_callsign)');
        }
    }

    public function down()
    {
        if ($this->db->table_exists('eme_callsign_aliases')) {
            $this->dbforge->drop_table('eme_callsign_aliases');
        }
    }
}
