<?php
namespace Opencart\System\Library;

/**
 * Only explicitly enabled, locally installed locale bundles may be selected
 * for web installation. Translation work in progress must not select a seed.
 */
final class InstallLanguage {
	/**
	 * @param string       $root
	 * @param array<mixed> $enabled
	 *
	 * @return list<string>
	 */
	public static function available(string $root, array $enabled): array {
		$languages = [];

		foreach ($enabled as $code) {
			if (!is_string($code) || !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})+$/D', $code)) {
				continue;
			}

			$files = [
				'install/language/' . $code . '/default.php',
				'admin/language/' . $code . '/default.php',
				'catalog/language/' . $code . '/default.php',
				'install/opencart-' . $code . '.sql'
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
}
