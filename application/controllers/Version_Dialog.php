<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Version_Dialog extends CI_Controller {

	public function displayVersionDialog() {
		$data = array();
		$versionDialogMode = $this->optionslib->get_option('version_dialog');
		if ($versionDialogMode == 'release_notes' || $versionDialogMode == 'both' || $versionDialogMode == 'disabled' || empty($versionDialogMode)) {
			$data = $this->load_github_release();
		}
		$this->load->view('version_dialog/index', $data);
	}

	private function load_github_release()
	{
		$version = trim((string) $this->optionslib->get_option('version'));
		$result = array(
			'current_version' => $version,
			'github_release' => null,
			'github_release_missing' => false,
			'github_release_unavailable' => false,
		);

		if ($version === '') {
			$result['github_release_unavailable'] = true;
			return $result;
		}

		$this->load->driver('cache', array('adapter' => 'file'));

		$cache_id = md5($version);
		$fresh_key = 'github_release_' . $cache_id;
		$stale_key = 'github_release_stale_' . $cache_id;
		$fail_key = 'github_release_fail_' . $cache_id;

		$fresh = $this->cache->get($fresh_key);
		if ($this->is_github_release($fresh)) {
			$result['github_release'] = $fresh;
			return $result;
		}

		if ($this->cache->get($fail_key)) {
			return $this->github_release_fallback($result, $stale_key);
		}

		$fetched = $this->fetch_github_release($version);
		if ($fetched['status'] === 'ok') {
			$this->cache->save($fresh_key, $fetched['release'], 21600);
			$this->cache->save($stale_key, $fetched['release'], 2592000);
			$this->cache->delete($fail_key);
			$result['github_release'] = $fetched['release'];
			return $result;
		}

		if ($fetched['status'] === 'missing') {
			$result['github_release_missing'] = true;
			return $result;
		}

		$this->cache->save($fail_key, 1, 600);
		return $this->github_release_fallback($result, $stale_key);
	}

	private function github_release_fallback($result, $stale_key)
	{
		$stale = $this->cache->get($stale_key);
		if ($this->is_github_release($stale)) {
			$result['github_release'] = $stale;
			return $result;
		}

		$result['github_release_unavailable'] = true;
		return $result;
	}

	private function fetch_github_release($version)
	{
		$url = 'https://api.github.com/repos/magicbug/Cloudlog/releases/tags/' . rawurlencode($version);
		$context = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'timeout' => 8,
				'ignore_errors' => true,
				'header' => "User-Agent: Cloudlog - Amateur Radio Logbook\r\nAccept: application/vnd.github+json\r\n",
			),
		));

		$response = @file_get_contents($url, false, $context);
		$status = $this->github_http_status();

		if ($response === false || $response === '') {
			return array('status' => 'error');
		}

		$data = json_decode($response, true);
		if ($status === 404) {
			return array('status' => 'missing');
		}

		if ($status !== 200 || !$this->is_github_release($data)) {
			return array('status' => 'error');
		}

		return array(
			'status' => 'ok',
			'release' => $data,
		);
	}

	private function github_http_status()
	{
		$headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : array();

		if (!is_array($headers) || empty($headers[0])) {
			return 0;
		}

		if (preg_match('/\s(\d{3})\s/', $headers[0], $matches)) {
			return (int) $matches[1];
		}

		return 0;
	}

	private function is_github_release($release)
	{
		return is_array($release) && !empty($release['tag_name']);
	}
}
