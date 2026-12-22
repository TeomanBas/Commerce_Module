<?php
namespace Opencart\Catalog\Controller\Event;
/**
 * Class Theme
 *
 * @package Opencart\Catalog\Controller\Event
 */
class Theme extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param string            $code
	 *
	 * @return void
	 */
	public function index(string &$route, array &$args, string &$code): void {
		// If there is a theme override, we should get it
		$this->load->model('design/theme');

		$theme_info = $this->model_design_theme->getTheme($route);

		if ($theme_info) {
			$code = html_entity_decode($theme_info['code'], ENT_QUOTES, 'UTF-8');
		}
	}

	/**
	 * Render after translation injection. A defective packaged view falls back to native.
	 *
	 * @param string               $route
	 * @param array<string, mixed> $args
	 * @param string               $code
	 * @param string               $output
	 *
	 * @return void
	 */
	public function packaged(string &$route, array &$args, string &$code, string &$output): void {
		if ($code || $output || str_starts_with($route, 'extension/')) {
			return;
		}

		$template = \Opencart\System\Library\CommerceTheme::template($this->config->get('theme_basic_profile'), $route);

		if ($template) {
			try {
				$output = $this->template->render($route, $args, $template);
			} catch (\Throwable $error) {
				// A broken theme must not hide native storefront controls.
				$output = '';
			}
		}
	}
}
