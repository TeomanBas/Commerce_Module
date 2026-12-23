<?php
namespace Opencart\System\Library;

/** Store-scoped source overrides, separate from installed theme packages and core. */
final class CommerceWorkspace {
	private const LIMIT = 262144;
	private const ASSETS = ['assets/storefront.css', 'assets/storefront.js', 'assets/theme.css', 'assets/custom.css', 'assets/custom.scss', 'assets/custom.js'];

	public function __construct(private string $profile, private int $store = 0) {
		if (!preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $profile) || $store < 0) {
			throw new \InvalidArgumentException('Invalid workspace.');
		}
	}

	private function directory(): string {
		return DIR_UPLOAD . 'theme-workspaces/' . $this->store . '/' . $this->profile . '/';
	}

	private static function native(string $root, string $relative): ?string {
		$base = realpath($root);
		$file = realpath($root . '/' . $relative);

		return $base && $file === $base . DIRECTORY_SEPARATOR . $relative && is_file($file) && filesize($file) <= self::LIMIT ? $file : null;
	}

	public static function isAsset(string $path): bool {
		return strlen($path) <= 180 && (in_array($path, self::ASSETS, true) || (bool)preg_match('~^assets/custom/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:css|scss|js)$~D', $path));
	}

	private static function validPath(string $path): bool {
		return in_array($path, CommerceThemeData::FILES, true) || self::isAsset($path) || (strlen($path) <= 180 && (bool)preg_match('~^templates/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.twig$~D', $path));
	}

	/**
	 * Null means a new file, rather than a native or packaged source.
	 *
	 * @param string $path
	 */
	private function base(string $path): ?string {
		if (!self::validPath($path)) {
			return null;
		}

		if (in_array($path, CommerceThemeData::FILES, true)) {
			return CommerceTheme::dataSource($this->profile, $path) ?? '{}';
		}

		if (self::isAsset($path)) {
			$packaged = CommerceTheme::assetSource($this->profile, $path);
			if ($packaged !== null) {
				return $packaged;
			}
			$file = match ($path) {
				'assets/storefront.css' => self::native(DIR_OPENCART . 'catalog/view/stylesheet', 'stylesheet.css'),
				'assets/storefront.js'  => self::native(DIR_OPENCART . 'catalog/view/javascript', 'common.js'),
				default                 => null
			};

			return $file ? (string)file_get_contents($file) : (in_array($path, self::ASSETS, true) ? '' : null);
		}

		$route = substr($path, 10, -5);
		$packaged = CommerceTheme::templateSource($this->profile, $route);
		if ($packaged !== null) {
			return $packaged;
		}

		if (preg_match('~^extension/([a-zA-Z0-9_-]+)/(.*)$~D', $route, $matches)) {
			$file = self::native(DIR_OPENCART . 'extension/' . $matches[1] . '/catalog/view/template', $matches[2] . '.twig');
		} else {
			$file = self::native(DIR_OPENCART . 'catalog/view/template', $route . '.twig');
		}

		return $file ? (string)file_get_contents($file) : null;
	}

	private function filename(string $path): string {
		return $this->directory() . hash('sha256', $path) . '.json';
	}

	/**
	 * @param string $path
	 *
	 * @return array<string, mixed>|null
	 */
	private function record(string $path): ?array {
		$file = $this->filename($path);

		if (!is_file($file) || is_link($file) || filesize($file) > 32 * self::LIMIT) {
			return null;
		}

		$data = json_decode((string)file_get_contents($file), true);

		return is_array($data) && ($data['path'] ?? null) === $path ? $data : null;
	}

	/**
	 * @param string $path
	 *
	 * @return array<string, mixed>
	 */
	public function read(string $path): array {
		if (!self::validPath($path)) {
			throw new \InvalidArgumentException('Unknown theme file.');
		}
		$base = $this->base($path);
		$record = $this->record($path);
		$source = $record['source'] ?? $base ?? '';
		$modified = isset($record['source']);
		$history = $this->history($record);

		return [
			'path'     => $path,
			'source'   => $source,
			'revision' => hash('sha256', json_encode([$this->profile, $path, $modified, $source, $record['generation'] ?? 0])),
			'modified' => $modified,
			'exists'   => $modified || $base !== null,
			'created'  => $base === null,
			'previous' => count($history) > 0,
			'history'  => count($history),
			'base'     => hash('sha256', $base ?? '')
		];
	}

	/**
	 * @param array<string, mixed>|null $record
	 *
	 * @return array<array-key, mixed>
	 */
	private function history(?array $record): array {
		if (is_array($record['history'] ?? null)) {
			return $record['history'];
		}

		return $record && array_key_exists('previous', $record) ? [$record['previous']] : [];
	}

	/**
	 * @param string $path
	 * @param string $source
	 * @param string $revision
	 * @param string $action
	 *
	 * @return array<string, mixed>
	 */
	public function save(string $path, string $source, string $revision, string $action = 'save'): array {
		if (strlen($source) > self::LIMIT || !preg_match('//u', $source) || !in_array($action, ['save', 'restore', 'undo'], true)) {
			throw new \InvalidArgumentException('Invalid theme source.');
		}

		$dir = $this->directory();

		if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
			throw new \RuntimeException('Workspace unavailable.');
		}

		$lock = fopen($dir . 'workspace.lock', 'c');

		if (!$lock) {
			throw new \RuntimeException('Workspace unavailable.');
		}

		try {
			if (!flock($lock, LOCK_EX)) {
				throw new \RuntimeException('Workspace busy.');
			}

			$current = $this->read($path);
			$old = $this->record($path);

			if (!hash_equals($current['revision'], $revision)) {
				throw new \RuntimeException('Revision conflict.');
			}

			$history = $this->history($old);
			if ($action === 'undo' && !$history) {
				throw new \InvalidArgumentException('No previous revision.');
			}

			$next = match ($action) {
				'restore' => null,
				'undo'    => array_shift($history),
				default   => $source
			};

			if ($action !== 'undo') {
				array_unshift($history, $old['source'] ?? null);
				$history = array_slice($history, 0, 10);
			}
			if (!$old && count(glob($dir . '*.json') ?: []) >= 2000) {
				throw new \RuntimeException('Workspace limit reached.');
			}

			$compiled = null;

			if ($next !== null && in_array($path, CommerceThemeData::FILES, true)) {
				CommerceThemeData::decode($next);
			} elseif ($next !== null && str_ends_with($path, '.twig')) {
				$this->validateTemplate($path, $next);
			} elseif ($next !== null && str_ends_with($path, '.scss')) {
				// The editable entry is self-contained. Do not let Sass read server files.
				if (str_contains($next, '\\') || preg_match('/@\s*(import|use|forward)\b/i', $next)) {
					throw new \InvalidArgumentException('Sass file imports are disabled.');
				}

				$compiler = new \ScssPhp\ScssPhp\Compiler();
				$compiler->setImportPaths([static function(string $path): ?string {
					throw new \InvalidArgumentException('Sass file imports are disabled.');
				}]);
				$compiled = $compiler->compileString($next)->getCss();

				if (strlen($compiled) > self::LIMIT) {
					throw new \InvalidArgumentException('Compiled stylesheet too large.');
				}
			}

			$record = ['path' => $path, 'source' => $next, 'compiled' => $compiled, 'history' => $history, 'generation' => ($old['generation'] ?? 0) + 1];
			$temp = tempnam($dir, '.write-');

			if (!$temp) {
				throw new \RuntimeException('Workspace unavailable.');
			}

			try {
				$encoded = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

				if (strlen($encoded) > 32 * self::LIMIT || file_put_contents($temp, $encoded, LOCK_EX) !== strlen($encoded) || !chmod($temp, 0600) || !rename($temp, $this->filename($path))) {
					throw new \RuntimeException('Workspace write failed.');
				}
			} finally {
				if (is_file($temp)) {
					unlink($temp);
				}
			}

			return $this->read($path);
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/**
	 * @return array<string, bool>
	 */
	public function files(): array {
		$files = array_fill_keys(array_merge(CommerceThemeData::FILES, self::ASSETS), false);
		$profile = CommerceTheme::profiles()[$this->profile] ?? [];
		foreach ($profile['templates'] ?? [] as $route) {
			$files['templates/' . $route . '.twig'] = false;
		}
		foreach ($profile['assets'] ?? [] as $asset) {
			$files[$asset] = false;
		}
		$roots = ['templates/' => DIR_OPENCART . 'catalog/view/template'];

		foreach (glob(DIR_OPENCART . 'extension/*', GLOB_ONLYDIR) ?: [] as $extension) {
			$roots['templates/extension/' . basename($extension) . '/'] = $extension . '/catalog/view/template';
		}

		foreach ($roots as $prefix => $root) {
			if (!is_dir($root)) {
				continue;
			}

			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

			foreach ($iterator as $file) {
				$relative = substr($file->getPathname(), strlen($root) + 1);

				if (self::validPath($prefix . $relative) && self::native($root, $relative)) {
					$files[$prefix . $relative] = false;
				}
			}
		}

		foreach (glob($this->directory() . '*.json') ?: [] as $file) {
			if (!is_link($file) && filesize($file) <= 32 * self::LIMIT) {
				$record = json_decode((string)file_get_contents($file), true);
				$path = $record['path'] ?? '';

				if (is_string($path) && self::validPath($path) && $file === $this->filename($path) && isset($record['source'])) {
					$files[$path] = true;
				}
			}
		}

		ksort($files);

		return $files;
	}

	/**
	 * @return array<string, string>
	 */
	public function exportSources(): array {
		$directory = $this->directory();
		if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
			throw new \RuntimeException('Workspace unavailable.');
		}

		$lock = fopen($directory . 'workspace.lock', 'c');
		if (!$lock) {
			throw new \RuntimeException('Workspace unavailable.');
		}

		try {
			if (!flock($lock, LOCK_SH)) {
				throw new \RuntimeException('Workspace busy.');
			}

			$profile = CommerceTheme::profiles()[$this->profile] ?? [];
			$paths = CommerceThemeData::FILES;
			foreach ($profile['templates'] ?? [] as $route) {
				$paths[] = 'templates/' . $route . '.twig';
			}
			foreach ($profile['assets'] ?? [] as $asset) {
				$paths[] = $asset;
			}
			if (!empty($profile['has_stylesheet'])) {
				$paths[] = 'assets/theme.css';
			}
			foreach ($this->files() as $path => $modified) {
				if ($modified) {
					$paths[] = $path;
				}
			}
			$paths = array_values(array_unique($paths));
			// A v2 theme requires at least one view; native home is a valid minimal starting point.
			if (!array_filter($paths, static fn (string $path): bool => str_starts_with($path, 'templates/'))) {
				$paths[] = 'templates/common/home.twig';
			}
			sort($paths);
			$files = [];
			$total = 0;
			foreach ($paths as $path) {
				if (!str_starts_with($path, 'templates/') && !in_array($path, CommerceThemeData::FILES, true)
					&& $path !== 'assets/theme.css' && !CommerceTheme::packageAsset($path)) {
					// Do not silently discard unsupported (e.g. editable SCSS) sources.
					throw new \InvalidArgumentException('Source is not supported by the ZIP contract.');
				}
				$source = $this->source($path);
				if ($source === null || strlen($source) > self::LIMIT) {
					throw new \RuntimeException('Theme source unavailable.');
				}
				if (str_starts_with($path, 'templates/')) {
					$this->validateTemplate($path, $source);
				} elseif (in_array($path, CommerceThemeData::FILES, true)) {
					CommerceThemeData::decode($source);
				}
				$total += strlen($source);
				if ($total > 32000000 || count($files) >= 1503) {
					throw new \RuntimeException('Theme export exceeds archive limits.');
				}
				$files[$path] = $source;
			}

			return $files;
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/**
	 * @return list<string>
	 */
	public function assets(): array {
		$assets = array_values(array_unique(array_merge(self::ASSETS, CommerceTheme::profiles()[$this->profile]['assets'] ?? [])));

		foreach (glob($this->directory() . '*.json') ?: [] as $file) {
			if (!is_link($file) && filesize($file) <= 32 * self::LIMIT) {
				$record = json_decode((string)file_get_contents($file), true);
				$path = $record['path'] ?? '';

				if (is_string($path) && str_starts_with($path, 'assets/custom/') && self::isAsset($path) && $file === $this->filename($path) && isset($record['source'])) {
					$assets[] = $path;
				}
			}
		}

		$custom = array_values(array_diff(array_unique($assets), self::ASSETS));
		sort($custom);

		return array_merge(self::ASSETS, $custom);
	}

	public function source(string $path): ?string {
		if (!self::validPath($path)) {
			return null;
		}
		$record = $this->record($path);

		return $record['source'] ?? $this->base($path);
	}

	public function changed(string $path): bool {
		return isset($this->record($path)['source']);
	}

	public function asset(string $path): ?string {
		if (!self::isAsset($path)) {
			return null;
		}
		if (!$this->changed($path)) {
			// Package files are immutable, and Sass source is never served publicly.
			return str_ends_with($path, '.scss') || ($path === 'assets/theme.css' && (CommerceTheme::profiles()[$this->profile]['schema_version'] ?? 1) === 1) ? null : CommerceTheme::assetSource($this->profile, $path);
		}

		$record = $this->record($path);

		return str_ends_with($path, '.scss') ? $record['compiled'] : $record['source'];
	}

	public function validateTemplate(string $path, string $source): void {
		if (!self::validPath($path) || !str_ends_with($path, '.twig') || strlen($source) > self::LIMIT) {
			throw new \InvalidArgumentException('Invalid template.');
		}
		$this->environment($path, $source)->load($path)->unwrap()->ensureSecurityChecked();
	}

	private function environment(string $path, string $source): \Twig\Environment {
		$loader = new CommerceWorkspaceLoader($this, $path, $source);
		$twig = new \Twig\Environment($loader, ['autoescape' => false, 'cache' => false, 'debug' => false]);
		$policy = new \Twig\Sandbox\SecurityPolicy(
			['if', 'for', 'set', 'block', 'extends', 'include', 'macro', 'import', 'from', 'apply', 'with', 'autoescape', 'filter'],
			['escape', 'e', 'raw', 'default', 'length', 'join', 'split', 'replace', 'lower', 'upper', 'title', 'capitalize', 'trim', 'slice', 'first', 'last', 'keys', 'merge', 'reverse', 'date', 'date_modify', 'number_format', 'format', 'round', 'abs', 'nl2br', 'striptags', 'url_encode', 'json_encode', 'batch', 'column', 'spaceless'],
			[],
			[],
			['range', 'cycle', 'min', 'max', 'include', 'date']
		);
		// No access to object methods/properties, PHP callbacks or arbitrary filesystem loaders.
		$twig->addExtension(new \Twig\Extension\SandboxExtension($policy, true));

		return $twig;
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	public function withPublicData(array $data): array {
		foreach (['config.json' => 'cm_theme_config', 'data.json' => 'cm_theme_data'] as $file => $key) {
			try {
				$data[$key] = CommerceThemeData::decode($this->source($file) ?? '{}');
			} catch (\Throwable $error) {
				// Corrupt external storage cannot expose private configuration or break a native page.
				$data[$key] = [];
			}
		}

		return $data;
	}

	/**
	 * @param string               $path
	 * @param array<string, mixed> $data
	 */
	public function render(string $path, array $data): string {
		$source = $this->source($path);

		if ($source === null) {
			throw new \InvalidArgumentException('Unknown template.');
		}

		$data = $this->withPublicData($data);

		return $this->environment($path, $source)->render($path, $data);
	}
}
