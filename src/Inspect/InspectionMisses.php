<?php

declare(strict_types=1);

namespace Contenir\Extension\Seo\Inspect;

use function array_filter;
use function array_map;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function rename;
use function sprintf;
use function uniqid;

/**
 * The records the site gave no answer for, kept in a file beside the answers (InspectionStore). It is only a cache:
 * without its folder nothing is kept, and an entry of another shape is dropped.
 */
final readonly class InspectionMisses
{
    public const string FILE = '/data/cache/contenir-seo-inspection-misses.json';

    public function __construct(
        private string $file,
    ) {}

    public static function at(string $sitePath): self
    {
        return new self($sitePath . self::FILE);
    }

    /**
     * @return array<string, Miss> By InspectionStore::key()
     */
    public function load(): array
    {
        /** @var mixed $values */
        $values = is_file($this->file) ? json_decode((string) file_get_contents($this->file), associative: true) : null;

        /** @var array<string, Miss> */
        return array_filter(array_map(
            static fn(mixed $entry): ?Miss => is_array($entry) ? Miss::fromStored($entry) : null,
            is_array($values) ? $values : [],
        ));
    }

    /**
     * Writes through a temporary file, so a request never reads half of one.
     *
     * @param array<string, Miss> $misses
     */
    public function save(array $misses): void
    {
        if (! is_dir(dirname($this->file))) {
            return;
        }

        $temporary = sprintf('%s.%s.tmp', $this->file, uniqid());
        if (false !== file_put_contents($temporary, (string) json_encode($misses))) {
            rename($temporary, $this->file);
        }
    }
}
