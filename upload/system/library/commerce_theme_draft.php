<?php
namespace Opencart\System\Library;

/** Store/profile-scoped, unpublished source drafts. Never consulted by the storefront. */
final class CommerceThemeDraft {
	private CommerceWorkspace $live;

	/**
	 * @param string $profile
	 * @param int    $store
	 */
	public function __construct(private string $profile, private int $store = 0) {
		$this->live = new CommerceWorkspace($profile, $store);
	}

	private function directory(): string {
		return DIR_UPLOAD . 'theme-drafts/' . $this->store . '/' . $this->profile . '/';
	}

	private function filename(string $path): string {
		return $this->directory() . hash('sha256', $path) . '.json';
	}

	/**
	 * @param string $path
	 *
	 * @return array<string, mixed>|null
	 */
	private function record(string $path): ?array {
		$file = $this->filename($path);
		if (!is_file($file) || is_link($file) || filesize($file) > 1048576) {
			return null;
		}

		$record = json_decode((string)file_get_contents($file), true);

		return is_array($record) && ($record['path'] ?? null) === $path
			&& is_string($record['source'] ?? null) && is_string($record['base'] ?? null)
			&& is_string($record['draft_revision'] ?? null) ? $record : null;
	}

	/**
	 * @param string $path
	 *
	 * @return array<string, mixed>
	 */
	public function read(string $path): array {
		$file = $this->live->read($path);
		$record = $this->record($path);
		$file['live_revision'] = $file['revision'];
		$file['draft_exists'] = $record !== null;
		$file['draft_revision'] = $record['draft_revision'] ?? '';
		$file['conflict'] = $record !== null && !hash_equals($file['revision'], $record['base']);

		if ($record !== null) {
			$file['source'] = $record['source'];
			$file['exists'] = true;
		}

		return $file;
	}

