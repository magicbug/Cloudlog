<?php
$CI =& get_instance(); 
$lotw_region_fields = $CI->lotw_region_fields($station_profile, $lotw_cert_info->cert_dxcc_id);
$clean_cert = trim($lotw_cert_info->cert);
$cert1 = str_replace("-----BEGIN CERTIFICATE-----", "", $clean_cert);
$cert2 = str_replace("-----END CERTIFICATE-----", "", $cert1);

$station_gridsquare = isset($station_profile->station_gridsquare) ? strtoupper($station_profile->station_gridsquare) : '';
$station_iota = isset($station_profile->station_iota) ? strtoupper($station_profile->station_iota) : '';
$station_cq = '';
if (isset($station_profile->station_cq) && (string) $station_profile->station_cq !== '') {
	$station_cq = (string) (int) $station_profile->station_cq;
}
$station_itu = '';
if (isset($station_profile->station_itu) && (string) $station_profile->station_itu !== '') {
	$station_itu = (string) (int) $station_profile->station_itu;
}

$lotw_ca_province = '';
if ($station_profile->state != "" && $station_profile->station_country == "CANADA") {
	$lotw_ca_province = strtoupper($CI->lotw_ca_province_map($station_profile->state));
}

$cn_province = '';
if ((string) $lotw_cert_info->cert_dxcc_id === '318') {
	$cn_province = $CI->lotw_cn_province_map($station_profile->state);
}

$ja_prefecture = '';
if ((string) $lotw_cert_info->cert_dxcc_id === '339') {
	$ja_prefecture = $CI->lotw_ja_prefecture_map($station_profile->state);
}

$us_state = '';
$us_county = '';
$station_dxcc = (string) $station_profile->station_dxcc;
if ($station_dxcc === '291' || $station_dxcc === '6' || $station_dxcc === '110') {
	if ($station_dxcc === '110') {
		$us_state = 'HI';
		if (trim((string) $station_profile->station_cnty) !== '') {
			$us_county = trim((string) $station_profile->station_cnty);
		} else {
			$us_county = 'Hawaii';
		}
	} else {
		if (trim((string) $station_profile->state) !== '') {
			$us_state = trim((string) $station_profile->state);
		}
		if (trim((string) $station_profile->station_cnty) !== '') {
			$us_county = trim((string) $station_profile->station_cnty);
		}
	}
}
?>
<TQSL_IDENT:54>TQSL V2.5.4 Lib: V2.5 Config: V11.12 AllowDupes: false

<Rec_Type:5>tCERT
<CERT_UID:1>1
<CERTIFICATE:<?php echo strlen(trim($cert2)) + 1; ?>><?php echo trim($cert2); ?>

<EOR>

<Rec_Type:8>tSTATION
<STATION_UID:1>1
<CERT_UID:1>1
<CALL:<?php echo strlen($lotw_cert_info->callsign); ?>><?php echo $lotw_cert_info->callsign; ?>

<DXCC:<?php echo strlen($lotw_cert_info->cert_dxcc_id); ?>><?php echo $lotw_cert_info->cert_dxcc_id; ?>

<?php if($lotw_region_fields['AU_STATE'] !== '') { ?><AU_STATE:<?php echo strlen($lotw_region_fields['AU_STATE']); ?>><?php echo $lotw_region_fields['AU_STATE']; ?><?php } ?>

<?php if($lotw_ca_province != '') { ?><CA_PROVINCE:<?php echo strlen($lotw_ca_province); ?>><?php echo $lotw_ca_province; ?><?php } ?>

<?php if($cn_province !== '') { ?><CN_PROVINCE:<?php echo strlen($cn_province); ?>><?php echo $cn_province; ?><?php } ?>

<?php if($station_cq !== '') { ?><CQZ:<?php echo strlen($station_cq); ?>><?php echo $station_cq; ?><?php } ?>

