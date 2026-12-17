<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Reject non-POST requests for state-changing controller actions.
 * Call at the start of mutators that must not be reachable via GET.
 */
if (!function_exists('require_post')) {
	function require_post()
	{
		$CI =& get_instance();
		if (strtoupper((string) $CI->input->method(TRUE)) !== 'POST') {
			show_error('Method Not Allowed', 405);
		}
	}
}
