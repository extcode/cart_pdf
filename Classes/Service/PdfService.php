<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Service;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\Cart\Domain\Model\Order\TaxClass;
use Extcode\Cart\Domain\Order\Document\DocumentSubject;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\CartPdf\Configuration\SettingsArray;
use Extcode\CartPdf\Domain\Model\Dto\CartRows;
use Extcode\CartPdf\Domain\Model\Dto\PdfDemand;
use Extcode\CartPdf\Domain\Model\Dto\PdfFont;
use Extcode\CartPdf\Domain\Model\Dto\PdfLayout;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Reflection\ObjectAccess;

readonly class PdfService implements DocumentRenderServiceInterface, DocumentSubjectRenderServiceInterface
{
    /**
     * @var array<mixed>
     */
    private array $configuration;

    public function __construct(
        private readonly ConfigurationManager $configurationManager,
        private readonly ViewFactoryInterface $viewFactory,
    ) {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if ($request instanceof ServerRequestInterface && ApplicationType::fromRequest($request)->isBackend()) {
            $pageId = SettingsArray::getInt($request->getQueryParams(), 'id', 1);

            $frameworkConfiguration = $this->configurationManager->getConfiguration(
                ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK
            );
            $persistenceConfiguration = ['persistence' => ['storagePid' => $pageId]];
            $this->configurationManager->setConfiguration(
                array_merge($frameworkConfiguration, $persistenceConfiguration)
            );
        }

        $this->configuration = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
            'CartPdf'
        );
    }

    private function createView(string $format = 'html'): ViewInterface
    {
        $viewSettings = SettingsArray::getArray($this->configuration, 'view');
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        return $this->viewFactory->create(new ViewFactoryData(
            SettingsArray::getArray($viewSettings, 'templateRootPaths'),
            SettingsArray::getArray($viewSettings, 'partialRootPaths'),
            SettingsArray::getArray($viewSettings, 'layoutRootPaths'),
            null,
            $request instanceof ServerRequestInterface ? $request : null,
            $format,
        ));
    }

    /**
     * @param array<mixed> $config
     * @param array<string, mixed> $assignToView
     */
    private function renderView(
        string $templatePath,
        string $type,
        array $config,
        array $assignToView = [],
    ): string {
        $view = $this->createView();

        $configuredFile = SettingsArray::getString($config, 'file');
        if ($configuredFile !== '') {
            $file = GeneralUtility::getFileAbsFileName($configuredFile);
            $fileContent = is_file($file) ? file_get_contents($file) : false;
            if ($fileContent === false) {
                throw new \InvalidArgumentException(
                    sprintf('The file "%s" of the PDF can not be read.', $configuredFile),
                    1797707683
                );
            }
            $view->assign('file', $file);
            $view->assign('file_base64', base64_encode($fileContent));
            $view->assign('file_mimetype', mime_content_type($file));

            if (!empty($config['width'])) {
                $view->assign('width', $config['width']);
            }

            if (!empty($config['height'])) {
                $view->assign('height', $config['height']);
            }
        }

        $view->assignMultiple($assignToView);

        return $this->renderWithoutLineBreaks($view, $templatePath . ucfirst($type));
    }

    private function renderWithoutLineBreaks(ViewInterface $view, string $templateFileName): string
    {
        return trim(str_replace("\n", '', $view->render($templateFileName)));
    }

    public function renderDocument(OrderItem $orderItem, string $pdfType): string
    {
        return $this->renderPdf($orderItem, $pdfType, null);
    }

    public function renderDocumentOfSubject(OrderItem $orderItem, DocumentSubject $documentSubject): string
    {
        return $this->renderPdf($orderItem, $documentSubject->getDocumentType(), $documentSubject);
    }

    private function renderPdf(OrderItem $orderItem, string $pdfType, ?DocumentSubject $documentSubject): string
    {
        $pdfType .= 'Pdf';
        $documentVariables = ['orderItem' => $orderItem];
        if ($documentSubject !== null) {
            $documentVariables['documentSubject'] = $documentSubject;
            $documentVariables['taxClasses'] = $this->getTaxClassesByUid($orderItem);
        }
        $pdfSettings = SettingsArray::getArray($this->configuration, $pdfType);
        $pdfDemand = PdfDemand::createFromSettings($pdfSettings);

        $pdf = new PdfDocument(
            $this->createPageMargins($pdfSettings),
            PdfLayout::createFromSettings($pdfSettings),
            PdfFont::createFromSettings($pdfSettings),
            $this->collectResourcePaths($pdfSettings),
        );
        $pdf->addPage();

        $this->renderMarker($pdf, $pdfDemand);

        foreach (SettingsArray::getArrays($pdfSettings, 'letterhead', 'html') as $partName => $partConfig) {
            $templatePath = '/' . ucfirst($pdfType) . '/Letterhead/';
            $content = $this->renderView($templatePath, $partName, $partConfig, $documentVariables);
            $pdf->writeHtml($content, $partConfig);
        }

        foreach (SettingsArray::getArrays($pdfSettings, 'body', 'before', 'html') as $partName => $partConfig) {
            $templatePath = '/' . ucfirst($pdfType) . '/Body/Before/';
            $content = $this->renderView($templatePath, $partName, $partConfig, $documentVariables);
            $pdf->writeHtmlOnOnePage($content, $partConfig);
        }

        $this->renderCart($pdf, $orderItem, $documentVariables, $pdfType, $documentSubject);

        foreach (SettingsArray::getArrays($pdfSettings, 'body', 'after', 'html') as $partName => $partConfig) {
            $templatePath = '/' . ucfirst($pdfType) . '/Body/After/';
            $content = $this->renderView($templatePath, $partName, $partConfig, $documentVariables);
            $pdf->writeHtmlOnOnePage($content, $partConfig);
        }

        $headerSettings = SettingsArray::getArray($pdfSettings, 'header');
        if ($headerSettings !== []) {
            $headerMargin = SettingsArray::getFloat($headerSettings, 'margin');
            $this->renderPageDecoration($pdf, $headerSettings, $headerMargin);
        }
        $footerSettings = SettingsArray::getArray($pdfSettings, 'footer');
        if ($footerSettings !== []) {
            $footerMargin = SettingsArray::getFloat($footerSettings, 'margin');
            $this->renderPageDecoration($pdf, $footerSettings, $pdf->getPageHeight() - $footerMargin);
        }

        return $pdf->output();
    }

    /**
     * The margins of TCPDF 6, which rendered the documents up to cart_pdf 9.
     *
     * @param array<mixed> $pdfSettings
     */
    private function createPageMargins(array $pdfSettings): PageMargins
    {
        $headerSettings = SettingsArray::getArray($pdfSettings, 'header');
        $footerSettings = SettingsArray::getArray($pdfSettings, 'footer');
        $hasHeader = $headerSettings !== [];
        $hasFooter = $footerSettings !== [];

        return new PageMargins(
            $hasHeader ? 15.0 : 10.0,
            $hasHeader ? (SettingsArray::getFloat($headerSettings, 'margin') ?: 27.0) : 10.0,
            $hasHeader ? 15.0 : 10.0,
            $hasFooter ? (SettingsArray::getFloat($footerSettings, 'margin') ?: 25.0) : 20.0,
        );
    }

    /**
     * The project and the directories of the configured files, e.g. of the
     * logo, which may be located in an extension outside of the project.
     *
     * @param array<mixed> $pdfSettings
     * @return list<string>
     */
    private function collectResourcePaths(array $pdfSettings): array
    {
        $resourcePaths = [Environment::getProjectPath(), Environment::getPublicPath()];
        array_walk_recursive($pdfSettings, static function (mixed $value, int|string $key) use (&$resourcePaths): void {
            if ($key === 'file' && is_string($value) && $value !== '') {
                $resourcePaths[] = dirname(GeneralUtility::getFileAbsFileName($value));
            }
        });

        return $resourcePaths;
    }

    /**
     * Writes the header or the footer on each page. The part "page" gets the
     * number of the page and the total number of pages.
     *
     * @param array<mixed> $decorationSettings
     */
    private function renderPageDecoration(PdfDocument $pdf, array $decorationSettings, float $positionY): void
    {
        $parts = [];
        foreach (SettingsArray::getArrays($decorationSettings, 'html') as $partName => $partConfig) {
            $templatePath = SettingsArray::getString($partConfig, 'templatePath');
            $parts[] = [
                'config' => $partConfig,
                'render' => fn(int $page, int $pageCount): string => $this->renderView(
                    $templatePath,
                    $partName,
                    $partConfig,
                    $partName === 'page' ? ['numPage' => $page, 'numPages' => $pageCount] : [],
                ),
                'isPageDependent' => $partName === 'page',
            ];
        }

        $contents = [];
        $pdf->decoratePages($positionY, function (int $page, int $pageCount) use ($pdf, $parts, $decorationSettings, &$contents): void {
            foreach ($parts as $index => $part) {
                if ($part['isPageDependent'] || !isset($contents[$index])) {
                    $contents[$index] = $part['render']($page, $pageCount);
                }
                $pdf->writeHtml($contents[$index], $part['config']);
            }

            foreach (SettingsArray::getArrays($decorationSettings, 'line') as $lineConfig) {
                $lineWidth = SettingsArray::getArray($lineConfig, 'style')['width'] ?? null;
                $pdf->drawLine(
                    SettingsArray::getFloat($lineConfig, 'x1'),
                    SettingsArray::getFloat($lineConfig, 'y1'),
                    SettingsArray::getFloat($lineConfig, 'x2'),
                    SettingsArray::getFloat($lineConfig, 'y2'),
                    is_numeric($lineWidth) ? (float)$lineWidth : null,
                );
            }
        });
    }

    private function renderMarker(PdfDocument $pdf, PdfDemand $pdfDemand): void
    {
        if ($pdfDemand->getFoldMarksEnabled()) {
            $pdf->drawLine(6.0, 105.0, 8.0, 105.0, 0.1);
            $pdf->drawLine(6.0, 148.5, 10.0, 148.5, 0.1);
            $pdf->drawLine(6.0, 210.0, 8.0, 210.0, 0.1);
        }

        if ($pdfDemand->getAddressFieldMarksEnabled()) {
            $pdf->drawLine(20.0, 45.0, 21.0, 45.0, 0.1);
            $pdf->drawLine(20.0, 45.0, 20.0, 46.0, 0.1);
            $pdf->drawLine(105.0, 45.0, 104.0, 45.0, 0.1);
            $pdf->drawLine(105.0, 45.0, 105.0, 46.0, 0.1);

            $pdf->drawLine(20.0, 90.0, 21.0, 90.0, 0.1);
            $pdf->drawLine(20.0, 90.0, 20.0, 89.0, 0.1);

            $pdf->drawLine(105.0, 90.0, 104.0, 90.0, 0.1);
            $pdf->drawLine(105.0, 90.0, 105.0, 89.0, 0.1);
        }
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function renderCart(
        PdfDocument $pdf,
        OrderItem $orderItem,
        array $variables,
        string $pdfType,
        ?DocumentSubject $documentSubject,
    ): void {
        $config = $this->getOrderSettings($pdfType);
        $config['height'] = 0;

        if (empty($config['spacingY']) && empty($config['positionY'])) {
            $config['spacingY'] = 5;
        }

        $cartRows = $documentSubject === null
            ? CartRows::ofOrderItem($orderItem)
            : CartRows::ofDocumentSubject($documentSubject);

        $headerOut = $this->renderCartHeader($variables, $pdfType);
        $rowsOut = $this->renderCartRows($variables, $pdfType, $cartRows);
        $summaryOut = $this->renderCartSummary($orderItem, $variables, $pdfType, $documentSubject);

        $this->renderCartPaginated($pdf, $variables, $pdfType, $cartRows, $config, $headerOut, $rowsOut, $summaryOut);
    }

    /**
     * Splits the rows, e.g. the products, into one table per page. Each table
     * but the last ends with the subtotal (Order/Subtotal.html, option
     * pageSubtotal), the last one with the summary (Order/Summary.html). Each
     * table but the first starts with the amount brought forward from the
     * previous page (Order/BroughtForward.html, option pageBroughtForward).
     *
     * The summary is never split and never stands alone: if it does not fit
     * below the last product, this product moves to the next page as well.
     *
     * The number of products that fit on a page is determined by writing the
     * table on trial. The search starts with an estimate on the first two
     * pages and with the number of the previous page on all further pages,
     * and counts up or down from there. Products can differ in height, so the
     * number of the previous page is not guaranteed to fit.
     *
     * @param array<string, mixed> $variables
     * @param array<mixed> $config
     * @param list<string> $rowsOut
     */
    private function renderCartPaginated(
        PdfDocument $pdf,
        array $variables,
        string $pdfType,
        CartRows $cartRows,
        array $config,
        string $headerOut,
        array $rowsOut,
        string $summaryOut,
    ): void {
        $items = $cartRows->items;
        $total = count($rowsOut);
        $withSubtotal = !empty($config['pageSubtotal']);
        $withBroughtForward = !empty($config['pageBroughtForward']);

        $continuationConfig = $config;
        unset($continuationConfig['spacingY'], $continuationConfig['positionY']);

        $start = 0;
        $previousCount = null;
        $previousPage = null;
        $isFreshPage = false;

        while (true) {
            $remaining = $total - $start;

            $openingOut = '';
            if ($withBroughtForward && $start > 0) {
                $openingOut = $this->renderCartPageRow(
                    'BroughtForward',
                    $variables,
                    $pdfType,
                    $cartRows,
                    array_slice($items, 0, $start),
                    ['previousPage' => $previousPage]
                );
            }

            $finalTable = $this->buildCartTable($headerOut, $openingOut, array_slice($rowsOut, $start), $summaryOut);
            if ($remaining === 0) {
                $pdf->writeHtml($finalTable, $config);
                return;
            }

            $pageTable = fn(int $count): string => $this->buildCartTable(
                $headerOut,
                $openingOut,
                array_slice($rowsOut, $start, $count),
                $withSubtotal
                    ? $this->renderCartPageRow('Subtotal', $variables, $pdfType, $cartRows, array_slice($items, 0, $start + $count))
                    : ''
            );
            $measure = fn(int $count): ?float => $pdf->measureHtml($pageTable($count), $config);

            $guess = $previousCount ?? $this->estimateCartRowCount($pdf, $measure, $remaining);
            $count = $this->countFittingCartRows($measure, $remaining, $guess);

            if ($count === $remaining) {
                if ($pdf->measureHtml($finalTable, $config) !== null) {
                    $pdf->writeHtml($finalTable, $config);
                    return;
                }
                // The summary does not fit. Move the last product to the next
                // page, so the summary does not stand alone.
                $count--;
            }

            if ($count === 0) {
                if (!$isFreshPage) {
                    $pdf->addPage();
                    $isFreshPage = true;
                    $config = $continuationConfig;
                    continue;
                }
                // Not even one product fits on an empty page. Write it anyway
                // and let it break across pages.
                if ($remaining === 1) {
                    $pdf->writeHtml($finalTable, $config);
                    return;
                }
                $count = 1;
            }

            $pdf->writeHtml($pageTable($count), $config);

            $previousCount = $isFreshPage ? $count : null;
            $previousPage = $pdf->getPage();
            $start += $count;

            $pdf->addPage();
            $isFreshPage = true;
            $config = $continuationConfig;
        }
    }

    /**
     * Estimates the number of products that fit on the current page from the
     * height of a table with one and with two products.
     *
     * @param callable(int): ?float $measure
     */
    private function estimateCartRowCount(PdfDocument $pdf, callable $measure, int $max): int
    {
        if ($max < 2) {
            return 1;
        }

        $heightOne = $measure(1);
        $heightTwo = $measure(2);
        if ($heightOne === null || $heightTwo === null) {
            return 1;
        }

        $rowHeight = $heightTwo - $heightOne;
        if ($rowHeight <= 0) {
            return $max;
        }

        $freeHeight = $pdf->getFreeHeight();
        $tableHeight = $heightOne - $rowHeight;

        return max(1, min($max, (int)floor(($freeHeight - $tableHeight) / $rowHeight)));
    }

    /**
     * Returns the highest number of products (at most $max) whose table fits
     * on the current page, or 0 if not even one product fits.
     *
     * @param callable(int): ?float $measure
     */
    private function countFittingCartRows(callable $measure, int $max, int $guess): int
    {
        $count = max(1, min($max, $guess));

        if ($measure($count) !== null) {
            while ($count < $max && $measure($count + 1) !== null) {
                $count++;
            }
            return $count;
        }

        while (--$count > 0) {
            if ($measure($count) !== null) {
                return $count;
            }
        }

        return 0;
    }

    /**
     * @param list<string> $rowsOut
     */
    private function buildCartTable(string $headerOut, string $openingOut, array $rowsOut, string $closingOut): string
    {
        return '<table cellpadding="3">' . $headerOut . $openingOut . implode('', $rowsOut) . $closingOut . '</table>';
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function renderCartHeader(array $variables, string $pdfType): string
    {
        $view = $this->createView();
        $view->assignMultiple($variables);
        return $this->renderWithoutLineBreaks($view, '/' . ucfirst($pdfType) . '/Order/Header');
    }

    /**
     * @param array<string, mixed> $variables
     * @return list<string>
     */
    private function renderCartRows(array $variables, string $pdfType, CartRows $cartRows): array
    {
        $view = $this->createView();
        $view->assignMultiple($variables);

        $rowsOut = [];

        foreach ($cartRows->items as $item) {
            $view->assign($cartRows->itemVariable, $item);
            $rowsOut[] = $this->renderWithoutLineBreaks($view, '/' . ucfirst($pdfType) . '/Order/' . $cartRows->template);
        }

        return $rowsOut;
    }

    /**
     * Renders a row of the table with the sum of the given rows:
     * Order/Subtotal.html at the end of each page but the last one, and
     * Order/BroughtForward.html at the start of each page but the first one.
     *
     * @param 'Subtotal'|'BroughtForward' $templateName
     * @param array<string, mixed> $variables
     * @param list<object> $items the items up to this row
     * @param array<string, mixed> $pageVariables
     */
    private function renderCartPageRow(
        string $templateName,
        array $variables,
        string $pdfType,
        CartRows $cartRows,
        array $items,
        array $pageVariables = [],
    ): string {
        $subtotal = ['net' => 0.0, 'gross' => 0.0];
        foreach ($items as $item) {
            $subtotal['net'] += $this->getAmount($item, 'net');
            $subtotal['gross'] += $this->getAmount($item, 'gross');
        }

        $view = $this->createView();
        $view->assign('orderSettings', $this->getOrderSettings($pdfType));
        $view->assignMultiple($variables);
        $view->assign($cartRows->itemsVariable, $items);
        $view->assign('subtotal', $subtotal);
        $view->assignMultiple($pageVariables);
        return $this->renderWithoutLineBreaks($view, '/' . ucfirst($pdfType) . '/Order/' . $templateName);
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function renderCartSummary(
        OrderItem $orderItem,
        array $variables,
        string $pdfType,
        ?DocumentSubject $documentSubject,
    ): string {
        $view = $this->createView();
        $view->assign('orderSettings', $this->getOrderSettings($pdfType));
        $view->assignMultiple($variables);
        if ($documentSubject instanceof Refund) {
            $view->assign('taxes', $this->summarizeTaxesOfRefund($orderItem, $documentSubject));
        }
        return $this->renderWithoutLineBreaks($view, '/' . ucfirst($pdfType) . '/Order/Summary');
    }

    /**
     * @return array<mixed>
     */
    private function getOrderSettings(string $pdfType): array
    {
        return SettingsArray::getArray($this->configuration, $pdfType, 'body', 'order');
    }

    private function getAmount(object $item, string $propertyName): float
    {
        $amount = ObjectAccess::getProperty($item, $propertyName);

        return is_numeric($amount) ? (float)$amount : 0.0;
    }

    /**
     * @return list<array{taxClass: ?TaxClass, tax: float}>
     */
    private function summarizeTaxesOfRefund(OrderItem $orderItem, Refund $refund): array
    {
        $taxClasses = $this->getTaxClassesByUid($orderItem);

        $taxes = [];
        foreach ($refund->lines as $line) {
            $taxes[$line->taxClassUid] ??= ['taxClass' => $taxClasses[$line->taxClassUid] ?? null, 'tax' => 0.0];
            $taxes[$line->taxClassUid]['tax'] += $line->tax;
        }
        ksort($taxes);

        return array_values($taxes);
    }

    /**
     * @return array<int, TaxClass>
     */
    private function getTaxClassesByUid(OrderItem $orderItem): array
    {
        $taxClasses = [];
        foreach ($orderItem->getTaxClass() as $taxClass) {
            $taxClasses[(int)$taxClass->getUid()] = $taxClass;
        }

        return $taxClasses;
    }
}
