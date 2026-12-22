<?php
namespace Opencart\System\Library;

/** CLI-only, bounded stock import with optimistic quantities and digest approval. */
final class CommerceProductImport {
	/**
	 * @param string $path
	 *
	 * @return array{sha256: string, rows: array<int, array{expected: int, quantity: int}>}
	 */
	public static function read(string $path): array {
		if (!is_file($path) || filesize($path) > 2 * 1024 * 1024) {
			throw new \InvalidArgumentException('CSV file missing or too large.');
		}
		$bytes = file_get_contents($path, false, null, 0, 2 * 1024 * 1024 + 1);
		if ($bytes === false || strlen($bytes) > 2 * 1024 * 1024 || str_contains($bytes, "\0")) {
			throw new \InvalidArgumentException('Invalid CSV file.');
		}
		$stream = fopen('php://temp', 'w+');
		fwrite($stream, $bytes);
		rewind($stream);
		$rows = [];

		try {
			if (fgetcsv($stream, 0, ',', '"', '') !== ['product_id', 'expected_quantity', 'quantity']) {
				throw new \InvalidArgumentException('CSV header must be product_id,expected_quantity,quantity.');
			}
			$line = 1;
			while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
				$line++;
				if (count($row) !== 3 || count($rows) >= 5000) {
					throw new \InvalidArgumentException('Invalid CSV shape at row ' . $line . '.');
				}
				foreach ($row as $value) {
					if (!is_string($value) || !preg_match('/^-?(0|[1-9][0-9]{0,9})$/D', $value) || (int)$value < -2147483648 || (int)$value > 2147483647) {
						throw new \InvalidArgumentException('Invalid integer at row ' . $line . '.');
					}
				}
				[$id, $expected, $quantity] = array_map('intval', $row);
				if ($id <= 0 || $quantity < 0 || isset($rows[$id])) {
					throw new \InvalidArgumentException('Invalid or repeated product at row ' . $line . '.');
				}
				$rows[$id] = ['expected' => $expected, 'quantity' => $quantity];
			}
		} finally {
			fclose($stream);
		}
		if (!$rows) {
			throw new \InvalidArgumentException('CSV is empty.');
		}
		ksort($rows, SORT_NUMERIC);

		return ['sha256' => hash('sha256', $bytes), 'rows' => $rows];
	}

	/**
	 * @param DB                                                                           $db
	 * @param string                                                                       $prefix
	 * @param array{sha256: string, rows: array<int, array{expected: int, quantity: int}>} $batch
	 * @param bool                                                                         $apply
	 *
	 * @return array{sha256: string, applied: bool, changes: list<array{product_id: int, from: int, to: int}>, errors: list<array{product_id: int, error: string, current?: int}>}
	 */
	public static function process(DB $db, string $prefix, array $batch, bool $apply = false): array {
		return CommerceInventory::transaction($db, $prefix, static function() use ($db, $prefix, $batch, $apply): array {
			$changes = [];
			$errors = [];
			foreach ($batch['rows'] as $id => $row) {
				$current = $db->query("SELECT quantity FROM `" . $prefix . "product` WHERE product_id=" . (int)$id . " FOR UPDATE");
				if (!$current->num_rows) {
					$errors[] = ['product_id' => $id, 'error' => 'missing'];
					continue;
				}
				$quantity = (int)$current->row['quantity'];
				if ($quantity === $row['quantity']) {
					continue;
				}
				if ($quantity !== $row['expected']) {
					$errors[] = ['product_id' => $id, 'error' => 'quantity_changed', 'current' => $quantity];
					continue;
				}
				$changes[] = ['product_id' => $id, 'from' => $quantity, 'to' => $row['quantity']];
			}
			if ($apply && !$errors) {
				foreach ($changes as $change) {
					$db->query("UPDATE `" . $prefix . "product` SET quantity=" . $change['to'] . ", date_modified=NOW() WHERE product_id=" . $change['product_id']);
				}
			}

			return ['sha256' => $batch['sha256'], 'applied' => $apply && !$errors, 'changes' => $changes, 'errors' => $errors];
		});
	}
}
