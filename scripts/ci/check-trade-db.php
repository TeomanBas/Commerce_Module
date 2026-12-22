<?php
// Disposable CI only; synthetic order and product records are cleaned by the runner.
require '/var/www/html/config.php';
foreach (['db', 'db/mysqli', 'commerce_inventory', 'commerce_money', 'commerce_order_snapshot', 'commerce_product_import'] as $library) {
	require DIR_SYSTEM . 'library/' . $library . '.php';
}
use Opencart\System\Library\DB;
use Opencart\System\Library\CommerceInventory;
use Opencart\System\Library\CommerceOrderSnapshot;
use Opencart\System\Library\CommerceProductImport;

function verify(bool $condition, string $message): void {
	if (!$condition) {
		throw new LogicException($message);
	}
}
if (DB_PREFIX !== 'cm_') {
	throw new RuntimeException('Expected isolated CI prefix.');
}
$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
$mode = getenv('CM_TRADE_MODE');

if ($mode === 'setup') {
	$ids = CommerceInventory::transaction($db, DB_PREFIX, function () use ($db): array {
		$db->query("INSERT INTO cm_product SET model='CM_TRADE_CI', quantity=1, subtract=1, price=100");
		$product = $db->getLastId();
		$db->query("INSERT INTO cm_product_option_value SET product_id=" . $product . ", quantity=1, subtract=1");
		$option = $db->getLastId();
		$currency = $db->query("SELECT currency_id, code FROM cm_currency WHERE code='TRY'");
		verify((bool)$currency->num_rows, 'CI needs TRY.');
		$orders = [];
		for ($i = 0; $i < 2; ++$i) {
			$db->query("INSERT INTO cm_order SET total=120, currency_code='TRY', currency_id=" . (int)$currency->row['currency_id'] . ", currency_value=1");
			$order = $db->getLastId();
			$orders[] = $order;
			$db->query("INSERT INTO cm_order_product SET order_id=" . $order . ", product_id=" . $product . ", model='CM_TRADE_CI', quantity=1, price=100, total=100, tax=20");
			$line = $db->getLastId();
			$db->query("INSERT INTO cm_order_option SET order_id=" . $order . ", order_product_id=" . $line . ", product_option_value_id=" . $option . ", type='select'");
			$db->query("INSERT INTO cm_order_total SET order_id=" . $order . ", code='total', value=120");
		}
		return array_merge([$product, $option], $orders);
	});
	echo implode(',', $ids);
	exit;
}

$fixture = getenv('CM_TRADE_FIXTURE');
if (!preg_match('/^[1-9][0-9]*(,[1-9][0-9]*){3}$/D', $fixture ?: '')) {
	throw new RuntimeException('Missing fixture.');
}
[$product, $option, $one, $two] = array_map('intval', explode(',', $fixture));
verify($db->query("SELECT product_id FROM cm_product WHERE model='CM_TRADE_CI' AND product_id=" . $product)->num_rows === 1, 'Fixture check.');
if ($mode === 'consume') {
	$order = getenv('CM_TRADE_ORDER') === '1' ? $one : $two;
	try {
		CommerceInventory::transaction($db, DB_PREFIX, fn() => CommerceInventory::move($db, DB_PREFIX, $order, true));
		echo "consumed\n";
	} catch (RuntimeException $error) {
		echo "rejected\n";
	}
	exit;
}
if ($mode === 'verify') {
	CommerceInventory::transaction($db, DB_PREFIX, function () use ($db, $product, $option, $one, $two): void {
		$active = $db->query("SELECT order_id FROM cm_commerce_stock_movement WHERE kind='marker' AND released=0 AND order_id IN (" . $one . "," . $two . ")");
		verify($active->num_rows === 1, 'Only one reservation may succeed.');
		$id = (int)$active->row['order_id'];
		$stock = static fn(): int => (int)$db->query("SELECT quantity FROM cm_product WHERE product_id=" . $product)->row['quantity'];
		$optionStock = static fn(): int => (int)$db->query("SELECT quantity FROM cm_product_option_value WHERE product_option_value_id=" . $option)->row['quantity'];
		verify($stock() === 0 && $optionStock() === 0, 'Product and option stock.');
		CommerceInventory::move($db, DB_PREFIX, $id, true);
		verify($stock() === 0, 'Duplicate consume.');
		$order = $db->query("SELECT * FROM cm_order WHERE order_id=" . $id)->row;
		CommerceOrderSnapshot::capture($db, DB_PREFIX, $order);
		$db->query("UPDATE cm_order SET total=999 WHERE order_id=" . $id);
		CommerceOrderSnapshot::capture($db, DB_PREFIX, $db->query("SELECT * FROM cm_order WHERE order_id=" . $id)->row);
		$snapshot = $db->query("SELECT amount_minor, payload, digest FROM cm_commerce_order_snapshot WHERE order_id=" . $id)->row;
		verify((int)$snapshot['amount_minor'] === 12000 && hash('sha256', $snapshot['payload']) === $snapshot['digest'], 'First financial snapshot retained.');
		// Release originally subtracted quantity even after a later subtract flag change.
		$db->query("UPDATE cm_product SET subtract=0 WHERE product_id=" . $product);
		$db->query("UPDATE cm_product_option_value SET subtract=0 WHERE product_option_value_id=" . $option);
		CommerceInventory::move($db, DB_PREFIX, $id, false);
		CommerceInventory::move($db, DB_PREFIX, $id, false);
		verify($stock() === 1 && $optionStock() === 1, 'Exact once-only release.');
	});
	$batch = ['sha256' => str_repeat('a', 64), 'rows' => [$product => ['expected' => 1, 'quantity' => 3]]];
	$preview = CommerceProductImport::process($db, DB_PREFIX, $batch);
	verify(count($preview['changes']) === 1 && !$preview['applied'], 'CSV read-only preview.');
	$stale = ['sha256' => str_repeat('b', 64), 'rows' => [$product => ['expected' => 0, 'quantity' => 9]]];
	verify(count(CommerceProductImport::process($db, DB_PREFIX, $stale, true)['errors']) === 1, 'CSV stale rejection.');
	verify(CommerceProductImport::process($db, DB_PREFIX, $batch, true)['applied'], 'CSV apply.');
	verify(!CommerceProductImport::process($db, DB_PREFIX, $batch, true)['changes'], 'CSV replay.');
	echo "Trade database fixtures passed.\n";
} elseif ($mode === 'cleanup') {
	foreach (['commerce_stock_movement', 'commerce_order_snapshot', 'order_option', 'order_total', 'order_product', 'order'] as $table) {
		$db->query("DELETE FROM `cm_" . $table . "` WHERE order_id IN (" . $one . "," . $two . ")");
	}
	$db->query("DELETE FROM cm_product_option_value WHERE product_option_value_id=" . $option);
	$db->query("DELETE FROM cm_product WHERE product_id=" . $product);
} else {
	throw new RuntimeException('Unknown fixture action.');
}
