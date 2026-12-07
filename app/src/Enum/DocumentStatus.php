<?php

declare(strict_types=1);

namespace App\Enum;

enum DocumentStatus: string
{
    case UPLOADED = 'uploaded';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
}