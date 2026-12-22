<?php
namespace Opencart\System\Library;

/** Resolve operator-owned theme manifests; invalid themes always fall back to native views. */
final class CommerceTheme {
	/**
	 * @return array<string, array{name: string, version: string, stylesheet: string, templates: array<int, string>}>
	 */
	public static function profiles(): array {
		$profiles = ['classic' => ['name' => 'Classic', 'version' => '1.0.0', 'stylesheet' => '', 'templates' => []]];
		$root = DIR_OPENCART . 'catalog/view/theme/';
		$contract = require DIR_CONFIG . 'commerce_themes.php';

		foreach (glob($root . '*/theme.json') ?: [] as $file) {
			$id = basename(dirname($file));

			if (!preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $id) || !self::safeFile($root, $id . '/theme.json', 65536)) {
				continue;
			}

			$data = json_decode((string)file_get_contents($file), true);

			if (!is_array($data) || ($data['schema_version'] ?? null) !== 1 || ($data['core_api'] ?? null) !== $contract['core_api']
				|| ($data['id'] ?? '') !== $id || !is_string($data['version'] ?? null) || !preg_match('/^\d+\.\d+\.\d+$/D', $data['version'])
				|| !is_string($data['name'] ?? null) || !preg_match('/^[a-zA-Z0-9 _-]{1,60}$/D', $data['name'])
				|| !in_array($data['stylesheet'] ?? null, ['', 'assets/theme.css'], true) || !is_array($data['templates'] ?? null)
				|| !array_is_list($data['templates']) || !$data['templates']) {
				continue;
			}

			$valid = true;
			$routes = [];

			foreach ($data['templates'] as $route) {
				if (!is_string($route) || !in_array($route, $contract['routes'], true) || in_array($route, $routes, true)
					|| !self::safeFile($root, $id . '/templates/' . $route . '.twig', 262144)) {
					$valid = false;

					break;
				}

				$routes[] = $route;
			}

			if (!$valid || ($data['stylesheet'] && !self::safeFile($root, $id . '/' . $data['stylesheet'], 262144))) {
				continue;
			}

			$profiles[$id] = [
				'name'       => $data['name'],
				'version'    => $data['version'],
				'stylesheet' => $data['stylesheet'] ? 'catalog/view/theme/' . $id . '/' . $data['stylesheet'] : '',
				'templates'  => $routes
			];
		}

		return $profiles;
	}

	/**
	 * @param string $root
	 * @param string $relative
	 * @param int    $limit
	 *
	 * @return bool
	 */
	private static function safeFile(string $root, string $relative, int $limit): bool {
		$base = realpath($root);
		$file = realpath($root . $relative);

		return $base && $file === $base . DIRECTORY_SEPARATOR . $relative && is_file($file) && is_readable($file)
			&& filesize($file) > 0 && filesize($file) <= $limit;
	}

	public static function valid(mixed $value): bool {
		return is_string($value) && array_key_exists($value, self::profiles());
	}

	public static function selected(mixed $value): string {
		return self::valid($value) ? $value : 'classic';
	}

	public static function stylesheet(mixed $value): string {
		return self::profiles()[self::selected($value)]['stylesheet'];
	}

	/**
	 * Code participates in Twig ArrayLoader's content cache key; existing DB/OCMOD overrides win.
	 *
	 * @param mixed  $value
	 * @param string $route
	 */
	public static function template(mixed $value, string $route): string {
		$contract = require DIR_CONFIG . 'commerce_themes.php';

		if (!in_array($route, $contract['routes'], true)) {
			return '';
		}

		$id = self::selected($value);
		$profile = self::profiles()[$id];

		if (!in_array($route, $profile['templates'], true)) {
			return '';
		}

		$root = DIR_OPENCART . 'catalog/view/theme/';
		$path = $id . '/templates/' . $route . '.twig';

		return self::safeFile($root, $path, 262144) ? (string)file_get_contents($root . $path) : '';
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
