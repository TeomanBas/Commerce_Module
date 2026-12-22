<?php
// CLI-only maintenance. Never execute a migration or refresh through HTTP.
if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

require dirname(__DIR__) . '/config.php';

if (!defined('DIR_SYSTEM') || !defined('DB_PREFIX')) {
	fwrite(STDERR, "A configured installation is required.\n");
	exit(1);
}

require DIR_SYSTEM . 'library/db.php';
require DIR_SYSTEM . 'library/db/mysqli.php';
require DIR_SYSTEM . 'library/commerce_price.php';
require DIR_SYSTEM . 'library/commerce_rates.php';
require DIR_SYSTEM . 'library/commerce_settings.php';
require DIR_SYSTEM . 'library/commerce_theme.php';
require DIR_SYSTEM . 'library/commerce_health.php';
require DIR_SYSTEM . 'library/commerce_inventory.php';
require DIR_SYSTEM . 'library/commerce_product_import.php';

use Opencart\System\Library\CommerceHealth;
use Opencart\System\Library\CommerceRates;
use Opencart\System\Library\CommerceSettings;
use Opencart\System\Library\DB;

if (!defined('DB_PREFIX') || !preg_match('/^[a-z0-9_]*$/D', DB_PREFIX) || DB_DRIVER !== 'mysqli') {
	fwrite(STDERR, "A configured MySQL/MariaDB installation is required.\n");
	exit(1);
}

