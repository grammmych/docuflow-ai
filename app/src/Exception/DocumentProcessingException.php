<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final class DocumentProcessingException extends RuntimeException
{
    public function __construct(
        public readonly Uuid $processingToken,
        Throwable $previous
    ) {
        parent::__construct(
            message: 'Document processing failed',
            previous: $previous
        );
    }
}