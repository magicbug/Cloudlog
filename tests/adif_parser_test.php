<?php
// Run with: php tests/adif_parser_test.php
error_reporting(E_ALL);
define('BASEPATH', dirname(__DIR__).'/system/');
mb_substitute_character('none'); // same as system/core/CodeIgniter.php
require dirname(__DIR__).'/application/libraries/Adif_parser.php';

function read_adif($records) {
	$file = tempnam(sys_get_temp_dir(), 'adif');
	file_put_contents($file, "Test log\n<ADIF_VER:5>3.1.4\n<EOH>\n".$records);
	$parser = new ADIF_Parser();
	$parser->load_from_file($file);
	unlink($file);
	$parser->initialize();
	$qsos = array();
	while ($record = $parser->get_record()) $qsos[] = $record;
	return $qsos;
}
function check($expected, $actual, $message) {
	if ($expected !== $actual) throw new RuntimeException($message.': '.json_encode($actual, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

$qso = array('call' => 'SV0IE', 'name' => 'Jürgen', 'qso_date' => '19940404', 'qth' => 'Köln');
$characters = '<CALL:5>SV0IE<NAME:6>Jürgen<QSO_DATE:8>19940404<QTH:4>Köln<EOR>'."\n";
$bytes = '<CALL:5>SV0IE<NAME:7>Jürgen<QSO_DATE:8>19940404<QTH:5>Köln<EOR>'."\n";
$windows = mb_convert_encoding($characters, 'Windows-1252', 'UTF-8');

check(array($qso), read_adif($characters), 'UTF-8 with the length in characters');
check(array($qso), read_adif($bytes), 'UTF-8 with the length in bytes');
check(array($qso), read_adif($windows), 'Windows-1252');
check(array($qso, $qso, $qso), read_adif($characters.$bytes.$windows), 'Log merged from several programs');
check(array($qso), read_adif("<CALL:5>SV0IE\r\n<NAME:7>Jürgen\r\n<QSO_DATE:8>19940404\r\n<QTH:5>Köln\r\n<EOR>\r\n"), 'One field on each line');

check(
	array(array('call' => 'R1ABC', 'name' => 'Александр', 'qth' => 'Москва', 'qso_date' => '20260101')),
	read_adif('<CALL:5>R1ABC <NAME:18>Александр <QTH:12>Москва <QSO_DATE:8>20260101 <EOR>'),
	'Bytes that reach over a whole field'
);
check(
	array(array('call' => 'R1ABC', 'comment' => 'Grüße <73> für <dich>', 'qso_date' => '20260101')),
	read_adif('<CALL:5>R1ABC<COMMENT:21>Grüße <73> für <dich><QSO_DATE:8>20260101<EOR>'),
	'Angle brackets inside a value'
);
check(
	array(array('call' => 'R1ABC', 'name' => 'Александр <QTH:12>', 'qso_date' => '20260101')),
	read_adif('<CALL:5>R1ABC <NAME:18>Александр <QTH:12> <QSO_DATE:8>20260101 <EOR>'),
	'Characters that end at a tag stay as they are'
);

echo "PASS: accented letters in UTF-8 and Windows-1252 logs, lengths in characters and in bytes.\n";
