<?php

declare(strict_types=1);

namespace Cms\Tests\Publishing;

use Cms\Publishing\Domain\PublicationSchedule;
use Cms\Publishing\Domain\PublicationScheduleRepository;
use Cms\Publishing\Domain\PublicationScheduleStatus;
use Cms\Publishing\Domain\PublicationTarget;

final class InMemoryPublicationScheduleRepository implements PublicationScheduleRepository
{
    /** @var array<string, PublicationSchedule> */
    private array $items = [];

    public function save(PublicationSchedule $schedule): void
    {
        $this->items[$this->key($schedule->target, $schedule->targetId)] = $schedule;
    }

    public function transitionPending(PublicationSchedule $pending, PublicationSchedule $transition): bool
    {
        $current = $this->find($pending->target, $pending->targetId);
        if ($current?->status !== PublicationScheduleStatus::Pending || $current->id !== $pending->id || $current->updatedAt != $pending->updatedAt) {
            return false;
        }

        $this->save($transition);

        return true;
    }

    public function find(PublicationTarget $target, string $targetId): ?PublicationSchedule
    {
        return $this->items[$this->key($target, $targetId)] ?? null;
    }

    public function list(PublicationTarget $target, ?PublicationScheduleStatus $status, int $limit, int $offset): array
    {
        $matching = array_values(array_filter(
            $this->items,
            static fn (PublicationSchedule $schedule): bool => $schedule->target === $target
                && ($status === null || $schedule->status === $status),
        ));
        usort($matching, static fn (PublicationSchedule $left, PublicationSchedule $right): int =>
            ($left->scheduledAt <=> $right->scheduledAt) ?: ($left->id <=> $right->id),
        );

        return array_slice($matching, $offset, $limit);
    }

    public function due(\DateTimeImmutable $now, int $limit): array
    {
        $due = array_values(array_filter(
            $this->items,
            static fn (PublicationSchedule $schedule): bool => $schedule->status === PublicationScheduleStatus::Pending && $schedule->scheduledAt <= $now,
        ));
        usort($due, static fn (PublicationSchedule $left, PublicationSchedule $right): int => $left->scheduledAt <=> $right->scheduledAt);

        return array_slice($due, 0, $limit);
    }

    private function key(PublicationTarget $target, string $targetId): string
    {
        return $target->value . ':' . $targetId;
    }
}
