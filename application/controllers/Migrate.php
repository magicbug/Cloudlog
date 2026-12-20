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
		require_cron_or_operator($this, 99);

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
}
