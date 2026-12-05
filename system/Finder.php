<?php

declare(strict_types=1);

namespace herbie;

final class Finder
{
    /** @var string[]  */
    private readonly array $extensions;
    private readonly string $path;

    /** @var null|array<int, \Symfony\Component\Finder\SplFileInfo> */
    private ?array $fileList = null;

    public function __construct(array $options = [])
    {
        $this->extensions = $options['extensions'] ?? [];
        $this->path = $options['path'] ?? '';
    }

    public function pageFiles(): \Symfony\Component\Finder\Finder
    {
        $finder = (new \Symfony\Component\Finder\Finder())
            ->files()
            ->in($this->path)
            ->notPath('#(^|/)_.+(/|$)#'); // ignore underscore files and folders

        $patterns = $this->getPatterns($this->extensions);
        if ($patterns === []) {
            // without extensions no file is a page, a name filter with an empty
            // list would not filter at all
            return $finder->name('#.^#');
        }

        return $finder->name($patterns)->sortByName(true);
    }

    /**
     * The page files as a list, collected once per Finder instance.
     * Avoids repeated directory traversals within the same request.
     *
     * @return array<int, \Symfony\Component\Finder\SplFileInfo>
     */
    public function pageFileList(): array
    {
        if ($this->fileList === null) {
            $this->fileList = array_values(iterator_to_array($this->pageFiles()));
        }
        return $this->fileList;
    }

    /**
     * Most recent modification time across all page files.
     */
    public function pagesModified(): int
    {
        clearstatcache(true);
        $modified = 0;
        foreach ($this->pageFileList() as $file) {
            $modified = max($modified, $file->getMTime());
        }
        return $modified;
    }

    protected function getPatterns(array $extensions): array
    {
        return array_map(fn(string $extension): string => '*.' . $extension, $extensions);
    }
}
