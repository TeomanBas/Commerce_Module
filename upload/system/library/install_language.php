<?php
namespace Opencart\System\Library;

/**
 * Reviewed local language bundles and additive data for clean installations.
 * Existing installations must never run these seeds as a migration.
 */
final class InstallLanguage {
	public const DEFAULT_CODE = 'tr-tr';
	public const ENABLED = ['tr-tr', 'en-gb', 'fr-fr'];

	/**
	 * @param string $code
	 *
	 * @return string
	 */
	public static function seedPath(string $code): string {
		if (!preg_match('/^[a-z]{2}-[a-z]{2}$/D', $code)) {
			throw new \RuntimeException('Invalid installation locale.');
		}

		return $code === 'en-gb' ? 'install/opencart-en-gb.sql' : 'install/locale/' . $code . '.sql';
	}

	/**
	 * @param string       $root
	 * @param array<mixed> $enabled
	 *
	 * @return list<string>
	 */
	public static function available(string $root, array $enabled): array {
		$languages = [];

		foreach ($enabled as $code) {
			if (!is_string($code) || !preg_match('/^[a-z]{2}-[a-z]{2}$/D', $code)) {
				continue;
			}

			$files = [
				'install/language/' . $code . '/default.php',
				'admin/language/' . $code . '/default.php',
				'catalog/language/' . $code . '/default.php',
				self::seedPath($code)
			];

			foreach ($files as $file) {
				if (!is_file($root . $file) || !is_readable($root . $file) || filesize($root . $file) === 0) {
					continue 2;
				}
			}

			$languages[] = $code;
		}

		return array_values(array_unique($languages));
	}

	/**
	 * Read all reviewed INSERT statements before making any schema changes.
	 * English is the canonical base; each additional locale supplies only its
	 * own language-specific rows, regardless of the selected default locale.
	 *
	 * @param string       $root
	 * @param array<mixed> $enabled
	 * @param string       $selected
	 *
	 * @return list<string>
	 */
	public static function statements(string $root, array $enabled, string $selected): array {
		$available = self::available($root, $enabled);

		if (count($available) !== count($enabled) || !in_array('en-gb', $available, true) || !in_array($selected, $available, true)) {
			throw new \RuntimeException('Installation locale is not available.');
		}

		$statements = self::read($root . self::seedPath('en-gb'));

		foreach ($available as $code) {
			if ($code !== 'en-gb') {
				$statements = array_merge($statements, self::read($root . self::seedPath($code)));
			}
		}

		return $statements;
	}

	/**
	 * @param string $path
	 *
	 * @return list<string>
	 */
	private static function read(string $path): array {
		$lines = file($path, FILE_IGNORE_NEW_LINES);

		if (!$lines) {
			throw new \RuntimeException('Installation locale seed is empty or unreadable.');
		}

		$statements = [];
		$sql = '';

		foreach ($lines as $line) {
			if (str_starts_with($line, 'INSERT INTO ')) {
				if ($sql || !preg_match('/^INSERT INTO `oc_[a-z0-9_]+` \(/D', $line)) {
					throw new \RuntimeException('Invalid installation seed statement.');
				}

				$sql = $line;
			} elseif ($sql) {
				$sql .= $line;
			}

			if ($sql && str_ends_with($line, ');')) {
				$statements[] = $sql;
				$sql = '';
			}
		}

		if ($sql || !$statements) {
			throw new \RuntimeException('Incomplete installation seed.');
		}

		return $statements;
	}

	/**
	 * Check for existing application tables before creating any table.
	 *
	 * @param \Opencart\System\Library\DB $db
	 * @param string                      $prefix
	 * @param array<string>               $tables
	 *
	 * @return void
	 */
	public static function assertEmpty(DB $db, string $prefix, array $tables): void {
		if (!preg_match('/^[a-z0-9_]*$/D', $prefix)) {
			throw new \RuntimeException('Invalid database prefix.');
		}

		$query = $db->query('SELECT TABLE_NAME AS name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()');

		$existing = array_column($query->rows, 'name');

		foreach ($tables as $table) {
			if (in_array($prefix . $table, $existing, true) || in_array('oc_' . $table, $existing, true) || in_array('cm_' . $table, $existing, true)) {
				throw new \RuntimeException('Installation database already contains application tables.');
			}
		}
	}

