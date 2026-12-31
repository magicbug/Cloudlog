var callBookProcessingDialog = null;
var inCallbookProcessing = false;
var inCallbookItemProcessing = false;
var collapseSections = ['quickfilterbody', 'qslfilterbody', 'filterbody', 'actionbody'];

function updateActiveFilterBadges() {
	var generalFields = ['#dateFrom', '#dateTo', '#de', '#dx', '#dxcc', '#iota', '#state', '#gridsquare', '#mode', '#band', '#selectPropagation', '#cqzone', '#sota', '#wwff', '#pota', '#operator'];
	var generalCount = 0;
	generalFields.forEach(function(sel) {
		var val = $(sel).val();
		if (val && String(val).trim() !== '') {
			generalCount++;
		}
	});
	if (!$('.sats_dropdown').is('[hidden]') && $('#sats').val() && $('#sats').val() !== 'All') {
		generalCount++;
	}

	var $fBadge = $('#filterCountBadge');
	if ($fBadge.length) {
		$fBadge.text(generalCount).toggleClass('d-none', generalCount === 0);
	}

	var qslFields = ['#qslSent', '#qslReceived', '#qslSentMethod', '#qslReceivedMethod', '#lotwSent', '#lotwReceived', '#eqslSent', '#eqslReceived', '#qslvia', '#qslimages'];
	var qslCount = 0;
	qslFields.forEach(function(sel) {
		var val = $(sel).val();
		if (val && String(val).trim() !== '') {
			qslCount++;
		}
	});

	var $qBadge = $('#qslFilterCountBadge');
	if ($qBadge.length) {
		$qBadge.text(qslCount).toggleClass('d-none', qslCount === 0);
	}
}

function setAdvancedSearchStatus(message, cssClass) {
	var status = $('#advancedSearchStatus');
	var selectedRows = $('#qsoList tbody input:checked').length;

	var $selBadge = $('#selectedActionsBadge');
	if ($selBadge.length) {
		$selBadge.text(selectedRows).toggleClass('d-none', selectedRows === 0);
	}
	var $actionsRow = $('#bulkActionsRow');
	if ($actionsRow.length) {
		$actionsRow.toggleClass('no-selection', selectedRows === 0);
	}
	var $quickFilterRow = $('#quickFilterRow');
	if ($quickFilterRow.length) {
		$quickFilterRow.toggleClass('no-selection', selectedRows !== 1);
	}
	var $selHint = $('#bulkSelectedCountText');
	if ($selHint.length) {
		$selHint.text(selectedRows > 0 ? '(' + selectedRows + ' selected)' : '(select rows below)');
	}

	if (status.length == 0) {
		return;
	}

	if (message) {
		status.text(message);
		status.removeClass('text-muted text-primary text-danger text-success');
		if (cssClass) {
			status.addClass(cssClass);
		}
		return;
	}

	var totalRows = $.fn.DataTable.fnIsDataTable('#qsoList') ? $('#qsoList').DataTable().rows().count() : $('#qsoList tbody tr').length;
	status.text('Results: ' + totalRows + ' · Selected: ' + selectedRows);
	status.removeClass('text-primary text-danger text-success').addClass('text-muted');
}

function getVisibleColumnIndex(columnKey) {
	var index = 1;
	var visibleColumns = [
		{ key: 'datetime', visible: user_options.datetime && user_options.datetime.show == 'true' },
		{ key: 'de', visible: user_options.de && user_options.de.show == 'true' },
		{ key: 'stationLocation', visible: user_options.stationLocation && user_options.stationLocation.show == 'true' },
		{ key: 'dx', visible: user_options.dx && user_options.dx.show == 'true' },
		{ key: 'mode', visible: user_options.mode && user_options.mode.show == 'true' },
		{ key: 'rsts', visible: user_options.rsts && user_options.rsts.show == 'true' },
		{ key: 'rstr', visible: user_options.rstr && user_options.rstr.show == 'true' },
		{ key: 'band', visible: user_options.band && user_options.band.show == 'true' },
		{ key: 'myrefs', visible: user_options.myrefs && user_options.myrefs.show == 'true' },
		{ key: 'refs', visible: user_options.refs && user_options.refs.show == 'true' },
		{ key: 'name', visible: user_options.name && user_options.name.show == 'true' },
		{ key: 'qslvia', visible: user_options.qslvia && user_options.qslvia.show == 'true' },
		{ key: 'qsl', visible: user_options.qsl && user_options.qsl.show == 'true' },
		{ key: 'eqsl', visible: $('.eqslconfirmation')[0] && user_options.eqsl && user_options.eqsl.show == 'true' },
		{ key: 'lotw', visible: $('.lotwconfirmation')[0] && user_options.lotw && user_options.lotw.show == 'true' },
		{ key: 'qslmsg', visible: user_options.qslmsg && user_options.qslmsg.show == 'true' },
		{ key: 'dxcc', visible: user_options.dxcc && user_options.dxcc.show == 'true' },
		{ key: 'state', visible: user_options.state && user_options.state.show == 'true' },
		{ key: 'cqzone', visible: user_options.cqzone && user_options.cqzone.show == 'true' },
		{ key: 'iota', visible: user_options.iota && user_options.iota.show == 'true' },
		{ key: 'pota', visible: user_options.pota && user_options.pota.show == 'true' },
		{ key: 'operator', visible: user_options.operator && user_options.operator.show == 'true' }
	];

	for (var i = 0; i < visibleColumns.length; i++) {
		if (visibleColumns[i].visible) {
			if (visibleColumns[i].key == columnKey) {
				return index;
			}
			index++;
		}
	}

	return -1;
}

function restoreAdvancedSearchUiState() {
	if (window.localStorage == undefined) {
		return;
	}

	var savedResults = localStorage.getItem('logbookadvanced:qsoResults');
	if (savedResults && $('#qsoResults option[value="' + savedResults + '"]').length > 0) {
		$('#qsoResults').val(savedResults);
	}

	collapseSections.forEach(function(section) {
		if (localStorage.getItem('logbookadvanced:' + section) == 'open') {
			$('.' + section).addClass('show');
			$('[data-bs-target=".' + section + '"]').attr('aria-expanded', 'true');
		}
	});
}

