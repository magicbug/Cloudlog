<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Allow CLI, ?key= matching cron_scheduler_key, or a logged-in operator.
 *
 * Used to lock legacy sync/update URLs while keeping the Cron Scheduler
 * (php index.php cron run / cron/run?key=…) and manual UI triggers working.
 *
 * @param object $CI CodeIgniter instance
 * @param int    $min_user_level Minimum user_model::authorize() level (default 2)
 * @return bool
 */
function cron_or_operator_allowed($CI, $min_user_level = 2)
{
	if (function_exists('is_cli') && is_cli()) {
		return true;
	}

	$stored = (string) $CI->optionslib->get_option('cron_scheduler_key');
	$provided = (string) $CI->input->get('key', true);
	if ($stored !== '' && $provided !== '' && hash_equals($stored, $provided)) {
		return true;
	}

	$CI->load->model('user_model');
	if ($CI->user_model->authorize((int) $min_user_level)) {
		return true;
	}

	return false;
}

/**
 * Abort with HTTP 403 unless cron_or_operator_allowed().
 *
 * @param object $CI
 * @param int    $min_user_level
 * @return void
 */
function require_cron_or_operator($CI, $min_user_level = 2)
{
	if (!cron_or_operator_allowed($CI, $min_user_level)) {
		show_error('Forbidden', 403);
	}
}
