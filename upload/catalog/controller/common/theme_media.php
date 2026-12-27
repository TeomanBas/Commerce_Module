<?php
namespace Opencart\Catalog\Controller\Common;

/** Serve only manifest-declared raster media of the selected storefront theme. */
class ThemeMedia extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$path = $this->request->get['asset'] ?? '';
		$profile = \Opencart\System\Library\CommerceTheme::selected($this->config->get('theme_basic_profile'));
		$source = is_string($path) && in_array($this->request->server['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) ? \Opencart\System\Library\CommerceTheme::mediaSource($profile, $path) : null;
		$type = $source !== null && is_string($path) ? \Opencart\System\Library\CommerceTheme::mediaType($path, $source) : null;
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->addHeader("Content-Security-Policy: default-src 'none'; sandbox");
		$this->response->addHeader('Cache-Control: no-cache');

		if ($source === null || $type === null) {
			$this->response->addHeader('HTTP/1.1 404 Not Found');
			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->setOutput('Theme media not found.');

			return;
		}

		$this->response->addHeader('Content-Type: ' . $type);
		$this->response->setOutput($source);
	}
}
