<?php
namespace Opencart\System\Library;

/** Store-scoped source overrides, separate from installed theme packages and core. */
final class CommerceWorkspace {
	private const LIMIT = 262144;
	private const ASSETS = ['assets/storefront.css', 'assets/theme.css', 'assets/custom.css', 'assets/custom.scss', 'assets/custom.js'];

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

	private static function isAsset(string $path): bool {
		return in_array($path, self::ASSETS, true) || (bool)preg_match('~^assets/custom/[a-zA-Z0-9_-]+\.(?:css|scss|js)$~D', $path);
	}

	private function base(string $path): ?string {
		if (self::isAsset($path)) {
			$file = match ($path) {
				'assets/storefront.css' => self::native(DIR_OPENCART . 'catalog/view/stylesheet', 'stylesheet.css'),
				'assets/theme.css'      => self::native(DIR_OPENCART . 'catalog/view/theme/' . $this->profile, 'assets/theme.css'),
				default                 => null
			};

			return $file ? (string)file_get_contents($file) : '';
		}

		if (!preg_match('~^templates/([a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.twig$~D', $path)) {
			return null;
		}

		$route = substr($path, 10, -5);

		if (str_starts_with($route, 'partials/')) {
			return '';
		}

		if (preg_match('~^extension/([a-zA-Z0-9_-]+)/(.*)$~D', $route, $matches)) {
			$file = self::native(DIR_OPENCART . 'extension/' . $matches[1] . '/catalog/view/template', $matches[2] . '.twig');
		} else {
			$file = self::native(DIR_OPENCART . 'catalog/view/template', $route . '.twig');

			if ($file) {
				$packaged = CommerceTheme::template($this->profile, $route);

				if ($packaged !== '') {
					return $packaged;
				}
			}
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

		if (!is_file($file) || is_link($file) || filesize($file) > 8 * self::LIMIT) {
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
		$base = $this->base($path);

		if ($base === null) {
			throw new \InvalidArgumentException('Unknown theme file.');
		}

		$record = $this->record($path);
		$source = $record['source'] ?? $base;

		return [
			'path'     => $path,
			'source'   => $source,
			'revision' => hash('sha256', $source),
			'modified' => $record !== null && $record['source'] !== null,
			'previous' => $record !== null && array_key_exists('previous', $record),
			'base'     => hash('sha256', $base)
		];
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

			if ($action === 'undo' && (!$old || !array_key_exists('previous', $old))) {
				throw new \InvalidArgumentException('No previous revision.');
			}

			$next = match ($action) {
				'restore' => null,
				'undo'    => $old['previous'],
				default   => $source
			};

			$compiled = null;

			if ($next !== null && str_ends_with($path, '.twig')) {
				$this->environment($path, $next)->load($path)->unwrap()->ensureSecurityChecked();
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

			$record = ['path' => $path, 'source' => $next, 'compiled' => $compiled, 'previous' => $old['source'] ?? null];
			$temp = tempnam($dir, '.write-');

			if (!$temp) {
				throw new \RuntimeException('Workspace unavailable.');
			}

			try {
				$encoded = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

				if (file_put_contents($temp, $encoded, LOCK_EX) !== strlen($encoded) || !chmod($temp, 0600) || !rename($temp, $this->filename($path))) {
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
		$files = array_fill_keys(self::ASSETS, false);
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

				if (str_ends_with($relative, '.twig') && self::native($root, $relative)) {
					$files[$prefix . $relative] = false;
				}
			}
		}

		foreach (glob($this->directory() . '*.json') ?: [] as $file) {
			if (!is_link($file) && filesize($file) <= 8 * self::LIMIT) {
				$record = json_decode((string)file_get_contents($file), true);
				$path = $record['path'] ?? '';

				if (is_string($path) && $this->base($path) !== null && $file === $this->filename($path) && $record['source'] !== null) {
					$files[$path] = true;
				}
			}
		}

		ksort($files);

		return $files;
	}

	/**
	 * @return list<string>
	 */
	public function assets(): array {
		$assets = self::ASSETS;

		foreach (glob($this->directory() . '*.json') ?: [] as $file) {
			if (!is_link($file) && filesize($file) <= 8 * self::LIMIT) {
				$record = json_decode((string)file_get_contents($file), true);
				$path = $record['path'] ?? '';

				if (is_string($path) && str_starts_with($path, 'assets/custom/') && self::isAsset($path) && $file === $this->filename($path)) {
					$assets[] = $path;
				}
			}
		}

		$custom = array_slice($assets, count(self::ASSETS));
		sort($custom);

		return array_merge(self::ASSETS, $custom);
	}

	public function source(string $path): ?string {
		$record = $this->record($path);

		return $record['source'] ?? $this->base($path);
	}

	public function changed(string $path): bool {
		return isset($this->record($path)['source']);
	}

	public function asset(string $path): ?string {
		if (!self::isAsset($path) || !$this->changed($path)) {
			return null;
		}

		$record = $this->record($path);

		return str_ends_with($path, '.scss') ? $record['compiled'] : $record['source'];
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
	 * @param string               $path
	 * @param array<string, mixed> $data
	 */
	public function render(string $path, array $data): string {
		$source = $this->source($path);

		if ($source === null) {
			throw new \InvalidArgumentException('Unknown template.');
		}

		return $this->environment($path, $source)->render($path, $data);
	}
}
