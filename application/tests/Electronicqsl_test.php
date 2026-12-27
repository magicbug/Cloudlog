<?php
/*
	Run: php application/tests/Electronicqsl_test.php
*/

define('BASEPATH', true);
require __DIR__ . '/../libraries/Electronicqsl.php';

ini_set('zend.assertions', 1);
ini_set('assert.exception', 1);

function eqsl_assert_same($expected, $actual, $message)
{
	if ($expected !== $actual) {
		throw new RuntimeException($message . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
	}
}

$eqsl = new Electronicqsl();

$inbox_base = 'https://www.eqsl.cc/qslcard/DownloadInBox.cfm';

eqsl_assert_same(
	'https://www.eqsl.cc/downloadedfiles/report.adi',
	$eqsl->resolve_eqsl_url('../downloadedfiles/report.adi', $inbox_base),
	'relative parent segment from inbox page'
);

eqsl_assert_same(
	'https://www.eqsl.cc/downloadedfiles/report.adi',
	$eqsl->resolve_eqsl_url('/downloadedfiles/report.adi', $inbox_base),
	'root-relative ADIF path'
);

eqsl_assert_same(
	'https://www.eqsl.cc/qslcard/foo.adi',
	$eqsl->resolve_eqsl_url('foo.adi', $inbox_base),
	'same-directory relative path'
);

eqsl_assert_same(
	'https://eqsl.cc/downloadedfiles/report.adi',
	$eqsl->resolve_eqsl_url(
		'../downloadedfiles/report.adi',
		'https://eqsl.cc/qslcard/DownloadInBox.cfm'
	),
	'eqsl.cc host preserved from base URL'
);

eqsl_assert_same(
	'https://www.eqsl.cc/qslcard/GeteQSL.cfm?Username=x',
	$eqsl->resolve_eqsl_url('https://www.eqsl.cc/qslcard/GeteQSL.cfm?Username=x', $inbox_base),
	'absolute allowlisted eQSL URL'
);

eqsl_assert_same(
	false,
	$eqsl->resolve_eqsl_url('https://example.com/evil.adi', $inbox_base),
	'off-host absolute URL rejected'
);

eqsl_assert_same(
	false,
	$eqsl->resolve_eqsl_url('http://www.eqsl.cc/downloadedfiles/report.adi', $inbox_base),
	'non-https scheme rejected'
);

eqsl_assert_same(
	false,
	$eqsl->resolve_eqsl_url('https://user:pass@www.eqsl.cc/downloadedfiles/report.adi', $inbox_base),
	'userinfo rejected'
);

eqsl_assert_same(
	false,
	$eqsl->resolve_eqsl_url('/../../../downloadedfiles/report.adi', $inbox_base),
	'traversal above URL root rejected'
);

eqsl_assert_same(
	false,
	$eqsl->is_allowed_eqsl_url('https://www.eqsl.cc/qslcard/../downloadedfiles/report.adi'),
	'unnormalised .. in path still blocked by allowlist'
);

eqsl_assert_same(
	true,
	$eqsl->is_allowed_eqsl_url('https://www.eqsl.cc/downloadedfiles/report.adi'),
	'normalised download path allowed'
);

eqsl_assert_same(
	'https://www.eqsl.cc/images/card.gif',
	$eqsl->resolve_eqsl_resource_url('/images/card.gif'),
	'resource URL root-relative via helper'
);

eqsl_assert_same(
	false,
	$eqsl->resolve_eqsl_resource_url('../downloadedfiles/report.adi'),
	'resource URL with .. above site root stays rejected'
);

echo "Electronicqsl_test: OK\n";