function persistAdvancedSearchUiState() {
	if (window.localStorage == undefined) {
		return;
	}

	$('#qsoResults').on('change', function() {
		localStorage.setItem('logbookadvanced:qsoResults', this.value);
	});

	collapseSections.forEach(function(section) {
		$('.' + section).on('shown.bs.collapse', function() {
			localStorage.setItem('logbookadvanced:' + section, 'open');
		});
		$('.' + section).on('hidden.bs.collapse', function() {
			localStorage.setItem('logbookadvanced:' + section, 'closed');
		});
	});
}

// Ensure CSRF token is included in all POST requests
if (typeof CSRF_NAME !== 'undefined' && typeof CSRF_HASH !== 'undefined') {
    $.ajaxSetup({
        beforeSend: function(xhr, settings) {
            if (settings.type === 'POST') {
                if (typeof settings.data === 'string') {
                    settings.data += '&' + encodeURIComponent(CSRF_NAME) + '=' + encodeURIComponent(CSRF_HASH);
                } else if (typeof settings.data === 'object') {
                    settings.data[CSRF_NAME] = CSRF_HASH;
                }
            }
        }
    });
}

$('#band').change(function () {
	var band = $("#band option:selected").text();
	if (band != "SAT") {
		$(".sats_dropdown").attr("hidden", true);
	} else {
		$(".sats_dropdown").removeAttr("hidden");
	}
});

$('#selectPropagation').change(function () {
	var prop_mode = $("#selectPropagation option:selected").text();
	if (prop_mode != "Satellite") {
		$(".sats_dropdown").attr("hidden", true);
	} else {
		$(".sats_dropdown").removeAttr("hidden");
	}
});

function updateRow(qso) {
	let row = $('#qsoID-' + qso.qsoID);
	let cells = row.find('td');
	let c = 1;
	if (user_options.datetime.show == "true"){
		cells.eq(c++).text(qso.qsoDateTime);
	}
	if (user_options.de.show == "true"){
		cells.eq(c++).text(qso.de);
	}
	if ( (user_options.stationLocation) && (user_options.stationLocation.show == "true")){
		cells.eq(c++).html(qso.stationLocation);
	}
	if (user_options.dx.show == "true"){
		cells.eq(c++).html('<span class="qso_call"><a href="javascript:displayQso('+qso.qsoID+')"><span class="qso-dx-call">'+qso.dx+'</span></a><span class="qso_icons">' + (qso.callsign == '' ? '' : ' <a href="https://lotw.arrl.org/lotwuser/act?act='+qso.callsign+'" target="_blank" rel="noopener"><small class="badge bg-success'+qso.lotw_hint+'" data-bs-toggle="tooltip" title="LoTW User. Last upload was ' + qso.lastupload + '">L</small></a>') + ' <a target="_blank" rel="noopener" href="https://www.qrz.com/db/'+qso.dx+'"><img width="16" height="16" src="'+base_url+ 'images/icons/qrz.png" alt="Lookup ' + qso.dx + ' on QRZ.com"></a> <a target="_blank" rel="noopener" href="https://www.hamqth.com/'+qso.dx+'"><img width="16" height="16" src="'+base_url+ 'images/icons/hamqth.png" alt="Lookup ' + qso.dx + ' on HamQTH"></a></span></span>');
	}
	if (user_options.mode.show == "true"){
		cells.eq(c++).text(qso.mode);
	}
	if (user_options.rsts.show == "true"){
		cells.eq(c++).text(qso.rstS);
	}
	if (user_options.rstr.show == "true"){
		cells.eq(c++).text(qso.rstR);
	}
	if (user_options.band.show == "true"){
		cells.eq(c++).text(qso.band);
	}
	if (user_options.myrefs.show == "true"){
		cells.eq(c++).text(qso.deRefs);
	}
	if (user_options.refs.show == "true"){
		cells.eq(c++).html(qso.dxRefs);
	}
	if (user_options.name.show == "true"){
		cells.eq(c++).text(qso.name);
	}
	if (user_options.qslvia.show == "true"){
		cells.eq(c++).text(qso.qslVia);
	}
	if (user_options.qsl.show == "true"){
		cells.eq(c++).html(qso.qsl);
	}
	if ($(".eqslconfirmation")[0] && user_options.eqsl.show == "true"){
		cells.eq(c++).html(qso.eqsl);
	}
	if ($(".lotwconfirmation")[0] && user_options.lotw.show == "true"){
		cells.eq(c++).html(qso.lotw);
	}
	if (user_options.qslmsg.show == "true"){
		cells.eq(c++).text(qso.qslMessage);
	}
	if (user_options.dxcc.show == "true"){
		cells.eq(c++).html(qso.dxcc);
	}
	if (user_options.state.show == "true"){
		cells.eq(c++).html(qso.state);
	}
	if (user_options.cqzone.show == "true"){
		cells.eq(c++).html(qso.cqzone);
	}
	if (user_options.iota.show == "true"){
		cells.eq(c++).html(qso.iota);
	}
	if (user_options.pota.show == "true"){
		cells.eq(c++).html(qso.pota);
	}
	if ( (user_options.operator) && (user_options.operator.show == "true")){
		cells.eq(c++).html(qso.operator);
	}

	$('[data-bs-toggle="tooltip"]').tooltip();
	return row;
}

