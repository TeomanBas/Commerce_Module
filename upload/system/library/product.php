<?php
namespace Opencart\System\Library;

/**
 * Release identity. Not loaded from database settings or request parameters.
 */
final class Product {
	public const DEFAULT_DB_PREFIX = 'cm_';
	public const PACKAGE_SUFFIX = '.cmext.zip';

	/**
	 * @var array<string, string>|null
	 */
	private static ?array $identity = null;

	/**
	 * @return array<string, string>
	 */
	private static function identity(): array {
		return self::$identity ??= require DIR_CONFIG . 'product.php';
	}

	/**
	 * @return string
	 */
	public static function id(): string {
		return self::identity()['id'];
	}

	/**
	 * @return string
	 */
	public static function name(): string {
		return self::identity()['name'];
	}

	/**
	 * @return string
	 */
	public static function version(): string {
		return self::identity()['version'];
	}

	/**
	 * Local, release-owned image asset. Missing or invalid paths use a text/no-icon fallback.
	 *
	 * @param string $key
	 * @param string $base
	 *
	 * @return string
	 */
	public static function asset(string $key, string $base): string {
		if (!in_array($key, ['logo', 'logo_compact', 'icon'], true)) {
			return '';
		}

		$path = self::identity()[$key] ?? '';

		if (!preg_match('~^image/commerce/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:png|jpg|jpeg|webp|ico)$~D', $path) || !is_file(DIR_OPENCART . $path)) {
			return '';
		}

		return rtrim($base, '/') . '/' . $path;
	}
}
