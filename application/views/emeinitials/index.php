<div class="container awards-page">
    <?php $this->load->view('awards/components/topbar', array(
        'title' => lang('statistics_emeinitials'),
        'subtitle' => 'Track first EME callsign initials by band and mode.',
        'icon' => 'fas fa-moon',
    )); ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="h5 mb-0">Filters</h2>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="openEmeAliasesBtn">
                <i class="fas fa-link me-1"></i><?php echo lang('statistics_eme_aliases'); ?>
                <span id="emeAliasCountBadge" class="badge text-bg-primary rounded-pill ms-1"><?php echo isset($alias_count) ? (int) $alias_count : 0; ?></span>
            </button>
        </div>
        <div class="card-body">
            <form id="emeFiltersForm"
                  class="form"
                  hx-post="<?php echo site_url('emeinitials/component_eme_results'); ?>"
                  hx-target="#emeResults"
                  hx-swap="innerHTML"
                  hx-trigger="change from:select, submit">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="band"><?php echo lang('gen_hamradio_band') ?></label>
                        <select id="band" name="band" class="form-select">
                            <option value="All"><?php echo lang('general_word_all') ?></option>
                            <?php foreach($worked_bands as $band) {
                                echo '<option value="' . $band . '">' . $band . '</option>' . "\n";
                            } ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="mode"><?php echo lang('gen_hamradio_mode') ?></label>
                        <select id="mode" name="mode" class="form-select">
                            <option value="All"><?php echo lang('general_word_all') ?></option>
                            <?php
                            foreach($modes->result() as $mode){
                                if ($mode->submode == null) {
                                    echo '<option value="' . $mode->mode . '">' . $mode->mode . '</option>' . "\n";
                                } else {
                                    echo '<option value="' . $mode->submode . '">' . $mode->submode . '</option>' . "\n";
                                }
                            }
                            ?>
                        </select>
                    </div>

                    <div class="col-md-4 d-flex justify-content-md-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="emeResetButton">Reset</button>
                        <button id="button1id" type="submit" class="btn btn-primary"><?php echo lang('filter_options_show') ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div id="emeResults"
         hx-post="<?php echo site_url('emeinitials/component_eme_results'); ?>"
         hx-target="this"
         hx-swap="innerHTML"
         hx-include="#emeFiltersForm"
         hx-trigger="load, emeAliasesChanged from:body"></div>
</div>

<div class="modal fade" id="emeAliasesModal" tabindex="-1" aria-labelledby="emeAliasesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="emeAliasesModalLabel">
                        <i class="fas fa-link me-2"></i><?php echo lang('statistics_eme_aliases'); ?>
                    </h5>
                    <div class="small text-muted"><?php echo lang('statistics_eme_aliases_help'); ?></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="emeAliasesModalBody">
                <div class="text-center py-4 text-muted">
                    <div class="spinner-border spinner-border-sm me-2" role="status"></div>Loading...
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const aliasesUrl = <?php echo json_encode(site_url('emeinitials/component_aliases')); ?>;

    function openEmeAliasesModal(prefillCallsign) {
        const modalEl = document.getElementById('emeAliasesModal');
        if (!modalEl) {
            return;
        }

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        const targetUrl = prefillCallsign
            ? aliasesUrl + '?alias=' + encodeURIComponent(prefillCallsign)
            : aliasesUrl;

        if (window.htmx) {
            htmx.ajax('GET', targetUrl, { target: '#emeAliasesModalBody', swap: 'innerHTML' });
        }
    }

    document.addEventListener('click', function (event) {
        if (event.target && event.target.id === 'emeResetButton') {
            const form = document.getElementById('emeFiltersForm');
            if (!form) {
                return;
            }

            form.reset();
            if (window.htmx) {
                htmx.trigger(form, 'submit');
            }
            return;
        }

        const openBtn = event.target.closest('#openEmeAliasesBtn');
        if (openBtn) {
            openEmeAliasesModal('');
            return;
        }

        const linkBtn = event.target.closest('.eme-link-alias-btn');
        if (linkBtn) {
            openEmeAliasesModal(linkBtn.getAttribute('data-callsign') || '');
        }
    });

    document.addEventListener('htmx:afterSwap', function (event) {
        if (event.detail && event.detail.target && event.detail.target.id === 'emeAliasesModalBody') {
            const aliasInput = document.getElementById('emeAliasInput');
            const canonicalInput = document.getElementById('emeCanonicalInput');
            if (aliasInput && aliasInput.value.trim() !== '' && canonicalInput) {
                canonicalInput.focus();
            } else if (aliasInput) {
                aliasInput.focus();
            }
        }
    });
})();
</script>
