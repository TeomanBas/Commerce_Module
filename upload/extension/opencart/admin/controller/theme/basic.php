<?php
namespace Opencart\Admin\Controller\Extension\Opencart\Theme;
/**
 * Class Basic
 *
 * @package Opencart\Admin\Controller\Extension\Opencart\Theme
 */
class Basic extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/opencart/theme/basic');

		$this->document->setTitle($this->language->get('heading_title'));

		if (isset($this->request->get['store_id'])) {
			$store_id = (int)$this->request->get['store_id'];
		} else {
			$store_id = 0;
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/opencart/theme/basic', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id)
		];

		$data['save'] = $this->url->link('extension/opencart/theme/basic.save', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme');

		// Setting
		$this->load->model('setting/setting');
		$setting_info = $this->model_setting_setting->getSetting('theme_basic', $store_id);

		if (isset($setting_info['theme_basic_status'])) {
			$data['theme_basic_status'] = $setting_info['theme_basic_status'];
		} else {
			$data['theme_basic_status'] = '';
		}

		$data['theme_basic_profile'] = \Opencart\System\Library\CommerceTheme::selected($setting_info['theme_basic_profile'] ?? '');
		$data['profiles'] = [];
		$data['cm_layout'] = $setting_info['theme_basic_layout'] ?? 'focus,top,bottom';
		$data['cm_lang'] = substr((string)$this->config->get('config_language'), 0, 2);
		$options = $setting_info['theme_basic_options'] ?? [];

		foreach (\Opencart\System\Library\CommerceTheme::profiles() as $id => $profile) {
			if (!\Opencart\System\Library\CommerceTheme::available($id)) {
				continue;
			}
			$data['profiles'][] = [
				'id'         => $id,
				'name'       => in_array($id, ['classic', 'modern'], true) ? $this->language->get('text_profile_' . $id) : $profile['name'],
				'version'    => $profile['version'],
				'appearance' => \Opencart\System\Library\CommerceTheme::appearance(is_array($options) ? ($options[$id] ?? null) : null)
			];
		}
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/opencart/theme/basic', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/opencart/theme/basic');

		$json = [];

		if (isset($this->request->get['store_id'])) {
			$store_id = (int)$this->request->get['store_id'];
		} else {
			$store_id = 0;
		}

		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->user->hasPermission('modify', 'extension/opencart/theme/basic')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			try {
				$json = \Opencart\System\Library\CommerceThemeLifecycle::locked(function() use ($store_id): array {
					return $this->saveSettings($store_id);
				});
			} catch (\Throwable $error) {
				$json['error'] = $this->language->get('error_options');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @param int $store_id
	 * @return array<string, mixed>
	 */
	private function saveSettings(int $store_id): array {
		$json = [];
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('theme_basic', $store_id);
		$current = \Opencart\System\Library\CommerceTheme::selected($settings['theme_basic_profile'] ?? '');
		$profile = $this->request->post['theme_basic_profile'] ?? $current;
		$currentStatus = (int)($settings['theme_basic_status'] ?? 0);
		$status = array_key_exists('theme_basic_status', $this->request->post) ? (int)(!empty($this->request->post['theme_basic_status'])) : $currentStatus;

		if (($profile !== $current || $status !== $currentStatus) && (!$this->user->hasPermission('modify', 'design/theme') || !$this->user->hasActionPermission('design/theme.activate', 'POST'))) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!\Opencart\System\Library\CommerceTheme::available($profile)) {
			$json['error'] = $this->language->get('error_profile');
		}

		$options = $this->request->post['theme_basic_options'] ?? [];

		if (!is_array($options) || count($options) > 100) {
			$json['error'] = $this->language->get('error_options');
		} else {
			foreach ($options as $id => $appearance) {
				if (!\Opencart\System\Library\CommerceTheme::available($id) || !\Opencart\System\Library\CommerceTheme::validAppearance($appearance)) {
					$json['error'] = $this->language->get('error_options');

					break;
				}
			}
		}

		$layout = $this->request->post['theme_basic_layout'] ?? null;

		if ($layout !== null) {
			$blocks = is_string($layout) ? explode(',', $layout) : [];

			if (!$blocks || count($blocks) > 3 || count(array_unique($blocks)) !== count($blocks) || array_diff($blocks, ['focus', 'top', 'bottom'])) {
				$json['error'] = $this->language->get('error_options');
			}
		}

		if (!$json) {
			$saved = is_array($settings['theme_basic_options'] ?? null) ? $settings['theme_basic_options'] : [];

			foreach ($options as $id => $appearance) {
				$saved[$id] = \Opencart\System\Library\CommerceTheme::appearance($appearance);
			}

			$settings['theme_basic_status'] = $status;
			$settings['theme_basic_profile'] = $profile;
			$settings['theme_basic_options'] = $saved;

			if ($layout !== null) {
				$settings['theme_basic_layout'] = $layout;
			}

			$this->db->query("START TRANSACTION");

			try {
				$this->model_setting_setting->editSetting('theme_basic', $settings, $store_id);
				$this->db->query("COMMIT");
			} catch (\Throwable $error) {
				$this->db->query("ROLLBACK");

				throw $error;
			}

			$json['success'] = $this->language->get('text_success');
		}

		return $json;
	}
}
