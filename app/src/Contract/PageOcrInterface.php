<?php

declare(strict_types=1);

namespace App\Contract;

interface PageOcrInterface
{
    public function extractPage(
        string $filePath,
        int $page
    ): string;
}