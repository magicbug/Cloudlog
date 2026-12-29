var RECENT_SEARCHES_KEY = 'cloudlog.recentSearches';
var MAX_RECENT_SEARCHES = 8;

function preventEvent(eventObj) {
    if (eventObj && typeof eventObj.preventDefault === 'function') {
        eventObj.preventDefault();
        return;
    }

    if (typeof window !== 'undefined' && window.event) {
        window.event.preventDefault();
    }
}

function normalizeSearchInput(value) {
    return String(value || '').trim().toUpperCase();
}

function isExactMatchEnabled() {
    return $('#exact_match').length > 0 && $('#exact_match').is(':checked');
}

function buildSearchResultUrl(callsign, exactMatch) {
    var baseEndpoint = (window.cloudlogSearchConfig && window.cloudlogSearchConfig.searchResultUrl)
        ? window.cloudlogSearchConfig.searchResultUrl
        : (base_url + 'index.php/logbook/search_result');
    var url = baseEndpoint + '?callsign=' + encodeURIComponent(callsign.replace(/Ø/g, '0'));
    if (exactMatch) {
        url += '&exact=1';
    }
    return url;
}

function updateSearchUrl(callsign, exactMatch) {
    if (!window.history || typeof window.history.replaceState !== 'function') {
        return;
    }

    var searchUrl = base_url + 'index.php/search';
    if (callsign !== '') {
        searchUrl += '?callsign=' + encodeURIComponent(callsign);
        if (exactMatch) {
            searchUrl += '&exact=1';
        }
    }
    window.history.replaceState({}, document.title, searchUrl);
}

function getRecentSearches() {
    try {
        var parsed = JSON.parse(localStorage.getItem(RECENT_SEARCHES_KEY) || '[]');
        if (!Array.isArray(parsed)) {
            return [];
        }
        return parsed;
    } catch (e) {
        return [];
    }
}

function setRecentSearches(items) {
    localStorage.setItem(RECENT_SEARCHES_KEY, JSON.stringify(items));
}

function rememberSearch(callsign, exactMatch) {
    var normalizedCallsign = normalizeSearchInput(callsign);
    if (normalizedCallsign === '') {
        return;
    }

    var recent = getRecentSearches();
    var entryKey = normalizedCallsign + '|' + (exactMatch ? '1' : '0');
    var filtered = recent.filter(function(item) {
        return item.key !== entryKey;
    });

    filtered.unshift({
        key: entryKey,
        callsign: normalizedCallsign,
        exact: exactMatch
    });

    setRecentSearches(filtered.slice(0, MAX_RECENT_SEARCHES));
    renderRecentSearches();
}

function renderRecentSearches() {
    var wrapper = $('#recent_searches_wrapper');
    var container = $('#recent_searches');

    if (wrapper.length === 0 || container.length === 0) {
        return;
    }

    var recent = getRecentSearches();
    if (recent.length === 0) {
        wrapper.hide();
        container.empty();
        return;
    }

    wrapper.show();
    container.empty();

    recent.forEach(function(item) {
        var label = item.callsign + (item.exact ? ' (exact)' : '');
        var chip = $('<button type="button" class="btn btn-sm btn-outline-secondary me-1 mb-1"></button>')
            .text(label)
            .attr('data-callsign', item.callsign)
            .attr('data-exact', item.exact ? '1' : '0');
        container.append(chip);
    });
}

function initSearchResultsDataTable() {
    var table = $('#partial_view table.contacttable, #partial_view #search-results-table').first();
    if (table.length === 0) {
        return;
    }

    if (!$.fn.DataTable) {
        return;
    }

    try {
        table.DataTable({
            destroy: true,
            paging: true,
            pageLength: 25,
            lengthChange: true,
            info: true,
            responsive: false,
            ordering: true,
            order: [],
            scrollX: true,
            searching: false,
            language: {
                url: getDataTablesLanguageUrl(),
            }
        });
    } catch (error) {
        console.error('Search results DataTable failed to initialize:', error);
    }
}

