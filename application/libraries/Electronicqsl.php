<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Electronicqsl {

	const EQSL_HOST = 'www.eqsl.cc';
	const EQSL_BASE = 'https://www.eqsl.cc';

	/**
	 * Build the GeteQSL.cfm URL with encoded query parameters.
	 * eQSL's card API is query-string based; credentials are not logged here.
	 */
	public function card_image($username, $password, $callsign, $band, $mode, $year, $month, $day, $hour, $minute)
	{
		$query = http_build_query(array(
			'Username' => (string) $username,
			'Password' => (string) $password,
			'CallsignFrom' => (string) $callsign,
			'QSOBand' => (string) $band,
			'QSOMode' => (string) $mode,
			'QSOYear' => (string) $year,
			'QSOMonth' => (string) $month,
			'QSODay' => (string) $day,
			'QSOHour' => (string) $hour,
			'QSOMinute' => (string) $minute,
		), '', '&', PHP_QUERY_RFC3986);

		return self::EQSL_BASE . '/qslcard/GeteQSL.cfm?' . $query;
	}

	/**
	 * Only https://www.eqsl.cc (and eqsl.cc) URLs may be fetched.
	 */
	public function is_allowed_eqsl_url($url)
	{
		$url = trim((string) $url);
		if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
			return false;
		}

		$parts = parse_url($url);
		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
			return false;
		}

		if (isset($parts['user']) || isset($parts['pass'])) {
			return false;
		}

		if (strtolower((string) $parts['scheme']) !== 'https') {
			return false;
		}

		$host = strtolower((string) $parts['host']);
		if ($host !== 'www.eqsl.cc' && $host !== 'eqsl.cc') {
			return false;
		}

		$path = isset($parts['path']) ? (string) $parts['path'] : '';
		if (strpos($path, '..') !== false) {
			return false;
		}

		return true;
	}

	/**
	 * Resolve an img src from eQSL HTML to a full allowlisted URL, or false.
	 */
	public function resolve_eqsl_resource_url($src)
	{
		$src = trim((string) $src);
		if ($src === '') {
			return false;
		}

		if (preg_match('#^https?://#i', $src)) {
			return $this->is_allowed_eqsl_url($src) ? $src : false;
		}

		if (strpos($src, '//') === 0) {
			$url = 'https:' . $src;
			return $this->is_allowed_eqsl_url($url) ? $url : false;
		}

		if ($src[0] !== '/') {
			$src = '/' . $src;
		}

		if (strpos($src, '..') !== false) {
			return false;
		}

		$url = self::EQSL_BASE . $src;
		return $this->is_allowed_eqsl_url($url) ? $url : false;
	}

	/**
	 * Fetch an allowlisted eQSL URL. No redirects.
	 *
	 * @return string|false
	 */
	public function fetch_eqsl_url($url)
	{
		if (!$this->is_allowed_eqsl_url($url)) {
			log_message('error', 'eQSL fetch blocked non-allowlisted URL');
			return false;
		}

		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
			curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
			curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
			curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, 0);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
			curl_setopt($ch, CURLOPT_TIMEOUT, 20);
			curl_setopt($ch, CURLOPT_USERAGENT, 'Cloudlog-eQSL');
			$body = curl_exec($ch);
			$errno = curl_errno($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);

			if ($errno !== 0 || $body === false || $code < 200 || $code >= 300) {
				return false;
			}

			return $body;
		}

		$context = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'timeout' => 20,
				'follow_location' => 0,
				'user_agent' => 'Cloudlog-eQSL',
			),
			'ssl' => array(
				'verify_peer' => true,
				'verify_peer_name' => true,
			),
		));

		return @file_get_contents($url, false, $context);
	}
}
