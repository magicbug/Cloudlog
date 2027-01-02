function refreshQsoDrawerAndDashboard(id) {
    if (typeof isQsoDrawerOpen === 'function' && isQsoDrawerOpen() && typeof getActiveQsoDrawerId === 'function' && getActiveQsoDrawerId() === parseInt(id, 10)) {
        displayQso(id);
    }
    var dashboardLogbookEl = document.getElementById('logbook_display_component');
    if (typeof htmx !== 'undefined' && dashboardLogbookEl && dashboardLogbookEl.getAttribute('hx-get')) {
        htmx.ajax('GET', dashboardLogbookEl.getAttribute('hx-get'), { target: '#logbook_display_component' });
    }
}

function qsl_rcvd(id, method) {
    $(".ld-ext-right-r-"+method).addClass('running');
    $(".ld-ext-right-r-"+method).prop('disabled', true);
    $.ajax({
        url: base_url + 'index.php/qso/qsl_rcvd_ajax',
        type: 'post',
        data: {'id': id,
            'method': method
        },
        success: function(data) {
            $(".ld-ext-right-r-"+method).removeClass('running');
            $(".ld-ext-right-r-"+method).prop('disabled', false);
            if (data.message == 'OK') {
                $("#qsl_" + id).find("span:eq(1)").attr('class', 'qsl-green'); // Paints arrow green
                $(".qsl_rcvd_" + id).remove(); // removes choice from menu
                if (typeof window.cloudlogToast === 'function') {
                    window.cloudlogToast('Paper QSL marked received', 'success');
                }
                refreshQsoDrawerAndDashboard(id);
            }
            else {
                $(".bootstrap-dialog-message").append('<div class="alert alert-danger"><a href="#" class="close" data-dismiss="alert" aria-label="close">&times;</a>You are not allowed to update QSL status!</div>');
            }
        }
    });
}

function qsl_sent(id, method) {
    $.ajax({
        url: base_url + 'index.php/qso/qsl_sent_ajax',
        type: 'post',
        data: {'id': id,
            'method': method
        },
        success: function(data) {
            if (data.message == 'OK') {
                $("#qsl_" + id).find("span:eq(0)").attr('class', 'qsl-green'); // Paints arrow green
                $(".qsl_sent_" + id).remove(); // removes choice from menu
            }
            else {
                $(".bootstrap-dialog-message").append('<div class="alert alert-danger"><a href="#" class="close" data-dismiss="alert" aria-label="close">&times;</a>You are not allowed to update QSL status!</div>');
            }
        }
    });
}

// Function: qsl_requested
// Marks QSL card requested against the QSO.
function qsl_requested(id, method) {
    $(".ld-ext-right-t-"+method).addClass('running');
    $(".ld-ext-right-t-"+method).prop('disabled', true);
    $.ajax({
        url: base_url + 'index.php/qso/qsl_requested_ajax',
        type: 'post',
        data: {'id': id,
            'method': method
        },
        success: function(data) {
            $(".ld-ext-right-t-"+method).removeClass('running');
            $(".ld-ext-right-t-"+method).prop('disabled', false);
            if (data.message == 'OK') {
                $("#qsl_" + id).find("span:eq(0)").attr('class', 'qsl-yellow'); // Paints arrow yellow
                if (typeof window.cloudlogToast === 'function') {
                    window.cloudlogToast('Paper QSL marked requested', 'info');
                }
                refreshQsoDrawerAndDashboard(id);
            }
            else {
                $(".bootstrap-dialog-message").append('<div class="alert alert-danger"><a href="#" class="close" data-dismiss="alert" aria-label="close">&times;</a>You are not allowed to update QSL status!</div>');
            }
        }
    });
}

// Function: qsl_ignore
// Marks QSL card ignore against the QSO.
function qsl_ignore(id, method) {
    $(".ld-ext-right-ignore").addClass('running');
    $(".ld-ext-right-ignore").prop('disabled', true);
    $.ajax({
        url: base_url + 'index.php/qso/qsl_ignore_ajax',
        type: 'post',
        data: {'id': id,
            'method': method
        },
        success: function(data) {
            $(".ld-ext-right-ignore").removeClass('running');
            $(".ld-ext-right-ignore").prop('disabled', false);
            if (data.message == 'OK') {
                $("#qsl_" + id).find("span:eq(0)").attr('class', 'qsl-grey'); // Paints arrow grey
                if (typeof window.cloudlogToast === 'function') {
                    window.cloudlogToast('Paper QSL marked not required', 'info');
                }
                refreshQsoDrawerAndDashboard(id);
            }
            else {
                $(".bootstrap-dialog-message").append('<div class="alert alert-danger"><a href="#" class="close" data-dismiss="alert" aria-label="close">&times;</a>You are not allowed to update QSL status!</div>');
            }
        }
    });
}

