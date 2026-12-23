<?php
// Command line tool for installing opencart
// Original Author: Vineet Naik <vineet.naik@kodeplay.com> <naikvin@gmail.com>
// Updated and maintained by OpenCart
// (Currently tested on linux only)
//
// Usage:
//
//   php cli_install.php install --username    admin
//                               --email       email@example.com
//                               --password    password
//                               --http_server http://localhost/commerce/
//                               --language    en-gb
//                               --db_driver   mysqli
//                               --db_hostname localhost
//                               --db_username root
//                               --db_password pass
//                               --db_database commerce_module
//								 --db_port     3306
//                               --db_prefix   cm_
//
//                               --db_ssl_key
//                               --db_ssl_cert
//                               --db_ssl_ca
//
// Example:
//
// php c://xampp/htdocs/opencart-master/upload/install/cli_install.php install --username admin --password --email email@example.com --http_server http://localhost/opencart-master/upload/ --language en-gb --db_driver mysqli --db_hostname localhost --db_username root --db_database commerce_module-master --db_port 3306 --db_prefix cm_
//

namespace Install;

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit();
}

ini_set('display_errors', 1);

error_reporting(E_ALL);

// APPLICATION
define('APPLICATION', 'Install');

// DIR
define('DIR_OPENCART', str_replace('\\', '/', realpath(__DIR__ . '/../')) . '/');
define('DIR_APPLICATION', DIR_OPENCART . 'install/');
define('DIR_EXTENSION', DIR_OPENCART . 'extension/');
define('DIR_SYSTEM', DIR_OPENCART . 'system/');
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

// Startup
require_once(DIR_SYSTEM . 'startup.php');

// Engine
require_once(DIR_SYSTEM . 'engine/controller.php');
require_once(DIR_SYSTEM . 'engine/registry.php');

// Library
require_once(DIR_SYSTEM . 'library/request.php');
require_once(DIR_SYSTEM . 'library/response.php');
require_once(DIR_SYSTEM . 'library/db.php');
require_once(DIR_SYSTEM . 'library/db/mysqli.php');
require_once(DIR_SYSTEM . 'library/install_language.php');
require_once(DIR_SYSTEM . 'library/product.php');

// Helper
require_once(DIR_SYSTEM . 'helper/db_schema.php');

// Registry
$registry = new \Opencart\System\Engine\Registry();

// Request
$registry->set('request', new \Opencart\System\Library\Request());

// Response
$response = new \Opencart\System\Library\Response();
$response->addHeader('Content-Type: text/plain; charset=utf-8');
$registry->set('response', $response);

set_error_handler(function(int $code, string $message, string $file, int $line) {
	// PHP 8 compatible check for the @ suppression operator
	if (!(error_reporting() & $code)) {
		// Return false to let the standard PHP internal error handler take over (or do nothing)
		return false;
	}

	throw new \ErrorException($message, 0, $code, $file, $line);
});

/**
 * Class CliInstall
 *
 * @package Opencart\Install
 */
