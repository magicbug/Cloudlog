(function () {
    function fieldValue(id) {
        var el = document.getElementById(id);
        return el && el.value ? String(el.value).trim() : '';
    }

    function padSerial(value) {
        var digits = String(value || '').replace(/\D/g, '');
        if (!digits) {
            return '';
        }
        while (digits.length < 3) {
            digits = '0' + digits;
        }
        return digits;
    }

    function contestExchangeType() {
        var el = document.getElementById('exchangetype');
        return el ? String(el.value || 'None') : '';
    }

    function sentSerial() {
        return padSerial(fieldValue('exch_serial_s'));
    }

    function sentExchangeText() {
        return fieldValue('exch_sent').toUpperCase();
    }

    function sentGrid() {
        var grid = fieldValue('exch_gridsquare_s');
        if (!grid && typeof my_gridsquare !== 'undefined') {
            grid = String(my_gridsquare || '').trim();
        }
        return grid.toUpperCase();
    }

    function sentContestExchange() {
        var rst = fieldValue('rst_sent');
        var type = contestExchangeType();
        var parts = [];

        if (rst) {
            parts.push(rst);
        }

        if (type === 'Serial' || type === 'Serialexchange' || type === 'Serialgridsquare') {
            var serial = sentSerial();
            if (serial) {
                parts.push(serial);
            }
        }

        if (type === 'Exchange' || type === 'Serialexchange') {
            var sent = sentExchangeText();
            if (sent) {
                parts.push(sent);
            }
        }

        if (type === 'Gridsquare' || type === 'Serialgridsquare') {
            var grid = sentGrid();
            if (grid) {
                parts.push(grid);
            }
        }

        return parts.join(' ');
    }

    function UpdateMacros(macrotext) {
        var callField = document.getElementById('callsign') || document.getElementById('cockpitCallsign');
        var CALL = callField ? String(callField.value || '').toUpperCase() : '';
        var RSTS = fieldValue('rst_sent') || fieldValue('cockpitRstS');
        var EXCH = sentContestExchange();
        var SERIAL = sentSerial();
        var EXCHSENT = sentExchangeText();
        var GRID = sentGrid();
        var text = String(macrotext || '');
        var contestPage = contestExchangeType() !== '';
        var usesContestTokens = /\[(EXCH|SERIAL|EXCHSENT|GRID)\]/.test(text);
        var rstToken = (contestPage && !usesContestTokens) ? EXCH : RSTS;

        text = text.replace(/\[MYCALL\]/g, typeof my_call !== 'undefined' ? my_call : '');
        text = text.replace(/\[CALL\]/g, CALL);
        text = text.replace(/\[RSTS\]/g, rstToken);
        text = text.replace(/\[EXCH\]/g, EXCH);
        text = text.replace(/\[SERIAL\]/g, SERIAL);
        text = text.replace(/\[EXCHSENT\]/g, EXCHSENT);
        text = text.replace(/\[GRID\]/g, GRID);

        return text.replace(/\s+/g, ' ').trim();
    }

    window.UpdateMacros = UpdateMacros;
    window.cloudlogSentContestExchange = sentContestExchange;
})();