function qso_delete(id, call) {
    BootstrapDialog.confirm({
        title: lang_general_word_danger,
        message: lang_qso_delete_warning + call + '?' ,
        type: BootstrapDialog.TYPE_DANGER,
        closable: true,
        draggable: true,
        btnOKClass: 'btn-danger',
        callback: function(result) {
            if(result) {
                $(".edit-dialog").modal('hide');
                $(".qso-dialog").modal('hide');
                if (typeof closeQsoDrawer === 'function') {
                    closeQsoDrawer();
                }
                $.ajax({
                    url: base_url + 'index.php/qso/delete_ajax',
                    type: 'post',
                    data: {'id': id
                    },
                    success: function(data) {
                        $(".alert").remove();
                        $(".bootstrap-dialog-message").prepend('<div class="alert alert-danger"><a href="#" class="close" data-dismiss="alert" aria-label="close">&times;</a>The contact with ' + call + ' has been deleted!</div>');
                        $("#qso_" + id).remove(); // removes qso from table in dialog
                        if (typeof window.cloudlogToast === 'function') {
                            window.cloudlogToast('Deleted QSO with ' + call, 'warning');
                        }
                    }
                });
            }
        }
    });
}

function restoreQsoActionsMenus() {
    $('.menuOnBody').remove();
    $('.menuOnResultTab').each(function () {
        this.style.removeProperty('display');
    });
}

