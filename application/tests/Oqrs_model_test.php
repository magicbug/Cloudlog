<?php
/*
	Run: php application/tests/Oqrs_model_test.php
*/

if (PHP_SAPI !== 'cli') {
	fwrite(STDERR, "Oqrs_model_test.php must be run from the command line.\n");
	exit(1);
}

define('ENVIRONMENT', 'development');
define('BASEPATH', __DIR__ . '/../../system/');
define('APPPATH', __DIR__ . '/../');

ini_set('zend.assertions', 1);
ini_set('assert.exception', 1);

if (!function_exists('xss_clean')) {
	function xss_clean($str) {
		if (!is_string($str)) {
			return '';
		}
		return preg_replace('/<[^>]*>/', '', $str);
	}
}

if (!function_exists('log_message')) {
	function log_message($level, $message) {
	}
}

class Oqrs_test_db {
	public function escape($str) {
		return "'" . str_replace("'", "''", (string) $str) . "'";
	}

	public function query($sql) {
		if (preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|DROP|CREATE|ALTER|TRUNCATE)\b/i', $sql)) {
			throw new RuntimeException('Oqrs_model_test refused to run a write query.');
		}
		$mysqli = new mysqli('127.0.0.1', 'cloudlog', 'cloudlogpassword', 'cloudlog');
		if ($mysqli->connect_error) {
			throw new RuntimeException('Database connection failed: ' . $mysqli->connect_error);
		}
		$result = $mysqli->query($sql);
		if ($result === false) {
			throw new RuntimeException($mysqli->error);
		}
		return new Oqrs_test_result($result);
	}
}

class Oqrs_test_result {
	private $rows = array();

	public function __construct($mysqli_result) {
		if ($mysqli_result instanceof mysqli_result) {
			while ($row = $mysqli_result->fetch_object()) {
				$this->rows[] = $row;
			}
			$mysqli_result->free();
		}
	}

	public function row() {
		return isset($this->rows[0]) ? $this->rows[0] : null;
	}
}

function oqrs_assert_true($condition, $message) {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function oqrs_assert_same($expected, $actual, $message) {
	if ($expected !== $actual) {
		throw new RuntimeException($message . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
	}
}

function oqrs_time_match_evaluates_true(Oqrs_model $model, Oqrs_test_db $db, $log_time, $request_time) {
	$escaped_log_time = $db->escape($log_time);
	$sql = 'SELECT ' . $model->oqrs_time_match_sql('TIME(' . $escaped_log_time . ')', $request_time) . ' AS matched';
	$row = $db->query($sql)->row();
	return $row && (int) $row->matched === 1;
}

require BASEPATH . 'core/Model.php';
require APPPATH . 'models/Oqrs_model.php';

$CI = new stdClass();
$CI->config = new class() {
	public function item($key) {
		if ($key === 'table_name') {
			return 'TABLE_HRD_CONTACTS_V01';
		}
		return null;
	}
};
$CI->session = new class() {
	public function userdata($key) {
		return null;
	}
};
$CI->db = new Oqrs_test_db();
$GLOBALS['CI'] = $CI;

if (!function_exists('get_instance')) {
	function &get_instance() {
		return $GLOBALS['CI'];
	}
}

$model = new Oqrs_model();
$db = $CI->db;

$row = $model->parse_qso_row(array('2024-01-15', '12:30', '20m', 'SSB'));
oqrs_assert_true(is_array($row), 'valid qso row parses');
oqrs_assert_same('12:30:00', $row['time'], 'time normalized');

oqrs_assert_same(false, $model->parse_qso_row(array('not-a-date', '12:30', '20m', 'SSB')), 'invalid date rejected');
oqrs_assert_same(false, $model->parse_qso_row(array(array('x'), '12:30', '20m', 'SSB')), 'nested date rejected');

oqrs_assert_same('20:00:00', $model->normalize_oqrs_time_value('2000'), '2000 normalizes');
oqrs_assert_same('20:30:00', $model->normalize_oqrs_time_value('2030'), '2030 normalizes');
oqrs_assert_same('23:59:00', $model->normalize_oqrs_time_value('2359'), '2359 normalizes');
oqrs_assert_same(false, $model->normalize_oqrs_time_value('2400'), '2400 rejected');
oqrs_assert_same(false, $model->normalize_oqrs_time_value('2530'), '2530 rejected');

$stored = $model->clean_oqrs_email_for_storage('visitor@example.com');
oqrs_assert_same('visitor@example.com', $stored, 'storage email kept');
$stored_xss = $model->clean_oqrs_email_for_storage('<script>x</script>visitor@example.com');
oqrs_assert_same('visitor@example.com', $stored_xss, 'storage email passes xss_clean');
$stored_invalid = $model->clean_oqrs_email_for_storage('not an email');
oqrs_assert_same('not an email', $stored_invalid, 'storage email kept when invalid');
oqrs_assert_same('', $model->sanitize_oqrs_email_for_reply('not an email'), 'reply email rejected when invalid');

oqrs_assert_true(oqrs_time_match_evaluates_true($model, $db, '10:00:00', '09:31'), '29 minutes earlier matches');
oqrs_assert_true(oqrs_time_match_evaluates_true($model, $db, '10:00:00', '09:30'), '30 minutes earlier matches');
oqrs_assert_true(oqrs_time_match_evaluates_true($model, $db, '10:00:00', '10:29'), '29 minutes later matches');
oqrs_assert_true(oqrs_time_match_evaluates_true($model, $db, '10:00:00', '10:30'), '30 minutes later matches');
oqrs_assert_true(!oqrs_time_match_evaluates_true($model, $db, '10:00:00', '09:29'), '31 minutes earlier does not match');
oqrs_assert_true(!oqrs_time_match_evaluates_true($model, $db, '10:00:00', '10:45'), '45 minutes later does not match');

echo "Oqrs_model_test: OK\n";