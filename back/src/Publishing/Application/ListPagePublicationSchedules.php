<?php

declare(strict_types=1);

namespace Cms\Publishing\Application;

use Cms\Publishing\Domain\PublicationSchedule;
use Cms\Publishing\Domain\PublicationScheduleRepository;
use Cms\Publishing\Domain\PublicationScheduleStatus;
use Cms\Publishing\Domain\PublicationTarget;

final readonly class ListPagePublicationSchedules
{
    public function __construct(private PublicationScheduleRepository $schedules)
    {
    }

    /** @return array{items: list<array<string, int|string|null>>, hasMore: bool} */
    public function __invoke(?PublicationScheduleStatus $status, int $limit, int $offset): array
    {
        $schedules = $this->schedules->list(PublicationTarget::Page, $status, $limit + 1, $offset);

        return [
            'items' => array_map(
                static fn (PublicationSchedule $schedule): array => PublicationScheduleView::fromSchedule($schedule)->toArray(),
                array_slice($schedules, 0, $limit),
            ),
            'hasMore' => count($schedules) > $limit,
        ];
    }
}
