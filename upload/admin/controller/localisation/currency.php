<?php
namespace Opencart\Admin\Controller\Localisation;
/**
 * Class Currency
 *
 * @package Opencart\Admin\Controller\Localisation
 */
class Currency extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('localisation/currency');

		$this->document->setTitle($this->language->get('heading_title'));

		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('localisation/currency', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['refresh'] = $this->url->link('localisation/currency.refresh', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['add'] = $this->url->link('localisation/currency.form', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['delete'] = $this->url->link('localisation/currency.delete', 'user_token=' . $this->session->data['user_token']);

		$data['schedule'] = $this->url->link('localisation/currency.schedule', 'user_token=' . $this->session->data['user_token']);
		[$data['update_time'], $now] = \Opencart\System\Library\CommerceRates::schedule($this->db);
		$data['update_timezone'] = $now->getTimezone()->getName();
		$data['auto_enabled'] = $this->config->get('config_currency_auto');
		$data['list'] = $this->getList();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('localisation/currency', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('localisation/currency');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		if (isset($this->request->get['sort'])) {
			$sort = (string)$this->request->get['sort'];
		} else {
			$sort = 'title';
		}

		if (isset($this->request->get['order'])) {
			$order = (string)$this->request->get['order'];
		} else {
			$order = 'ASC';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('localisation/currency', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['action'] = $this->url->link('localisation/currency.list', 'user_token=' . $this->session->data['user_token'] . $url);

		// Currency
		$data['currencies'] = [];

		$filter_data = [
			'sort'  => $sort,
			'order' => $order,
			'start' => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit' => $this->config->get('config_pagination_admin')
		];

		$this->load->model('localisation/currency');

		$results = $this->model_localisation_currency->getCurrencies($filter_data);

		$data['base_currency'] = $this->config->get('config_currency');
		$data['sale_currency'] = $this->config->get('config_sale_currency') ?: $data['base_currency'];
		$all_currencies = $this->model_localisation_currency->getCurrencies();

		foreach ($results as $result) {
			$direct = (float)$result['value'] > 0 ? ((float)$result['cm_rate_base'] ?: 1 / (float)$result['value']) : 0;
			$cross_rates = $this->crossRates($result['code'], $direct, $all_currencies);
			$history = $this->db->query("SELECT `provider`, `rate_date` FROM `" . DB_PREFIX . "commerce_rate_history` WHERE `code` = '" . $this->db->escape($result['code']) . "' AND base_code = '" . $this->db->escape($this->config->get('config_currency')) . "' ORDER BY `rate_id` DESC LIMIT 1");

			$data['currencies'][] = [
				'base_rate'     => $this->formatRate($direct),
				'sale_rate'     => $cross_rates[$data['sale_currency']] ?? '—',
				'cross_rates'   => array_diff_key($cross_rates, array_flip([$data['base_currency'], $data['sale_currency'], $result['code']])),
				'mode_text'     => $this->language->get('text_cm_' . $result['cm_rate_mode']),
				'provider'      => $history->row['provider'] ?? '',
				'rate_date'     => $history->row['rate_date'] ?? '',
				'title'         => $result['title'] . (($result['code'] == $this->config->get('config_currency')) ? $this->language->get('text_cm_reference') : '') . (($result['code'] === ($this->config->get('config_sale_currency') ?: $data['base_currency'])) ? $this->language->get('text_cm_sale') : ''),
				'date_modified' => date($this->language->get('date_format_short'), strtotime($result['date_modified'])),
				'edit'          => $this->url->link('localisation/currency.form', 'user_token=' . $this->session->data['user_token'] . '&currency_id=' . $result['currency_id'] . $url)
			] + $result;
		}

		$url = '';

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		$data['sort_title'] = $this->url->link('localisation/currency.list', 'user_token=' . $this->session->data['user_token'] . '&sort=title' . $url);
		$data['sort_code'] = $this->url->link('localisation/currency.list', 'user_token=' . $this->session->data['user_token'] . '&sort=code' . $url);
		$data['sort_value'] = $this->url->link('localisation/currency.list', 'user_token=' . $this->session->data['user_token'] . '&sort=value' . $url);
		$data['sort_status'] = $this->url->link('localisation/currency.list', 'user_token=' . $this->session->data['user_token'] . '&sort=status' . $url);
		$data['sort_date_modified'] = $this->url->link('localisation/currency.list', 'user_token=' . $this->session->data['user_token'] . '&sort=date_modified' . $url);

		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		$currency_total = $this->model_localisation_currency->getTotalCurrencies();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $currency_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('localisation/currency.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($currency_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($currency_total - $this->config->get('config_pagination_admin'))) ? $currency_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $currency_total, ceil($currency_total / $this->config->get('config_pagination_admin')));

		$data['sort'] = $sort;
		$data['order'] = $order;

		return $this->load->view('localisation/currency_list', $data);
	}

	/**
	 * Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('localisation/currency');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['text_form'] = !isset($this->request->get['currency_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');

		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('localisation/currency', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['save'] = $this->url->link('localisation/currency.save', 'user_token=' . $this->session->data['user_token']);
		$data['preview'] = $this->url->link('localisation/currency.preview', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('localisation/currency', 'user_token=' . $this->session->data['user_token'] . $url);

		if (isset($this->request->get['currency_id'])) {
			$this->load->model('localisation/currency');

			$currency_info = $this->model_localisation_currency->getCurrency((int)$this->request->get['currency_id']);
		}

		if (!empty($currency_info)) {
			$data['currency_id'] = $currency_info['currency_id'];
		} else {
			$data['currency_id'] = 0;
		}

		if (!empty($currency_info)) {
			$data['title'] = $currency_info['title'];
		} else {
			$data['title'] = '';
		}

		if (!empty($currency_info)) {
			$data['code'] = $currency_info['code'];
		} else {
			$data['code'] = '';
		}

		if (!empty($currency_info)) {
			$data['symbol_left'] = $currency_info['symbol_left'];
		} else {
			$data['symbol_left'] = '';
		}

		if (!empty($currency_info)) {
			$data['symbol_right'] = $currency_info['symbol_right'];
		} else {
			$data['symbol_right'] = '';
		}

		if (!empty($currency_info)) {
			$data['decimal_place'] = $currency_info['decimal_place'];
		} else {
			$data['decimal_place'] = '';
		}

		if (!empty($currency_info)) {
			$data['value'] = (float)$currency_info['value'] > 0 ? rtrim(rtrim(number_format((float)$currency_info['cm_rate_base'] ?: 1 / (float)$currency_info['value'], 8, '.', ''), '0'), '.') : '0';
		} else {
			$data['value'] = '';
		}

		if (!empty($currency_info)) {
			$data['status'] = $currency_info['status'];
		} else {
			$data['status'] = '';
		}

		$data['cm_rate_mode'] = $currency_info['cm_rate_mode'] ?? 'manual';
		$data['cm_rate_modes'] = [];

		foreach (\Opencart\System\Library\CommerceRates::MODES as $mode) {
			$data['cm_rate_modes'][] = ['code' => $mode, 'text' => $this->language->get('text_cm_' . $mode)];
		}

		$data['base_currency'] = $this->config->get('config_currency');
		$data['sale_currency'] = $this->config->get('config_sale_currency') ?: $data['base_currency'];
		$data['quote_currencies'] = [$data['base_currency']];
		$this->load->model('localisation/currency');
		$all_currencies = $this->model_localisation_currency->getCurrencies();
		$data['cross_rates'] = $this->crossRates($data['code'], (float)$data['value'], $all_currencies);
		$data['display_rate'] = $data['cross_rates'][$data['sale_currency']] ?? '—';
		[$data['update_time'], $now] = \Opencart\System\Library\CommerceRates::schedule($this->db);
		$data['update_timezone'] = $now->getTimezone()->getName();
		$data['schedule_page'] = $this->url->link('localisation/currency', 'user_token=' . $this->session->data['user_token']) . '#rate-schedule';
		$data['rate_date'] = '';

		if ($data['code']) {
			$history = $this->db->query("SELECT rate_date FROM `" . DB_PREFIX . "commerce_rate_history` WHERE code = '" . $this->db->escape($data['code']) . "' AND base_code = '" . $this->db->escape($data['base_currency']) . "' ORDER BY rate_id DESC LIMIT 1");
			$data['rate_date'] = $history->row['rate_date'] ?? '';
		}

		foreach ($all_currencies as $currency) {
			if ($currency['code'] !== $data['base_currency'] && $currency['code'] !== $data['code'] && (float)$currency['value'] > 0) {
				$data['quote_currencies'][] = $currency['code'];
			}
		}

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('localisation/currency_form', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('localisation/currency');

		$json = [];

		if (!$this->user->hasPermission('modify', 'localisation/currency')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$required = [
			'currency_id'    => 0,
			'title'          => '',
			'code'           => '',
			'symbol_left'    => '',
			'symbol_right'   => '',
			'decimal_place'  => 0,
			'value'          => 0.0,
			'cm_rate_mode'   => 'manual',
			'quote_currency' => $this->config->get('config_currency'),
			'status'         => 0
		];

		$post_info = $this->request->post + $required;

		if (!oc_validate_length($post_info['title'], 3, 32)) {
			$json['error']['title'] = $this->language->get('error_title');
		}

		if (!is_string($post_info['code']) || !preg_match('/^[A-Z]{3}$/D', $post_info['code'])) {
			$json['error']['code'] = $this->language->get('error_code');
		}

		$this->load->model('localisation/currency');

		$currency_info = is_string($post_info['code']) ? $this->model_localisation_currency->getCurrencyByCode($post_info['code']) : [];

		if ($currency_info && (!$post_info['currency_id'] || ($currency_info['currency_id'] != $post_info['currency_id']))) {
			$json['error']['code'] = $this->language->get('error_exists');
		}

		$mode = $post_info['cm_rate_mode'];

		if ($mode === 'automatic') {
			$mode = $this->request->post['cm_rate_provider'] ?? '';

			if (!in_array($mode, ['tcmb_fx_sell', 'ecb'], true)) {
				$mode = '';
			}

			$post_info['cm_rate_mode'] = $mode;
		}
		$base = $this->config->get('config_currency');
		$post_info['cm_rate_date'] = '';
		$pending = false;
		$direct = 0.0;

		if (!is_string($mode) || !in_array($mode, \Opencart\System\Library\CommerceRates::MODES, true) || ($post_info['code'] === $base && $mode !== 'manual')) {
			$json['error']['warning'] = $this->language->get('error_cm_rate');
		} elseif (!$json && $mode !== 'manual') {
			// Never trust the manually posted value for an automatic provider.
			try {
				$batch = \Opencart\System\Library\CommerceRates::fetch($mode, $base);
				$direct = round((float)($batch['rates'][$post_info['code']] ?? 0), 8);

				if ($direct <= 0 || !is_finite($direct) || $direct >= 100000000 || round(1 / $direct, 8) <= 0 || round(1 / $direct, 8) >= 10000000) {
					throw new \RuntimeException('Provider rate unavailable.');
				}

				$post_info['cm_rate_date'] = $batch['date'];
			} catch (\Throwable $e) {
				$pending = true;
				$direct = (float)($currency_info['cm_rate_base'] ?? 0);

				if ($direct <= 0) {
					$post_info['status'] = 0;
				}
			}
		} elseif ($mode === 'manual') {
			$raw_rate = $post_info['value'];
			$quote = $post_info['quote_currency'];

			if (!is_scalar($raw_rate) || !preg_match('/^\d{1,8}(?:[.,]\d{1,8})?$/D', trim((string)$raw_rate)) || !is_string($quote) || !preg_match('/^[A-Z]{3}$/D', $quote) || ($quote !== $base && ($quote === $post_info['code'] || $post_info['code'] === $base))) {
				$json['error']['warning'] = $this->language->get('error_cm_rate');
			} else {
				$direct = (float)str_replace(',', '.', trim((string)$raw_rate));

				if ($quote !== $base) {
					$reference = $this->model_localisation_currency->getCurrencyByCode($quote);

					if (!$reference || (float)$reference['value'] <= 0) {
						$json['error']['warning'] = $this->language->get('error_cm_rate');
					} else {
						$direct = round($direct * ((float)$reference['cm_rate_base'] ?: 1 / (float)$reference['value']), 8);
					}
				}
			}
		}

		$inverse = $direct > 0 ? round(1 / $direct, 8) : 0;

		if ($direct >= 100000000 || ($direct > 0 && ($inverse <= 0 || $inverse >= 10000000)) || ((int)$post_info['status'] && $direct <= 0) || ($post_info['code'] === $base && ($direct != 1 || !(int)$post_info['status']))) {
			$json['error']['warning'] = $this->language->get('error_cm_rate');
		}

		if ($post_info['code'] === ($this->config->get('config_sale_currency') ?: $base) && (!(int)$post_info['status'] || $direct <= 0)) {
			$json['error']['warning'] = $this->language->get('error_default');
		}

		$post_info['cm_rate_base'] = $direct;
		$post_info['value'] = $inverse;
		$post_info['cm_rate_pending'] = $pending;

		if ($post_info['currency_id']) {
			$current = $this->model_localisation_currency->getCurrency((int)$post_info['currency_id']);

			if (!$current || $current['code'] !== $post_info['code']) {
				$json['error']['warning'] = $this->language->get('error_cm_rate');
			}
		}

		if (!$json) {
			try {
				if (!$post_info['currency_id']) {
					$json['currency_id'] = $this->model_localisation_currency->addCurrency($post_info);
				} else {
					$this->model_localisation_currency->editCurrency($post_info['currency_id'], $post_info);
				}

				$json['success'] = $this->language->get('text_success');
				$saved = $this->model_localisation_currency->getCurrency((int)($json['currency_id'] ?? $post_info['currency_id']));
				$json['rate'] = (float)$saved['cm_rate_base'];
				$json['status'] = (int)$saved['status'];
				$json['date'] = $post_info['cm_rate_date'];
				$json['pending'] = $pending;
				$json['cross_rates'] = $this->crossRates($saved['code'], (float)$saved['cm_rate_base'], $this->model_localisation_currency->getCurrencies());
			} catch (\Throwable $e) {
				$json['error']['warning'] = $this->language->get('error_cm_rate');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Preview a provider quote without changing database values.
	 *
	 * @return void
	 */
	public function schedule(): void {
		$this->load->language('localisation/currency');
		$json = [];
		$time = $this->request->post['config_currency_update_time'] ?? '';

		if (!$this->user->hasPermission('modify', 'localisation/currency') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time)) {
			$json['error'] = $this->language->get('error_cm_schedule');
		} else {
			$this->db->query("START TRANSACTION");

			try {
				\Opencart\System\Library\CommerceRates::assertBase($this->db, $this->config->get('config_currency'));
				$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE store_id = 0 AND `key` = 'config_currency_update_time'");
				$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET store_id = 0, code = 'config', `key` = 'config_currency_update_time', value = '" . $this->db->escape($time) . "', serialized = 0");
				$this->db->query("COMMIT");
				$json['success'] = $this->language->get('text_success');
			} catch (\Throwable $e) {
				$this->db->query("ROLLBACK");
				$json['error'] = $this->language->get('error_cm_schedule');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function preview(): void {
		$this->load->language('localisation/currency');
		$json = [];
		$mode = $this->request->post['mode'] ?? '';
		$code = $this->request->post['code'] ?? '';
		$base = $this->config->get('config_currency');

		if (!$this->user->hasPermission('modify', 'localisation/currency') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!is_string($mode) || $mode === 'manual' || !in_array($mode, \Opencart\System\Library\CommerceRates::MODES, true) || !is_string($code) || !preg_match('/^[A-Z]{3}$/D', $code) || $code === $base) {
			$json['error'] = $this->language->get('error_cm_rate');
		} else {
			try {
				$batch = \Opencart\System\Library\CommerceRates::fetch($mode, $base);
				$rate = round((float)($batch['rates'][$code] ?? 0), 8);

				if ($rate <= 0 || !is_finite($rate) || $rate >= 100000000 || round(1 / $rate, 8) <= 0 || round(1 / $rate, 8) >= 10000000) {
					throw new \RuntimeException('Provider rate unavailable.');
				}

				$this->load->model('localisation/currency');
				$json = ['rate' => $rate, 'date' => $batch['date'], 'base' => $base,
					'cross_rates'  => $this->crossRates($code, $rate, $this->model_localisation_currency->getCurrencies())];
			} catch (\Throwable $e) {
				$json['error'] = $this->language->get('text_cm_pending');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Format a quote without inventing a value for an unavailable currency.
	 *
	 * @param float $rate
	 *
	 * @return string
	 */
	private function formatRate(float $rate): string {
		return $rate > 0 && is_finite($rate) ? rtrim(rtrim(number_format($rate, 8, '.', ''), '0'), '.') : '—';
	}

	/**
	 * Use the same stored reciprocal multiplier as storefront currency formatting.
	 * The selected provider supplies the source rate; each target keeps its own configured rate.
	 *
	 * @param string                              $code
	 * @param float                               $direct
	 * @param array<string, array<string, mixed>> $currencies
	 *
	 * @return array<string, string>
	 */
	private function crossRates(string $code, float $direct, array $currencies): array {
		$rates = [];

		foreach ($currencies as $target => $currency) {
			$inverse = (float)$currency['value'];
			$rates[$target] = $this->formatRate($direct > 0 ? ($target === $code ? 1.0 : ($inverse > 0 ? $direct * $inverse : 0)) : 0);
		}

		return $rates;
	}

	/**
	 * Refresh
	 *
	 * @return void
	 */
	public function refresh(): void {
		$this->load->language('localisation/currency');

		$json = [];

		if (!$this->user->hasPermission('modify', 'localisation/currency')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			try {
				\Opencart\System\Library\CommerceRates::refreshConfigured($this->db, $this->config->get('config_currency'), true);
				$json['success'] = $this->language->get('text_success');
			} catch (\Throwable $e) {
				$this->log->write('Currency refresh failed: ' . get_class($e));
				$json['error'] = $this->language->get('error_cm_partial_refresh');
			} finally {
				$this->cache->delete('currency');
				$this->cache->delete('product');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('localisation/currency');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (!$this->user->hasPermission('modify', 'localisation/currency')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Currency
		$this->load->model('localisation/currency');

		// Store
		$this->load->model('setting/store');

		// Order
		$this->load->model('sale/order');

		foreach ($selected as $currency_id) {
			$currency_info = $this->model_localisation_currency->getCurrency($currency_id);

			if ($currency_info) {
				if (in_array($currency_info['code'], [$this->config->get('config_currency'), $this->config->get('config_sale_currency')], true)) {
					$json['error'] = $this->language->get('error_default');
				}

				$used = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "product` WHERE `cm_price_currency` = '" . $this->db->escape($currency_info['code']) . "'");

				if ($used->row['total']) {
					$json['error'] = $this->language->get('error_cm_rate');
				}

				$store_total = $this->model_setting_store->getTotalStoresByCurrency($currency_info['code']);

				if ($store_total) {
					$json['error'] = sprintf($this->language->get('error_store'), $store_total);
				}
			}

			$order_total = $this->model_sale_order->getTotalOrdersByCurrencyId($currency_id);

			if ($order_total) {
				$json['error'] = sprintf($this->language->get('error_order'), $order_total);
			}
		}

		if (!$json) {
			try {
				$this->model_localisation_currency->deleteCurrencies(array_values(array_map('intval', $selected)));
				$json['success'] = $this->language->get('text_success');
			} catch (\Throwable $e) {
				$json['error'] = $this->language->get('error_cm_rate');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
