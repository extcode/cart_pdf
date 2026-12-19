<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Unit\Service;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Domain\Model\Dto\PdfFont;
use Extcode\CartPdf\Domain\Model\Dto\PdfLayout;
use Extcode\CartPdf\Exception\MissingFontException;
use Extcode\CartPdf\Service\PageMargins;
use Extcode\CartPdf\Service\PdfDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(PdfDocument::class)]
final class PdfDocumentTest extends UnitTestCase
{
    private const TOP_MARGIN = 30.0;

    private const BOTTOM_MARGIN = 20.0;

    /**
     * @var list<string>
     */
    private array $fontPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->fontPaths as $fontPath) {
            GeneralUtility::rmdir($fontPath, true);
        }

        parent::tearDown();
    }

    /**
     * One line takes the font size times the line height of 1.25, in mm.
     */
    private static function lineHeight(float $fontSize): float
    {
        return $fontSize * 1.25 * 25.4 / 72;
    }

    #[Test]
    public function measureHtmlReturnsTheHeightOfTheContent(): void
    {
        $subject = $this->createSubject();

        self::assertEqualsWithDelta(3 * self::lineHeight(10), $subject->measureHtml(self::lines(3), []), 0.001);
    }

    #[Test]
    public function measureHtmlDoesNotWriteTheContent(): void
    {
        $subject = $this->createSubject();

        $subject->measureHtml('Measured', []);

        self::assertSame([''], $this->extractPageTexts($subject));
        self::assertSame(self::TOP_MARGIN, $subject->getY());
    }

    #[Test]
    public function measureHtmlUsesTheLineHeightOfTheLayout(): void
    {
        $subject = new PdfDocument(new PageMargins(15.0, self::TOP_MARGIN, 15.0, self::BOTTOM_MARGIN), new PdfLayout(lineHeight: 2.0), new PdfFont('helvetica', '', 10.0));
        $subject->addPage();

        self::assertEqualsWithDelta(10 * 2.0 * 25.4 / 72, $subject->measureHtml('content', []), 0.001);
    }

    #[Test]
    public function writeHtmlAppliesTheStylesheetOfTheLayout(): void
    {
        $subject = new PdfDocument(
            new PageMargins(15.0, self::TOP_MARGIN, 15.0, self::BOTTOM_MARGIN),
            new PdfLayout(css: 'span { text-transform: uppercase; }'),
            new PdfFont('helvetica', '', 10.0),
        );
        $subject->addPage();

        $subject->writeHtml('<span>content</span>', []);

        self::assertSame(['CONTENT'], $this->extractPageTexts($subject));
    }

    #[Test]
    public function writeHtmlWritesWithConfiguredFontSize(): void
    {
        $subject = $this->createSubject();

        $subject->writeHtml('content', ['fontSize' => '6']);

        self::assertEqualsWithDelta(self::TOP_MARGIN + self::lineHeight(6), $subject->getY(), 0.001);
    }

    #[Test]
    public function writeHtmlRestoresFontSizeAfterWriting(): void
    {
        $subject = $this->createSubject();

        $subject->writeHtml('content', ['fontSize' => '6']);

        self::assertEqualsWithDelta(self::lineHeight(10), $subject->measureHtml('content', []), 0.001);
    }

    public static function configWithoutFontSizeDataProvider(): \Generator
    {
        yield 'no fontSize' => [[]];
        yield 'empty fontSize' => [['fontSize' => '']];
        yield 'zero fontSize' => [['fontSize' => '0']];
        yield 'non numeric fontSize' => [['fontSize' => 'large']];
    }

    /**
     * @param array<mixed> $config
     */
    #[Test]
    #[DataProvider('configWithoutFontSizeDataProvider')]
    public function writeHtmlKeepsCurrentFontSizeWithoutValidFontSize(array $config): void
    {
        $subject = $this->createSubject();

        $subject->writeHtml('content', $config);

        self::assertEqualsWithDelta(self::TOP_MARGIN + self::lineHeight(10), $subject->getY(), 0.001);
    }

    #[Test]
    public function writeHtmlMovesBelowTheContentAndAddsTheVerticalSpacing(): void
    {
        $subject = $this->createSubject();

        $subject->writeHtml(self::lines(2), []);
        $subject->writeHtml('Line 3', ['spacingY' => 5]);

        self::assertEqualsWithDelta(self::TOP_MARGIN + 3 * self::lineHeight(10) + 5, $subject->getY(), 0.001);
        self::assertSame(['Line 1 Line 2 Line 3'], $this->extractPageTexts($subject));
    }

    #[Test]
    public function writeHtmlWritesContentLongerThanAPageOnTheNextPages(): void
    {
        $subject = $this->createSubject();

        $subject->writeHtml(self::lines(100), []);

        self::assertSame(2, $subject->getPageCount());
        self::assertSame(2, $subject->getPage());
    }

    #[Test]
    public function writeHtmlOnOnePageKeepsContentOnCurrentPageIfItFits(): void
    {
        $subject = $this->createPdfWithFreeSpaceAtBottom(100.0);

        $subject->writeHtmlOnOnePage(self::lines(5), ['width' => 100, 'spacingY' => 5]);

        self::assertSame(['Line 1 Line 2 Line 3 Line 4 Line 5'], $this->extractPageTexts($subject));
    }

    /**
     * The configured height is lower than the height of the content, as for
     * the greetings of the documents.
     */
    #[Test]
    public function writeHtmlOnOnePageMovesContentToNextPageIfItDoesNotFit(): void
    {
        $subject = $this->createPdfWithFreeSpaceAtBottom(15.0);

        $subject->writeHtmlOnOnePage(self::lines(5), ['width' => 100, 'height' => 10, 'spacingY' => 5]);

        self::assertSame(['', 'Line 1 Line 2 Line 3 Line 4 Line 5'], $this->extractPageTexts($subject));
        self::assertEqualsWithDelta(self::TOP_MARGIN + 5 * self::lineHeight(10), $subject->getY(), 0.001, 'The vertical spacing is left out on the new page.');
    }

    #[Test]
    public function writeHtmlOnOnePageWritesContentWithFixedPositionAsItIs(): void
    {
        $subject = $this->createPdfWithFreeSpaceAtBottom(15.0);
        $positionY = $subject->getY();

        $subject->writeHtmlOnOnePage(self::lines(5), ['width' => 100, 'height' => 10, 'positionY' => $positionY]);

        self::assertStringStartsWith('Line 1', $this->extractPageTexts($subject)[0]);
    }

    #[Test]
    public function writeHtmlOnOnePageWritesContentLongerThanAPageWithoutEmptyPage(): void
    {
        $subject = $this->createPdfWithFreeSpaceAtBottom(15.0);
        $subject->addPage();

        $subject->writeHtmlOnOnePage(self::lines(100), ['width' => 100]);

        $pageTexts = $this->extractPageTexts($subject);
        self::assertSame('', $pageTexts[0]);
        self::assertStringStartsWith('Line 1 ', $pageTexts[1]);
        self::assertGreaterThan(2, count($pageTexts));
    }

    #[Test]
    public function decoratePagesPassesPageNumberAndPageCount(): void
    {
        $subject = $this->createSubject();
        $subject->addPage();

        $subject->decoratePages(10.0, static function (int $page, int $pageCount) use ($subject): void {
            $subject->writeHtml('Page ' . $page . ' of ' . $pageCount, []);
        });

        self::assertSame(['Page 1 of 2', 'Page 2 of 2'], $this->extractPageTexts($subject));
    }

    #[Test]
    public function decoratePagesStartsAtTheGivenPositionAndRestoresThePosition(): void
    {
        $subject = $this->createSubject();
        $subject->writeHtml('Body', []);
        $positionY = $subject->getY();

        $positionsY = [];
        $subject->decoratePages(10.0, static function () use ($subject, &$positionsY): void {
            $positionsY[] = $subject->getY();
        });

        self::assertSame([10.0], $positionsY);
        self::assertSame($positionY, $subject->getY());
    }

    #[Test]
    public function unknownFontThrowsMissingFontException(): void
    {
        $subject = new PdfDocument(new PageMargins(15.0, self::TOP_MARGIN, 15.0, self::BOTTOM_MARGIN), new PdfLayout(), new PdfFont('missingfont', '', 10.0));

        $this->expectException(MissingFontException::class);

        $subject->addPage();
    }

    /**
     * The font is copied under a name tc-lib-pdf-font does not provide, so
     * it can only be found in the font path.
     */
    #[Test]
    public function fontIsLoadedFromTheFontPath(): void
    {
        $fontPath = $this->createFontPathWithFont('cartpdftest');
        $subject = new PdfDocument(new PageMargins(15.0, self::TOP_MARGIN, 15.0, self::BOTTOM_MARGIN), new PdfLayout(), new PdfFont('cartpdftest', '', 10.0, $fontPath));
        $subject->addPage();

        $subject->writeHtml('Custom font', []);

        self::assertSame(['Custom font'], $this->extractPageTexts($subject));
    }

    private function createFontPathWithFont(string $fontName): string
    {
        $fontPath = dirname(__DIR__, 3) . '/.Build/cart_pdf_fonts_' . bin2hex(random_bytes(4));
        mkdir($fontPath);
        $this->fontPaths[] = $fontPath;

        $fontDefinition = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/.Build/vendor/tecnickcom/tc-lib-pdf-font/target/fonts/core/helvetica.json'),
            true
        );
        self::assertIsArray($fontDefinition);
        $fontDefinition['name'] = $fontName;
        file_put_contents($fontPath . '/' . $fontName . '.json', json_encode($fontDefinition));

        return $fontPath;
    }

    private function createSubject(): PdfDocument
    {
        $subject = new PdfDocument(new PageMargins(15.0, self::TOP_MARGIN, 15.0, self::BOTTOM_MARGIN), new PdfLayout(), new PdfFont('helvetica', '', 10.0));
        $subject->addPage();

        return $subject;
    }

    private function createPdfWithFreeSpaceAtBottom(float $freeSpace): PdfDocument
    {
        $subject = $this->createSubject();
        $subject->writeHtml('', ['height' => $subject->getFreeHeight() - $freeSpace]);

        return $subject;
    }

    private static function lines(int $count): string
    {
        return implode('<br>', array_map(static fn(int $i): string => 'Line ' . $i, range(1, $count)));
    }

    /**
     * @return list<string>
     */
    private function extractPageTexts(PdfDocument $pdf): array
    {
        $document = (new Parser())->parseContent($pdf->output());

        return array_values(array_map(
            static fn(Page $page): string => trim((string)preg_replace('/\s+/u', ' ', $page->getText())),
            $document->getPages()
        ));
    }
}
