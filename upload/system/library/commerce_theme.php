<?php
namespace Opencart\System\Library;

/** Resolve installed storefront theme manifests; invalid themes always fall back to native views. */
final class CommerceTheme {
	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function profiles(): array {
		static $cached = null;
		if ($cached !== null) {
			return $cached;
		}
		$profiles = ['classic' => ['name' => 'Classic', 'version' => '1.0.0', 'stylesheet' => '', 'templates' => [], 'assets' => [], 'media' => [], 'schema_version' => 1]];
		$builtin = DIR_OPENCART . 'catalog/view/theme/';
		$private = DIR_UPLOAD . 'theme-packages/';
		$contract = require DIR_CONFIG . 'commerce_themes.php';

		foreach (array_merge(glob($builtin . '*/theme.json') ?: [], glob($private . '*/theme.json') ?: []) as $file) {
			$id = basename(dirname($file));
			$root = dirname($file, 2) . '/';
			if ($root === $private && (isset($profiles[$id]) || in_array($id, ['classic', 'modern', 'studio'], true))) {
				continue;
			}

			if (!preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $id) || !self::safeFile($root, $id . '/theme.json', 65536)) {
				continue;
			}

			$data = json_decode((string)file_get_contents($file), true);

			if (!is_array($data) || !in_array($data['schema_version'] ?? null, [1, 2], true) || ($data['core_api'] ?? null) !== $contract['core_api']
				|| ($data['id'] ?? '') !== $id || !is_string($data['version'] ?? null) || !preg_match('/^\d+\.\d+\.\d+$/D', $data['version'])
				|| !is_string($data['name'] ?? null) || !preg_match('/^[a-zA-Z0-9 _-]{1,60}$/D', $data['name'])
				|| ($root === $private && $data['schema_version'] !== 2)
				|| !in_array($data['stylesheet'] ?? null, ['', 'assets/theme.css'], true) || !is_array($data['templates'] ?? null)
				|| !array_is_list($data['templates']) || !$data['templates'] || count($data['templates']) > 1000) {
				continue;
			}

			$valid = true;
			$routes = [];

			foreach ($data['templates'] as $route) {
				if (!is_string($route) || !(($data['schema_version'] === 1 && in_array($route, $contract['routes'], true)) || ($data['schema_version'] === 2 && self::routeName($route))) || in_array($route, $routes, true)
					|| !self::safeFile($root, $id . '/templates/' . $route . '.twig', 262144, $data['schema_version'] === 2)) {
					$valid = false;

					break;
				}

				$routes[] = $route;
			}

			$assets = $data['schema_version'] === 2 ? ($data['assets'] ?? []) : [];
			if (!is_array($assets) || !array_is_list($assets) || count($assets) > 500) {
				continue;
			}
			$seen = [];
			foreach ($assets as $asset) {
				if (!is_string($asset) || !self::packageAsset($asset) || isset($seen[$asset]) || !self::safeFile($root, $id . '/' . $asset, 262144, true)) {
					$valid = false;
					break;
				}
				if (str_ends_with($asset, '.scss') && !self::safeFile($root, $id . '/' . self::compiledPath($asset), 262144, true)) {
					$valid = false;
					break;
				}
				$seen[$asset] = true;
			}

			$media = $data['schema_version'] === 2 ? ($data['media'] ?? []) : [];
			if (!is_array($media) || !array_is_list($media) || count($media) > 100 || count(array_unique($media, SORT_REGULAR)) !== count($media)) {
				continue;
			}
			foreach ($media as $path) {
				if (!is_string($path) || !self::mediaPath($path) || !self::safeFile($root, $id . '/' . $path, 262144)) {
					$valid = false;
					break;
				}
			}

			$documents = [];
			foreach (['config' => 'config.json', 'data' => 'data.json'] as $key => $relative) {
				if (array_key_exists($key, $data)) {
					if ($data['schema_version'] !== 2 || $data[$key] !== $relative || !self::safeFile($root, $id . '/' . $relative, 65536)) {
						$valid = false;
						break;
					}

					try {
						CommerceThemeData::decode((string)file_get_contents($root . $id . '/' . $relative));
						$documents[] = $relative;
					} catch (\Throwable $error) {
						$valid = false;
						break;
					}
				}
			}

			if (!$valid || ($data['stylesheet'] && !self::safeFile($root, $id . '/' . $data['stylesheet'], 262144, $data['schema_version'] === 2))) {
				continue;
			}

			$profiles[$id] = [
				'name'           => $data['name'],
				'version'        => $data['version'],
				'stylesheet'     => $data['stylesheet'] && $root === $builtin ? 'catalog/view/theme/' . $id . '/' . $data['stylesheet'] : '',
				'has_stylesheet' => (bool)$data['stylesheet'],
				'root'           => $root,
				'templates'      => $routes,
				'assets'         => $assets,
				'media'          => $media,
				'documents'      => $documents,
				'schema_version' => $data['schema_version']
			];
		}

