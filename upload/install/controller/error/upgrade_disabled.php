<?php
namespace Opencart\Install\Controller\Error;
/**
 * Class UpgradeDisabled
 *
 * @package Opencart\Install\Controller\Error
 */
class UpgradeDisabled extends \Opencart\System\Engine\Controller {
	/**
	 * Reject disabled installer entry points without executing upgrade code.
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('upgrade/upgrade');

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode([
			'code'  => 'updater_disabled',
			'error' => $this->language->get('error_legacy_upgrade_disabled')
		]));
	}
}
