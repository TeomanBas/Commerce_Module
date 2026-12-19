<?php
namespace Opencart\Install\Controller\Startup;
/**
 * Class Upgrade
 *
 * @package Opencart\Install\Controller\Startup
 */
class Upgrade extends \Opencart\System\Engine\Controller {
	/**
	 * Only the clean-install flow is available over HTTP until an independent
	 * upgrade mechanism is implemented. Keep legacy controllers as reference.
	 *
	 * @return \Opencart\System\Engine\Action|null
	 */
	public function index(): ?\Opencart\System\Engine\Action {
		$route = $this->request->get['route'] ?? 'install/step_1';

		// Prevent a malformed route array from reaching the framework string cast.
		if (!is_string($route)) {
			$this->request->get['route'] = 'error/upgrade_disabled';

			return new \Opencart\System\Engine\Action('error/upgrade_disabled');
		}

		// Deny all installer requests when the deployment has been locked.
		if (is_file(DIR_OPENCART . 'install.lock')) {
			return new \Opencart\System\Engine\Action('error/upgrade_disabled');
		}

		// A nonempty config indicates an installed or partially installed site.
		// Only the read-only completion screen remains accessible until lock.
		$configured = false;

		foreach (['config.php', 'admin/config.php'] as $file) {
			$path = DIR_OPENCART . $file;

			if (is_file($path) && filesize($path) !== 0) {
				$configured = true;
			}
		}

		if ($configured) {
			$allowed = ['install/step_4', 'install/step_4.index'];

			if (!in_array($this->request->server['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
				return new \Opencart\System\Engine\Action('error/upgrade_disabled');
			}
		} else {
			$allowed = [
				'install/step_1', 'install/step_1.index',
				'install/step_2', 'install/step_2.index', 'install/step_2.save',
				'install/step_3', 'install/step_3.index', 'install/step_3.save',
				'install/step_4', 'install/step_4.index',
				'error/not_found'
			];
		}

		// Exact route matching avoids alternate spellings being normalized
		// into a legacy upgrade controller by the downstream dispatcher.
		if (!in_array($route, $allowed, true)) {
			return new \Opencart\System\Engine\Action('error/upgrade_disabled');
		}

		return null;
	}
}
