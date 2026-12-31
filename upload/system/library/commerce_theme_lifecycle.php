<?php
namespace Opencart\System\Library;

/** Reversible retirement of private packages without deleting source or history. */
final class CommerceThemeLifecycle {
	/**
	 * Serialize selection changes with archive/restore on shared local storage.
	 *
	 * @param callable(): array<string, mixed> $callback
	 *
	 * @return array<string, mixed>
	 */
	public static function locked(callable $callback): array {
		$directory = DIR_UPLOAD . 'theme-packages/';
		if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
			throw new \RuntimeException('Theme storage unavailable.');
		}
		$lock = fopen($directory . 'lifecycle.lock', 'c');
		if (!$lock) {
			throw new \RuntimeException('Theme storage unavailable.');
		}

		try {
			if (!flock($lock, LOCK_EX)) {
				throw new \RuntimeException('Theme lifecycle busy.');
			}

			return $callback();
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/**
	 * Only private installed packages can be archived. Built-in fallback
	 * profiles are always available.
	 *
	 * @param mixed $profile
	 */
	public static function manageable(mixed $profile): bool {
		return CommerceTheme::valid($profile) && (CommerceTheme::profiles()[$profile]['root'] ?? '') === DIR_UPLOAD . 'theme-packages/';
	}

	private static function marker(string $profile): string {
		return DIR_UPLOAD . 'theme-packages/' . $profile . '/archive.state';
	}

	public static function archived(mixed $profile): bool {
		if (!self::manageable($profile)) {
			return false;
		}
		$marker = self::marker($profile);
		clearstatcache(true, $marker);

		return file_exists($marker) || is_link($marker);
	}

	/**
	 * Call only inside locked(), after checking all store selections.
	 *
	 * @param string $profile
	 * @param bool   $archive
	 */
	public static function setArchived(string $profile, bool $archive): void {
		if (!self::manageable($profile) || self::archived($profile) === $archive) {
			throw new \InvalidArgumentException('Invalid lifecycle change.');
		}
		$marker = self::marker($profile);

		if ($archive) {
			// Exclusive creation; the marker contains no data or user input.
			$file = fopen($marker, 'x');
			if (!$file) {
				throw new \RuntimeException('Could not archive theme.');
			}
			fclose($file);
		} elseif (!is_file($marker) || is_link($marker) || !unlink($marker)) {
			throw new \RuntimeException('Could not restore theme.');
		}
		clearstatcache(true, $marker);
	}
}
