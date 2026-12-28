/*
 * Used to fetch QSOs from the logbook in the awards
 */
function displayContacts(searchphrase, band, mode, type, qsl) {
    loadDataTablesAssets(function() {
        loadFancyboxAssets(function() {
            $.ajax({
                url: base_url + 'index.php/awards/qso_details_ajax',
                type: 'post',
                data: {
                    'Searchphrase': searchphrase,
                    'Band': band,
                    'Mode': mode,
                    'Type': type,
                    'QSL': qsl
                },
                success: function(html) {
                    BootstrapDialog.show({
                        title: lang_general_word_qso_data,
                        size: BootstrapDialog.SIZE_WIDE,
                        cssClass: 'qso-dialog',
                        nl2br: false,
                        message: html,
                        onshown: function(dialog) {
                            $('[data-bs-toggle="tooltip"]').tooltip();
                            initFancybox(dialog.getModalBody());
                            $('.contacttable').DataTable({
                                "pageLength": 7,
                                responsive: false,
                                ordering: false,
                                "scrollY": "550px",
                                "scrollCollapse": true,
                                "paging": true,
                                "scrollX": true,
                                "language": {
                                    url: getDataTablesLanguageUrl(),
                                },
                                dom: 'Bfrtip',
                                buttons: [
                                    'csv'
                                ]
                            });
                            $('.table-responsive .dropdown-toggle').off('mouseenter').on('mouseenter', function() {
                                showQsoActionsMenu($(this).closest('.dropdown'));
                            });
                        },
                        buttons: [{
                            label: lang_admin_close,
                            action: function(dialogItself) {
                                dialogItself.close();
                            }
                        }]
                    });
                }
            });
        });
    });
}

