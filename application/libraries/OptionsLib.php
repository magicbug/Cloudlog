<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed'); 

/*
	Controls the interaction with the QRZ.com Subscription based XML API.
*/


class OptionsLib {

    function __construct()
	{
        // Make Codeigniter functions available to library
        $CI =& get_instance();

        // Load optional managed config if present (fail gracefully when missing)
        $CI->load->config('managed', FALSE, TRUE);

        // Only load CI_Migration when the database schema version differs from
        // the configured target version. Loading CI_Migration unconditionally on
        // every request triggers SHOW TABLES, dbforge loading, and globbing
        // every file in application/migrations/ even when already up to date.
        if ($this->needs_migration($CI)) {
            $CI->load->library('Migration');
            $CI->migration->current();
        }

        //Load the options model
        $CI->load->model('options_model');

        // Store returned array of autoload options
        $options_result = $CI->options_model->get_autoloads();

        // If results are greater than one
        if($options_result->num_rows() > 0) {
            // Loop through the array
            foreach ($options_result->result() as $item)
            {
                /*
                * Add option to the config system dynamicly option_name is prefixed by option_
                * you can then call $this->config->item('option_<option_name>') to get the item.
                */
                if($item->option_name == "language") {
                    // language is a global internal config item there for we dont want to prefix it as an option
                    //$CI->config->set_item($item->option_name, $item->option_value);
                } else {
                    $CI->config->set_item('option_'.$item->option_name, $item->option_value);
                }
            }
        }
    }

    /**
     * Check whether the database schema version differs from the configured
     * migration_version without loading CI_Migration.
     *
     * Returns true whenever a migration is required or state cannot be
     * confirmed, safely falling back to CI_Migration::current().
     */
    private function needs_migration($CI)
    {
        $CI->config->load('migration', TRUE, TRUE);
        $migration_config = $CI->config->item('migration');

        if (!is_array($migration_config)) {
            return true;
        }

        if (empty($migration_config['migration_enabled'])) {
            return false;
        }

        if (!empty($migration_config['migration_auto_latest']) || !isset($migration_config['migration_version'])) {
            return true;
        }

        if (empty($CI->db)) {
            return true;
        }

        $target_version = (string) $migration_config['migration_version'];
        $migration_table = !empty($migration_config['migration_table'])
            ? $migration_config['migration_table']
            : 'migrations';
        $migration_type = !empty($migration_config['migration_type'])
            ? $migration_config['migration_type']
            : 'sequential';

        $saved_db_debug = $CI->db->db_debug;
        $CI->db->db_debug = FALSE;
        $query = FALSE;

        try {
            $query = $CI->db->select('version')->limit(1)->get($migration_table);
        } catch (\Throwable $e) {
            $CI->db->reset_query();
            return true;
        } finally {
            $CI->db->db_debug = $saved_db_debug;
        }

        if ($query === FALSE || $query->num_rows() === 0) {
            $CI->db->reset_query();
            return true;
        }

        $row = $query->row();
        if (!isset($row->version)) {
            return true;
        }

        $current_version = (string) $row->version;

        if ($migration_type === 'sequential') {
            return (int) $current_version !== (int) $target_version;
        }

        return $current_version !== $target_version;
    }

    // This returns a options value based on its name
    function get_option($option_name) {
        // Make Codeigniter functions available to library
        $CI =& get_instance();
        
        // Keys set in application/config/managed.php replace the Email page.
        // See application/config/managed.example.php.
        $email_settings_map = array(
            'emailProtocol' => 'managed_email_protocol',
            'smtpEncryption' => 'managed_email_smtp_encryption',
            'emailAddress' => 'managed_email_address',
            'emailSenderName' => 'managed_email_sender_name',
            'smtpHost' => 'managed_email_smtp_host',
            'smtpPort' => 'managed_email_smtp_port',
            'smtpUsername' => 'managed_email_smtp_username',
            'smtpPassword' => 'managed_email_smtp_password',
            'sesRegion' => 'managed_email_ses_region',
            'sesAccessKey' => 'managed_email_ses_access_key',
            'sesSecretKey' => 'managed_email_ses_secret_key'
        );
        
        // If this is an email setting and managed email is configured, return managed value
        if (array_key_exists($option_name, $email_settings_map)) {
            $managed_key = $email_settings_map[$option_name];
            $managed_value = $CI->config->item($managed_key);
            if ($managed_value !== NULL && $managed_value !== FALSE) {
                return $managed_value;
            }
        }

        $bare_name = (strpos($option_name, 'option_') === 0) ? substr($option_name, 7) : $option_name;
        $prefixed_name = 'option_' . $bare_name;

        foreach (array($option_name, $prefixed_name, $bare_name) as $key) {
            if (array_key_exists($key, $CI->config->config)) {
                return $CI->config->item($key);
            }
        }

        $CI->load->model('options_model');
        $options_result = $CI->options_model->item($bare_name);
        $CI->config->set_item($prefixed_name, $options_result);
        if ($bare_name !== 'language' && !array_key_exists($bare_name, $CI->config->config)) {
            $CI->config->set_item($bare_name, $options_result);
        }

        return $options_result;
    }

    // Function to save new option to options table
    function save($option_name, $option_value, $autoload) {
        // Make Codeigniter functions available to library
        $CI =& get_instance();

        //Load the options model
        $CI->load->model('options_model');
        
        // call library function to save update
        $result = $CI->options_model->save($option_name, $option_value, $autoload);

        // return True or False on whether its completed.
        return $result;
    }

    // Function to update options within the options table
    function update($option_name, $option_value, $auto_load = NULL) {
        // Make Codeigniter functions available to library
        $CI =& get_instance();

        //Load the options model
        $CI->load->model('options_model');
        
        // call library function to save update
        $result = $CI->options_model->update($option_name, $option_value, $auto_load);

        // return True or False on whether its completed.
        return $result;
    }


    // Normalize any legacy theme name to either Light ('default') or Dark ('darkly').
    function normalize_theme($theme) {
        $t = strtolower(trim((string) $theme));
        $dark_themes = array('dark', 'darkly', 'darkly_wide', 'cyborg', 'cyborg_wide', 'superhero', 'superhero_wide');
        return in_array($t, $dark_themes, true) ? 'darkly' : 'default';
    }

    // This returns the global theme or the theme stored in the logged in users session data.
    function get_theme() {
        // Make Codeigniter functions available to library
        $CI =& get_instance();

        // If session data for stylesheet is set return choice
        if($CI->session->userdata('user_stylesheet')) {
            return $this->normalize_theme($CI->session->userdata('user_stylesheet'));
        } else {
            // Return the global choice.
            return $this->normalize_theme($CI->config->item('option_theme'));
        }

    }
}
