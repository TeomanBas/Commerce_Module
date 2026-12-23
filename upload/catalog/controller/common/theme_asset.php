<?php
namespace Opencart\Catalog\Controller\Common;

/** Serve only published theme assets of the current store and profile. */
class ThemeAsset extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$asset = $this->request->get['asset'] ?? '';
		$workspace = new \Opencart\System\Library\CommerceWorkspace(\Opencart\System\Library\CommerceTheme::selected($this->config->get('theme_basic_profile')), (int)$this->config->get('config_store_id'));
		$source = is_string($asset) ? $workspace->asset('assets/' . $asset) : null;
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->addHeader('Cache-Control: no-cache');

		if ($source === null) {
			$this->response->addHeader('HTTP/1.1 404 Not Found');
			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->setOutput('Theme asset not found.');

			return;
		}

		$this->response->addHeader(str_ends_with((string)$asset, '.js') ? 'Content-Type: application/javascript; charset=utf-8' : 'Content-Type: text/css; charset=utf-8');
		$this->response->setOutput($source !== '' ? $source : '/* Empty theme asset */');
	}
}
