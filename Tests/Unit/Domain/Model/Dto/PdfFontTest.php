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
        self::assertSame(PdfFont::DEFAULT_SIZE, $font->size);
        self::assertSame('', $font->path);
    }

    /**
     * tc-lib-pdf-font names the files of a font in lowercase, e.g.
     * helvetica.json.
     */
    #[Test]
    public function createFromSettingsNormalizesTheFamily(): void
    {
        $font = PdfFont::createFromSettings([
            'font' => 'Helvetica',
            'fontSize' => '10',
        ]);

        self::assertSame('helvetica', $font->family);
        self::assertSame(10.0, $font->size);
    }

    #[Test]
    public function findFileReturnsTheFileOfTheStyleInThePath(): void
    {
        $font = new PdfFont('Helvetica', 10.0, dirname(__DIR__, 5) . '/.Build/vendor/tecnickcom/tc-lib-pdf-font/target/fonts/core/');

        self::assertStringEndsWith('/core/helvetica.json', $font->findFile());
        self::assertStringEndsWith('/core/helveticabi.json', $font->findFile('bi'));
        self::assertSame('', (new PdfFont('missingfont', 10.0, $font->path))->findFile());
        self::assertSame('', (new PdfFont())->findFile(), 'Without path');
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
