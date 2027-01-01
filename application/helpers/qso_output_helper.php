<?php defined('BASEPATH') OR exit('No direct script access allowed');

if (!function_exists('qso_e')) {
	function qso_e($value)
	{
		return html_escape((string) $value, true);
	}
}

if (!function_exists('qso_attr')) {
	function qso_attr($value)
	{
		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	}
}

if (!function_exists('qso_contest_tooltip')) {
	function qso_contest_tooltip($contest_id)
	{
		return qso_e($contest_id !== '' ? $contest_id : 'n/a');
	}
}

if (!function_exists('qso_js_json')) {
	/**
	 * JSON literal safe inside an HTML attribute for javascript: URLs (no extra quotes).
	 */
	function qso_js_json($value)
	{
		return htmlspecialchars(json_encode($value), ENT_QUOTES, 'UTF-8');
	}
}

if (!function_exists('qso_script_json')) {
	/**
	 * JSON literal embedded in a &lt;script&gt; block (do not HTML-escape).
	 */
	function qso_script_json($value)
	{
		return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}
}

if (!function_exists('qso_callsign_html')) {
	function qso_callsign_html($call)
	{
		$call = strtoupper((string) $call);
		$parts = explode('0', $call);
		$html = '';
		foreach ($parts as $i => $part) {
			if ($i > 0) {
				$html .= '&Oslash;';
			}
			$html .= qso_e($part);
		}
		return $html;
	}
}

if (!function_exists('echoQrbCalcLink')) {
	function echoQrbCalcLink($mygrid, $grid, $vucc)
	{
		if (!empty($grid)) {
			echo qso_e($grid) . ' <a href="javascript:spawnQrbCalculator(' . qso_js_json($mygrid) . ',' . qso_js_json($grid) . ')"><i class="fas fa-globe"></i></a>';
		} elseif (!empty($vucc)) {
			echo qso_e($vucc) . ' <a href="javascript:spawnQrbCalculator(' . qso_js_json($mygrid) . ',' . qso_js_json($vucc) . ')"><i class="fas fa-globe"></i></a>';
		}
	}
}