<?php
define('DIR_OPENCART', dirname(__DIR__, 2) . '/upload/');
define('DIR_CONFIG', DIR_OPENCART . 'system/config/');
// Private theme discovery must not read a developer's installed customer themes.
define('DIR_UPLOAD', sys_get_temp_dir() . '/cm-platform-theme-' . bin2hex(random_bytes(16)) . '/');
require DIR_OPENCART . 'system/library/commerce_access.php';
require DIR_OPENCART . 'system/library/commerce_theme_data.php';
require DIR_OPENCART . 'system/library/commerce_theme.php';
require DIR_OPENCART . 'system/library/commerce_theme_lifecycle.php';
require DIR_OPENCART . 'system/library/commerce_workspace.php';
require DIR_OPENCART . 'system/library/commerce_settings.php';
require DIR_OPENCART . 'system/library/commerce_health.php';
require DIR_OPENCART . 'system/library/commerce_shipping.php';
require DIR_OPENCART . 'system/library/extension_package.php';

use Opencart\System\Library\CommerceTheme;
use Opencart\System\Library\CommerceSettings;
use Opencart\System\Library\CommerceHealth;
use Opencart\System\Library\CommerceShipping;
use Opencart\System\Library\ExtensionPackage;

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

check(CommerceTheme::selected('../evil') === 'classic', 'Invalid profile');
check(CommerceTheme::selected(['modern']) === 'classic', 'Non-string profile');
check(CommerceTheme::stylesheet('modern') === 'catalog/view/theme/modern/assets/theme.css', 'Modern asset is not available');
check(CommerceTheme::stylesheet('classic') === '', 'Classic profile changes default');
check(str_contains(CommerceTheme::template('modern', 'common/home'), 'modern-home'), 'Modern template missing');
check(CommerceTheme::template('classic', 'common/home') !== CommerceTheme::template('modern', 'common/home'), 'Independent template paths');
check(CommerceTheme::template('modern', 'checkout/checkout') === '', 'Checkout template override accepted');
check(CommerceTheme::template('modern', '../secret') === '', 'Invalid route accepted');
check(CommerceTheme::appearance(['accent' => '#ABCDEF', 'density' => 'compact']) === ['accent' => '#abcdef', 'density' => 'compact'], 'Appearance normalization');
check(!CommerceTheme::validAppearance(['accent' => 'red;display:none', 'density' => 'normal']), 'CSS injection accepted');
check(!CommerceTheme::validAppearance(['accent' => '', 'density' => 'unknown']), 'Invalid density accepted');
check(CommerceShipping::quote('5:0,10:25.50', 5.0) === 0.0, 'Free shipping');
check(CommerceShipping::quote('5:0,10:25.50', 5.1) === 25.5, 'Second bracket');
check(CommerceShipping::quote('5:0,10:25.50', 11.0) === null, 'Uncovered weight');
foreach (['5:-1', '5:5,4:4', '5:5,5:4', 'bad:1', '5:5,', ''] as $invalid) {
	check(CommerceShipping::quote($invalid, 1.0) === null, 'Invalid tariff accepted: ' . $invalid);
}
check(CommerceShipping::volumetricWeight(30.0, 20.0, 10.0, 2, 3000.0) === 4.0, 'Volume quantity');
check(CommerceShipping::volumetricWeight(0.0, 20.0, 10.0, 1, 3000.0) === null, 'Missing dimensions');
$fixtures = [
	['admin/controller/test.php', true],
	['../unsafe.php', false],
	['image/catalog/evil.php.jpg', false],
	['system/storage/logs/test.log', false],
	['admin/../unsafe.php', false]
];
foreach ($fixtures as [$entry, $valid]) {
	$file = tempnam(sys_get_temp_dir(), 'cm-ext-');
	check($file !== false, 'Cannot create temporary file');
	try {
		$zip = new ZipArchive();
		check($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Cannot create fixture');
		$zip->addFromString('install.json', '{}');
		$zip->addFromString($entry, 'fixture');
		$zip->close();
		check($zip->open($file, ZipArchive::RDONLY) === true, 'Cannot open fixture');
		check(ExtensionPackage::validate($zip) === $valid, 'Unexpected archive result: ' . $entry);
		$zip->close();
	} finally {
		unlink($file);
	}
}
$manifest = ['schema_version' => 1, 'core_api' => 1, 'id' => 'fixture', 'version' => '1.0.0', 'min_php' => '8.1', 'dependencies' => [], 'migrations' => []];

foreach ([
	[$manifest, 'fixture', 'admin/controller/test.php', true],
	[array_replace($manifest, ['permissions' => ['GET extension/fixture/test.index']]), 'fixture', 'admin/controller/test.php', true],
	[array_replace($manifest, ['permissions' => ['GET catalog/product.index']]), 'fixture', 'admin/controller/test.php', false],
	[array_replace($manifest, ['permissions' => ['POST extension/other/test.save']]), 'fixture', 'admin/controller/test.php', false],
	[array_replace($manifest, ['permissions' => ['GET extension/fixture/missing.index']]), 'fixture', 'admin/controller/test.php', false],
	[array_replace($manifest, ['permissions' => ['GET extension/fixture/test', 'GET extension/fixture/test.index']]), 'fixture', 'admin/controller/test.php', false],
	[$manifest, 'different', 'admin/controller/test.php', false],
	[array_replace($manifest, ['core_api' => 2]), 'fixture', 'admin/controller/test.php', false],
	[array_replace($manifest, ['dependencies' => ['other']]), 'fixture', 'admin/controller/test.php', false],
	[array_replace($manifest, ['migrations' => ['migration.php']]), 'fixture', 'admin/controller/test.php', false],
	[$manifest, 'fixture', 'image/catalog/shared.png', false],
	[$manifest, 'fixture', 'modifications/test.cm.xml', false]
] as [$contract, $code, $entry, $expected]) {
	$file = tempnam(sys_get_temp_dir(), 'cm-contract-');
	check($file !== false, 'Cannot create extension fixture');

	try {
		$zip = new ZipArchive();
		check($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Cannot create extension fixture');
		$zip->addFromString('install.json', '{}');
		$zip->addFromString('extension.json', json_encode($contract, JSON_THROW_ON_ERROR));
		$zip->addFromString($entry, 'fixture');
		$zip->close();
		check($zip->open($file, ZipArchive::RDONLY) === true, 'Cannot open extension fixture');
		check(ExtensionPackage::validate($zip, $code) === $expected, 'Unexpected extension manifest result');
		$zip->close();
	} finally {
		unlink($file);
	}
}

$settings = CommerceSettings::resolve([
	['key' => 'config_currency', 'value' => 'TRY', 'serialized' => 0],
	['key' => 'config_sale_currency', 'value' => 'USD', 'serialized' => 0],
	['key' => 'config_currency_auto', 'value' => '1', 'serialized' => 0],
	['key' => 'config_currency_update_time', 'value' => '25:00', 'serialized' => 0],
	['key' => 'config_mail_smtp_password', 'value' => 'secret-fixture', 'serialized' => 0],
	['key' => 'shipping_weight_volume_divisor', 'value' => '3000', 'serialized' => 0],
	['key' => 'config_sale_currency', 'value' => 'EUR', 'serialized' => 0],
	['key' => 'legacy', 'value' => '{"x":1}', 'serialized' => 1]
]);
check($settings['legacy'] === ['x' => 1] && $settings['config_sale_currency'] === 'EUR', 'Legacy decode and store override');
$export = CommerceSettings::portable($settings);
check($export['values']['config_currency'] === 'TRY' && $export['values']['config_sale_currency'] === 'EUR', 'Currency values preserved');
check($export['values']['config_currency_auto'] === true && $export['values']['shipping_weight_volume_divisor'] === 3000, 'Typed export');
check($export['invalid'] === ['config_currency_update_time'] && !isset($export['values']['config_mail_smtp_password']), 'Invalid setting and secret exclusion');
check(!CommerceSettings::valid('unknown', 'secret') && !CommerceSettings::valid('shipping_weight_volume_divisor', '100001'), 'Validation rejects unknown keys and invalid bounds');
$healthdir = sys_get_temp_dir() . '/cm-health-' . bin2hex(random_bytes(8));
mkdir($healthdir, 0700);
try {
	check(CommerceHealth::inspect(DIR_OPENCART, $healthdir, true)['rate_worker'] === 'warning', 'Missing heartbeat');
	CommerceHealth::recordRateHeartbeat($healthdir, true);
	check(CommerceHealth::inspect(DIR_OPENCART, $healthdir, true)['rate_worker'] === 'ok', 'Healthy worker');
	CommerceHealth::recordRateHeartbeat($healthdir, false);
	check(CommerceHealth::inspect(DIR_OPENCART, $healthdir, true)['rate_worker'] === 'warning', 'Failure heartbeat');
	check(CommerceHealth::inspect(DIR_OPENCART, $healthdir, false)['rate_worker'] === 'disabled', 'Deliberately disabled worker');
} finally {
	unlink($healthdir . '/commerce-rate-health.json');
	rmdir($healthdir);
}
// Action ACL: legacy compatibility, strict verb/method, deny-by-default and invalid input.
$acl = '\\Opencart\\System\\Library\\CommerceAccess';
$legacy = ['access' => ['catalog/product'], 'modify' => ['catalog/product']];
check($acl::allows($legacy, 'catalog/product.save', 'POST'), 'Legacy action access lost');
check(!$acl::allows($legacy, 'catalog/category', 'GET'), 'Missing route access granted');
$actions = $acl::parse("GET catalog/product\nPOST catalog/product.save\nGET catalog/product.index", $legacy['access']);
check($actions === ['GET catalog/product.index', 'POST catalog/product.save'], 'Action normalization');
$strict = $legacy + ['action' => $actions];
check($acl::allows($strict, 'catalog/product', 'GET'), 'Granted list action denied');
check($acl::allows($strict, 'catalog/product.SAVE', 'POST'), 'PHP method alias denied');
check(!$acl::allows($strict, 'catalog/product.save', 'GET'), 'Verb bypass');
check(!$acl::allows($strict, 'catalog/product.delete', 'POST'), 'Unlisted action allowed');
check(!$acl::allows($legacy + ['action' => []], 'catalog/product', 'GET'), 'Empty strict policy granted');
check(!$acl::allows($legacy + ['action' => 'GET catalog/product.index'], 'catalog/product', 'GET'), 'Malformed strict policy granted');
check($acl::parse('GET catalog/category', $legacy['access']) === null, 'Action outside access ceiling allowed');
check($acl::parse('POST catalog/product.*', $legacy['access']) === null, 'Wildcard allowed');
check(!$acl::allows($strict, 'catalog/product../save', 'POST'), 'Malformed route allowed');
$documents = '\Opencart\System\Library\CommerceThemeData';
check($documents::decode('{"headline":"Hello","colors":["blue"],"enabled":true}')['enabled'] === true, 'Public theme JSON invalid');
foreach (['[]', '{"token":"secret"}', '{"invalid key":true}', '{"nested":{"password":"secret"}}', '{"bad":NaN}'] as $invalid) {
	$rejected = false;
	try {
		$documents::decode($invalid);
	} catch (\Throwable $error) {
		$rejected = true;
	}
	check($rejected, 'Invalid public theme JSON accepted');
}
check(CommerceShipping::preview('5:0,10:25.50', '5') === ['covered' => true, 'limit' => 5.0, 'cost' => 0.0], 'Preview lost zero tariff');
check(CommerceShipping::preview('5:0,10:25.50', '11')['covered'] === false, 'Preview accepted uncovered weight');
check(CommerceShipping::preview('5:1,2:2', '1') === null, 'Preview accepted invalid tariff');
check(CommerceShipping::preview('5:1', '-1') === null, 'Preview accepted negative weight');
// Migration from the previous per-file storage format; all fixtures are in a
// random temp directory, never the installed shop's private storage.
$workspace = new \Opencart\System\Library\CommerceWorkspace('classic');
$dir = DIR_UPLOAD . 'theme-workspaces/0/classic/';
mkdir($dir, 0700, true);
$path = 'assets/custom.css';
$legacy_file = $dir . hash('sha256', $path) . '.json';
$old = json_encode(['path' => $path, 'source' => '.old{}', 'compiled' => null, 'history' => [null], 'generation' => 3], JSON_THROW_ON_ERROR);
file_put_contents($legacy_file, $old);
try {
	$before = $workspace->read($path);
	check($before['source'] === '.old{}' && $before['history'] === 1, 'Legacy workspace source missing');
	$second = $workspace->read('config.json');
	$edits = [
		['path' => $path, 'source' => '.new{}', 'revision' => $before['revision'], 'action' => 'save'],
		['path' => 'config.json', 'source' => '[]', 'revision' => $second['revision'], 'action' => 'save']
	];
	$rejected = false;
	try {
		$workspace->saveBatch($edits);
	} catch (\Throwable $error) {
		$rejected = true;
	}
	check($rejected && !is_file($dir . 'published.json') && $workspace->source($path) === '.old{}', 'Invalid batch partly published');
	$edits[1]['source'] = '{"enabled":true}';
	$workspace->saveBatch($edits);
	check($workspace->source($path) === '.new{}' && $workspace->source('config.json') === '{"enabled":true}', 'Batch did not commit');
	check(file_get_contents($legacy_file) === $old && is_file($dir . 'published.json'), 'Legacy migration destroyed sources');
	$workspace->save($path, '', $workspace->read($path)['revision'], 'undo');
	check($workspace->source($path) === '.old{}' && $workspace->source('config.json') === '{"enabled":true}', 'Migrated history lost');
} finally {
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DIR_UPLOAD, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($iterator as $entry) {
		$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
	}
	rmdir(DIR_UPLOAD);
}
echo "Platform contract checks passed.\n";
