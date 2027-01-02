<?php
namespace Opencart\System\Library;

/** Untrusted ZIP structure, trusted storefront author. Nothing is extracted to the web root. */
final class CommerceThemeArchive {
	private const LIMIT = 16777216;
	private const EXPANDED = 33554432;
	private const FILE_LIMIT = 262144;

	/**
	 * Build a new immutable v2 package, never write a theme directory or database.
	 *
	 * @param string $profile
	 * @param int    $store
	 */
	public static function export(string $profile, int $store = 0): string {
		if (!CommerceTheme::valid($profile)) {
			throw new \InvalidArgumentException('Unknown theme.');
		}

		$workspace = new CommerceWorkspace($profile, $store);
		$files = $workspace->exportSources();
		$original = CommerceTheme::profiles()[$profile];
		$id = 'copy-' . substr($profile, 0, 32) . '-' . bin2hex(random_bytes(4));
		$manifest = [
			'schema_version' => 2, 'core_api' => 1, 'id' => $id,
			'name'           => substr('Copy of ' . $original['name'], 0, 60),
			'version'        => $original['version'], 'stylesheet' => '',
			'templates'      => [], 'assets' => [], 'media' => [],
			'config'         => 'config.json', 'data' => 'data.json'
		];

		foreach (array_keys($files) as $path) {
			if (str_starts_with($path, 'templates/')) {
				$route = substr($path, 10, -5);
				if (!CommerceTheme::routeName($route)) {
					throw new \InvalidArgumentException('Invalid template.');
				}
				$manifest['templates'][] = $route;
			} elseif ($path === 'assets/theme.css') {
				$manifest['stylesheet'] = $path;
			} elseif (CommerceTheme::packageAsset($path)) {
				$manifest['assets'][] = $path;
				if (str_ends_with($path, '.scss')) {
					$files[CommerceTheme::compiledPath($path)] = CommerceWorkspace::compileScss($files[$path]);
				}
			} elseif (CommerceTheme::mediaPath($path)) {
				$manifest['media'][] = $path;
			}
		}

		if (!$manifest['templates'] || count($manifest['templates']) > 1000 || count($manifest['assets']) > 500 || count($manifest['media']) > 100 || count($files) > 2103 || array_sum(array_map('strlen', $files)) > 33000000) {
			throw new \InvalidArgumentException('Theme exceeds package limits.');
		}

		$temp = tempnam(sys_get_temp_dir(), 'cm-theme-export-');
		if ($temp === false) {
			throw new \RuntimeException('Theme export unavailable.');
		}

		try {
			$zip = new \ZipArchive();
			if ($zip->open($temp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
				throw new \RuntimeException('Theme export unavailable.');
			}

			try {
				$files['theme.json'] = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
				if (strlen($files['theme.json']) > 65536) {
					throw new \InvalidArgumentException('Theme manifest too large.');
				}
				foreach ($files as $path => $source) {
					if (!$zip->addFromString($path, $source)) {
						throw new \RuntimeException('Theme export failed.');
					}
				}
			} finally {
				$closed = $zip->close();
			}

			if (!$closed) {
				throw new \RuntimeException('Theme export failed.');
			}

			clearstatcache(true, $temp);
			if (filesize($temp) > self::LIMIT) {
				throw new \RuntimeException('Theme archive too large.');
			}
			$payload = file_get_contents($temp);
			if (!is_string($payload) || $payload === '') {
				throw new \RuntimeException('Theme export failed.');
			}

			return $payload;
		} finally {
			unlink($temp);
		}
	}

	/**
	 * @param string $file
	 *
	 * @return array<string, mixed>
	 */
	public static function install(string $file): array {
		if (!is_file($file) || filesize($file) > self::LIMIT) {
			throw new \InvalidArgumentException('Invalid theme archive.');
		}

		$zip = new \ZipArchive();
		if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
			throw new \InvalidArgumentException('Invalid theme archive.');
		}

		$files = [];
		$directories = [];
		$size = 0;

		try {
			if ($zip->numFiles < 2 || $zip->numFiles > 4502) {
				throw new \InvalidArgumentException('Invalid entry count.');
			}
			for ($i = 0; $i < $zip->numFiles; $i++) {
				$info = $zip->statIndex($i);
				$name = $info['name'] ?? '';
				$length = $info['size'] ?? -1;
				$size += $length;
				if (!$zip->getExternalAttributesIndex($i, $os, $flags)) {
					throw new \InvalidArgumentException('Invalid entry attributes.');
				}
				$kind = ($flags >> 16) & 0170000;
				// Common ZIP utilities include explicit directory entries. Accept only
				// zero-length real directories, and later require declared file ancestry.
				if (str_ends_with($name, '/')) {
					if ($length !== 0 || strlen($name) > 180 || isset($directories[$name])
						|| !in_array($kind, [0, 0040000], true)
						|| !preg_match('~^(?:templates|assets|media|compiled)/(?:[a-zA-Z0-9_-]+/)*$~D', $name)) {
						throw new \InvalidArgumentException('Invalid theme directory.');
					}
					$directories[$name] = true;
					continue;
				}
				$twig = str_starts_with($name, 'templates/') && str_ends_with($name, '.twig') && CommerceTheme::routeName(substr($name, 10, -5));
				if (count($files) >= 2104 || isset($files[$name]) || $length < 0 || $length > self::FILE_LIMIT || $size > self::EXPANDED || strlen($name) > 180
					|| !in_array($kind, [0, 0100000], true) || !($name === 'theme.json' || in_array($name, CommerceThemeData::FILES, true) || $name === 'assets/theme.css' || $twig || CommerceTheme::packageAsset($name) || CommerceTheme::mediaPath($name) || preg_match('~^compiled/[a-f0-9]{64}\.css$~D', $name))) {
					throw new \InvalidArgumentException('Invalid theme entry.');
				}
				$value = $zip->getFromIndex($i, self::FILE_LIMIT + 1);
				if (!is_string($value) || strlen($value) !== $length || (CommerceTheme::mediaPath($name) ? CommerceTheme::mediaType($name, $value) === null : !preg_match('//u', $value))) {
					throw new \InvalidArgumentException('Invalid theme source.');
				}
				$files[$name] = $value;
			}
		} finally {
			$zip->close();
		}

		if (!isset($files['theme.json']) || strlen($files['theme.json']) > 65536) {
			throw new \InvalidArgumentException('Missing theme manifest.');
		}
		$manifest = json_decode($files['theme.json'], true, 16, JSON_THROW_ON_ERROR);
		$id = $manifest['id'] ?? '';
		$routes = $manifest['templates'] ?? null;
		$assets = $manifest['assets'] ?? [];
		$media = $manifest['media'] ?? [];
		$stylesheet = $manifest['stylesheet'] ?? null;
		if (!is_array($manifest) || ($manifest['schema_version'] ?? null) !== 2 || ($manifest['core_api'] ?? null) !== 1
			|| !is_string($id) || !preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $id) || in_array($id, ['classic', 'modern', 'studio'], true)
			|| CommerceTheme::valid($id) || !is_string($manifest['name'] ?? null) || !preg_match('/^[a-zA-Z0-9 _-]{1,60}$/D', $manifest['name'])
			|| !is_string($manifest['version'] ?? null) || !preg_match('/^\d+\.\d+\.\d+$/D', $manifest['version'])
			|| !is_array($routes) || !array_is_list($routes) || !$routes || count($routes) > 1000
			|| !is_array($assets) || !array_is_list($assets) || count($assets) > 500 || !is_array($media) || !array_is_list($media) || count($media) > 100 || !in_array($stylesheet, ['', 'assets/theme.css'], true)) {
			throw new \InvalidArgumentException('Incompatible theme manifest.');
		}
		$expected = ['theme.json' => true];
		foreach ($routes as $route) {
			if (!is_string($route) || !CommerceTheme::routeName($route) || isset($expected['templates/' . $route . '.twig'])) {
				throw new \InvalidArgumentException('Invalid theme template.');
			}
			$expected['templates/' . $route . '.twig'] = true;
		}
		foreach ($assets as $asset) {
			if (!is_string($asset) || !CommerceTheme::packageAsset($asset) || isset($expected[$asset])) {
				throw new \InvalidArgumentException('Invalid theme asset.');
			}
			$expected[$asset] = true;
			if (str_ends_with($asset, '.scss')) {
				$compiled = CommerceTheme::compiledPath($asset);
				if (!isset($files[$asset], $files[$compiled]) || !hash_equals(CommerceWorkspace::compileScss($files[$asset]), $files[$compiled])) {
					throw new \InvalidArgumentException('Invalid compiled Sass source.');
				}
				$expected[$compiled] = true;
			}
		}
		foreach ($media as $path) {
			if (!is_string($path) || !CommerceTheme::mediaPath($path) || isset($expected[$path])) {
				throw new \InvalidArgumentException('Invalid theme media.');
			}
			$expected[$path] = true;
		}
		if ($stylesheet) {
			$expected[$stylesheet] = true;
		}
		foreach (['config' => 'config.json', 'data' => 'data.json'] as $key => $document) {
			if (array_key_exists($key, $manifest)) {
				if ($manifest[$key] !== $document || !isset($files[$document])) {
					throw new \InvalidArgumentException('Invalid theme document.');
				}
				CommerceThemeData::decode($files[$document]);
				$expected[$document] = true;
			}
		}
		if (array_diff_key($expected, $files) || array_diff_key($files, $expected)) {
			throw new \InvalidArgumentException('Undeclared or missing source.');
		}

