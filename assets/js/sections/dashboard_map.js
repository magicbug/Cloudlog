$(function() {
    $('[data-bs-toggle="tooltip"]').tooltip();
});

$(document).ready(function() {
    if (!document.getElementById('map') || !window.cloudlogDashboardMapConfig) {
        return;
    }

    var cfg = window.cloudlogDashboardMapConfig;
    var q_lat = cfg.lat;
    var q_lng = cfg.lng;
    var qso_loc = cfg.qsoLoc;
    var q_zoom = 3;
    var osmUrl = cfg.osmUrl;
    var osmCopyright = cfg.osmCopyright;

    var layer = L.tileLayer(osmUrl, {
        maxZoom: 18,
        attribution: osmCopyright,
    });

    var map = L.map('map', {
        layers: [layer],
        center: [q_lat, q_lng],
        zoom: q_zoom,
        fullscreenControl: true,
        fullscreenControlOptions: {
            position: 'topleft'
        },
    });

    var markersLayer = L.layerGroup().addTo(map);

    var baseLayers = {
        "Map": layer
    };
    var overlays = {
        "QSOs": markersLayer
    };

    var greylineEnabled = Boolean(cfg.greylineEnabled);
    var greyline = L.terminator({
        color: '#4a6fa5',
        fillColor: '#001f3f',
        fillOpacity: 0.18,
        weight: 1.5,
        interactive: false
    });
    var greylineIntervalId = null;

    function refreshGreyline() {
        if (document.hidden) {
            return;
        }
        greyline.setTime(new Date());
    }

    function startGreylineUpdates() {
        if (greylineIntervalId !== null) {
            return;
        }
        refreshGreyline();
        greylineIntervalId = setInterval(refreshGreyline, 60000);
    }

    function stopGreylineUpdates() {
        if (greylineIntervalId !== null) {
            clearInterval(greylineIntervalId);
            greylineIntervalId = null;
        }
    }

    overlays["Greyline"] = greyline;

    if (greylineEnabled) {
        greyline.addTo(map);
        startGreylineUpdates();
    }

    var moonEnabled = Boolean(cfg.moonEnabled);
    var moonLayer = L.moon({
        color: '#3d7ea6',
        fillColor: '#001f3f',
        fillOpacity: 0.18,
        weight: 1.5,
        interactive: false
    });
    var moonIntervalId = null;

    function refreshMoon() {
        if (document.hidden) {
            return;
        }
        moonLayer.setTime(new Date());
    }

    function startMoonUpdates() {
        if (moonIntervalId !== null) {
            return;
        }
        refreshMoon();
        moonIntervalId = setInterval(refreshMoon, 60000);
    }

    function stopMoonUpdates() {
        if (moonIntervalId !== null) {
            clearInterval(moonIntervalId);
            moonIntervalId = null;
        }
    }

    overlays["Moon"] = moonLayer;

    if (moonEnabled) {
        moonLayer.addTo(map);
        startMoonUpdates();
    }

    L.control.layers(baseLayers, overlays, {
        collapsed: true
    }).addTo(map);

    map.on('overlayadd', function(event) {
        if (event.layer === greyline) {
            startGreylineUpdates();
        }
        if (event.layer === moonLayer) {
            startMoonUpdates();
        }
    });

    map.on('overlayremove', function(event) {
        if (event.layer === greyline) {
            stopGreylineUpdates();
        }
        if (event.layer === moonLayer) {
            stopMoonUpdates();
        }
    });

    map.on('unload', function() {
        stopGreylineUpdates();
        stopMoonUpdates();
    });

    var markers = {};

    function loadMarkers() {
        fetch(qso_loc)
            .then(response => response.json())
            .then(data => {
                if (data.error !== "No QSOs found") {
                    var newMarkers = {};
                    data.markers.forEach(marker => {
                        var key = `${marker.lat},${marker.lng}`;
                        var html = `<h3>${marker.flag}${marker.label}</h3> ${marker.html}`;
                        newMarkers[key] = marker;
                        if (!markers[key]) {
                            var icon = L.divIcon({
                                className: 'custom-icon',
                                html: `<i class="${iconsList.qso.icon}" style="color:${iconsList.qso.color}"></i>`
                            });

                            markers[key] = L.marker([marker.lat, marker.lng], {
                                    icon: icon
                                })
                                .addTo(markersLayer)
                                .bindPopup(html);
                        }
                    });
                    Object.keys(markers).forEach(key => {
                        if (!newMarkers[key]) {
                            markersLayer.removeLayer(markers[key]);
                        }
                    });
                    Object.keys(markers).forEach(key => {
                        if (newMarkers[key]) {
                            newMarkers[key] = markers[key];
                        }
                    });
                    markers = newMarkers;
                } else {
                    console.log("No QSOs found to populate dashboard map.");
                }
            });
    }

    loadMarkers();
    setInterval(function() {
        if (!document.hidden) {
            loadMarkers();
        }
    }, 15000);
});
