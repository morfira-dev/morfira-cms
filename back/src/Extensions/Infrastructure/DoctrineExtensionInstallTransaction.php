<?php

declare(strict_types=1);

namespace Cms\Extensions\Infrastructure;

use Cms\Extensions\Application\ExtensionInstallTransaction;
use Doctrine\DBAL\Connection;

final readonly class DoctrineExtensionInstallTransaction implements ExtensionInstallTransaction
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(callable $operation): mixed
    {
        return $this->connection->transactional(static fn (): mixed => $operation());
    }
}
