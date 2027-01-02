<?php
namespace Opencart\System\Library;

/** Public theme data only: no environment, database settings or credentials are copied here. */
final class CommerceThemeData {
	public const FILES = ['config.json', 'data.json'];

	/**
	 * @param string $source
	 *
	 * @return array<string, mixed>
	 */
	public static function decode(string $source): array {
		if (strlen($source) > 65536) {
			throw new \InvalidArgumentException('Theme JSON is too large.');
		}
		$value = json_decode($source, false, 16, JSON_THROW_ON_ERROR);
		if (!$value instanceof \stdClass || !self::valid($value)) {
			throw new \InvalidArgumentException('Expected a public JSON object.');
		}

		return json_decode($source, true, 16, JSON_THROW_ON_ERROR);
	}

	private static function valid(mixed $value): bool {
		if ($value instanceof \stdClass || is_array($value)) {
			$items = (array)$value;
			if (count($items) > 1000) {
				return false;
			}
			foreach ($items as $key => $item) {
				if ($value instanceof \stdClass && (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', (string)$key)
					|| preg_match('/^(?:password|secret|token|api[_-]?key|private[_-]?key|credential)s?$/iD', (string)$key))) {
					return false;
				}
				if (!self::valid($item)) {
					return false;
				}
			}

			return true;
		}

		return is_string($value) ? strlen($value) <= 8192
			: ($value === null || is_bool($value) || is_int($value) || (is_float($value) && is_finite($value)));
	}
}
