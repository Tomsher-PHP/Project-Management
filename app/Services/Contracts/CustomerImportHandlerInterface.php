<?php

namespace App\Services\Contracts;

interface CustomerImportHandlerInterface
{
    /**
     * Process the queued customer import for this module.
     */
    public function process(string $importId): void;
}
