<?php
namespace Opencart\System\Library;

/**
 * Independent product boundary for legacy hosted services.
 * Not controlled by store settings or request parameters.
 */
final class ExternalServices {
	/**
	 * Legacy marketplace, account, promotion and news services stay disabled.
	 * Future services must be implemented separately with reviewed endpoints.
	 *
	 * @return bool
	 */
	public static function disabled(): bool {
		return true;
	}

	/**
	 * @param \Opencart\System\Library\Response $response
	 * @param string                            $protocol
	 * @param string                            $message
	 *
	 * @return void
	 */
	public static function refuse(Response $response, string $protocol, string $message): void {
		http_response_code(403);
		$response->addHeader($protocol . ' 403 Forbidden');
		$response->addHeader('Content-Type: application/json');
		$response->setOutput(json_encode([
			'code'  => 'external_service_disabled',
			'error' => $message
		]));
	}
}