	/**
	 * @param \Opencart\System\Library\DB $db
	 * @param string                      $prefix
	 * @param list<string>                $statements
	 * @param string                      $selected
	 * @param string                      $catalog
	 *
	 * @return void
	 */
	public static function apply(DB $db, string $prefix, array $statements, string $selected, string $catalog = 'empty'): void {
		if (!preg_match('/^[a-z0-9_]*$/D', $prefix)) {
			throw new \RuntimeException('Invalid database prefix.');
		}

		foreach ($statements as $sql) {
			if ($catalog !== 'legacy' && preg_match('/^INSERT INTO `oc_(?:(?:product|category|manufacturer|banner|filter|option|attribute)(?:_[a-z_]+)?|review|module|layout_module)`/', $sql)) {
				continue;
			}

			// Replace only the table prefix at the start, never quoted data.
			$db->query('INSERT INTO `' . $prefix . substr($sql, strlen('INSERT INTO `oc_')));
		}

		// Demo goods are never assigned a commercial tax class automatically.
		$db->query("UPDATE `" . $prefix . "product` SET `tax_class_id` = '0'");

		if ($catalog !== 'legacy') {
			$db->query("DELETE FROM `" . $prefix . "seo_url` WHERE `key` IN ('product_id', 'category_id', 'manufacturer_id')");
		}

		if ($catalog === 'studio') {
			$db->query("DELETE FROM `" . $prefix . "setting` WHERE `store_id` = 0 AND `key` = 'theme_basic_profile'");
			$db->query("INSERT INTO `" . $prefix . "setting` SET `store_id` = 0, `code` = 'theme_basic', `key` = 'theme_basic_profile', `value` = 'studio', `serialized` = 0");
			$languages = $db->query("SELECT language_id, code FROM `" . $prefix . "language`")->rows;
			$samples = [
				['demo-0', 1290, 'Luna masa lambası', 'Luna desk lamp', 'Lampe de bureau Luna'],
				['demo-1', 240, 'Ada çizgisiz defter', 'Ada notebook', 'Carnet Ada'],
				['demo-2', 320, 'Kum seramik kupa', 'Sand ceramic mug', 'Tasse en céramique Sable'],
				['demo-3', 490, 'Liman düzenleyici çanta', 'Harbor organizer pouch', 'Pochette de rangement Port']
			];

			$categories = [];
			foreach ([['Çalışma Alanı', 'Workspace', 'Espace de travail'], ['Günlük Yaşam', 'Everyday', 'Quotidien']] as $index => $names) {
				$db->query("INSERT INTO `" . $prefix . "category` SET image='', parent_id=0, sort_order=" . $index . ", status=1");
				$category_id = (int)$db->getLastId();
				$categories[] = $category_id;
				$db->query("INSERT INTO `" . $prefix . "category_path` SET category_id=" . $category_id . ", path_id=" . $category_id . ", level=0");
				$db->query("INSERT INTO `" . $prefix . "category_to_store` SET category_id=" . $category_id . ", store_id=0");

				foreach ($languages as $language) {
					$name = $db->escape($names[match ($language['code']) {
						'tr-tr' => 0,
						'fr-fr' => 2,
						default => 1
					}]);
					$db->query("INSERT INTO `" . $prefix . "category_description` SET category_id=" . $category_id . ", language_id=" . (int)$language['language_id'] . ", name='" . $name . "', description='', meta_title='" . $name . "', meta_description='', meta_keyword=''");
				}
			}

			foreach ($samples as $index => $sample) {
				$db->query("INSERT INTO `" . $prefix . "product` SET model='STUDIO-" . $index . "', quantity=12, minimum=1, subtract=1, shipping=1, status=1, image='catalog/studio/" . $sample[0] . ".jpg', price=" . $sample[1] . ", cm_price_currency='TRY', cm_price_amount=" . $sample[1] . ", cm_price_rate=1, date_available=CURDATE(), date_added=DATE_SUB(NOW(), INTERVAL " . (3 - $index) . " MINUTE), date_modified=NOW()");
				$id = (int)$db->getLastId();
				$db->query("INSERT INTO `" . $prefix . "product_to_store` SET product_id=" . $id . ", store_id=0");
				$db->query("INSERT INTO `" . $prefix . "product_to_category` SET product_id=" . $id . ", category_id=" . $categories[intdiv($index, 2)]);

				foreach ($languages as $language) {
					$name = $db->escape($sample[match ($language['code']) {
						'tr-tr' => 2,
						'fr-fr' => 4,
						default => 3
					}]);
					$db->query("INSERT INTO `" . $prefix . "product_description` SET product_id=" . $id . ", language_id=" . (int)$language['language_id'] . ", name='" . $name . "', description='" . $name . "', meta_title='" . $name . "', tag='', meta_description='', meta_keyword=''");
				}
			}
		}

		// Language selector rewrites URLs using the current locale, so every
		// enabled context needs the SEO keyword for every target locale.
		$db->query("INSERT INTO `" . $prefix . "seo_url` (`store_id`, `language_id`, `key`, `value`, `keyword`, `sort_order`) SELECT 0, source.`language_id`, 'language', target.`code`, target.`code`, -2 FROM `" . $prefix . "language` source CROSS JOIN `" . $prefix . "language` target WHERE source.`status` = '1' AND target.`status` = '1' AND NOT EXISTS (SELECT 1 FROM `" . $prefix . "seo_url` url WHERE url.`store_id` = '0' AND url.`language_id` = source.`language_id` AND url.`key` = 'language' AND url.`value` = target.`code`)");

		$db->query("UPDATE `" . $prefix . "setting` SET `value` = '" . $db->escape($selected) . "' WHERE `store_id` = '0' AND `code` = 'config' AND `key` IN ('config_language_catalog', 'config_language_admin')");
	}
}