try {
	$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT, defined('DB_SSL_KEY') ? DB_SSL_KEY : '', defined('DB_SSL_CERT') ? DB_SSL_CERT : '', defined('DB_SSL_CA') ? DB_SSL_CA : '');

	if (($argv[1] ?? '') === 'migrate') {
		if (($argv[2] ?? '') !== '--backup-confirmed') {
			throw new RuntimeException('Back up the database and stop application traffic first.');
		}

		$lock = $db->query("SELECT GET_LOCK(CONCAT('cm7:', MD5(DATABASE())), 10) AS acquired");

		if (!(int)$lock->row['acquired']) {
			throw new RuntimeException('Migration already running.');
		}

		try {
			$price_fields = [
				'cm_price_currency' => "VARCHAR(3) NOT NULL DEFAULT ''",
				'cm_price_amount'   => "DECIMAL(15,4) NOT NULL DEFAULT '0.0000'",
				'cm_price_rate'     => "DECIMAL(20,8) NOT NULL DEFAULT '1.00000000'"
			];
			$currency_fields = [
				'cm_rate_base'    => "DECIMAL(20,8) NOT NULL DEFAULT '0.00000000'",
				'cm_rate_mode'    => "VARCHAR(24) NOT NULL DEFAULT 'manual'",
				'cm_rate_checked' => "VARCHAR(10) NOT NULL DEFAULT ''"
			];

			foreach (['product' => $price_fields, 'order_product' => $price_fields, 'currency' => $currency_fields, 'tax_rule' => ['cm_basis' => "VARCHAR(12) NOT NULL DEFAULT 'net'"]] as $table => $fields) {
				foreach ($fields as $name => $definition) {
					$existing = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . DB_PREFIX . $table . "' AND COLUMN_NAME = '" . $name . "'");

					if (!$existing->num_rows) {
						$db->query("ALTER TABLE `" . DB_PREFIX . $table . "` ADD COLUMN `" . $name . "` " . $definition);
					}
				}
			}

			$db->query("UPDATE `" . DB_PREFIX . "currency` SET cm_rate_base = ROUND(1 / value, 8) WHERE cm_rate_base = 0 AND value > 0");

			$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "commerce_rate_history` (`rate_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY, `code` VARCHAR(3), `base_code` VARCHAR(3) NOT NULL DEFAULT '', `value` DECIMAL(15,8), `provider` VARCHAR(16), `rate_date` DATE, `date_added` DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

			$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "commerce_stock_movement` (`movement_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY, `order_id` INT NOT NULL, `kind` VARCHAR(12) NOT NULL, `target_id` INT NOT NULL, `quantity` INT NOT NULL, `released` TINYINT(1) NOT NULL DEFAULT 0, `date_added` DATETIME NOT NULL, `date_released` DATETIME NULL, KEY `order_id` (`order_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

			$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "commerce_order_snapshot` (`order_id` INT NOT NULL PRIMARY KEY, `currency` VARCHAR(3) NOT NULL, `amount_minor` BIGINT NOT NULL, `payload` LONGTEXT NOT NULL, `digest` CHAR(64) NOT NULL, `date_added` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

			$history_base = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . DB_PREFIX . "commerce_rate_history' AND COLUMN_NAME = 'base_code'");

			if (!$history_base->num_rows) {
				$db->query("ALTER TABLE `" . DB_PREFIX . "commerce_rate_history` ADD COLUMN base_code VARCHAR(3) NOT NULL DEFAULT ''");
			}

			$base_setting = $db->query("SELECT value FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = 'config_currency'");

			if ($base_setting->num_rows) {
				$db->query("UPDATE `" . DB_PREFIX . "commerce_rate_history` SET base_code = '" . $db->escape($base_setting->row['value']) . "' WHERE base_code = ''");
			}

			foreach (['USD' => 'US Dollar', 'EUR' => 'Euro'] as $code => $title) {
				$existing = $db->query("SELECT currency_id FROM `" . DB_PREFIX . "currency` WHERE code = '" . $code . "'");

				if (!$existing->num_rows) {
					$db->query("INSERT INTO `" . DB_PREFIX . "currency` SET title = '" . $title . "', code = '" . $code . "', symbol_left = '" . ($code === 'USD' ? '$' : '€') . "', symbol_right = '', decimal_place = 2, value = 0, status = 0, date_modified = NOW()");
				}
			}
		} finally {
			$db->query("SELECT RELEASE_LOCK(CONCAT('cm7:', MD5(DATABASE())))");
		}

		echo "Commerce schema ready; existing prices and orders preserved.\n";
	} elseif (($argv[1] ?? '') === 'rates') {
		$settings = $db->query("SELECT `key`, `value` FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` IN ('config_currency', 'config_currency_engine', 'config_currency_auto')");
		$config = array_column($settings->rows, 'value', 'key');

		if (empty($config['config_currency_auto'])) {
			CommerceHealth::recordRateHeartbeat(DIR_STORAGE, true);
			echo "Automatic refresh disabled.\n";
			exit;
		}

		$invalidate = true;

		try {
			$count = CommerceRates::refreshConfigured($db, $config['config_currency']);
			$invalidate = $count > 0;
		} finally {
			// A failed refresh may have committed other valid currencies. Idle checks do not discard caches.
			if ($invalidate) {
				foreach (glob(DIR_STORAGE . 'cache/cache.{currency,product}.*', GLOB_BRACE) ?: [] as $file) {
					if (is_file($file)) {
						unlink($file);
					}
				}
			}
		}

		CommerceHealth::recordRateHeartbeat(DIR_STORAGE, true);
		echo "Validated rates updated: " . $count . "\n";
	} elseif (in_array(($argv[1] ?? ''), ['products-preview', 'products-apply'], true)) {
		$apply = $argv[1] === 'products-apply';

		try {
			$batch = \Opencart\System\Library\CommerceProductImport::read($argv[2] ?? '');
		} catch (InvalidArgumentException $error) {
			fwrite(STDERR, $error->getMessage() . "\n");
			exit(1);
		}
		if ($apply && (($argv[3] ?? '') !== '--confirm-hash' || !hash_equals($batch['sha256'], $argv[4] ?? ''))) {
			throw new RuntimeException('Preview and approve this exact CSV before applying.');
		}
		$result = \Opencart\System\Library\CommerceProductImport::process($db, DB_PREFIX, $batch, $apply);
		if ($result['applied'] && $result['changes']) {
			foreach (glob(DIR_STORAGE . 'cache/cache.product.*') ?: [] as $file) {
				if (is_file($file)) {
					unlink($file);
				}
			}
		}
		echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
		if ($result['errors']) {
			exit(1);
		}
	} elseif (in_array(($argv[1] ?? ''), ['settings', 'health'], true)) {
		$keys = [];

		foreach (array_keys(CommerceSettings::schema()) as $key) {
			$keys[] = $db->escape($key);
		}
		$rows = $db->query("SELECT `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` IN ('" . implode("','", $keys) . "') ORDER BY setting_id");
		$settings = CommerceSettings::portable(CommerceSettings::resolve($rows->rows));

		if ($argv[1] === 'settings') {
			echo json_encode($settings, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
		} else {
			$health = CommerceHealth::inspect(DIR_OPENCART, DIR_STORAGE, !empty($settings['values']['config_currency_auto']));
			$health['settings'] = $settings['invalid'] ? 'warning' : 'ok';
			echo json_encode($health, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
		}
	} else {
		throw new RuntimeException('Use migrate --backup-confirmed, rates, settings, health, products-preview CSV or products-apply CSV --confirm-hash SHA256.');
	}
} catch (Throwable $error) {
	if (($argv[1] ?? '') === 'rates') {
		CommerceHealth::recordRateHeartbeat(DIR_STORAGE, false);
	}

	// Do not print configuration, provider response or SQL.
	fwrite(STDERR, "Commerce maintenance failed. Check arguments, backup, database, and rate availability.\n");
	exit(1);
}
