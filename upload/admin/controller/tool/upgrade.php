<?php
// CM-004: local status only; independent update delivery is a separate task.
namespace Opencart\Admin\Controller\Tool;
/**
 * Class Upgrade
 *
 * @package Opencart\Admin\Controller\Tool
 */
class Upgrade extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('tool/upgrade');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('tool/upgrade', 'user_token=' . $this->session->data['user_token'])
		];

		$data['product_name'] = \Opencart\System\Library\Product::name();
		$data['product_version'] = \Opencart\System\Library\Product::version();
		$trusted_key = getenv('COMMERCE_RELEASE_PUBLIC_KEY') ?: '';
		$release = \Opencart\System\Library\CommerceRelease::inspect(DIR_STORAGE . 'commerce-release', \Opencart\System\Library\Product::id(), $data['product_version'], $trusted_key);
		$data['release_version'] = $release['version'];
		$data['release_status'] = $this->language->get('text_cm_release_' . $release['status']);
		$data['commerce_health'] = [];

		foreach (\Opencart\System\Library\CommerceHealth::inspect(DIR_OPENCART, DIR_STORAGE, (bool)$this->config->get('config_currency_auto')) as $check => $status) {
			$data['commerce_health'][] = [
				'name'   => $this->language->get('text_cm_health_' . $check),
				'status' => $this->language->get('text_cm_health_' . $status),
				'level'  => $status
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/upgrade', $data));
	}

	/**
	 * Download is deliberately disabled.
	 *
	 * @return void
	 */
	public function download(): void {
		$this->disabled();
	}

	/**
	 * Install is deliberately disabled.
	 *
	 * @return void
	 */
	public function install(): void {
		$this->disabled();
	}

	/**
	 * Reject legacy updater operations before any network or filesystem access.
	 *
	 * @return void
	 */
	private function disabled(): void {
		$this->load->language('tool/upgrade');

		http_response_code(403);
		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode([
			'code'  => 'updater_disabled',
			'error' => $this->language->get('error_updater_disabled')
		]));
	}
}
