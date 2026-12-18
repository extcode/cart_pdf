<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Unit\Domain\Model\Dto;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Domain\Model\Dto\PdfFont;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(PdfFont::class)]
final class PdfFontTest extends UnitTestCase
{
    #[Test]
    public function createFromSettingsUsesDefaultsWithoutSettings(): void
    {
        $font = PdfFont::createFromSettings([]);

        self::assertSame(PdfFont::DEFAULT_FAMILY, $font->family);
        self::assertSame('', $font->style);
        self::assertSame(PdfFont::DEFAULT_SIZE, $font->size);
        self::assertSame('', $font->path);
    }

    /**
     * tc-lib-pdf-font names the files of a font in lowercase and appends the
     * style in lowercase, e.g. helveticab.json.
     */
    #[Test]
    public function createFromSettingsNormalizesFamilyAndStyle(): void
    {
        $font = PdfFont::createFromSettings([
            'font' => 'Helvetica',
            'fontStyle' => 'bi',
            'fontSize' => '10',
        ]);

        self::assertSame('helvetica', $font->family);
        self::assertSame('BI', $font->style);
        self::assertSame(10.0, $font->size);
    }

    public static function invalidFontSizeDataProvider(): \Generator
    {
        yield 'empty' => [''];
        yield 'zero' => ['0'];
        yield 'not numeric' => ['large'];
    }

    #[Test]
    #[DataProvider('invalidFontSizeDataProvider')]
    public function createFromSettingsUsesDefaultSizeForInvalidSize(string $fontSize): void
    {
        self::assertSame(PdfFont::DEFAULT_SIZE, PdfFont::createFromSettings(['fontSize' => $fontSize])->size);
    }
}
