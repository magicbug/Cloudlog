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
	 * Resolve an href or src from eQSL HTML against a page URL, then allowlist-check.
	 *
	 * @param string $href Relative or absolute reference from eQSL HTML
	 * @param string|null $base_url Page URL (e.g. DownloadInBox.cfm); defaults to EQSL site root
	 * @return string|false
	 */
	public function resolve_eqsl_url($href, $base_url = null)
	{
		$href = trim((string) $href);
		if ($href === '') {
			return false;
		}

		if ($base_url === null) {
			$base_url = self::EQSL_BASE . '/';
		}

		if (preg_match('#^https?://#i', $href)) {
			return $this->is_allowed_eqsl_url($href) ? $href : false;
		}

		if (strpos($href, '//') === 0) {
			$url = 'https:' . $href;
			return $this->is_allowed_eqsl_url($url) ? $url : false;
		}

		$resolved = $this->resolve_relative_eqsl_url($base_url, $href);
		if ($resolved === false) {
			return false;
		}

		return $this->is_allowed_eqsl_url($resolved) ? $resolved : false;
	}

	/**
	 * Resolve an img src from eQSL HTML to a full allowlisted URL, or false.
	 */
	public function resolve_eqsl_resource_url($src)
	{
		return $this->resolve_eqsl_url($src, self::EQSL_BASE . '/');
	}

	/**
	 * Merge a relative reference onto a base URL and normalise the path.
	 *
	 * @return string|false
	 */
	private function resolve_relative_eqsl_url($base_url, $relative_ref)
	{
		$base = parse_url($base_url);
		if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
			return false;
		}

		$ref_path = $relative_ref;
		$query = '';
		$fragment = '';
		$q_pos = strpos($relative_ref, '?');
		$hash_pos = strpos($relative_ref, '#');
		if ($q_pos !== false) {
			$ref_path = substr($relative_ref, 0, $q_pos);
			$query = substr($relative_ref, $q_pos);
			if ($hash_pos !== false && $hash_pos > $q_pos) {
				$query = substr($relative_ref, $q_pos, $hash_pos - $q_pos);
				$fragment = substr($relative_ref, $hash_pos);
			}
		} elseif ($hash_pos !== false) {
			$ref_path = substr($relative_ref, 0, $hash_pos);
			$fragment = substr($relative_ref, $hash_pos);
		}

		if ($ref_path !== '' && $ref_path[0] === '/') {
			$path = $ref_path;
		} else {
			$base_path = isset($base['path']) ? (string) $base['path'] : '/';
			if ($ref_path === '') {
				$path = $base_path;
			} else {
				if (substr($base_path, -1) !== '/') {
					$base_path = preg_replace('#/[^/]*$#', '/', $base_path);
				}
				$path = $base_path . $ref_path;
			}
		}

		$normalized = $this->normalize_eqsl_url_path($path);
		if ($normalized === false) {
			return false;
		}

		$scheme = strtolower((string) $base['scheme']);
		return $scheme . '://' . $base['host'] . $normalized . $query . $fragment;
	}

	/**
	 * Collapse . and .. segments; reject .. that would escape above the URL root.
	 *
	 * @return string|false
	 */
	private function normalize_eqsl_url_path($path)
	{
		$segments = explode('/', (string) $path);
		$result = array();

		foreach ($segments as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}
			if ($segment === '..') {
				if (count($result) === 0) {
					return false;
				}
				array_pop($result);
				continue;
			}
			$result[] = $segment;
		}

		if (count($result) === 0) {
			return '/';
		}

		return '/' . implode('/', $result);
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
