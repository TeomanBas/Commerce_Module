<?php
namespace Opencart\System\Library;

/** Exact positive decimal multiplication, rounded half up to minor units. */
final class CommerceMoney {
	/**
	 * @param string $value
	 *
	 * @return array{string, int}
	 */
	private static function digits(string $value): array {
		if (!preg_match('/^([0-9]{1,15})(?:\.([0-9]{1,8}))?$/D', $value, $match)) {
			throw new \InvalidArgumentException('Invalid decimal amount.');
		}
		$fraction = $match[2] ?? '';

		return [ltrim($match[1] . $fraction, '0') ?: '0', strlen($fraction)];
	}

	public static function minor(string $amount, string $rate, int $decimals): int {
		if ($decimals < 0 || $decimals > 4) {
			throw new \InvalidArgumentException('Invalid currency precision.');
		}
		[$a, $as] = self::digits($amount);
		[$b, $bs] = self::digits($rate);
		if ($b === '0') {
			throw new \InvalidArgumentException('Invalid zero exchange rate.');
		}
		$digits = array_fill(0, strlen($a) + strlen($b), 0);
		for ($i = strlen($a) - 1; $i >= 0; $i--) {
			for ($j = strlen($b) - 1; $j >= 0; $j--) {
				$digits[$i + $j + 1] += (int)$a[$i] * (int)$b[$j];
			}
		}
		for ($i = count($digits) - 1; $i > 0; $i--) {
			$digits[$i - 1] += intdiv($digits[$i], 10);
			$digits[$i] %= 10;
		}
		$value = ltrim(implode('', $digits), '0') ?: '0';
		$scale = $as + $bs - $decimals;
		$round = false;
		if ($scale > 0) {
			$value = str_pad($value, $scale + 1, '0', STR_PAD_LEFT);
			$round = (int)$value[strlen($value) - $scale] >= 5;
			$value = substr($value, 0, -$scale);
		} elseif ($scale < 0) {
			$value .= str_repeat('0', -$scale);
		}
		$value = ltrim($value, '0') ?: '0';
		$max = (string)PHP_INT_MAX;
		if (strlen($value) > strlen($max) || (strlen($value) === strlen($max) && strcmp($value, $max) > 0) || ($round && $value === $max)) {
			throw new \OverflowException('Minor amount exceeds supported range.');
		}

		return (int)$value + (int)$round;
	}
}
