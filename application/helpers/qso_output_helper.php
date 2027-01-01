<?php defined('BASEPATH') OR exit('No direct script access allowed');

if (!function_exists('qso_e')) {
	function qso_e($value)
	{
		return html_escape((string) $value, true);
	}
}

if (!function_exists('qso_contest_tooltip')) {
	function qso_contest_tooltip($contest_id)
	{
		return qso_e($contest_id !== '' ? $contest_id : 'n/a');
	}
}

if (!function_exists('qso_callsign_html')) {
	function qso_callsign_html($call)
	{
		return str_replace('0', '&Oslash;', qso_e(strtoupper((string) $call)));
	}
}

if (!function_exists('echoQrbCalcLink')) {
	function echoQrbCalcLink($mygrid, $grid, $vucc)
	{
		$my = qso_e($mygrid);
		if (!empty($grid)) {
			$g = qso_e($grid);
			echo $g . ' <a href="javascript:spawnQrbCalculator(\'' . $my . '\',\'' . $g . '\')"><i class="fas fa-globe"></i></a>';
		} elseif (!empty($vucc)) {
			$v = qso_e($vucc);
			echo $v . ' <a href="javascript:spawnQrbCalculator(\'' . $my . '\',\'' . $v . '\')"><i class="fas fa-globe"></i></a>';
		}
	}
}