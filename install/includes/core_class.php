<?php

class Core {

	public static function php_literal($value) {
		if (!is_string($value)) {
			$value = '';
		}
		return var_export($value, true);
	}

	// Function to validate the post data
	function validate_post($data)
	{
		// Counter variable
		$counter = 0;

		// Validate the hostname
		if(isset($data['hostname']) AND !empty($data['hostname'])) {
			$counter++;
		}
		// Validate the username
		if(isset($data['username']) AND !empty($data['username'])) {
			$counter++;
		}
		// Validate the password
		if(isset($data['password']) AND !empty($data['password'])) {
		  // pass
		}
		// Validate the database
		if(isset($data['database']) AND !empty($data['database'])) {
			$counter++;
		}

		if (isset($data['directory']) && is_string($data['directory']) && $data['directory'] != "") {
			$directory = $data['directory'];
			if (strpos($directory, '..') !== false
				|| preg_match('#^[a-z][a-z0-9+.-]*:#i', $directory)
				|| !preg_match('#^/[A-Za-z0-9._/-]*$#', $directory)
			) {
				return false;
			}
			if (file_exists($_SERVER['DOCUMENT_ROOT'].$directory)) {
				//pass folders real
				$counter++;
			} else {
				return false;
			}
		} else {
			$counter++;
		}

		// Check if all the required fields have been entered
		if($counter == '4') {
			return true;
		}
		else {
			return false;
		}
	}

	// Function to show an error
	function show_message($type,$message) {
		return $message;
	}

	// Function to write the config file
	function write_config($data) {

		$template_path = __DIR__.'/../config/database.php';
		$output_path   = dirname(__DIR__, 2).'/application/config/database.php';

		$database_file = file_get_contents($template_path);

		$new = strtr($database_file, array(
			"'%HOSTNAME%'" => self::php_literal(isset($data['hostname']) ? $data['hostname'] : ''),
			"'%USERNAME%'" => self::php_literal(isset($data['username']) ? $data['username'] : ''),
			"'%PASSWORD%'" => self::php_literal(isset($data['password']) ? $data['password'] : ''),
			"'%DATABASE%'" => self::php_literal(isset($data['database']) ? $data['database'] : ''),
		));

		// Write the new database.php file
		$handle = fopen($output_path,'w+');

		// Chmod the file, in case the user forgot
		@chmod($output_path,0777);

		// Verify file permissions
		if(is_writable($output_path)) {

			// Write the file
			if(fwrite($handle,$new)) {
				return true;
			} else {
				return false;
			}

		} else {
			return false;
		}
	}

	// Function to write the config file
	function write_configfile($data) {

		$template_path = __DIR__.'/../config/config.php';
		$output_path   = dirname(__DIR__, 2).'/application/config/config.php';

		$config_file = file_get_contents($template_path);

		$new = strtr($config_file, array(
			'"%baselocator%"' => self::php_literal(isset($data['locator']) ? $data['locator'] : ''),
			"'%websiteurl%'" => self::php_literal(isset($data['websiteurl']) ? $data['websiteurl'] : ''),
			'"%directory%"' => self::php_literal(isset($data['directory']) ? $data['directory'] : ''),
			"'%encryption_key%'" => self::php_literal($this->generate_encryption_key()),
		));

		// Write the new config.php file
		$handle = fopen($output_path,'w+');

		// Chmod the file, in case the user forgot
		@chmod($output_path,0777);

		// Verify file permissions
		if(is_writable($output_path)) {

			// Write the file
			if(fwrite($handle,$new)) {
				return true;
			} else {
				return false;
			}

		} else {
			return false;
		}
	}

	// Generate a per-install encryption key for the application config.
	private function generate_encryption_key() {
		try {
			return bin2hex(random_bytes(32));
		} catch (Exception $e) {
			if (function_exists('openssl_random_pseudo_bytes')) {
				return bin2hex(openssl_random_pseudo_bytes(32));
			}

			return sha1(uniqid('', true) . mt_rand());
		}
	}

}