<?php
namespace Opencart\System\Library;

/** In-memory shipment/return contract fixture; no real carrier or stock changes. */
final class CommerceFulfillmentSandbox {
	/**
	 * @var array<array-key, array{line: int, quantity: int, cancelled: bool}>
	 */
	private array $shipments = [];
	/**
	 * @var array<array-key, array{line: int, quantity: int, cancelled: bool}>
	 */
	private array $returns = [];

	/**
	 * @param array<array-key, mixed> $ordered
	 */
	public function __construct(private readonly array $ordered) {
		foreach ($ordered as $line => $quantity) {
			if (!is_int($line) || $line <= 0 || !is_int($quantity) || $quantity <= 0) {
				throw new \InvalidArgumentException('Invalid order line.');
			}
		}
	}

	public function ship(string $id, int $line, int $quantity): void {
		$this->record($this->shipments, $id, $line, $quantity, $this->ordered[$line] ?? 0);
	}

	public function cancelShipment(string $id): void {
		if (!isset($this->shipments[$id])) {
			throw new \RuntimeException('Unknown shipment.');
		}
		if ($this->shipments[$id]['cancelled']) {
			return;
		}
		$line = $this->shipments[$id]['line'];
		if ($this->sum($this->returns, $line) > $this->sum($this->shipments, $line) - $this->shipments[$id]['quantity']) {
			throw new \RuntimeException('Shipment has returned items.');
		}
		$this->shipments[$id]['cancelled'] = true;
	}

	public function receiveReturn(string $id, int $line, int $quantity): void {
		$this->record($this->returns, $id, $line, $quantity, $this->sum($this->shipments, $line));
	}

	/**
	 * @param array<array-key, array{line: int, quantity: int, cancelled: bool}> $records
	 * @param int                                                                $line
	 *
	 * @return int
	 */
	private function sum(array $records, int $line): int {
		$total = 0;
		foreach ($records as $record) {
			if ($record['line'] === $line && !$record['cancelled']) {
				$total += $record['quantity'];
			}
		}

		return $total;
	}

	/**
	 * @param array<array-key, array{line: int, quantity: int, cancelled: bool}> $records
	 * @param string                                                             $id
	 * @param int                                                                $line
	 * @param int                                                                $quantity
	 * @param int                                                                $limit
	 *
	 * @return void
	 */
	private function record(array &$records, string $id, int $line, int $quantity, int $limit): void {
		if (!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $id) || $line <= 0 || $quantity <= 0) {
			throw new \InvalidArgumentException('Invalid fulfillment event.');
		}
		if (isset($records[$id])) {
			if ($records[$id]['line'] !== $line || $records[$id]['quantity'] !== $quantity) {
				throw new \RuntimeException('Fulfillment event collision.');
			}

			return;
		}
		if ($quantity > $limit - $this->sum($records, $line)) {
			throw new \RuntimeException('Fulfillment quantity exceeds authorized quantity.');
		}
		$records[$id] = ['line' => $line, 'quantity' => $quantity, 'cancelled' => false];
	}
}
