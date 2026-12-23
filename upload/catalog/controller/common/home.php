<?php
namespace Opencart\Catalog\Controller\Common;
/**
 * Class Home
 *
 * Can be called from $this->load->controller('common/home');
 *
 * @package Opencart\Catalog\Controller\Common
 */
class Home extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$description = $this->config->get('config_description');
		$language_id = $this->config->get('config_language_id');

		if (isset($description[$language_id])) {
			$this->document->setTitle($description[$language_id]['meta_title']);
			$this->document->setDescription($description[$language_id]['meta_description']);
			$this->document->setKeywords($description[$language_id]['meta_keyword']);
		}

		if (\Opencart\System\Library\CommerceTheme::selected($this->config->get('theme_basic_profile')) !== 'classic') {
			$data['cm_blocks'] = array_unique(array_intersect(explode(',', (string)$this->config->get('theme_basic_layout')), ['focus', 'top', 'bottom'])) ?: ['focus', 'top', 'bottom'];
			$data['cm_lang'] = substr((string)$this->config->get('config_language'), 0, 2);
			$data['cm_store'] = $this->config->get('config_name');
			$data['cm_picks'] = [];
			$this->load->model('catalog/product');
			$this->load->model('tool/image');

			foreach ($this->model_catalog_product->getProducts(['sort' => 'p.date_added', 'order' => 'DESC', 'start' => 0, 'limit' => 4]) as $item) {
				$data['cm_picks'][] = [
					'name'  => $item['name'],
					'image' => $this->model_tool_image->resize(html_entity_decode($item['image'] ?: 'placeholder.png', ENT_QUOTES, 'UTF-8'), 700, 560),
					'href'  => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . (int)$item['product_id'])
				];
			}
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('common/home', $data));
	}
}
