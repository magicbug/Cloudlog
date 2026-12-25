<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Unified cron scheduler entry point.
 *
 * CLI:    php index.php cron run
 * Web:    GET /cron/run?key=<cron_scheduler_key>  (key required when not CLI)
 */
class Cron extends CI_Controller {

    public function run()
    {
        // Scheduler entry: CLI or cron key only (not a normal logged-in page).
        if (!is_cli()) {
            $stored = (string) $this->optionslib->get_option('cron_scheduler_key');
            $provided = (string) $this->input->get('key', true);
            if ($stored === '' || $provided === '' || !hash_equals($stored, $provided)) {
                show_error('Forbidden', 403);
                return;
            }
        }

        $enabled = $this->optionslib->get_option('cron_scheduler_enabled');
        if ($enabled !== 'true' && $enabled !== '1') {
            if (!is_cli()) {
                header('Content-Type: text/plain; charset=UTF-8');
            }
            echo "disabled\n";
            return;
        }

        $this->load->library('cron_runner');
        $this->cron_runner->run_due();

        // Incrementally optimize legacy MyISAM/charset/COL_DXCC tables on CLI ticks only
        if (is_cli()) {
            $this->load->library('schema_optimizer');
            $this->schema_optimizer->run_cli_step(false, false);
        }
    }

    /**
     * Manual CLI command to run all pending schema optimizations in one pass:
     *   php index.php cron optimize_schema
     */
    public function optimize_schema()
    {
        if (!is_cli()) {
            show_error('CLI only', 403);
            return;
        }

        $this->load->library('schema_optimizer');
        $result = $this->schema_optimizer->run_cli_step(true, true);
        if (!empty($result['errors'])) {
            foreach ($result['errors'] as $error) {
                echo "ERROR: {$error}\n";
            }
            exit(1);
        }
    }
}
