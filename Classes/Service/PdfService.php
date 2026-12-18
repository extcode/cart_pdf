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
use Extcode\CartPdf\Domain\Model\Dto\CartRows;
use Extcode\CartPdf\Domain\Model\Dto\PdfDemand;
use Extcode\CartPdf\Domain\Model\Dto\PdfLayout;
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
    private array $configuration;
    private array $viewSettings;

    public function __construct(
        private readonly ConfigurationManager $configurationManager,
        private readonly ViewFactoryInterface $viewFactory,
    ) {
        if (ApplicationType::fromRequest($GLOBALS['TYPO3_REQUEST'])->isBackend()) {
            $pageId = (int)($GLOBALS['TYPO3_REQUEST']->getQueryParams()['id'] ?? 1);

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

        $viewSettings = $this->configuration['view'] ?? [];
        $this->viewSettings = is_array($viewSettings) ? $viewSettings : [];
    }

    private function createView(string $format = 'html'): ViewInterface
    {
        return $this->viewFactory->create(new ViewFactoryData(
            $this->viewSettings['templateRootPaths'] ?? [],
            $this->viewSettings['partialRootPaths'] ?? [],
            $this->viewSettings['layoutRootPaths'] ?? [],
            null,
            $GLOBALS['TYPO3_REQUEST'] ?? null,
            $format,
        ));
    }

    private function renderView(
        string $templatePath,
        string $type,
        array $config,
        array $assignToView = [],
    ): string {
        $view = $this->createView();

        if (!empty($config['file'])) {
            $file = GeneralUtility::getFileAbsFileName($config['file']);
            $view->assign('file', $file);
            $view->assign('file_base64', base64_encode(file_get_contents($file)));
            $view->assign('file_mimetype', mime_content_type($file));

            if (!empty($config['width'])) {
                $view->assign('width', $config['width']);
            }

            if (!empty($config['height'])) {
                $view->assign('height', $config['height']);
            }
        }

        $view->assignMultiple($assignToView);

        $content = (string)$view->render($templatePath . ucfirst($type));
        return trim(preg_replace('~[\\n]+~', '', $content));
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
        $pdfSettings = $this->configuration[$pdfType] ?? [];
        $pdfSettings = is_array($pdfSettings) ? $pdfSettings : [];
        $pdfDemand = PdfDemand::createFromSettings($pdfSettings);

        $pdf = new PdfDocument(
            $this->createPageMargins($pdfSettings),
            PdfLayout::createFromSettings($pdfSettings),
            (string)($pdfSettings['font'] ?? '') ?: 'helvetica',
            (string)($pdfSettings['fontStyle'] ?? ''),
            (float)($pdfSettings['fontSize'] ?? 0) ?: 8.0,
            $this->resolveFontPath($pdfSettings),
            $this->collectResourcePaths($pdfSettings),
        );
        $pdf->addPage();

        if (!empty($pdfSettings['drawColor'])) {
            [$red, $green, $blue] = array_map(intval(...), explode(',', (string)$pdfSettings['drawColor']) + [0, 0, 0]);
            $pdf->setDrawColor($red, $green, $blue);
        }
        $this->renderMarker($pdf, $pdfDemand);

        if (is_array($pdfSettings['letterhead']['html'] ?? null)) {
            foreach ($pdfSettings['letterhead']['html'] as $partName => $partConfig) {
                $templatePath = '/' . ucfirst($pdfType) . '/Letterhead/';
                $assignToView = $documentVariables;
                $content = $this->renderView($templatePath, $partName, $partConfig, $assignToView);
                $pdf->writeHtml($content, $partConfig);
            }
        }

        if (is_array($pdfSettings['body']['before']['html'] ?? null)) {
            foreach ($pdfSettings['body']['before']['html'] as $partName => $partConfig) {
                $templatePath = '/' . ucfirst($pdfType) . '/Body/Before/';
                $assignToView = $documentVariables;
                $content = $this->renderView($templatePath, $partName, $partConfig, $assignToView);
                $pdf->writeHtmlOnOnePage($content, $partConfig);
            }
        }

        $this->renderCart($pdf, $orderItem, $documentVariables, $pdfType, $documentSubject);

        if (is_array($pdfSettings['body']['after']['html'] ?? null)) {
            foreach ($pdfSettings['body']['after']['html'] as $partName => $partConfig) {
                $templatePath = '/' . ucfirst($pdfType) . '/Body/After/';
                $assignToView = $documentVariables;
                $content = $this->renderView($templatePath, $partName, $partConfig, $assignToView);
                $pdf->writeHtmlOnOnePage($content, $partConfig);
            }
        }

        if (!empty($pdfSettings['header'])) {
            $headerMargin = (float)($pdfSettings['header']['margin'] ?? 0);
            $this->renderPageDecoration($pdf, $pdfSettings['header'], $headerMargin);
        }
        if (!empty($pdfSettings['footer'])) {
            $footerMargin = (float)($pdfSettings['footer']['margin'] ?? 0);
            $this->renderPageDecoration($pdf, $pdfSettings['footer'], $pdf->getPageHeight() - $footerMargin);
        }

        return $pdf->output();
    }

    /**
     * The margins of TCPDF 6, which rendered the documents up to cart_pdf 9.
     *
     * @param array<string, mixed> $pdfSettings
     */
    private function createPageMargins(array $pdfSettings): PageMargins
    {
        $hasHeader = !empty($pdfSettings['header']);
        $hasFooter = !empty($pdfSettings['footer']);

        return new PageMargins(
            $hasHeader ? 15.0 : 10.0,
            $hasHeader ? ((float)($pdfSettings['header']['margin'] ?? 0) ?: 27.0) : 10.0,
            $hasHeader ? 15.0 : 10.0,
            $hasFooter ? ((float)($pdfSettings['footer']['margin'] ?? 0) ?: 25.0) : 20.0,
        );
    }

    /**
     * @param array<string, mixed> $pdfSettings
     */
    private function resolveFontPath(array $pdfSettings): string
    {
        $fontPath = (string)($pdfSettings['fontPath'] ?? '');
        if ($fontPath === '') {
            return '';
        }

        return GeneralUtility::getFileAbsFileName($fontPath);
    }

    /**
     * The project and the directories of the configured files, e.g. of the
     * logo, which may be located in an extension outside of the project.
     *
     * @param array<string, mixed> $pdfSettings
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
     * @param array<string, mixed> $decorationSettings
     */
    private function renderPageDecoration(PdfDocument $pdf, array $decorationSettings, float $positionY): void
    {
        $parts = [];
        foreach ($decorationSettings['html'] ?? [] as $partName => $partConfig) {
            $templatePath = $partConfig['templatePath'];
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

            foreach ($decorationSettings['line'] ?? [] as $lineConfig) {
                $pdf->drawLine(
                    (float)$lineConfig['x1'],
                    (float)$lineConfig['y1'],
                    (float)$lineConfig['x2'],
                    (float)$lineConfig['y2'],
                    isset($lineConfig['style']['width']) ? (float)$lineConfig['style']['width'] : null,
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
        $config = $this->configuration[$pdfType]['body']['order'] ?? [];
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
        $header = $view->render('/' . ucfirst($pdfType) . '/Order/Header');

        return trim(preg_replace('~[\\n]+~', '', $header));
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
            $rowOut = $view->render('/' . ucfirst($pdfType) . '/Order/' . $cartRows->template);

            $rowsOut[] = trim(preg_replace('~[\\n]+~', '', $rowOut));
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
            $subtotal['net'] += (float)ObjectAccess::getProperty($item, 'net');
            $subtotal['gross'] += (float)ObjectAccess::getProperty($item, 'gross');
        }

        $view = $this->createView();
        $view->assign('orderSettings', $this->configuration[$pdfType]['body']['order']);
        $view->assignMultiple($variables);
        $view->assign($cartRows->itemsVariable, $items);
        $view->assign('subtotal', $subtotal);
        $view->assignMultiple($pageVariables);
        $rowOut = $view->render('/' . ucfirst($pdfType) . '/Order/' . $templateName);

        return trim(preg_replace('~[\\n]+~', '', $rowOut));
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
        $view->assign('orderSettings', $this->configuration[$pdfType]['body']['order']);
        $view->assignMultiple($variables);
        if ($documentSubject instanceof Refund) {
            $view->assign('taxes', $this->summarizeTaxesOfRefund($orderItem, $documentSubject));
        }
        $summaryOut = $view->render('/' . ucfirst($pdfType) . '/Order/Summary');

        return trim(preg_replace('~[\\n]+~', '', $summaryOut));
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
