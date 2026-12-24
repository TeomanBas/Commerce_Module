<?php
namespace Opencart\System\Library;

/** Additive HTTP-action allowlist. Legacy access/modify remains a ceiling. */
final class CommerceAccess {
	public static function key(mixed $route, mixed $method): ?string {
		if (!is_string($route) || !is_string($method) || strlen($route) > 200
			|| !preg_match('~^[a-z0-9_-]+(?:/[a-z0-9_-]+)+(?:\.[a-zA-Z][a-zA-Z0-9_]*)?$~D', $route)
			|| !in_array($method, ['GET', 'POST', 'HEAD', 'PUT', 'PATCH', 'DELETE'], true)) {
			return null;
		}

		return $method . ' ' . strtolower(str_contains($route, '.') ? $route : $route . '.index');
	}

	public static function controller(string $key): string {
		return substr($key, strpos($key, ' ') + 1, strrpos($key, '.') - strpos($key, ' ') - 1);
	}

	/**
	 * Return null on any invalid entry; never silently grant a broader policy.
	 *
	 * @param mixed                   $source
	 * @param array<array-key, mixed> $access
	 *
	 * @return list<string>|null
	 */
	public static function parse(mixed $source, array $access): ?array {
		if (!is_string($source) || strlen($source) > 100000) {
			return null;
		}
		$entries = [];
		foreach (preg_split('/\R/', $source) as $line) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}
			$parts = explode(' ', $line, 2);
			$key = count($parts) === 2 ? self::key($parts[1], $parts[0]) : null;
			if ($key === null || !in_array(self::controller($key), $access, true)) {
				return null;
			}
			$entries[$key] = true;
			if (count($entries) > 2000) {
				return null;
			}
		}
		$keys = array_keys($entries);
		sort($keys);

		return $keys;
	}

	/**
	 * @param array<string, mixed> $permissions
	 * @param string               $route
	 * @param string               $method
	 */
	public static function allows(array $permissions, string $route, string $method): bool {
		$key = self::key($route, $method);
		if ($key === null || !is_array($permissions['access'] ?? null)
			|| !in_array(self::controller($key), $permissions['access'], true)) {
			return false;
		}
		// Existing groups stay compatible until the owner opts in.
		if (!array_key_exists('action', $permissions)) {
			return true;
		}

		return is_array($permissions['action']) && in_array($key, $permissions['action'], true);
	}
}
