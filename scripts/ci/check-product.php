<?php
// Isolated release identity contract check; never rewrite the real configuration.
define('DIR_OPENCART', dirname(__DIR__, 2) . '/upload/');
define('DIR_CONFIG', DIR_OPENCART . 'system/config/');
require DIR_OPENCART . 'system/library/product.php';

use Opencart\System\Library\Product;

function ensure(bool $condition, string $message): void {
	if (!$condition) {
		fwrite(STDERR, $message . PHP_EOL);
		exit(1);
	}
}

$config = require DIR_CONFIG . 'product.php';
ensure(Product::name() === $config['name'] && Product::version() === $config['version'] && Product::id() === $config['id'], 'Identity does not match its single source.');
ensure(preg_match('/^[a-z][a-z0-9_]*$/D', Product::id()) === 1, 'Invalid product identifier.');
foreach (['icon', 'logo'] as $key) {
	$expected = $config[$key] === '' ? '' : 'https://example.test/sub/' . $config[$key];
	ensure(Product::asset($key, 'https://example.test/sub/') === $expected, 'Invalid or missing release asset: ' . $key);
}
ensure(Product::asset('../config', 'https://example.test/') === '', 'Invalid asset selector accepted.');
ensure(is_file(DIR_OPENCART . 'legal-notices.html'), 'Source attribution is missing.');
ensure(file_get_contents(DIR_OPENCART . 'legal/LICENSE.txt') === file_get_contents(dirname(__DIR__, 2) . '/LICENSE.md'), 'Licence copy differs from repository licence.');
echo "Release identity, local assets and licence copy OK.\n";
