<?php
// Isolated calculation, provider fixture and release verification tests.
require dirname(__DIR__, 2) . '/upload/system/library/commerce_price.php';
require dirname(__DIR__, 2) . '/upload/system/library/commerce_rates.php';
require dirname(__DIR__, 2) . '/upload/system/library/commerce_release.php';

require dirname(__DIR__, 2) . '/upload/system/library/cart/tax.php';

use Opencart\System\Library\Cart\Tax;
use Opencart\System\Library\CommercePrice;
use Opencart\System\Library\CommerceRates;
use Opencart\System\Library\CommerceRelease;

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

check(CommercePrice::net(100, 40) === 4000.0, 'USD net conversion');
check(CommercePrice::amount('0') === 0.0, 'Explicit zero');
check(CommercePrice::amount('10,25') === 10.25, 'Decimal input');
check(CommercePrice::net(1000, 1) * 2 * 0.20 === 400.0, 'Quantity tax');

foreach (['-1', '1e3', 'abc', '1.23456'] as $amount) {
	try {
		CommercePrice::amount($amount);
		throw new RuntimeException('Invalid amount accepted.');
	} catch (InvalidArgumentException $e) {
	}
}

$rules = [
	['tax_rate_id' => 1, 'name' => 'VAT', 'rate' => 20, 'type' => 'P', 'priority' => 1, 'cm_basis' => 'net'],
	['tax_rate_id' => 2, 'name' => 'Fee', 'rate' => 5, 'type' => 'P', 'priority' => 2, 'cm_basis' => 'running'],
	['tax_rate_id' => 3, 'name' => 'Fixed', 'rate' => 10, 'type' => 'F', 'priority' => 2, 'cm_basis' => 'running'],
	['tax_rate_id' => 4, 'name' => 'Later', 'rate' => 10, 'type' => 'P', 'priority' => 3, 'cm_basis' => 'running']
];
$calculated = Tax::calculateRules(1000, array_reverse($rules));
check($calculated[1]['amount'] === 200.0 && $calculated[2]['amount'] === 60.0 && $calculated[3]['amount'] === 10.0 && $calculated[4]['amount'] === 127.0, 'Ordered compound and fixed charges');
check(array_sum(array_column($calculated, 'amount')) * 2 === 794.0, 'Compound quantity');
$discounted = Tax::calculateRules(900, $rules);
check(abs(($calculated[2]['amount'] - $discounted[2]['amount']) * 2 - 12) < 0.00001, 'Compound discount delta');
check($discounted[3]['amount'] === 10.0, 'Fixed charge unaffected by discount');
$rules[1]['cm_basis'] = 'net';
check(Tax::calculateRules(1000, $rules)[2]['amount'] === 50.0, 'Independent net rule');

$date = (new DateTimeImmutable('today', new DateTimeZone('Europe/Istanbul')))->format('d.m.Y');
$xml = '<Tarih_Date Tarih="' . $date . '"><Currency CurrencyCode="USD"><Unit>1</Unit><ForexBuying>39</ForexBuying><ForexSelling>40</ForexSelling><BanknoteBuying>38</BanknoteBuying><BanknoteSelling>41</BanknoteSelling></Currency><Currency CurrencyCode="EUR"><Unit>1</Unit><ForexSelling>50</ForexSelling></Currency></Tarih_Date>';
$batch = CommerceRates::parse('tcmb_fx_sell', 'TRY', $xml);
check(abs($batch['rates']['USD'] - 40) < 0.000001 && $batch['rates']['TRY'] === 1.0, 'Direct TCMB rate');
check(abs(CommerceRates::parse('tcmb_fx_buy', 'TRY', $xml)['rates']['USD'] - 39) < 0.000001, 'TCMB forex buying');
check(abs(CommerceRates::parse('tcmb_cash_buy', 'TRY', $xml)['rates']['USD'] - 38) < 0.000001, 'TCMB cash buying');
check(abs(CommerceRates::parse('tcmb_cash_sell', 'TRY', $xml)['rates']['USD'] - 41) < 0.000001, 'TCMB cash selling');
$ecb = '<Envelope><Cube><Cube time="' . $batch['date'] . '"><Cube currency="TRY" rate="50"/><Cube currency="USD" rate="1.25"/></Cube></Cube></Envelope>';
check(abs(CommerceRates::parse('ecb', 'TRY', $ecb)['rates']['USD'] - 40) < 0.000001, 'ECB cross-rate');

foreach (['<broken', '<!DOCTYPE x [<!ENTITY x SYSTEM "file:///etc/passwd">]><x/>'] as $bad) {
	try {
		CommerceRates::parse('tcmb_fx_sell', 'TRY', $bad);
		throw new LogicException('Invalid rate XML accepted.');
	} catch (RuntimeException $e) {
	}
}

$dir = sys_get_temp_dir() . '/cm-release-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);

try {
	$stage = $dir . '/package';
	mkdir($stage, 0700);
	$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
	$public = openssl_pkey_get_details($key);
	file_put_contents($dir . '/public.pem', $public['key']);
	file_put_contents($stage . '/release.zip', 'fixture only');
	$manifest = json_encode(['format' => 2, 'product' => 'commerce_module', 'repository' => 'TeomanBas/Commerce_Module', 'version' => '0.2.0', 'compatible_from' => '0.1.0-dev', 'migration_required' => false, 'size' => filesize($stage . '/release.zip'), 'sha256' => hash_file('sha256', $stage . '/release.zip')]);
	openssl_sign($manifest, $signature, $key, OPENSSL_ALGO_SHA256);
	file_put_contents($stage . '/manifest.json', $manifest);
	file_put_contents($stage . '/manifest.sig', $signature);
	check(CommerceRelease::inspect($stage, 'commerce_module', '0.1.0-dev', $dir . '/public.pem')['status'] === 'available', 'Valid signature');
	check(CommerceRelease::inspect($stage, 'commerce_module', '0.1.1', $dir . '/public.pem')['status'] === 'invalid', 'Wrong source version');
	file_put_contents($stage . '/public.pem', $public['key']);
	check(CommerceRelease::inspect($stage, 'commerce_module', '0.1.0-dev', $stage . '/public.pem')['status'] === 'invalid', 'Untrusted package key');
	file_put_contents($stage . '/release.zip', 'tampered');
	check(CommerceRelease::inspect($stage, 'commerce_module', '0.1.0-dev', $dir . '/public.pem')['status'] === 'invalid', 'Tampered package');
} finally {
	foreach (glob($dir . '/package/*') as $file) {
		unlink($file);
	}

	rmdir($dir . '/package');
	unlink($dir . '/public.pem');
	rmdir($dir);
}

echo "Commerce pricing, quantity tax, rate fixture and release integrity OK.\n";
