<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Remember_me_model extends CI_Model {

	const COOKIE_NAME = 'remember_me';
	const TTL_SECONDS = 1209600;
	const SELECTOR_HEX_LENGTH = 32;
	const VALIDATOR_HEX_LENGTH = 64;

	/** @var bool|null */
	private $remember_tokens_table_exists;

	public function issue_for_user($user_id)
	{
		if (!$this->remember_tokens_table_ready()) {
			return false;
		}

		$user_id = (int) $user_id;
		if ($user_id < 1) {
			return false;
		}

		$this->prune_expired();

		$selector = bin2hex(random_bytes(16));
		$validator = bin2hex(random_bytes(32));
		$now = date('Y-m-d H:i:s');
		$expires_at = date('Y-m-d H:i:s', time() + self::TTL_SECONDS);

		$this->db->insert('user_remember_tokens', array(
			'user_id' => $user_id,
			'selector' => $selector,
			'validator_hash' => hash('sha256', $validator),
			'expires_at' => $expires_at,
			'created_at' => $now,
		));

		if ($this->db->affected_rows() < 1) {
			return false;
		}

		$this->set_cookie($selector . ':' . $validator);
		return true;
	}

	/**
	 * Validate the remember-me cookie, optionally rotate the token, and return user_id or false.
	 */
	public function login_from_cookie($cookie_value)
	{
		if (!$this->remember_tokens_table_ready()) {
			return false;
		}

		$parsed = $this->parse_cookie_value($cookie_value);
		if ($parsed === false) {
			return false;
		}

		$this->prune_expired();

		$this->db->where('selector', $parsed['selector']);
		$query = $this->db->get('user_remember_tokens');
		if ($query->num_rows() !== 1) {
			return false;
		}

		$row = $query->row();
		if ($this->token_is_expired($row->expires_at)) {
			$this->delete_token_by_id((int) $row->id);
			return false;
		}

		$expected = (string) $row->validator_hash;
		$actual = hash('sha256', $parsed['validator']);
		if (strlen($expected) !== 64 || !hash_equals($expected, $actual)) {
			return false;
		}

		$user_id = (int) $row->user_id;
		if ($user_id < 1) {
			return false;
		}

		$this->load->model('user_model');
		if (!$this->user_model->exists_by_id($user_id)) {
			$this->delete_token_by_id((int) $row->id);
			return false;
		}

		$old_token_id = (int) $row->id;
		if (!$this->issue_for_user($user_id)) {
			return false;
		}

		$this->delete_token_by_id($old_token_id);
		return $user_id;
	}

	public function revoke_from_cookie($cookie_value)
	{
		if (!$this->remember_tokens_table_ready()) {
			return;
		}

		$parsed = $this->parse_cookie_value($cookie_value);
		if ($parsed === false) {
			return;
		}

		$this->db->where('selector', $parsed['selector']);
		$this->db->delete('user_remember_tokens');
	}

	public function revoke_all_for_user($user_id)
	{
		if (!$this->remember_tokens_table_ready()) {
			return;
		}

		$this->db->where('user_id', (int) $user_id);
		$this->db->delete('user_remember_tokens');
	}

	public function prune_expired()
	{
		if (!$this->remember_tokens_table_ready()) {
			return;
		}

		$this->db->where('expires_at <', date('Y-m-d H:i:s'));
		$this->db->delete('user_remember_tokens');
	}

	public function set_cookie($value)
	{
		$name = $this->cookie_name();
		$path = config_item('cookie_path') ?: '/';
		$domain = config_item('cookie_domain') ?: '';
		$secure = $this->connection_is_secure();
		$expire = time() + self::TTL_SECONDS;

		if (is_php('7.3')) {
			setcookie($name, $value, array(
				'expires' => $expire,
				'path' => $path,
				'domain' => $domain,
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			));
			return;
		}

		$header = 'Set-Cookie: ' . $name . '=' . $value;
		$header .= '; Expires=' . gmdate('D, d-M-Y H:i:s T', $expire);
		$header .= '; Max-Age=' . self::TTL_SECONDS;
		$header .= '; Path=' . $path;
		if ($domain !== '') {
			$header .= '; Domain=' . $domain;
		}
		if ($secure) {
			$header .= '; Secure';
		}
		$header .= '; HttpOnly; SameSite=Lax';
		header($header, false);
	}

	public function clear_cookie()
	{
		$name = $this->cookie_name();
		$path = config_item('cookie_path') ?: '/';
		$domain = config_item('cookie_domain') ?: '';
		$secure = $this->connection_is_secure();

		if (is_php('7.3')) {
			setcookie($name, '', array(
				'expires' => 1,
				'path' => $path,
				'domain' => $domain,
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			));
			return;
		}

		$header = 'Set-Cookie: ' . $name . '=';
		$header .= '; Expires=' . gmdate('D, d-M-Y H:i:s T', 1);
		$header .= '; Max-Age=0';
		$header .= '; Path=' . $path;
		if ($domain !== '') {
			$header .= '; Domain=' . $domain;
		}
		if ($secure) {
			$header .= '; Secure';
		}
		$header .= '; HttpOnly; SameSite=Lax';
		header($header, false);
	}

	private function remember_tokens_table_ready()
	{
		if ($this->remember_tokens_table_exists === null) {
			$this->remember_tokens_table_exists = $this->db->table_exists('user_remember_tokens');
		}

		return $this->remember_tokens_table_exists;
	}

	private function parse_cookie_value($cookie_value)
	{
		$cookie_value = trim((string) $cookie_value);
		if ($cookie_value === '') {
			return false;
		}

		$parts = explode(':', $cookie_value, 2);
		if (count($parts) !== 2) {
			return false;
		}

		$selector = $parts[0];
		$validator = $parts[1];
		if (strlen($selector) !== self::SELECTOR_HEX_LENGTH || strlen($validator) !== self::VALIDATOR_HEX_LENGTH) {
			return false;
		}
		if (!ctype_xdigit($selector) || !ctype_xdigit($validator)) {
			return false;
		}

		return array(
			'selector' => strtolower($selector),
			'validator' => strtolower($validator),
		);
	}

	private function token_is_expired($expires_at)
	{
		$expires = strtotime((string) $expires_at);
		if ($expires === false) {
			return true;
		}

		return $expires < time();
	}

	private function delete_token_by_id($token_id)
	{
		$this->db->where('id', (int) $token_id);
		$this->db->delete('user_remember_tokens');
	}

	private function cookie_name()
	{
		$prefix = config_item('cookie_prefix');
		if ($prefix === null) {
			$prefix = '';
		}

		return $prefix . self::COOKIE_NAME;
	}

	private function connection_is_secure()
	{
		if (config_item('cookie_secure')) {
			return true;
		}

		return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
			|| (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
			|| (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
	}
}