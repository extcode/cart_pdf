<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\Service;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Repository\Order\ItemRepository as OrderItemRepository;
use Extcode\CartPdf\Service\PdfService;
use Extcode\CartPdf\Tests\Functional\TypedServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Smalot\PdfParser\Document;
use Smalot\PdfParser\Element;
use Smalot\PdfParser\Header;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\PDFObject;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders the PDFs with the TypoScript shipped by the extension and checks
 * the text a reader would find in the document.
 */
#[CoversClass(PdfService::class)]
final class PdfServiceTest extends FunctionalTestCase
{
    use TestingFramework;
    use TypedServices;

    private const BASE_GROSS_BY_SKU = [
        'CHAIR-ÄGÄIS' => 998.00,
        'CABLE-USB-C' => 19.99,
    ];

    protected array $testExtensionsToLoad = [
        'extcode/cart',
        'extcode/cart-pdf',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderItem.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/Refund.php');

        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://localhost/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withQueryParams(['id' => 1]);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);

        parent::tearDown();
    }

    #[Test]
    public function invoiceIsAValidPdfWithOnePage(): void
    {
        $pdfContent = $this->renderDocument('invoice');

        self::assertStringStartsWith('%PDF-', $pdfContent);
        self::assertCount(1, $this->parsePdf($pdfContent)->getPages());
    }

    #[Test]
    public function invoiceContainsDocumentNumbersAndDate(): void
    {
        $text = $this->extractText($this->renderDocument('invoice'));

        self::assertStringContainsString('Invoice Number: RE-2026-0042', $text);
        self::assertStringContainsString('Order Number: ORD-2026-0815', $text);
        self::assertStringContainsString('Musterstadt, den 12.11.2026', $text);
    }

    #[Test]
    public function invoiceContainsBillingAddress(): void
    {
        $text = $this->extractText($this->renderDocument('invoice'));

        self::assertStringContainsString('Müller & Söhne GmbH', $text);
        self::assertStringContainsString('Jürgen Weiß', $text);
        self::assertStringContainsString('Königsallee 5', $text);
        self::assertStringContainsString('40212 Düsseldorf', $text);
    }

    #[Test]
    public function invoiceContainsProductsWithSpecialCharacters(): void
    {
        $text = $this->extractText($this->renderDocument('invoice'));

        self::assertStringContainsString('CHAIR-ÄGÄIS', $text);
        self::assertStringContainsString('Größenverstellbarer Bürostuhl „Ägäis“', $text);
        self::assertStringContainsString('CABLE-USB-C', $text);
        self::assertStringContainsString('Kabel & Adapter <USB-C> für 50% günstiger', $text);
        self::assertStringNotContainsString('&amp;', $text);
        self::assertStringNotContainsString('&lt;', $text);
    }

    #[Test]
    public function invoiceContainsProductPricesAndQuantities(): void
    {
        $text = $this->extractText($this->renderDocument('invoice'));

        self::assertStringContainsString('Stock Keeping Unit Product Price (gross) Count Gross', $text);
        self::assertStringContainsString('Ägäis“ 499,00 € 2 998,00 €', $text);
        self::assertStringContainsString('günstiger 19,99 € 1 19,99 €', $text);
    }

    #[Test]
    public function invoiceContainsSummary(): void
    {
        $text = $this->extractText($this->renderDocument('invoice'));

        self::assertStringContainsString('Price (net) 855,46 €', $text);
        self::assertStringContainsString('VAT (19 %) 162,53 €', $text);
        self::assertStringContainsString('Standardversand 4,90 €', $text);
        self::assertStringContainsString('Total Price (gross) 1.022,89 €', $text);
    }

    #[Test]
    public function invoiceContainsSenderAndPageNumber(): void
    {
        $text = $this->extractText($this->renderDocument('invoice'));

        self::assertStringContainsString('Muster GmbH * Musterstraße 0 * 00000 Musterstadt', $text);
        self::assertStringContainsString('Seite 1 von 1', $text);
        self::assertStringContainsString('Mit freundlichen Grüßen', $text);
    }

