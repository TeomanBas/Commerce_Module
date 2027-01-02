<?php
namespace Opencart\System\Library;

/** Strict weight tariff parser shared by administration and checkout. */
final class CommerceShipping {
	/**
	 * @param string $raw
	 *
	 * @return array<int, array{limit: float, cost: float}>|null
	 */
	public static function rates(string $raw): ?array {
		if (trim($raw) === '' || strlen($raw) > 16384) {
			return null;
		}

		$rates = [];
		$previous = -1.0;

		foreach (explode(',', $raw) as $row) {
			if (!preg_match('/^\s*(\d+(?:\.\d+)?)\s*:\s*(\d+(?:\.\d+)?)\s*$/D', $row, $match)) {
				return null;
			}

			$limit = (float)$match[1];
			$cost = (float)$match[2];

			if (!is_finite($limit) || !is_finite($cost) || $limit <= $previous) {
				return null;
			}

			$rates[] = ['limit' => $limit, 'cost' => $cost];
			$previous = $limit;
		}

		return $rates;
	}

	/**
	 * Dimensions in centimetres, result in kilograms for the selected divisor.
	 *
	 * @param float $length
	 * @param float $width
	 * @param float $height
	 * @param int   $quantity
	 * @param float $divisor
	 */
	public static function volumetricWeight(float $length, float $width, float $height, int $quantity, float $divisor): ?float {
		if ($length <= 0 || $width <= 0 || $height <= 0 || $quantity < 1 || $divisor < 1 || $divisor > 100000) {
			return null;
		}

		$result = $length * $width * $height * $quantity / $divisor;

		return is_finite($result) && $result > 0 ? $result : null;
	}

	/**
	 * Estimate a tariff without persisting settings. No tax or currency conversion.
	 *
	 * @param mixed $raw
	 * @param mixed $weight
	 *
	 * @return array{covered: bool, limit: float|null, cost: float|null}|null
	 */
	public static function preview(mixed $raw, mixed $weight): ?array {
		if (!is_string($raw) || (!is_string($weight) && !is_int($weight) && !is_float($weight))
			|| !preg_match('/^\d{1,9}(?:\.\d{1,6})?$/D', (string)$weight)) {
			return null;
		}

		$rates = self::rates($raw);
		if ($rates === null) {
			return null;
		}

		foreach ($rates as $rate) {
			if ((float)$weight <= $rate['limit']) {
				return ['covered' => true, 'limit' => $rate['limit'], 'cost' => $rate['cost']];
			}
		}

		return ['covered' => false, 'limit' => null, 'cost' => null];
	}

	public static function quote(string $raw, float $weight): ?float {
		if (!is_finite($weight) || $weight < 0) {
			return null;
		}

		foreach (self::rates($raw) ?? [] as $rate) {
			if ($weight <= $rate['limit']) {
				return $rate['cost'];
			}
		}

		return null;
	}
}
