<?php
ini_set('display_errors', 1);

error_reporting(E_ALL);

// Check if SSL
if ((isset($_SERVER['HTTPS']) && (($_SERVER['HTTPS'] == 'on') || ($_SERVER['HTTPS'] == '1'))) || $_SERVER['SERVER_PORT'] == 443) {
	$protocol = 'https://';
} elseif (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https' || !empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] == 'on') {
	$protocol = 'https://';
} else {
	$protocol = 'http://';
}

// APPLICATION
define('APPLICATION', 'Install');

// HTTP
define('HTTP_SERVER', $protocol . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/.\\') . '/');
define('HTTP_OPENCART', $protocol . $_SERVER['HTTP_HOST'] . rtrim(rtrim(dirname($_SERVER['SCRIPT_NAME']), 'install'), '/.\\') . '/');

// DIR
define('DIR_OPENCART', str_replace('\\', '/', realpath(__DIR__ . '/../') . '/'));
define('DIR_APPLICATION', DIR_OPENCART . 'install/');
define('DIR_SYSTEM', DIR_OPENCART . 'system/');
define('DIR_EXTENSION', DIR_OPENCART . 'extension/');
define('DIR_IMAGE', DIR_OPENCART . 'image/');
define('DIR_STORAGE', DIR_SYSTEM . 'storage/');
define('DIR_LANGUAGE', DIR_APPLICATION . 'language/');
define('DIR_TEMPLATE', DIR_APPLICATION . 'view/template/');
define('DIR_CONFIG', DIR_SYSTEM . 'config/');
define('DIR_CACHE', DIR_SYSTEM . 'storage/cache/');
define('DIR_DOWNLOAD', DIR_SYSTEM . 'storage/download/');
define('DIR_LOGS', DIR_SYSTEM . 'storage/logs/');
define('DIR_SESSION', DIR_SYSTEM . 'storage/session/');
define('DIR_UPLOAD', DIR_SYSTEM . 'storage/upload/');

// CM-004: reject legacy upgrade / re-install routes before framework bootstrap.
// The raw route must be an exact match; do not rely on later normalization.
$route = $_GET['route'] ?? 'install/step_1';
$configured = false;

foreach (['config.php', 'admin/config.php'] as $file) {
	$path = DIR_OPENCART . $file;

	if (is_file($path) && filesize($path) !== 0) {
		$configured = true;
	}
}

if ($configured) {
	$allowed = ['install/step_4', 'install/step_4.index'];
	$method_allowed = in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true);
} else {
	$allowed = [
		'install/step_1', 'install/step_1.index',
		'install/step_2', 'install/step_2.index', 'install/step_2.save',
		'install/step_3', 'install/step_3.index', 'install/step_3.save',
		'install/step_4', 'install/step_4.index',
		'error/not_found'
	];
	$method_allowed = true;
}

if (is_file(DIR_OPENCART . 'install.lock') || !$method_allowed || !is_string($route) || !in_array($route, $allowed, true)) {
	// Select from fixed language paths; never use a request as a file path.
	require_once DIR_SYSTEM . 'library/install_language.php';
	$requested = $_GET['language'] ?? \Opencart\System\Library\InstallLanguage::DEFAULT_CODE;
	$language = is_string($requested) && in_array($requested, \Opencart\System\Library\InstallLanguage::ENABLED, true) ? $requested : \Opencart\System\Library\InstallLanguage::DEFAULT_CODE;
	$_ = ['error_legacy_upgrade_disabled' => 'Application upgrades are disabled.'];

	require DIR_LANGUAGE . $language . '/upgrade/upgrade.php';

	http_response_code(403);
	header('Content-Type: application/json');
	echo json_encode([
		'code'  => 'updater_disabled',
		'error' => $_['error_legacy_upgrade_disabled']
	]);
	exit();
}

// Startup
require_once(DIR_SYSTEM . 'startup.php');

// Framework
require_once(DIR_SYSTEM . 'framework.php');
