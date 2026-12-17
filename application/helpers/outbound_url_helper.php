<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Host allowlist for admin-configured DXpedition JSON feeds.
 *
 * @return string[]
 */
function dxped_url_allowed_hosts()
{
	$hosts = array(
		'cdn.cloudlog.org',
		'cloudlog.org',
		'www.cloudlog.org',
	);

	$CI =& get_instance();
	if ($CI && isset($CI->config)) {
		$extra = $CI->config->item('dxped_url_host_allowlist');
		if (is_array($extra)) {
			foreach ($extra as $host) {
				$host = strtolower(trim((string) $host));
				if ($host !== '') {
					$hosts[] = $host;
				}
			}
		}
	}

	return array_values(array_unique($hosts));
}

/**
 * Validate an admin-configured dxped_url before server-side fetch.
 */
function is_allowed_dxped_fetch_url($url)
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
	if (!in_array($host, dxped_url_allowed_hosts(), true)) {
		return false;
	}

	$path = isset($parts['path']) ? (string) $parts['path'] : '';
	if (strpos($path, '..') !== false) {
		return false;
	}

	return true;
}

/**
 * Fetch DXpedition JSON from an allowlisted HTTPS URL. No redirects.
 *
 * @return string|false
 */
function fetch_dxped_feed($url)
{
	if (!is_allowed_dxped_fetch_url($url)) {
		log_message('error', 'DXped feed blocked non-allowlisted URL');
		return false;
	}

	if (!function_exists('curl_init')) {
		$context = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'timeout' => 10,
				'follow_location' => 0,
				'user_agent' => 'Cloudlog-DXped',
			),
			'ssl' => array(
				'verify_peer' => true,
				'verify_peer_name' => true,
			),
		));
		return @file_get_contents($url, false, $context);
	}

	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
	curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
	curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
	curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, 0);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
	curl_setopt($ch, CURLOPT_TIMEOUT, 10);
	curl_setopt($ch, CURLOPT_USERAGENT, 'Cloudlog-DXped');
	$body = curl_exec($ch);
	$errno = curl_errno($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);

	if ($errno !== 0 || $body === false || $code < 200 || $code >= 300) {
		return false;
	}

	return $body;
}
