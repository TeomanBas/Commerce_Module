<?php
define('DIR_OPENCART', dirname(__DIR__, 2) . '/upload/');
define('DIR_CONFIG', DIR_OPENCART . 'system/config/');
require DIR_OPENCART . 'system/library/commerce_theme.php';
require DIR_OPENCART . 'system/library/commerce_shipping.php';
require DIR_OPENCART . 'system/library/extension_package.php';

use Opencart\System\Library\CommerceTheme;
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
echo "Platform contract checks passed.\n";
