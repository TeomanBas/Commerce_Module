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
	 *
	 * @return bool
	 */
	public static function validate(\ZipArchive $zip): bool {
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

		return $manifest && $manifest['size'] > 0 && $manifest['size'] <= 65536;
	}
}
