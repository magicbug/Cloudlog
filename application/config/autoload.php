<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');
/*
| -------------------------------------------------------------------
| AUTO-LOADER
| -------------------------------------------------------------------
| This file specifies which systems should be loaded by default.
|
| In order to keep the framework as light-weight as possible only the
| absolute minimal resources are loaded by default. For example,
| the database is not connected to automatically since no assumption
| is made regarding whether you intend to use it.  This file lets
| you globally define which systems you would like loaded with every
| request.
|
| -------------------------------------------------------------------
| Instructions
| -------------------------------------------------------------------
|
| These are the things you can load automatically:
|
| 1. Packages
| 2. Libraries
| 3. Helper files
| 4. Custom config files
| 5. Language files
| 6. Models
|
*/

/*
| -------------------------------------------------------------------
|  Auto-load Packges
| -------------------------------------------------------------------
| Prototype:
|
|  $autoload['packages'] = array(APPPATH.'third_party', '/usr/local/shared');
|
*/

$autoload['packages'] = array();


/*
| -------------------------------------------------------------------
|  Auto-load Libraries
| -------------------------------------------------------------------
| These are the classes located in the system/libraries folder
| or in your application/libraries folder.
|
| Prototype:
|
|	$autoload['libraries'] = array('database', 'session', 'xmlrpc');
*/

$autoload['libraries'] = array('database', 'session', 'curl', 'OptionsLib', 'Frequency');


/*
| -------------------------------------------------------------------
|  Auto-load Helper Files
| -------------------------------------------------------------------
| Prototype:
|
|	$autoload['helper'] = array('url', 'file');
*/

$autoload['helper'] = array('url', 'security', 'language', 'qso_distance', 'qso_output', 'cron_auth', 'html_sanitize', 'media_path', 'http_method');


/*
| -------------------------------------------------------------------
|  Auto-load Config files
| -------------------------------------------------------------------
| Prototype:
|
|	$autoload['config'] = array('config1', 'config2');
|
| NOTE: This item is intended for use ONLY if you have created custom
| config files.  Otherwise, leave it blank.
|
*/

$autoload['config'] = array('cloudlog', 'bands', 'lotw');


/*
| -------------------------------------------------------------------
|  Auto-load Language files
| -------------------------------------------------------------------
| Prototype:
|
|	$autoload['language'] = array('lang1', 'lang2');
|
| NOTE: Do not include the "_lang" part of your file.  For example
| "codeigniter_lang.php" would be referenced as array('codeigniter');
|
*/

$_cl_rtr =& load_class('Router', 'core');
$_cl_class = isset($_cl_rtr->class) ? strtolower((string) $_cl_rtr->class) : '';
$_cl_method = isset($_cl_rtr->method) ? strtolower((string) $_cl_rtr->method) : '';
$_cl_skip_lang = (
    ($_cl_class === 'api' && !in_array($_cl_method, array('help', 'edit', 'generate', 'delete'), true))
    || ($_cl_class === 'radio' && $_cl_method === 'json')
    || ($_cl_class === 'rotator' && $_cl_method === 'json')
    || ($_cl_class === 'lookup' && $_cl_method === 'scp')
);

$autoload['language'] = $_cl_skip_lang ? array() : array(
    'account',
    'adif',
    'admin',
    'awards',
    'contesting',
    'eqsl',
    'export',
    'filter',
    'general_words',
    'gridsquares',
    'lotw',
    'menu',
    'notes',
    'options',
    'qslcard',
    'qso',
    'station',
    'statistics',
    'visitor'
    );

/*
| -------------------------------------------------------------------
|  Auto-load Models
| -------------------------------------------------------------------
| Prototype:
|
|	$autoload['model'] = array('model1', 'model2');
|
*/

$autoload['model'] = array('user_options_model');


/* End of file autoload.php */
/* Location: ./application/config/autoload.php */