    /**
     * Header and footer use the font of the document, not a default font, e.g.
     * to embed all fonts for PDF/A. Checked are the fonts text is written with.
     */
    #[Test]
    public function invoiceUsesTheConfiguredFontInHeaderAndFooter(): void
    {
        $this->addTypoScript([
            'plugin.tx_cartpdf.invoicePdf.font = times',
            'module.tx_cartpdf.invoicePdf.font = times',
        ]);

        $page = $this->parsePdf($this->renderDocument('invoice', 'with-font-times'))->getPages()[0];

        $fontsWithText = [];
        $currentFont = '';
        foreach ($page->getDataCommands() as $command) {
            self::assertIsArray($command);
            $operator = $command['o'] ?? '';
            $operands = $command['c'] ?? '';
            if ($operator === 'Tf' && is_string($operands) && preg_match('/^\/?(\S+)\s+([\d.]+)/', $operands, $matches)) {
                $baseFont = $page->getFont($matches[1])?->getDetails()['BaseFont'] ?? null;
                $currentFont = is_string($baseFont) ? $baseFont : $matches[1];
            } elseif (in_array($operator, ['Tj', 'TJ'], true) && $currentFont !== '') {
                $fontsWithText[$currentFont] = true;
            }
        }

        self::assertNotEmpty($fontsWithText);
        foreach (array_keys($fontsWithText) as $baseFont) {
            self::assertStringStartsWith('Times', (string)$baseFont);
        }
    }

    #[Test]
    public function invoiceAppliesAnOwnStylesheetAfterTheStylesheetOfCartPdf(): void
    {
        $this->addTypoScript([
            'plugin.tx_cartpdf.invoicePdf.stylesheets.20 = EXT:cart_pdf/Tests/Functional/Fixtures/Css/UppercaseTableHeader.css',
            'module.tx_cartpdf.invoicePdf.stylesheets.20 = EXT:cart_pdf/Tests/Functional/Fixtures/Css/UppercaseTableHeader.css',
        ]);

        $text = $this->extractText($this->renderDocument('invoice', 'with-own-stylesheet'));

        self::assertStringContainsString('STOCK KEEPING UNIT', $text);
    }

    #[Test]
    public function invoiceWithMissingStylesheetThrowsException(): void
    {
        $this->addTypoScript([
            'plugin.tx_cartpdf.invoicePdf.stylesheets.20 = EXT:cart_pdf/Tests/Functional/Fixtures/Css/Missing.css',
            'module.tx_cartpdf.invoicePdf.stylesheets.20 = EXT:cart_pdf/Tests/Functional/Fixtures/Css/Missing.css',
        ]);

        $this->expectException(\InvalidArgumentException::class);

        $this->renderDocument('invoice');
    }

    /**
     * cart_einvoice turns the invoice into a PDF/A-3 with an embedded
     * e-invoice. PDF/A requires all fonts to be embedded, which the PDF/A
     * fonts like pdfahelvetica are.
     */
    #[Test]
    public function invoiceWithPdfaFontEmbedsAllFonts(): void
    {
        $this->addTypoScript([
            'plugin.tx_cartpdf.invoicePdf.font = pdfahelvetica',
            'module.tx_cartpdf.invoicePdf.font = pdfahelvetica',
        ]);

        $fonts = $this->parsePdf($this->renderDocument('invoice', 'with-pdfa-font'))->getObjectsByType('Font');

        self::assertNotEmpty($fonts);
        foreach ($fonts as $font) {
            self::assertInstanceOf(PDFObject::class, $font);
            $fontHeader = $font->getHeader();
            self::assertInstanceOf(Header::class, $fontHeader);
            $baseFont = $fontHeader->get('BaseFont');
            self::assertInstanceOf(Element::class, $baseFont);
            $descriptor = $fontHeader->get('FontDescriptor');
            self::assertInstanceOf(PDFObject::class, $descriptor, 'Font ' . $baseFont . ' has a font descriptor.');
            $descriptorHeader = $descriptor->getHeader();
            self::assertInstanceOf(Header::class, $descriptorHeader);
            self::assertTrue(
                $descriptorHeader->has('FontFile') || $descriptorHeader->has('FontFile2') || $descriptorHeader->has('FontFile3'),
                'Font ' . $baseFont . ' is embedded.'
            );
        }
    }

