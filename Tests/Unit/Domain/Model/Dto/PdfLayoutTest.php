<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Unit\Domain\Model\Dto;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Domain\Model\Dto\PdfLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(PdfLayout::class)]
final class PdfLayoutTest extends UnitTestCase
{
    #[Test]
    public function createFromSettingsUsesDefaultsWithoutSettings(): void
    {
        $layout = PdfLayout::createFromSettings([]);

        self::assertSame(PdfLayout::DEFAULT_LINE_HEIGHT, $layout->lineHeight);
        self::assertSame(PdfLayout::DEFAULT_LINE_WIDTH, $layout->lineWidth);
        self::assertSame(PdfLayout::DEFAULT_CELL_PADDING, $layout->cellPadding);
        self::assertSame('', $layout->css);
        self::assertSame(PdfLayout::DEFAULT_DRAW_COLOR, $layout->drawColor);
    }

    #[Test]
    public function createFromSettingsReadsTheValuesOfTheSettings(): void
    {
        $layout = PdfLayout::createFromSettings([
            'lineHeight' => '1.5',
            'lineWidth' => '0.3',
            'cellPadding' => '0',
            'drawColor' => '255, 0,10',
        ]);

        self::assertSame(1.5, $layout->lineHeight);
        self::assertSame(0.3, $layout->lineWidth);
        self::assertSame(0.0, $layout->cellPadding);
        self::assertSame('rgb(255,0,10)', $layout->drawColor);
    }

    public static function invalidValueDataProvider(): \Generator
    {
        yield 'empty' => [''];
        yield 'not numeric' => ['wide'];
        yield 'array' => [['1']];
    }

    #[Test]
    #[DataProvider('invalidValueDataProvider')]
    public function createFromSettingsUsesDefaultsForInvalidValues(mixed $value): void
    {
        $layout = PdfLayout::createFromSettings([
            'lineHeight' => $value,
            'lineWidth' => $value,
            'cellPadding' => $value,
            'drawColor' => $value,
        ]);

        self::assertSame(PdfLayout::DEFAULT_LINE_HEIGHT, $layout->lineHeight);
        self::assertSame(PdfLayout::DEFAULT_LINE_WIDTH, $layout->lineWidth);
        self::assertSame(PdfLayout::DEFAULT_CELL_PADDING, $layout->cellPadding);
        self::assertSame(PdfLayout::DEFAULT_DRAW_COLOR, $layout->drawColor);
    }
}
