<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Strip dangerous markup from Summernote / diary HTML while keeping basic formatting.
 */
function sanitize_rich_html($html)
{
	$html = (string) $html;
	if ($html === '') {
		return '';
	}

	// Drop whole blocks that should never appear in notes.
	$html = preg_replace('#<(script|iframe|object|embed|form|link|meta|style|svg|math)[^>]*>.*?</\1>#is', '', $html);
	$html = preg_replace('#<(script|iframe|object|embed|form|link|meta|style|svg|math)[^>]*/?>#is', '', $html);

	$allowed = '<p><br><br/><strong><b><em><i><u><s><ul><ol><li><a><h1><h2><h3><h4><h5><h6>'
		. '<blockquote><img><span><div><table><thead><tbody><tr><th><td><hr><pre><code>';
	$html = strip_tags($html, $allowed);

	// Remove event handlers and dangerous URLs from remaining tags.
	$html = preg_replace('/\son[a-z]+\s*=\s*("|\').*?\1/iu', '', $html);
	$html = preg_replace('/\son[a-z]+\s*=\s*[^\s>]+/iu', '', $html);
	$html = preg_replace('/\s(href|src)\s*=\s*("|\')\s*javascript:[^"\']*\2/iu', ' $1="#"', $html);
	$html = preg_replace('/\s(href|src)\s*=\s*javascript:[^\s>]+/iu', ' $1="#"', $html);
	// Drop legacy IE CSS expressions / javascript URLs inside style attributes.
	$html = preg_replace_callback('/\sstyle\s*=\s*("|\')(.*?)\1/iu', function ($m) {
		if (preg_match('/expression\s*\(|javascript\s*:|behavior\s*:/i', $m[2])) {
			return '';
		}
		return ' style=' . $m[1] . $m[2] . $m[1];
	}, $html);

	return $html;
}
