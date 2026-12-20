<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Return a safe basename for stored media, or null if rejected.
 *
 * @param string $filename
 * @param array  $allowed_ext Lowercase extensions without dots
 * @return string|null
 */
function safe_media_basename($filename, $allowed_ext = array('jpg', 'jpeg', 'png', 'gif'))
{
	$filename = (string) $filename;
	if ($filename === '') {
		return null;
	}

	$base = basename(str_replace(array('\\', '/'), DIRECTORY_SEPARATOR, $filename));
	if ($base === '' || $base === '.' || $base === '..') {
		return null;
	}

	if (strpos($base, '..') !== false) {
		return null;
	}

	if (!preg_match('/^[A-Za-z0-9._-]+$/', $base)) {
		return null;
	}

	$ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
	if ($ext === '' || !in_array($ext, $allowed_ext, true)) {
		return null;
	}

	return $base;
}

/**
 * Unlink a file only if it resolves inside $directory.
 *
 * @param string $directory Absolute or relative directory (e.g. ./assets/qslcard/)
 * @param string $filename  Candidate filename (basename preferred)
 * @return bool True if a file was removed
 */
function safe_unlink_in_dir($directory, $filename)
{
	$safe = safe_media_basename($filename);
	if ($safe === null) {
		return false;
	}

	$dir_real = realpath($directory);
	if ($dir_real === false || !is_dir($dir_real)) {
		return false;
	}

	$candidate = $dir_real . DIRECTORY_SEPARATOR . $safe;
	if (!is_file($candidate)) {
		return false;
	}

	$file_real = realpath($candidate);
	if ($file_real === false) {
		return false;
	}

	$dir_prefix = $dir_real . DIRECTORY_SEPARATOR;
	if (strpos($file_real, $dir_prefix) !== 0 && $file_real !== $dir_real) {
		return false;
	}

	return @unlink($file_real);
}