function loadSearchResult(callsign, syncUrl) {
    var normalizedCallsign = normalizeSearchInput(callsign);
    var exactMatch = isExactMatchEnabled();

    $('#results_mode').text(exactMatch ? 'Exact match' : 'Partial match');

    if (normalizedCallsign === '') {
        $('#partial_view').empty();
        $('#results_count').text('0 QSOs');
        $('#results_card').hide();
        if (syncUrl) {
            updateSearchUrl('', exactMatch);
        }
        return;
    }

    if (!exactMatch && normalizedCallsign.length < 2) {
        $('#partial_view').html('<div class="alert alert-warning mt-2">Please enter at least 2 characters, or enable exact callsign match.</div>');
        $('#results_count').text('0 QSOs');
        $('#results_card').show();
        if (syncUrl) {
            updateSearchUrl(normalizedCallsign, exactMatch);
        }
        return;
    }

    $('#callsign').val(normalizedCallsign);
    $('#results_card').show();
    $('#results_count').text('Searching...');
    $('#partial_view').html('<div class="p-3 text-muted">Searching...</div>');
    $('#partial_view').load(buildSearchResultUrl(normalizedCallsign, exactMatch), function() {
        $('[data-bs-toggle="tooltip"]').tooltip();

        initSearchResultsDataTable();

        var rows = $('#partial_view tbody tr').length;
        $('#results_count').text(rows + ' QSO' + (rows === 1 ? '' : 's'));
    });

    rememberSearch(normalizedCallsign, exactMatch);

    if (syncUrl) {
        updateSearchUrl(normalizedCallsign, exactMatch);
    }
}

function findduplicates(eventObj) {
    preventEvent(eventObj);
    $('#partial_view').load(base_url + "index.php/logbook/search_duplicates/" + $("#station_id").val(), function() {
        $('.qsolist').DataTable({
            "pageLength": 25,
            responsive: false,
            ordering: false,
            "scrollY": "500px",
            "scrollCollapse": true,
            "paging": false,
            "scrollX": true,
            "language": {
                url: getDataTablesLanguageUrl(),
            },
            dom: 'Bfrtip',
            buttons: [
                'csv'
            ]
        });
        if (isDarkModeTheme()) {
            $(".buttons-csv").css("color", "white");
        }
    });
}

function findlotwunconfirmed(eventObj) {
    preventEvent(eventObj);
    $('#partial_view').load(base_url + "index.php/logbook/search_lotw_unconfirmed/" + $("#station_id").val(), function() {
        $('.qsolist').DataTable({
            "pageLength": 25,
            responsive: false,
            ordering: false,
            "scrollY": "500px",
            "scrollCollapse": true,
            "paging": false,
            "scrollX": true,
            "language": {
                url: getDataTablesLanguageUrl(),
            },
            dom: 'Bfrtip',
            buttons: [
                'csv'
            ]
        });
        if (isDarkModeTheme()) {
            $(".buttons-csv").css("color", "white");
        }
    });
}

function findincorrectcqzones(eventObj) {
    preventEvent(eventObj);
    $('#partial_view').load(base_url + "index.php/logbook/search_incorrect_cq_zones/" + $("#station_id").val(), function() {
        $('.qsolist').DataTable({
            "pageLength": 25,
            responsive: false,
            ordering: false,
            "scrollY": "500px",
            "scrollCollapse": true,
            "paging": false,
            "scrollX": true,
            "language": {
                url: getDataTablesLanguageUrl(),
            },
            dom: 'Bfrtip',
            buttons: [
                'csv'
            ]
        });
        if (isDarkModeTheme()) {
            $(".buttons-csv").css("color", "white");
        }
    });
}

function searchButtonPress(eventObj) {
    preventEvent(eventObj);
    loadSearchResult($('#callsign').val(), true);
}

function initCloudlogSearchPage() {
    if ($('#callsign').length) {
        renderRecentSearches();

        $('#search_box').off('submit.clSearch').on('submit.clSearch', function(e) {
            searchButtonPress(e);
        });

        $('#recent_searches').off('click.clSearch').on('click.clSearch', 'button[data-callsign]', function() {
            var callsign = $(this).attr('data-callsign') || '';
            var exact = $(this).attr('data-exact') === '1';

            $('#callsign').val(callsign);
            if ($('#exact_match').length) {
                $('#exact_match').prop('checked', exact);
            }
            loadSearchResult(callsign, true);
        });

        $('#exact_match').off('change.clSearch').on('change.clSearch', function() {
            var currentCallsign = normalizeSearchInput($('#callsign').val());
            if (currentCallsign !== '') {
                loadSearchResult(currentCallsign, true);
            }
        });

        var initialSearch = normalizeSearchInput($('#callsign').val());
        if (initialSearch !== '') {
            loadSearchResult(initialSearch, false);
        }
    }
}

$(document).ready(function() {
    initCloudlogSearchPage();
    document.body.addEventListener('htmx:afterSwap', function(e) {
        if (e.detail && e.detail.target && e.detail.target.id === 'searchPageWrap') {
            initCloudlogSearchPage();
        }
    });
});
