<?php

declare(strict_types=1);

namespace Contenir\Extension\Seo\Tests\Unit\Inspect;

use Contenir\Extension\Seo\Inspect\InspectionMisses;
use Contenir\Extension\Seo\Inspect\Miss;
use Contenir\Extension\Seo\Tests\Trait\TempDirectoryTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function file_put_contents;
use function mkdir;

#[Group('unit')]
final class InspectionMissesTest extends TestCase
{
    use TempDirectoryTrait;

    #[Test]
    public function aFileThatIsNotJsonHoldsNoMisses(): void
    {
        $this->makeCacheFolder();
        file_put_contents($this->directory . InspectionMisses::FILE, data: 'not json');

        static::assertSame([], InspectionMisses::at($this->directory)->load());
    }

    #[Test]
    public function anEntryOfAnotherShapeIsDropped(): void
    {
        $this->makeCacheFolder();
        file_put_contents(
            $this->directory . InspectionMisses::FILE,
            data: '{"projects:1":{"at":100,"count":2},"projects:2":"x","projects:3":{"at":"1"}}',
        );

        static::assertEquals(['projects:1' => new Miss(100, 2)], InspectionMisses::at($this->directory)->load());
    }

    #[Test]
    public function missesAreReadBackAsTheyWereKept(): void
    {
        $this->makeCacheFolder();
        $misses = InspectionMisses::at($this->directory);
        $misses->save(['projects:1' => new Miss(100, 2)]);

        static::assertEquals(['projects:1' => new Miss(100, 2)], $misses->load());
    }

    #[Test]
    public function nothingIsKeptWithoutTheCacheFolder(): void
    {
        $misses = InspectionMisses::at($this->directory);
        $misses->save(['projects:1' => new Miss(100)]);

        static::assertSame([], $misses->load());
    }

    protected function setUp(): void
    {
        $this->makeTempDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    private function makeCacheFolder(): void
    {
        mkdir("{$this->directory}/data/cache", recursive: true);
    }
}
