<?php

declare(strict_types=1);

namespace herbie;

use Symfony\Component\Finder\Finder;

class YamlDataRepository implements DataRepositoryInterface
{
    /** @var string[] */
    protected array $extensions;

    /** @var null|array<string, string> basename (lowercase) => pathname */
    private ?array $paths = null;

    /** @var array<string, array<string, mixed>> */
    private array $parsed = [];

    /**
     * YamlDataRepository constructor.
     * @throws SystemException
     */
    #[\Override]
    public function __construct(protected string $path)
    {
        if (!is_dir($this->path)) {
            throw SystemException::directoryNotExist($this->path);
        }
        if (!is_readable($this->path)) {
            throw SystemException::directoryNotReadable($this->path);
        }
        $this->extensions = ['yml', 'yaml'];
    }

    #[\Override]
    /** @return array<string, mixed> */
    public function load(string $name): array
    {
        $key = strtolower($name);
        if (array_key_exists($key, $this->parsed)) {
            return $this->parsed[$key];
        }
        $paths = $this->scanPaths();
        if (!isset($paths[$key])) {
            return [];
        }
        return $this->parsed[$key] = $this->parseData((string)file_get_contents($paths[$key]));
    }

    /** @return array<string, string> basename (lowercase) => pathname */
    protected function scanPaths(): array
    {
        if ($this->paths === null) {
            $this->paths = [];
            foreach ($this->getFinder() as $file) {
                $basename = $file->getBasename('.' . $file->getExtension()); // kind of weird
                $this->paths[strtolower($basename)] = $file->getPathname();
            }
        }
        return $this->paths;
    }

    /** @return array<string, string> */
    protected function scanDir(): array
    {
        $files = [];
        foreach ($this->scanPaths() as $basename => $path) {
            $files[$basename] = (string)file_get_contents($path);
        }
        return $files;
    }

    /** @return array<mixed, mixed> */
    protected function parseData(string $contents): array
    {
        return Yaml::parse($contents);
    }

    #[\Override]
    /** @return array<string, mixed> */
    public function loadAll(): array
    {
        $data = [];
        foreach (array_keys($this->scanPaths()) as $basename) {
            $data[$basename] = $this->load($basename);
        }
        return $data;
    }

    protected function getFinder(): Finder
    {
        $patterns = $this->getPatterns();
        return (new Finder())->files()->name($patterns)->in($this->path)->sortByName();
    }

    /** @return string[] */
    protected function getPatterns(): array
    {
        return array_map(fn(string $extension): string => '*.' . $extension, $this->extensions);
    }
}
