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

	/**
	 * Return a relative catalog raster path only when the original file is safe to serve.
	 *
	 * @param mixed $value
	 */
	public static function adminLogoPath(mixed $value): ?string {
		if (!is_string($value) || strlen($value) > 240) {
			return null;
		}
		$path = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
		if (!preg_match('~^catalog/(?:[a-zA-Z0-9_ -]+/)*[a-zA-Z0-9_. -]+\.(?:png|jpe?g|webp|gif)$~iD', $path)) {
			return null;
		}
		$root = realpath(DIR_IMAGE);
		$file = realpath(DIR_IMAGE . $path);
		if (!$root || $file !== $root . DIRECTORY_SEPARATOR . $path || !is_file($file) || filesize($file) > 5242880) {
			return null;
		}
		$info = @getimagesize($file);
		$allowed = ['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'webp' => IMAGETYPE_WEBP, 'gif' => IMAGETYPE_GIF];
		$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		if (!$info || ($info[2] ?? null) !== $allowed[$extension] || $info[0] > 4096 || $info[1] > 4096) {
			return null;
		}

		return $path;
	}

	public static function adminLogo(mixed $value, string $base): string {
		$path = self::adminLogoPath($value);

		return $path === null ? (self::asset('logo', $base) ?: self::asset('logo_compact', $base))
			: rtrim($base, '/') . '/image/' . implode('/', array_map('rawurlencode', explode('/', $path)));
	}
}
