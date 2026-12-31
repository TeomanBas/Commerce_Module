<?php
namespace Opencart\Admin\Controller\Design;
/**
 * Class Theme
 *
 * Can be loaded using $this->load->controller('design/theme');
 *
 * @package Opencart\Admin\Controller\Design
 */
class Theme extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/theme');
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('theme_basic', 0);
		$data['cm_active'] = \Opencart\System\Library\CommerceTheme::selected($settings['theme_basic_profile'] ?? '');
		$data['cm_active_name'] = \Opencart\System\Library\CommerceTheme::profiles()[$data['cm_active']]['name'];
		$data['cm_manager'] = $this->url->link('design/theme.manager', 'user_token=' . $this->session->data['user_token']);
		$data['cm_modify'] = $this->user->hasPermission('modify', 'design/theme') && $this->user->hasActionPermission('design/theme.draft', 'POST') && $this->user->hasActionPermission('design/theme.draft', 'GET');
		$data['cm_can_publish'] = $this->user->hasPermission('modify', 'design/theme') && $this->user->hasActionPermission('design/theme.publish', 'POST');
		$data['cm_draft_endpoint'] = $this->user->hasActionPermission('design/theme.draft', 'GET') ? $this->url->link('design/theme.draft', 'user_token=' . $this->session->data['user_token']) : '';
		$data['cm_can_publish_all'] = $this->user->hasPermission('modify', 'design/theme') && $this->user->hasActionPermission('design/theme.publishAll', 'POST') && $this->user->hasActionPermission('design/theme.draft', 'GET');
		$data['cm_batch_endpoint'] = $this->url->link('design/theme.publishAll', 'user_token=' . $this->session->data['user_token']);
		$data['cm_publish_endpoint'] = $this->url->link('design/theme.publish', 'user_token=' . $this->session->data['user_token']);
		$data['cm_endpoint'] = $this->url->link('design/theme.workspace', 'user_token=' . $this->session->data['user_token']);
		$data['cm_legacy'] = $this->url->link('design/theme.legacy', 'user_token=' . $this->session->data['user_token']);
		$data['cm_storefront'] = HTTP_CATALOG;
		$data['cm_locale'] = substr((string)$this->language->get('code'), 0, 2);
		$this->document->setTitle($this->language->get('heading_title'));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('design/theme_workspace', $data));
	}

	/**
	 * Read or modify the isolated theme workspace.
	 */
	public function workspace(): void {
		$this->load->language('design/theme');
		$json = [];

		try {
			$this->load->model('setting/setting');
			$settings = $this->model_setting_setting->getSetting('theme_basic', 0);
			$profile = \Opencart\System\Library\CommerceTheme::selected($settings['theme_basic_profile'] ?? '');
			$expected = $this->request->get['profile'] ?? $profile;
			$path = $this->request->get['path'] ?? '';

			if ($expected !== $profile) {
				$json['error'] = $this->language->get('error_cm_active_changed');
				$this->response->addHeader('Content-Type: application/json');
				$this->response->addHeader('Cache-Control: no-store');
				$this->response->setOutput(json_encode($json));

				return;
			}
			if (!$this->user->hasPermission('access', 'design/theme') || !is_string($path)) {
				throw new \InvalidArgumentException('Invalid theme request.');
			}

			$workspace = new \Opencart\System\Library\CommerceWorkspace($profile, 0);

			if ($this->request->server['REQUEST_METHOD'] === 'POST') {
				if (!$this->user->hasPermission('modify', 'design/theme') || !$this->user->hasActionPermission('design/theme.publish', 'POST')) {
					$json['error'] = $this->language->get('error_permission');
				} else {
					$encoded = $this->request->post['source64'] ?? '';
					$revision = $this->request->post['revision'] ?? '';
					$action = $this->request->post['action'] ?? 'save';

					if (!is_string($encoded) || strlen($encoded) > 350000 || !is_string($revision) || !is_string($action)) {
						throw new \InvalidArgumentException('Invalid source.');
					}

					$source = base64_decode($encoded, true);

					if ($source === false) {
						throw new \InvalidArgumentException('Invalid source.');
					}

					$json['file'] = $workspace->save($path, $source, $revision, $action);
				}
			} elseif ($path !== '') {
				$json['file'] = $workspace->read($path);
			} else {
				$json['files'] = $workspace->files();
				$json['active'] = $profile;
			}
		} catch (\Twig\Error\Error $error) {
			$json['error'] = $this->language->get('error_cm_syntax') . ' (' . max(0, $error->getTemplateLine()) . ')';
		} catch (\Throwable $error) {
			$json['error'] = $this->language->get('error_cm_workspace');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	/**
	 * Unpublished theme drafts, distinct from the live workspace API.
	 */
	public function draft(): void {
		$this->load->language('design/theme');
		$json = [];

		try {
			$draft = $this->activeDraft();
			$path = $this->request->get['path'] ?? '';
			$method = $this->request->server['REQUEST_METHOD'] ?? '';
			if (!is_string($path) || !in_array($method, ['GET', 'POST'], true)) {
				throw new \InvalidArgumentException('Invalid draft request.');
			}

			if ($method === 'GET') {
				$json = $path === '' ? ['files' => $draft->files(), 'active' => $this->request->get['profile'], 'batch' => $draft->summary()] : ['file' => $draft->read($path)];
			} elseif ($this->user->hasPermission('modify', 'design/theme')) {
				$revision = $this->request->post['draft_revision'] ?? null;
				$action = $this->request->post['action'] ?? '';
				if (!is_string($revision)) {
					throw new \InvalidArgumentException('Invalid draft revision.');
				}

				if ($action === 'discard') {
					$json['file'] = $draft->discard($path, $revision);
				} elseif ($action === 'save') {
					$encoded = $this->request->post['source64'] ?? null;
					$liveRevision = $this->request->post['live_revision'] ?? null;
					if (!is_string($encoded) || strlen($encoded) > 350000 || !is_string($liveRevision)) {
						throw new \InvalidArgumentException('Invalid draft source.');
					}
					$source = base64_decode($encoded, true);
					if ($source === false) {
						throw new \InvalidArgumentException('Invalid draft source.');
					}
					$json['file'] = $draft->save($path, $source, $revision, $liveRevision);
				} else {
					throw new \InvalidArgumentException('Invalid draft action.');
				}
			} else {
				$json['error'] = $this->language->get('error_permission');
			}
		} catch (\Throwable $error) {
			$json['error'] = $this->language->get('error_cm_workspace');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	public function publish(): void {
		$this->load->language('design/theme');
		$json = [];

		try {
			$path = $this->request->get['path'] ?? null;
			$revision = $this->request->post['draft_revision'] ?? null;
			if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->user->hasPermission('modify', 'design/theme')
				|| !is_string($path) || !is_string($revision)) {
				throw new \InvalidArgumentException('Permission denied.');
			}

			$json['file'] = $this->activeDraft()->publish($path, $revision);
		} catch (\Twig\Error\Error $error) {
			$json['error'] = $this->language->get('error_cm_syntax') . ' (' . max(0, $error->getTemplateLine()) . ')';
		} catch (\Throwable $error) {
			$json['error'] = $this->language->get('error_cm_workspace');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	public function publishAll(): void {
		$this->load->language('design/theme');
		$json = [];

		try {
			$revision = $this->request->post['revision'] ?? null;
			if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST'
				|| !$this->user->hasPermission('modify', 'design/theme')
				|| !$this->user->hasActionPermission('design/theme.publishAll', 'POST')
				|| !is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D', $revision)) {
				throw new \InvalidArgumentException('Permission denied.');
			}

			$json = $this->activeDraft()->publishAll($revision);
		} catch (\Twig\Error\Error $error) {
			$json['error'] = $this->language->get('error_cm_syntax') . ' (' . max(0, $error->getTemplateLine()) . ')';
		} catch (\Throwable $error) {
			$json['error'] = $this->language->get('error_cm_workspace');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function activeDraft(): \Opencart\System\Library\CommerceThemeDraft {
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('theme_basic', 0);
		$profile = \Opencart\System\Library\CommerceTheme::selected($settings['theme_basic_profile'] ?? '');
		if (($this->request->get['profile'] ?? null) !== $profile || !$this->user->hasPermission('access', 'design/theme')) {
			throw new \InvalidArgumentException('Invalid active theme.');
		}

		return new \Opencart\System\Library\CommerceThemeDraft($profile, 0);
	}

	/**
	 * Storefront theme selection is deliberately separate from source editing.
	 */
	public function manager(): void {
		$this->load->language('design/theme');
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('theme_basic', 0);
		$data['cm_active'] = \Opencart\System\Library\CommerceTheme::selected($settings['theme_basic_profile'] ?? '');
		$data['cm_profiles'] = \Opencart\System\Library\CommerceTheme::profiles();
		$data['cm_modify'] = $this->user->hasPermission('modify', 'design/theme') && $this->user->hasPermission('modify', 'extension/opencart/theme/basic');
		$data['cm_can_upload'] = $data['cm_modify'] && $this->user->hasActionPermission('design/theme.upload', 'POST');
		$data['cm_can_activate'] = $data['cm_modify'] && $this->user->hasActionPermission('design/theme.activate', 'POST');
		$data['cm_can_archive'] = $data['cm_modify'] && $this->user->hasActionPermission('design/theme.archive', 'POST');
		$data['cm_can_restore'] = $data['cm_modify'] && $this->user->hasActionPermission('design/theme.restore', 'POST');
		$data['cm_archive'] = $this->url->link('design/theme.archive', 'user_token=' . $this->session->data['user_token']);
		$data['cm_restore'] = $this->url->link('design/theme.restore', 'user_token=' . $this->session->data['user_token']);
		foreach ($data['cm_profiles'] as $id => &$profile) {
			$profile['archived'] = \Opencart\System\Library\CommerceThemeLifecycle::archived($id);
			$profile['can_archive'] = \Opencart\System\Library\CommerceThemeLifecycle::manageable($id) && !$this->model_setting_setting->isThemeSelected($id);
		}
		unset($profile);
		$data['cm_upload'] = $this->url->link('design/theme.upload', 'user_token=' . $this->session->data['user_token']);
		$data['cm_activate'] = $this->url->link('design/theme.activate', 'user_token=' . $this->session->data['user_token']);
		$data['cm_export_allowed'] = $this->user->hasActionPermission('design/theme.export', 'GET');
		$data['cm_exports'] = [];
		foreach (array_keys($data['cm_profiles']) as $id) {
			$data['cm_exports'][$id] = str_replace('&amp;', '&', $this->url->link('design/theme.export', 'user_token=' . $this->session->data['user_token'] . '&profile=' . rawurlencode($id)));
		}
		$data['cm_editor'] = $this->url->link('design/theme', 'user_token=' . $this->session->data['user_token']);
		$data['cm_options'] = $this->user->hasPermission('access', 'extension/opencart/theme/basic') ? $this->url->link('extension/opencart/theme/basic', 'user_token=' . $this->session->data['user_token'] . '&store_id=0') : '';
		$data['cm_legacy'] = $this->url->link('design/theme.legacy', 'user_token=' . $this->session->data['user_token']);
		$data['cm_storefront'] = HTTP_CATALOG;
		$data['cm_locale'] = substr((string)$this->language->get('code'), 0, 2);
		$this->document->setTitle($this->language->get('heading_title'));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('design/theme_manager', $data));
	}

	public function export(): void {
		$this->load->language('design/theme');
		$profile = $this->request->get['profile'] ?? '';

		try {
			if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'GET'
				|| !$this->user->hasActionPermission('design/theme.export', 'GET')
				|| !is_string($profile)) {
				throw new \InvalidArgumentException('Permission denied.');
			}

			$payload = \Opencart\System\Library\CommerceThemeArchive::export($profile, 0);
			$this->response->addHeader('Content-Type: application/zip');
			$this->response->addHeader('Content-Disposition: attachment; filename="' . $profile . '-theme.zip"');
			$this->response->addHeader('X-Content-Type-Options: nosniff');
			$this->response->addHeader('Cache-Control: no-store');
			$this->response->setOutput($payload);
		} catch (\Throwable $error) {
			$this->response->addHeader('HTTP/1.1 400 Bad Request');
			$this->response->addHeader('Content-Type: text/plain; charset=UTF-8');
			$this->response->addHeader('Cache-Control: no-store');
			$this->response->setOutput($this->language->get('error_cm_export'));
		}
	}

	public function activate(): void {
		$this->load->language('design/theme');
		$json = [];
		$profile = $this->request->post['profile'] ?? '';
		if (!$this->canManageTheme('design/theme.activate')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$json = \Opencart\System\Library\CommerceThemeLifecycle::locked(function() use ($profile): array {
					if (!\Opencart\System\Library\CommerceTheme::available($profile)) {
						throw new \InvalidArgumentException('Theme unavailable.');
					}
					$this->load->model('setting/setting');
					$this->db->query("START TRANSACTION");

					try {
						$settings = $this->model_setting_setting->getSetting('theme_basic', 0);
						$settings['theme_basic_profile'] = $profile;
						$this->model_setting_setting->editSetting('theme_basic', $settings, 0);
						$this->db->query("COMMIT");
					} catch (\Throwable $error) {
						$this->db->query("ROLLBACK");

						throw $error;
					}

					return $this->themeManagerSuccess();
				});
			} catch (\Throwable $error) {
				$json['error'] = $this->language->get('error_cm_lifecycle');
			}
		}
		$this->themeManagerResponse($json);
	}

	public function archive(): void {
		$this->changeArchive(true);
	}

	public function restore(): void {
		$this->changeArchive(false);
	}

	/**
	 * @param bool $archive
	 */
	private function changeArchive(bool $archive): void {
		$this->load->language('design/theme');
		$json = [];
		$profile = $this->request->post['profile'] ?? null;
		if (!$this->canManageTheme($archive ? 'design/theme.archive' : 'design/theme.restore')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$json = \Opencart\System\Library\CommerceThemeLifecycle::locked(function() use ($profile, $archive): array {
					if (!is_string($profile) || !\Opencart\System\Library\CommerceThemeLifecycle::manageable($profile)) {
						throw new \InvalidArgumentException('Invalid theme.');
					}
					$this->load->model('setting/setting');
					if ($archive && $this->model_setting_setting->isThemeSelected($profile)) {
						throw new \InvalidArgumentException('Theme in use.');
					}
					\Opencart\System\Library\CommerceThemeLifecycle::setArchived($profile, $archive);

					return $this->themeManagerSuccess();
				});
			} catch (\Throwable $error) {
				$json['error'] = $this->language->get('error_cm_lifecycle');
			}
		}
		$this->themeManagerResponse($json);
	}

	private function canManageTheme(string $route): bool {
		return ($this->request->server['REQUEST_METHOD'] ?? '') === 'POST'
			&& $this->user->hasPermission('modify', 'design/theme')
			&& $this->user->hasPermission('modify', 'extension/opencart/theme/basic')
			&& $this->user->hasActionPermission($route, 'POST');
	}

	/**
	 * @return array<string, mixed>
	 */
	private function themeManagerSuccess(): array {
		return ['success' => $this->language->get('text_success'),
			'redirect'       => str_replace('&amp;', '&', $this->url->link('design/theme.manager', 'user_token=' . $this->session->data['user_token']))];
	}

	/**
	 * @param array<string, mixed> $json
	 */
	private function themeManagerResponse(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install presentation-only packages to private storage; activation is a separate action.
	 */
	public function upload(): void {
		$this->load->language('design/theme');
		$json = [];

		try {
			if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->user->hasPermission('modify', 'design/theme') || !$this->user->hasPermission('modify', 'extension/opencart/theme/basic') || !$this->user->hasActionPermission('design/theme.upload', 'POST')) {
				throw new \InvalidArgumentException('Permission denied.');
			}
			$file = $this->request->files['theme'] ?? [];
			if (!is_array($file) || (string)($file['error'] ?? '') !== (string)UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
				throw new \InvalidArgumentException('Missing upload.');
			}
			$json['theme'] = \Opencart\System\Library\CommerceThemeArchive::install($file['tmp_name']);
			$json['success'] = $this->language->get('text_success');
			$json['redirect'] = str_replace('&amp;', '&', $this->url->link('design/theme.manager', 'user_token=' . $this->session->data['user_token']));
		} catch (\Throwable $error) {
			$json['error'] = $this->language->get('error_cm_archive');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Retain existing database overrides for compatibility.
	 */
	public function legacy(): void {
		$this->load->language('design/theme');

		$this->document->setTitle($this->language->get('heading_title'));

		$url = '';

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . (int)$this->request->get['page'];
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('design/theme.legacy', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['add'] = $this->url->link('design/theme.form', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['delete'] = $this->url->link('design/theme.delete', 'user_token=' . $this->session->data['user_token']);

		$data['list'] = $this->load->controller('design/theme.getList');

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/theme', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('design/theme');

		$this->response->setOutput($this->load->controller('design/theme.getList'));
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		$this->load->language('design/theme');

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$url = '';

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['action'] = $this->url->link('design/theme.list', 'user_token=' . $this->session->data['user_token'] . $url);

		$data['themes'] = [];

		// Theme
		$this->load->model('design/theme');

		// Store
		$this->load->model('setting/store');

		$results = $this->model_design_theme->getThemes(($page - 1) * $this->config->get('config_pagination_admin'), $this->config->get('config_pagination_admin'));

		foreach ($results as $result) {
			$store_info = $this->model_setting_store->getStore($result['store_id']);

			if ($store_info) {
				$store = $store_info['name'];
			} else {
				$store = '';
			}

			$data['themes'][] = [
				'store'      => ($result['store_id'] ? $store : $this->language->get('text_default')),
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'edit'       => $this->url->link('design/theme.form', 'user_token=' . $this->session->data['user_token'] . '&theme_id=' . $result['theme_id']),
				'delete'     => $this->url->link('design/theme.delete', 'user_token=' . $this->session->data['user_token'] . '&theme_id=' . $result['theme_id'])
			] + $result;
		}

		$theme_total = $this->model_design_theme->getTotalThemes();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $theme_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('design/theme.list', 'user_token=' . $this->session->data['user_token'] . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($theme_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($theme_total - $this->config->get('config_pagination_admin'))) ? $theme_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $theme_total, ceil($theme_total / $this->config->get('config_pagination_admin')));

		return $this->load->view('design/theme_list', $data);
	}

	/**
	 * Get Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('design/theme');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['text_form'] = !isset($this->request->get['theme_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');

		$url = '';

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('design/theme.legacy', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['save'] = $this->url->link('design/theme.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('design/theme.legacy', 'user_token=' . $this->session->data['user_token'] . $url);

		if (isset($this->request->get['theme_id'])) {
			$this->load->model('design/theme');

			$theme_info = $this->model_design_theme->getTheme((int)$this->request->get['theme_id']);
		}

		if (!empty($theme_info)) {
			$data['theme_id'] = $theme_info['theme_id'];
		} else {
			$data['theme_id'] = 0;
		}

		// Store
		$this->load->model('setting/store');

		$data['stores'] = $this->model_setting_store->getStores();

		if (!empty($theme_info)) {
			$data['store_id'] = $theme_info['store_id'];
		} else {
			$data['store_id'] = 0;
		}

		// We grab the files from the default template directory
		$files = [];

		$path = DIR_CATALOG . 'view/template/';

		$directory = [$path];

		while (count($directory) != 0) {
			$next = array_shift($directory);

			if (is_dir($next)) {
				foreach (oc_glob(rtrim($next, '/') . '/{*,.[!.]*,..?*}') as $file) {
					$directory[] = $file;
				}
			}

			// Add the file to the files to be deleted array
			$files[] = $next;
		}

		sort($files);

		$data['templates'] = [];

		foreach ($files as $file) {
			if (is_file($file)) {
				$data['templates'][] = substr(substr($file, 0, strrpos($file, '.')), strlen($path));
			}
		}

		// We grab the files from the extension template directory
		$data['extensions'] = [];

		$extensions = glob(DIR_EXTENSION . '*', GLOB_ONLYDIR);

		foreach ($extensions as $extension) {
			$extension = basename($extension);

			$path = DIR_EXTENSION . $extension . '/catalog/view/template';

			$directory = [$path];

			$files = [];

			while (count($directory) != 0) {
				$next = array_shift($directory);

				if (is_dir($next)) {
					foreach (oc_glob(rtrim($next, '/') . '/{*,.[!.]*,..?*}') as $file) {
						$directory[] = $file;
					}
				}

				// Add the file to the files to be deleted array
				$files[] = $next;
			}

			sort($files);

			foreach ($files as $file) {
				if (is_file($file)) {
					$data['extensions'][] = 'extension/' . $extension . substr(substr($file, 0, strrpos($file, '.')), strlen($path));
				}
			}
		}

		if (!empty($theme_info)) {
			$data['route'] = $theme_info['route'];
		} else {
			$data['route'] = '';
		}

		if (!empty($theme_info)) {
			$data['code'] = $theme_info['code'];
		} else {
			$data['code'] = '';
		}

		if (!empty($theme_info)) {
			$data['status'] = $theme_info['status'];
		} else {
			$data['status'] = 1;
		}

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/theme_form', $data));
	}

	/**
	 * Template
	 *
	 * @return void
	 */
	public function template(): void {
		$this->load->language('design/theme');

		$json = [];

		if (isset($this->request->get['path']) && is_string($this->request->get['path']) && preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', $this->request->get['path'])) {
			$path = $this->request->get['path'];
		} else {
			$path = '';
		}

		// Default template load
		if (str_starts_with($path, 'extension/') && substr_count($path, '/') < 2) {
			$path = '';
		}
		if (substr($path, 0, 10) != 'extension/') {
			$directory = DIR_CATALOG . 'view/template';
			$file = $directory . '/' . $path . '.twig';
		} else {
			// Extension template load
			$part = explode('/', $path);

			$directory = DIR_EXTENSION . $part[1] . '/catalog/view/template';

			unset($part[0]);
			unset($part[1]);

			$file = $directory . '/' . implode('/', $part) . '.twig';
		}

		if (!is_file($file) || !str_starts_with(str_replace('\\', '/', (string)realpath($file)), $directory . '/')) {
			$json['code'] = '';
		}

		if (!$json) {
			$json['code'] = file_get_contents($file);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('design/theme');

		$json = [];

		$required = [
			'theme_id' => 0,
			'store_id' => 0,
			'route'    => '',
			'code'     => '',
			'status'   => 0
		];

		$post_info = $this->request->post + $required;

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'design/theme')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!is_string($post_info['route']) || !preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', $post_info['route']) || (str_starts_with($post_info['route'], 'extension/') && substr_count($post_info['route'], '/') < 2)) {
			$json['error'] = $this->language->get('error_file');
			$post_info['route'] = '';
		}
		$directory = DIR_CATALOG . 'view/template';
		$file = $directory . '/' . (string)$post_info['route'] . '.twig';

		if (!str_starts_with($post_info['route'], 'extension/') && (!is_file($file) || !str_starts_with(str_replace('\\', '/', (string)realpath($file)), $directory . '/'))) {
			$json['error'] = $this->language->get('error_file');
		}

		// Extension template load
		if (substr($post_info['route'], 0, 10) == 'extension/') {
			$part = explode('/', $post_info['route']);

			$directory = DIR_EXTENSION . $part[1] . '/catalog/view/template';

			unset($part[0]);
			unset($part[1]);

			$route = implode('/', $part);

			$file = $directory . '/' . $route . '.twig';

			if (!is_file($file) || !str_starts_with(str_replace('\\', '/', (string)realpath($file)), $directory . '/')) {
				$json['error'] = $this->language->get('error_file');
			}
		}

		if (!$json) {
			$this->load->model('design/theme');

			if (!$post_info['theme_id']) {
				$json['theme_id'] = $this->model_design_theme->addTheme($post_info);
			} else {
				$this->model_design_theme->editTheme($post_info['theme_id'], $post_info);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('design/theme');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (isset($this->request->get['theme_id'])) {
			$selected[] = (int)$this->request->get['theme_id'];
		}

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'design/theme')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('design/theme');

			foreach ($selected as $theme_id) {
				$this->model_design_theme->deleteTheme($theme_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
