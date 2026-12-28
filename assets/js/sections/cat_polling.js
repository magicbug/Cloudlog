let catRequestCounter = 0;
let lastProcessedCatRequest = 0;
let catSelectionContextVersion = 0;
let consecutiveCatPollFailures = 0;
let catPollTimer = null;
let lastSuccessfulCatUpdateAt = null;
let lockSatelliteFieldsToUserInput = false;

window.cloudlogLastCatData = null;
window.cloudlogLastCatRadioId = null;

const CAT_POLL_BASE_INTERVAL_MS = 3000;
const CAT_POLL_MAX_INTERVAL_MS = 15000;
const CAT_POLL_WARNING_THRESHOLD = 3;

const catPollingScriptEl = document.getElementById('catPollingJs');
const CAT_TIMEOUT_INTERVAL_SECONDS = catPollingScriptEl
    ? (parseInt(catPollingScriptEl.getAttribute('data-cat-timeout'), 10) || 1800)
    : 1800;

// Helper function to update a UI element with CAT data
const cat2UI = (ui, cat, allowEmpty = true, allowZero = true, callbackOnUpdate) => {
    if (
        cat == null ||
        (!allowEmpty && cat === '') ||
        (!allowZero && cat === '0')
    ) return;

    if (ui.data('catValue') != cat) {
        ui.val(cat).data('catValue', cat);
        if (typeof callbackOnUpdate === 'function') callbackOnUpdate(cat);
    }
};

// Update UI from CAT data
const updateFromCAT = (radioID) => {
    if (!radioID || radioID === '0' || radioID === 'undefined') return;

    const requestedRadioID = String(radioID);
    const requestId = ++catRequestCounter;
    const requestContextVersion = catSelectionContextVersion;

    $.ajax({
        url: `radio/json/${requestedRadioID}`,
        dataType: 'json',
        cache: false,
        success: (data) => {
            const currentSelectedRadioID = String($('select.radios option:selected').val() || '0');

            // Ignore stale CAT responses when radio selection changed or newer requests have already been applied.
            if (
                requestContextVersion !== catSelectionContextVersion ||
                currentSelectedRadioID !== requestedRadioID ||
                requestId < lastProcessedCatRequest
            ) {
                return;
            }

            lastProcessedCatRequest = requestId;

            if (data.error) {
                if (data.error === 'not_logged_in') {
                    handleLoginError();
                }
                handleCATPollFailure(requestedRadioID);
                return;
            }

            clearLoginError();
            handleCATPollSuccess();
            window.cloudlogLastCatData = data || null;
            window.cloudlogLastCatRadioId = requestedRadioID;
            updateUIWithCATData(data);
        },
        error: () => {
            handleCATPollFailure(requestedRadioID);
        }
    });
};

const getNextCATPollDelay = () => {
    if (consecutiveCatPollFailures <= 0) {
        return CAT_POLL_BASE_INTERVAL_MS;
    }

    return Math.min(
        CAT_POLL_MAX_INTERVAL_MS,
        CAT_POLL_BASE_INTERVAL_MS * Math.pow(2, consecutiveCatPollFailures - 1)
    );
};

const clearCATPollWarning = () => {
    $('.radio_poll_warning').remove();
};

const showCATPollWarning = () => {
    const secondsSinceSuccess = lastSuccessfulCatUpdateAt === null
        ? null
        : Math.max(0, Math.floor((Date.now() - lastSuccessfulCatUpdateAt) / 1000));

    let warningText = 'Live rig sync is temporarily unstable. Retrying automatically.';
    if (secondsSinceSuccess !== null) {
        warningText += ` Last successful update was ${secondsSinceSuccess} seconds ago.`;
    }

    if ($('.radio_poll_warning').length === 0) {
        $('#radio_status').prepend(
            `<div class="alert alert-warning radio_poll_warning" role="alert"><i class="fas fa-exclamation-triangle"></i> ${warningText}</div>`
        );
    } else {
        $('.radio_poll_warning').html(`<i class="fas fa-exclamation-triangle"></i> ${warningText}`);
    }
};

