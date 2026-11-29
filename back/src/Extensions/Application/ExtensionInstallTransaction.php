<?php

declare(strict_types=1);

namespace Cms\Extensions\Application;

interface ExtensionInstallTransaction
{
    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function run(callable $operation): mixed;
}
