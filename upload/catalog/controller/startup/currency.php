<?php
namespace Opencart\Catalog\Controller\Startup;
/**
 * Class Currency
 *
 * @package Opencart\Catalog\Controller\Startup
 */
class Currency extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$code = '';

		// Currency
		$this->load->model('localisation/currency');

		$currencies = $this->model_localisation_currency->getCurrencies();

		$base = $this->config->get('config_currency');
		$code = $this->session->data['display_currency'] ?? $this->request->cookie['currency'] ?? $base;

		if (!is_string($code) || !isset($currencies[$code]) || (float)$currencies[$code]['value'] <= 0) {
			$code = $base;
		}

		$this->session->data['display_currency'] = $code;

		$route = (string)($this->request->get['route'] ?? '');
		$checkout = str_starts_with($route, 'checkout/') || (str_starts_with($route, 'extension/') && str_contains($route, '/payment/'));

		$this->session->data['currency'] = $checkout ? $base : $code;

		$this->registry->set('currency', new \Opencart\System\Library\Cart\Currency($this->registry));
	}
}
