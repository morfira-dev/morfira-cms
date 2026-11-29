<?php

declare(strict_types=1);

namespace Cms\Publishing\Presentation\Http;

final class PublicationScheduleDate
{
    public static function parse(string $value): \DateTimeImmutable
    {
        if (preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12][0-9]|3[01])T(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]+)?(?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])\z/i', $value) !== 1) {
            throw new \InvalidArgumentException('scheduledAt must be an RFC 3339 date-time with a timezone.');
        }

        $date = new \DateTimeImmutable($value);
        if (\DateTimeImmutable::getLastErrors() !== false) {
            throw new \InvalidArgumentException('scheduledAt must be a valid calendar date and time.');
        }

        return $date->setTimezone(new \DateTimeZone('UTC'));
    }
}