function qso_edit(id) {
    loadSelectizeAssets(function() {
        $.ajax({
            url: base_url + 'index.php/qso/edit_ajax',
            type: 'post',
            data: {'id': id
            },
        success: function(html) {
            // Hide cloned action menus so they do not sit above the dialog/drawer
            $('.menuOnBody').remove();

            var initEditForm = function(scope) {
                    var $scope = $(scope);
                    var state = $scope.find("#input_usa_state_edit option:selected").text();
                    if (state != "") {
                        $scope.find("#stationCntyInputEdit").prop('disabled', false);
                        selectize_usa_county();
                    }

                    $scope.find('#input_usa_state_edit').change(function(){
                        var state = $scope.find("#input_usa_state_edit option:selected").text();
                        if (state != "") {
                            $scope.find("#stationCntyInputEdit").prop('disabled', false);

                            selectize_usa_county();

                        } else {
                            $scope.find("#stationCntyInputEdit").prop('disabled', true);
                            $scope.find("#stationCntyInputEdit").val("");
                        }
                    });

                    // Add callsign change handler to update DXCC/location info
                    $scope.find('#callsign').on('change blur', function() {
                        var callsignValue = $(this).val();
                        if (callsignValue.length >= 3) {
                            var find_callsign = callsignValue.toUpperCase();
                            find_callsign = find_callsign.replace(/\//g, "-");
                            find_callsign = find_callsign.replace('Ø', '0');

                            var qsoDate = $scope.find('#time_on').val() || '';
                            var dateQuery = qsoDate ? ('?qso_date=' + encodeURIComponent(qsoDate)) : '';
                            $.getJSON(base_url + 'index.php/logbook/json/' + find_callsign + '/0/0/0/' + $scope.find('#stationProfile').val() + dateQuery, function(result) {
                                if (result.dxcc && result.dxcc.entity !== undefined && result.dxcc.entity !== 'Not Found') {
                                    // Update country field
                                    $scope.find('#country').val(result.dxcc.entity);
                                    
                                    // Update DXCC ID
                                    if (result.dxcc.adif !== undefined) {
                                        $scope.find('#dxcc_id').val(result.dxcc.adif);
                                    }
                                    
                                    // Update CQ Zone
                                    if (result.dxcc.cqz !== undefined) {
                                        $scope.find('#cqz').val(result.dxcc.cqz);
                                    }
                                    
                                    // Update ITU Zone
                                    if (result.dxcc.ituz !== undefined) {
                                        $scope.find('#ituz').val(result.dxcc.ituz);
                                    }
                                    
                                    // Update continent
                                    if (result.dxcc.cont !== undefined) {
                                        $scope.find('#continent').val(result.dxcc.cont);
                                    }
                                    
                                    // Update state if available
                                    if (result.callsign_state && $scope.find('#input_usa_state_edit').val() == "") {
                                        $scope.find('#input_usa_state_edit').val(result.callsign_state).trigger('change');
                                    }
                                }
                            });
                        }
                    });

                    $scope.find('#locator').change(function(){
                        if ($(this).val().length >= 4) {
                            $.ajax({
                               url: base_url + 'index.php/logbook/searchbearing',
                               type: 'post',
                               data: {
                                  grid: $(this).val(),
                                  stationProfile: $scope.find('#stationProfile').val()
                               },
                               success: function(data) {
                                  $scope.find('#locator_info').html(data).fadeIn("slow");
                               },
                               error: function() {
                                  $scope.find('#locator_info').text("Error loading bearing!").fadeIn("slow");
                               },
                            });
                            $.ajax({
                               url: base_url + 'index.php/logbook/searchdistance',
                               type: 'post',
                               data: {
                                  grid: $(this).val(),
                                  stationProfile: $scope.find('#stationProfile').val()
                               },
                               success: function(data) {
                                  var distEl = $scope.find('#distance')[0];
                                  if (distEl) distEl.value = data;
                               },
                               error: function() {
                                  var distEl = $scope.find('#distance')[0];
                                  if (distEl) distEl.value = null;
                               },
                            });
                        }
                    });

                    $scope.find('#sota_ref_edit').selectize({
                        maxItems: 1,
                        closeAfterSelect: true,
                        createOnBlur: true,
                        selectOnTab: true,
                        loadThrottle: 250,
                        valueField: 'name',
                        labelField: 'name',
                        searchField: 'name',
                        options: [],
                        create: true,
                        load: function(query, callback) {
                            if (!query || query.length < 3) return callback();  // Only trigger if 3 or more characters are entered
                            $.ajax({
                                url: base_url+'index.php/qso/get_sota',
                                type: 'GET',
                                dataType: 'json',
                                data: {
                                    query: query,
                                },
                                error: function() {
                                    callback();
                                },
                                success: function(res) {
                                    callback(res);
                                }
                            });
                        }
                    });

                    $('#wwff_ref_edit').selectize({
                        maxItems: 1,
                        closeAfterSelect: true,
                        createOnBlur: true,
                        selectOnTab: true,
                        loadThrottle: 250,
                        valueField: 'name',
                        labelField: 'name',
                        searchField: 'name',
                        options: [],
                        create: true,
                        load: function(query, callback) {
                            if (!query || query.length < 3) return callback();  // Only trigger if 3 or more characters are entered
                            $.ajax({
                                url: base_url+'index.php/qso/get_wwff',
                                type: 'GET',
                                dataType: 'json',
                                data: {
                                    query: query,
                                },
                                error: function() {
                                    callback();
                                },
                                success: function(res) {
                                    callback(res);
                                }
                            });
                        }
                    });

                    $('#pota_ref_edit').selectize({
                        maxItems: null,
                        closeAfterSelect: true,
                        createOnBlur: true,
                        selectOnTab: true,
                        loadThrottle: 250,
                        valueField: 'name',
                        labelField: 'name',
                        searchField: 'name',
                        options: [],
                        create: true,
                        load: function(query, callback) {
                            if (!query || query.length < 3) return callback();  // Only trigger if 3 or more characters are entered
                            $.ajax({
                                url: base_url+'index.php/qso/get_pota',
                                type: 'GET',
                                dataType: 'json',
                                data: {
                                    query: query,
                                },
                                error: function() {
                                    callback();
                                },
                                success: function(res) {
                                    callback(res);
                                }
                            });
                        }
                    });

                    $('#darc_dok_edit').selectize({
                        maxItems: 1,
                        closeAfterSelect: true,
                        loadThrottle: 250,
                        valueField: 'name',
                        labelField: 'name',
                        searchField: 'name',
                        options: [],
                        create: true,
                        load: function(query, callback) {
                            if (!query) return callback();  // Only trigger if 3 or more characters are entered
                            $.ajax({
                                url: base_url+'index.php/qso/get_dok',
                                type: 'GET',
                                dataType: 'json',
                                data: {
                                    query: query,
                                },
                                error: function() {
                                    callback();
                                },
                                success: function(res) {
                                    callback(res);
                                }
                            });
                        }
                    });

                    // Populate satellite names datalist for edit dialog
                    $.getJSON(base_url+"assets/json/satellite_data.json?v=" + Date.now(), function( data ) {
                        var items = [];
                        $.each( data, function( key, val ) {
                            items.push('<option value="' + key + '">' + key + '</option>');
                        });
                        $('.satellite_names_list_edit').append(items.join( "" ));
                    });

                    // Handle satellite name change in edit dialog
                    var selected_sat_edit;
                    $('#sat_name_edit').on('input', function(){
                        var optionslist = $('.satellite_names_list_edit')[0].options;
                        var value = $(this).val();
                        for (var x=0; x<optionslist.length; x++){
                            if (optionslist[x].value === value) {
                                $("#sat_mode_edit").val("");
                                $('.satellite_modes_list_edit').find('option').remove().end();
                                selected_sat_edit = value;
                                
                                // Get satellite modes from JSON
                                $.getJSON( base_url+"assets/json/satellite_data.json?v=" + Date.now(), function( data ) {
                                    var sat_modes = [];
                                    $.each( data, function( key, val ) {
                                        if (key == value) {
                                            $.each( val.Modes, function( key1, val2 ) {
                                                sat_modes.push('<option value="' + key1 + '">' + key1 + '</option>');
                                            });
                                        }
                                    });
                                    $('.satellite_modes_list_edit').append(sat_modes.join( "" ));
                                });
                                break;
                            }
                        }
                    });

                    // Handle satellite mode change in edit dialog to update frequencies and modes
                    $('#sat_mode_edit').on('input', function(){
                        var optionslist = $('.satellite_modes_list_edit')[0].options;
                        var value = $(this).val();
                        for (var x=0; x<optionslist.length; x++){
                            if (optionslist[x].value === value) {
                                var selected_sat_mode_edit = value;
                                
                                // Get satellite data from JSON
                                $.getJSON( base_url+"assets/json/satellite_data.json?v=" + Date.now(), function( data ) {
                                    $.each( data, function( key, val ) {
                                        if (key == selected_sat_edit) {
                                            $.each( val.Modes, function( key1, val2 ) {
                                                if(key1 == selected_sat_mode_edit) {
                                                    // Update mode - handle inverting transponders
                                                    if ( (val2[0].Downlink_Mode == "LSB" && val2[0].Uplink_Mode == "USB") || 
                                                         (val2[0].Downlink_Mode == "USB" && val2[0].Uplink_Mode == "LSB") ) {
                                                        $("#mode").val("SSB");
                                                    } else {
                                                        $("#mode").val(val2[0].Uplink_Mode);
                                                    }
                                                    
                                                    // Update bands based on frequencies
                                                    $("#band").val(frequencyToBand(val2[0].Uplink_Freq));
                                                    $("#band_rx").val(frequencyToBand(val2[0].Downlink_Freq));
                                                    
                                                    // Update frequencies
                                                    $("#freq").val(val2[0].Uplink_Freq);
                                                    $("#freqrx").val(val2[0].Downlink_Freq);
                                                    
                                                    // Update propagation mode to SAT
                                                    $("#prop_mode").val('SAT');
                                                }
                                            });
                                        }
                                    });
                                });
                                break;
                            }
                        }
                    });

                    // [eQSL default msg] change value (for qso edit page) //
                    $scope.find('#stationProfile').change(function() {
                        qso_set_eqsl_qslmsg($scope.find('#stationProfile').val(), false, scope);
                    });
                    $scope.find('.qso_eqsl_qslmsg_update').off('click').on('click', function() {
                        qso_set_eqsl_qslmsg($scope.find('#stationProfile').val(), true, scope);
                        $scope.find('#charsLeft').text(" ");
                    });
                    $scope.find('#qslmsg').keyup(function(event) {
                        calcRemainingChars(event, scope);
                    });
            };

            if (typeof window.openQsoDrawerEdit === 'function' && window.openQsoDrawerEdit(id, html, initEditForm)) {
                return;
            }

            var $parsed = $('<div>').html(html);
            var editCall = $.trim($parsed.find('.qso-edit-wrap').attr('data-qso-callsign') || $parsed.find('#callsign').val() || '');
            var dialogTitle = editCall ? ('Editing QSO - ' + editCall) : lang_general_word_qso_data;
            BootstrapDialog.show({
                title: dialogTitle,
                cssClass: 'edit-dialog',
                size: BootstrapDialog.SIZE_WIDE,
                nl2br: false,
                message: html,
                onhidden: function() {
                    restoreQsoActionsMenus();
                },
                onshown: function(dialog) {
                    initEditForm('.modal-content');
                },
            });
        }
        });
    });
}

// Adds a stylesheet before the theme overrides.css so the theme rules still win.
function appendStylesheetBeforeTheme(href) {
    if ($('link[href*="' + href + '"]').length > 0) {
        return;
    }
    var $link = $('<link rel="stylesheet" type="text/css">').attr('href', href);
    var $overrides = $('link[href*="/overrides.css"]').first();
    if ($overrides.length > 0) {
        $overrides.before($link);
    } else {
        $('head').append($link);
    }
}
function initFancybox(container) {
    if (typeof $.fn.fancybox !== 'function') {
        return;
    }
    var $targets = container ? $(container).find('[data-fancybox]') : $('[data-fancybox]');
    $targets.fancybox({
        toolbar: false,
        smallBtn: true,
        iframe: {
            preload: false
        }
    });
}
function loadFancyboxAssets(callback) {
    if (typeof $.fn.fancybox === 'function') {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }
    appendStylesheetBeforeTheme(base_url + 'assets/css/jquery.fancybox.min.css');
    var script = document.createElement('script');
    script.type = 'text/javascript';
    script.src = base_url + 'assets/js/jquery.fancybox.min.js';
    script.onload = function() {
        initFancybox();
        if (typeof callback === 'function') {
            callback();
        }
    };
    script.onerror = function() {
        console.error('Failed to load ' + script.src);
        if (typeof callback === 'function') {
            callback();
        }
    };
    document.head.appendChild(script);
}
function loadSelectizeAssets(callback) {
    if (typeof $.fn.selectize === 'function') {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    appendStylesheetBeforeTheme(base_url + 'assets/css/selectize.bootstrap4.css');

    var script = document.createElement('script');
    script.type = 'text/javascript';
    script.src = base_url + 'assets/js/selectize.js';
    script.onload = function() {
        if (typeof callback === 'function') {
            callback();
        }
    };
    script.onerror = function() {
        console.error('Failed to load ' + script.src);
        if (typeof callback === 'function') {
            callback();
        }
    };
    document.head.appendChild(script);
}

function loadDataTablesAssets(callback) {
    if (typeof $.fn.DataTable === 'function') {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    appendStylesheetBeforeTheme(base_url + 'assets/css/buttons.dataTables.min.css');
    appendStylesheetBeforeTheme(base_url + 'assets/css/datatables.min.css');

    function loadScript(src, next) {
        var script = document.createElement('script');
        script.type = 'text/javascript';
        script.src = src;
        script.onload = next;
        script.onerror = function() {
            console.error('Failed to load ' + src);
            if (typeof next === 'function') {
                next();
            }
        };
        document.head.appendChild(script);
    }

    loadScript(base_url + 'assets/js/datatables.min.js', function() {
        loadScript(base_url + 'assets/js/dataTables.buttons.min.js', function() {
            loadScript(base_url + 'assets/js/buttons.html5.min.js', function() {
                if (typeof callback === 'function') {
                    callback();
                }
            });
        });
    });
}

function loadLeafletAssets(callback) {
    if (typeof L !== 'undefined' && typeof L.maidenheadqrb !== 'undefined') {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    // Load CSS if not already present
    if ($('link[href*="' + base_url + 'assets/js/leaflet/leaflet.css"]').length === 0) {
        $('head').append('<link rel="stylesheet" type="text/css" href="' + base_url + 'assets/js/leaflet/leaflet.css">');
    }
    if ($('link[href*="' + base_url + 'assets/js/leaflet/Control.FullScreen.css"]').length === 0) {
        $('head').append('<link rel="stylesheet" type="text/css" href="' + base_url + 'assets/js/leaflet/Control.FullScreen.css">');
    }

    // Helper to load scripts sequentially
    function loadScript(src, next) {
        var script = document.createElement('script');
        script.type = 'text/javascript';
        script.src = src;
        script.onload = next;
        script.onerror = function() {
            console.error('Failed to load ' + src);
            if (typeof next === 'function') {
                next();
            }
        };
        document.head.appendChild(script);
    }

    loadScript(base_url + 'assets/js/leaflet/leaflet.js', function() {
        loadScript(base_url + 'assets/js/leaflet/Control.FullScreen.js', function() {
            loadScript(base_url + 'assets/js/leaflet/L.Maidenhead.qrb.js', function() {
                loadScript(base_url + 'assets/js/leaflet/leaflet.geodesic.js', function() {
                    if (typeof callback === 'function') {
                        callback();
                    }
                });
            });
        });
    });
}

function spawnQrbCalculator(locator1, locator2) {
    loadLeafletAssets(function() {
        $.ajax({
            url: base_url + 'index.php/qrbcalc',
            type: 'post',
            success: function (html) {
                BootstrapDialog.show({
                    title: 'Compute QRB and QTF',
                    size: BootstrapDialog.SIZE_WIDE,
                    cssClass: 'lookup-dialog',
                    nl2br: false,
                    message: html,
                    onshown: function(dialog) {
                        if (locator1 !== undefined) {
                            $("#qrbcalc_locator1").val(locator1);
                        }
                        if (locator2 !== undefined) {
                            $("#qrbcalc_locator2").val(locator2);
                            calculateQrb();
                        }
                    },
                    buttons: [{
                        label: lang_admin_close,
                        action: function (dialogItself) {
                            dialogItself.close();
                        }
                    }]
                });
            }
        });
    });
}

function spawnActivatorsMap(call, count, grids) {
	$.ajax({
		url: base_url + 'index.php/activatorsmap',
		type: 'post',
		success: function (html) {
			BootstrapDialog.show({
				title: 'Activators Map',
				size: BootstrapDialog.SIZE_WIDE,
				cssClass: 'lookup-dialog',
				nl2br: false,
				message: html,
				onshown: function(dialog) {
					showActivatorsMap(call, count, grids);
				},
				buttons: [{
					label: lang_admin_close,
					action: function (dialogItself) {
						dialogItself.close();
					}
				}]
			});
		}
	});
}

function calculateQrb() {
    let locator1 = $("#qrbcalc_locator1").val();
    let locator2 = $("#qrbcalc_locator2").val();

    $(".qrbalert").remove();

    if (validateLocator(locator1) && validateLocator(locator2)) {
        $.ajax({
            url: base_url+'index.php/qrbcalc/calculate',
            type: 'post',
            data: {'locator1': locator1,
                    'locator2': locator2},
            success: function (html) {

                var result = "<h5>Negative latitudes are south of the equator, negative longitudes are west of Greenwich. <br/>";
                result += ' ' + locator1.toUpperCase() + ' Latitude = ' + html['latlng1'][0] + ' Longitude = ' + html['latlng1'][1] + '<br/>';
                result += ' ' + locator2.toUpperCase() + ' Latitude = ' + html['latlng2'][0] + ' Longitude = ' + html['latlng2'][1] + '<br/>';
                result += 'Distance between ' + locator1.toUpperCase() + ' and ' + locator2.toUpperCase() + ' is ' + html['distance'] + '.<br />';
                result += 'The bearing is ' + html['bearing'] + '.</h5>';

                $(".qrbResult").html(result);
                newpath(html['latlng1'], html['latlng2'], locator1, locator2);
            }
        });
    } else {
        $('.qrbResult').html('<div class="qrbalert alert alert-danger" role="alert">Error in locators. Please check.</div>');
    }
}

function validateLocator(locator) {
    vucc_gridno = locator.split(",").length;
    if(vucc_gridno == 3 || vucc_gridno > 4) {
        return false;
    }
    if(locator.length < 4 && !(/^[a-rA-R]{2}[0-9]{2}[a-xA-X]{0,2}[0-9]{0,2}[a-xA-X]{0,2}$/.test(locator))) {
        return false;
    }

    return true;
}

// This displays the dialog with the form and it's where the resulttable is displayed
function spawnLookupModal(searchphrase, searchtype) {
	loadFancyboxAssets(function() {
		$.ajax({
			url: base_url + 'index.php/lookup',
			type: 'post',
			success: function (html) {
				BootstrapDialog.show({
					title: 'Quick lookup',
					size: BootstrapDialog.SIZE_WIDE,
					cssClass: 'lookup-dialog',
					nl2br: false,
					message: html,
					onshown: function(dialog) {
						$('#quicklookuptype').change(function(){
							var type = $('#quicklookuptype').val();
	                        changeLookupType(type);
						});
	                    if (searchtype !== undefined) {
	                        $('#quicklookuptype').val(searchtype);
	                        if (searchtype == 'dxcc') {
	                            $("#quicklookupdxcc").val(searchphrase);
	                        } else if (searchtype == 'iota') {
	                            $("#quicklookupiota").val(searchphrase);
	                        } else if (searchtype == 'cq') {
	                            $("#quicklookupcqz").val(searchphrase);
	                        } else {
	                            $("#quicklookuptext").val(searchphrase);
	                        }
	                        changeLookupType(searchtype);
	                        getLookupResult(this.form);
	                    }
					},
					buttons: [{
						label: lang_admin_close,
						action: function (dialogItself) {
							dialogItself.close();
						}
					}]
				});
			}
		});
	});
}
function changeLookupType(type) {
    if (type == "dxcc") {
        $('#quicklookupdxcc').show();
        $('#quicklookupiota').hide();
        $('#quicklookupcqz').hide();
        $('#quicklookupwas').hide();
        $('#quicklookuptext').hide();
    } else if (type == "iota") {
        $('#quicklookupiota').show();
        $('#quicklookupdxcc').hide();
        $('#quicklookupcqz').hide();
        $('#quicklookupwas').hide();
        $('#quicklookuptext').hide();
    } else if (type == "vucc" || type == "sota" || type == "wwff") {
        $('#quicklookuptext').show();
        $('#quicklookupiota').hide();
        $('#quicklookupdxcc').hide();
        $('#quicklookupcqz').hide();
        $('#quicklookupwas').hide();
    } else if (type == "cq") {
        $('#quicklookupcqz').show();
        $('#quicklookupiota').hide();
        $('#quicklookupdxcc').hide();
        $('#quicklookupwas').hide();
        $('#quicklookuptext').hide();
    } else if (type == "was") {
        $('#quicklookupwas').show();
        $('#quicklookupcqz').hide();
        $('#quicklookupiota').hide();
        $('#quicklookupdxcc').hide();
        $('#quicklookuptext').hide();
    }
}

// This function executes the call to the backend for fetching queryresult and displays the table in the dialog
function getLookupResult() {
	$(".ld-ext-right").addClass('running');
	$(".ld-ext-right").prop('disabled', true);
	$.ajax({
		url: base_url + 'index.php/lookup/search',
		type: 'post',
		data: {
			type: $('#quicklookuptype').val(),
			dxcc: $('#quicklookupdxcc').val(),
			was:  $('#quicklookupwas').val(),
			grid: $('#quicklookuptext').val(),
			cqz:  $('#quicklookupcqz').val(),
			iota: $('#quicklookupiota').val(),
			sota: $('#quicklookuptext').val(),
			wwff: $('#quicklookuptext').val(),
		},
		success: function (html) {
			$('#lookupresulttable').html(html);
			$(".ld-ext-right").removeClass('running');
			$(".ld-ext-right").prop('disabled', false);
		}
	});
}

// This function executes the call to the backend for fetching dxcc summary and inserted table below qso entry
function getDxccResult(dxcc, name) {
	$.ajax({
		url: base_url + 'index.php/lookup/search',
		type: 'post',
		data: {
			type: 'dxcc',
			dxcc: dxcc,
		},
		success: function (html) {
            // Update the DXCC Summary tab content
            $('#dxcc-summary-content').html(html);
		}
	});
}

function displayQsl(id) {
    $.ajax({
		url: base_url + 'index.php/qsl/viewQsl',
		type: 'post',
        data: {
			id: id,
		},
		success: function (html) {
			BootstrapDialog.show({
				title: 'QSL Card',
				size: BootstrapDialog.SIZE_WIDE,
				cssClass: 'lookup-dialog',
				nl2br: false,
				message: html,
				onshown: function(dialog) {

				},
				buttons: [{
					label: lang_admin_close,
					action: function (dialogItself) {
						dialogItself.close();
					}
				}]
			});
		}
	});
}


// [eQSL default msg] function to load default qslmsg to qslmsg field on qso add/edit //
function qso_set_eqsl_qslmsg(station_id, force_diff_to_origin=false, object='') {
    $.ajax({
        url: base_url+'index.php/station/get_options',
        type: 'post', data: {'option_type':'eqsl_default_qslmsg','option_name':'key_station_id','option_key':station_id },
        success: function(res) {
            if (typeof res.eqsl_default_qslmsg !== "undefined") {
                object = (object!='')?(object+' '):'';
                if ((force_diff_to_origin) || ($(object+'#qslmsg').val()==$(object+'#qslmsg_hide').html())) {
                    $(object+'#qslmsg').val(res.eqsl_default_qslmsg);
                    $(object+'#qslmsg_hide').html(res.eqsl_default_qslmsg);
                }
            }
        },
        error: function() { },
    });
}

// [PWD] button show/hide //
function btn_pwd_showhide() {
	if ($(this).closest('div').find('input[type="password"]').length>0) {
        $(this).closest('div').find('input[type="password"]').attr('type','text');
        $(this).closest('div').find('.fa-eye-slash').removeClass('fa-eye-slash').addClass('fa-eye');
	} else {
        $(this).closest('div').find('input[type="text"]').attr('type','password');
        $(this).closest('div').find('.fa-eye').removeClass('fa-eye').addClass('fa-eye-slash');
	}
}
$('.user_edit .btn-pwd-showhide').off('click').on('click', btn_pwd_showhide );

// [QSO] show/hide actions menu on qso list  (_this = div.dropdown actived) //
function showQsoActionsMenu(_this) {
    var _origMenu = _this.find('.menuOnResultTab').first();
    if (_origMenu.length === 0) {
        return;
    }
    $('.menuOnResultTab').hide();
    $('.menuOnBody').remove();
    var _id = _origMenu.attr('data-qsoid');
    var _dropdownMenuClone = _origMenu.clone();
    _dropdownMenuClone.removeClass('menuOnResultTab show').addClass('menuOnBody').removeAttr('style');
    _dropdownMenuClone.css({ visibility: 'hidden', display: 'block', position: 'absolute' });
    $('body').append(_dropdownMenuClone);

    var _toggle = _this.find('.dropdown-toggle').first();
    var eOffset = _toggle.length ? _toggle.offset() : _this.offset();
    var toggleH = _toggle.length ? _toggle.outerHeight() : _this.outerHeight();
    var toggleW = _toggle.length ? _toggle.outerWidth() : _this.outerWidth();
    var menuH = _dropdownMenuClone.outerHeight();
    var menuW = _dropdownMenuClone.outerWidth();
    var winW = $(window).width();
    var winH = $(window).height();
    var scrollTop = $(window).scrollTop();

    var _topMenu;
    if ((eOffset.top - scrollTop + toggleH + menuH) >= (winH - 20)) {
        _topMenu = Math.max(scrollTop + 8, eOffset.top - menuH);
    } else {
        _topMenu = eOffset.top + toggleH;
    }
    var _leftMenu = eOffset.left - menuW + toggleW;
    _leftMenu = Math.max(8, Math.min(_leftMenu, winW - menuW - 8));

    _dropdownMenuClone.css({
        'top': _topMenu,
        'left': _leftMenu,
        'visibility': 'visible',
        'display': 'block',
    }).attr('data-source-qsoid', _id || '');

    _dropdownMenuClone.off('mouseenter').on('mouseenter', function () {
        _dropdownMenuClone.attr('data-mouseenteronmenu', '1');
    });
    _this.off('mouseleave').on('mouseleave', function () {
        setTimeout(function() {
            if (_dropdownMenuClone.attr('data-mouseenteronmenu') != '1' && _dropdownMenuClone.attr('data-opened-by-click') != '1') {
                _dropdownMenuClone.remove();
            }
        }, 200);
    });
    _dropdownMenuClone.off('mouseleave').on('mouseleave', function () {
        if ($(this).attr('data-opened-by-click') != '1') {
            $(this).remove();
        }
    });
    _dropdownMenuClone.find('a').off('click').on('click', function () {
        if ($(this).is(':first-child') || $(this).is(':last-child')) { // Only for edit & delete action //
            $(this).closest('.menuOnBody').remove();
        }
    });
    return _dropdownMenuClone;
}
// Delegated, so rows loaded later via AJAX (e.g. search results) get the menu as well.
$(document).off('mouseenter.qsoMenu').on('mouseenter.qsoMenu', '.table-responsive .dropdown-toggle', function () {
    var $dd = $(this).closest('.dropdown');
    if ($dd.find('.menuOnResultTab').length > 0) {
        showQsoActionsMenu($dd);
    }
});
$(document).off('click.qsoMenu').on('click.qsoMenu', '.table-responsive .dropdown-toggle', function (e) {
    var $dd = $(this).closest('.dropdown');
    var $orig = $dd.find('.menuOnResultTab').first();
    if ($orig.length === 0) {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    var qsoId = $orig.attr('data-qsoid') || '';
    var $existing = $('.menuOnBody[data-source-qsoid="' + qsoId + '"]');
    if ($existing.length > 0 && $existing.attr('data-opened-by-click') === '1') {
        $existing.remove();
        $(this).attr('aria-expanded', 'false');
        return;
    }
    var $menu = showQsoActionsMenu($dd);
    if ($menu) {
        $menu.attr('data-opened-by-click', '1');
        $(this).attr('aria-expanded', 'true');
    }
});
$(document).off('click.qsoMenuDismiss keydown.qsoMenuDismiss').on('click.qsoMenuDismiss', function (e) {
    if (!$(e.target).closest('.menuOnBody, .table-responsive .dropdown-toggle').length) {
        $('.menuOnBody').remove();
        $('.table-responsive .dropdown-toggle').attr('aria-expanded', 'false');
    }
}).on('keydown.qsoMenuDismiss', function (e) {
    if (e.key === 'Escape') {
        $('.menuOnBody').remove();
        $('.table-responsive .dropdown-toggle').attr('aria-expanded', 'false');
    }
});

function getDataTablesLanguageUrl() {
    // Check if lang_datatables_language is defined, otherwise default to en-GB
    var language = (typeof lang_datatables_language !== 'undefined' && lang_datatables_language && lang_datatables_language !== 'english')
        ? lang_datatables_language
        : 'en-GB';
    return base_url.replace(/\/$/, '') + "/assets/json/datatables_languages/" + language + ".json";
}