<?php if($lotw_region_fields['FI_KUNTA'] !== '') { ?><FI_KUNTA:<?php echo strlen($lotw_region_fields['FI_KUNTA']); ?>><?php echo $lotw_region_fields['FI_KUNTA']; ?><?php } ?>

<?php if($station_gridsquare !== '') { ?><GRIDSQUARE:<?php echo strlen($station_gridsquare); ?>><?php echo $station_gridsquare; ?><?php } ?>

<?php if($station_iota !== '') { ?><IOTA:<?php echo strlen($station_iota); ?>><?php echo $station_iota; ?><?php } ?>

<?php if($station_itu !== '') { ?><ITUZ:<?php echo strlen($station_itu); ?>><?php echo $station_itu; ?><?php } ?>

<?php if($ja_prefecture !== '') { ?><JA_PREFECTURE:<?php echo strlen($ja_prefecture); ?>><?php echo $ja_prefecture; ?><?php } ?>

<?php if($lotw_region_fields['RU_OBLAST'] !== '') { ?><RU_OBLAST:<?php echo strlen($lotw_region_fields['RU_OBLAST']); ?>><?php echo $lotw_region_fields['RU_OBLAST']; ?><?php } ?>

<?php if($us_county !== '') { ?><US_COUNTY:<?php echo strlen($us_county); ?>><?php echo $us_county; ?><?php } ?>

<?php if($us_state !== '') { ?><US_STATE:<?php echo strlen($us_state); ?>><?php echo $us_state; ?><?php } ?>

<EOR>

