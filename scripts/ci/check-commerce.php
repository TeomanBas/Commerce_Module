<?php
// Isolated calculation, provider fixture and release verification tests.
require dirname(__DIR__, 2) . '/upload/system/library/commerce_price.php';
require dirname(__DIR__, 2) . '/upload/system/library/commerce_rates.php';
require dirname(__DIR__, 2) . '/upload/system/library/commerce_release.php';

use Opencart\System\Library\CommercePrice;
use Opencart\System\Library\CommerceRates;
use Opencart\System\Library\CommerceRelease;

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

check(CommercePrice::net(100, 40, 0) === 4000.0, 'USD net conversion');
check(CommercePrice::net(1200, 1, 20) === 1000.0, 'Gross entry');
check(CommercePrice::amount('0') === 0.0, 'Explicit zero');
check(CommercePrice::amount('10,25') === 10.25, 'Decimal input');
check(CommercePrice::net(1000, 1, 0) * 2 * 0.20 === 400.0, 'Quantity tax');

foreach (['-1', '1e3', 'abc', '1.23456'] as $amount) {
	try {
		CommercePrice::amount($amount);
		throw new RuntimeException('Invalid amount accepted.');
	} catch (InvalidArgumentException $e) {
	}
}

$date = (new DateTimeImmutable('today', new DateTimeZone('Europe/Istanbul')))->format('d.m.Y');
$xml = '<Tarih_Date Tarih="' . $date . '"><Currency CurrencyCode="USD"><Unit>1</Unit><ForexSelling>40</ForexSelling></Currency><Currency CurrencyCode="EUR"><Unit>1</Unit><ForexSelling>50</ForexSelling></Currency></Tarih_Date>';
$batch = CommerceRates::parse('tcmb', 'TRY', $xml);
check($batch['rates']['USD'] === 0.025 && $batch['rates']['TRY'] === 1.0, 'Inverse TCMB rate');
$ecb = '<Envelope><Cube><Cube time="' . $batch['date'] . '"><Cube currency="TRY" rate="50"/><Cube currency="USD" rate="1.25"/></Cube></Cube></Envelope>';
check(abs(CommerceRates::parse('ecb', 'TRY', $ecb)['rates']['USD'] - 0.025) < 0.000001, 'ECB cross-rate');

foreach (['<broken', '<!DOCTYPE x [<!ENTITY x SYSTEM "file:///etc/passwd">]><x/>'] as $bad) {
	try {
		CommerceRates::parse('tcmb', 'TRY', $bad);
		throw new LogicException('Invalid rate XML accepted.');
	} catch (RuntimeException $e) {
	}
}

$dir = sys_get_temp_dir() . '/cm-release-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);

try {
	$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
	$public = openssl_pkey_get_details($key);
	file_put_contents($dir . '/public.pem', $public['key']);
	file_put_contents($dir . '/release.zip', 'fixture only');
	$manifest = json_encode(['product' => 'commerce_module', 'repository' => 'TeomanBas/Commerce_Module', 'version' => '0.2.0', 'sha256' => hash_file('sha256', $dir . '/release.zip')]);
	openssl_sign($manifest, $signature, $key, OPENSSL_ALGO_SHA256);
	file_put_contents($dir . '/manifest.json', $manifest);
	file_put_contents($dir . '/manifest.sig', $signature);
	check(CommerceRelease::inspect($dir, 'commerce_module', '0.1.0-dev')['status'] === 'available', 'Valid signature');
	file_put_contents($dir . '/release.zip', 'tampered');
	check(CommerceRelease::inspect($dir, 'commerce_module', '0.1.0-dev')['status'] === 'invalid', 'Tampered package');
} finally {
	foreach (glob($dir . '/*') as $file) {
		unlink($file);
	}

	rmdir($dir);
}

echo "Commerce pricing, quantity tax, rate fixture and release integrity OK.\n";
