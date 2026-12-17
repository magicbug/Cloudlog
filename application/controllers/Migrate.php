<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Intentional schema migration entry point.
 *
 * Normal upgrades do NOT need this controller: OptionsLib and User::login()
 * already call $this->migration->current() when migration_version is bumped.
 *
 * CLI:  php index.php migrate
 * Web:  admin session (user_type 99), or GET /migrate?key=<cron_scheduler_key>
 */
class Migrate extends CI_Controller {

	public function index()
	{
		if (!$this->may_run_migrations()) {
			show_error('Forbidden', 403);
			return;
		}

		$this->load->library('Migration');

		if (!$this->migration->latest()) {
			show_error($this->migration->error_string());
			return;
		}

		if (is_cli()) {
			echo "Migrations complete\n";
		} else {
			echo 'Migrations complete';
		}
	}

	/**
	 * Allow CLI, logged-in admins, or the cron scheduler web key.
	 */
	private function may_run_migrations()
	{
		if (is_cli()) {
			return true;
		}

		$this->load->model('user_model');
		if ($this->user_model->authorize(99)) {
			return true;
		}

		$stored = (string) $this->optionslib->get_option('cron_scheduler_key');
		$provided = (string) $this->input->get('key', true);

		if ($stored !== '' && $provided !== '' && hash_equals($stored, $provided)) {
			return true;
		}

		return false;
	}
}