		$parents = [];
		foreach (array_keys($expected) as $path) {
			while (($slash = strrpos($path, '/')) !== false) {
				$parents[substr($path, 0, $slash + 1)] = true;
				$path = substr($path, 0, $slash);
			}
		}
		if (array_diff_key($directories, $parents)) {
			throw new \InvalidArgumentException('Undeclared theme directory.');
		}

		// Validate each Twig's compiled syntax and sandbox rules without rendering.
		// Actual include resolution happens inside the active theme at render time.
		$workspace = new CommerceWorkspace('classic', 0);
		foreach ($routes as $route) {
			$workspace->validateTemplate('templates/' . $route . '.twig', $files['templates/' . $route . '.twig']);
		}
		$directory = DIR_UPLOAD . 'theme-packages/';
		if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
			throw new \RuntimeException('Theme directory unavailable.');
		}
		$lock = fopen($directory . '.install.lock', 'c');
		if (!$lock) {
			throw new \RuntimeException('Theme directory unavailable.');
		}
		$stage = $directory . '.install-' . bin2hex(random_bytes(16));

		try {
			if (!flock($lock, LOCK_EX) || file_exists($directory . $id) || is_link($directory . $id) || file_exists(DIR_OPENCART . 'catalog/view/theme/' . $id) || !mkdir($stage, 0700)) {
				throw new \RuntimeException('Theme already exists or installation unavailable.');
			}
			foreach ($files as $path => $source) {
				$target = $stage . '/' . $path;
				if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true) && !is_dir(dirname($target))) {
					throw new \RuntimeException('Theme write failed.');
				}
				if (file_put_contents($target, $source, LOCK_EX) !== strlen($source) || !chmod($target, 0600)) {
					throw new \RuntimeException('Theme write failed.');
				}
			}
			if (!rename($stage, $directory . $id)) {
				throw new \RuntimeException('Theme installation failed.');
			}
		} finally {
			if (is_dir($stage)) {
				$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
				foreach ($iterator as $entry) {
					$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
				}
				rmdir($stage);
			}
			flock($lock, LOCK_UN);
			fclose($lock);
		}

		return ['id' => $id, 'name' => $manifest['name']];
	}
}