	/**
	 * @return array<string, bool>
	 */
	public function files(): array {
		$files = $this->live->files();
		foreach (glob($this->directory() . '*.json') ?: [] as $file) {
			if (is_link($file) || filesize($file) > 1048576) {
				continue;
			}

			$record = json_decode((string)file_get_contents($file), true);
			$path = $record['path'] ?? null;
			if (is_string($path) && $file === $this->filename($path)) {
				try {
					if ($this->read($path)['draft_exists']) {
						$files[$path] = true;
					}
				} catch (\Throwable $error) {
					// Invalid private records are not part of the editable file tree.
				}
			}
		}
		ksort($files);

		return $files;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function pending(): array {
		$records = [];
		$size = 0;
		foreach (glob($this->directory() . '*.json') ?: [] as $file) {
			if (is_link($file) || !is_file($file) || filesize($file) > 1048576) {
				throw new \RuntimeException('Invalid draft record.');
			}
			$data = json_decode((string)file_get_contents($file), true);
			$path = $data['path'] ?? null;
			$record = is_string($path) && $file === $this->filename($path) ? $this->record($path) : null;
			if (!$record || !is_string($path)) {
				throw new \RuntimeException('Invalid draft record.');
			}
			$this->live->read($path);
			$size += strlen($record['source']);
			if ($size > 33554432 || count($records) >= 2000) {
				throw new \RuntimeException('Draft batch limit reached.');
			}
			$records[$path] = $record;
		}
		ksort($records);

		return $records;
	}

	/**
	 * @param array<string, array<string, mixed>> $records
	 */
	private function batchRevision(array $records): string {
		$revisions = [];
		foreach ($records as $path => $record) {
			$revisions[$path] = $record['draft_revision'];
		}

		return hash('sha256', json_encode($revisions, JSON_THROW_ON_ERROR));
	}

	/**
	 * @return array<string, mixed>
	 */
	public function summary(): array {
		return $this->locked(function(): array {
			$records = $this->pending();

			return ['paths' => array_keys($records), 'revision' => $this->batchRevision($records)];
		});
	}

	/**
	 * Publish the exact inspected set of drafts; a stale or invalid file
	 * prevents publication of the entire set.
	 *
	 * @param string $revision
	 *
	 * @return array<string, mixed>
	 */
	public function publishAll(string $revision): array {
		return $this->locked(function() use ($revision): array {
			$records = $this->pending();
			if (!$records || !hash_equals($this->batchRevision($records), $revision)) {
				throw new \RuntimeException('Draft batch revision conflict.');
			}
			$edits = [];
			foreach ($records as $path => $record) {
				$edits[] = ['path' => $path, 'source' => $record['source'], 'revision' => $record['base'], 'action' => 'save'];
			}
			$this->live->saveBatch($edits);
			$cleanup = [];
			foreach (array_keys($records) as $path) {
				// Publication has already committed, so a cleanup failure is
				// reported separately rather than pretending it was rolled back.
				if (!unlink($this->filename($path))) {
					$cleanup[] = $path;
				}
			}

			return ['published' => count($records), 'cleanup_pending' => $cleanup];
		});
	}

	/**
	 * @param callable(): array<string, mixed> $callback
	 *
	 * @return array<string, mixed>
	 */
	private function locked(callable $callback): array {
		$directory = $this->directory();
		if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
			throw new \RuntimeException('Draft storage unavailable.');
		}

		$lock = fopen($directory . 'draft.lock', 'c');
		if (!$lock) {
			throw new \RuntimeException('Draft storage unavailable.');
		}

		try {
			if (!flock($lock, LOCK_EX)) {
				throw new \RuntimeException('Draft busy.');
			}

			return $callback();
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/**
	 * Save UTF-8 source without executing or compiling it. Validation is mandatory at publish.
	 *
	 * @param string $path
	 * @param string $source
	 * @param string $draftRevision
	 * @param string $liveRevision
	 *
	 * @return array<string, mixed>
	 */
	public function save(string $path, string $source, string $draftRevision, string $liveRevision): array {
		if (strlen($source) > 262144 || !preg_match('//u', $source)) {
			throw new \InvalidArgumentException('Invalid draft source.');
		}

		return $this->locked(function() use ($path, $source, $draftRevision, $liveRevision): array {
			$live = $this->live->read($path);
			$old = $this->record($path);
			if (!hash_equals($old['draft_revision'] ?? '', $draftRevision)
				|| (!$old && !hash_equals($live['revision'], $liveRevision))) {
				throw new \RuntimeException('Draft revision conflict.');
			}

			if (!$old && count(glob($this->directory() . '*.json') ?: []) >= 2000) {
				throw new \RuntimeException('Draft limit reached.');
			}

			$data = [
				'path'           => $path,
				'source'         => $source,
				'base'           => $old['base'] ?? $live['revision'],
				'draft_revision' => bin2hex(random_bytes(32))
			];
			$encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$temp = tempnam($this->directory(), '.draft-');
			if (!$temp) {
				throw new \RuntimeException('Draft storage unavailable.');
			}

			try {
				if (strlen($encoded) > 1048576 || file_put_contents($temp, $encoded, LOCK_EX) !== strlen($encoded) || !chmod($temp, 0600) || !rename($temp, $this->filename($path))) {
					throw new \RuntimeException('Draft write failed.');
				}
			} finally {
				if (is_file($temp)) {
					unlink($temp);
				}
			}

			return $this->read($path);
		});
	}

	/**
	 * @param string $path
	 * @param string $revision
	 *
	 * @return array<string, mixed>
	 */
	public function discard(string $path, string $revision): array {
		return $this->locked(function() use ($path, $revision): array {
			$this->live->read($path);
			$old = $this->record($path);
			if (!$old || !hash_equals($old['draft_revision'], $revision) || !unlink($this->filename($path))) {
				throw new \RuntimeException('Draft revision conflict.');
			}

			return $this->read($path);
		});
	}

	/**
	 * @param string $path
	 * @param string $revision
	 *
	 * @return array<string, mixed>
	 */
	public function publish(string $path, string $revision): array {
		return $this->locked(function() use ($path, $revision): array {
			$this->live->read($path);
			$old = $this->record($path);
			if (!$old || !hash_equals($old['draft_revision'], $revision)) {
				throw new \RuntimeException('Draft revision conflict.');
			}

			// Live save locks and checks base revision again; invalid Twig/JSON/SCSS
			// or concurrent edits leave the current published source unchanged.
			$this->live->save($path, $old['source'], $old['base']);
			if (!unlink($this->filename($path))) {
				throw new \RuntimeException('Published, but draft cleanup failed.');
			}

			return $this->read($path);
		});
	}
}