function loadQSOTable(rows) {
	var uninitialized = $('#qsoList').filter(function() {
		return !$.fn.DataTable.fnIsDataTable(this);
	});

	uninitialized.each(function() {
		$.fn.dataTable.moment(custom_date_format + ' HH:mm');
		var tableScrollY = Math.max(400, window.innerHeight - 310);
		$(this).DataTable({
			searching: false,
			responsive: false,
			ordering: true,
			order: [],
			columnDefs: [
				{ orderable: false, targets: 0 }
			],
			"scrollY": tableScrollY,
			"scrollCollapse": true,
			"paging": false,
			"scrollX": true,
			"language": {
				url: getDataTablesLanguageUrl(),
			},
		});
	});

	var table = $('#qsoList').DataTable();

	table.clear();

	for (i = 0; i < rows.length; i++) {
		let qso = rows[i];

		var data = [];
		data.push('<div class="form-check"><input class="form-check-input" type="checkbox" /></div>');
		if (user_options.datetime.show == "true"){
			data.push(qso.qsoDateTime);
		}
		if (user_options.de.show == "true"){
			data.push(qso.de);
		}
		if ( (user_options.stationLocation) && (user_options.stationLocation.show == "true")){
			data.push(qso.stationLocation);
		}
		if (user_options.dx.show == "true"){
			data.push('<span class="qso_call"><a href="javascript:displayQso('+qso.qsoID+')"><span class="qso-dx-call">'+qso.dx+'</span></a><span class="qso_icons">' + (qso.callsign == '' ? '' : ' <a href="https://lotw.arrl.org/lotwuser/act?act='+qso.callsign+'" target="_blank" rel="noopener"><small class="badge bg-success'+qso.lotw_hint+'" data-bs-toggle="tooltip" title="LoTW User. Last upload was ' + qso.lastupload + ' ">L</small></a>') + ' <a target="_blank" rel="noopener" href="https://www.qrz.com/db/'+qso.dx+'"><img width="16" height="16" src="'+base_url+ 'images/icons/qrz.png" alt="Lookup ' + qso.dx + ' on QRZ.com"></a> <a target="_blank" rel="noopener" href="https://www.hamqth.com/'+qso.dx+'"><img width="16" height="16" src="'+base_url+ 'images/icons/hamqth.png" alt="Lookup ' + qso.dx + ' on HamQTH"></a></span></span>');
		}
		if (user_options.mode.show == "true"){
			data.push(qso.mode);
		}
		if (user_options.rsts.show == "true"){
			data.push(qso.rstS);
		}
		if (user_options.rstr.show == "true"){
			data.push(qso.rstR);
		}
		if (user_options.band.show == "true"){
			data.push(qso.band);
		}
		if (user_options.myrefs.show == "true"){
			data.push(qso.deRefs);
		}
		if (user_options.refs.show == "true"){
			data.push(qso.dxRefs);
		}
		if (user_options.name.show == "true"){
			data.push(qso.name);
		}
		if (user_options.qslvia.show == "true"){
			data.push(qso.qslVia);
		}
		if (user_options.qsl.show == "true"){
			data.push(qso.qsl);
		}
		if ($(".eqslconfirmation")[0] && user_options.eqsl.show == "true"){
			data.push(qso.eqsl);
		}
		if ($(".lotwconfirmation")[0] && user_options.lotw.show == "true"){
			data.push(qso.lotw);
		}
		if (user_options.qslmsg.show == "true"){
			data.push(qso.qslMessage);
		}
		if (user_options.dxcc.show == "true"){
			data.push(qso.dxcc+(qso.end == null ? '' : ' <span class="badge bg-danger">Deleted DXCC</span>'));
		}
		if (user_options.state.show == "true"){
			data.push(qso.state);
		}
		if (user_options.cqzone.show == "true"){
			data.push(qso.cqzone);
		}
		if (user_options.iota.show == "true"){
			data.push(qso.iota);
		}
		if (user_options.pota.show == "true"){
			data.push(qso.pota);
		}
		if ((user_options.operator) && (user_options.operator.show == "true")){
			data.push(qso.operator);
		}

		let createdRow = table.row.add(data).index();
		table.rows(createdRow).nodes().to$().data('qsoID', qso.qsoID);
		table.row(createdRow).node().id = 'qsoID-' + qso.qsoID;
	}
	table.draw();
	$('[data-bs-toggle="tooltip"]').tooltip();
}

function processNextCallbookItem() {
	if (!inCallbookProcessing) return;

	var elements = $('#qsoList tbody input:checked');
	var nElements = elements.length;
	if (nElements == 0) {
		inCallbookProcessing = false;
		callBookProcessingDialog.close();
		return;
	}

	callBookProcessingDialog.setMessage("Retrieving callbook data : " + nElements + " remaining");

	unselectQsoID(elements.first().closest('tr').data('qsoID'));

	$.ajax({
		url: site_url + '/logbookadvanced/updateFromCallbook',
		type: 'post',
		data: {
			qsoID: elements.first().closest('tr').data('qsoID')
		},
		dataType: 'json',
		success: function (data) {
			if (data !== []) {
				updateRow(data);
			}
			setTimeout("processNextCallbookItem()", 50);
		},
		error: function (data) {
			setTimeout("processNextCallbookItem()", 50);
		},
	});
}

function selectQsoID(qsoID) {
	var element = $("#qsoID-" + qsoID);
	element.find("input[type=checkbox]").prop("checked", true);
	element.addClass('activeRow');
	setAdvancedSearchStatus();
}

function unselectQsoID(qsoID) {
	var element = $("#qsoID-" + qsoID);
	element.find("input[type=checkbox]").prop("checked", false);
	element.removeClass('activeRow');
	$('#checkBoxAll').prop("checked", false);
	setAdvancedSearchStatus();
}

