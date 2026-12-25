<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Debug extends CI_Controller {
    function __construct()
    {
        parent::__construct();

        $this->load->model('user_model');
        if(!$this->user_model->authorize(2)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }
    }

    /* User Facing Links to Backup URLs */
    public function index()
    {
        $this->load->helper('file');

        $this->load->model('MigrationVersion');

        $data['migration_version'] = $this->MigrationVersion->getMigrationVersion();

        $this->load->library('schema_optimizer');
        $data['schema_status'] = $this->schema_optimizer->get_status();

        // Test writing to backup folder
        $backup_folder = $this->is_really_writable('backup');
        $data['backup_folder'] = $backup_folder;

        // Test writing to updates folder
        $updates_folder = $this->is_really_writable('updates');
        $data['updates_folder'] = $updates_folder;

        // Test writing to uploads folder
        $uploads_folder = $this->is_really_writable('uploads');
        $data['uploads_folder'] = $uploads_folder;

        // Detect if running inside Docker
        $is_docker = false;
        if (file_exists('/.dockerenv')) {
            $is_docker = true;
        } else if (is_readable('/proc/self/cgroup')) {
            $cgroup = file_get_contents('/proc/self/cgroup');
            $is_docker = (strpos($cgroup, 'docker') !== false || strpos($cgroup, 'kubepods') !== false || strpos($cgroup, 'containerd') !== false);
        }
        $data['is_docker'] = $is_docker;

        $data['page_title'] = "Debug";

        $this->load->view('interface_assets/header', $data);
        $this->load->view('debug/main');
        $this->load->view('interface_assets/footer');
    }

    private function is_really_writable($folder)
    {
        // Get the absolute path to the folder
        $path = FCPATH . $folder;

        // Check if the folder exists
        if (!file_exists($path)) {
            return false;
        }

        // Check if the folder is writable
        if (is_writable($path)) {
            // Check if the subdirectories are writable (recursive check)
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
            foreach ($iterator as $item) {
               if ($item->isDir() && basename($item->getPathName()) != '..') {
                  if (!is_writable($item->getRealPath())) {
                     return false;
                  }
               }
            }

            return true;
        }

        return false;
    }
  
    public function flags() {

        // load library called DxccFlag
        $this->load->library('DxccFlag');

        // Call getISO function from DxccFlag library
        $data['flags'] = $this->dxccflag->getISO('33');

        print_r($data['flags']);
    }	
}
