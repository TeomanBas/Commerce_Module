<?php
namespace Opencart\System\Library;

/**
 * Source amounts and the tax-exclusive base currency projection.
 */
final class CommercePrice {
	public const FIELDS = ['cm_price_currency', 'cm_price_amount', 'cm_price_inclusive', 'cm_price_tax_rate', 'cm_price_rate', 'cm_price_alt_currency', 'cm_price_alt_amount'];

	/**
	 * @param mixed $value
	 *
	 * @return float
	 */
	public static function amount($value): float {
		if (!is_scalar($value) || !preg_match('/^\d{1,9}(?:[.,]\d{1,4})?$/D', trim((string)$value))) {
			throw new \InvalidArgumentException('Invalid amount.');
		}

		return (float)str_replace(',', '.', trim((string)$value));
	}

	/**
	 * @param float $amount
	 * @param float $rate   Base currency per source unit
	 * @param float $tax
	 *
	 * @return float
	 */
	public static function net(float $amount, float $rate, float $tax): float {
		if (!is_finite($amount) || !is_finite($rate) || !is_finite($tax) || $amount < 0 || $rate <= 0 || $tax < 0 || $tax > 100) {
			throw new \InvalidArgumentException('Invalid price calculation.');
		}

		$net = round($amount * $rate / (1 + $tax / 100), 4);

		if ($net > 99999999999.9999 || !is_finite($net)) {
			throw new \InvalidArgumentException('Price exceeds the database limit.');
		}

		return $net;
	}

	/**
	 * @param DB                   $db
	 * @param string               $base
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	public static function resolve(DB $db, string $base, array $data): array {
		$manual = $data['price'] ?? '';
		$currency = $data['cm_foreign_currency'] ?? '';
		$alt_currency = '';
		$alt_amount = 0.0;
		$foreign = $data['cm_foreign_price'] ?? '';

		if (is_scalar($foreign) && trim((string)$foreign) !== '') {
			if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency) || $currency === $base) {
				throw new \InvalidArgumentException('Invalid foreign currency.');
			}

			$alt_currency = $currency;
			$alt_amount = self::amount($foreign);
		}

		if (is_scalar($manual) && trim((string)$manual) !== '') {
			$amount = self::amount($manual);
			$currency = $base;
			$rate = 1.0;
		} else {
			if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency) || $currency === $base) {
				throw new \InvalidArgumentException('Select a source currency.');
			}

			$amount = self::amount($data['cm_foreign_price'] ?? '');
			$query = $db->query("SELECT `value` FROM `" . DB_PREFIX . "currency` WHERE `code` = '" . $db->escape($currency) . "'");

			if (!$query->num_rows || (float)$query->row['value'] <= 0) {
				throw new \InvalidArgumentException('No valid currency rate.');
			}

			$rate = 1 / (float)$query->row['value'];
		}

		$inclusive = (string)($data['cm_price_inclusive'] ?? '0') === '1';
		$tax = 0.0;

		// Gross entry uses one reference percentage. Actual checkout tax
		// remains dependent on shipping address and customer group.
		if ($inclusive && (int)$data['tax_class_id']) {
			$query = $db->query("SELECT r.`rate`, r.`type` FROM `" . DB_PREFIX . "tax_rule` t JOIN `" . DB_PREFIX . "tax_rate` r ON t.`tax_rate_id` = r.`tax_rate_id` WHERE t.`tax_class_id` = '" . (int)$data['tax_class_id'] . "'");

			if ($query->num_rows !== 1 || $query->row['type'] !== 'P') {
				throw new \InvalidArgumentException('Gross entry requires one percentage tax.');
			}

			$tax = (float)$query->row['rate'];
		}

		return [
			'price'                 => self::net($amount, $rate, $tax),
			'cm_price_currency'     => $currency,
			'cm_price_amount'       => $amount,
			'cm_price_inclusive'    => $inclusive ? 1 : 0,
			'cm_price_tax_rate'     => $tax,
			'cm_price_rate'         => $rate,
			'cm_price_alt_currency' => $alt_currency,
			'cm_price_alt_amount'   => $alt_amount
		];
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

		$alt = $data['cm_price_alt_currency'] ?? '';

		if (!is_string($alt) || !preg_match('/^(?:[A-Z]{3})?$/D', $alt)) {
			throw new \InvalidArgumentException('Invalid alternative currency.');
		}

		return ", `cm_price_currency` = '" . $db->escape($currency) . "', `cm_price_amount` = '" . (float)($data['cm_price_amount'] ?? 0) . "', `cm_price_inclusive` = '" . (int)($data['cm_price_inclusive'] ?? 0) . "', `cm_price_tax_rate` = '" . (float)($data['cm_price_tax_rate'] ?? 0) . "', `cm_price_rate` = '" . (float)($data['cm_price_rate'] ?? 1) . "', `cm_price_alt_currency` = '" . $db->escape($alt) . "', `cm_price_alt_amount` = '" . (float)($data['cm_price_alt_amount'] ?? 0) . "'";
	}
}
