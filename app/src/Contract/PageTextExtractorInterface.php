<?php

declare(strict_types=1);

namespace App\Contract;

interface PageTextExtractorInterface
{
    /**
     * @return array<int, string> Page numbers starting from 1
     */
    public function extractPages(string $filePath): array;
}