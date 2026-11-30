<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
*   Tag Cloudlog as 3.0.0 Migration
*/

class Migration_tag_3_0_0 extends CI_Migration {

    public function up()
    {

        // Tag Cloudlog 3.0.0
        $this->db->where('option_name', 'version');
        $this->db->update('options', array('option_value' => '3.0.0'));

        // Trigger Version Info Dialog
        $this->db->where('option_type', 'version_dialog');
        $this->db->where('option_name', 'confirmed');
        $this->db->update('user_options', array('option_value' => 'false'));

    }

    public function down()
    {
        $this->db->where('option_name', 'version');
        $this->db->update('options', array('option_value' => '2.9.0'));
    }
}
