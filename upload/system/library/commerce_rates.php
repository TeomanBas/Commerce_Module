<?php
namespace Opencart\System\Library;

/**
 * Shared currency refresh. Stored values are foreign units per base unit.
 * Fetches only fixed HTTPS endpoints; a failed batch never changes prices.
 */
final class CommerceRates {
	/**
	 * @param string $provider
	 * @param string $base
	 *
	 * @return array{date: string, rates: array<string, float>}
	 */
	public static function fetch(string $provider, string $base): array {
		$urls = [
			'tcmb' => 'https://www.tcmb.gov.tr/kurlar/today.xml',
			'ecb'  => 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml'
		];

		if (!isset($urls[$provider])) {
			throw new \RuntimeException('Unknown rate provider.');
		}

		$curl = curl_init($urls[$provider]);
		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_MAXFILESIZE    => 1048576
		]);
		$xml = curl_exec($curl);
		$status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

		if ($status !== 200 || !is_string($xml)) {
			throw new \RuntimeException('Rate provider unavailable.');
		}

		return self::parse($provider, $base, $xml);
	}

	/**
	 * @param string $provider
	 * @param string $base
	 * @param string $xml
	 *
	 * @return array{date: string, rates: array<string, float>}
	 */
	public static function parse(string $provider, string $base, string $xml): array {
		if (strlen($xml) > 1048576 || stripos($xml, '<!DOCTYPE') !== false) {
			throw new \RuntimeException('Invalid rate document.');
		}

		$dom = new \DOMDocument();

		if (!@$dom->loadXML($xml, LIBXML_NONET) || !$dom->documentElement) {
			throw new \RuntimeException('Invalid rate document.');
		}

		$rates = [];
		$date = '';

		if ($provider === 'tcmb') {
			$day = \DateTimeImmutable::createFromFormat('!d.m.Y', $dom->documentElement->getAttribute('Tarih'));
			$date = $day ? $day->format('Y-m-d') : '';
			$rates['TRY'] = 1.0;

			foreach ($dom->getElementsByTagName('Currency') as $node) {
				$code = $node->getAttribute('CurrencyCode');
				$unit = (float)($node->getElementsByTagName('Unit')->item(0)->textContent ?? 0);
				$sale = (float)($node->getElementsByTagName('ForexSelling')->item(0)->textContent ?? 0);

				if (preg_match('/^[A-Z]{3}$/D', $code) && $unit > 0 && $sale > 0) {
					$rates[$code] = $unit / $sale;
				}
			}
		} elseif ($provider === 'ecb') {
			$rates['EUR'] = 1.0;

			foreach ($dom->getElementsByTagName('Cube') as $node) {
				if ($node->hasAttribute('time')) {
					$date = $node->getAttribute('time');
				}

				$code = $node->getAttribute('currency');
				$value = (float)$node->getAttribute('rate');

				if (preg_match('/^[A-Z]{3}$/D', $code) && $value > 0) {
					$rates[$code] = $value;
				}
			}
		}

		$today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Istanbul'));
		$day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Europe/Istanbul'));

		if (!$day || $day->format('Y-m-d') !== $date || $day > $today || $day < $today->modify('-7 days') || !isset($rates[$base]) || count($rates) < 2) {
			throw new \RuntimeException('Missing or stale currency data.');
		}

		$base_rate = $rates[$base];

		foreach ($rates as $code => $value) {
			$rates[$code] = $value / $base_rate;
		}

		return ['date' => $date, 'rates' => $rates];
	}

	/**
	 * @param DB                   $db
	 * @param array<string, float> $rates
	 * @param string               $provider
	 * @param string               $date
	 * @param string               $base
	 *
	 * @return int
	 */
	public static function apply(DB $db, array $rates, string $provider, string $date, string $base): int {
		$count = 0;
		$db->query("START TRANSACTION");

		try {
			// Lock the rate table and update only configured currencies.
			$rows = $db->query("SELECT `code`, `value` FROM `" . DB_PREFIX . "currency` ORDER BY `code` FOR UPDATE");
			$seen = [];

			foreach ($rows->rows as $row) {
				$code = $row['code'];

				if (!isset($rates[$code])) {
					continue;
				}

				$value = round($rates[$code], 8);

				if (!is_finite($value) || $value <= 0 || $value >= 10000000 || ($code === $base && $value !== 1.0)) {
					throw new \RuntimeException('Invalid rate.');
				}

				$escaped = $db->escape($code);
				$numeric = number_format($value, 8, '.', '');

				if ($code !== $base) {
					$products = $db->query("SELECT `product_id`, `cm_price_amount`, `cm_price_tax_rate` FROM `" . DB_PREFIX . "product` WHERE `cm_price_currency` = '" . $escaped . "' FOR UPDATE");

					foreach ($products->rows as $product) {
						$net = CommercePrice::net((float)$product['cm_price_amount'], 1 / $value, (float)$product['cm_price_tax_rate']);
						$db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . number_format($net, 4, '.', '') . "', `cm_price_rate` = '" . number_format(1 / $value, 8, '.', '') . "' WHERE `product_id` = '" . (int)$product['product_id'] . "'");
					}
				}

				$db->query("UPDATE `" . DB_PREFIX . "currency` SET `value` = '" . $numeric . "', `date_modified` = NOW() WHERE `code` = '" . $escaped . "'");

				$history = $db->query("SELECT `rate_id` FROM `" . DB_PREFIX . "commerce_rate_history` WHERE `code` = '" . $escaped . "' AND `provider` = '" . $db->escape($provider) . "' AND `rate_date` = '" . $db->escape($date) . "' AND `value` = '" . $numeric . "' LIMIT 1");

				if (!$history->num_rows) {
					$db->query("INSERT INTO `" . DB_PREFIX . "commerce_rate_history` SET `code` = '" . $escaped . "', `value` = '" . $numeric . "', `provider` = '" . $db->escape($provider) . "', `rate_date` = '" . $db->escape($date) . "', `date_added` = NOW()");
				}

				$seen[$code] = true;
				$count++;
			}

			if (!isset($seen[$base]) && $provider !== 'manual') {
				throw new \RuntimeException('Base currency missing.');
			}

			if (!$count) {
				throw new \RuntimeException('No configured rates returned.');
			}

			$db->query("COMMIT");
		} catch (\Throwable $e) {
			$db->query("ROLLBACK");

			throw $e;
		}

		return $count;
	}
}
