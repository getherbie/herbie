<?php

declare(strict_types=1);

namespace herbie;

interface PageWriterInterface
{
    /**
     * Creates a page and returns its aliased id, e.g. "@page/1-about/2-team.md".
     *
     * @param string $parent Slash separated parent segments, empty for the page root.
     * @param string $filename File name including extension, e.g. "team.md".
     * @param array<string, mixed> $data Front matter data. Parseable `created`/`modified`
     *                                    values override the automatic timestamps.
     */
    public function create(string $parent, string $filename, array $data, string $content = ''): string;

    /**
     * Reads front matter and segments of a page.
     *
     * @return array{data: array<string, mixed>, segments: array<string, string>}|null
     */
    public function read(string $id): ?array;

    /**
     * Updates front matter and segments of a page.
     *
     * @param array<string, mixed> $data Parseable `created`/`modified` values override the
     *                                    defaults: `created` is otherwise preserved (or
     *                                    backfilled from the file time), `modified` is
     *                                    otherwise stamped with the current time.
     *                                    An update without content changes is a no-op
     *                                    and leaves the file untouched.
     * @param array<string, string> $segments
     */
    public function update(string $id, array $data, array $segments, bool $replace = false): void;

    /**
     * Moves or renames a page and returns its new aliased id.
     *
     * @param string $parent Slash separated parent segments, empty for the page root.
     * @param string $filename File name including extension.
     */
    public function move(string $id, string $parent, string $filename): string;

    public function delete(string $id): void;
}
