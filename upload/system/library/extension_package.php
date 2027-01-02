<?php
namespace Opencart\System\Library;

/**
 * Native package filenames and compatibility access to already stored archives.
 */
final class ExtensionPackage {
	/**
	 * @param string $filename
	 *
	 * @return string|null
	 */
	public static function code(string $filename): ?string {
		if (!str_ends_with($filename, Product::PACKAGE_SUFFIX)) {
			return null;
		}

		$code = substr($filename, 0, -strlen(Product::PACKAGE_SUFFIX));

		return preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/D', $code) ? $code : null;
	}

	/**
	 * @param string $code
	 *
	 * @return string
	 */
	public static function archive(string $code): string {
		if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,110}$/D', $code)) {
			throw new \RuntimeException('Invalid extension code.');
		}

		$path = DIR_STORAGE . 'marketplace/' . $code;
		$native = $path . Product::PACKAGE_SUFFIX;
		$legacy = $path . '.ocmod.zip';

		return !is_file($native) && is_file($legacy) ? $legacy : $native;
	}

	/**
	 * @param string $entry
	 *
	 * @return bool
	 */
	public static function modificationDirectory(string $entry): bool {
		return str_starts_with($entry, 'modifications/') || str_starts_with($entry, 'ocmod/');
	}

	/**
	 * @param string $entry
	 *
	 * @return string|null
	 */
	public static function modificationCode(string $entry): ?string {
		if (preg_match('~^(?:modifications/([a-zA-Z0-9_-]+)\.cm\.xml|ocmod/([a-zA-Z0-9_-]+)\.ocmod\.xml)$~D', $entry, $match)) {
			return $match[1] !== '' ? $match[1] : $match[2];
		}

		return null;
	}

	/**
	 * Validate the complete archive before extraction. Structural checks do
	 * not sandbox or authenticate trusted PHP extensions.
	 *
	 * @param \ZipArchive $zip
	 * @param ?string     $expected_code
	 *
	 * @return bool
	 */
	public static function validate(\ZipArchive $zip, ?string $expected_code = null): bool {
		if ($zip->numFiles < 1 || $zip->numFiles > 10000) {
			return false;
		}

		$seen = [];
		$total = 0;

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$stat = $zip->statIndex($i);

			if (!$stat || !isset($stat['name'], $stat['size'])) {
				return false;
			}

			$name = $stat['name'];
			$path = rtrim($name, '/');
			$key = strtolower($path);

			if (!$path || strlen($path) > 512 || !preg_match('~^[a-zA-Z0-9_-][a-zA-Z0-9_. /-]*$~D', $path)
				|| isset($seen[$key]) || $stat['size'] < 0 || $stat['size'] > 32 * 1024 * 1024) {
				return false;
			}

			foreach (explode('/', $path) as $part) {
				if ($part === '' || $part === '.' || $part === '..' || str_starts_with($part, '.') || str_ends_with($part, '.') || str_ends_with($part, ' ')) {
					return false;
				}
			}

			$opsys = $attributes = 0;

			if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === \ZipArchive::OPSYS_UNIX) {
				$type = ($attributes >> 16) & 0170000;

				if ($type && !in_array($type, [0100000, 0040000], true)) {
					return false;
				}
			}

			$is_directory = str_ends_with($name, '/');

			if (str_starts_with($key, 'image/') && !$is_directory
				&& (!preg_match('/\.(png|jpe?g|gif|webp|ico|avif|bmp)$/D', $key) || preg_match('/\.(php[0-9]*|phtml|phar|cgi|pl|shtml)(\.|$)/i', $key))) {
				return false;
			}

			if (str_starts_with($key, 'system/storage/') && $key !== 'system/storage/vendor' && !str_starts_with($key, 'system/storage/vendor/')) {
				return false;
			}

			$seen[$key] = $is_directory;
			$total += $stat['size'];

			if ($total > 256 * 1024 * 1024) {
				return false;
			}
		}

		foreach ($seen as $path => $is_directory) {
			$parent = dirname($path);

			while ($parent !== '.') {
				if (isset($seen[$parent]) && !$seen[$parent]) {
					return false;
				}

				$parent = dirname($parent);
			}
		}

		$manifest = $zip->statName('install.json');

		if (!$manifest || $manifest['size'] <= 0 || $manifest['size'] > 65536 || !is_object(json_decode((string)$zip->getFromName('install.json')))) {
			return false;
		}

		// Legacy archives remain supported. New contract packages cannot touch shared paths.
		$contract = $zip->statName('extension.json');

		if (!$contract) {
			return true;
		}

		if ($contract['size'] <= 0 || $contract['size'] > 65536) {
			return false;
		}

		$data = json_decode((string)$zip->getFromName('extension.json'), true);

		if (!is_array($data) || ($data['schema_version'] ?? null) !== 1 || ($data['core_api'] ?? null) !== 1
			|| !is_string($data['id'] ?? null) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/D', $data['id'])
			|| in_array($data['id'], ['opencart', 'commerce-core', 'ocmod'], true) || ($expected_code !== null && $data['id'] !== $expected_code)
			|| !is_string($data['version'] ?? null) || !preg_match('/^\d+\.\d+\.\d+$/D', $data['version'])
			|| !is_string($data['min_php'] ?? null) || !preg_match('/^8\.[1-9](?:\.\d+)?$/D', $data['min_php']) || version_compare(PHP_VERSION, $data['min_php'], '<')
			|| ($data['dependencies'] ?? null) !== [] || ($data['migrations'] ?? null) !== []) {
			return false;
		}

		// Optional native SDK action declarations are metadata, not grants.
		// A package must not declare another extension's or a core controller's permissions.
		if (array_key_exists('permissions', $data)) {
			$permissions = $data['permissions'];
			if (!is_array($permissions) || !array_is_list($permissions) || count($permissions) > 256) {
				return false;
			}

			$actions = [];
			$prefix = 'extension/' . $data['id'] . '/';
			foreach ($permissions as $permission) {
				if (!is_string($permission)) {
					return false;
				}

				$parts = explode(' ', $permission, 2);
				$key = count($parts) === 2 ? CommerceAccess::key($parts[1], $parts[0]) : null;
				if ($key === null || isset($actions[$key])) {
					return false;
				}

				$controller = CommerceAccess::controller($key);
				if (!str_starts_with($controller, $prefix) || ($seen['admin/controller/' . substr($controller, strlen($prefix)) . '.php'] ?? true) !== false) {
					return false;
				}

				$actions[$key] = true;
			}
		}

		foreach ($seen as $path => $directory) {
			if (str_starts_with($path, 'system/storage') || (!in_array($path, ['install.json', 'extension.json'], true)
				&& !preg_match('~^(?:admin|catalog|system)(?:/|$)~D', $path))) {
				return false;
			}
		}

		return true;
	}
}
