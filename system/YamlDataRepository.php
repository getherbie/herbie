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

    /** @var null|array<string, string> basename (lowercase) => basename (original casing) */
    private ?array $names = null;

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
            return $this->parsed[$key] = [];
        }
        return $this->parsed[$key] = $this->parseData((string)file_get_contents($paths[$key]));
    }

    /** @return array<string, string> basename (lowercase) => pathname */
    protected function scanPaths(): array
    {
        if ($this->paths === null) {
            $this->paths = [];
            $this->names = [];
            foreach ($this->getFinder() as $file) {
                $basename = $file->getBasename('.' . $file->getExtension()); // kind of weird
                $key = strtolower($basename);
                $this->paths[$key] = $file->getPathname();
                $this->names[$key] = $basename;
            }
        }
        return $this->paths;
    }

    /** @return array<string, string> basename (lowercase) => basename (original casing) */
    protected function scanNames(): array
    {
        $this->scanPaths();
        return $this->names ?? [];
    }

    /**
     * @deprecated Use load() or loadAll() instead. Kept for compatibility;
     *             reads every data file eagerly, unlike the lazy load path.
     * @return array<string, string>
     */
    protected function scanDir(): array
    {
        $files = [];
        $paths = $this->scanPaths();
        foreach ($this->scanNames() as $key => $basename) {
            $files[$basename] = (string)file_get_contents($paths[$key]);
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
        foreach ($this->scanNames() as $key => $basename) {
            $data[$basename] = $this->load($key);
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
