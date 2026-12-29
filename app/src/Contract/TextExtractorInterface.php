<?php

declare(strict_types=1);

namespace App\Contract;

interface TextExtractorInterface
{
    public function extract(string $filePath): string;
}