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

		$invalidate = true;

		try {
			$invalidate = \Opencart\System\Library\CommerceRates::refreshConfigured($this->db, $default) > 0;
		} catch (\Throwable $e) {
			$this->log->write('Currency refresh failed: ' . get_class($e));
		} finally {
			if ($invalidate) {
				$this->cache->delete('currency');
				$this->cache->delete('product');
			}
		}
	}
}