    /**
     * cart_einvoice imports the pages of the invoice with FPDI, whose free
     * parser does not support all compression techniques of PDF.
     */
    #[Test]
    public function invoiceCanBeImportedWithFpdi(): void
    {
        $fpdi = new Fpdi();

        $pageCount = $fpdi->setSourceFile(StreamReader::createByString($this->renderDocument('invoice')));
        for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
            $fpdi->AddPage();
            $fpdi->useTemplate($fpdi->importPage($pageNumber));
        }

        self::assertSame(1, $pageCount);
        $output = $fpdi->Output('S');
        self::assertIsString($output);
        self::assertStringStartsWith('%PDF-', $output);
    }

    /**
     * Each line of text is a separate chunk in the PDF. A line that is too
     * long for its cell is wrapped and split into several chunks.
     */
    #[Test]
    public function invoiceRendersSmallTextLinesWithoutWrapping(): void
    {
        $page = $this->parsePdf($this->renderDocument('invoice'))->getPages()[0];
        $lines = [];
        foreach ($page->getDataTm() as $chunk) {
            self::assertIsArray($chunk);
            self::assertIsString($chunk[1]);
            $lines[] = $this->normalizeText($chunk[1]);
        }

        self::assertContains('Muster GmbH * Musterstraße 0 * 00000 Musterstadt', $lines, 'Sender line fits in the address window.');
        self::assertContains('Geschäftsführer:', $lines, 'Footer labels fit in their column.');
        self::assertContains('DE00 0000 0000 0000 0000 00', $lines, 'IBAN fits in its column.');
    }

    #[Test]
    public function invoiceWithManyProductsContinuesOnFurtherPages(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderItemWithManyProducts.php');

        $document = $this->parsePdf($this->renderDocument('invoice', 'with-many-products'));
        $pages = $document->getPages();
        $text = $this->normalizeText($document->getText());

        self::assertGreaterThan(1, count($pages));
        for ($i = 3; $i <= 60; $i++) {
            self::assertStringContainsString(sprintf('BULK-%03d Massenartikel Nr. %03d', $i, $i), $text);
        }

        $lastPage = end($pages);
        self::assertInstanceOf(Page::class, $lastPage);
        $lastPageText = $this->normalizeText($lastPage->getText());
        self::assertStringContainsString(sprintf('Seite %1$d von %1$d', count($pages)), $lastPageText);
        self::assertStringContainsString('Total Price (gross) 1.022,89 €', $lastPageText);

        foreach ($pages as $page) {
            self::assertStringContainsString(
                'Muster GmbH Max Mustermann Musterstraße 0 00000 Musterstadt',
                $this->normalizeText($page->getText()),
                'Every page has the header.'
            );
        }
    }

    #[Test]
    public function invoiceWithManyProductsShowsSubtotalAndBroughtForwardOnEachPage(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderItemWithManyProducts.php');

        $grossBySku = self::BASE_GROSS_BY_SKU;
        for ($i = 3; $i <= 60; $i++) {
            $grossBySku[sprintf('BULK-%03d', $i)] = 1.00;
        }

        $document = $this->parsePdf($this->renderDocument('invoice', 'with-many-products'));

        self::assertGreaterThan(1, count($document->getPages()));
        $this->assertEachProductOncePerPage($document, $grossBySku, true, true);
    }

    /**
     * Some products wrap over several lines, so the number of products that
     * fit on the previous page does not fit on the next one.
     */
    #[Test]
    public function invoiceWithProductsOfDifferentHeightShowsSubtotalAndBroughtForwardOnEachPage(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderItemWithProductsOfDifferentHeight.php');

        $grossBySku = self::BASE_GROSS_BY_SKU;
        for ($i = 3; $i <= 80; $i++) {
            $grossBySku[sprintf('BULK-%03d', $i)] = (float)$i;
        }

        $document = $this->parsePdf($this->renderDocument('invoice', 'with-products-of-different-height'));

        self::assertGreaterThan(2, count($document->getPages()));
        $this->assertEachProductOncePerPage($document, $grossBySku, true, true);
    }

    public static function summaryOptionsDataProvider(): \Generator
    {
        yield 'with subtotal and amount brought forward' => [[], true];
        yield 'without subtotal and amount brought forward' => [
            [
                'plugin.tx_cartpdf.invoicePdf.body.order.pageSubtotal = 0',
                'plugin.tx_cartpdf.invoicePdf.body.order.pageBroughtForward = 0',
                'module.tx_cartpdf.invoicePdf.body.order.pageSubtotal = 0',
                'module.tx_cartpdf.invoicePdf.body.order.pageBroughtForward = 0',
            ],
            false,
        ];
    }

    /**
     * All products fit on the first page, but the summary does not fit below
     * the last product. The summary must not be split, and it must not stand
     * alone, so the last product moves to the next page as well.
     *
     * @param list<string> $typoScript
     */
    #[Test]
    #[DataProvider('summaryOptionsDataProvider')]
    public function invoiceMovesLastProductWithSummaryToNextPageIfSummaryDoesNotFit(
        array $typoScript,
        bool $withSubtotal,
    ): void {
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderItemWithSummaryNotFittingBelowLastProduct.php');
        if ($typoScript !== []) {
            $this->addTypoScript($typoScript);
        }

        $pages = $this->parsePdf($this->renderDocument(
            'invoice',
            'with-summary-not-fitting-below-last-product-' . ($withSubtotal ? 'with' : 'without') . '-subtotal'
        ))->getPages();
        $firstPage = $this->normalizeText($pages[0]->getText());
        $secondPage = $this->normalizeText($pages[1]->getText());

        self::assertStringContainsString('BULK-020 Massenartikel Nr. 020', $firstPage);
        self::assertStringNotContainsString('BULK-021', $firstPage);
        foreach (['Price (net)', 'VAT (19 %)', 'Total Price (gross)'] as $summaryLine) {
            self::assertStringNotContainsString($summaryLine, $firstPage, 'The summary is not split.');
            self::assertStringContainsString($summaryLine, $secondPage, 'The summary is on the next page.');
        }
        self::assertSame($withSubtotal, str_contains($firstPage, 'Subtotal 1.035,99 €'));

        preg_match_all('/BULK-\d{3}/', $secondPage, $matches);
        self::assertSame(['BULK-021'], $matches[0], 'The last product moves with the summary.');
        self::assertLessThan(
            strpos($secondPage, 'Price (net)'),
            strpos($secondPage, 'BULK-021'),
            'The last product precedes the summary.'
        );
    }

    #[Test]
    public function invoiceWithManyProductsWithoutPageSubtotalShowsOnlyBroughtForward(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderItemWithManyProducts.php');
        $this->addTypoScript([
            'plugin.tx_cartpdf.invoicePdf.body.order.pageSubtotal = 0',
            'module.tx_cartpdf.invoicePdf.body.order.pageSubtotal = 0',
        ]);

        $grossBySku = self::BASE_GROSS_BY_SKU;
        for ($i = 3; $i <= 60; $i++) {
            $grossBySku[sprintf('BULK-%03d', $i)] = 1.00;
        }

        $document = $this->parsePdf($this->renderDocument('invoice', 'with-many-products-without-page-subtotal'));

        self::assertGreaterThan(1, count($document->getPages()));
        $this->assertEachProductOncePerPage($document, $grossBySku, false, true);
    }

    #[Test]
    public function invoiceWithManyProductsWithoutPageSubtotalAndBroughtForwardHasNeither(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderItemWithManyProducts.php');
        $this->addTypoScript([
            'plugin.tx_cartpdf.invoicePdf.body.order.pageSubtotal = 0',
            'plugin.tx_cartpdf.invoicePdf.body.order.pageBroughtForward = 0',
            'module.tx_cartpdf.invoicePdf.body.order.pageSubtotal = 0',
            'module.tx_cartpdf.invoicePdf.body.order.pageBroughtForward = 0',
        ]);

        $document = $this->parsePdf($this->renderDocument('invoice', 'with-many-products-without-page-subtotal-and-brought-forward'));
        $text = $this->normalizeText($document->getText());

        self::assertGreaterThan(1, count($document->getPages()));
        self::assertStringNotContainsString('Subtotal', $text);
        self::assertStringNotContainsString('Brought forward', $text);
        for ($i = 3; $i <= 60; $i++) {
            self::assertSame(1, substr_count($text, sprintf('BULK-%03d', $i)));
        }
    }

    /**
     * Checks the pages up to the one with the summary. The parts after the
     * product table (e.g. the greetings) may continue on a further page.
     *
     * @param array<string, float> $grossBySku
     */
    private function assertEachProductOncePerPage(
        Document $document,
        array $grossBySku,
        bool $withSubtotal,
        bool $withBroughtForward,
    ): void {
        $pages = $document->getPages();
        $lastPageIndex = null;
        foreach ($pages as $index => $page) {
            if (str_contains($this->normalizeText($page->getText()), 'Total Price (gross)')) {
                $lastPageIndex = $index;
                break;
            }
        }
        self::assertIsInt($lastPageIndex, 'The document has the summary.');

        $foundSkus = [];
        $subtotal = 0.0;

        foreach (array_slice($pages, 0, $lastPageIndex + 1) as $index => $page) {
            $text = $this->normalizeText($page->getText());
            $pageNumber = $index + 1;

            preg_match_all('/CHAIR-ÄGÄIS|CABLE-USB-C|BULK-\d{3}/u', $text, $matches);
            self::assertNotEmpty($matches[0], sprintf('Page %d has products.', $pageNumber));
            self::assertStringContainsString(
                'Stock Keeping Unit Product Price (gross) Count Gross',
                $text,
                sprintf('Page %d has the table header.', $pageNumber)
            );

            if ($index === 0 || !$withBroughtForward) {
                self::assertStringNotContainsString('Brought forward', $text, sprintf('Page %d has no amount brought forward.', $pageNumber));
            } else {
                $expected = sprintf('Brought forward from page %d %s €', $pageNumber - 1, $this->formatAmount($subtotal));
                self::assertStringContainsString($expected, $text, sprintf('Page %d starts with the amount brought forward.', $pageNumber));
                self::assertLessThan(
                    strpos($text, $matches[0][0]),
                    strpos($text, $expected),
                    sprintf('The amount brought forward on page %d precedes the first product of the page.', $pageNumber)
                );
            }

            foreach ($matches[0] as $sku) {
                $foundSkus[] = $sku;
                $subtotal += $grossBySku[$sku];
            }

            if ($index === $lastPageIndex || !$withSubtotal) {
                self::assertStringNotContainsString('Subtotal', $text, sprintf('Page %d has no subtotal.', $pageNumber));
            } else {
                $expected = sprintf('Subtotal %s €', $this->formatAmount($subtotal));
                self::assertStringContainsString($expected, $text, sprintf('Page %d ends with the subtotal.', $pageNumber));
                self::assertGreaterThan(
                    strrpos($text, (string)end($matches[0])),
                    strpos($text, $expected),
                    sprintf('The subtotal on page %d follows the last product of the page.', $pageNumber)
                );
            }

            if ($index === $lastPageIndex) {
                self::assertStringContainsString('Total Price (gross)', $text, 'The last page has the summary.');
            } else {
                self::assertStringNotContainsString('Total Price (gross)', $text, sprintf('Page %d has no summary.', $pageNumber));
            }
        }

        self::assertSame(array_keys($grossBySku), $foundSkus, 'Each product is shown once and in order.');
    }

    private function formatAmount(float $amount): string
    {
        return number_format($amount, 2, ',', '.');
    }

    #[Test]
    public function creditNoteIsAValidPdfWithOnePage(): void
    {
        $pdfContent = $this->renderCreditNote();

        self::assertStringStartsWith('%PDF-', $pdfContent);
        self::assertCount(1, $this->parsePdf($pdfContent)->getPages());
    }

    #[Test]
    public function creditNoteContainsItsNumberAndDateAndReferencesTheInvoice(): void
    {
        $text = $this->extractText($this->renderCreditNote());

        self::assertStringContainsString('Credit note Credit note number: GS-2026-0003', $text);
        self::assertStringContainsString('Corrects the invoice RE-2026-0042 of 12.11.2026', $text);
        self::assertStringContainsString('Order Number: ORD-2026-0815', $text);
        self::assertStringContainsString('Musterstadt, den 20.11.2026', $text);
        self::assertStringContainsString('Müller & Söhne GmbH', $text);
    }

    #[Test]
    public function creditNoteContainsTheLinesOfTheRefundInsteadOfTheProductsOfTheOrder(): void
    {
        $text = $this->extractText($this->renderCreditNote());

        self::assertStringContainsString('Type Title Count Tax class Gross', $text);
        self::assertStringContainsString('Product Größenverstellbarer Bürostuhl „Ägäis“ 1 VAT (19 %) 499,00 €', $text);
        self::assertStringContainsString('Shipping Standardversand VAT (19 %) 4,90 €', $text);
        self::assertStringNotContainsString('CABLE-USB-C', $text);
        self::assertStringNotContainsString('998,00 €', $text);
    }

    #[Test]
    public function creditNoteContainsTheAmountsOfTheRefund(): void
    {
        $text = $this->extractText($this->renderCreditNote());

        self::assertStringContainsString('Net 423,45 €', $text);
        self::assertStringContainsString('VAT (19 %) 80,45 €', $text);
        self::assertStringContainsString('Credited amount (gross) 503,90 €', $text);
        self::assertStringNotContainsString('1.022,89 €', $text);
    }

    #[Test]
    public function creditNoteWithManyLinesShowsSubtotalAndBroughtForwardOnEachPage(): void
    {
        $lines = [];
        for ($uid = 3; $uid <= 60; $uid++) {
            $lines[] = ['uid' => $uid, 'pid' => 1, 'refund' => 1, 'type' => 'free', 'title' => 'Goodwill ' . $uid, 'gross' => '1.00', 'net' => '0.84', 'tax' => '0.16', 'tax_class' => 1];
        }
        (new PhpDataSet())->import(['tx_cart_domain_model_order_refund_line' => $lines]);

        $pdfContent = $this->renderCreditNote('many-lines');

        $pages = $this->parsePdf($pdfContent)->getPages();
        self::assertGreaterThan(1, count($pages));
        $firstPage = $this->normalizeText($pages[0]->getText());
        $secondPage = $this->normalizeText($pages[1]->getText());
        preg_match_all('/VAT \(19 %\) ([\d.]+,\d{2}) €/u', $firstPage, $amounts);
        $subtotal = $this->formatAmount(array_sum(array_map(
            static fn(string $amount): float => (float)str_replace(['.', ','], ['', '.'], $amount),
            $amounts[1]
        )));
        self::assertStringContainsString('Subtotal ' . $subtotal . ' €', $firstPage);
        self::assertStringContainsString('Brought forward from page 1 ' . $subtotal . ' €', $secondPage);
        $lastPage = end($pages);
        self::assertInstanceOf(Page::class, $lastPage);
        self::assertStringContainsString('Credited amount (gross)', $this->normalizeText($lastPage->getText()));
    }

    #[Test]
    public function orderIsAValidPdfWithOnePage(): void
    {
        $pdfContent = $this->renderDocument('order');

        self::assertStringStartsWith('%PDF-', $pdfContent);
        self::assertCount(1, $this->parsePdf($pdfContent)->getPages());
    }

    #[Test]
    public function orderContainsOrderNumberAndDate(): void
    {
        $text = $this->extractText($this->renderDocument('order'));

        self::assertStringContainsString('Order Number: ORD-2026-0815', $text);
        self::assertStringContainsString('Musterstadt, den 10.11.2026', $text);
        self::assertStringNotContainsString('RE-2026-0042', $text);
    }

    #[Test]
    public function orderContainsBillingAddressProductsAndSummary(): void
    {
        $text = $this->extractText($this->renderDocument('order'));

        self::assertStringContainsString('Müller & Söhne GmbH', $text);
        self::assertStringContainsString('Ägäis“ 499,00 € 2 998,00 €', $text);
        self::assertStringContainsString('günstiger 19,99 € 1 19,99 €', $text);
        self::assertStringContainsString('VAT (19 %) 162,53 €', $text);
        self::assertStringContainsString('Total Price (gross) 1.022,89 €', $text);
    }

    /**
     * The template DeliveryPdf/Order/Summary.html is empty. Rendering it
     * must not break the document.
     *
     * @see https://github.com/extcode/cart_pdf/issues/47
     */
    #[Test]
    public function deliveryNoteIsAValidPdfWithOnePage(): void
    {
        $pdfContent = $this->renderDocument('delivery');

        self::assertStringStartsWith('%PDF-', $pdfContent);
        self::assertCount(1, $this->parsePdf($pdfContent)->getPages());
    }

    #[Test]
    public function deliveryNoteContainsDeliveryNumberAndDate(): void
    {
        $text = $this->extractText($this->renderDocument('delivery'));

        self::assertStringContainsString('Delivery Number: LS-2026-0007', $text);
        self::assertStringContainsString('Musterstadt, den 13.11.2026', $text);
    }

    #[Test]
    public function deliveryNoteContainsProductTableHeader(): void
    {
        $text = $this->extractText($this->renderDocument('delivery'));

        self::assertStringContainsString('Count Product', $text);
    }

    #[Test]
    public function deliveryNoteContainsBillingAddressAndProductsWithoutPrices(): void
    {
        $text = $this->extractText($this->renderDocument('delivery'));

        self::assertStringContainsString('Müller & Söhne GmbH', $text);
        self::assertStringContainsString('2 Größenverstellbarer Bürostuhl „Ägäis“', $text);
        self::assertStringContainsString('1 Kabel & Adapter <USB-C> für 50% günstiger', $text);
        self::assertStringNotContainsString('€', $text);
    }

    #[Test]
    public function deliveryNoteWithEmptyOrderHeaderAndSummaryTemplatesContainsProducts(): void
    {
        $this->addTemplateRootPath('EXT:cart_pdf/Tests/Functional/Fixtures/Templates/EmptyOrderHeaderAndSummary/');

        $pdfContent = $this->renderDocument('delivery', 'with-empty-order-header-and-summary');
        $text = $this->extractText($pdfContent);

        self::assertStringStartsWith('%PDF-', $pdfContent);
        self::assertStringContainsString('2 Größenverstellbarer Bürostuhl „Ägäis“', $text);
        self::assertStringContainsString('1 Kabel & Adapter <USB-C> für 50% günstiger', $text);
        self::assertStringNotContainsString('Count', $text, 'The header of the product table is not rendered.');
    }

    private function addTemplateRootPath(string $templateRootPath): void
    {
        $this->addTypoScript([
            'plugin.tx_cartpdf.view.templateRootPaths.10 = ' . $templateRootPath,
            'module.tx_cartpdf.view.templateRootPaths.10 = ' . $templateRootPath,
        ]);
    }

    /**
     * @param list<string> $lines
     */
    private function addTypoScript(array $lines): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_template')->update(
            'sys_template',
            ['config' => implode(PHP_EOL, $lines)],
            ['uid' => 1]
        );
    }

    private function renderDocument(string $documentType, string $scenario = ''): string
    {
        $pdfContent = $this->getService(PdfService::class)->renderDocument($this->getOrderItem(), $documentType);
        $this->keepAsArtifact($pdfContent, $scenario === '' ? $documentType : $documentType . '-' . $scenario);

        return $pdfContent;
    }

    private function renderCreditNote(string $scenario = ''): string
    {
        $refund = $this->getService(RefundRepository::class)->findByUid(1);
        self::assertInstanceOf(Refund::class, $refund);

        $pdfContent = $this->getService(PdfService::class)->renderDocumentOfSubject($this->getOrderItem(), $refund);
        $this->keepAsArtifact($pdfContent, $scenario === '' ? 'creditNote' : 'creditNote-' . $scenario);

        return $pdfContent;
    }

    /**
     * Stores the rendered document, so it can be checked visually. CI uploads
     * the directory as artifact.
     */
    private function keepAsArtifact(string $pdfContent, string $fileName): void
    {
        $artifactPath = dirname(__DIR__, 3) . '/.Build/test-artifacts/pdf';
        if (!is_dir($artifactPath)) {
            mkdir($artifactPath, 0o775, true);
        }

        file_put_contents(
            $artifactPath . '/' . $fileName . '.pdf',
            $pdfContent
        );
    }

    private function getOrderItem(): OrderItem
    {
        $orderItem = $this->getService(OrderItemRepository::class)->findByUid(1);
        self::assertInstanceOf(OrderItem::class, $orderItem);

        return $orderItem;
    }

    private function parsePdf(string $pdfContent): Document
    {
        return (new Parser())->parseContent($pdfContent);
    }

    private function extractText(string $pdfContent): string
    {
        return $this->normalizeText($this->parsePdf($pdfContent)->getText());
    }

    /**
     * The text extraction separates table cells and lines by tabs and line
     * breaks, depending on the layout. Collapse all whitespace so that the
     * assertions only depend on the reading order.
     */
    private function normalizeText(string $text): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
