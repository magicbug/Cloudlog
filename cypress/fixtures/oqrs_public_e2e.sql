-- Insert-only OQRS data for Cypress (no deletes). Relies on default install user m0abc.

INSERT INTO station_profile (
	station_profile_name, station_callsign, station_gridsquare, station_city, station_iota, station_sota, user_id, oqrs, oqrs_text, oqrs_email
)
SELECT 'Cypress OQRS', 'M0ABC', 'IO91wm', 'Testville', '', '', u.user_id, 1, 'QSL via bureau', 0
FROM users u
WHERE u.user_name = 'm0abc'
AND NOT EXISTS (
	SELECT 1 FROM station_profile sp WHERE sp.user_id = u.user_id AND sp.station_profile_name = 'Cypress OQRS'
);

INSERT INTO station_logbooks (user_id, logbook_name, public_slug, public_name, public_search)
SELECT u.user_id, 'Cypress public log', 'testslug', 'M0ABC Cypress', 1
FROM users u
WHERE u.user_name = 'm0abc'
AND NOT EXISTS (SELECT 1 FROM station_logbooks WHERE public_slug = 'testslug');

INSERT INTO station_logbooks_relationship (station_logbook_id, station_location_id)
SELECT lb.logbook_id, sp.station_id
FROM station_logbooks lb
JOIN users u ON u.user_id = lb.user_id AND u.user_name = 'm0abc'
JOIN station_profile sp ON sp.user_id = u.user_id AND sp.station_profile_name = 'Cypress OQRS'
WHERE lb.public_slug = 'testslug'
AND NOT EXISTS (
	SELECT 1 FROM station_logbooks_relationship r
	WHERE r.station_logbook_id = lb.logbook_id AND r.station_location_id = sp.station_id
);

INSERT INTO TABLE_HRD_CONTACTS_V01 (station_id, COL_CALL, COL_TIME_ON, COL_BAND, COL_MODE, COL_SUBMODE, COL_QSL_SENT)
SELECT sp.station_id, 'G3OUR/B', '2024-06-01 10:00:00', '14MHz', 'SSB', '', 'N'
FROM station_profile sp
JOIN users u ON u.user_id = sp.user_id AND u.user_name = 'm0abc'
WHERE sp.station_profile_name = 'Cypress OQRS';

INSERT INTO TABLE_HRD_CONTACTS_V01 (station_id, COL_CALL, COL_TIME_ON, COL_BAND, COL_MODE, COL_SUBMODE, COL_QSL_SENT)
SELECT sp.station_id, 'G3OUR/B', '2024-06-01 14:15:00', '7MHz', 'FT8', 'FT8', 'N'
FROM station_profile sp
JOIN users u ON u.user_id = sp.user_id AND u.user_name = 'm0abc'
WHERE sp.station_profile_name = 'Cypress OQRS';

INSERT INTO options (option_name, option_value)
VALUES ('groupedSearch', 'off')
ON DUPLICATE KEY UPDATE option_value = 'off';