<?php
namespace Opencart\System\Library;

/**
 * Read-only health report; never includes paths, configuration values or credentials.
 */
final class CommerceHealth {
	/**
	 * @param string $root
	 * @param string $storage
	 * @param bool   $automatic
	 *
	 * @return array<string, string>
	 */
	public static function inspect(string $root, string $storage, bool $automatic): array {
		$web = realpath($root);
		$private = realpath($storage);
		$disk = $private ? @disk_free_space($private) : false;
		$heartbeat = self::rateHeartbeat($storage);
		$ready = $heartbeat && $heartbeat['status'] === 'ok' && $heartbeat['time'] <= time() && time() - $heartbeat['time'] < 300;

		return [
			'storage'     => $private && is_writable($private) ? 'ok' : 'warning',
			'private'     => $web && $private && $web !== $private && !str_starts_with($private, $web . DIRECTORY_SEPARATOR) ? 'ok' : 'warning',
			'disk'        => $disk !== false && $disk >= 512 * 1024 * 1024 ? 'ok' : 'warning',
			'installer'   => !is_dir($root . '/install') || is_file($root . '/install.lock') ? 'ok' : 'warning',
			'rate_worker' => !$automatic ? 'disabled' : ($ready ? 'ok' : 'warning')
		];
	}

	/**
	 * @param string $storage
	 *
	 * @return array{time: int, status: string}|null
	 */
	private static function rateHeartbeat(string $storage): ?array {
		$file = rtrim($storage, '/\\') . '/commerce-rate-health.json';

		if (is_link($file) || !is_file($file) || filesize($file) > 1024) {
			return null;
		}

		$data = json_decode((string)@file_get_contents($file), true);

		if (!is_array($data) || !is_int($data['time'] ?? null) || !in_array($data['status'] ?? '', ['ok', 'failed'], true)) {
			return null;
		}

		return ['time' => $data['time'], 'status' => $data['status']];
	}

	/**
	 * Best effort; health telemetry must not change the outcome of the rates operation.
	 *
	 * @param string $storage
	 * @param bool   $success
	 *
	 * @return void
	 */
	public static function recordRateHeartbeat(string $storage, bool $success): void {
		$directory = rtrim($storage, '/\\');
		$file = $directory . '/commerce-rate-health.json';

		if (!is_dir($directory) || !is_writable($directory) || is_link($file)) {
			return;
		}

		$temp = @tempnam($directory, 'cm-health-');

		if (!$temp) {
			return;
		}

		try {
			if (@chmod($temp, 0600) && @file_put_contents($temp, json_encode(['time' => time(), 'status' => $success ? 'ok' : 'failed'])) !== false) {
				@rename($temp, $file);
			}
		} finally {
			if (is_file($temp)) {
				@unlink($temp);
			}
		}
	}
}