$(document).ready(function () {
	restoreAdvancedSearchUiState();
	persistAdvancedSearchUiState();
	updateActiveFilterBadges();
	$('#searchForm').on('input change', 'input, select', function() {
		updateActiveFilterBadges();
	});
	$('#tableViewButton').on('click', function() {
		var container = L.DomUtil.get('advancedmap');
		if (container != null) {
			container._leaflet_id = null;
			container.remove();
		}
		$('#qsoTableCard').removeClass('d-none');
		$("#qsoList").attr("Hidden", false);
		$("#qsoList_wrapper").attr("Hidden", false);
		$("#qsoList_info").attr("Hidden", false);
		$('#tableViewButton').addClass('active').attr('aria-pressed', 'true');
		$('#mapButton').removeClass('active').attr('aria-pressed', 'false');
		if ($.fn.DataTable.fnIsDataTable('#qsoList')) {
			$('#qsoList').DataTable().columns.adjust();
		}
	});
	setAdvancedSearchStatus('Loading results...', 'text-primary');

	$('#searchForm').submit(function (e) {
		e.preventDefault();

		if (this.dateFrom.value !== '' && this.dateTo.value !== '' && this.dateFrom.value > this.dateTo.value) {
			BootstrapDialog.alert({
				title: 'WARNING',
				message: 'From date cannot be later than To date.',
				type: BootstrapDialog.TYPE_WARNING,
				closable: true,
				draggable: false,
			});
			return false;
		}

		setAdvancedSearchStatus('Searching...', 'text-primary');
		var container = L.DomUtil.get('advancedmap');

		if(container != null){
			container._leaflet_id = null;
			container.remove();
		}

		$('#qsoTableCard').removeClass('d-none');
		$('#tableViewButton').addClass('active').attr('aria-pressed', 'true');
		$('#mapButton').removeClass('active').attr('aria-pressed', 'false');
		$("#qsoList").attr("Hidden", false);
		$("#qsoList_wrapper").attr("Hidden", false);
		$("#qsoList_info").attr("Hidden", false);

		$('#searchButton').prop("disabled", true);

		$.ajax({
			url: this.action,
			type: 'post',
			data: {
				dateFrom: this.dateFrom.value,
				dateTo: this.dateTo.value,
				de: this.de.value,
				dx: this.dx.value,
				mode: this.mode.value,
				band: this.band.value,
				qslSent: this.qslSent.value,
				qslReceived: this.qslReceived.value,
				qslSentMethod: this.qslSentMethod.value,
				qslReceivedMethod: this.qslReceivedMethod.value,
				iota: this.iota.value,
				operator: this.operator.value,
				dxcc: this.dxcc.value,
				propmode: this.selectPropagation.value,
				gridsquare: this.gridsquare.value,
				state: this.state.value,
				qsoresults: this.qsoResults.value,
				sats: this.sats.value,
				cqzone: this.cqzone.value,
				lotwSent: this.lotwSent.value,
				lotwReceived: this.lotwReceived.value,
				eqslSent: this.eqslSent.value,
				eqslReceived: this.eqslReceived.value,
				qslvia: $('[name="qslviainput"]').val(),
				sota: this.sota.value,
				pota: this.pota.value,
				wwff: this.wwff.value,
				qslimages: this.qslimages.value,
				dupes: this.dupes.value,
			},
			dataType: 'json',
			success: function (data) {
				$('#searchButton').prop("disabled", false);
				loadQSOTable(data);
				setAdvancedSearchStatus();
			},
			error: function (data) {
				$('#searchButton').prop("disabled", false);
				setAdvancedSearchStatus('Search failed', 'text-danger');
				BootstrapDialog.alert({
					title: 'ERROR',
					message: 'An error ocurred while making the request',
					type: BootstrapDialog.TYPE_DANGER,
					closable: false,
					draggable: false,
					callback: function (result) {
					}
				});
			},
		});
		return false;
	});

	$('#qsoList').on('click', 'input[type="checkbox"]', function() {
		if ($(this).is(":checked")) {
			$(this).closest('tr').addClass('activeRow');
		} else {
			$(this).closest('tr').removeClass('activeRow');
		}
		setAdvancedSearchStatus();
	});

	$('#btnUpdateFromCallbook').click(function (event) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}
		inCallbookProcessing = true;

		callBookProcessingDialog = BootstrapDialog.show({
			title: "Retrieving callbook data for " + nElements + " QSOs",
			message: "Retrieving callbook data for " + nElements + " QSOs",
			type: BootstrapDialog.TYPE_DANGER,
			closable: false,
			draggable: false,
			buttons: [{
				label: 'Cancel',
				action: function(dialog) {
					inCallbookProcessing = false;
					dialog.close();
				}
			}]
		});
		processNextCallbookItem();
	});

	$('#deleteQsos').click(function (event) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}

		$('#deleteQsos').prop("disabled", true);

		var table = $('#qsoList').DataTable();

		BootstrapDialog.confirm({
			title: lang_general_word_danger,
			message: lang_filter_actions_delete_warning,
			type: BootstrapDialog.TYPE_DANGER,
			closable: true,
			draggable: true,
			btnOKClass: 'btn-danger',
			callback: function(result) {
				if(result) {
					elements.each(function() {
						let id = $(this).first().closest('tr').data('qsoID')
						$.ajax({
							url: base_url + 'index.php/qso/delete_ajax',
							type: 'post',
							data: {'id': id
							},
							success: function(data) {
								var row = $("#qsoID-" + id);
								table.row(row).remove().draw(false);
							}
						});
						$('#deleteQsos').prop("disabled", false);
					})
				}
			},
			onhide: function(dialogRef){
				$('#deleteQsos').prop("disabled", false);
			},
		});
	});

	$('#exportAdif').click(function (event) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}
		$('#exportAdif').prop("disabled", true);
		var id_list=[];
		elements.each(function() {
			let id = $(this).first().closest('tr').data('qsoID')
			id_list.push(id);
			unselectQsoID(id);
		});
		xhttp = new XMLHttpRequest();
		xhttp.onreadystatechange = function() {
			var a;
			if (xhttp.readyState === 4 && xhttp.status === 200) {
				// Trick for making downloadable link
				a = document.createElement('a');
				a.href = window.URL.createObjectURL(xhttp.response);
				// Give filename you wish to download
				a.download = "logbook_export.adi";
				a.style.display = 'none';
				document.body.appendChild(a);
				a.click();
			}
		};
		// Post data to URL which handles post request
		xhttp.open("POST", site_url+'/logbookadvanced/export_to_adif', true);
		xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
		// You should set responseType as blob for binary responses
		xhttp.responseType = 'blob';
		xhttp.send("id=" + JSON.stringify(id_list, null, 2)+"&sortorder=" +$('.table').DataTable().order());
		$('#exportAdif').prop("disabled", false);
	});

	$('#queueBureau').click(function (event) {
		handleQsl('Q','B', 'queueBureau');
	});

	$('#queueDirect').click(function (event) {
		handleQsl('Q','D', 'queueDirect');
	});

    $('#queueElectronic').click(function (event) {
		handleQsl('Q','E', 'queueElectronic');
	});

	$('#sentBureau').click(function (event) {
		handleQsl('Y','B', 'sentBureau');
	});

	$('#sentDirect').click(function (event) {
		handleQsl('Y','D', 'sentDirect');
	});

    $('#sentElectronic').click(function (event) {
		handleQsl('Y','E', 'sentElectronic');
	});

	$('#dontSend').click(function (event) {
		handleQsl('N','', 'dontSend');
	});
	$('#notRequired').click(function (event) {
		handleQsl('I','', 'notRequired');
	});
	$('#receivedBureau').click(function (event) {
		handleQslReceived('Y','B', 'receivedBureau');
	});

	$('#receivedDirect').click(function (event) {
		handleQslReceived('Y','D', 'receivedDirect');
	});

	$('#receivedElectronic').click(function (event) {
		handleQslReceived('Y','E', 'receivedElectronic');
	});

	$('#changeStationLocation').click(function (event) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}
		$('#changeStationLocation').prop("disabled", true);

		$.ajax({
			url: base_url + 'index.php/logbookadvanced/selectStationLocation',
			type: 'post',
			success: function (html) {
				BootstrapDialog.show({
					title: 'Change Station Location',
					size: BootstrapDialog.SIZE_NORMAL,
					cssClass: 'station-dialog',
					nl2br: false,
					message: html,
					onshown: function(dialog) {
					},
					buttons: [{
						label: 'Change',
						cssClass: 'btn-primary',
						action: function(dialogItself) {
							var selectedStationId = $('#station_id_select').val();
							if (!selectedStationId) {
								alert('Please select a station location');
								return;
							}

							var id_list = [];
							elements.each(function() {
								let id = $(this).first().closest('tr').data('qsoID');
								id_list.push(id);
							});

							$.ajax({
								url: base_url + 'index.php/logbookadvanced/update_station_location',
								type: 'post',
								data: {
									'id': JSON.stringify(id_list, null, 2),
									'station_id': selectedStationId
								},
								success: function(data) {
									if (data !== []) {
										$.each(data, function(k, v) {
											updateRow(this);
											unselectQsoID(this.qsoID);
										});
									}
									$('#changeStationLocation').prop("disabled", false);
									dialogItself.close();
								},
								error: function() {
									$('#changeStationLocation').prop("disabled", false);
									alert('Error updating station location');
								}
							});
						}
					}, {
						label: 'Close',
						action: function(dialogItself) {
							$('#changeStationLocation').prop("disabled", false);
							dialogItself.close();
						}
					}],
					onhide: function(dialogRef){
						$('#changeStationLocation').prop("disabled", false);
					},
				});
			}
		});
	});

	$('#changeSatellite').click(function(event) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements === 0) {
			return;
		}

		$('#changeSatellite').prop("disabled", true);

		$.ajax({
			url: base_url + 'index.php/logbookadvanced/selectSatellite',
			type: 'post',
			success: function (html) {
				BootstrapDialog.show({
					title: 'Assign Satellite',
					size: BootstrapDialog.SIZE_NORMAL,
					cssClass: 'satellite-dialog',
					nl2br: false,
					message: html,
					onshown: function(dialog) {
						var satelliteDataUrl = base_url + "assets/json/satellite_data.json?v=" + Date.now();
						// Load satellite data
						$.getJSON(satelliteDataUrl, function(data) {
							var sat_names = [];
							$.each(data, function(key, val) {
								sat_names.push('<option value="' + key + '">' + key + '</option>');
							});
							$('.satellite_names_list_bulk').append(sat_names.join(""));
						});

						// Handle satellite name selection
						$('#sat_name_select').on('input', function() {
							var selectedSat = $(this).val();
							$('#sat_mode_select').val("");
							$('.satellite_modes_list_bulk').find('option').remove().end();
							
							$.getJSON(satelliteDataUrl, function(data) {
								var sat_modes = [];
								$.each(data, function(key, val) {
									if (key == selectedSat) {
										$.each(val.Modes, function(mode_key, mode_val) {
											sat_modes.push('<option value="' + mode_key + '">' + mode_key + '</option>');
										});
									}
								});
								$('.satellite_modes_list_bulk').append(sat_modes.join(""));
							});
						});

						// Handle satellite mode selection
						$('#sat_mode_select').on('input', function() {
							var selectedSat = $('#sat_name_select').val();
							var selectedMode = $(this).val();
							
							$.getJSON(satelliteDataUrl, function(data) {
								$.each(data, function(key, val) {
									if (key == selectedSat) {
										$.each(val.Modes, function(mode_key, mode_val) {
											if (mode_key == selectedMode) {
												// Store frequency and mode information
												$('#uplink_freq_hidden').val(mode_val[0].Uplink_Freq);
												$('#downlink_freq_hidden').val(mode_val[0].Downlink_Freq);
												$('#uplink_mode_hidden').val(mode_val[0].Uplink_Mode);
												$('#downlink_mode_hidden').val(mode_val[0].Downlink_Mode);
											}
										});
									}
								});
							});
						});
					},
					buttons: [{
						label: 'Assign',
						cssClass: 'btn-primary',
						action: function(dialogItself) {
							var selectedSatName = $('#sat_name_select').val();
							var selectedSatMode = $('#sat_mode_select').val();
							var uplinkFreq = $('#uplink_freq_hidden').val();
							var downlinkFreq = $('#downlink_freq_hidden').val();
							var uplinkMode = $('#uplink_mode_hidden').val();
							var downlinkMode = $('#downlink_mode_hidden').val();
							
							if (!selectedSatName || !selectedSatMode) {
								alert('Please select a satellite and mode');
								return;
							}

							var id_list = [];
							elements.each(function() {
								let id = $(this).first().closest('tr').data('qsoID');
								id_list.push(id);
							});

							$.ajax({
								url: base_url + 'index.php/logbookadvanced/update_satellite',
								type: 'post',
								data: {
									'id': JSON.stringify(id_list, null, 2),
									'sat_name': selectedSatName,
									'sat_mode': selectedSatMode,
									'uplink_freq': uplinkFreq,
									'downlink_freq': downlinkFreq,
									'uplink_mode': uplinkMode,
									'downlink_mode': downlinkMode
								},
								success: function(data) {
									if (data !== []) {
										$.each(data, function(k, v) {
											updateRow(this);
											unselectQsoID(this.qsoID);
										});
									}
									$('#changeSatellite').prop("disabled", false);
									dialogItself.close();
								},
								error: function() {
									$('#changeSatellite').prop("disabled", false);
									alert('Error assigning satellite');
								}
							});
						}
					}, {
						label: 'Close',
						action: function(dialogItself) {
							$('#changeSatellite').prop("disabled", false);
							dialogItself.close();
						}
					}],
					onhide: function(dialogRef){
						$('#changeSatellite').prop("disabled", false);
					},
				});
			}
		});
	});

	$('#searchGridsquare').click(function (event) {
		quickSearch('gridsquare');
	});

	$('#searchState').click(function (event) {
		quickSearch('state');
	});

	$('#searchIota').click(function (event) {
		quickSearch('iota');
	});

	$('#searchDxcc').click(function (event) {
		quickSearch('dxcc');
	});

	$('#searchCallsign').click(function (event) {
		quickSearch('dx');
	});

	$('#searchCqZone').click(function (event) {
		quickSearch('cqzone');
	});

	$('#searchMode').click(function (event) {
		quickSearch('mode');
	});

	$('#searchBand').click(function (event) {
		quickSearch('band');
	});

	$('#searchSota').click(function (event) {
		quickSearch('sota');
	});

	$('#searchWwff').click(function (event) {
		quickSearch('wwff');
	});

	$('#searchPota').click(function (event) {
		quickSearch('pota');
	});

	$('#searchOperator').click(function (event) {
		quickSearch('operator');
	});

	$('#dupeButton').click(function (event) {
		dupeSearch();
	});

	$('#optionButton').click(function (event) {
		$('#optionButton').prop("disabled", true);
		$.ajax({
			url: base_url + 'index.php/logbookadvanced/userOptions',
			type: 'post',
			success: function (html) {
				BootstrapDialog.show({
					title: 'Options for the Advanced Logbook',
					size: BootstrapDialog.SIZE_NORMAL,
					cssClass: 'options',
					nl2br: false,
					message: html,
					onshown: function(dialog) {
					},
					buttons: [{
						label: 'Save',
						cssClass: 'btn-primary btn-sm',
						id: 'saveButton',
						action: function (dialogItself) {
							$('#optionButton').prop("disabled", false);
							$('#closeButton').prop("disabled", true);
							saveOptions(function() {
								dialogItself.close();
								location.reload();
							});
						}
					},
					{
						label: lang_admin_close,
						cssClass: 'btn-sm',
						id: 'closeButton',
						action: function (dialogItself) {
							$('#optionButton').prop("disabled", false);
							dialogItself.close();
						}
					}],
					onhide: function(dialogRef){
						$('#optionButton').prop("disabled", false);
					},
				});
			}
		});
	});

	$('#qslSlideshow').click(function (event) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}
		$('#qslSlideshow').prop("disabled", true);
		var id_list=[];
		elements.each(function() {
			let id = $(this).first().closest('tr').data('qsoID')
			id_list.push(id);
		});
		$.ajax({
			url: base_url + 'index.php/logbookadvanced/qslSlideshow',
			type: 'post',
			data: {
				ids: id_list,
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
							$('#qslSlideshow').prop("disabled", false);
							dialogItself.close();
						}
					}],
					onhide: function(dialogRef){
						$('#qslSlideshow').prop("disabled", false);
					},
				});
			}
		});
	});

	function dupeSearch() {
		$("#dupes").val("Y");
		$('#searchForm').submit();
	}

	function quickSearch(type) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			BootstrapDialog.alert({
				title: 'INFO',
				message: 'Select a row from the list for Quickfilter search.',
				type: BootstrapDialog.TYPE_INFO,
				closable: false,
				draggable: false,
				callback: function (result) {
				}
			});
		}
		if (nElements > 1) {
			BootstrapDialog.alert({
				title: 'WARNING',
				message: 'Only 1 row can be selected for Quickfilter!',
				type: BootstrapDialog.TYPE_WARNING,
				closable: false,
				draggable: false,
				callback: function (result) {
				}
			});
		}

		elements.each(function() {
			var currentRow = $(this).first().closest('tr');
			var col1 = '';
			var modeIndex;
			var bandIndex;
			switch (type) {
				case 'dxcc': 		col1 = currentRow.find('#dxcc').html(); col1 = col1.match(/\d/g); col1 = col1.join(""); break;
				case 'cqzone': 		col1 = currentRow.find('#cqzone').text(); break;
				case 'iota': 		col1 = currentRow.find('#iota').text(); col1 = col1.trim(); break;
				case 'state': 		col1 = currentRow.find('#state').text(); break;
				case 'dx': 			col1 = currentRow.find('.qso-dx-call, #dx').first().text(); col1 = col1.match(/^([^\s]+)/gm); break;
				case 'gridsquare': 	col1 = $(currentRow).find('#dxgrid').text(); col1 = col1.substring(0, 4); break;
				case 'sota': 		col1 = $(currentRow).find('#dxsota').text(); break;
				case 'wwff': 		col1 = $(currentRow).find('#dxwwff').text(); break;
				case 'pota': 		col1 = $(currentRow).find('#dxpota').text(); break;
				case 'operator': 	col1 = $(currentRow).find('#operator').text(); break;
				case 'mode':
					modeIndex = getVisibleColumnIndex('mode');
					col1 = modeIndex > -1 ? currentRow.find('td:eq(' + modeIndex + ')').text().trim() : '';
					break;
				case 'band':
					bandIndex = getVisibleColumnIndex('band');
					col1 = bandIndex > -1 ? currentRow.find('td:eq(' + bandIndex + ')').text().trim() : '';
					if (col1.length > 0) {
						col1 = col1.match(/\S\w*/);
					}
					break;
			}
			if (col1.length == 0) return;
			$('#searchForm').trigger("reset");
			$("#"+type).val(col1);
			$('#searchForm').submit();
		});
	}

	$('#printLabel').click(function (event) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}
		$('#printLabel').prop("disabled", true);

		$.ajax({
			url: base_url + 'index.php/logbookadvanced/startAtLabel',
			type: 'post',
			success: function (html) {
				BootstrapDialog.show({
					title: 'Start printing at which label?',
					size: BootstrapDialog.SIZE_NORMAL,
					cssClass: 'qso-dialog',
					nl2br: false,
					message: html,
					onshown: function(dialog) {
					},
					buttons: [{
						label: lang_admin_close,
						action: function (dialogItself) {
							$('#printLabel').prop("disabled", false);
							dialogItself.close();
						}
					}],
					onhide: function(dialogRef){
						$('#printLabel').prop("disabled", false);
					},
				});
			}
		});
	});

	$('#searchForm').on('reset', function(e) {
		$("#dupes").val("");
		setTimeout(function() {
			updateActiveFilterBadges();
			$('#searchForm').submit();
		});
	});

	function handleQsl(sent, method, tag) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}
		$('#'+tag).prop("disabled", true);
		var id_list=[];
		elements.each(function() {
			let id = $(this).first().closest('tr').data('qsoID')
			id_list.push(id);
		});
		$.ajax({
			url: base_url + 'index.php/logbookadvanced/update_qsl',
			type: 'post',
			data: {'id': JSON.stringify(id_list, null, 2),
				'sent' : sent,
				'method' : method
			},
			success: function(data) {
				if (data !== []) {
					$.each(data, function(k, v) {
						updateRow(this);
						unselectQsoID(this.qsoID);
					});
				}
				$('#'+tag).prop("disabled", false);
			}
		});
	}

	function handleQslReceived(sent, method, tag) {
		var elements = $('#qsoList tbody input:checked');
		var nElements = elements.length;
		if (nElements == 0) {
			return;
		}
		$('#'+tag).prop("disabled", true);
		var id_list=[];
		elements.each(function() {
			let id = $(this).first().closest('tr').data('qsoID')
			id_list.push(id);
		});
		$.ajax({
			url: base_url + 'index.php/logbookadvanced/update_qsl_received',
			type: 'post',
			data: {'id': JSON.stringify(id_list, null, 2),
				'sent' : sent,
				'method' : method
			},
			success: function(data) {
				if (data !== []) {
					$.each(data, function(k, v) {
						updateRow(this);
						unselectQsoID(this.qsoID);
					});
				}
				$('#'+tag).prop("disabled", false);
			}
		});
	}

	$('#checkBoxAll').change(function (event) {
		if (this.checked) {
			$('#qsoList tbody tr').each(function (i) {
				selectQsoID($(this).data('qsoID'))
			});
		} else {
			$('#qsoList tbody tr').each(function (i) {
				unselectQsoID($(this).data('qsoID'))
			});
		}
		setAdvancedSearchStatus();
	});

	$('#searchForm').submit();
});

