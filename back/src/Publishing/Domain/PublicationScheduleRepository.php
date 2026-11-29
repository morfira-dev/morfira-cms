<?php

declare(strict_types=1);

namespace Cms\Publishing\Domain;

interface PublicationScheduleRepository
{
    public function save(PublicationSchedule $schedule): void;

    public function transitionPending(PublicationSchedule $pending, PublicationSchedule $transition): bool;

    public function find(PublicationTarget $target, string $targetId): ?PublicationSchedule;

    /** @return list<PublicationSchedule> */
    public function list(PublicationTarget $target, ?PublicationScheduleStatus $status, int $limit, int $offset): array;

    /** @return list<PublicationSchedule> */
    public function due(\DateTimeImmutable $now, int $limit): array;
}
