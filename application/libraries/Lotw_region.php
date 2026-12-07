<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * LoTW region field helpers (upload and download), using application/config/lotw_region.php.
 */
class Lotw_region {

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->config->load('lotw_region');
	}

	/**
	 * When ADIF STATE is empty, derive Cloudlog station/QSL state from LoTW region tags.
	 *
	 * @param array $record Lowercase ADIF field keys (au_state, ru_oblast, fi_kunta, etc.)
	 * @return string Cloudlog state code or empty string
	 */
	public function cloudlog_state_from_lotw_adif(array $record)
	{
		$state = isset($record['state']) ? trim((string) $record['state']) : '';
		if ($state !== '') {
			return $state;
		}

		$dxcc = '';
		if (isset($record['dxcc']) && (string) $record['dxcc'] !== '') {
			$dxcc = (string) $record['dxcc'];
		}

		if ($dxcc === '150' && !empty($record['au_state'])) {
			return strtoupper(trim((string) $record['au_state']));
		}

		if ($dxcc === '5' && isset($record['fi_kunta']) && (string) $record['fi_kunta'] !== '') {
			$kunta = trim((string) $record['fi_kunta']);
			if (ctype_digit($kunta)) {
				return str_pad($kunta, 3, '0', STR_PAD_LEFT);
			}
			return $kunta;
		}

		if (($dxcc === '15' || $dxcc === '54') && !empty($record['ru_oblast'])) {
			return $this->ru_oblast_to_cloudlog($dxcc, $record['ru_oblast']);
		}

		if ($dxcc === '1' && !empty($record['ca_province'])) {
			return $this->ca_province_to_cloudlog($record['ca_province']);
		}

		if (($dxcc === '291' || $dxcc === '6' || $dxcc === '110') && !empty($record['us_state'])) {
			return strtoupper(trim((string) $record['us_state']));
		}

		return '';
	}

	private function ru_oblast_to_cloudlog($dxcc, $tqsl_oblast)
	{
		$tqsl_oblast = strtoupper(trim((string) $tqsl_oblast));
		if ($tqsl_oblast === '') {
			return '';
		}

		$map = $this->CI->config->item($dxcc === '15' ? 'lotw_ru_oblast_map_15' : 'lotw_ru_oblast_map_54');
		if (is_array($map)) {
			foreach ($map as $cloudlog_code => $lotw_code) {
				if ($lotw_code === $tqsl_oblast) {
					return $cloudlog_code;
				}
			}
		}

		return $tqsl_oblast;
	}

	private function ca_province_to_cloudlog($lotw_province)
	{
		$lotw_province = strtoupper(trim((string) $lotw_province));
		switch ($lotw_province) {
			case 'PQ':
				return 'QC';
			case 'NF':
				return 'NL';
			default:
				return $lotw_province;
		}
	}
}