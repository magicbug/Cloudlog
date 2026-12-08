<?php
$prefill_alias = $prefill_alias ?? '';
$prefill_canonical = $prefill_canonical ?? '';
$prefill_note = $prefill_note ?? '';
$aliases = $aliases ?? [];
$eme_callsigns = $eme_callsigns ?? [];
?>

<?php if (!empty($update_oob_badge)) { ?>
<span id="emeAliasCountBadge" hx-swap-oob="true" class="badge text-bg-primary rounded-pill ms-1"><?php echo count($aliases); ?></span>
<?php } ?>

<?php if (!empty($alert_message)) { ?>
<div class="alert alert-<?php echo htmlspecialchars($alert_type ?? 'info', ENT_QUOTES, 'UTF-8'); ?> py-2 px-3 small mb-3" role="alert">
    <?php echo htmlspecialchars($alert_message, ENT_QUOTES, 'UTF-8'); ?>
</div>
<?php } ?>

<form id="emeAddAliasForm"
      hx-post="<?php echo site_url('emeinitials/add_alias'); ?>"
      hx-target="#emeAliasesModalBody"
      hx-swap="innerHTML"
      class="border rounded p-3 mb-4 bg-body-tertiary">
    <div class="row g-3">
        <div class="col-md-6">
            <label for="emeAliasInput" class="form-label small fw-semibold mb-1">
                <?php echo lang('statistics_eme_alias_callsign'); ?>
            </label>
            <input type="text"
                   id="emeAliasInput"
                   name="alias_callsign"
                   list="emeCallsignsDatalist"
                   class="form-control form-control-sm text-uppercase font-monospace"
                   placeholder="e.g. M0XYZ"
                   maxlength="32"
                   required
                   value="<?php echo htmlspecialchars($prefill_alias, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="form-text">Duplicate or secondary callsign to roll up.</div>
        </div>
        <div class="col-md-6">
            <label for="emeCanonicalInput" class="form-label small fw-semibold mb-1">
                <?php echo lang('statistics_eme_canonical_callsign'); ?>
            </label>
            <input type="text"
                   id="emeCanonicalInput"
                   name="canonical_callsign"
                   list="emeCallsignsDatalist"
                   class="form-control form-control-sm text-uppercase font-monospace"
                   placeholder="e.g. G9BF"
                   maxlength="32"
                   required
                   value="<?php echo htmlspecialchars($prefill_canonical, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="form-text">Primary callsign that counts as the initial.</div>
        </div>
    </div>

    <datalist id="emeCallsignsDatalist">
        <?php foreach ($eme_callsigns as $call) { ?>
            <option value="<?php echo htmlspecialchars($call, ENT_QUOTES, 'UTF-8'); ?>"></option>
        <?php } ?>
    </datalist>

    <div class="row g-2 align-items-end mt-2">
        <div class="col">
            <label for="emeAliasNoteInput" class="form-label small fw-semibold mb-1">
                <?php echo lang('statistics_eme_alias_note'); ?>
            </label>
            <input type="text"
                   id="emeAliasNoteInput"
                   name="note"
                   class="form-control form-control-sm"
                   placeholder="e.g. Former callsign, Contest call"
                   maxlength="255"
                   value="<?php echo htmlspecialchars($prefill_note, ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-sm btn-primary">
                <i class="fas fa-plus me-1"></i><?php echo lang('statistics_eme_add_alias'); ?>
            </button>
        </div>
    </div>
</form>

<h6 class="small text-uppercase text-muted fw-semibold mb-2"><?php echo lang('statistics_eme_active_aliases'); ?></h6>

<?php if (!empty($aliases)) { ?>
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col"><?php echo lang('statistics_eme_alias_callsign'); ?></th>
                    <th scope="col"><?php echo lang('statistics_eme_canonical_callsign'); ?></th>
                    <th scope="col"><?php echo lang('statistics_eme_alias_note'); ?></th>
                    <th scope="col" class="text-end" style="width: 90px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($aliases as $alias) { ?>
                    <tr>
                        <td class="font-monospace fw-semibold"><?php echo htmlspecialchars($alias->alias_callsign, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="font-monospace">
                            <i class="fas fa-arrow-right text-muted me-1 small"></i><?php echo htmlspecialchars($alias->canonical_callsign, ENT_QUOTES, 'UTF-8'); ?>
                        </td>
                        <td class="small text-muted"><?php echo !empty($alias->note) ? htmlspecialchars($alias->note, ENT_QUOTES, 'UTF-8') : '&mdash;'; ?></td>
                        <td class="text-end">
                            <button type="button"
                                    class="btn btn-sm btn-outline-danger py-0 px-2"
                                    hx-post="<?php echo site_url('emeinitials/delete_alias/' . (int) $alias->id); ?>"
                                    hx-target="#emeAliasesModalBody"
                                    hx-swap="innerHTML">
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
<?php } else { ?>
    <div class="text-muted small py-3 text-center border rounded">
        <?php echo lang('statistics_eme_no_aliases'); ?>
    </div>
<?php } ?>
