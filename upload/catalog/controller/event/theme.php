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
		if ($output) {
			return;
		}

		$workspace = new \Opencart\System\Library\CommerceWorkspace(\Opencart\System\Library\CommerceTheme::selected($this->config->get('theme_basic_profile')), (int)$this->config->get('config_store_id'));
		$args = $workspace->withPublicData($args);
		// Public site values are explicit; never pass the complete config registry.
		$args['cm_site'] = [
			'name'     => (string)$this->config->get('config_name'),
			'language' => (string)$this->config->get('config_language'),
			'currency' => (string)($this->config->get('config_sale_currency') ?: $this->config->get('config_currency'))
		];
		$args['cm_theme_media'] = [];
		$media_profile = \Opencart\System\Library\CommerceTheme::selected($this->config->get('theme_basic_profile'));
		foreach (\Opencart\System\Library\CommerceTheme::profiles()[$media_profile]['media'] ?? [] as $media) {
			$args['cm_theme_media'][$media] = $this->url->link('common/theme_media', ['language' => $this->config->get('config_language'), 'asset' => $media], true);
		}
		$path = 'templates/' . $route . '.twig';

		if ($workspace->changed($path)) {
			try {
				$output = $workspace->render($path, $args);

				// The existing view event contract uses a falsy value for fallback.
				// A deliberately empty published file is not a missing view.
				if ($output === '' || $output === '0') {
					$output .= ' ';
				}

				return;
			} catch (\Throwable $error) {
				// Fall through to the existing theme if the custom source cannot render.
				$output = '';
			}
		}

		if ($code) {
			return;
		}

		$profile = \Opencart\System\Library\CommerceTheme::selected($this->config->get('theme_basic_profile'));
		$template = \Opencart\System\Library\CommerceTheme::templateSource($profile, $route);

		if ($template !== null) {
			try {
				$manifest = \Opencart\System\Library\CommerceTheme::profiles()[$profile];
				$output = ($manifest['schema_version'] ?? 1) === 2 ? $workspace->render($path, $args) : $this->template->render($route, $args, $template);
				if (($manifest['schema_version'] ?? 1) === 2 && ($output === '' || $output === '0')) {
					$output .= ' ';
				}
			} catch (\Throwable $error) {
				// A broken theme must not hide native storefront controls.
				$output = '';
			}
		}
	}
}
