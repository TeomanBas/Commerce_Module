<?php
// Pipe via stdin into the web container. No user contact data or credentials.
if (PHP_SAPI !== 'cli') {
	exit(1);
}

require '/var/www/html/config.php';
require DIR_SYSTEM . 'library/db.php';
require DIR_SYSTEM . 'library/db/mysqli.php';

$db = new \Opencart\System\Library\DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
$p = DB_PREFIX;
$db->query("START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY");
$products = $db->query("SELECT product_id, model AS sku, quantity, cm_price_currency AS currency, cm_price_amount AS amount FROM `" . $p . "product` WHERE status = 1 ORDER BY product_id")->rows;
$descriptions = $db->query("SELECT d.product_id, l.code AS locale, d.name, d.meta_title, d.meta_description, CHAR_LENGTH(d.description) AS description_length, p.image FROM `" . $p . "product_description` d JOIN `" . $p . "language` l ON l.language_id=d.language_id JOIN `" . $p . "product` p ON p.product_id=d.product_id WHERE p.status=1 AND l.status=1 AND p.date_available<=NOW() ORDER BY d.product_id,l.code")->rows;
$orders = $db->query("SELECT s.order_id, s.currency, s.amount_minor, s.date_added, o.order_status_id FROM `" . $p . "commerce_order_snapshot` s JOIN `" . $p . "order` o ON o.order_id=s.order_id ORDER BY s.order_id")->rows;
$db->query("COMMIT");
echo json_encode(['products' => $products, 'orders' => $orders, 'descriptions' => $descriptions], JSON_THROW_ON_ERROR);
