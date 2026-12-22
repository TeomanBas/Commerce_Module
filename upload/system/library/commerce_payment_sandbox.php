<?php
namespace Opencart\System\Library;

/**
 * Provider-independent, in-memory contract fixture.
 * No HTTP route, payment credentials, live capture or persistent replay store.
 */
final class CommercePaymentSandbox {
	private int $authorized = 0;
	private int $captured = 0;
	private int $refunded = 0;
	/**
	 * @var array<array-key, string>
	 */
	private array $events = [];

	public function __construct(private readonly string $reference, private readonly string $currency, private readonly int $amount, private readonly string $secret) {
		if ($reference === '' || !preg_match('/^[A-Z]{3}$/D', $currency) || $amount <= 0 || strlen($secret) < 32) {
			throw new \InvalidArgumentException('Invalid sandbox payment intent.');
		}
	}

	/**
	 * @param string $body
	 * @param string $signature
	 * @param int    $now
	 *
	 * @return array{authorized: int, captured: int, refunded: int}
	 */
	public function accept(string $body, string $signature, int $now): array {
		if (strlen($body) > 4096 || !hash_equals(hash_hmac('sha256', $body, $this->secret), $signature)) {
			throw new \RuntimeException('Invalid sandbox signature.');
		}
		$data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
		if (!is_array($data) || !is_int($data['time'] ?? null) || $data['time'] < $now - 300 || $data['time'] > $now + 300 || ($data['reference'] ?? '') !== $this->reference || ($data['currency'] ?? '') !== $this->currency || !is_int($data['amount'] ?? null) || $data['amount'] <= 0 || !is_string($data['event_id'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $data['event_id'])) {
			throw new \RuntimeException('Invalid sandbox event.');
		}
		$id = $data['event_id'];
		$digest = hash('sha256', $body);
		if (isset($this->events[$id])) {
			if ($this->events[$id] !== $digest) {
				throw new \RuntimeException('Event ID collision.');
			}

			return $this->state();
		}
		$amount = $data['amount'];
		switch ($data['type'] ?? '') {
			case 'authorize':
				if ($this->authorized !== 0 || $amount !== $this->amount) {
					throw new \RuntimeException('Invalid authorization.');
				}
				$this->authorized = $amount;
				break;
			case 'capture':
				if ($amount > $this->authorized - $this->captured) {
					throw new \RuntimeException('Invalid capture.');
				}
				$this->captured += $amount;
				break;
			case 'refund':
				if ($amount > $this->captured - $this->refunded) {
					throw new \RuntimeException('Invalid refund.');
				}
				$this->refunded += $amount;
				break;
			default:
				throw new \RuntimeException('Unsupported sandbox event.');
		}
		$this->events[$id] = $digest;

		return $this->state();
	}

	/**
	 * @return array{authorized: int, captured: int, refunded: int}
	 */
	public function state(): array {
		return ['authorized' => $this->authorized, 'captured' => $this->captured, 'refunded' => $this->refunded];
	}
}
