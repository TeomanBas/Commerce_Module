<?php
define('DIR_OPENCART', dirname(__DIR__, 2) . '/upload/');
define('DIR_CONFIG', DIR_OPENCART . 'system/config/');
require DIR_OPENCART . 'system/library/commerce_theme.php';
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
echo "Platform contract checks passed.\n";
