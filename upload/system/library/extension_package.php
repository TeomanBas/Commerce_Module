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
}
