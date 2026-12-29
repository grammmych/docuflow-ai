<?php

declare(strict_types=1);

namespace App\Service;

use Smalot\PdfParser\Parser;
use App\Contract\TextExtractorInterface;
use App\Contract\PageTextExtractorInterface;

final class PdfTextExtractor implements TextExtractorInterface, PageTextExtractorInterface
{
    public function __construct(
        private readonly Parser $parser
    ) {}

    public function extract(string $filePath): string
    {
        $pdf = $this->parser->parseFile($filePath);
        return trim($pdf->getText());
    }

    /**
     * @return array<int, string>
     */
    public function extractPages(string $filePath): array
    {
        $pdf = $this->parser->parseFile($filePath);

        $pages = [];

        $pageNumber = 1;

        foreach ($pdf->getPages() as $page) {
            $pages[$pageNumber++] = trim($page->getText());
        }

        return $pages;
    }
}
