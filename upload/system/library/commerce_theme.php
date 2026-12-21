<?php
namespace Opencart\System\Library;

/** Resolve release-owned profiles, never arbitrary request paths. */
final class CommerceTheme {
	/**
	 * @return array<string, array{stylesheet: string}>
	 */
	public static function profiles(): array {
		return require DIR_CONFIG . 'commerce_themes.php';
	}

	public static function valid(mixed $value): bool {
		return is_string($value) && array_key_exists($value, self::profiles());
	}

	public static function selected(mixed $value): string {
		return self::valid($value) ? $value : 'classic';
	}

	public static function stylesheet(mixed $value): string {
		$path = self::profiles()[self::selected($value)]['stylesheet'];

		return $path && is_file(DIR_OPENCART . $path) ? $path : '';
	}
}
