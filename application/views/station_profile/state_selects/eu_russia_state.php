<?php
if (!isset($station_state)) {
	$station_state = '';
}
$lotw_state_selected = static function ($code) use ($station_state) {
	return ((string) $station_state === (string) $code) ? ' selected' : '';
};
?>
						<div class="mb-3" id="eu_russia_state">
							<label for="stateInput"><?php echo lang("station_location_state"); ?></label>
							<select class="form-select" name="station_state" id="StateHelp" aria-describedby="stationCntyInputHelp">
								<option value=""></option>
								<option value="SP" <?php echo $lotw_state_selected("SP"); ?>>City of St. Petersburg</option>
								<option value="LO" <?php echo $lotw_state_selected("LO"); ?>>Leningradskaya oblast</option>
								<option value="KL" <?php echo $lotw_state_selected("KL"); ?>>Republic of Karelia</option>
								<option value="AR" <?php echo $lotw_state_selected("AR"); ?>>Arkhangelsk (Arkhangelskaya oblast)</option>
								<option value="NO" <?php echo $lotw_state_selected("NO"); ?>>Nenetsky Autonomous Okrug</option>
								<option value="VO" <?php echo $lotw_state_selected("VO"); ?>>Vologda (Vologodskaya oblast)</option>
								<option value="NV" <?php echo $lotw_state_selected("NV"); ?>>Novgorodskaya oblast</option>
								<option value="PS" <?php echo $lotw_state_selected("PS"); ?>>Pskov (Pskovskaya oblast)</option>
								<option value="MU" <?php echo $lotw_state_selected("MU"); ?>>Murmansk (Murmanskaya oblast)</option>
								<option value="MA" <?php echo $lotw_state_selected("MA"); ?>>City of Moscow</option>
								<option value="MO" <?php echo $lotw_state_selected("MO"); ?>>Moscowskaya oblast</option>
								<option value="OR" <?php echo $lotw_state_selected("OR"); ?>>Oryel (Orlovskaya oblast)</option>
								<option value="LP" <?php echo $lotw_state_selected("LP"); ?>>Lipetsk (Lipetskaya oblast)</option>
								<option value="TV" <?php echo $lotw_state_selected("TV"); ?>>Tver' (Tverskaya oblast)</option>
								<option value="SM" <?php echo $lotw_state_selected("SM"); ?>>Smolensk (Smolenskaya oblast)</option>
								<option value="YR" <?php echo $lotw_state_selected("YR"); ?>>Yaroslavl (Yaroslavskaya oblast)</option>
								<option value="KS" <?php echo $lotw_state_selected("KS"); ?>>Kostroma (Kostromskaya oblast)</option>
								<option value="TL" <?php echo $lotw_state_selected("TL"); ?>>Tula (Tul'skaya oblast)</option>
								<option value="VR" <?php echo $lotw_state_selected("VR"); ?>>Voronezh (Voronezhskaya oblast)</option>
								<option value="TB" <?php echo $lotw_state_selected("TB"); ?>>Tambov (Tambovskaya oblast)</option>
								<option value="RA" <?php echo $lotw_state_selected("RA"); ?>>Ryazan' (Ryazanskaya oblast)</option>
								<option value="NN" <?php echo $lotw_state_selected("NN"); ?>>Nizhni Novgorod (Nizhegorodskaya oblast)</option>
								<option value="IV" <?php echo $lotw_state_selected("IV"); ?>>Ivanovo (Ivanovskaya oblast)</option>
								<option value="VL" <?php echo $lotw_state_selected("VL"); ?>>Vladimir (Vladimirskaya oblast)</option>
								<option value="KU" <?php echo $lotw_state_selected("KU"); ?>>Kursk (Kurskaya oblast)</option>
								<option value="KG" <?php echo $lotw_state_selected("KG"); ?>>Kaluga (Kaluzhskaya oblast)</option>
								<option value="BR" <?php echo $lotw_state_selected("BR"); ?>>Bryansk (Bryanskaya oblast)</option>
								<option value="BO" <?php echo $lotw_state_selected("BO"); ?>>Belgorod (Belgorodskaya oblast)</option>
								<option value="VG" <?php echo $lotw_state_selected("VG"); ?>>Volgograd (Volgogradskaya oblast)</option>
								<option value="SA" <?php echo $lotw_state_selected("SA"); ?>>Saratov (Saratovskaya oblast)</option>
								<option value="PE" <?php echo $lotw_state_selected("PE"); ?>>Penza (Penzenskaya oblast)</option>
								<option value="SR" <?php echo $lotw_state_selected("SR"); ?>>Samara (Samarskaya oblast)</option>
								<option value="UL" <?php echo $lotw_state_selected("UL"); ?>>Ulyanovsk (Ulyanovskaya oblast)</option>
								<option value="KI" <?php echo $lotw_state_selected("KI"); ?>>Kirov (Kirovskaya oblast)</option>
								<option value="KO" <?php echo $lotw_state_selected("KO"); ?>>Republic of Komi</option>
								<option value="KP" <?php echo $lotw_state_selected("KP"); ?>>Komi-Permyatsky Autonomous Okrug - for contacts made before 2005-12-01</option>
								<option value="PM" <?php echo $lotw_state_selected("PM"); ?>>Permskiy kray (Perm Krai)</option>
								<option value="TA" <?php echo $lotw_state_selected("TA"); ?>>Republic of Tataria</option>
								<option value="MR" <?php echo $lotw_state_selected("MR"); ?>>Republic of Marij-El</option>
								<option value="MD" <?php echo $lotw_state_selected("MD"); ?>>Republic of Mordovia</option>
								<option value="UD" <?php echo $lotw_state_selected("UD"); ?>>Republic of Udmurtia</option>
								<option value="CU" <?php echo $lotw_state_selected("CU"); ?>>Republic of Chuvashia</option>
								<option value="KR" <?php echo $lotw_state_selected("KR"); ?>>Krasnodar (Krasnodarsky Kraj)</option>
								<option value="KC" <?php echo $lotw_state_selected("KC"); ?>>Republic of Karachaevo-Cherkessia</option>
								<option value="ST" <?php echo $lotw_state_selected("ST"); ?>>Stavropol' (Stavropolsky Kraj)</option>
								<option value="KM" <?php echo $lotw_state_selected("KM"); ?>>Republic of Kalmykia</option>
								<option value="SO" <?php echo $lotw_state_selected("SO"); ?>>Republic of Northern Ossetia</option>
								<option value="RO" <?php echo $lotw_state_selected("RO"); ?>>Rostov-on-Don (Rostovskaya oblast)</option>
								<option value="CN" <?php echo $lotw_state_selected("CN"); ?>>Republic Chechnya</option>
								<option value="IN" <?php echo $lotw_state_selected("IN"); ?>>Republic of Ingushetia</option>
								<option value="AO" <?php echo $lotw_state_selected("AO"); ?>>Astrakhan' (Astrakhanskaya oblast)</option>
								<option value="DA" <?php echo $lotw_state_selected("DA"); ?>>Republic of Daghestan</option>
								<option value="KB" <?php echo $lotw_state_selected("KB"); ?>>Republic of Kabardino-Balkaria</option>
								<option value="AD" <?php echo $lotw_state_selected("AD"); ?>>Republic of Adygeya</option>
							</select>
							<small id="StateHelp" class="form-text text-muted"><?php echo lang("station_location_state_hint"); ?></small>
						</div>
