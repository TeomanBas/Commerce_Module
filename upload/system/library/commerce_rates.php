<?php
namespace Opencart\System\Library;

/**
 * Shared currency refresh. Input rates are base units per foreign unit; legacy value remains inverse.
 * Fetches only fixed HTTPS endpoints; a failed batch never changes prices.
 */
final class CommerceRates {
	public const MODES = ['manual', 'tcmb_fx_buy', 'tcmb_fx_sell', 'tcmb_cash_buy', 'tcmb_cash_sell', 'ecb'];

	private const TCMB_FIELDS = ['tcmb_fx_buy' => 'ForexBuying', 'tcmb_fx_sell' => 'ForexSelling', 'tcmb_cash_buy' => 'BanknoteBuying', 'tcmb_cash_sell' => 'BanknoteSelling'];

	/**
	 * @param string $provider
	 * @param string $base
	 *
	 * @return array{date: string, rates: array<string, float>}
	 */
	public static function fetch(string $provider, string $base): array {
		$urls = array_fill_keys(array_keys(self::TCMB_FIELDS), 'https://www.tcmb.gov.tr/kurlar/today.xml');
		$urls['ecb'] = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

		if (!isset($urls[$provider])) {
			throw new \RuntimeException('Unknown rate provider.');
		}

		$curl = curl_init($urls[$provider]);
		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 25,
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

		if (isset(self::TCMB_FIELDS[$provider])) {
			$raw_date = $dom->documentElement->getAttribute('Tarih');
			$day = \DateTimeImmutable::createFromFormat('!d.m.Y', $raw_date);
			$date = $day && $day->format('d.m.Y') === $raw_date ? $day->format('Y-m-d') : '';
			$rates['TRY'] = 1.0;

			foreach ($dom->getElementsByTagName('Currency') as $node) {
				$code = $node->getAttribute('CurrencyCode');
				$raw_unit = trim($node->getElementsByTagName('Unit')->item(0)->textContent ?? '');
				$raw_rate = trim($node->getElementsByTagName(self::TCMB_FIELDS[$provider])->item(0)->textContent ?? '');
				$unit = is_numeric($raw_unit) ? (float)$raw_unit : 0;
				$sale = is_numeric($raw_rate) ? (float)$raw_rate : 0;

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
				$raw_rate = $node->getAttribute('rate');
				$value = is_numeric($raw_rate) ? (float)$raw_rate : 0;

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
			$rates[$code] = $base_rate / $value;
		}

		return ['date' => $date, 'rates' => $rates];
	}

	/**
	 * Reject an edit calculated against a base which changed while the request was running.
	 *
	 * @param DB     $db
	 * @param string $base
	 *
	 * @return void
	 */
	public static function assertBase(DB $db, string $base): void {
		$query = $db->query("SELECT value FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = 'config_currency' FOR UPDATE");

		if (!$query->num_rows || $query->row['value'] !== $base) {
			throw new \RuntimeException('Accounting currency has changed.');
		}
	}

	/**
	 * @param DB                   $db
	 * @param array<string, float> $rates       Base units per one source unit
	 * @param string               $provider
	 * @param string               $date
	 * @param string               $base
	 * @param bool                 $transaction
	 * @param bool                 $scheduled
	 *
	 * @return int
	 */
	public static function apply(DB $db, array $rates, string $provider, string $date, string $base, bool $transaction = true, bool $scheduled = false): int {
		if (!in_array($provider, self::MODES, true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
			throw new \RuntimeException('Invalid rate metadata.');
		}

		$count = 0;

		if ($transaction) {
			$db->query("START TRANSACTION");
		}

		try {
			$rows = $db->query("SELECT code, cm_rate_mode FROM `" . DB_PREFIX . "currency` ORDER BY code FOR UPDATE");
			self::assertBase($db, $base);

			foreach ($rows->rows as $row) {
				$code = $row['code'];

				if (!isset($rates[$code]) || ($provider !== 'manual' && ($code === $base || $row['cm_rate_mode'] !== $provider))) {
					continue;
				}

				$direct = round($rates[$code], 8);
				$value = $direct > 0 ? round(1 / $direct, 8) : 0;

				if (!is_finite($direct) || $direct <= 0 || $direct >= 100000000 || $value <= 0 || $value >= 10000000 || ($code === $base && $direct !== 1.0)) {
					throw new \RuntimeException('Invalid rate.');
				}

				$escaped = $db->escape($code);
				$numeric = number_format($value, 8, '.', '');
				$rate = number_format($direct, 8, '.', '');

				if ($code !== $base) {
					$products = $db->query("SELECT product_id, cm_price_amount FROM `" . DB_PREFIX . "product` WHERE cm_price_currency = '" . $escaped . "' FOR UPDATE");

					foreach ($products->rows as $product) {
						$net = CommercePrice::net((float)$product['cm_price_amount'], $direct);
						$db->query("UPDATE `" . DB_PREFIX . "product` SET price = '" . number_format($net, 4, '.', '') . "', cm_price_rate = '" . $rate . "' WHERE product_id = '" . (int)$product['product_id'] . "'");
					}
				}

				[$time, $now] = self::schedule($db);
				$checked = $provider !== 'manual' && $scheduled && $now->format('H:i') >= $time ? $now->format('Y-m-d') : '';
				$db->query("UPDATE `" . DB_PREFIX . "currency` SET value = '" . $numeric . "', cm_rate_base = '" . $rate . "', cm_rate_checked = '" . $checked . "', date_modified = NOW() WHERE code = '" . $escaped . "'");

				$history = $db->query("SELECT rate_id FROM `" . DB_PREFIX . "commerce_rate_history` WHERE code = '" . $escaped . "' AND base_code = '" . $db->escape($base) . "' AND provider = '" . $db->escape($provider) . "' AND rate_date = '" . $db->escape($date) . "' AND value = '" . $numeric . "' LIMIT 1");

				if (!$history->num_rows) {
					$db->query("INSERT INTO `" . DB_PREFIX . "commerce_rate_history` SET code = '" . $escaped . "', base_code = '" . $db->escape($base) . "', value = '" . $numeric . "', provider = '" . $db->escape($provider) . "', rate_date = '" . $db->escape($date) . "', date_added = NOW()");
				}

				$count++;
			}

			if (!$count) {
				throw new \RuntimeException('No matching configured rates.');
			}

			if ($transaction) {
				$db->query("COMMIT");
			}
		} catch (\Throwable $e) {
			if ($transaction) {
				$db->query("ROLLBACK");
			}

			throw $e;
		}

		return $count;
	}

	/**
	 * Read the persisted daily refresh time and current local time.
	 *
	 * @param DB $db
	 *
	 * @return array{string, \DateTimeImmutable}
	 */
	public static function schedule(DB $db): array {
		$settings = $db->query("SELECT `key`, `value` FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` IN ('config_currency_update_time', 'config_timezone')");
		$config = array_column($settings->rows, 'value', 'key');
		$time = $config['config_currency_update_time'] ?? '18:30';

		if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time)) {
			$time = '18:30';
		}

		try {
			$zone = new \DateTimeZone($config['config_timezone'] ?? 'Europe/Istanbul');
		} catch (\Exception $e) {
			$zone = new \DateTimeZone('Europe/Istanbul');
		}

		return [$time, new \DateTimeImmutable('now', $zone)];
	}