function displayContactsOnMap(target, searchphrase, band, mode, type, qsl) {
    loadDataTablesAssets(function() {
        loadFancyboxAssets(function() {
            $.ajax({
                url: base_url + 'index.php/awards/qso_details_ajax',
                type: 'post',
                data: {
                    'Searchphrase': searchphrase,
                    'Band': band,
                    'Mode': mode,
                    'Type': type,
                    'QSL': qsl
                },
                success: function(html) {
                    var dialog = new BootstrapDialog({
                        title: lang_general_word_qso_data,
                        size: BootstrapDialog.SIZE_WIDE,
                        cssClass: 'qso-dialog',
                        nl2br: false,
                        message: html,
                        onshown: function(dialog) {
                            $('[data-bs-toggle="tooltip"]').tooltip();
                            initFancybox(dialog.getModalBody());
                            $('.contacttable').DataTable({
                                "pageLength": 25,
                                responsive: false,
                                ordering: false,
                                "scrollY": "550px",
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
                            $('.table-responsive .dropdown-toggle').off('mouseenter').on('mouseenter', function() {
                                showQsoActionsMenu($(this).closest('.dropdown'));
                            });
                        },
                        buttons: [{
                            label: lang_admin_close,
                            action: function(dialogItself) {
                                dialogItself.close();
                            }
                        }]
                    });
                    dialog.realize();
                    target.append(dialog.getModal());
                    dialog.open();
                }
            });
        });
    });
}

function createTable(title, type) {
    const tableClass = type === 'sstv' ? 'sstvtable' : 'qsltable';
    return `<table style="width:100%" class="${tableClass} table table-sm table-bordered table-hover table-striped table-condensed">` +
        '<thead>' +
        '<tr>' +
        '<th style="text-align: center">' + title + '</th>' +
        '<th style="text-align: center"></th>' +
        '<th style="text-align: center"></th>' +
        '</tr>' +
        '</thead>' +
        '<tbody></tbody>' +
        '</table>';
}

function createTableRow(image, type) {
    const viewFunction = type === 'sstv' ? 'viewSstv' : 'viewQsl';
    const deleteFunction = type === 'sstv' ? 'deleteSstv' : 'deleteQsl';
    return '<tr><td style="text-align: center">' + image.filename + '</td>' +
        `<td id="${image.insertid}" style="text-align: center"><button onclick="${deleteFunction}(${image.insertid});" class="btn btn-sm btn-danger">Delete</button></td>` +
        `<td style="text-align: center"><button onclick="${viewFunction}('${image.filename}')" class="btn btn-sm btn-success">View</button></td>` +
        '</tr>';
}

function handleSSTVImageUpload(sstvImage) {
    const numCarouselItems = $('#sstv-carousel-indicators li').length;

    $('.sstvtable').length === 0 ? $("#sstvupload").prepend(createTable("SSTV image file", "sstv")) : null;
    $('.sstvtable tbody:last').append(createTableRow(sstvImage, "sstv"));

    const newCarouselItem = '<div class="' + (numCarouselItems === 0 ? 'active ' : '') + 'carousel-item carouselimageid_' + sstvImage.insertid + '"><img class="img-fluid w-qsl" src="' + base_url + '/assets/sstvimages/' + sstvImage.filename + '" alt="QSL picture"></div>';
    $("#sstv-carousel-inner").append(newCarouselItem);

    const newCarouselIndicator = '<li class="' + (numCarouselItems === 0 ? 'active ' : '') + '" data-bs-target="#sstvCarouselIndicators" data-bs-slide-to="' + numCarouselItems + '"></li>';
    $("#sstv-carousel-indicators").append(newCarouselIndicator);

    $("#sstvCarouselIndicators").carousel();
}

function uploadSSTV() {
    const formdata = new FormData(document.getElementById("sstvinfo"));

    $.ajax({
        url: base_url + 'index.php/sstv/uploadsstv',
        type: 'post',
        data: formdata,
        enctype: 'multipart/form-data',
        processData: false,
        contentType: false,
        success: function(data) {
            data.forEach((sstvImage) => {
                if (sstvImage.status == 'Success') {
                    $('.sstvimagetab').removeAttr('hidden');
                    handleSSTVImageUpload(sstvImage);
                } else if (sstvImage.status != '') {
                    $("#sstvupload").append('<div class="alert alert-danger">SSTV image:' +
                        sstvImage.error +
                        '</div>');
                }
                $("#sstvimages").val(null);
            });
        }
    });
}

function handleQslCardUpload(qslCard) {
    const numCarouselItems = $('#qsl-carousel-indicators li').length;

    $('.qsltable').length === 0 ? $("#qslupload").prepend(createTable("QSL image file", "qsl")) : null;
    $('.qsltable tbody:last').append(createTableRow(qslCard, "qsl"));

    const newCarouselItem = '<div class="' + (numCarouselItems === 0 ? 'active ' : '') + 'carousel-item carouselimageid_' + qslCard.insertid + '"><img class="img-fluid w-qsl" src="' + base_url + '/assets/qslcard/' + qslCard.filename + '" alt="QSL picture"></div>';
    $("#qsl-carousel-inner").append(newCarouselItem);

    const newCarouselIndicator = '<li class="' + (numCarouselItems === 0 ? 'active ' : '') + '" data-bs-target="#qslCarouselIndicators" data-bs-slide-to="' + numCarouselItems + '"></li>';
    $("#qsl-carousel-indicators").append(newCarouselIndicator);

    $("#qslCarouselIndicators").carousel();
}

function uploadQsl() {
    const formdata = new FormData(document.getElementById("fileinfo"));

    $.ajax({
        url: base_url + 'index.php/qsl/uploadqsl',
        type: 'post',
        data: formdata,
        enctype: 'multipart/form-data',
        processData: false,
        contentType: false,
        success: function(data) {
            const qslCard = data.status || {};
            if (data.status.front.status == 'Success') {
                handleQslCardUpload(qslCard.front);
            } else if (qslCard.front.status != '') {
                $("#qslupload").append('<div class="alert alert-danger">Front QSL Card:' +
                    qslCard.front.error +
                    '</div>');
            }

            if (qslCard.back.status == 'Success') {
                handleQslCardUpload(qslCard.back);
            } else if (qslCard.back.status != '') {
                $("#qslupload").append('<div class="alert alert-danger">\nBack QSL Card: ' +
                    qslCard.back.error +
                    '</div>');
            }

            $('.qslcardtab').removeAttr('hidden');
            $("#qslcardfront").val(null);
            $("#qslcardback").val(null);
        }
    });
}

function addQsosToQsl(filename) {
    var title = 'Add additional QSOs to a QSL Card';

    $.ajax({
        url: base_url + 'index.php/qsl/loadSearchForm',
        type: 'post',
        data: {
            'filename': filename
        },
        success: function(html) {
            BootstrapDialog.show({
                title: title,
                size: BootstrapDialog.SIZE_WIDE,
                cssClass: 'qso-search_results',
                nl2br: false,
                message: html,
                buttons: [{
                    label: lang_admin_close,
                    action: function(dialogItself) {
                        dialogItself.close();
                    }
                }]
            });
        }
    });
}

function addQsoToQsl(qsoid, filename, id) {
    $.ajax({
        url: base_url + 'index.php/qsl/addQsoToQsl',
        type: 'post',
        data: {
            'filename': filename,
            'qsoid': qsoid
        },
        success: function(html) {
            if (html.status == 'Success') {
                location.reload();
            } else {
                $(".alert").remove();
                $('#searchresult').prepend('<div class="alert alert-danger">Something went wrong. Please try again!</div>');
            }
        }
    });
}

function searchAdditionalQsos(filename) {
    $.ajax({
        url: base_url + 'index.php/qsl/searchQsos',
        type: 'post',
        data: {
            'callsign': $('#callsign').val(),
            'filename': filename
        },
        success: function(html) {
            $('#searchresult').empty();
            $('#searchresult').append(html);
        }
    });
}
