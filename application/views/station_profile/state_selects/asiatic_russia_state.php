<?php
if (!isset($station_state)) {
	$station_state = '';
}
$lotw_state_selected = static function ($code) use ($station_state) {
	return ((string) $station_state === (string) $code) ? ' selected' : '';
};
?>
						<div class="mb-3" id="asiatic_russia_state">
							<label for="stateInput"><?php echo lang("station_location_state"); ?></label>
							<select class="form-select" name="station_state" id="StateHelp" aria-describedby="stationCntyInputHelp">
								<option value=""></option>
<?php
$lotw_legacy_eu_codes_on_asiatic = array(
	'PM' => 'Perm Krai (European Russia; legacy station value)',
	'KP' => 'Komi-Permyatsky Autonomous Okrug (European Russia; legacy station value)',
	'KO' => 'Republic of Komi (European Russia; legacy station value)',
);
foreach ($lotw_legacy_eu_codes_on_asiatic as $legacy_code => $legacy_label) {
	if ((string) $station_state === $legacy_code) {
		echo '<option value="'.$legacy_code.'" selected>'.$legacy_label.'</option>';
	}
}
?>
								<option value="UO" <?php echo $lotw_state_selected("UO"); ?>>Ust’-Ordynsky Autonomous Okrug - for contacts made before 2008-01-01</option>
								<option value="AB" <?php echo $lotw_state_selected("AB"); ?>>Aginsky Buryatsky Autonomous Okrug - for contacts made before 2008-03-01</option>
								<option value="CB" <?php echo $lotw_state_selected("CB"); ?>>Chelyabinsk (Chelyabinskaya oblast)</option>
								<option value="SV" <?php echo $lotw_state_selected("SV"); ?>>Sverdlovskaya oblast</option>
								<option value="TO" <?php echo $lotw_state_selected("TO"); ?>>Tomsk (Tomskaya oblast)</option>
								<option value="HM" <?php echo $lotw_state_selected("HM"); ?>>Khanty-Mansyisky Autonomous Okrug</option>
								<option value="YN" <?php echo $lotw_state_selected("YN"); ?>>Yamalo-Nenetsky Autonomous Okrug</option>
								<option value="TN" <?php echo $lotw_state_selected("TN"); ?>>Tyumen' (Tyumenskaya oblast)</option>
								<option value="OM" <?php echo $lotw_state_selected("OM"); ?>>Omsk (Omskaya oblast)</option>
								<option value="NS" <?php echo $lotw_state_selected("NS"); ?>>Novosibirsk (Novosibirskaya oblast)</option>
								<option value="KN" <?php echo $lotw_state_selected("KN"); ?>>Kurgan (Kurganskaya oblast)</option>
								<option value="OB" <?php echo $lotw_state_selected("OB"); ?>>Orenburg (Orenburgskaya oblast)</option>
								<option value="KE" <?php echo $lotw_state_selected("KE"); ?>>Kemerovo (Kemerovskaya oblast)</option>
								<option value="BA" <?php echo $lotw_state_selected("BA"); ?>>Republic of Bashkortostan</option>
								<option value="AL" <?php echo $lotw_state_selected("AL"); ?>>Altaysky Kraj</option>
								<option value="GA" <?php echo $lotw_state_selected("GA"); ?>>Republic Gorny Altay</option>
								<option value="KK" <?php echo $lotw_state_selected("KK"); ?>>Krasnoyarsk (Krasnoyarsk Kraj)</option>
								<option value="TM" <?php echo $lotw_state_selected("TM"); ?>>Taymyr Autonomous Okrug - for contacts made before 2007-01-01</option>
								<option value="HK" <?php echo $lotw_state_selected("HK"); ?>>Khabarovsk (Khabarovsky Kraj)</option>
								<option value="EA" <?php echo $lotw_state_selected("EA"); ?>>Yevreyskaya Autonomous Oblast</option>
								<option value="SL" <?php echo $lotw_state_selected("SL"); ?>>Sakhalin (Sakhalinskaya oblast)</option>
								<option value="EV" <?php echo $lotw_state_selected("EV"); ?>>Evenkiysky Autonomous Okrug - for contacts made before 2007-01-01</option>
								<option value="MG" <?php echo $lotw_state_selected("MG"); ?>>Magadan (Magadanskaya oblast)</option>
								<option value="AM" <?php echo $lotw_state_selected("AM"); ?>>Amurskaya oblast</option>
								<option value="CK" <?php echo $lotw_state_selected("CK"); ?>>Chukotka Autonomous Okrug</option>
								<option value="PK" <?php echo $lotw_state_selected("PK"); ?>>Primorsky Kraj</option>
								<option value="BU" <?php echo $lotw_state_selected("BU"); ?>>Republic of Buryatia</option>
								<option value="YA" <?php echo $lotw_state_selected("YA"); ?>>Sakha (Yakut) Republic</option>
								<option value="IR" <?php echo $lotw_state_selected("IR"); ?>>Irkutsk (Irkutskaya oblast)</option>
								<option value="CT" <?php echo $lotw_state_selected("CT"); ?>>Zabaykalsky Kraj - referred to as Chita (Chitinskaya oblast) before 2008-03-01</option>
								<option value="HA" <?php echo $lotw_state_selected("HA"); ?>>Republic of Khakassia</option>
								<option value="KY" <?php echo $lotw_state_selected("KY"); ?>>Koryaksky Autonomous Okrug - for contacts made before 2007-01-01</option>
								<option value="TU" <?php echo $lotw_state_selected("TU"); ?>>Republic of Tuva</option>
								<option value="KT" <?php echo $lotw_state_selected("KT"); ?>>Kamchatka (Kamchatskaya oblast)</option>
							</select>
							<small id="StateHelp" class="form-text text-muted"><?php echo lang("station_location_state_hint"); ?></small>
						</div>
