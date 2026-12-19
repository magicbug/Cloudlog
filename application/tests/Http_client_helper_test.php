<?php
/*
	Run: php application/tests/Http_client_helper_test.php
*/

define('BASEPATH', true);
require __DIR__ . '/../helpers/http_client_helper.php';

ini_set('zend.assertions', 1);
ini_set('assert.exception', 1);

assert(cloudlog_http_curl_errno_is_transport_failure(0) === false);
assert(cloudlog_http_curl_errno_is_transport_failure(28) === true);
assert(cloudlog_http_curl_errno_is_transport_failure(7) === true);
assert(cloudlog_http_curl_errno_is_transport_failure(404) === false);

assert(cloudlog_http_should_abort_upload_loop(0) === false);
assert(cloudlog_http_should_abort_upload_loop(2) === false);
assert(cloudlog_http_should_abort_upload_loop(3) === true);

$ctx = cloudlog_http_remote_stream_context(15, 'Cloudlog-Test');
assert(is_resource($ctx) || (PHP_VERSION_ID >= 80000 && $ctx instanceof \Stream\Context));

if (function_exists('curl_init')) {
	$ch = curl_init('https://example.com/');
	cloudlog_http_apply_curl_timeouts($ch, 5, 12);
	assert($ch !== false);
	curl_close($ch);
}

$plain = "<?xml version=\"1.0\"?><cty></cty>";
assert(cloudlog_http_payload_is_gzip($plain) === false);
assert(cloudlog_http_inflate_fetched_body($plain) === $plain);

$gz_payload = gzencode($plain, 9);
assert(cloudlog_http_payload_is_gzip($gz_payload) === true);
assert(cloudlog_http_inflate_fetched_body($gz_payload) === $plain);

$truncated_gzip = "\x1f\x8b\x08not-a-valid-gzip-stream";
assert(cloudlog_http_inflate_fetched_body($truncated_gzip) === false);

echo "Http_client_helper_test: OK\n";