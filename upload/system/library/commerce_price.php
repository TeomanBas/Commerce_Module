<?php
namespace Opencart\System\Library;

/**
 * One tax-exclusive source amount, one currency, and a base-price projection.
 */
final class CommercePrice {
	public const FIELDS = ['cm_price_currency', 'cm_price_amount', 'cm_price_rate'];

	/**
	 * @param mixed $value
	 *
	 * @return float
	 */
	public static function amount($value): float {
		if (!is_scalar($value) || !preg_match('/^\d{1,11}(?:[.,]\d{1,4})?$/D', trim((string)$value))) {
			throw new \InvalidArgumentException('Invalid amount.');
		}

		return (float)str_replace(',', '.', trim((string)$value));
	}

	/**
	 * @param float $amount
	 * @param float $rate   Base currency per source unit
	 *
	 * @return float
	 */
	public static function net(float $amount, float $rate): float {
		$net = round($amount * $rate, 4);

		if (!is_finite($net) || $amount < 0 || $rate <= 0 || $net > 99999999999.9999) {
			throw new \InvalidArgumentException('Invalid price calculation.');
		}

		return $net;
	}

	/**
	 * @param DB                   $db
	 * @param string               $base
	 * @param array<string, mixed> $data
	 * @param bool                 $lock
	 *
	 * @return array<string, mixed>
	 */
	public static function resolve(DB $db, string $base, array $data, bool $lock = false): array {
		$currency = $data['price_currency'] ?? $base;
		$amount = self::amount($data['price'] ?? '');

		if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency)) {
			throw new \InvalidArgumentException('Invalid currency.');
		}

		$rate = 1.0;

		if ($lock) {
			$db->query("SELECT currency_id FROM `" . DB_PREFIX . "currency` WHERE code = '" . $db->escape($currency) . "' FOR UPDATE");
			CommerceRates::assertBase($db, $base);
		}

		if ($currency !== $base) {
			$query = $db->query("SELECT value, cm_rate_base FROM `" . DB_PREFIX . "currency` WHERE code = '" . $db->escape($currency) . "'" . ($lock ? " FOR UPDATE" : ""));

			if (!$query->num_rows || (float)$query->row['value'] <= 0) {
				throw new \InvalidArgumentException('Currency rate unavailable.');
			}

			$rate = (float)$query->row['cm_rate_base'] ?: 1 / (float)$query->row['value'];
		}

		return ['price' => self::net($amount, $rate), 'cm_price_currency' => $currency, 'cm_price_amount' => $amount, 'cm_price_rate' => $rate];
	}

	/**
	 * @param DB                   $db
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	public static function fields(DB $db, array $data): string {
		$currency = $data['cm_price_currency'] ?? '';

		if (!is_string($currency) || !preg_match('/^(?:[A-Z]{3})?$/D', $currency)) {
			throw new \InvalidArgumentException('Invalid currency.');
		}

		return ", `cm_price_currency` = '" . $db->escape($currency) . "', `cm_price_amount` = '" . (float)($data['cm_price_amount'] ?? 0) . "', `cm_price_rate` = '" . (float)($data['cm_price_rate'] ?? 1) . "'";
	}
}
