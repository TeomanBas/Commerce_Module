<?php
namespace Opencart\Admin\Model\Localisation;
/**
 * Class Currency
 *
 * Can be loaded using $this->load->model('localisation/currency');
 *
 * @package Opencart\Admin\Model\Localisation
 */
class Currency extends \Opencart\System\Engine\Model {
	/**
	 * Add Currency
	 *
	 * Create a new currency record in the database.
	 *
	 * @param array<string, mixed> $data array of data
	 *
	 * @return int returns the primary key of the new currency record
	 *
	 * @example
	 *
	 * $currency_data = [
	 *     'title'         => 'Currency Title',
	 *     'code'          => 'Currency Code',
	 *     'symbol_left'   => '$',
	 *     'symbol_right'  => '',
	 *     'decimal_place' => 2,
	 *     'value'         => 0.00000000,
	 *     'status'        => 0
	 * ];
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $currency_id = $this->model_localisation_currency->addCurrency($currency_data);
	 */
	public function addCurrency(array $data): int {
		$direct = (float)($data['cm_rate_base'] ?? ((float)$data['value'] > 0 ? 1 / (float)$data['value'] : 0));
		$mode = (string)($data['cm_rate_mode'] ?? 'manual');
		$this->db->query("START TRANSACTION");

		try {
			$this->db->query("SELECT currency_id FROM `" . DB_PREFIX . "currency` ORDER BY code FOR UPDATE");
			\Opencart\System\Library\CommerceRates::assertBase($this->db, $this->config->get('config_currency'));
			$this->db->query("INSERT INTO `" . DB_PREFIX . "currency` SET `title` = '" . $this->db->escape((string)$data['title']) . "', `code` = '" . $this->db->escape((string)$data['code']) . "', `symbol_left` = '" . $this->db->escape((string)$data['symbol_left']) . "', `symbol_right` = '" . $this->db->escape((string)$data['symbol_right']) . "', `decimal_place` = '" . (int)$data['decimal_place'] . "', `value` = '" . (float)$data['value'] . "', `status` = '" . (bool)($data['status'] ?? 0) . "', `cm_rate_base` = '" . $direct . "', `cm_rate_mode` = '" . $this->db->escape($mode) . "', `date_modified` = NOW()");
			$id = $this->db->getLastId();

			if ($direct > 0 && empty($data['cm_rate_pending'])) {
				\Opencart\System\Library\CommerceRates::apply($this->db, [(string)$data['code'] => $direct], $mode, ($data['cm_rate_date'] ?? '') ?: date('Y-m-d'), $this->config->get('config_currency'), false);
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		$this->cache->delete('currency');

		return $id;
	}

	/**
	 * Edit Currency
	 *
	 * Edit currency record in the database.
	 *
	 * @param int                  $currency_id primary key of the currency record
	 * @param array<string, mixed> $data        array of data
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $currency_data = [
	 *     'title'         => 'Currency Title',
	 *     'code'          => 'Currency Code',
	 *     'symbol_left'   => '$',
	 *     'symbol_right'  => '',
	 *     'decimal_place' => 2,
	 *     'value'         => 0.00000000,
	 *     'status'        => 1
	 * ];
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $this->model_localisation_currency->editCurrency($currency_id, $currency_data);
	 */
	public function editCurrency(int $currency_id, array $data): void {
		$direct = (float)($data['cm_rate_base'] ?? ((float)$data['value'] > 0 ? 1 / (float)$data['value'] : 0));
		$mode = (string)($data['cm_rate_mode'] ?? 'manual');
		$this->db->query("START TRANSACTION");

		try {
			$this->db->query("SELECT currency_id FROM `" . DB_PREFIX . "currency` ORDER BY code FOR UPDATE");
			\Opencart\System\Library\CommerceRates::assertBase($this->db, $this->config->get('config_currency'));

			// Pending automatic quotes retain their last valid stored rate, even if a concurrent refresh succeeded.
			if (!empty($data['cm_rate_pending'])) {
				$current = $this->getCurrency($currency_id);
				$direct = (float)$current['cm_rate_base'];
				$data['value'] = (float)$current['value'];
				$data['status'] = $direct > 0 && (bool)$data['status'];
			}

			$sale = $this->db->query("SELECT value FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = 'config_sale_currency'");
			if (($sale->row['value'] ?? $this->config->get('config_currency')) === $data['code'] && ($direct <= 0 || empty($data['status']))) {
				throw new \RuntimeException('Sale currency must remain active.');
			}

			if ($direct <= 0) {
				$this->db->query("SELECT currency_id FROM `" . DB_PREFIX . "currency` WHERE currency_id = '" . $currency_id . "' FOR UPDATE");
				$used = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE cm_price_currency = '" . $this->db->escape((string)$data['code']) . "' LIMIT 1 FOR UPDATE");

				if ($used->num_rows) {
					throw new \RuntimeException('Currency has source prices.');
				}
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "currency` SET `title` = '" . $this->db->escape((string)$data['title']) . "', `code` = '" . $this->db->escape((string)$data['code']) . "', `symbol_left` = '" . $this->db->escape((string)$data['symbol_left']) . "', `symbol_right` = '" . $this->db->escape((string)$data['symbol_right']) . "', `decimal_place` = '" . (int)$data['decimal_place'] . "', `value` = '" . (float)$data['value'] . "', `status` = '" . (bool)($data['status'] ?? 0) . "', `cm_rate_base` = '" . $direct . "', `cm_rate_mode` = '" . $this->db->escape($mode) . "', `cm_rate_checked` = '', `date_modified` = NOW() WHERE `currency_id` = '" . (int)$currency_id . "'");

			if ($direct > 0 && empty($data['cm_rate_pending'])) {
				\Opencart\System\Library\CommerceRates::apply($this->db, [(string)$data['code'] => $direct], $mode, ($data['cm_rate_date'] ?? '') ?: date('Y-m-d'), $this->config->get('config_currency'), false);
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		$this->cache->delete('currency');
		$this->cache->delete('product');
	}

	/**
	 * Edit Value By Code
	 *
	 * @param string $code
	 * @param float  $value
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $this->model_localisation_currency->editValueByCode($code, $value);
	 */
	public function editValueByCode(string $code, float $value): void {
		if ($value <= 0) {
			throw new \InvalidArgumentException('Invalid rate.');
		}

		\Opencart\System\Library\CommerceRates::apply($this->db, [$code => 1 / $value], 'manual', date('Y-m-d'), $this->config->get('config_currency'));
		$this->cache->delete('currency');
		$this->cache->delete('product');
	}

	/**
	 * Delete Currency
	 *
	 * Delete currency record in the database.
	 *
	 * @param int $currency_id primary key of the currency record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $this->model_localisation_currency->deleteCurrency($currency_id);
	 */
	public function deleteCurrency(int $currency_id): void {
		$this->deleteCurrencies([$currency_id]);
	}

	/**
	 * Validate and delete a selection atomically using the same lock order as price/rate edits.
	 *
	 * @param array<int, int> $currency_ids
	 *
	 * @return void
	 */
	public function deleteCurrencies(array $currency_ids): void {
		$this->db->query("START TRANSACTION");

		try {
			$this->db->query("SELECT currency_id FROM `" . DB_PREFIX . "currency` ORDER BY code FOR UPDATE");
			$base = $this->config->get('config_currency');
			\Opencart\System\Library\CommerceRates::assertBase($this->db, $base);
			$sale = $this->db->query("SELECT value FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = 'config_sale_currency' FOR UPDATE");

			foreach ($currency_ids as $currency_id) {
				$currency = $this->getCurrency($currency_id);

				if (!$currency) {
					continue;
				}

				$code = $this->db->escape($currency['code']);

				if ($currency['code'] === $base || $currency['code'] === ($sale->row['value'] ?? $base)) {
					throw new \RuntimeException('Currency is used by the store.');
				}

				$product = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE cm_price_currency = '" . $code . "' LIMIT 1 FOR UPDATE");
				$order = $this->db->query("SELECT order_id FROM `" . DB_PREFIX . "order` WHERE currency_id = '" . (int)$currency_id . "' LIMIT 1");
				$store = $this->db->query("SELECT setting_id FROM `" . DB_PREFIX . "setting` WHERE `key` IN ('config_currency', 'config_sale_currency') AND value = '" . $code . "' LIMIT 1");

				if ($product->num_rows || $order->num_rows || $store->num_rows) {
					throw new \RuntimeException('Currency is still in use.');
				}

				$this->db->query("DELETE FROM `" . DB_PREFIX . "currency` WHERE currency_id = '" . (int)$currency_id . "'");
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		$this->cache->delete('currency');
	}

	/**
	 * Get Currency
	 *
	 * Get the record of the currency record in the database.
	 *
	 * @param int $currency_id primary key of the currency record
	 *
	 * @return array<string, mixed> currency record that has currency ID
	 *
	 * @example
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $currency_info = $this->model_localisation_currency->getCurrency($currency_id);
	 */
	public function getCurrency(int $currency_id): array {
		$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "currency` WHERE `currency_id` = '" . (int)$currency_id . "'");

		return $query->row;
	}

	/**
	 * Get Currency By Code
	 *
	 * @param string $currency primary key of the currency record
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $currency_info = $this->model_localisation_currency->getCurrencyByCode($currency);
	 */
	public function getCurrencyByCode(string $currency): array {
		$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "currency` WHERE `code` = '" . $this->db->escape($currency) . "'");

		return $query->row;
	}

	/**
	 * Get Currencies
	 *
	 * Get the record of the currency records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return array<string, array<string, mixed>> currency records
	 *
	 * @example
	 *
	 * $filter_data = [
	 *     'sort'  => 'title',
	 *     'order' => 'DESC',
	 *     'start' => 0,
	 *     'limit' => 10
	 * ];
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $results = $this->model_localisation_currency->getCurrencies($filter_data);
	 */
	public function getCurrencies(array $data = []): array {
		$sql = "SELECT * FROM `" . DB_PREFIX . "currency`";

		$sort_data = [
			'title',
			'code',
			'value',
			'date_modified'
		];

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY `title`";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC";
		} else {
			$sql .= " ASC";
		}

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$results = $this->cache->get('currency.' . md5($sql));

		if (!$results) {
			$query = $this->db->query($sql);

			$results = $query->rows;

			$this->cache->set('currency.' . md5($sql), $results);
		}

		$currency_data = [];

		foreach ($results as $result) {
			$currency_data[$result['code']] = $result;
		}

		return $currency_data;
	}

	/**
	 * Get Total Currencies
	 *
	 * Get the total number of currency records in the database.
	 *
	 * @return int total number of currency records
	 *
	 * @example
	 *
	 * $filter_data = [
	 *     'sort'  => 'title',
	 *     'order' => 'DESC',
	 *     'start' => 0,
	 *     'limit' => 10
	 * ];
	 *
	 * $this->load->model('localisation/currency');
	 *
	 * $currency_total = $this->model_localisation_currency->getTotalCurrencies($filter_data);
	 */
	public function getTotalCurrencies(): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "currency`");

		return (int)$query->row['total'];
	}
}