function printlabel() {
	var id_list=[];
	var elements = $('#qsoList tbody input:checked');
	var nElements = elements.length;

	elements.each(function() {
		let id = $(this).first().closest('tr').data('qsoID')
		id_list.push(id);
	});
	$.ajax({
		url: base_url + 'index.php/labels/printids',
		type: 'post',
		data: {'id': JSON.stringify(id_list, null, 2),
				'startat': $('#startat').val(),
				'grid': $('#gridlabel')[0].checked,
				'via': $('#via')[0].checked,
			},
		xhr:function(){
			var xhr = new XMLHttpRequest();
			xhr.responseType= 'blob'
			return xhr;
		},
		success: function(data) {
			$.each(BootstrapDialog.dialogs, function(id, dialog){
				dialog.close();
			});
			if(data){
				var file = new Blob([data], {type: 'application/pdf'});
				var fileURL = URL.createObjectURL(file);
				window.open(fileURL);
			}
			$.each(id_list, function(k, v) {
				unselectQsoID(this);
			});
			$('#printLabel').prop("disabled", false);
		},
		error: function (data) {
			BootstrapDialog.alert({
				title: 'ERROR',
				message: 'Something went wrong with label print. Go to labels and check if you have defined a label, and that it is set for print!',
				type: BootstrapDialog.TYPE_DANGER,
				closable: false,
				draggable: false,
				callback: function (result) {
				}
			});
			$.each(id_list, function(k, v) {
				unselectQsoID(this);
			});
			$('#printLabel').prop("disabled", false);
		},
	});
}

