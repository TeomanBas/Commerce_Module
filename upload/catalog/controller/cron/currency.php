<?php
namespace Opencart\Catalog\Controller\Cron;
/**
 * Class Currency
 *
 * @package Opencart\Catalog\Controller\Cron
 */
class Currency extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param int    $cron_id
	 * @param string $code
	 * @param string $cycle
	 * @param string $date_added
	 * @param string $date_modified
	 *
	 * @return void
	 */
	public function index(int $cron_id, string $code, string $cycle, string $date_added, string $date_modified): void {
		if (!$this->config->get('config_currency_auto')) {
			return;
		}

		try {
			$provider = $this->config->get('config_currency_engine');
			$base = $this->config->get('config_currency');
			$batch = \Opencart\System\Library\CommerceRates::fetch($provider, $base);
			\Opencart\System\Library\CommerceRates::apply($this->db, $batch['rates'], $provider, $batch['date'], $base);
			$this->cache->delete('currency');
			$this->cache->delete('product');
		} catch (\Throwable $e) {
			$this->log->write('Currency refresh failed: ' . get_class($e));
		}
	}
}
