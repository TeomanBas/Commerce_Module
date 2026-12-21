<?php
namespace Opencart\Catalog\Model\Extension\Opencart\Shipping;
/**
 * Class Weight
 *
 * Can be called from $this->load->model('extension/opencart/shipping/weight');
 *
 * @package Opencart\Catalog\Model\Extension\Opencart\Shipping
 */
class Weight extends \Opencart\System\Engine\Model {
	/**
	 * Get Quote
	 *
	 * @param array<string, mixed> $address array of data
	 *
	 * @return array<string, mixed>
	 */
	public function getQuote(array $address): array {
		$this->load->language('extension/opencart/shipping/weight');

		$quote_data = [];

		// Geo Zone
		$this->load->model('localisation/geo_zone');

		$geo_zones = $this->model_localisation_geo_zone->getGeoZones();

		$weight = $this->cart->getWeight();
		$divisor = (float)$this->config->get('shipping_weight_volume_divisor');

		if ($divisor > 0) {
			$volume = $this->getVolumetricWeight($divisor);

			if ($volume === null) {
				return [];
			}

			$weight = max($weight, $volume);
		}

		foreach ($geo_zones as $result) {
			if ($this->config->get('shipping_weight_' . $result['geo_zone_id'] . '_status')) {
				$match = $this->model_localisation_geo_zone->getGeoZone($result['geo_zone_id'], $address['country_id'], $address['zone_id']);

				$status = (bool)$match;
			} else {
				$status = false;
			}

			if ($status) {
				$cost = \Opencart\System\Library\CommerceShipping::quote((string)$this->config->get('shipping_weight_' . $result['geo_zone_id'] . '_rate'), $weight);

				if ($cost !== null) {
					$quote_data['weight_' . $result['geo_zone_id']] = [
						'code'         => 'weight.weight_' . $result['geo_zone_id'],
						'name'         => $result['name'] . ' (' . $this->language->get('text_weight') . ' ' . $this->weight->format($weight, $this->config->get('config_weight_class_id')) . ')',
						'cost'         => $cost,
						'tax_class_id' => $this->config->get('shipping_weight_tax_class_id'),
						'text'         => $this->currency->format($this->tax->calculate((float)$cost, $this->config->get('shipping_weight_tax_class_id'), $this->config->get('config_tax')), $this->session->data['currency'])
					];
				}
			}
		}

		$method_data = [];

		if ($quote_data) {
			$method_data = [
				'code'       => 'weight',
				'name'       => $this->language->get('heading_title'),
				'quote'      => $quote_data,
				'sort_order' => $this->config->get('shipping_weight_sort_order'),
				'error'      => false
			];
		}

		return $method_data;
	}

	/**
	 * Return estimated volume weight in the store weight unit; fail closed when units or measurements are missing.
	 *
	 * @param float $divisor
	 */
	private function getVolumetricWeight(float $divisor): ?float {
		$language_id = (int)$this->config->get('config_language_id');
		$cm = $this->db->query("SELECT lc.length_class_id, lc.value FROM `" . DB_PREFIX . "length_class` lc JOIN `" . DB_PREFIX . "length_class_description` lcd ON lc.length_class_id = lcd.length_class_id WHERE lcd.language_id = '" . $language_id . "' AND LOWER(lcd.unit) = 'cm'");
		$kg = $this->db->query("SELECT wc.weight_class_id, wc.value FROM `" . DB_PREFIX . "weight_class` wc JOIN `" . DB_PREFIX . "weight_class_description` wcd ON wc.weight_class_id = wcd.weight_class_id WHERE wcd.language_id = '" . $language_id . "' AND LOWER(wcd.unit) = 'kg'");
		$store = $this->db->query("SELECT value FROM `" . DB_PREFIX . "weight_class` WHERE weight_class_id = '" . (int)$this->config->get('config_weight_class_id') . "'");

		if ($cm->num_rows !== 1 || $kg->num_rows !== 1 || !$store->num_rows || (float)$cm->row['value'] <= 0 || (float)$kg->row['value'] <= 0 || (float)$store->row['value'] <= 0) {
			return null;
		}

		$classes = [];

		foreach ($this->db->query("SELECT length_class_id, value FROM `" . DB_PREFIX . "length_class`")->rows as $class) {
			$classes[(int)$class['length_class_id']] = (float)$class['value'];
		}

		$total = 0.0;

		foreach ($this->cart->getProducts() as $product) {
			if (!$product['shipping']) {
				continue;
			}

			$value = $classes[(int)$product['length_class_id']] ?? 0.0;

			if ($value <= 0) {
				return null;
			}

			$scale = (float)$cm->row['value'] / $value;
			$volume = \Opencart\System\Library\CommerceShipping::volumetricWeight((float)$product['length'] * $scale, (float)$product['width'] * $scale, (float)$product['height'] * $scale, (int)$product['quantity'], $divisor);

			if ($volume === null) {
				return null;
			}

			$total += $volume;
		}

		return $total * ((float)$store->row['value'] / (float)$kg->row['value']);
	}
}