	/**
	 * Refresh currencies set to an automatic mode. Manual currencies are untouched.
	 * A daily successful check is persisted; unavailable data is retried.
	 *
	 * @param DB                                                                              $db
	 * @param string                                                                          $base
	 * @param bool                                                                            $force
	 * @param callable(string, string): array{date: string, rates: array<string, float>}|null $fetch
	 *
	 * @return int
	 */
	public static function refreshConfigured(DB $db, string $base, bool $force = false, ?callable $fetch = null): int {
		$lock = $db->query("SELECT GET_LOCK(CONCAT('cm-rates:', MD5(CONCAT(DATABASE(), '" . $db->escape(DB_PREFIX) . "'))), 0) AS acquired");

		if (!(int)$lock->row['acquired']) {
			return 0;
		}

		try {
			// Every scheduled entry point, including legacy extension hooks, obeys the master switch.
			$enabled = $db->query("SELECT value FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = 'config_currency_auto'");

			if (!$force && empty($enabled->row['value'])) {
				return 0;
			}

			[$scheduled_time, $now] = self::schedule($db);
			$today = $now->format('Y-m-d');
			$time = $now->format('H:i');
			$rows = $db->query("SELECT code, cm_rate_mode, cm_rate_checked FROM `" . DB_PREFIX . "currency`");
			$groups = [];

			foreach ($rows->rows as $row) {
				$mode = $row['cm_rate_mode'];

				if ($row['code'] !== $base && $mode !== 'manual' && in_array($mode, self::MODES, true) && ($force || ($row['cm_rate_checked'] !== $today && $time >= $scheduled_time))) {
					$groups[$mode][] = $row['code'];
				}
			}

			$count = 0;
			$failed = false;

			foreach ($groups as $mode => $codes) {
				try {
					$batch = $fetch ? $fetch($mode, $base) : self::fetch($mode, $base);
					$rates = array_intersect_key($batch['rates'], array_flip($codes));

					if (count($rates) !== count($codes)) {
						$failed = true;
					}

					if (!$rates) {
						continue;
					}

					// Commit available quotes together. If an individual quote or projection fails,
					// retry independently after rollback so unrelated currencies can still refresh.
					try {
						$count += self::apply($db, $rates, $mode, $batch['date'], $base, true, true);
					} catch (\Throwable $e) {
						foreach ($rates as $code => $rate) {
							try {
								$count += self::apply($db, [$code => $rate], $mode, $batch['date'], $base, true, true);
							} catch (\Throwable $e) {
								$failed = true;
							}
						}
					}
				} catch (\Throwable $e) {
					$failed = true;
				}
			}

			if ($failed) {
				throw new \RuntimeException('One or more currency groups could not be refreshed.');
			}

			return $count;
		} finally {
			$db->query("SELECT RELEASE_LOCK(CONCAT('cm-rates:', MD5(CONCAT(DATABASE(), '" . $db->escape(DB_PREFIX) . "'))))");
		}
	}
}
