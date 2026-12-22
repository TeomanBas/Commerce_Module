<?php
require __DIR__ . '/../../upload/system/library/commerce_money.php';
require __DIR__ . '/../../upload/system/library/commerce_payment_sandbox.php';
require __DIR__ . '/../../upload/system/library/commerce_fulfillment_sandbox.php';
require __DIR__ . '/../../upload/system/library/commerce_product_import.php';

use Opencart\System\Library\CommerceMoney;
use Opencart\System\Library\CommercePaymentSandbox;
use Opencart\System\Library\CommerceFulfillmentSandbox;
use Opencart\System\Library\CommerceProductImport;

function verify(bool $test, string $message): void {
	if (!$test) {
		throw new LogicException($message);
	}
}
function reject(callable $operation): void {
	try {
		$operation();
	} catch (RuntimeException | InvalidArgumentException $error) {
		return;
	}
	throw new LogicException('Invalid input was accepted.');
}

verify(CommerceMoney::minor('100', '1.23456789', 2) === 12346, 'Cross-rate rounding.');
verify(CommerceMoney::minor('0.005', '1', 2) === 1, 'Half-up.');
verify(CommerceMoney::minor('0.0049', '1', 2) === 0, 'Below half-up.');
verify(CommerceMoney::minor('0.5', '1', 0) === 1, 'Zero-decimal currency.');
verify(CommerceMoney::minor('0', '1', 2) === 0, 'Free order.');
reject(fn() => CommerceMoney::minor('10', '0', 2));
reject(fn() => CommerceMoney::minor('999999999999999', '999999999999999', 4));

$secret = str_repeat('s', 32);
$payment = new CommercePaymentSandbox('order-1', 'TRY', 12000, $secret);
$event = static function ($id, $type, $amount, $currency = 'TRY', $time = 1000) use ($secret, $payment): array {
	$body = json_encode(['reference' => 'order-1', 'event_id' => $id, 'type' => $type, 'amount' => $amount, 'currency' => $currency, 'time' => $time], JSON_THROW_ON_ERROR);
	return $payment->accept($body, hash_hmac('sha256', $body, $secret), 1000);
};
reject(fn() => $event('early', 'capture', 12000));
reject(fn() => $event('wrong', 'authorize', 12000, 'USD'));
reject(fn() => $event('old', 'authorize', 12000, 'TRY', 600));
reject(fn() => $event('wrong-amount', 'authorize', 11999));
reject(fn() => $payment->accept('{}', 'bad-signature', 1000));
$event('auth', 'authorize', 12000);
$event('cap', 'capture', 12000);
verify($event('cap', 'capture', 12000)['captured'] === 12000, 'Capture replay.');
reject(fn() => $event('cap', 'capture', 100));
$event('refund', 'refund', 3000);
verify($event('refund', 'refund', 3000)['refunded'] === 3000, 'Refund replay.');
reject(fn() => $event('too-much', 'refund', 9001));

$ship = new CommerceFulfillmentSandbox([10 => 3]);
$ship->ship('s1', 10, 2);
$ship->ship('s1', 10, 2);
reject(fn() => $ship->ship('s2', 10, 2));
$ship->receiveReturn('r1', 10, 1);
$ship->receiveReturn('r1', 10, 1);
reject(fn() => $ship->receiveReturn('r2', 10, 2));
reject(fn() => $ship->cancelShipment('s1'));
$ship->ship('s2', 10, 1);
$ship->cancelShipment('s2');
$ship->cancelShipment('s2');

$path = tempnam(sys_get_temp_dir(), 'cm-csv-');
try {
	file_put_contents($path, "product_id,expected_quantity,quantity\n3,1,2\n1,-1,0\n");
	$batch = CommerceProductImport::read($path);
	verify(array_keys($batch['rows']) === [1, 3], 'CSV deterministic ordering.');
	file_put_contents($path, "product_id,expected_quantity,quantity\n3,1,2\n3,2,3\n");
	reject(fn() => CommerceProductImport::read($path));
	file_put_contents($path, "product_id,expected_quantity,quantity\n3,1,=1+1\n");
	reject(fn() => CommerceProductImport::read($path));
} finally {
	unlink($path);
}
echo "Trade contract fixtures passed.\n";
