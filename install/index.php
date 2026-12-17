<?php

$db_config_path = dirname(__DIR__).'/application/config/';

$db_file_path = $db_config_path."database.php";
$app_config_file_path = $db_config_path."config.php";
$install_lock_path = __DIR__.'/install.lock';

function delDir($dir) {
	$files = glob( $dir . '*', GLOB_MARK );
    foreach ( $files as $file ) {
        if ( substr( $file, -1 ) == '/' ) {
			if (file_exists($file)) {
            	delDir( $file );
			}
		} else {
			if (file_exists($file)) {
				unlink( $file );
			}
		}
    }
}

/**
 * Directory field must be a same-origin path (leading slash, no scheme, no ..).
 * Empty means site root "/".
 */
function safe_install_directory($directory) {
	$directory = trim((string) $directory);
	if ($directory === '' || $directory === '/') {
		return '/';
	}

	if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $directory)) {
		return false;
	}

	if ($directory[0] !== '/') {
		$directory = '/' . $directory;
	}

	if (strpos($directory, '..') !== false) {
		return false;
	}

	if (!preg_match('#^/[A-Za-z0-9._/-]*$#', $directory)) {
		return false;
	}

	if (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') {
		$docroot = realpath($_SERVER['DOCUMENT_ROOT']);
		$candidate = $_SERVER['DOCUMENT_ROOT'] . $directory;
		$resolved = realpath($candidate);
		if ($docroot === false || $resolved === false || strpos($resolved, $docroot) !== 0) {
			return false;
		}
	}

	return $directory;
}

/**
 * Website URL used only for writing config — must be http(s) without credentials.
 */
function safe_install_website_url($url) {
	$url = trim((string) $url);
	if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
		return false;
	}

	$parts = parse_url($url);
	if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
		return false;
	}

	if (isset($parts['user']) || isset($parts['pass'])) {
		return false;
	}

	$scheme = strtolower((string) $parts['scheme']);
	if ($scheme !== 'http' && $scheme !== 'https') {
		return false;
	}

	$host = strtolower((string) $parts['host']);
	$request_host = isset($_SERVER['HTTP_HOST']) ? strtolower((string) $_SERVER['HTTP_HOST']) : '';
	$request_host = preg_replace('/:\d+$/', '', $request_host);
	if ($request_host !== '' && $host !== $request_host && $host !== 'localhost' && $host !== '127.0.0.1') {
		// Allow only the host that served the installer (plus local defaults).
		return false;
	}

	$path = isset($parts['path']) ? $parts['path'] : '';
	if (strpos($path, '..') !== false) {
		return false;
	}

	$rebuild = $scheme . '://' . $parts['host'];
	if (isset($parts['port'])) {
		$rebuild .= ':' . (int) $parts['port'];
	}
	$rebuild .= $path;
	if (isset($parts['query'])) {
		$rebuild .= '?' . $parts['query'];
	}

	return $rebuild;
}

function write_install_lock($path) {
	$payload = "Cloudlog install completed at " . gmdate('c') . "\n"
		. "Remove the install/ directory from production hosts.\n";
	@file_put_contents($path, $payload);
	@chmod($path, 0644);
}

function show_install_locked() {
	header('HTTP/1.1 403 Forbidden');
	header('Content-Type: text/html; charset=utf-8');
	echo '<!DOCTYPE html><html><head><title>Install locked</title></head><body>';
	echo '<h1>Cloudlog is already installed</h1>';
	echo '<p>The installer is locked because configuration files (or <code>install/install.lock</code>) already exist.</p>';
	echo '<p><strong>Production hosts must delete the entire <code>install/</code> directory.</strong></p>';
	echo '</body></html>';
	exit;
}

$already_installed = file_exists($install_lock_path)
	|| file_exists($db_file_path)
	|| file_exists($app_config_file_path);

if ($already_installed) {
	// Best-effort self-removal; if files remain, refuse to run.
	@delDir(__DIR__.'/');
	if (file_exists(__DIR__.'/index.php') || file_exists($install_lock_path)) {
		show_install_locked();
	}
	header('Location: ../');
	exit;
}