		return $cached = $profiles;
	}

	/**
	 * @param string $root
	 * @param string $relative
	 * @param int    $limit
	 * @param bool   $allowEmpty
	 *
	 * @return bool
	 */
	private static function safeFile(string $root, string $relative, int $limit, bool $allowEmpty = false): bool {
		$base = realpath($root);
		$file = realpath($root . $relative);

		return $base && $file === $base . DIRECTORY_SEPARATOR . $relative && is_file($file) && is_readable($file)
			&& ($allowEmpty || filesize($file) > 0) && filesize($file) <= $limit;
	}

	public static function valid(mixed $value): bool {
		return is_string($value) && array_key_exists($value, self::profiles());
	}

	public static function available(mixed $value): bool {
		return self::valid($value) && !CommerceThemeLifecycle::archived($value);
	}

	public static function selected(mixed $value): string {
		return self::available($value) ? $value : 'classic';
	}

	public static function stylesheet(mixed $value): string {
		return self::profiles()[self::selected($value)]['stylesheet'];
	}

	/**
	 * Validate a storefront template route without filesystem traversal.
	 *
	 * @param string $route
	 */
	public static function routeName(string $route): bool {
		return strlen($route) <= 165 && (bool)preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', $route);
	}

	/**
	 * v2 storefront assets; Sass sources require an accompanying compiled CSS file.
	 *
	 * @param string $path
	 */
	public static function packageAsset(string $path): bool {
		return strlen($path) <= 180 && (in_array($path, ['assets/storefront.css', 'assets/storefront.js', 'assets/custom.css', 'assets/custom.js', 'assets/custom.scss'], true)
			|| (bool)preg_match('~^assets/custom/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:css|js|scss)$~D', $path));
	}

	public static function compiledPath(string $path): string {
		return 'compiled/' . hash('sha256', $path) . '.css';
	}

	public static function compiledSource(string $id, string $path): ?string {
		$profile = self::profiles()[$id] ?? null;
		if (!$profile || !str_ends_with($path, '.scss') || !in_array($path, $profile['assets'], true)) {
			return null;
		}
		$root = $profile['root'];
		$file = $id . '/' . self::compiledPath($path);

		return self::safeFile($root, $file, 262144, true) ? (string)file_get_contents($root . $file) : null;
	}

	public static function mediaPath(string $path): bool {
		return strlen($path) <= 180 && (bool)preg_match('~^media/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:png|jpg|jpeg|webp)$~D', $path);
	}

	/**
	 * Explicit raster types only; no SVG, HTML or executable content types.
	 *
	 * @param string $path
	 * @param string $source
	 */
	public static function mediaType(string $path, string $source): ?string {
		if (!self::mediaPath($path) || strlen($source) > 262144 || $source === '') {
			return null;
		}
		$type = match (pathinfo($path, PATHINFO_EXTENSION)) {
			'png' => IMAGETYPE_PNG,
			'jpg', 'jpeg' => IMAGETYPE_JPEG,
			'webp'  => IMAGETYPE_WEBP,
			default => 0
		};
		$size = @getimagesizefromstring($source);
		if (!$size || $size[2] !== $type || $size[0] < 1 || $size[1] < 1 || $size[0] > 2048 || $size[1] > 2048) {
			return null;
		}

		return image_type_to_mime_type($type);
	}

	public static function mediaSource(string $id, string $path): ?string {
		$profile = self::profiles()[$id] ?? null;
		if (!$profile || !in_array($path, $profile['media'] ?? [], true) || !self::mediaPath($path)) {
			return null;
		}
		$root = $profile['root'];
		$file = $id . '/' . $path;
		if (!self::safeFile($root, $file, 262144)) {
			return null;
		}
		$source = (string)file_get_contents($root . $file);

		return self::mediaType($path, $source) !== null ? $source : null;
	}

	public static function template(mixed $value, string $route): string {
		return self::templateSource(self::selected($value), $route) ?? '';
	}

	public static function templateSource(string $id, string $route): ?string {
		$profile = self::profiles()[$id] ?? null;
		if (!$profile || !in_array($route, $profile['templates'], true)) {
			return null;
		}
		$root = $profile['root'] ?? (DIR_OPENCART . 'catalog/view/theme/');
		$path = $id . '/templates/' . $route . '.twig';

		return self::safeFile($root, $path, 262144, ($profile['schema_version'] ?? 1) === 2) ? (string)file_get_contents($root . $path) : null;
	}

	public static function dataSource(string $id, string $document): ?string {
		$profile = self::profiles()[$id] ?? null;
		if (!$profile || !in_array($document, $profile['documents'] ?? [], true)) {
			return null;
		}
		$root = $profile['root'];
		$path = $id . '/' . $document;

		return self::safeFile($root, $path, 65536) ? (string)file_get_contents($root . $path) : null;
	}

	public static function assetSource(string $id, string $asset): ?string {
		$profile = self::profiles()[$id] ?? null;
		if (!$profile || !(in_array($asset, $profile['assets'] ?? [], true) || ($asset === 'assets/theme.css' && !empty($profile['has_stylesheet'])))) {
			return null;
		}
		$root = $profile['root'] ?? (DIR_OPENCART . 'catalog/view/theme/');
		$path = $id . '/' . $asset;

		return self::safeFile($root, $path, 262144, ($profile['schema_version'] ?? 1) === 2) ? (string)file_get_contents($root . $path) : null;
	}

	/**
	 * @param mixed $value
	 *
	 * @return array{accent: string, density: string}
	 */
	public static function appearance(mixed $value): array {
		$accent = is_array($value) ? ($value['accent'] ?? '') : '';
		$density = is_array($value) ? ($value['density'] ?? 'normal') : 'normal';

		return [
			'accent'  => is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? strtolower($accent) : '',
			'density' => in_array($density, ['normal', 'compact'], true) ? $density : 'normal'
		];
	}

	public static function validAppearance(mixed $value): bool {
		return is_array($value) && is_string($value['accent'] ?? null)
			&& ($value['accent'] === '' || (bool)preg_match('/^#[0-9a-fA-F]{6}$/D', $value['accent']))
			&& in_array($value['density'] ?? null, ['normal', 'compact'], true);
	}
}
