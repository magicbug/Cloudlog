<?php
if (!isset($station_state)) {
	$station_state = '';
}
$lotw_state_selected = static function ($code) use ($station_state) {
	return ((string) $station_state === (string) $code) ? ' selected' : '';
};
?>
						<div class="mb-3" id="aland_state">
							<label for="stateInput"><?php echo lang("station_location_state"); ?></label>
							<select class="form-select" name="station_state" id="StateHelp" aria-describedby="stationCntyInputHelp">
								<option value=""></option>
								<option value="001" <?php echo $lotw_state_selected("001"); ?>>Brändö</option>
								<option value="002" <?php echo $lotw_state_selected("002"); ?>>Eckerö</option>
								<option value="003" <?php echo $lotw_state_selected("003"); ?>>Finström</option>
								<option value="004" <?php echo $lotw_state_selected("004"); ?>>Föglö</option>
								<option value="005" <?php echo $lotw_state_selected("005"); ?>>Geta</option>
								<option value="006" <?php echo $lotw_state_selected("006"); ?>>Hammarland</option>
								<option value="007" <?php echo $lotw_state_selected("007"); ?>>Jomala</option>
								<option value="008" <?php echo $lotw_state_selected("008"); ?>>Kumlinge</option>
								<option value="009" <?php echo $lotw_state_selected("009"); ?>>Kökar</option>
								<option value="010" <?php echo $lotw_state_selected("010"); ?>>Lemland</option>
								<option value="011" <?php echo $lotw_state_selected("011"); ?>>Lumparland</option>
								<option value="012" <?php echo $lotw_state_selected("012"); ?>>Maarianhamina</option>
								<option value="013" <?php echo $lotw_state_selected("013"); ?>>Saltvik</option>
								<option value="014" <?php echo $lotw_state_selected("014"); ?>>Sottunga</option>
								<option value="015" <?php echo $lotw_state_selected("015"); ?>>Sund</option>
								<option value="016" <?php echo $lotw_state_selected("016"); ?>>Vårdö</option>
								<option value="051" <?php echo $lotw_state_selected("051"); ?>>Märket (Deleted)</option>
							</select>
							<small id="StateHelp" class="form-text text-muted"><?php echo lang("station_location_state_hint"); ?></small>
						</div>
