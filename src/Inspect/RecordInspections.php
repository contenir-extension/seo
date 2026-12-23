<?php

declare(strict_types=1);

namespace Contenir\Extension\Seo\Inspect;

use Contenir\Extension\Api\Context\ExtensionContextInterface;
use Contenir\Extension\Api\Exception\RowsRefusedException;
use Contenir\Extension\Api\Record\RecordRow;
use Contenir\Extension\Seo\Report\SectionRows;
use Contenir\Extension\Seo\Section\SeoBlocks;
use Psr\Container\ContainerExceptionInterface;

use function array_merge;

/**
 * Asks the site about the records whose answer is missing, out of date (their
 * columns or the rendering state changed) or a day old, or on request any older than
 * the given age, for up to a number of seconds at a time, since it renders a page for each
 * and a site that's down takes its whole timeout to say so.
 *
 * A record the site gives no answer for is left alone for a while (Miss), so a site without the endpoint, or one that
 * fails for a record, isn't asked about it every run. A check an editor asks for tries those again.
 */
final readonly class RecordInspections
{
    /** How long an answer stands, since a page can change without its record's columns. */
    public const int MAX_AGE = 86_400;

    /** How recent an answer is left alone when the editor asks for a fresh check, so a long site finishes over a few presses. */
    public const int RECENT = 300;

    public function __construct(
        private ExtensionContextInterface $context,
    ) {}

    /**
     * As refresh(), after forgetting which records the site gave no answer for, so an editor's check asks them again.
     *
     * @throws ContainerExceptionInterface When the host's service can't be reached.
     * @throws RowsRefusedException When a section's columns can't be read.
     */
    public function recheck(int $seconds, int $maxAge = self::MAX_AGE): Refreshed
    {
        InspectionMisses::at($this->context->sitePath())->save([]);

        return $this->refresh($seconds, $maxAge);
    }

    /**
     * @throws ContainerExceptionInterface When the host's service can't be reached.
     * @throws RowsRefusedException When a section's columns can't be read.
     */
    public function refresh(int $seconds, int $maxAge = self::MAX_AGE): Refreshed
    {
        $store      = InspectionStore::at($this->context->sitePath());
        $missStore  = InspectionMisses::at($this->context->sitePath());
        $kept       = $store->load();
        $misses     = $missStore->load();
        $started    = $this->now();
        $state      = RenderingState::of($this->context);
        $checked    = 0;
        $unanswered = 0;
        foreach ($this->rows() as $row) {
            $key = InspectionStore::key($row->record);
            if (! $this->needsAsking($row, $kept[$key] ?? null, $state, $maxAge)) {
                continue;
            }

            if (($misses[$key] ?? null)?->isWaiting($this->now())) {
                continue;
            }

            if (($this->now() - $started) >= $seconds) {
                $store->save($kept);
                $missStore->save($misses);

                return new Refreshed($checked, $unanswered, finished: false);
            }

            $head = (new SiteInspector($this->context))->head($row->record);
            if (null === $head) {
                ++$unanswered;
                $misses[$key] = ($misses[$key] ?? null)?->again($this->now()) ?? new Miss($this->now());
                continue;
            }

            unset($misses[$key]);

            $kept[$key] = Inspection::of(
                $row,
                $head,
                $this->now(),
                $state,
                (new ShareImageFile($this->context->sitePath()))->size($head->image),
            );
            ++$checked;
        }

        $store->save($kept);
        $missStore->save($misses);

        return new Refreshed($checked, $unanswered, finished: true);
    }

    private function needsAsking(RecordRow $row, ?Inspection $kept, string $state, int $maxAge): bool
    {
        if (null === $this->context->urls()->url($row->record)) {
            return false;
        }

        if (null === $kept || ! $kept->isCurrent($row, $state)) {
            return true;
        }

        return ($this->now() - $kept->at) >= $maxAge;
    }

    private function now(): int
    {
        return $this->context->clock()->now()->getTimestamp();
    }

    /**
     * Every published record of the sections with pages of their own.
     *
     * @return list<RecordRow>
     *
     * @throws RowsRefusedException
     */
    private function rows(): array
    {
        $rows  = new SectionRows($this->context->sections());
        $found = [];
        foreach (SeoBlocks::of($this->context)->all() as $block) {
            $found[] = $block->linkable ? $rows->of($block) : [];
        }

        return array_merge([], ...$found);
    }
}
