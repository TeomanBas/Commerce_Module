<?php
namespace Opencart\System\Library;

/**
 * Verify a release staged by the operator. Never executes or extracts a ZIP.
 * The trust anchor is provisioned separately from staged release files.
 */
final class CommerceRelease {
	/**
	 * @param string $directory
	 * @param string $product
	 * @param string $current
	 * @param string $trusted_key
	 *
	 * @return array{version: string, status: string}
	 */
	public static function inspect(string $directory, string $product, string $current, string $trusted_key): array {
		$result = ['version' => '', 'status' => 'pending'];
		$manifest = $directory . '/manifest.json';
		$signature = $directory . '/manifest.sig';
		$archive = $directory . '/release.zip';

		if (!is_file($manifest) || !is_file($signature) || !is_file($trusted_key) || !is_file($archive)) {
			return $result;
		}

		$result['status'] = 'invalid';

		$stage = realpath($directory);
		$key = realpath($trusted_key);

		if (!$stage || !$key || str_starts_with($key, $stage . DIRECTORY_SEPARATOR) || is_link($trusted_key) || is_link($manifest) || is_link($signature) || is_link($archive)
			|| filesize($manifest) > 16384 || filesize($signature) > 16384 || filesize($trusted_key) > 65536 || filesize($archive) > 2 * 1024 * 1024 * 1024) {
			return $result;
		}

		$raw = file_get_contents($manifest);
		$sig = file_get_contents($signature);
		$public = file_get_contents($trusted_key);

		if ($raw === false || $sig === false || $public === false || @openssl_verify($raw, $sig, $public, OPENSSL_ALGO_SHA256) !== 1) {
			return $result;
		}

		$data = json_decode($raw, true);

		if (!is_array($data) || ($data['format'] ?? null) !== 2 || ($data['product'] ?? '') !== $product || ($data['repository'] ?? '') !== 'TeomanBas/Commerce_Module'
			|| !is_string($data['version'] ?? null) || !preg_match('/^\d{1,6}\.\d{1,6}\.\d{1,6}$/D', $data['version'])
			|| !is_string($data['compatible_from'] ?? null) || !is_bool($data['migration_required'] ?? null) || !is_int($data['size'] ?? null) || $data['size'] <= 0 || $data['size'] !== filesize($archive)
			|| !is_string($data['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $data['sha256'])) {
			return $result;
		}

		$hash = hash_file('sha256', $archive);

		if (!$hash || !hash_equals($data['sha256'], $hash)) {
			return $result;
		}

		$result['version'] = $data['version'];
		$result['status'] = version_compare($data['version'], $current, '>') ? ($data['compatible_from'] === $current ? 'available' : 'invalid') : 'current';

		return $result;
	}
}