const handleCATPollSuccess = () => {
    consecutiveCatPollFailures = 0;
    lastSuccessfulCatUpdateAt = Date.now();
    clearCATPollWarning();
    scheduleNextCATPoll(CAT_POLL_BASE_INTERVAL_MS);
};

const handleCATPollFailure = (radioID) => {
    const currentSelectedRadioID = String($('select.radios option:selected').val() || '0');
    if (!radioID || currentSelectedRadioID !== String(radioID)) {
        return;
    }

    consecutiveCatPollFailures += 1;

    if (consecutiveCatPollFailures >= CAT_POLL_WARNING_THRESHOLD) {
        showCATPollWarning();
    }

    scheduleNextCATPoll(getNextCATPollDelay());
};

const scheduleNextCATPoll = (delayMs) => {
    if (catPollTimer !== null) {
        clearTimeout(catPollTimer);
    }

    catPollTimer = setTimeout(() => {
        pollSelectedRadio();
    }, delayMs);
};

const pollSelectedRadio = () => {
    if (document.hidden) {
        scheduleNextCATPoll(CAT_POLL_BASE_INTERVAL_MS);
        return;
    }
    const selectedRadioID = String($('select.radios option:selected').val() || '0');
    if (selectedRadioID !== '0') {
        updateFromCAT(selectedRadioID);
        return;
    }

    consecutiveCatPollFailures = 0;
    clearCATPollWarning();
    scheduleNextCATPoll(CAT_POLL_BASE_INTERVAL_MS);
};

// Handle login error display
const handleLoginError = () => {
    $(".radio_cat_state").remove();
    if ($('.radio_login_error').length === 0) {
        $('.qso_panel').prepend(
            '<div class="alert alert-danger radio_login_error" role="alert">' +
            '<i class="fas fa-broadcast-tower"></i> You\'re not logged in. ' +
            'Please <a href="' + base_url + '">login</a></div>'
        );
    }
};

// Clear login error
const clearLoginError = () => {
    $(".radio_login_error").remove();
};

// Update UI elements with CAT data
const updateUIWithCATData = (data) => {
    cat2UI($('#frequency'), data.frequency, false, true, (d) => {
        $("#band").val(frequencyToBand(d));
    });
    cat2UI($('#frequency_rx'), data.frequency_rx, false, true, (d) => {
        $("#band_rx").val(frequencyToBand(d));
    });
    cat2UI($('.mode'), data.mode, false, false, () => {
        setRst($(".mode").val());
        if (data.mode === 'CW') {
            $('#winkey').show();
        } else {
            $('#winkey').hide();
        }
    });
    if (!lockSatelliteFieldsToUserInput) {
        const satNameFromCat = String(data.satname || '').trim();
        const satModeFromCat = String(data.satmode || '').trim();
        const propModeFromCat = String(data.prop_mode || '').trim();

        if (satNameFromCat === '') {
            $('#sat_name').val('').removeData('catValue');
        } else {
            cat2UI($('#sat_name'), satNameFromCat, false, false);
        }

        if (satModeFromCat === '') {
            $('#sat_mode').val('').removeData('catValue');
        } else {
            cat2UI($('#sat_mode'), satModeFromCat, false, false);
        }

        if (propModeFromCat === '') {
            const currentPropMode = String($('#selectPropagation').val() || '').trim().toUpperCase();
            if (currentPropMode === 'SAT') {
                $('#selectPropagation').val('').removeData('catValue');
            }
        } else {
            cat2UI($('#selectPropagation'), propModeFromCat, false, false);
        }
    }
    cat2UI($('#transmit_power'), data.power, false, false);

    handleCATTimeout(data);
};

