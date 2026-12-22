<?php
namespace Opencart\System\Library;

/**
 * Single-stock-location journal. All calls to move() must run under the same
 * order transaction; no network requests or transaction commits in hooks.
 */
final class CommerceInventory {
	public static function transaction(DB $db, string $prefix, callable $operation): mixed {
		self::prefix($prefix);
		$lock = "CONCAT('cm-trade:', MD5(CONCAT(DATABASE(), '" . $prefix . "')))";
		$result = $db->query("SELECT GET_LOCK(" . $lock . ", 10) AS acquired");
		if (!(int)$result->row['acquired']) {
			throw new \RuntimeException('Commerce operation busy.');
		}

		try {
			$db->query("START TRANSACTION");

			try {
				$result = $operation();
				$db->query("COMMIT");

				return $result;
			} catch (\Throwable $error) {
				$db->query("ROLLBACK");

				throw $error;
			}
		} finally {
			$db->query("SELECT RELEASE_LOCK(" . $lock . ")");
		}
	}

	private static function prefix(string $prefix): void {
		if (!preg_match('/^[a-z0-9_]*$/D', $prefix)) {
			throw new \InvalidArgumentException('Invalid table prefix.');
		}
	}

	/**
	 * Build a deterministic aggregate for duplicates, variants and options.
	 *
	 * @param DB     $db
	 * @param string $prefix
	 * @param int    $orderId
	 *
	 * @return array{product: array<int, int>, option: array<int, int>}
	 */
	private static function targets(DB $db, string $prefix, int $orderId): array {
		$targets = ['product' => [], 'option' => []];
		$lines = $db->query("SELECT order_product_id, product_id, master_id, quantity FROM `" . $prefix . "order_product` WHERE order_id=" . $orderId);
		foreach ($lines->rows as $line) {
			$amount = (int)$line['quantity'];
			$product = (int)$line['product_id'];
			if ($amount <= 0 || $product <= 0) {
				throw new \RuntimeException('Invalid order stock quantity.');
			}
			foreach (array_unique([$product, (int)$line['master_id']]) as $id) {
				if ($id > 0) {
					$targets['product'][$id] = ($targets['product'][$id] ?? 0) + $amount;
				}
			}
			$options = $db->query("SELECT DISTINCT product_option_value_id FROM `" . $prefix . "order_option` WHERE order_id=" . $orderId . " AND order_product_id=" . (int)$line['order_product_id'] . " AND product_option_value_id>0");
			foreach ($options->rows as $option) {
				$id = (int)$option['product_option_value_id'];
				$targets['option'][$id] = ($targets['option'][$id] ?? 0) + $amount;
			}
		}
		foreach ($targets as &$rows) {
			ksort($rows, SORT_NUMERIC);
		}
		unset($rows);

		return $targets;
	}

	public static function move(DB $db, string $prefix, int $orderId, bool $consume, bool $backorder = false): void {
		self::prefix($prefix);
		if ($orderId <= 0) {
			throw new \InvalidArgumentException('Invalid order.');
		}
		$journal = "`" . $prefix . "commerce_stock_movement`";
		$history = $db->query("SELECT movement_id, kind, target_id, quantity, released FROM " . $journal . " WHERE order_id=" . $orderId . " ORDER BY kind, target_id, movement_id FOR UPDATE");
		$active = array_filter($history->rows, static fn (array $r): bool => !(int)$r['released']);
		if (($consume && $active) || (!$consume && $history->num_rows && !$active)) {
			return; // replay of an already committed move
		}
		$tracked = !$consume && (bool)$active;
		if ($tracked) {
			$targets = ['product' => [], 'option' => []];
			foreach ($active as $row) {
				if (isset($targets[$row['kind']])) {
					$id = (int)$row['target_id'];
					$targets[$row['kind']][$id] = ($targets[$row['kind']][$id] ?? 0) + (int)$row['quantity'];
				}
			}
		} else {
			$targets = self::targets($db, $prefix, $orderId);
		}
		$changes = [];
		foreach ($targets as $kind => $rows) {
			ksort($rows, SORT_NUMERIC);
			$table = $kind === 'product' ? 'product' : 'product_option_value';
			$key = $table . '_id';
			foreach ($rows as $id => $amount) {
				$row = $db->query("SELECT quantity, subtract FROM `" . $prefix . $table . "` WHERE `" . $key . "`=" . (int)$id . " FOR UPDATE");
				if (!$row->num_rows) {
					if ($consume) {
						throw new \RuntimeException('Order stock target no longer exists.');
					}
					continue; // no deleted item can be restored
				}
				if (!$tracked && !(int)$row->row['subtract']) {
					continue;
				}
				$quantity = (int)$row->row['quantity'] + ($consume ? -$amount : $amount);
				if ($amount <= 0 || $amount > 2147483647 || $quantity < -2147483648 || $quantity > 2147483647 || ($consume && !$backorder && $quantity < 0)) {
					throw new \RuntimeException('Insufficient or invalid stock.');
				}
				$changes[] = [$kind, $table, $key, (int)$id, $amount, $quantity];
			}
		}
		foreach ($changes as [$kind, $table, $key, $id, $amount, $quantity]) {
			$db->query("UPDATE `" . $prefix . $table . "` SET quantity=" . $quantity . " WHERE `" . $key . "`=" . $id);
			if ($consume) {
				$db->query("INSERT INTO " . $journal . " SET order_id=" . $orderId . ", kind='" . $kind . "', target_id=" . $id . ", quantity=" . $amount . ", date_added=NOW()");
			}
		}
		if ($consume) {
			// Includes orders which have no subtractable stock.
			$db->query("INSERT INTO " . $journal . " SET order_id=" . $orderId . ", kind='marker', target_id=0, quantity=0, date_added=NOW()");
		} elseif ($tracked) {
			$db->query("UPDATE " . $journal . " SET released=1, date_released=NOW() WHERE order_id=" . $orderId . " AND released=0");
		} else {
			// Pre-upgrade orders have no journal. Preserve legacy restock once.
			$db->query("INSERT INTO " . $journal . " SET order_id=" . $orderId . ", kind='marker', target_id=0, quantity=0, released=1, date_added=NOW(), date_released=NOW()");
		}
	}
}
