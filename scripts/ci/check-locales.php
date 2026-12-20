<?php
// Verify native PHP locale bundles against the English source contract.
// Usage: php scripts/ci/check-locales.php tr-tr [--require-files] [--complete]
$root = dirname(__DIR__, 2) . '/upload/';
$code = $argv[1] ?? 'tr-tr';

if (!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})+$/D', $code) || $code === 'en-gb') {
	fwrite(STDERR, "Invalid target locale.\n");
	exit(1);
}

function locale_values(string $path): array {
	$_ = [];
	require $path;
	return $_;
}

function placeholders(string $value): array {
	preg_match_all('/%%|%(?:[0-9]+\$)?[-+0-9.]*[bcdeEfFgGosuxXhH]/', $value, $matches);
	return $matches[0];
}

$roots = [
	'install/language/',
	'admin/language/',
	'catalog/language/',
	'extension/opencart/admin/language/',
	'extension/opencart/catalog/language/'
];

$errors = [];
$missing = [];
$files = 0;
$keys = 0;
$total = 0;

foreach ($roots as $dir) {
	$base = $root . $dir . 'en-gb/';
	$target = $root . $dir . $code . '/';

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (!$file->isFile() || $file->getExtension() !== 'php') {
			continue;
		}

		$total++;
		$relative = substr($file->getPathname(), strlen($base));

		if (!is_file($target . $relative)) {
			$missing[] = $dir . $code . '/' . $relative;
			continue;
		}

		$source = locale_values($file->getPathname());
		$translated = locale_values($target . $relative);
		$files++;
		$keys += count($source);

		if (array_diff_key($source, $translated) || array_diff_key($translated, $source)) {
			$errors[] = "$dir$relative: language keys differ";
		}

		foreach ($source as $key => $value) {
			if (!array_key_exists($key, $translated) || !is_string($value) || !is_string($translated[$key])) {
				$errors[] = "$dir$relative:$key: missing or invalid value";
				continue;
			}

			if (placeholders($value) !== placeholders($translated[$key])) {
				$errors[] = "$dir$relative:$key: format placeholders differ";
			}
		}
	}

	if (is_dir($target)) {
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->isFile() && $file->getExtension() === 'php') {
				$relative = substr($file->getPathname(), strlen($target));

				if (!is_file($base . $relative)) {
					$errors[] = "$dir$relative: no corresponding English source";
				}
			}
		}
	}
}

// Installer registration is an explicit release gate, not directory discovery.
define('HTTP_SERVER', 'http://localhost/install/');
require $root . 'system/library/install_language.php';
$config = locale_values($root . 'system/config/install.php');
$enabled = $config['install_languages'];
$available = \Opencart\System\Library\InstallLanguage::available($root, $enabled);

if (!in_array($config['language_code'], $available, true) || array_diff($enabled, $available)) {
	$errors[] = 'An enabled installer locale has missing or empty files.';
}

if (\Opencart\System\Library\InstallLanguage::available($root, ['../en-gb', 'en-gb/../fr-fr', [], null, '']) !== []) {
	$errors[] = 'Malformed locale codes were accepted.';
}

// All configured locales use the same seed set, regardless of selected default.
try {
	$statements = \Opencart\System\Library\InstallLanguage::statements($root, $enabled, $config['language_code']);
	foreach ($enabled as $locale) {
		if (\Opencart\System\Library\InstallLanguage::statements($root, $enabled, $locale) !== $statements) {
			$errors[] = 'Seed set differs by selected default locale.';
		}
	}
	try {
		\Opencart\System\Library\InstallLanguage::statements($root, $enabled, '../en-gb');
		$errors[] = 'Invalid locale can select a seed.';
	} catch (\RuntimeException $expected) {
		// Expected refusal.
	}
	printf("Shared installation seed: %d INSERT statements.\n", count($statements));
} catch (\RuntimeException $e) {
	$errors[] = 'Installation seed validation failed: ' . $e->getMessage();
}

$complete = in_array('--complete', $argv, true) || in_array($code, $enabled, true);
if ($complete || in_array('--require-files', $argv, true)) {
	foreach ($missing as $path) {
		$errors[] = "Missing $path";
	}
}

if ($complete) {
	if (!is_file($root . \Opencart\System\Library\InstallLanguage::seedPath($code))) {
		$errors[] = 'Missing localized installation SQL seed';
	}
	foreach (array_slice($roots, 0, 3) as $dir) {
		if (!is_file($root . $dir . $code . '/' . $code . '.png')) {
			$errors[] = "Missing $dir$code/$code.png";
		}
	}
}

printf("%s: %d/%d PHP files, %d keys verified; %d files pending.\n", $code, $files, $total, $keys, count($missing));
foreach ($errors as $error) {
	fwrite(STDERR, $error . PHP_EOL);
}
exit($errors || !$files ? 1 : 0);
