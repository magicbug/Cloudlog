<?php
if (!isset($station_state)) {
	$station_state = '';
}
$lotw_state_selected = static function ($code) use ($station_state) {
	return ((string) $station_state === (string) $code) ? ' selected' : '';
};
?>
						<div class="mb-3" id="australia_state">
							<label for="stateInput"><?php echo lang("station_location_state"); ?></label>
							<select class="form-select" name="station_state" id="StateHelp" aria-describedby="stationCntyInputHelp">
								<option value=""></option>
								<option value="ACT" <?php echo $lotw_state_selected("ACT"); ?>>Australian Capital Territory</option>
								<option value="NSW" <?php echo $lotw_state_selected("NSW"); ?>>New South Wales</option>
								<option value="VIC" <?php echo $lotw_state_selected("VIC"); ?>>Victoria</option>
								<option value="QLD" <?php echo $lotw_state_selected("QLD"); ?>>Queensland</option>
								<option value="SA" <?php echo $lotw_state_selected("SA"); ?>>South Australia</option>
								<option value="WA" <?php echo $lotw_state_selected("WA"); ?>>Western Australia</option>
								<option value="TAS" <?php echo $lotw_state_selected("TAS"); ?>>Tasmania</option>
								<option value="NT" <?php echo $lotw_state_selected("NT"); ?>>Northern Territory</option>
							</select>
							<small id="StateHelp" class="form-text text-muted"><?php echo lang("station_location_state_hint"); ?></small>
						</div>
