(function(factory) {
    if (typeof define === 'function' && define.amd) {
        define(['leaflet'], factory);
    } else if (typeof module !== 'undefined') {
        module.exports = factory(require('leaflet'));
    } else {
        factory(window.L);
    }
}(function(L) {
    if (!L) {
        return;
    }

    function toRadians(degrees) {
        return degrees * Math.PI / 180;
    }

    function toDegrees(radians) {
        return radians * 180 / Math.PI;
    }

    function normalizeAngle(degrees) {
        return ((degrees % 360) + 360) % 360;
    }

    function normalizeLongitude(longitude) {
        return ((longitude + 180) % 360 + 360) % 360 - 180;
    }

    function julianDate(date) {
        return date.getTime() / 86400000 + 2440587.5;
    }

    // Meeus low-accuracy lunar position (Astronomical Algorithms, Ch. 47).
    // Good to a fraction of a degree — fine for a dashboard map overlay.
    function lunarPosition(date) {
        var jd = julianDate(date);
        var T = (jd - 2451545.0) / 36525.0;

        var L = normalizeAngle(218.3164477 + 481267.88123421 * T
            - 0.0015786 * T * T + T * T * T / 538841.0 - T * T * T * T / 65194000.0);
        var D = normalizeAngle(297.8501921 + 445267.1114034 * T
            - 0.0018819 * T * T + T * T * T / 545868.0 - T * T * T * T / 113065000.0);
        var M = normalizeAngle(357.5291092 + 35999.0502909 * T
            - 0.0001536 * T * T + T * T * T / 24490000.0);
        var Mp = normalizeAngle(134.9633964 + 477198.8675055 * T
            + 0.0087414 * T * T + T * T * T / 69699.0 - T * T * T * T / 14712000.0);
        var F = normalizeAngle(93.2720950 + 483202.0175233 * T
            - 0.0036539 * T * T - T * T * T / 3526000.0 + T * T * T * T / 863310000.0);

        var Lr = toRadians(L);
        var Dr = toRadians(D);
        var Mr = toRadians(M);
        var Mpr = toRadians(Mp);
        var Fr = toRadians(F);

        // Longitude (arcseconds → degrees)
        var sigmaL = 6288774 * Math.sin(Mpr)
            + 1274027 * Math.sin(2 * Dr - Mpr)
            + 658314 * Math.sin(2 * Dr)
            + 213618 * Math.sin(2 * Mpr)
            - 185116 * Math.sin(Mr)
            - 114332 * Math.sin(2 * Fr)
            + 58793 * Math.sin(2 * Dr - 2 * Mpr)
            + 57066 * Math.sin(2 * Dr - Mr - Mpr)
            + 53322 * Math.sin(2 * Dr + Mpr)
            + 45758 * Math.sin(2 * Dr - Mr)
            - 40923 * Math.sin(Mr - Mpr)
            - 34720 * Math.sin(Dr)
            - 30383 * Math.sin(Mr + Mpr)
            + 15327 * Math.sin(2 * Dr - 2 * Fr)
            - 12528 * Math.sin(2 * Fr + Mpr)
            + 10980 * Math.sin(2 * Fr - Mpr);

        // Latitude (arcseconds → degrees)
        var sigmaB = 5128122 * Math.sin(Fr)
            + 280602 * Math.sin(Mpr + Fr)
            + 277693 * Math.sin(Mpr - Fr)
            + 173237 * Math.sin(2 * Dr - Fr)
            + 55413 * Math.sin(2 * Dr - Mpr + Fr)
            + 46271 * Math.sin(2 * Dr - Mpr - Fr)
            + 32573 * Math.sin(2 * Dr + Fr)
            + 17198 * Math.sin(2 * Mpr + Fr)
            + 9266 * Math.sin(2 * Dr + Mpr - Fr)
            + 8822 * Math.sin(2 * Mpr - Fr);

        var lambda = toRadians(normalizeAngle(L + sigmaL / 1000000.0));
        var beta = toRadians(sigmaB / 1000000.0);

        var epsilon = toRadians(23.439291 - 0.0130042 * T);

        var sinDec = Math.sin(beta) * Math.cos(epsilon)
            + Math.cos(beta) * Math.sin(epsilon) * Math.sin(lambda);
        var declination = Math.asin(sinDec);

        var y = Math.sin(lambda) * Math.cos(epsilon) - Math.tan(beta) * Math.sin(epsilon);
        var x = Math.cos(lambda);
        var rightAscension = Math.atan2(y, x);

        var gmst = 280.46061837 + 360.98564736629 * (jd - 2451545.0);
        var sublunarLongitude = normalizeLongitude(toDegrees(rightAscension) - gmst);

        return {
            declination: declination,
            sublunarLongitude: sublunarLongitude
        };
    }

    function limbLatitude(longitude, declination, sublunarLongitude) {
        var hourAngle = toRadians(longitude - sublunarLongitude);
        var tanDeclination = Math.tan(declination);

        if (Math.abs(tanDeclination) < 1e-10) {
            tanDeclination = tanDeclination >= 0 ? 1e-10 : -1e-10;
        }

        var latitude = Math.atan(-Math.cos(hourAngle) / tanDeclination);
        return toDegrees(latitude);
    }

    L.Moon = L.Polygon.extend({
        options: {
            time: null,
            resolution: 1,
            weight: 1.5,
            color: '#3d7ea6',
            fillColor: '#001f3f',
            fillOpacity: 0.18,
            interactive: false,
            bubblingMouseEvents: false
        },

        initialize: function(options) {
            L.setOptions(this, options);
            this._time = this.options.time || new Date();
            this._setMoonLatLngs();
        },

        setTime: function(time) {
            this._time = time || new Date();
            this._setMoonLatLngs();
            return this;
        },

        _setMoonLatLngs: function() {
            var position = lunarPosition(this._time);
            var declination = position.declination;
            // Shade where the Moon is below the horizon, matching the greyline
            // (night is dark, the lit side stays the lighter map colour).
            var moonBelowNorthPole = declination < 0;
            var resolution = Math.max(1, this.options.resolution || 2);

            var curve = [];
            for (var lon = -180; lon <= 180; lon += resolution) {
                curve.push([limbLatitude(lon, declination, position.sublunarLongitude), lon]);
            }

            if (curve[curve.length - 1][1] !== 180) {
                curve.push([limbLatitude(180, declination, position.sublunarLongitude), 180]);
            }

            // Build 3 copies at -360, 0, +360 so the overlay tiles across
            // multiple world copies when the map is zoomed out.
            var polygons = [];
            for (var offset = -360; offset <= 360; offset += 360) {
                var shiftedCurve = curve.map(function(pt) {
                    return [pt[0], pt[1] + offset];
                });
                var polygon;
                if (moonBelowNorthPole) {
                    polygon = [[90, -180 + offset]].concat(shiftedCurve).concat([[90, 180 + offset]]);
                } else {
                    polygon = [[-90, -180 + offset]].concat(shiftedCurve).concat([[-90, 180 + offset]]);
                }
                polygons.push([polygon]);
            }

            this.setLatLngs(polygons);
        }
    });

    L.moon = function(options) {
        return new L.Moon(options);
    };

    return L.Moon;
}));
