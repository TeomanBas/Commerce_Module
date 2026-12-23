<?php
namespace Opencart\System\Library;

/** Includes and inheritance resolve only through the workspace's approved source names. */
final class CommerceWorkspaceLoader implements \Twig\Loader\LoaderInterface {
	public function __construct(private CommerceWorkspace $workspace, private string $path, private string $source) {
	}

	private function resolve(string $name): ?string {
		if (!str_starts_with($name, 'templates/')) {
			$name = 'templates/' . $name;
		}

		if (!preg_match('~^templates/([a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.twig$~D', $name)) {
			return null;
		}

		return $name === $this->path ? $this->source : $this->workspace->source($name);
	}

	public function getSourceContext(string $name): \Twig\Source {
		$source = $this->resolve($name);

		if ($source === null) {
			throw new \Twig\Error\LoaderError('Unknown theme template.');
		}

		return new \Twig\Source($source, $name);
	}

	public function getCacheKey(string $name): string {
		return $name . ':' . hash('sha256', $this->getSourceContext($name)->getCode());
	}

	public function isFresh(string $name, int $time): bool {
		return false;
	}

	public function exists(string $name): bool {
		return $this->resolve($name) !== null;
	}
}
