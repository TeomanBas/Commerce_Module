<?php
namespace Opencart\Catalog\Model\Checkout;
/**
 * Class Shipping Method
 *
 * Can be called using $this->load->model('checkout/shipping_method');
 *
 * @package Opencart\Catalog\Model\Checkout
 */
class ShippingMethod extends \Opencart\System\Engine\Model {
	/**
	 * Get Methods
	 *
	 * @param array<string, mixed> $shipping_address array of data
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function getMethods(array $shipping_address): array {
		$method_data = [];

		// Extension
		$this->load->model('setting/extension');

		$results = $this->model_setting_extension->getExtensionsByType('shipping');

		foreach ($results as $result) {
			if ($this->config->get('shipping_' . $result['code'] . '_status')) {
				$this->load->model('extension/' . $result['extension'] . '/shipping/' . $result['code']);

				$key = 'model_extension_' . $result['extension'] . '_shipping_' . $result['code'];

				if (isset($this->{$key}->getQuote)) {
					$quote = $this->{$key}->getQuote($shipping_address);

					if ($quote) {
						$method_data[$result['code']] = $quote;
					}
				}
			}
		}

		$sort_order = [];

		foreach ($method_data as $key => $value) {
			$sort_order[$key] = $value['sort_order'];
		}

		array_multisort($sort_order, SORT_ASC, $method_data);

		return $method_data;
	}

	/**
	 * Resolve a current, server-generated quote rather than trusting stale session cost.
	 *
	 * @param array<string, mixed> $address
	 * @param string               $code
	 *
	 * @return array<string, mixed>
	 */
	public function getSelectedQuote(array $address, string $code): array {
		$parts = explode('.', $code);
		if (count($parts) !== 2 || !$parts[0] || !$parts[1]) {
			return [];
		}
		$methods = $this->getMethods($address);
		$quote = $methods[$parts[0]]['quote'][$parts[1]] ?? [];
		if (($quote['code'] ?? '') !== $code || !isset($quote['name'], $quote['cost'], $quote['tax_class_id']) || !is_numeric($quote['cost']) || !is_finite((float)$quote['cost']) || (float)$quote['cost'] < 0 || filter_var($quote['tax_class_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
			return [];
		}

		return $quote;
	}
}
