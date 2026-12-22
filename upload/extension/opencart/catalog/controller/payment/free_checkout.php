<?php
namespace Opencart\Catalog\Controller\Extension\Opencart\Payment;
/**
 * Class Free Checkout
 *
 * @package Opencart\Catalog\Controller\Extension\Opencart\Payment
 */
class FreeCheckout extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('extension/opencart/payment/free_checkout');

		$data['language'] = $this->config->get('config_language');

		return $this->load->view('extension/opencart/payment/free_checkout', $data);
	}

	/**
	 * Confirm
	 *
	 * @return void
	 */
	public function confirm(): void {
		$this->load->language('extension/opencart/payment/free_checkout');

		$json = [];

		// Order
		if (isset($this->session->data['order_id'])) {
			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

			if (!$order_info) {
				$json['redirect'] = $this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true);

				unset($this->session->data['order_id']);
			}
		} else {
			$json['error'] = $this->language->get('error_order');
		}

		if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] != 'free_checkout.free_checkout') {
			$json['error'] = $this->language->get('error_payment_method');
		}

		if (!$json) {
			// Order
			$this->load->model('checkout/order');

			try {
				$this->model_checkout_order->addHistory($this->session->data['order_id'], (int)$this->config->get('payment_free_checkout_order_status_id'), '', false, false, 'free_checkout.free_checkout');
				$json['redirect'] = $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
			} catch (\Throwable $error) {
				$this->load->language('checkout/confirm');
				$json['error'] = $this->language->get('error_commerce_confirmation');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
