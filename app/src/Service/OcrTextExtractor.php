<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Process\Process;
use App\Contract\TextExtractorInterface;
use App\Contract\PageOcrInterface;

final class OcrTextExtractor implements TextExtractorInterface, PageOcrInterface
{
    public function extract(string $filePath): string
    {
        $pageCount = $this->getPageCount($filePath);
        $directory = $this->createTemporaryDirectory();
        $pages = [];

        try {
            for ($page = 1; $page <= $pageCount; $page++) {
                $pages[] = $this->processPage(
                    $filePath,
                    $directory,
                    $page
                );
            }

            return implode("\n\n", $pages);
        } finally {
            rmdir($directory);
        }
    }

    public function extractPage(
        string $filePath,
        int $page
    ): string {
        if ($page < 1) {
            throw new \InvalidArgumentException(
                'Page number must be greater than zero.'
            );
        }

        $directory = $this->createTemporaryDirectory();

        try {
            return $this->processPage(
                $filePath,
                $directory,
                $page
            );
        } finally {
            rmdir($directory);
        }
    }

    private function convertPageToImage(
        string $filePath,
        string $outputPrefix,
        int $page
    ): void {
        $process = new Process([
            'pdftoppm',
            '-f', (string) $page,
            '-singlefile',
            '-r', '300',
            '-png',
            $filePath,
            $outputPrefix,
        ]);

        $process->setTimeout(60);
        $process->mustRun();
    }

    private function createTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'docuflow_ocr_'
            . bin2hex(random_bytes(16));

        if (!mkdir($directory, 0700)) {
            throw new \RuntimeException(
                'Failed to create temporary OCR directory.'
            );
        }

        return $directory;
    }

    private function recognizeText(string $imagePath): string
    {
        $process = new Process([
            'tesseract',
            $imagePath,
            'stdout',
            '-l',
            'ukr+eng',
        ]);

        $process->setTimeout(120);
        $process->mustRun();

        return trim($process->getOutput());
    }

    private function getPageCount(string $filePath): int
    {
        $process = new Process([
            'pdfinfo',
            $filePath,
        ]);

        $process->setTimeout(30);
        $process->mustRun();

        $output = $process->getOutput();

        if (preg_match('/^Pages:\h+(\d+)\h*$/m', $output, $matches) !== 1) {
            throw new \RuntimeException(
                'Unable to determine PDF page count.'
            );
        }

        $pageCount = (int) $matches[1];

        if ($pageCount < 1) {
            throw new \RuntimeException(
                'Invalid PDF page count.'
            );
        }

        return $pageCount;
    }

    private function processPage(
        string $filePath,
        string $directory,
        int $page
    ): string {
        $outputPrefix = $directory . '/page_' . $page;
        $imagePath = $outputPrefix . '.png';

        try {
            $this->convertPageToImage(
                $filePath,
                $outputPrefix,
                $page
            );

            if (!is_file($imagePath)) {
                throw new \RuntimeException(
                    sprintf('Failed to generate image for page %d.', $page)
                );
            }

            return $this->recognizeText($imagePath);
        } finally {
            if (is_file($imagePath)) {
                unlink($imagePath);
            }
        }
    }
}