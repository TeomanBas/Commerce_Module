<?php
namespace Opencart\Install\Controller\Common;
/**
 * Class Header
 *
 * @package Opencart\Install\Controller\Common
 */
class Header extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('common/header');

		$data['title'] = $this->document->getTitle();
		$data['lang'] = $this->config->get('language_code');
		$data['description'] = $this->document->getDescription();
		$data['base'] = HTTP_SERVER;
		$data['links'] = $this->document->getLinks();
		$data['styles'] = $this->document->getStyles();
		$data['scripts'] = $this->document->getScripts();

		$data['product_name'] = \Opencart\System\Library\Product::name();
		$data['product_logo'] = \Opencart\System\Library\Product::asset('logo', HTTP_OPENCART);
		$data['product_logo_compact'] = \Opencart\System\Library\Product::asset('logo_compact', HTTP_OPENCART);
		$data['product_icon'] = \Opencart\System\Library\Product::asset('icon', HTTP_OPENCART);
		$data['home'] = $this->url->link('install/step_1', 'language=' . $this->config->get('language_code'));

		$data['language'] = $this->load->controller('common/language');

		return $this->load->view('common/header', $data);
	}
}
