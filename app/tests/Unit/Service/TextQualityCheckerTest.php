<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\TextQualityChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class TextQualityCheckerTest extends TestCase
{
    #[DataProvider('textProvider')]
    #[TestDox('$_dataName')]
    public function testIsSufficient(string $text, bool $expected): void
    {
        $checker = new TextQualityChecker();

        $result = $checker->isSufficient($text);

        self::assertSame($expected, $result);
    }

    public static function textProvider(): array
    {
        return [
            // Basic text validation
            'Empty text is insufficient' => [
                '',
                false,
            ],
            'Whitespace-only text is insufficient' => [
                " \t\n\r ",
                false,
            ],
            'Page number is insufficient' => [
                '123',
                false,
            ],
            'Short footer is insufficient' => [
                'Page 1 of 10',
                false,
            ],
            'Short watermark is insufficient' => [
                'CONFIDENTIAL',
                false,
            ],
            'Punctuation-only text is insufficient' => [
                str_repeat('!@#$%', 20),
                false,
            ],
            'Valid Ukrainian text is sufficient' => [
                'Це приклад українського тексту для перевірки якості розпізнавання документа.',
                true,
            ],
            'Valid English text is sufficient' => [
                'This is a sample document containing enough readable English text.',
                true,
            ],
            'Invalid UTF-8 text is insufficient' => [
                str_repeat('A', 50) . "\xFF",
                false,
            ],

            // Alphanumeric count
            '29 letters are insufficient' => [
                str_repeat('A', 29),
                false,
            ],
            '30 letters are sufficient' => [
                str_repeat('A', 30),
                true,
            ],
            '31 letters are sufficient' => [
                str_repeat('A', 31),
                true,
            ],
            '30 digits are sufficient' => [
                str_repeat('1', 30),
                true,
            ],
            'Letters and digits are counted together' => [
                str_repeat('A', 15) . str_repeat('1', 15),
                true,
            ],
            '29 Ukrainian letters are insufficient' => [
                str_repeat('Я', 29),
                false,
            ],
            '30 Ukrainian letters are sufficient' => [
                str_repeat('Я', 30),
                true,
            ],

            // Alphanumeric ratio
            '49% alphanumeric ratio is insufficient' => [
                str_repeat('A', 49) . str_repeat('!', 51),
                false,
            ],
            '50% alphanumeric ratio is sufficient' => [
                str_repeat('A', 50) . str_repeat('!', 50),
                true,
            ],
            '51% alphanumeric ratio is sufficient' => [
                str_repeat('A', 51) . str_repeat('!', 49),
                true,
            ],
            'Whitespace is excluded from alphanumeric ratio' => [
                str_repeat('A', 30)
                    . str_repeat('!', 30)
                    . str_repeat(" \t\n", 20),
                true,
            ],

            // Replacement character ratio
            '4% replacement ratio is sufficient' => [
                str_repeat('A', 96) . str_repeat("\u{FFFD}", 4),
                true,
            ],
            '5% replacement ratio is sufficient' => [
                str_repeat('A', 95) . str_repeat("\u{FFFD}", 5),
                true,
            ],
            '6% replacement ratio is insufficient' => [
                str_repeat('A', 94) . str_repeat("\u{FFFD}", 6),
                false,
            ],
        ];
    }
}
