<?php

declare(strict_types=1);

namespace Contenir\Extension\Seo\Tests\Unit\Inspect;

use Contenir\Extension\Seo\Inspect\Miss;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
final class MissTest extends TestCase
{
    /**
     * @return array<string, array{array<array-key, mixed>}>
     */
    public static function unreadableProvider(): array
    {
        return [
            'nothing'              => [[]],
            'no count'             => [['at' => 1]],
            'no time'              => [['count' => 1]],
            'a time not a number'  => [['at' => '1', 'count' => 1]],
            'a count of none'      => [['at' => 1, 'count' => 0]],
            'a count not a number' => [['at' => 1, 'count' => '2']],
        ];
    }

    /**
     * @return array<string, array{positive-int, int, bool}>
     */
    public static function waitProvider(): array
    {
        return [
            'a first miss, just now'           => [1, 0, true],
            'a first miss, just under an hour' => [1, 3_599, true],
            'a first miss, an hour on'         => [1, 3_600, false],
            'a second miss, an hour on'        => [2, 3_600, true],
            'a second miss, six hours on'      => [2, 21_600, false],
            'a third miss, six hours on'       => [3, 21_600, true],
            'a third miss, a day on'           => [3, 86_400, false],
            'a tenth miss, just under a day'   => [10, 86_399, true],
            'a tenth miss, a day on'           => [10, 86_400, false],
        ];
    }

    #[Test]
    public function aMissCountsAnotherInARow(): void
    {
        static::assertEquals(new Miss(500, 3), (new Miss(100, 2))->again(500));
    }

    #[Test]
    public function aMissIsReadBackAsItWasKept(): void
    {
        static::assertEquals(new Miss(100, 2), Miss::fromStored(['at' => 100, 'count' => 2]));
    }

    /**
     * @param array<array-key, mixed> $entry
     */
    #[Test]
    #[DataProvider('unreadableProvider')]
    public function anEntryOfAnotherShapeIsNotRead(array $entry): void
    {
        static::assertNull(Miss::fromStored($entry));
    }

    /**
     * @param positive-int $count
     */
    #[Test]
    #[DataProvider('waitProvider')]
    public function aRecordWaitsLongerAfterEachMissInARow(int $count, int $elapsed, bool $waiting): void
    {
        static::assertSame($waiting, (new Miss(1_000, $count))->isWaiting(1_000 + $elapsed));
    }
}
