<?php
namespace Opencart\System\Library;

final class CommerceOrderSnapshot {
	/**
	 * Capture persisted financial values, not live product prices or live rates. Called under the order transaction. The first snapshot is never overwritten.
	 *
	 * @param DB                   $db
	 * @param string               $prefix
	 * @param array<string, mixed> $order
	 */
	public static function capture(DB $db, string $prefix, array $order): void {
		if (!preg_match('/^[a-z0-9_]*$/D', $prefix)) {
			throw new \InvalidArgumentException('Invalid table prefix.');
		}
		$id = (int)$order['order_id'];
		$table = "`" . $prefix . "commerce_order_snapshot`";
		if ($db->query("SELECT order_id FROM " . $table . " WHERE order_id=" . $id . " FOR UPDATE")->num_rows) {
			return;
		}
		$currency = (string)$order['currency_code'];
		$rate = (string)$order['currency_value'];
		$total = (string)$order['total'];
		$meta = $db->query("SELECT decimal_place FROM `" . $prefix . "currency` WHERE currency_id=" . (int)$order['currency_id'] . " AND code='" . $db->escape($currency) . "'");
		if (!$meta->num_rows || !preg_match('/^[A-Z]{3}$/D', $currency)) {
			throw new \RuntimeException('Order currency unavailable.');
		}
		$decimals = (int)$meta->row['decimal_place'];
		$minor = CommerceMoney::minor($total, $rate, $decimals);
		$lines = $db->query("SELECT order_product_id, product_id, master_id, quantity, price, total, tax, cm_price_currency, cm_price_amount, cm_price_rate FROM `" . $prefix . "order_product` WHERE order_id=" . $id . " ORDER BY order_product_id");
		$options = $db->query("SELECT order_product_id, product_option_id, product_option_value_id, type FROM `" . $prefix . "order_option` WHERE order_id=" . $id . " ORDER BY order_option_id");
		$totals = $db->query("SELECT extension, code, value, sort_order FROM `" . $prefix . "order_total` WHERE order_id=" . $id . " ORDER BY sort_order, order_total_id");
		$payload = json_encode(['version' => 1, 'currency' => $currency, 'rate' => $rate, 'total' => $total, 'decimals' => $decimals, 'minor' => $minor, 'lines' => $lines->rows, 'options' => $options->rows, 'totals' => $totals->rows], JSON_THROW_ON_ERROR);
		$db->query("INSERT INTO " . $table . " SET order_id=" . $id . ", currency='" . $currency . "', amount_minor=" . $minor . ", payload='" . $db->escape($payload) . "', digest='" . hash('sha256', $payload) . "', date_added=NOW()");
	}
}
