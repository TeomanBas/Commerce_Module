<?php
namespace Opencart\System\Library;

/**
 * Verify a release staged by the operator. Never executes or extracts a ZIP.
 * Trust anchor and release files live outside the web root in storage.
 */
final class CommerceRelease {
	/**
	 * @param string $directory
	 * @param string $product
	 * @param string $current
	 *
	 * @return array{version: string, status: string}
	 */
	public static function inspect(string $directory, string $product, string $current): array {
		$result = ['version' => '', 'status' => 'pending'];
		$manifest = $directory . '/manifest.json';
		$signature = $directory . '/manifest.sig';
		$key = $directory . '/public.pem';
		$archive = $directory . '/release.zip';

		if (!is_file($manifest) || !is_file($signature) || !is_file($key) || !is_file($archive)) {
			return $result;
		}

		$result['status'] = 'invalid';

		if (filesize($manifest) > 16384 || filesize($signature) > 16384 || filesize($key) > 65536) {
			return $result;
		}

		$raw = file_get_contents($manifest);
		$sig = file_get_contents($signature);
		$public = file_get_contents($key);

		if ($raw === false || $sig === false || $public === false || @openssl_verify($raw, $sig, $public, OPENSSL_ALGO_SHA256) !== 1) {
			return $result;
		}

		$data = json_decode($raw, true);

		if (!is_array($data) || ($data['product'] ?? '') !== $product || ($data['repository'] ?? '') !== 'TeomanBas/Commerce_Module' || !is_string($data['version'] ?? null) || !preg_match('/^\d+\.\d+\.\d+$/D', $data['version']) || !is_string($data['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $data['sha256'])) {
			return $result;
		}

		$hash = hash_file('sha256', $archive);

		if (!$hash || !hash_equals($data['sha256'], $hash)) {
			return $result;
		}

		$result['version'] = $data['version'];
		$result['status'] = version_compare($data['version'], $current, '>') ? 'available' : 'current';

		return $result;
	}
}
