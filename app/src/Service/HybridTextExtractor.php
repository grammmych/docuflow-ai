<?php

declare(strict_types=1);

namespace App\Service;

use App\Contract\TextExtractorInterface;
use App\Contract\PageTextExtractorInterface;
use App\Contract\PageOcrInterface;

final class HybridTextExtractor implements TextExtractorInterface
{
    public function __construct(
        private readonly PageTextExtractorInterface $pdfTextExtractor,
        private readonly PageOcrInterface $ocrTextExtractor,
        private readonly TextQualityChecker $textQualityChecker,
    ) {}

    public function extract(string $filePath): string
    {
        $pages = $this->pdfTextExtractor->extractPages($filePath);

        foreach ($pages as $pageNumber => $text) {
            if ($this->textQualityChecker->isSufficient($text)) {
                continue;
            }

            $ocrText = $this->ocrTextExtractor->extractPage(
                $filePath,
                $pageNumber
            );

            $pages[$pageNumber] = $this->selectText($text, $ocrText);
        }

        return implode("\n\n", $pages);
    }

    private function selectText(
        string $pdfText,
        string $ocrText
    ): string {
        if (!mb_check_encoding($pdfText, 'UTF-8') || trim($pdfText) === '') {
            return $ocrText;
        }

        if ($this->textQualityChecker->isSufficient($ocrText)) {
            return $ocrText;
        }

        return $pdfText;
    }
}
