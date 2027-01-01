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

	// Keep known attributes only. Parse and re-serialize so browsers only see checked markup.
	$keep = array('href', 'src', 'alt', 'title', 'class', 'style', 'width', 'height', 'colspan', 'rowspan', 'target', 'rel');
	$doc = new DOMDocument();
	$old = libxml_use_internal_errors(true);
	$doc->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html);
	libxml_clear_errors();
	libxml_use_internal_errors($old);
	$body = $doc->getElementsByTagName('body')->item(0);
	if ($body === null) {
		return '';
	}
	foreach ($body->getElementsByTagName('*') as $node) {
		foreach (iterator_to_array($node->attributes) as $attr) {
			$name = strtolower($attr->nodeName);
			$value = preg_replace('/[\x00-\x20]+/', '', $attr->nodeValue);
			$bad_url = in_array($name, array('href', 'src'), true)
				&& preg_match('#^[^/?\#]*:#', $value) && !preg_match('#^(https?|mailto):#i', $value);
			$bad_style = $name === 'style' && preg_match('/expression\s*\(|javascript\s*:|behavior\s*:/i', $attr->nodeValue);
			if (!in_array($name, $keep, true) || $bad_url || $bad_style) {
				$node->removeAttribute($attr->nodeName);
			}
		}
	}
	$html = '';
	foreach ($body->childNodes as $child) {
		$html .= $doc->saveHTML($child);
	}

	return $html;
}
