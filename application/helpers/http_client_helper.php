<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Bounded outbound HTTP defaults for cron jobs and logbook sync uploads.
 * PHP CLI cron runs with max_execution_time = 0; always set explicit timeouts.
 */

/** @var int Connect phase timeout (seconds). */
const CLOUDLOG_HTTP_CONNECT_TIMEOUT = 10;

/** @var int Total transfer timeout for typical per-QSO / API calls. */
const CLOUDLOG_HTTP_TIMEOUT = 90;

/** @var int Total transfer timeout for bulk reference downloads. */
const CLOUDLOG_HTTP_TIMEOUT_BULK = 300;

/** @var int Consecutive transport failures before aborting a per-QSO upload loop. */
const CLOUDLOG_HTTP_TRANSPORT_ABORT_THRESHOLD = 3;

/**
 * Apply connect and total timeouts on a cURL handle (overwrites any previous values).
 *
 * @param resource|\CurlHandle $ch
 */
function cloudlog_http_apply_curl_timeouts($ch, $connect_timeout = null, $total_timeout = null)
{
	if ($connect_timeout === null) {
		$connect_timeout = CLOUDLOG_HTTP_CONNECT_TIMEOUT;
	}
	if ($total_timeout === null) {
		$total_timeout = CLOUDLOG_HTTP_TIMEOUT;
	}

	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, (int) $connect_timeout);
	curl_setopt($ch, CURLOPT_TIMEOUT, (int) $total_timeout);
}

/**
 * True when cURL failed due to connectivity / timeout rather than an HTTP-level response.
 */
function cloudlog_http_curl_errno_is_transport_failure($errno)
{
	$errno = (int) $errno;
	if ($errno === 0) {
		return false;
	}

	// CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEDOUT,
	// CURLE_GOT_NOTHING, CURLE_SEND_ERROR, CURLE_RECV_ERROR
	$transport_errnos = array(6, 7, 28, 52, 55, 56);

	return in_array($errno, $transport_errnos, true);
}

/**
 * Stream context for remote file_get_contents() with a bounded timeout.
 */
function cloudlog_http_remote_stream_context($timeout = null, $user_agent = 'Cloudlog')
{
	if ($timeout === null) {
		$timeout = CLOUDLOG_HTTP_TIMEOUT;
	}

	return stream_context_create(array(
		'http' => array(
			'timeout' => (int) $timeout,
			'follow_location' => 0,
			'user_agent' => (string) $user_agent,
		),
		'ssl' => array(
			'verify_peer' => true,
			'verify_peer_name' => true,
		),
	));
}

/**
 * Fetch a remote URL via cURL (preferred) or file_get_contents with timeout.
 *
 * Options: connect_timeout, timeout, user_agent, encoding (default ''), follow_location (default true).
 *
 * @return string|false Response body on HTTP 2xx, false on failure.
 */
function cloudlog_http_fetch_url($url, $options = array())
{
	$user_agent = isset($options['user_agent']) ? (string) $options['user_agent'] : 'Cloudlog';
	$connect_timeout = isset($options['connect_timeout']) ? (int) $options['connect_timeout'] : CLOUDLOG_HTTP_CONNECT_TIMEOUT;
	$timeout = isset($options['timeout']) ? (int) $options['timeout'] : CLOUDLOG_HTTP_TIMEOUT;
	$encoding = array_key_exists('encoding', $options) ? $options['encoding'] : '';
	$follow = !array_key_exists('follow_location', $options) || $options['follow_location'];

	if (!function_exists('curl_init')) {
		return @file_get_contents($url, false, cloudlog_http_remote_stream_context($timeout, $user_agent));
	}

	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);
	curl_setopt($ch, CURLOPT_ENCODING, $encoding);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $follow ? 1 : 0);
	if (!$follow) {
		curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
	}
	cloudlog_http_apply_curl_timeouts($ch, $connect_timeout, $timeout);

	$body = curl_exec($ch);
	$errno = curl_errno($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);

	if ($errno !== 0 || $body === false || $code < 200 || $code >= 300) {
		return false;
	}

	return $body;
}

/**
 * True when a response body is a raw gzip file (RFC 1952), not HTTP Content-Encoding alone.
 */
function cloudlog_http_payload_is_gzip($body)
{
	if (!is_string($body) || strlen($body) < 2) {
		return false;
	}

	return $body[0] === "\x1f" && $body[1] === "\x8b";
}

/**
 * If the body is raw gzip, decompress with gzdecode(); otherwise return unchanged.
 *
 * @return string|false Decompressed or plain text; false when gzip was expected but decode failed.
 */
function cloudlog_http_inflate_fetched_body($body)
{
	if ($body === false || $body === '') {
		return false;
	}

	if (!cloudlog_http_payload_is_gzip($body)) {
		return $body;
	}

	if (!function_exists('gzdecode')) {
		return false;
	}

	$decoded = @gzdecode($body);
	if ($decoded === false) {
		return false;
	}

	return $decoded;
}

function cloudlog_http_should_abort_upload_loop($consecutive_transport_failures)
{
	return (int) $consecutive_transport_failures >= CLOUDLOG_HTTP_TRANSPORT_ABORT_THRESHOLD;
}