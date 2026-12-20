<?php
// Only invoked in the isolated CI database. Creates and cleans synthetic products.
require '/var/www/html/config.php';
require DIR_SYSTEM . 'library/db.php';
require DIR_SYSTEM . 'library/db/mysqli.php';
require DIR_SYSTEM . 'library/commerce_price.php';
require DIR_SYSTEM . 'library/commerce_rates.php';

use Opencart\System\Library\DB;
use Opencart\System\Library\CommercePrice;
use Opencart\System\Library\CommerceRates;

$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
if (DB_PREFIX !== 'cm_') {
	throw new RuntimeException('Expected isolated CI prefix.');
}

$ids = [];
try {
	$db->query("INSERT INTO cm_product SET model='CM_CI_FIXED', price=1000, cm_price_currency='TRY', cm_price_amount=1000");
	$ids[] = $db->getLastId();
	$db->query("INSERT INTO cm_product SET model='CM_CI_FX', price=4000, cm_price_currency='USD', cm_price_amount=100, cm_price_rate=40");
	$ids[] = $db->getLastId();
	CommerceRates::apply($db, ['USD' => 50.0], 'manual', date('Y-m-d'), 'TRY');
	$fixed = $db->query("SELECT price FROM cm_product WHERE product_id=" . (int)$ids[0]);
	$foreign = $db->query("SELECT price, cm_price_amount FROM cm_product WHERE product_id=" . (int)$ids[1]);
	if ((float)$fixed->row['price'] !== 1000.0 || (float)$foreign->row['price'] !== 5000.0 || (float)$foreign->row['cm_price_amount'] !== 100.0) {
		throw new RuntimeException('Fixed/foreign price projection mismatch.');
	}

	$input = CommercePrice::resolve($db, 'TRY', ['price' => '100', 'price_currency' => 'USD']);
	$fixed_input = CommercePrice::resolve($db, 'TRY', ['price' => '100', 'price_currency' => 'TRY']);

	if ($input['price'] !== 5000.0 || $input['cm_price_currency'] !== 'USD' || $input['cm_price_amount'] !== 100.0 || $fixed_input['price'] !== 100.0) {
		throw new RuntimeException('Single amount/currency price input failed.');
	}

	$db->query("UPDATE cm_currency SET cm_rate_mode='tcmb_cash_sell' WHERE code='USD'");
	CommerceRates::apply($db, ['USD' => 55.0, 'EUR' => 60.0], 'tcmb_cash_sell', date('Y-m-d'), 'TRY');
	$foreign = $db->query("SELECT price FROM cm_product WHERE product_id=" . (int)$ids[1]);
	$eur = $db->query("SELECT value FROM cm_currency WHERE code='EUR'");

	if ((float)$foreign->row['price'] !== 5500.0 || (float)$eur->row['value'] !== 0.0) {
		throw new RuntimeException('Automatic rate mode modified a manual currency or failed to reprice.');
	}

	try {
		CommerceRates::apply($db, ['USD' => 0.0], 'manual', date('Y-m-d'), 'TRY');
		throw new LogicException('Invalid rate applied.');
	} catch (RuntimeException $e) {
	}
	$foreign = $db->query("SELECT price FROM cm_product WHERE product_id=" . (int)$ids[1]);
	if ((float)$foreign->row['price'] !== 5500.0) {
		throw new RuntimeException('Invalid rate changed price.');
	}
	echo "Database price projection, fixed price and rate rejection OK.\n";
} finally {
	foreach ($ids as $id) {
		$db->query("DELETE FROM cm_product WHERE product_id=" . (int)$id);
	}
	$db->query("UPDATE cm_currency SET value=0, status=0, cm_rate_base=0, cm_rate_mode='manual', cm_rate_checked='' WHERE code='USD'");
	$db->query("DELETE FROM cm_commerce_rate_history WHERE code='USD'");
}
