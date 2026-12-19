<?php
if ($timeline_array) {
    $ci =& get_instance();
    $i = 1;

    // Aggregate unique 4-char Maidenhead gridsquares for the Leaflet grid map
    $grid_groups = [];
    foreach ($timeline_array as $line) {
        $raw_grid = strtoupper(trim((string) $line->gridsquare));
        if (strlen($raw_grid) >= 4 && preg_match('/^[A-R]{2}[0-9]{2}/', $raw_grid)) {
            $grid4 = substr($raw_grid, 0, 4);
            if (!isset($grid_groups[$grid4])) {
                $grid_groups[$grid4] = [
                    'grid' => $grid4,
                    'count' => 0,
                    'qsos' => 0,
                    'callsigns' => [],
                ];
            }
            $grid_groups[$grid4]['count']++;
            $grid_groups[$grid4]['qsos'] += (int) $line->count;
            if (!in_array($line->callsign, $grid_groups[$grid4]['callsigns'], true)) {
                $grid_groups[$grid4]['callsigns'][] = $line->callsign;
            }
        }
    }
    ksort($grid_groups);
    $grid_count = count($grid_groups);
?>
<div class="row g-3 align-items-stretch">
    <!-- Left Column: Interactive EME Grid Map -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="fas fa-map-marked-alt text-primary"></i>
                    <h2 class="h6 mb-0 fw-semibold">Grid Map</h2>
                    <span class="badge text-bg-secondary rounded-pill"><?php echo $grid_count; ?> <?php echo $grid_count === 1 ? 'grid' : 'grids'; ?></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="emeFitMapBtn" title="Fit map to all worked grids">
                        <i class="fas fa-compress-arrows-alt me-1"></i>Fit
                    </button>
                </div>
            </div>
            <div class="card-body p-0 position-relative overflow-hidden eme-grid-map-body">
                <div id="emeGridMap" class="map-leaflet eme-grid-map" style="height: 540px; min-height: 400px; width: 100%;"></div>
                <?php if ($grid_count === 0) { ?>
                    <div class="position-absolute top-50 start-50 translate-middle bg-body bg-opacity-75 border rounded px-3 py-2 small text-muted text-center" style="z-index: 500;">
                        No valid gridsquares logged for these EME initials.
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>

    <!-- Right Column: EME Initials Table -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h2 class="h6 mb-0 fw-semibold"><?php echo lang('statistics_emeinitials'); ?></h2>
                    <span class="badge text-bg-primary rounded-pill" id="emeVisibleCountBadge"><?php echo count($timeline_array); ?></span>
                    <span id="emeGridFilterBadge" class="badge text-bg-info d-none align-items-center gap-1" style="cursor: pointer;" title="Click to clear grid filter"></span>
                </div>
                <div style="min-width: 170px; max-width: 220px;">
                    <input type="search" id="emeTableSearch" class="form-control form-control-sm" placeholder="Filter callsign or grid..." aria-label="Filter EME initials">
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 540px; overflow-y: auto;">
                    <table id="emeInitialsTable" style="width:100%" class="table table-sm timelinetable table-bordered table-hover table-striped align-middle text-center mb-0">
                        <thead class="table-light sticky-top" style="z-index: 2;">
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col" class="text-start"><?php echo $ci->lang->line('gen_hamradio_callsign'); ?></th>
                                <th scope="col"><?php echo $ci->lang->line('statistics_first_qso'); ?></th>
                                <th scope="col"><?php echo $ci->lang->line('gen_hamradio_gridsquare'); ?></th>
                                <th scope="col"><?php echo $ci->lang->line('gen_hamradio_state'); ?></th>
                                <th scope="col"><?php echo $ci->lang->line('statistics_times_worked'); ?></th>
                                <th scope="col" style="width: 56px;">Alias</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($timeline_array as $line) {
                                $date_as_timestamp = strtotime($line->date);
                                $escaped_call = htmlspecialchars((string) $line->callsign, ENT_QUOTES, 'UTF-8');
                                $raw_grid = strtoupper(trim((string) $line->gridsquare));
                                $grid4 = (strlen($raw_grid) >= 4 && preg_match('/^[A-R]{2}[0-9]{2}/', $raw_grid)) ? substr($raw_grid, 0, 4) : '';
                                $alias_badges = '';
                                $search_tokens = strtolower($line->callsign . ' ' . $raw_grid . ' ' . $line->state);
                                if (!empty($line->aliases)) {
                                    $escaped_list = htmlspecialchars(implode(', ', $line->aliases), ENT_QUOTES, 'UTF-8');
                                    $alias_badges = ' <span class="badge text-bg-secondary ms-1" title="Includes QSOs from: ' . $escaped_list . '">+ ' . $escaped_list . '</span>';
                                    $search_tokens .= ' ' . strtolower(implode(' ', $line->aliases));
                                }
                            ?>
                                <tr class="eme-initial-row"
                                    data-grid4="<?php echo htmlspecialchars($grid4, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-search="<?php echo htmlspecialchars($search_tokens, ENT_QUOTES, 'UTF-8'); ?>">
                                    <td class="text-muted small"><?php echo $i++; ?></td>
                                    <td class="text-start fw-semibold">
                                        <?php if (!empty($line->qso_id)) { ?>
                                            <a id="edit_qso" class="text-decoration-none" href="javascript:displayQso(<?php echo (int) $line->qso_id; ?>)"><?php echo str_replace('0', '&Oslash;', $escaped_call); ?></a><?php echo $alias_badges; ?>
                                        <?php } else { ?>
                                            <?php echo str_replace('0', '&Oslash;', $escaped_call) . $alias_badges; ?>
                                        <?php } ?>
                                    </td>
                                    <td class="small text-nowrap"><?php echo date($custom_date_format, $date_as_timestamp); ?></td>
                                    <td class="font-monospace small">
                                        <?php if ($grid4 !== '') { ?>
                                            <a href="#" class="eme-grid-pan text-decoration-none" data-grid4="<?php echo htmlspecialchars($grid4, ENT_QUOTES, 'UTF-8'); ?>" title="Locate <?php echo htmlspecialchars($grid4, ENT_QUOTES, 'UTF-8'); ?> on map">
                                                <?php echo htmlspecialchars($raw_grid, ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                        <?php } else { ?>
                                            <?php echo htmlspecialchars($raw_grid, ENT_QUOTES, 'UTF-8'); ?>
                                        <?php } ?>
                                    </td>
                                    <td class="small"><?php echo htmlspecialchars((string) $line->state, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="fw-semibold"><?php echo (int) $line->count; ?></td>
                                    <td>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary py-0 px-2 eme-link-alias-btn"
                                                data-callsign="<?php echo $escaped_call; ?>"
                                                title="Link <?php echo $escaped_call; ?> as alias of another callsign">
                                            <i class="fas fa-link"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="emeGridMapData"><?php echo json_encode(array_values($grid_groups)); ?></script>
<?php
} else {
    echo '<div class="alert alert-info" role="alert">';
    echo '<h5 class="alert-heading">No EME Initials Found</h5>';
    echo '<p>You haven\'t worked any callsigns via EME (Earth-Moon-Earth) yet. EME Initials tracks the first time you work each station using moon bounce.</p>';
    echo '<p class="mb-0">Start logging your EME contacts to build your initials collection!</p>';
    echo '</div>';
}
