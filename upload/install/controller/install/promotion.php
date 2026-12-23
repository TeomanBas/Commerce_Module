<?php
namespace Opencart\Install\Controller\Install;
/**
 * Class Promotion
 *
 * Can be loaded using $this->load->controller('install/promotion');
 *
 * @package Opencart\Install\Controller\Install
 */
class Promotion extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		// Retain the controller contract without fetching external promotional content.
		return '';
	}
}