function mapQsos(form) {
	$('#mapButton').prop("disabled", true);

	var id_list=[];
	var elements = $('#qsoList tbody input:checked');
	var nElements = elements.length;

	elements.each(function() {
		let id = $(this).first().closest('tr').data('qsoID')
		id_list.push(id);
		unselectQsoID(id);
	});

	$('#qsoTableCard').addClass('d-none');
	$('#tableViewButton').removeClass('active').attr('aria-pressed', 'false');
	$('#mapButton').addClass('active').attr('aria-pressed', 'true');
	$("#qsoList").attr("Hidden", true);
	$("#qsoList_wrapper").attr("Hidden", true);
	$("#qsoList_info").attr("Hidden", true);

	var amap = $('#advancedmap').val();
	if (amap == undefined) {
		$(".qso_manager").append('<div id="advancedmap"></div>');
	}

	if (id_list.length > 0) {
		$.ajax({
			url: base_url + 'index.php/logbookadvanced/mapSelectedQsos',
			type: 'post',
			data: {
				ids: id_list
			},
			success: function(data) {
				loadMap(data);
			},
			error: function() {
				$('#mapButton').prop("disabled", false);
			},
		});
	} else {
		$.ajax({
			url: base_url + 'index.php/logbookadvanced/mapQsos',
			type: 'post',
			data: {
				dateFrom: form.dateFrom.value,
				dateTo: form.dateTo.value,
				de: form.de.value,
				dx: form.dx.value,
				mode: form.mode.value,
				band: form.band.value,
				qslSent: form.qslSent.value,
				qslReceived: form.qslReceived.value,
				qslSentMethod: form.qslSentMethod.value,
				qslReceivedMethod: form.qslReceivedMethod.value,
				iota: form.iota.value,
				dxcc: form.dxcc.value,
				propmode: form.selectPropagation.value,
				gridsquare: form.gridsquare.value,
				state: form.state.value,
				qsoresults: form.qsoResults.value,
				sats: form.sats.value,
				cqzone: form.cqzone.value,
				lotwSent: form.lotwSent.value,
				lotwReceived: form.lotwReceived.value,
				eqslSent: form.eqslSent.value,
				eqslReceived: form.eqslReceived.value,
				qslvia: $('[name="qslviainput"]').val(),
				sota: form.sota.value,
				pota: form.pota.value,
				operator: form.operator.value,
				wwff: form.wwff.value,
				qslimages: form.qslimages.value,
			},
			success: function(data) {
				loadMap(data);
			},
			error: function() {
				$('#mapButton').prop("disabled", false);
			},
		});
	}
};

