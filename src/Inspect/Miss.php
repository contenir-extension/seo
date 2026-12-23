<?php

declare(strict_types=1);

namespace Contenir\Extension\Seo\Inspect;

use function is_int;

/**
 * A record the site gave no answer for, kept so that the background check leaves it alone for a while.
 *
 * The wait grows with each miss in a row, since a site that lacks the endpoint, or is failing for a record, gives the
 * same answer next time. An answer clears it.
 */
final readonly class Miss
{
    /** Seconds to leave a record alone after its first miss. */
    public const int FIRST_WAIT = 3_600;

    /** Seconds to leave a record alone after its second miss. */
    public const int SECOND_WAIT = 21_600;

    /** Seconds to leave a record alone after its third miss and any later one. */
    public const int LONGEST_WAIT = 86_400;

    /**
     * @param int $at When the site last gave no answer, as a Unix timestamp
     * @param positive-int $count How many times in a row
     */
    public function __construct(
        public int $at,
        public int $count = 1,
    ) {}

    /**
     * An entry as the store keeps it, or null for one of another shape.
     *
     * @param array<array-key, mixed> $entry
     */
    public static function fromStored(array $entry): ?self
    {
        return is_int($entry['at'] ?? null) && is_int($entry['count'] ?? null) && $entry['count'] > 0
            ? new self($entry['at'], $entry['count'])
            : null;
    }

    public function again(int $at): self
    {
        return new self($at, $this->count + 1);
    }

    public function isWaiting(int $now): bool
    {
        $wait = match ($this->count) {
            1       => self::FIRST_WAIT,
            2       => self::SECOND_WAIT,
            default => self::LONGEST_WAIT,
        };

        return ($now - $this->at) < $wait;
    }
}
