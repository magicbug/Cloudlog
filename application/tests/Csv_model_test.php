<?php
/*
	Run: php application/tests/Csv_model_test.php
*/

if (PHP_SAPI !== 'cli') {
	fwrite(STDERR, "Csv_model_test.php must be run from the command line.\n");
	exit(1);
}

define('ENVIRONMENT', 'development');
define('BASEPATH', __DIR__ . '/../../system/');
define('APPPATH', __DIR__ . '/../');

ini_set('zend.assertions', 1);
ini_set('assert.exception', 1);

if (!function_exists('log_message')) {
	function log_message($level, $message) {
	}
}

class Csv_test_db {
	public $sql = '';
	public $binds = array();

	public function query($sql, $binds = array()) {
		$this->sql = $sql;
		$this->binds = $binds;
		return new Csv_test_result();
	}
}

class Csv_test_result {
	public function result_array() {
		return array();
	}
}

function csv_assert_true($condition, $message) {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function csv_assert_same($expected, $actual, $message) {
	if ($expected !== $actual) {
		throw new RuntimeException($message . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
	}
}

require BASEPATH . 'core/Model.php';
require APPPATH . 'models/Csv_model.php';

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
		if ($key === 'user_id') {
			return '6';
		}
		return null;
	}
};
$CI->db = new Csv_test_db();
$GLOBALS['CI'] = $CI;

if (!function_exists('get_instance')) {
	function &get_instance() {
		return $GLOBALS['CI'];
	}
}

$model = new Csv_model();
$db = $CI->db;

$model->get_qsos('All', 'All', 'All', 'All', 'All', 'All', '', '');
csv_assert_true(strpos($db->sql, 'station_profile.user_id = ?') !== false, 'ownership clause uses a bind');
csv_assert_same(array(6), $db->binds, 'all-filters export binds the session user id');

$quoted_dxcc = "223'";
$model->get_qsos('1', '2m', 'FM', $quoted_dxcc, '14', 'SAT', '2024-01-01', '2024-12-31');
csv_assert_true(strpos($db->sql, 'TABLE_HRD_CONTACTS_V01.station_id = ?') !== false, 'station id uses a bind');
csv_assert_true(strpos($db->sql, 'col_band = ?') !== false, 'band uses a bind');
csv_assert_true(strpos($db->sql, 'COL_MODE = ? or COL_SUBMODE = ?') !== false, 'mode uses binds');
csv_assert_true(strpos($db->sql, 'COL_DXCC = ?') !== false, 'dxcc uses a bind');
csv_assert_true(strpos($db->sql, 'COL_CQZ = ?') !== false, 'cq zone uses a bind');
csv_assert_true(strpos($db->sql, 'COL_PROP_MODE = ?') !== false, 'propagation uses a bind');
csv_assert_true(strpos($db->sql, 'date(COL_TIME_ON) >= ?') !== false, 'from date uses a bind');
csv_assert_true(strpos($db->sql, 'date(COL_TIME_ON) <= ?') !== false, 'to date uses a bind');
csv_assert_true(strpos($db->sql, $quoted_dxcc) === false, 'quoted dxcc stays out of the SQL text');
csv_assert_same(array(1, '2m', 'FM', 'FM', $quoted_dxcc, '14', 'SAT', '2024-01-01', '2024-12-31', 6), $db->binds, 'filter values are bound as data');

$model->get_qsos('All', 'SAT', 'All', 'All', 'All', 'All', 'not-a-date', '31/12/2024');
csv_assert_true(strpos($db->sql, 'col_prop_mode = ?') !== false, 'SAT band uses a bind');
csv_assert_true(strpos($db->sql, 'date(COL_TIME_ON)') === false, 'invalid dates are ignored');
csv_assert_same(array('SAT', 6), $db->binds, 'SAT export binds the band and user id');

echo "Csv_model_test: OK\n";