// Handle CAT timeout
const handleCATTimeout = (data) => {
    const minutes = Math.floor(CAT_TIMEOUT_INTERVAL_SECONDS / 60);

    if (data.updated_minutes_ago > minutes) {
        $(".radio_cat_state").remove();
        const errorText = `Radio connection timed-out: ${$('select.radios option:selected').text()} data is ${data.updated_minutes_ago} minutes old.`;
        if ($('.radio_timeout_error').length === 0) {
            $('#radio_status').prepend(
                `<div class="alert alert-danger radio_timeout_error" role="alert"><i class="fas fa-broadcast-tower"></i> ${errorText}</div>`
            );
        } else {
            $('.radio_timeout_error').html(errorText);
        }
    } else {
        $(".radio_timeout_error").remove();
        updateCATStatusDisplay(data);
    }
};

// Update the status display
const updateCATStatusDisplay = (data) => {
    let text = `<i class="fas fa-broadcast-tower"></i><span style="margin-left:10px;"></span><b>TX:</b> ${(Math.round(parseInt(data.frequency) / 100) / 10000).toFixed(4)} MHz`;
    if (data.mode) text += `<span style="margin-left:10px"></span>${data.mode}`;
    if (data.power && data.power !== 0) text += `<span style="margin-left:10px"></span>${data.power} W`;

    let ptext = '';
    if (data.prop_mode) {
        ptext = data.prop_mode;
        if (data.prop_mode === 'SAT') ptext += ` ${data.satname}`;
    }
    if (data.frequency_rx && data.frequency_rx !== 0) {
        ptext += `<span style="margin-left:10px"></span><b>RX:</b> ${(Math.round(parseInt(data.frequency_rx) / 1000) / 1000).toFixed(3)} MHz`;
    }
    if (ptext) text += `<span style="margin-left:10px"></span>(${ptext})`;

    if (!$('#radio_cat_state').length) {
        $('#radio_status').prepend(
            `<div aria-hidden="true"><div id="radio_cat_state" class="alert alert-success radio_cat_state" role="alert">${text}</div></div>`
        );
    } else {
        $('#radio_cat_state').html(text);
    }
};

// Reset UI when no radio is selected
const resetUI = () => {
    lockSatelliteFieldsToUserInput = false;
    window.cloudlogLastCatData = null;
    window.cloudlogLastCatRadioId = null;
    $("#sat_name, #sat_mode, #frequency, #frequency_rx, #band_rx").val("");
    $("#selectPropagation").val($("#selectPropagation option:first").val());
    $('#frequency, #frequency_rx, #sat_name, #sat_mode, #transmit_power, #selectPropagation, #mode').removeData('catValue');
    $(".radio_timeout_error").remove();
    clearCATPollWarning();
};

// Event listeners
$(document).ready(() => {
    let isSubmitting = false;
    const qsoForm = document.getElementById('qso_input');
    if (qsoForm) {
        qsoForm.addEventListener('submit', function(e) {
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            isSubmitting = true;
        });
    }

    scheduleNextCATPoll(CAT_POLL_BASE_INTERVAL_MS);

    $('#sat_name, #sat_mode, #selectPropagation').on('input change', function() {
        const satName = String($('#sat_name').val() || '').trim();
        const satMode = String($('#sat_mode').val() || '').trim();
        const propMode = String($('#selectPropagation').val() || '').trim().toUpperCase();
        lockSatelliteFieldsToUserInput = satName !== '' || satMode !== '' || propMode !== '';
    });

    // Trigger updateFromCAT when any <select> with class 'radios' changes
    $('.radios').on('change', function() {
        catSelectionContextVersion++;
        consecutiveCatPollFailures = 0;
        clearCATPollWarning();
        lockSatelliteFieldsToUserInput = false;
        const selectedRadioID = $(this).val();
        if (selectedRadioID === '0') {
            resetUI();
            scheduleNextCATPoll(CAT_POLL_BASE_INTERVAL_MS);
        } else {
            updateFromCAT(selectedRadioID);
        }
    });
});
