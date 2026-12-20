<?php defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_create_rotator_tables extends CI_Migration {

    public function up()
    {
        if (!$this->db->table_exists('rotators')) {
            $this->dbforge->add_field(array(
                'id' => array(
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => TRUE,
                    'auto_increment' => TRUE
                ),
                'user_id' => array(
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => TRUE,
                    'null' => FALSE,
                ),
                'rotator' => array(
                    'type' => 'VARCHAR',
                    'constraint' => 100,
                    'null' => FALSE,
                ),
                'azimuth' => array(
                    'type' => 'DECIMAL',
                    'constraint' => '6,1',
                    'null' => TRUE,
                ),
                'elevation' => array(
                    'type' => 'DECIMAL',
                    'constraint' => '5,1',
                    'null' => TRUE,
                ),
                'timestamp' => array(
                    'type' => 'DATETIME',
                    'null' => FALSE,
                ),
            ));
            $this->dbforge->add_key('id', TRUE);
            $this->dbforge->add_key(array('user_id', 'rotator'));
            $this->dbforge->create_table('rotators');
        }

        if (!$this->db->table_exists('rotator_commands')) {
            $this->dbforge->add_field(array(
                'id' => array(
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => TRUE,
                    'auto_increment' => TRUE
                ),
                'rotator_id' => array(
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => TRUE,
                    'null' => FALSE,
                ),
                'rotator_name' => array(
                    'type' => 'VARCHAR',
                    'constraint' => 100,
                    'null' => TRUE,
                ),
                'user_id' => array(
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => TRUE,
                    'null' => FALSE,
                ),
                'station_id' => array(
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => TRUE,
                    'null' => TRUE,
                ),
                'command_type' => array(
                    'type' => 'VARCHAR',
                    'constraint' => 20,
                    'null' => FALSE,
                ),
                'azimuth' => array(
                    'type' => 'DECIMAL',
                    'constraint' => '6,1',
                    'null' => TRUE,
                ),
                'elevation' => array(
                    'type' => 'DECIMAL',
                    'constraint' => '5,1',
                    'null' => TRUE,
                ),
                'status' => array(
                    'type' => 'ENUM',
                    'constraint' => array('PENDING', 'PROCESSING', 'COMPLETED', 'FAILED'),
                    'default' => 'PENDING',
                    'null' => FALSE,
                ),
                'error_message' => array(
                    'type' => 'TEXT',
                    'null' => TRUE,
                ),
                'created_at' => array(
                    'type' => 'TIMESTAMP',
                    'null' => FALSE,
                ),
                'processed_at' => array(
                    'type' => 'TIMESTAMP',
                    'null' => TRUE,
                ),
                'expires_at' => array(
                    'type' => 'TIMESTAMP',
                    'null' => FALSE,
                ),
            ));
            $this->dbforge->add_key('id', TRUE);
            $this->dbforge->add_key(array('rotator_id', 'status'));
            $this->dbforge->add_key('user_id');
            $this->dbforge->add_key('expires_at');
            $this->dbforge->create_table('rotator_commands');

            if ($this->db->dbdriver == 'mysql' || $this->db->dbdriver == 'mysqli') {
                $this->db->query('ALTER TABLE `' . $this->db->dbprefix . 'rotator_commands`
                    MODIFY `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
            }
        }
    }

    public function down()
    {
        $this->dbforge->drop_table('rotator_commands');
        $this->dbforge->drop_table('rotators');
    }
}
