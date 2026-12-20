<?php
namespace Opencart\System\Library;

/**
 * Change the accounting currency during initial setup without relabeling amounts.
 * The application still has a single accounting currency; historical orders are immutable.
 */
final class CommerceBaseCurrency {
	/**
	 * @param DB       $db
	 * @param string   $old
	 * @param string   $new
	 * @param callable $save
	 *
	 * @return void
	 */
	public static function change(DB $db, string $old, string $new, callable $save): void {
		if (!preg_match('/^[A-Z]{3}$/D', $new) || $old === $new) {
			throw new \InvalidArgumentException('Invalid target currency.');
		}

		$lock = $db->query("SELECT GET_LOCK(CONCAT('cm-rates:', MD5(CONCAT(DATABASE(), '" . $db->escape(DB_PREFIX) . "'))), 0) AS acquired");

		if (!(int)$lock->row['acquired']) {
			throw new \RuntimeException('Currency update is running.');
		}

		try {
			$db->query("START TRANSACTION");

			try {
				$currencies = $db->query("SELECT * FROM `" . DB_PREFIX . "currency` ORDER BY code FOR UPDATE");
				CommerceRates::assertBase($db, $old);
				$maintenance = $db->query("SELECT value FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = 'config_maintenance' FOR UPDATE");

				if (empty($maintenance->row['value'])) {
					throw new \RuntimeException('Maintenance mode required.');
				}

				$rows = array_column($currencies->rows, null, 'code');
				$factor = (float)($rows[$new]['cm_rate_base'] ?? 0);

				if ($factor <= 0 || !isset($rows[$old]) || (float)$rows[$old]['value'] !== 1.0) {
					throw new \InvalidArgumentException('Target currency requires a known rate.');
				}

				// Do not silently convert financial history, active carts, or any second store.
				foreach (['order', 'order_product', 'order_total', 'customer_transaction', 'coupon_history', 'subscription', 'cart', 'store'] as $table) {
					$query = $db->query("SELECT 1 FROM `" . DB_PREFIX . $table . "` LIMIT 1 FOR UPDATE");

					if ($query->num_rows) {
						throw new \DomainException('Existing financial activity or another store requires a separate migration.');
					}
				}

				$affiliate = $db->query("SELECT 1 FROM `" . DB_PREFIX . "customer_affiliate` WHERE balance <> 0 LIMIT 1 FOR UPDATE");
				$custom = $db->query("SELECT 1 FROM `" . DB_PREFIX . "extension_install` WHERE code <> 'opencart' LIMIT 1 FOR UPDATE");
				$extensions = $db->query("SELECT 1 FROM `" . DB_PREFIX . "extension` WHERE (type = 'shipping' AND code <> 'flat') OR (type = 'payment' AND code NOT IN ('cod','free_checkout')) OR (type = 'total' AND code NOT IN ('credit','shipping','sub_total','tax','total','handling','low_order_fee','coupon','reward')) LIMIT 1 FOR UPDATE");

				if ($affiliate->num_rows || $custom->num_rows || $extensions->num_rows) {
					throw new \DomainException('Financial extension or balance requires an explicit migration.');
				}

				// Direct rates are old-base units per source unit. Re-express every known rate in the new base.
				$rates = [];

				foreach ($rows as $code => $row) {
					$direct = (float)$row['cm_rate_base'] ?: ((float)$row['value'] > 0 ? 1 / (float)$row['value'] : 0);

					if ($direct <= 0) {
						continue;
					}

					$rate = $code === $new ? 1.0 : round($direct / $factor, 8);
					$inverse = $rate > 0 ? round(1 / $rate, 8) : 0;

					if (!is_finite($rate) || $rate <= 0 || $rate >= 100000000 || $inverse <= 0 || $inverse >= 10000000) {
						throw new \RuntimeException('Rebased rate exceeds supported precision.');
					}

					$rates[$code] = $rate;
					$db->query("UPDATE `" . DB_PREFIX . "currency` SET cm_rate_base = '" . number_format($rate, 8, '.', '') . "', value = '" . number_format($inverse, 8, '.', '') . "', cm_rate_checked = '', date_modified = NOW() WHERE currency_id = '" . (int)$row['currency_id'] . "'");
				}

				$db->query("UPDATE `" . DB_PREFIX . "currency` SET status = 1, cm_rate_mode = 'manual', cm_rate_base = 1, value = 1 WHERE code = '" . $db->escape($new) . "'");

				$products = $db->query("SELECT product_id, price, cm_price_currency, cm_price_amount FROM `" . DB_PREFIX . "product` FOR UPDATE");

				foreach ($products->rows as $product) {
					$source = $product['cm_price_currency'];

					if ($source !== '' && !isset($rates[$source])) {
						throw new \RuntimeException('A product is missing its source rate.');
					}

					$rate = $source !== '' ? $rates[$source] : 1.0;
					$amount = $source !== '' ? (float)$product['cm_price_amount'] : (float)$product['price'] / $factor;
					$price = CommercePrice::net($amount, $rate);
					$db->query("UPDATE `" . DB_PREFIX . "product` SET price = '" . number_format($price, 4, '.', '') . "', cm_price_rate = '" . number_format($rate, 8, '.', '') . "' WHERE product_id = '" . (int)$product['product_id'] . "'");
				}

				// Existing fixed adjustments must retain their economic value; percentages and points must not change.
				$divide = number_format($factor, 8, '.', '');
				$fields = [
					['product_discount', 'price', "type <> 'P'"],
					['product_option_value', 'price', '1=1'],
					['product_subscription', 'price', '1=1'],
					['product_subscription', 'trial_price', '1=1'],
					['tax_rate', 'rate', "type = 'F'"],
					['coupon', 'discount', "type = 'F'"],
					['coupon', 'total', '1=1']
				];

				foreach ($fields as [$table, $field, $where]) {
					$limit = $table === 'product_subscription' ? '999999.9999' : '99999999999.9999';
					$overflow = $db->query("SELECT 1 FROM `" . DB_PREFIX . $table . "` WHERE (" . $where . ") AND ABS(`" . $field . "`) / " . $divide . " > " . $limit . " LIMIT 1 FOR UPDATE");

					if ($overflow->num_rows) {
						throw new \RuntimeException('Converted amount exceeds supported precision.');
					}

					$db->query("UPDATE `" . DB_PREFIX . $table . "` SET `" . $field . "` = ROUND(`" . $field . "` / " . $divide . ", 4) WHERE " . $where);
				}

				$settings = $db->query("SELECT setting_id, value FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` IN ('shipping_flat_cost','payment_cod_total','total_handling_total','total_handling_fee','total_low_order_fee_total','total_low_order_fee_fee') FOR UPDATE");

				foreach ($settings->rows as $setting) {
					if (!is_numeric($setting['value'])) {
						throw new \RuntimeException('Fixed amount setting cannot be converted.');
					}

					$amount = number_format((float)$setting['value'] / $factor, 4, '.', '');
					$db->query("UPDATE `" . DB_PREFIX . "setting` SET value = '" . $amount . "' WHERE setting_id = '" . (int)$setting['setting_id'] . "'");
				}

				// Old published observations retain their own base label.
				$db->query("UPDATE `" . DB_PREFIX . "commerce_rate_history` SET base_code = '" . $db->escape($old) . "' WHERE base_code = ''");

				$save();
				$db->query("COMMIT");
			} catch (\Throwable $e) {
				$db->query("ROLLBACK");

				throw $e;
			}
		} finally {
			$db->query("SELECT RELEASE_LOCK(CONCAT('cm-rates:', MD5(CONCAT(DATABASE(), '" . $db->escape(DB_PREFIX) . "'))))");
		}
	}
}
