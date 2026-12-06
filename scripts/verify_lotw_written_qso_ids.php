<?php
/**
 * Minimal check that mutating a controller property from a "view" scope is visible on the controller.
 * CI3 copies view vars by value; LoTW upload must use $CI->lotw_written_qso_ids instead.
 *
 * Usage: php scripts/verify_lotw_written_qso_ids.php
 */

class FakeLotwController
{
	public $lotw_written_qso_ids = array();
}

$controller = new FakeLotwController();
$CI = $controller;

$simulate_view = static function () use ($CI) {
	if (!isset($CI->lotw_written_qso_ids) || !is_array($CI->lotw_written_qso_ids)) {
		$CI->lotw_written_qso_ids = array();
	}
	$CI->lotw_written_qso_ids[] = 101;
	$CI->lotw_written_qso_ids[] = 202;
};

$controller->lotw_written_qso_ids = array();
$simulate_view();

if ($controller->lotw_written_qso_ids !== array(101, 202)) {
	fwrite(STDERR, "FAIL: expected [101, 202], got ".json_encode($controller->lotw_written_qso_ids)."\n");
	exit(1);
}

// By-value extract would not propagate back to the controller
$lotw_written_qso_ids = array();
$lotw_written_qso_ids[] = 999;
if ($controller->lotw_written_qso_ids === array(999)) {
	fwrite(STDERR, "FAIL: by-value view var should not update the controller\n");
	exit(1);
}

echo "OK: controller property write-back behaves as required for LoTW upload.\n";
exit(0);