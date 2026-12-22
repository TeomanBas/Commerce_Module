<?php
namespace Opencart\System\Library;

/**
 * Shared legacy settings adapter and typed, non-secret export contract.
 */
final class CommerceSettings {
	/**
	 * @return array<string, array{scope: string, type: string, default: bool|int|string|null}>
	 */
	public static function schema(): array {
		return require DIR_CONFIG . 'commerce_settings.php';
	}

	/**
	 * Preserve legacy value types and SQL ordering; no request or environment override.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 *
	 * @return array<string, mixed>
	 */
	public static function resolve(array $rows): array {
		$data = [];

		foreach ($rows as $row) {
			$data[$row['key']] = !$row['serialized'] ? $row['value'] : json_decode($row['value'], true);
		}

		return $data;
	}

	/**
	 * @param string $key
	 * @param mixed  $value
	 *
	 * @return bool
	 */
	public static function valid(string $key, mixed $value): bool {
		$type = self::schema()[$key]['type'] ?? '';

		return match ($type) {
			'currency' => is_string($value) && (bool)preg_match('/^[A-Z]{3}$/D', $value),
			'boolean'  => in_array($value, [true, false, 0, 1, '0', '1'], true),
			'clock'    => is_string($value) && (bool)preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $value),
			'timezone' => is_string($value) && in_array($value, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true),
			'profile'  => CommerceTheme::valid($value),
			'divisor'  => (is_int($value) || is_string($value)) && (bool)preg_match('/^\d{1,6}$/D', (string)$value) && (int)$value <= 100000,
			default    => false
		};
	}

	/**
	 * Explicit allowlist: never export legacy unknown settings, credentials, URL or paths.
	 *
	 * @param array<string, mixed> $settings
	 *
	 * @return array{values: array<string, bool|int|string|null>, invalid: array<int, string>}
	 */
	public static function portable(array $settings): array {
		$values = [];
		$invalid = [];

		foreach (self::schema() as $name => $rule) {
			if (!array_key_exists($name, $settings)) {
				$values[$name] = $rule['default'];
			} elseif (!self::valid($name, $settings[$name])) {
				// Do not silently replace invalid financial values in an export.
				$invalid[] = $name;
			} else {
				$values[$name] = match ($rule['type']) {
					'boolean' => (bool)$settings[$name],
					'divisor' => (int)$settings[$name],
					default   => (string)$settings[$name]
				};
			}
		}

		return ['values' => $values, 'invalid' => $invalid];
	}
}