class CliInstall extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		if (isset($this->request->server['argv'])) {
			$argv = $this->request->server['argv'];
		} else {
			$argv = [];
		}

		// Just displays the path to the file
		$script = array_shift($argv);

		// Get the arguments passed with the command
		$command = array_shift($argv);

		switch ($command) {
			case 'install':
				$output = $this->install($argv);
				break;
			case 'usage':
			default:
				$output = $this->usage();
				break;
		}

		$this->response->setOutput($output);
	}

	/**
	 * Install
	 *
	 * @param array<int, string> $argv
	 *
	 * @return string
	 */
	public function install(array $argv): string {
		// Options
		$option = [
			'username'    => 'admin',
			'language'    => \Opencart\System\Library\InstallLanguage::DEFAULT_CODE,
			'db_driver'   => 'mysqli',
			'db_hostname' => 'localhost',
			'db_password' => '',
			'db_port'     => '3306',
			'db_prefix'   => \Opencart\System\Library\Product::DEFAULT_DB_PREFIX,
			'db_ssl_key'  => '',
			'db_ssl_cert' => '',
			'db_ssl_ca'   => ''
		];

		// Turn args into an array
		for ($i = 0; $i < count($argv); $i++) {
			if (substr($argv[$i], 0, 2) == '--') {
				$key = substr($argv[$i], 2);

				// If the next line also starts with -- we need to fill in a null value for the current one
				if (isset($argv[$i + 1]) && substr($argv[$i + 1], 0, 2) != '--') {
					$option[$key] = $argv[$i + 1];

					// Skip the counter by 2
					$i++;
				} else {
					$option[$key] = '';
				}
			}
		}

		// Command line is sending true and false as strings so used 1 or 0 instead.

		// Required
		$required = [
			'username',    // Already set
			'email',
			'password',
			'http_server',
			'db_driver',   // Already set
			'db_hostname',
			'db_username', // Already set
			'db_password', // Already set
			'db_database',
			'db_port',     // Already set
			'db_prefix'    // Already set
		];

		// Validation
		$missing = [];

		foreach ($required as $value) {
			if (!array_key_exists($value, $option)) {
				$missing[] = $value;
			}
		}

		if (count($missing)) {
			return 'ERROR: Following inputs were missing or invalid: ' . implode(', ', $missing) . "\n";
		}

		// Clean installation must not overwrite previous configuration.
		if (is_file(DIR_OPENCART . 'install.lock') || (is_file(DIR_OPENCART . 'config.php') && filesize(DIR_OPENCART . 'config.php')) || (is_file(DIR_OPENCART . 'admin/config.php') && filesize(DIR_OPENCART . 'admin/config.php'))) {
			return 'ERROR: Existing installation detected. Clean installation refused.' . "\n";
		}

		// Pre-installation check
		$error = '';

		if (version_compare(PHP_VERSION, '8.1', '<')) {
			$error .= 'ERROR: You need to use PHP8.1+ or above for OpenCart to work!' . "\n";
		}

		if (!ini_get('file_uploads')) {
			$error .= 'ERROR: file_uploads needs to be enabled!' . "\n";
		}

		if (ini_get('session.auto_start')) {
			$error .= 'ERROR: OpenCart will not work with session.auto_start enabled!' . "\n";
		}

		if (!extension_loaded('mysqli')) {
			$error .= 'ERROR: MySQLi extension needs to be loaded for OpenCart to work!' . "\n";
		}

		if (!extension_loaded('gd')) {
			$error .= 'ERROR: GD extension needs to be loaded for OpenCart to work!' . "\n";
		}

		if (!extension_loaded('curl')) {
			$error .= 'ERROR: CURL extension needs to be loaded for OpenCart to work!' . "\n";
		}

		if (!function_exists('openssl_encrypt')) {
			$error .= 'ERROR: OpenSSL extension needs to be loaded for OpenCart to work!' . "\n";
		}

		if (!extension_loaded('zlib')) {
			$error .= 'ERROR: ZLIB extension needs to be loaded for OpenCart to work!' . "\n";
		}

		if (!is_file(DIR_OPENCART . 'config.php')) {
			$error .= 'ERROR: config.php does not exist. You need to rename config-dist.php to config.php!' . "\n";
		} elseif (!is_writable(DIR_OPENCART . 'config.php')) {
			$error .= 'ERROR: config.php needs to be writable for OpenCart to be installed!' . "\n";
		} elseif (!is_file(DIR_OPENCART . 'admin/config.php')) {
			$error .= 'ERROR: admin/config.php does not exist. You need to rename admin/config-dist.php to admin/config.php!' . "\n";
		} elseif (!is_writable(DIR_OPENCART . 'admin/config.php')) {
			$error .= 'ERROR: admin/config.php needs to be writable for OpenCart to be installed!' . "\n";
		}

		if ($error) {
			return $error;
		}

		// Pre-installation check
		$error = '';

		if (!oc_validate_length($option['username'], 3, 20)) {
			$error .= 'ERROR: Username must be between 3 and 20 characters!' . "\n";
		}

		if ((oc_strlen($option['email']) > 96) || !filter_var($option['email'], FILTER_VALIDATE_EMAIL)) {
			$error .= 'ERROR: E-Mail Address does not appear to be valid!' . "\n";
		}

		// If not cloud then we validate the password
		if ($option['db_password']) {
			if (!oc_validate_length(html_entity_decode($option['password'], ENT_QUOTES, 'UTF-8'), 5, 20)) {
				$error .= 'ERROR: Password must be between 5 and 20 characters!' . "\n";
			}
		}

		if ($error) {
			return $error;
		}

		$db_driver = html_entity_decode($option['db_driver'], ENT_QUOTES, 'UTF-8');
		$db_hostname = html_entity_decode($option['db_hostname'], ENT_QUOTES, 'UTF-8');
		$db_username = html_entity_decode($option['db_username'], ENT_QUOTES, 'UTF-8');
		$db_password = html_entity_decode($option['db_password'], ENT_QUOTES, 'UTF-8');
		$db_database = html_entity_decode($option['db_database'], ENT_QUOTES, 'UTF-8');
		$db_port = $option['db_port'];
		$db_prefix = $option['db_prefix'];

		$db_ssl_key = html_entity_decode($option['db_ssl_key'], ENT_QUOTES, 'UTF-8');
		$db_ssl_cert = html_entity_decode($option['db_ssl_cert'], ENT_QUOTES, 'UTF-8');
		$db_ssl_ca = html_entity_decode($option['db_ssl_ca'], ENT_QUOTES, 'UTF-8');

		try {
			$statements = \Opencart\System\Library\InstallLanguage::statements(DIR_OPENCART, \Opencart\System\Library\InstallLanguage::ENABLED, $option['language']);
		} catch (\RuntimeException $e) {
			return 'ERROR: Installation locale or seed unavailable.' . "\n";
		}

		try {
			// Database
			$db = new \Opencart\System\Library\DB($db_driver, $db_hostname, $db_username, $db_password, $db_database, $db_port, $db_ssl_key, $db_ssl_cert, $db_ssl_ca);
		} catch (\Exception $e) {
			return 'Error: Could not make a database link using ' . $db_username . '@' . $db_hostname . '!' . "\n";
		}

		// Set up Database structure
		$tables = oc_db_schema();

		try {
			\Opencart\System\Library\InstallLanguage::assertEmpty($db, $db_prefix, array_column($tables, 'name'));
		} catch (\RuntimeException $e) {
			return 'ERROR: Existing application tables or invalid database prefix. Clean installation refused.' . "\n";
		}

		foreach ($tables as $table) {
			$sql = "CREATE TABLE `" . $db_prefix . $table['name'] . "` (" . "\n";

			foreach ($table['field'] as $field) {
				$sql .= "  `" . $field['name'] . "` " . $field['type'] . (!empty($field['not_null']) ? " NOT NULL" : "") . (isset($field['default']) ? " DEFAULT '" . $db->escape($field['default']) . "'" : "") . (!empty($field['auto_increment']) ? " AUTO_INCREMENT" : "") . ",\n";
			}

			if (isset($table['primary'])) {
				$primary_data = [];

				foreach ($table['primary'] as $primary) {
					$primary_data[] = "`" . $primary . "`";
				}

				$sql .= "  PRIMARY KEY (" . implode(",", $primary_data) . "),\n";
			}

			if (isset($table['index'])) {
				foreach ($table['index'] as $index) {
					$index_data = [];

					foreach ($index['key'] as $key) {
						$index_data[] = "`" . $key . "`";
					}

					$sql .= "  KEY `" . $index['name'] . "` (" . implode(",", $index_data) . "),\n";
				}
			}

			$sql = rtrim($sql, ",\n") . "\n";
			$sql .= ") ENGINE=" . $table['engine'] . " CHARSET=" . $table['charset'] . " COLLATE=" . $table['collate'] . ";\n";

			$db->query($sql);
		}

		// Shared multilingual data
		\Opencart\System\Library\InstallLanguage::apply($db, $db_prefix, $statements, $option['language'], $option['catalog'] ?? 'empty');

		$db->query("SET CHARACTER SET utf8mb4");

		$db->query("SET @@session.sql_mode = ''");

		$db->query("DELETE FROM `" . $db_prefix . "user` WHERE `user_id` = '1'");
		$db->query("INSERT INTO `" . $db_prefix . "user` SET `user_id` = '1', `user_group_id` = '1', `username` = '" . $db->escape($option['username']) . "', `password` = '" . $db->escape(password_hash(html_entity_decode($option['password'], ENT_QUOTES, 'UTF-8'), PASSWORD_DEFAULT)) . "', `firstname` = 'Mağaza', `lastname` = 'Yöneticisi', `email` = '" . $db->escape($option['email']) . "', `status` = '1', `date_added` = NOW()");

		$db->query("DELETE FROM `" . $db_prefix . "setting` WHERE `key` = 'config_email'");
		$db->query("INSERT INTO `" . $db_prefix . "setting` SET `code` = 'config', `key` = 'config_email', `value` = '" . $db->escape($option['email']) . "'");

		$db->query("DELETE FROM `" . $db_prefix . "setting` WHERE `key` = 'config_encryption'");
		$db->query("INSERT INTO `" . $db_prefix . "setting` SET `code` = 'config', `key` = 'config_encryption', `value` = '" . $db->escape(oc_token(1024)) . "'");

		$db->query("INSERT INTO `" . $db_prefix . "api` SET `username` = 'Default', `key` = '" . $db->escape(oc_token(256)) . "', `status` = 1, `date_added` = NOW(), `date_modified` = NOW()");

		$last_id = $db->getLastId();

		$db->query("DELETE FROM `" . $db_prefix . "setting` WHERE `key` = 'config_api_id'");
		$db->query("INSERT INTO `" . $db_prefix . "setting` SET `code` = 'config', `key` = 'config_api_id', `value` = '" . (int)$last_id . "'");

		// Set the current years prefix
		$db->query("UPDATE `" . $db_prefix . "setting` SET `value` = 'INV-" . date('Y') . "-00' WHERE `key` = 'config_invoice_prefix'");
		// Write config files
		$output = '<?php' . "\n";

		$output .= '// APPLICATION' . "\n";
		$output .= 'define(\'APPLICATION\', \'Catalog\');' . "\n\n";

		$output .= '// HTTP' . "\n";
		$output .= 'define(\'HTTP_SERVER\', \'' . $option['http_server'] . '\');' . "\n\n";

		$output .= '// DIR' . "\n";
		$output .= 'define(\'DIR_OPENCART\', \'' . DIR_OPENCART . '\');' . "\n";
		$output .= 'define(\'DIR_APPLICATION\', DIR_OPENCART . \'catalog/\');' . "\n";
		$output .= 'define(\'DIR_SYSTEM\', DIR_OPENCART . \'system/\');' . "\n";
		$output .= 'define(\'DIR_EXTENSION\', DIR_OPENCART . \'extension/\');' . "\n";
		$output .= 'define(\'DIR_IMAGE\', DIR_OPENCART . \'image/\');' . "\n";
		$output .= 'define(\'DIR_STORAGE\', DIR_SYSTEM . \'storage/\');' . "\n";
		$output .= 'define(\'DIR_LANGUAGE\', DIR_APPLICATION . \'language/\');' . "\n";
		$output .= 'define(\'DIR_TEMPLATE\', DIR_APPLICATION . \'view/template/\');' . "\n";
		$output .= 'define(\'DIR_CONFIG\', DIR_SYSTEM . \'config/\');' . "\n";
		$output .= 'define(\'DIR_CACHE\', DIR_STORAGE . \'cache/\');' . "\n";
		$output .= 'define(\'DIR_DOWNLOAD\', DIR_STORAGE . \'download/\');' . "\n";
		$output .= 'define(\'DIR_LOGS\', DIR_STORAGE . \'logs/\');' . "\n";
		$output .= 'define(\'DIR_SESSION\', DIR_STORAGE . \'session/\');' . "\n";
		$output .= 'define(\'DIR_UPLOAD\', DIR_STORAGE . \'upload/\');' . "\n\n";

		$output .= '// DB' . "\n";
		$output .= 'define(\'DB_DRIVER\', \'' . addslashes($option['db_driver']) . '\');' . "\n";
		$output .= 'define(\'DB_HOSTNAME\', \'' . addslashes($option['db_hostname']) . '\');' . "\n";
		$output .= 'define(\'DB_USERNAME\', \'' . addslashes($option['db_username']) . '\');' . "\n";
		$output .= 'define(\'DB_PASSWORD\', \'' . addslashes($option['db_password']) . '\');' . "\n";
		$output .= 'define(\'DB_DATABASE\', \'' . addslashes($option['db_database']) . '\');' . "\n";
		$output .= 'define(\'DB_PREFIX\', \'' . addslashes($option['db_prefix']) . '\');' . "\n";
		$output .= 'define(\'DB_PORT\', \'' . addslashes($option['db_port']) . '\');' . "\n";

		if ($option['db_ssl_key']) {
			$output .= 'define(\'DB_SSL_KEY\', \'' . addslashes($option['db_ssl_key']) . '\');' . "\n";
		}

		if ($option['db_ssl_cert']) {
			$output .= 'define(\'DB_SSL_CERT\', \'' . addslashes($option['db_ssl_cert']) . '\');' . "\n";
		}

		if ($option['db_ssl_ca']) {
			$output .= 'define(\'DB_SSL_CA\', \'' . addslashes($option['db_ssl_ca']) . '\');' . PHP_EOL . PHP_EOL;
		}

		$output .= "// Cache" . PHP_EOL;
		$output .= "define('CACHE_ENGINE', 'file'); // apc, file, mem, memcached or redis" . PHP_EOL;
		$output .= "//define('CACHE_HOSTNAME', 'unix:///home/user/.system/redis.sock');" . PHP_EOL;
		$output .= "//define('CACHE_PORT', 6379);" . PHP_EOL;
		$output .= "//define('CACHE_PREFIX', 'cm_cache_');" . PHP_EOL;
		$output .= "//define('CACHE_PASSWORD', 'secret');" . PHP_EOL;

		$file = fopen(DIR_OPENCART . 'config.php', 'w');

		fwrite($file, $output);

		fclose($file);

		$output = '<?php' . "\n";

		$output .= '// APPLICATION' . "\n";
		$output .= 'define(\'APPLICATION\', \'Admin\');' . "\n\n";

		$output .= '// HTTP' . "\n";
		$output .= 'define(\'HTTP_SERVER\', \'' . $option['http_server'] . 'admin/\');' . "\n";
		$output .= 'define(\'HTTP_CATALOG\', \'' . $option['http_server'] . '\');' . "\n";

		$output .= '// DIR' . "\n";
		$output .= 'define(\'DIR_OPENCART\', \'' . DIR_OPENCART . '\');' . "\n";
		$output .= 'define(\'DIR_APPLICATION\', DIR_OPENCART . \'admin/\');' . "\n";
		$output .= 'define(\'DIR_SYSTEM\', DIR_OPENCART . \'system/\');' . "\n";
		$output .= 'define(\'DIR_EXTENSION\', DIR_OPENCART . \'extension/\');' . "\n";
		$output .= 'define(\'DIR_IMAGE\', DIR_OPENCART . \'image/\');' . "\n";
		$output .= 'define(\'DIR_STORAGE\', DIR_SYSTEM . \'storage/\');' . "\n";
		$output .= 'define(\'DIR_CATALOG\', DIR_OPENCART . \'catalog/\');' . "\n";
		$output .= 'define(\'DIR_LANGUAGE\', DIR_APPLICATION . \'language/\');' . "\n";
		$output .= 'define(\'DIR_TEMPLATE\', DIR_APPLICATION . \'view/template/\');' . "\n";
		$output .= 'define(\'DIR_CONFIG\', DIR_SYSTEM . \'config/\');' . "\n";
		$output .= 'define(\'DIR_CACHE\', DIR_STORAGE . \'cache/\');' . "\n";
		$output .= 'define(\'DIR_DOWNLOAD\', DIR_STORAGE . \'download/\');' . "\n";
		$output .= 'define(\'DIR_LOGS\', DIR_STORAGE . \'logs/\');' . "\n";
		$output .= 'define(\'DIR_SESSION\', DIR_STORAGE . \'session/\');' . "\n";
		$output .= 'define(\'DIR_UPLOAD\', DIR_STORAGE . \'upload/\');' . "\n\n";

		$output .= '// DB' . "\n";
		$output .= 'define(\'DB_DRIVER\', \'' . addslashes($option['db_driver']) . '\');' . "\n";
		$output .= 'define(\'DB_HOSTNAME\', \'' . addslashes($option['db_hostname']) . '\');' . "\n";
		$output .= 'define(\'DB_USERNAME\', \'' . addslashes($option['db_username']) . '\');' . "\n";
		$output .= 'define(\'DB_PASSWORD\', \'' . addslashes($option['db_password']) . '\');' . "\n";
		$output .= 'define(\'DB_DATABASE\', \'' . addslashes($option['db_database']) . '\');' . "\n";
		$output .= 'define(\'DB_PREFIX\', \'' . addslashes($option['db_prefix']) . '\');' . "\n";
		$output .= 'define(\'DB_PORT\', \'' . addslashes($option['db_port']) . '\');' . "\n\n";

		if ($option['db_ssl_key']) {
			$output .= 'define(\'DB_SSL_KEY\', \'' . addslashes($option['db_ssl_key']) . '\');' . "\n";
		}

		if ($option['db_ssl_cert']) {
			$output .= 'define(\'DB_SSL_CERT\', \'' . addslashes($option['db_ssl_cert']) . '\');' . "\n";
		}

		if ($option['db_ssl_ca']) {
			$output .= 'define(\'DB_SSL_CA\', \'' . addslashes($option['db_ssl_ca']) . '\');' . PHP_EOL . PHP_EOL;
		}

		$output .= "// Cache" . PHP_EOL;
		$output .= "define('CACHE_ENGINE', 'file'); // apc, file, mem, memcached or redis" . PHP_EOL;
		$output .= "//define('CACHE_HOSTNAME', 'unix:///home/user/.system/redis.sock');" . PHP_EOL;
		$output .= "//define('CACHE_PORT', 6379);" . PHP_EOL;
		$output .= "//define('CACHE_PREFIX', 'cm_cache_');" . PHP_EOL;
		$output .= "//define('CACHE_PASSWORD', 'secret');" . PHP_EOL . PHP_EOL;

		$output .= '// OpenCart API' . "\n";
		$output .= 'define(\'OPENCART_SERVER\', \'https://www.opencart.com/\');';

		$file = fopen(DIR_OPENCART . 'admin/config.php', 'w');

		fwrite($file, $output);

		fclose($file);

		// Return success message
		$output  = 'SUCCESS! OpenCart successfully installed on your server' . "\n";
		$output .= 'Store link: ' . $option['http_server'] . "\n";
		$output .= 'Admin link: ' . $option['http_server'] . 'admin/' . "\n\n";

		return $output;
	}

	/**
	 * Usage
	 *
	 * @return string
	 */
	public function usage(): string {
		$option = implode(' ', [
			'--username',
			'admin',
			'--language',
			\Opencart\System\Library\InstallLanguage::DEFAULT_CODE,
			'--email',
			'email@example.com',
			'--password',
			'password',
			'--http_server',
			'http://localhost/commerce/',
			'--db_driver',
			'mysqli',
			'--db_hostname',
			'localhost',
			'--db_username',
			'root',
			'--db_password',
			'pass',
			'--db_database',
			'commerce_module',
			'--db_port',
			'3306',
			'--db_prefix',
			\Opencart\System\Library\Product::DEFAULT_DB_PREFIX
		]);

		$output  = 'Usage:' . "\n";
		$output .= '======' . "\n\n";
		$output .= 'php cli_install.php install ' . $option . "\n\n";

		return $output;
	}
}

// Controller
$controller = new \Install\CliInstall($registry);
$controller->index();

// Output
$response->output();
