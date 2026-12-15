<?php

namespace App\Service;

use Smalot\PdfParser\Parser;

class PdfTextExtractor
{
    public function __construct(
        private readonly Parser $parser
    ) {}

    public function extract(string $filePath): string
    {
        $pdf = $this->parser->parseFile($filePath);
        return trim($pdf->getText());
    }
}