// Only load the classes in case the user submitted the form
if($_POST) {

	// Load the classes and create the new objects
	require_once(__DIR__.'/includes/core_class.php');
	require_once(__DIR__.'/includes/database_class.php');

	$core = new Core();
	$database = new Database();

	$safe_directory = safe_install_directory(isset($_POST['directory']) ? $_POST['directory'] : '/');
	$safe_websiteurl = safe_install_website_url(isset($_POST['websiteurl']) ? $_POST['websiteurl'] : '');

	if ($safe_directory === false) {
		$message = $core->show_message('error', 'Directory must be a local path under this site (for example / or /cloudlog/), with no .. or URL scheme.');
	} elseif ($safe_websiteurl === false) {
		$message = $core->show_message('error', 'Website URL must be a same-host http or https address.');
	} else {
		$_POST['directory'] = $safe_directory;
		$_POST['websiteurl'] = $safe_websiteurl;

		// Validate the post data
		if($core->validate_post($_POST) == true)
		{

			// First create the database, then create tables, then write config file
			if($database->create_database($_POST) == false) {
				$message = $core->show_message('error',"The database could not be created, please verify your settings.");
			} else if ($database->create_tables($_POST) == false) {
				$message = $core->show_message('error',"The database tables could not be created, please verify your settings.");
			} else if ($core->write_config($_POST) == false) {
				$message = $core->show_message('error',"The database configuration file could not be written, please chmod /application/config/database.php file to 777");
			} else if ($core->write_configfile($_POST) == false) {
				$message = $core->show_message('error',"The config configuration file could not be written, please chmod /application/config/config.php file to 777");
			}

			// If no errors, lock installer and redirect (no Host-based curl)
			if(!isset($message)) {
				// Seed DXCC via CLI (update/dxcc is no longer an open HTTP URL).
				$index = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'index.php';
				$php = (defined('PHP_BINARY') && PHP_BINARY) ? PHP_BINARY : 'php';
				if (is_file($index)) {
					@exec(escapeshellarg($php) . ' ' . escapeshellarg($index) . ' update dxcc');
				}

				write_install_lock($install_lock_path);
				@delDir(__DIR__.'/');

				// Path-only redirect — never rebuild Location from HTTP_HOST.
				header('Location: ' . $safe_directory);
				echo "<h1>Install successful</h1>";
				echo "<p>If this page remains, delete the <code>install/</code> folder from the server.</p>";
				exit;
			}
		}
		else {
			$message = $core->show_message('error','Not all fields have been filled in correctly. The host, username, password, and database name are required.');
		}
	}
}

?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

		<title>Install | Cloudlog</title>

		<style type="text/css">
		  body {
		    font-size: 75%;
		    font-family: Helvetica,Arial,sans-serif;
		    width: 300px;
		    margin: 0 auto;
		  }
		  input, label {
		    display: block;
		    font-size: 18px;
		    margin: 0;
		    padding: 0;
		  }
		  label {
		    margin-top: 20px;
		  }
		  input.input_text {
		    width: 270px;
		  }
		  input#submit {
		    margin: 25px auto 0;
		    font-size: 25px;
		  }
		  fieldset {
		    padding: 15px;
		  }
		  legend {
		    font-size: 18px;
		    font-weight: bold;
		  }
		  .error {
		    background: #ffd1d1;
		    border: 1px solid #ff5858;
        padding: 4px;
		  }
		</style>
	</head>
	<body>

    <h1>Install Cloudlog</h1>
   <?php if(is_writable($db_config_path)):?>

		  <?php if(isset($message)) {echo '<p class="error">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';}?>

		  <form id="install_form" method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>">

		  <fieldset>
		  	<legend>Configuration Settings</legend>
		  	<label for="directory">Directory</label><input type="text" id="directory" value="<?php echo htmlspecialchars(str_replace("index.php", "", str_replace("/install/", "", $_SERVER['REQUEST_URI'])), ENT_QUOTES, 'UTF-8'); ?>" class="input_text" name="directory" />
		  	<label for="websiteurl">Website URL</label><input type="text" id="websiteurl" value="<?php echo htmlspecialchars((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . str_replace("index.php", "", $_SERVER['HTTP_HOST'].str_replace("/install/", "", $_SERVER['REQUEST_URI'])), ENT_QUOTES, 'UTF-8'); ?>" class="input_text" name="websiteurl" />
		  	<label for="locator">Default Gridsquare</label><input type="text" id="locator" value="IO91JS" class="input_text" name="locator" />
		  </fieldset>

		  	<br>

        <fieldset>
          <legend>Database settings</legend>
		  <label for="hostname">Hostname</label><input type="text" id="hostname" value="<?php echo htmlspecialchars(getenv('MYSQL_HOST') ?: 'localhost', ENT_QUOTES, 'UTF-8'); ?>" class="input_text" name="hostname" />
		  <label for="username">Username</label><input type="text" id="username" value="<?php echo htmlspecialchars((string) getenv('MYSQL_USER'), ENT_QUOTES, 'UTF-8'); ?>" class="input_text" name="username" />
		  <label for="password">Password</label><input type="password" id="password" value="<?php echo htmlspecialchars((string) getenv('MYSQL_PASSWORD'), ENT_QUOTES, 'UTF-8'); ?>" class="input_text" name="password" />
		  <label for="database">Database Name</label><input type="text" id="database" value="<?php echo htmlspecialchars((string) getenv('MYSQL_DATABASE'), ENT_QUOTES, 'UTF-8'); ?>" class="input_text" name="database" />
          <input type="submit" value="Install" id="submit" />
        </fieldset>
		  </form>

		 <h2>Demo User Account</h2>

		  	<ul>
		  		<li>Username: m0abc</li>
		  		<li>Password: demo</li>
		  	</ul>

		  	<p>When you login create a new admin account and delete the m0abc user account.</p>
		  	<p><strong>After install, delete the <code>install/</code> directory on production hosts.</strong></p>

	 <?php else: ?>
     <p class="error">Please make the /application/config/ folder writable. <strong>Example</strong>:<br /><br /><code>chmod -R 777 /application/config/</code><br /><br /><i>Don't forget to restore the permissions afterwards.</i></p>
	 <?php endif; ?>

	</body>
</html>
