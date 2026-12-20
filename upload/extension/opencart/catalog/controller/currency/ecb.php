<?php
namespace Opencart\Catalog\Controller\Extension\Opencart\Currency;
/**
 * Class ECB
 *
 * @package Opencart\Catalog\Controller\Extension\Opencart\Currency
 */
class ECB extends \Opencart\System\Engine\Controller {
	/**
	 * Currency
	 *
	 * @param string $default
	 *
	 * @return void
	 */
	public function currency(string $default = ''): void {
		if (!$default || $default !== $this->config->get('config_currency') || !$this->config->get('currency_ecb_status')) {
			return;
		}

		try {
			$batch = \Opencart\System\Library\CommerceRates::fetch('ecb', $default);
			\Opencart\System\Library\CommerceRates::apply($this->db, $batch['rates'], 'ecb', $batch['date'], $default);
			$this->cache->delete('currency');
			$this->cache->delete('product');
		} catch (\Throwable $e) {
			$this->log->write('Currency refresh failed: ' . get_class($e));
		}
	}
}
