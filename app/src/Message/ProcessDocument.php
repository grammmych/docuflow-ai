<?php

declare(strict_types=1);

namespace App\Message;

final readonly class ProcessDocument
{
    public function __construct(public string $documentUuid) {
    }
}