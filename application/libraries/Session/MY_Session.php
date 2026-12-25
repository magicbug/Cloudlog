<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * MY_Session
 *
 * Avoids starting file-backed PHP sessions (and creating thousands of empty
 * session files) for stateless API-key requests under the Api controller when
 * no session cookie is present. Browser UI methods on Api (help, edit,
 * generate, delete) and any request carrying a session cookie behave normally.
 */
class MY_Session extends CI_Session {

	private static $stateless_excluded_methods = array(
		'help',
		'edit',
		'generate',
		'delete',
	);

	public function __construct(array $params = array())
	{
		if ($this->should_skip_session($params)) {
			$this->userdata = array();
			if (!isset($_SESSION) || !is_array($_SESSION)) {
				$_SESSION = array();
			}
			return;
		}

		parent::__construct($params);
	}

	private function should_skip_session(array $params)
	{
		if (is_cli()) {
			return false;
		}

		$RTR =& load_class('Router', 'core');
		$class = isset($RTR->class) ? strtolower((string) $RTR->class) : '';
		if ($class !== 'api') {
			return false;
		}

		$method = isset($RTR->method) ? strtolower((string) $RTR->method) : '';
		if (in_array($method, self::$stateless_excluded_methods, true)) {
			return false;
		}

		$cookie_name = !empty($params['cookie_name'])
			? $params['cookie_name']
			: config_item('sess_cookie_name');
		if (empty($cookie_name)) {
			$cookie_name = ini_get('session.name');
		}

		if (!empty($cookie_name) && !empty($_COOKIE[$cookie_name])) {
			return false;
		}

		return true;
	}
}