function loadMap(data) {
	$('#mapButton').prop("disabled", false);
	var osmUrl='https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
	var osmAttrib='Map data © <a href="https://openstreetmap.org">OpenStreetMap</a> contributors';
	// If map is already initialized
	var container = L.DomUtil.get('advancedmap');

	if(container != null){
		container._leaflet_id = null;
		container.remove();
		$(".qso_manager").append('<div id="advancedmap"></div>');
	}

	var map = new L.Map('advancedmap', {
		fullscreenControl: true,
		fullscreenControlOptions: {
			position: 'topleft'
		},
	});

	L.tileLayer(
		osmUrl,
		{
			attribution: '&copy; <a href="http://openstreetmap.org">OpenStreetMap</a> contributors, <a href="http://creativecommons.org/licenses/by-sa/2.0/">CC-BY-SA</a>',
			maxZoom: 18,
			zoom: 3,
            minZoom: 2,
		}
	).addTo(map);

	map.setView([30, 0], 1.5);

	var maidenhead = L.maidenheadqrb().addTo(map);

	var osm = new L.TileLayer(osmUrl, {minZoom: 1, maxZoom: 9, attribution: osmAttrib});

	map.addLayer(osm);

	var linecolor = 'blue';

	if (isDarkModeTheme()) {
		linecolor = 'red';
	}

	var redIcon = L.icon({
		iconUrl: icon_dot_url,
		iconSize: [10, 10], // size of the icon
	});

	var counter = 0;

	$.each(data, function(k, v) {
		counter++;
		// Need to fix so that marker is placed at same place as end of line, but this only needs to be done when longitude is < -170
		if (this.latlng2[1] < -170) {
			this.latlng2[1] =  parseFloat(this.latlng2[1])+360;
		}
		if (this.latlng1[1] < -170) {
			this.latlng1[1] =  parseFloat(this.latlng1[1])+360;
		}

		var popupmessage = createContentMessage(this);
		var popupmessage2 = createContentMessageDx(this);

		var marker = L.marker([this.latlng1[0], this.latlng1[1]], {icon: redIcon}, {closeOnClick: false, autoClose: false}).addTo(map).bindPopup(popupmessage);
		marker.on('mouseover',function(ev) {
			ev.target.openPopup();
		});

		var marker2 = L.marker([this.latlng2[0], this.latlng2[1]], {icon: redIcon},{closeOnClick: false, autoClose: false}).addTo(map).bindPopup(popupmessage2);;
		marker2.on('mouseover',function(ev) {
			ev.target.openPopup();
		});

		const multiplelines = [];
		multiplelines.push(
			new L.LatLng(this.latlng1[0], this.latlng1[1]),
			new L.LatLng(this.latlng2[0], this.latlng2[1])
		)

		const geodesic = L.geodesic(multiplelines, {
			weight: 1,
			opacity: 1,
			color: linecolor,
			wrap: false,
			steps: 100
		}).addTo(map);
	});

	/*Legend specific*/
    var legend = L.control({ position: "topright" });

    legend.onAdd = function(map) {
        var div = L.DomUtil.create("div", "legend");
        div.innerHTML += "<h4>" + counter + " QSOs plotted</h4>";
        return div;
    };

    legend.addTo(map);
}

	function createContentMessage(qso) {
		var table = '<table><tbody>' +
		'<tr>' +
		'<td>' +
		'<h3>' + qso.mycallsign + '</h3>' +
		"</td></tr>" +
		'<tr>' +
		'<td>' +
		'<b>Gridsquare</b> ' + qso.mygridsquare +
		"</td></tr>";
		return (table += "</tbody></table>");
	}

	function createContentMessageDx(qso) {
		var table = '<table><tbody>' +
		'<tr>' +
		'<td><b>Callsign</b></td>' +
		'<td>' + qso.callsign + '</td>' +
		'</tr>' +
		'<tr>' +
		'<td><b>Date/time</b></td>' +
		'<td>' + qso.datetime + '</td>' +
		'</tr>' +
		'<tr>';
		if (qso.satname != "") {
			table += '<td><b>Band</b></td>' +
			'<td>' + qso.satname + '</td>' +
			'</tr>' +
			'<tr>';
		} else {
			table += '<td><b>Band</b></td>' +
			'<td>' + qso.band + '</td>' +
			'</tr>' +
			'<tr>';
		}
		table += '<td><b>Mode</b></td>' +
		'<td>' + qso.mode + '</td>' +
		'</tr>' +
		'<tr>';
		if (qso.gridsquare != undefined) {
			table += '<td><b>Gridsquare</b></td>' +
			'<td>' + qso.gridsquare + '</td>' +
			'</tr>';
		}
		if (qso.distance != undefined) {
			table += '<td><b>Distance</b></td>' +
			'<td>' + qso.distance + '</td>' +
			'</tr>';
		}
		if (qso.bearing != undefined) {
			table += '<td><b>Bearing</b></td>' +
			'<td>' + qso.bearing + '</td>' +
			'</tr>';
		}
		return (table += '</tbody></table>');
	}

	function saveOptions(onDone) {
		$('#saveButton').prop("disabled", true);
		$('#closeButton').prop("disabled", true);
		$.ajax({
			url: base_url + 'index.php/logbookadvanced/setUserOptions',
			type: 'post',
			data: {
				datetime: $('#useroptions input[name="datetime"]').is(':checked') ? true : false,
				de: $('#useroptions input[name="de"]').is(':checked') ? true : false,
				dx: $('#useroptions input[name="dx"]').is(':checked') ? true : false,
				mode: $('#useroptions input[name="mode"]').is(':checked') ? true : false,
				rsts: $('#useroptions input[name="rsts"]').is(':checked') ? true : false,
				rstr: $('#useroptions input[name="rstr"]').is(':checked') ? true : false,
				band: $('#useroptions input[name="band"]').is(':checked') ? true : false,
				myrefs: $('#useroptions input[name="myrefs"]').is(':checked') ? true : false,
				refs: $('#useroptions input[name="refs"]').is(':checked') ? true : false,
				name: $('#useroptions input[name="name"]').is(':checked') ? true : false,
				qslvia: $('#useroptions input[name="qslvia"]').is(':checked') ? true : false,
				qsl: $('#useroptions input[name="qsl"]').is(':checked') ? true : false,
				lotw: $('#useroptions input[name="lotw"]').is(':checked') ? true : false,
				eqsl: $('#useroptions input[name="eqsl"]').is(':checked') ? true : false,
				qslmsg: $('#useroptions input[name="qslmsg"]').is(':checked') ? true : false,
				dxcc: $('#useroptions input[name="dxcc"]').is(':checked') ? true : false,
				state: $('#useroptions input[name="state"]').is(':checked') ? true : false,
				cqzone: $('#useroptions input[name="cqzone"]').is(':checked') ? true : false,
				iota: $('#useroptions input[name="iota"]').is(':checked') ? true : false,
				pota: $('#useroptions input[name="pota"]').is(':checked') ? true : false,
				operator: $('#useroptions input[name="operator"]').is(':checked') ? true : false,
				stationLocation: $('#useroptions input[name="stationLocation"]').is(':checked') ? true : false,
			},
			success: function(data) {
				$('#saveButton').prop("disabled", false);
				$('#closeButton').prop("disabled", false);
				if (typeof onDone === 'function') {
					onDone();
				}
			},
			error: function() {
				$('#saveButton').prop("disabled", false);
				$('#closeButton').prop("disabled", false);
			},
		});
	}