<?php
if (!isset($CI->lotw_written_qso_ids) || !is_array($CI->lotw_written_qso_ids)) {
	$CI->lotw_written_qso_ids = array();
}
foreach ($qsos->result() as $qso) {
	$freq_in_mhz = null;
	$freq_in_mhz_rx = null;
	if ($qso->COL_FREQ != "" && $qso->COL_FREQ != "0") {
		$freq_in_mhz = $qso->COL_FREQ / 1000000;
	}
	if ($qso->COL_FREQ_RX != "" && $qso->COL_FREQ_RX != "0") {
		$freq_in_mhz_rx = $qso->COL_FREQ_RX / 1000000;
	}
	$lotw_mode = strtoupper($CI->mode_map(($qso->COL_MODE == null ? '' : strtoupper($qso->COL_MODE)), ($qso->COL_SUBMODE == null ? '' : strtoupper($qso->COL_SUBMODE))));
	$date_on = strtotime($qso->COL_TIME_ON);
	$new_date = date('Y-m-d', $date_on);
	$time_on = strtotime($qso->COL_TIME_ON);
	$new_on = date('H:i:s', $time_on);

	$sign_string = "";

if ($lotw_region_fields['AU_STATE'] !== '') {
	$sign_string .= strtoupper($lotw_region_fields['AU_STATE']);
}

if ($lotw_ca_province != '') {
	$sign_string .= strtoupper($lotw_ca_province);
}

if ($cn_province !== '') {
	$sign_string .= strtoupper($cn_province);
}

if ($station_cq !== '') {
	$sign_string .= $station_cq;
}

if ($lotw_region_fields['FI_KUNTA'] !== '') {
	$sign_string .= strtoupper($lotw_region_fields['FI_KUNTA']);
}

if ($station_gridsquare !== '') {
	$sign_string .= $station_gridsquare;
}

if ($station_iota !== '') {
	$sign_string .= $station_iota;
}

if ($station_itu !== '') {
	$sign_string .= $station_itu;
}

if ($ja_prefecture !== '') {
	$sign_string .= $ja_prefecture;
}

if ($lotw_region_fields['RU_OBLAST'] !== '') {
	$sign_string .= strtoupper($lotw_region_fields['RU_OBLAST']);
}

if ($us_county !== '') {
	$sign_string .= strtoupper($us_county);
}

if ($us_state !== '') {
	$sign_string .= strtoupper($us_state);
}

if($qso->COL_BAND) {
	$sign_string .= strtoupper($qso->COL_BAND);
}

if($qso->COL_BAND_RX) {
	$sign_string .= strtoupper($qso->COL_BAND_RX);
}

if($qso->COL_CALL) {
	$sign_string .= strtoupper($qso->COL_CALL);
}

if ($qso->COL_FREQ != "" && $qso->COL_FREQ != "0") {
	$sign_string .= strtoupper($freq_in_mhz);
}

if ($qso->COL_FREQ_RX != "" && $qso->COL_FREQ_RX != "0") {
	$sign_string .= strtoupper($freq_in_mhz_rx);
}

if ($qso->COL_MODE) {
	$sign_string .= $lotw_mode;
}


if($qso->COL_PROP_MODE) {
	$sign_string .= strtoupper($qso->COL_PROP_MODE);
}

$sign_string .= $new_date;

$sign_string .= $new_on."Z";

if($qso->COL_SAT_NAME) {
	$satellite_name_check = $CI->lotw_satellite_map(strtoupper($qso->COL_SAT_NAME)); if($satellite_name_check != FALSE) { $satname = $satellite_name_check; } else { $satname = $qso->COL_SAT_NAME; }

	$sign_string .= strtoupper($satname);
}

	$signed_item = $CI->signlog($lotw_cert_info->cert_key, $sign_string);
	if ($signed_item === false || $signed_item === null || $signed_item === '') {
		log_message('error', 'LoTW: skipping QSO '.$qso->COL_PRIMARY_KEY.' ('.$qso->COL_CALL.') signing failed');
		continue;
	}
	$CI->lotw_written_qso_ids[] = $qso->COL_PRIMARY_KEY;
?>
<Rec_Type:8>tCONTACT
<STATION_UID:1>1
<CALL:<?php echo strlen($qso->COL_CALL); ?>><?php echo $qso->COL_CALL; ?>

<BAND:<?php echo strlen($qso->COL_BAND); ?>><?php echo strtoupper($qso->COL_BAND); ?>

<MODE:<?php echo strlen($lotw_mode); ?>><?php echo $lotw_mode; ?>

<?php if($qso->COL_FREQ != "" && $qso->COL_FREQ != "0") { ?><FREQ:<?php echo strlen($freq_in_mhz); ?>><?php echo $freq_in_mhz; ?><?php } ?>

<?php if($qso->COL_FREQ_RX != "" && $qso->COL_FREQ_RX != "0") { ?><FREQ_RX:<?php echo strlen($freq_in_mhz_rx); ?>><?php echo $freq_in_mhz_rx; ?><?php } ?>

<?php if($qso->COL_PROP_MODE) { ?><PROP_MODE:<?php echo strlen($qso->COL_PROP_MODE); ?>><?php echo strtoupper($qso->COL_PROP_MODE); ?><?php } ?>

<?php if($qso->COL_SAT_NAME) { $satellite_name_check = $CI->lotw_satellite_map(strtoupper($qso->COL_SAT_NAME)); if($satellite_name_check != FALSE) { $satname = $satellite_name_check; } else { $satname = $qso->COL_SAT_NAME; } ?>
<SAT_NAME:<?php echo strlen($satname); ?>><?php echo strtoupper($satname); ?><?php } ?>

<?php if($qso->COL_BAND_RX) { ?><BAND_RX:<?php echo strlen($qso->COL_BAND_RX); ?>><?php echo strtoupper($qso->COL_BAND_RX); ?><?php } ?>

<QSO_DATE:<?php echo strlen($new_date); ?>><?php echo $new_date; ?>

<QSO_TIME:<?php echo strlen($new_on."Z"); ?>><?php echo $new_on."Z"; ?>

<SIGN_LOTW_V2.0:<?php echo strlen($signed_item)+1; ?>:6><?php echo $signed_item; ?>

<SIGNDATA:<?php echo strlen($sign_string); ?>><?php echo $sign_string; ?>

<EOR>

<?php } ?>