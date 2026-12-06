<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * LoTW / TQSL station location fields (Trusted QSL config.xml, locfields).
 * https://sourceforge.net/p/trustedqsl/tqsl/ci/master/tree/src/config.xml
 */

$config['lotw_au_states'] = array('ACT', 'NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'NT');

// FI_KUNTA enums for DXCC 5 (Aland), TQSL values without leading zeros.
$config['lotw_fi_kunta_5'] = array(
	'1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '51',
);

// Cloudlog RDA oblast codes that differ from TQSL RU_OBLAST per DXCC.
$config['lotw_ru_oblast_map_15'] = array(
	'EV' => 'EW',
	'YN' => 'JN',
	'KY' => 'KJ',
);

$config['lotw_ru_oblast_map_54'] = array(
	'CN' => 'CC',
	'YR' => 'JA',
);

$config['lotw_ru_oblast_whitelist_15'] = array(
	'AB', 'AL', 'AM', 'BA', 'BU', 'CB', 'CK', 'CT', 'EA', 'EW', 'GA', 'HA', 'HK', 'HM', 'IR', 'JN',
	'KE', 'KJ', 'KK', 'KN', 'KT', 'MG', 'NS', 'OB', 'OM', 'PK', 'SL', 'SV', 'TM', 'TN', 'TO', 'TU', 'UO', 'YA',
);

$config['lotw_ru_oblast_whitelist_54'] = array(
	'AD', 'AO', 'AR', 'BO', 'BR', 'CC', 'CU', 'DA', 'IN', 'IV', 'JA', 'KB', 'KC', 'KG', 'KI', 'KL', 'KM', 'KO',
	'KP', 'KR', 'KS', 'KU', 'LO', 'LP', 'MA', 'MD', 'MO', 'MR', 'MU', 'NN', 'NO', 'NV', 'OR', 'PE', 'PM', 'PS',
	'RA', 'RO', 'SA', 'SM', 'SO', 'SP', 'SR', 'ST', 'TA', 'TB', 'TL', 'TV', 'UD', 'UL', 'VG', 'VL', 'VO', 'VR',
);