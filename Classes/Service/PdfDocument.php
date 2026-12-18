<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Service;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Com\Tecnick\Pdf\Font\Exception as FontException;
use Com\Tecnick\Pdf\Tcpdf;
use Composer\InstalledVersions;
use Extcode\CartPdf\Exception\MissingFontException;

/**
 * A PDF document in DIN A4 portrait, measured in millimeters, which is
 * written from top to bottom with HTML parts.
 *
 * The defaults (cell padding, line height, line width) are the ones of
 * TCPDF 6, which rendered the documents up to cart_pdf 9, so templates
 * keep their layout.
 */
final class PdfDocument
{
    private const CELL_HEIGHT_RATIO = 1.25;

    private const CELL_PADDING_HORIZONTAL = 1.000125;

    private const LINE_WIDTH = 0.2;

    // TCPDF 6 rendered th like td.
    private const DEFAULT_CSS = 'th { font-weight: normal; text-align: left; }';

    private readonly Tcpdf $pdf;

    private float $positionX;

    private float $positionY;

    private float $fontSize;

    private string $drawColor = 'black';

    /**
     * @param list<string> $resourcePaths directories, from which templates may embed files, e.g. images
     */
    public function __construct(
        private readonly PageMargins $margins,
        private readonly string $font,
        private readonly string $fontStyle,
        float $fontSize,
        private readonly string $fontPath = '',
        array $resourcePaths = [],
    ) {
        $this->pdf = new Tcpdf('mm', true, false, true, '', null, $this->getFileOptions($resourcePaths));
        $this->pdf->setDefaultCellMargin(0.0, 0.0, 0.0, 0.0);
        $this->setCellPadding(self::CELL_PADDING_HORIZONTAL);
        $this->fontSize = $fontSize;
        $this->positionX = $margins->left;
        $this->positionY = $margins->top;
    }

    public function addPage(): void
    {
        if ($this->getPageCount() === 0) {
            $this->pdf->addPage([
                'margin' => [
                    'PL' => $this->margins->left,
                    'PR' => $this->margins->right,
                    'CT' => $this->margins->top,
                    'CB' => $this->margins->bottom,
                ],
            ]);
        } else {
            $this->pdf->addPage();
        }

        $this->selectFont($this->fontSize);
        $this->positionX = $this->margins->left;
        $this->positionY = $this->margins->top;
    }

    public function getPage(): int
    {
        return $this->pdf->page->getPageId() + 1;
    }

    public function getPageCount(): int
    {
        return count($this->pdf->page->getPages());
    }

    public function getPageHeight(): float
    {
        return (float)$this->pdf->page->getPage()['height'];
    }

    public function getPageWidth(): float
    {
        return (float)$this->pdf->page->getPage()['width'];
    }

    public function getY(): float
    {
        return $this->positionY;
    }

    public function getFreeHeight(): float
    {
        return $this->getPageHeight() - $this->margins->bottom - $this->positionY;
    }

    public function setDrawColor(int $red, int $green, int $blue): void
    {
        $this->drawColor = sprintf('rgb(%d,%d,%d)', $red, $green, $blue);
    }

    public function drawLine(float $x1, float $y1, float $x2, float $y2, ?float $width = null): void
    {
        $this->pdf->page->addContent($this->pdf->graph->getLine($x1, $y1, $x2, $y2, [
            'lineWidth' => $width ?? self::LINE_WIDTH,
            'lineColor' => $this->drawColor,
        ]));
    }

    /**
     * Writes the content at the configured position or below the previous
     * content. Content which does not fit on the current page continues on
     * the next pages.
     *
     * @param array<string, mixed> $config
     */
    public function writeHtml(string $content, array $config): void
    {
        $this->withFontSizeOf($config, function () use ($content, $config): void {
            $cell = $this->getCell($config);
            $this->pdf->addHTMLCell($this->wrapHtml($content, $config), $cell['x'], $cell['y'], $cell['width'], $cell['height']);
            $this->moveBelow($cell['x'], $this->pdf->getLastHTMLCellEnd());
        });
    }

    /**
     * Writes the content on one page: if it does not fit on the rest of the
     * current page, it starts on a new page. The vertical spacing is left out
     * there.
     *
     * Content with a fixed position (positionY) and content that does not
     * fit on an empty page either are written as they are.
     *
     * @param array<string, mixed> $config
     */
    public function writeHtmlOnOnePage(string $content, array $config): void
    {
        $hasFixedPosition = isset($config['positionY']) && is_numeric($config['positionY']);
        $isEmptyPage = $this->positionY <= $this->margins->top;

        if ($hasFixedPosition || $isEmptyPage || $this->measureHtml($content, $config) !== null) {
            $this->writeHtml($content, $config);
            return;
        }

        unset($config['spacingY']);
        $this->addPage();
        $this->writeHtml($content, $config);
    }

    /**
     * Lays out the content without writing it. Returns the height the content
     * needs, or null if it does not fit on the current page.
     *
     * @param array<string, mixed> $config
     */
    public function measureHtml(string $content, array $config): ?float
    {
        return $this->withFontSizeOf($config, function () use ($content, $config): ?float {
            $page = $this->pdf->page->getPageId();
            $cell = $this->getCell($config);
            $this->pdf->getHTMLCell($this->wrapHtml($content, $config), $cell['x'], $cell['y'], $cell['width'], $cell['height']);
            $end = $this->pdf->getLastHTMLCellEnd();

            $exceedsPage = $end['y'] > $this->getPageHeight() - $this->margins->bottom;
            if ($end['page'] !== $page || $exceedsPage) {
                return null;
            }

            return $end['y'] - $this->positionY;
        });
    }

    /**
     * Calls $decorate for each page, e.g. to write the header and the footer.
     * The total number of pages is known at this time. Header and footer are
     * written without cell padding, starting at the left margin and at $positionY.
     *
     * @param callable(int $page, int $pageCount): void $decorate
     */
    public function decoratePages(float $positionY, callable $decorate): void
    {
        $currentPage = $this->pdf->page->getPageId();
        $positionX = $this->positionX;
        $currentPositionY = $this->positionY;
        $pageCount = $this->getPageCount();

        $this->setCellPadding(0.0);
        for ($page = 1; $page <= $pageCount; $page++) {
            $this->pdf->setCurrentPage($page - 1);
            $this->selectFont($this->fontSize);
            $this->positionX = $this->margins->left;
            $this->positionY = $positionY;
            $decorate($page, $pageCount);
        }
        $this->setCellPadding(self::CELL_PADDING_HORIZONTAL);

        $this->pdf->setCurrentPage($currentPage);
        $this->positionX = $positionX;
        $this->positionY = $currentPositionY;
    }

    public function output(): string
    {
        return $this->pdf->getOutPDFString();
    }

    /**
     * @param array<string, mixed> $config
     * @return array{x: float, y: float, width: float, height: float}
     */
    private function getCell(array $config): array
    {
        $positionX = $this->positionX;
        if (isset($config['positionX']) && is_numeric($config['positionX'])) {
            $positionX = (float)$config['positionX'];
        }

        $positionY = $this->positionY;
        if (isset($config['positionY']) && is_numeric($config['positionY'])) {
            $positionY = (float)$config['positionY'];
        } elseif (isset($config['spacingY']) && is_numeric($config['spacingY'])) {
            $positionY += (float)$config['spacingY'];
        }

        // TCPDF 6 shortened cells which reach beyond the right margin.
        $maxWidth = $this->getPageWidth() - $this->margins->right - $positionX;
        $width = (float)($config['width'] ?? 0.0);
        if ($width <= 0.0 || $width > $maxWidth) {
            $width = $maxWidth;
        }

        return [
            'x' => $positionX,
            'y' => $positionY,
            'width' => $width,
            'height' => (float)($config['height'] ?? 0.0),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function wrapHtml(string $content, array $config): string
    {
        $alignments = ['L' => 'left', 'C' => 'center', 'R' => 'right'];
        $style = 'line-height:' . self::CELL_HEIGHT_RATIO . ';';
        $align = $config['align'] ?? 'L';
        if (is_string($align) && isset($alignments[$align])) {
            $style .= 'text-align:' . $alignments[$align] . ';';
        }

        // Left open on purpose: a closing tag adds the spacing after a block.
        return '<style>' . self::DEFAULT_CSS . '</style><div style="' . $style . '">' . $content;
    }

    /**
     * @param array{page: int, y: float} $end
     */
    private function moveBelow(float $positionX, array $end): void
    {
        if ($end['page'] !== $this->pdf->page->getPageId()) {
            $this->pdf->setCurrentPage($end['page']);
        }

        $this->positionX = $positionX;
        $this->positionY = $end['y'];
    }

    /**
     * @template T
     * @param array<string, mixed> $config
     * @param callable(): T $write
     * @return T
     */
    private function withFontSizeOf(array $config, callable $write): mixed
    {
        $fontSize = $this->fontSize;
        if (!empty($config['fontSize']) && is_numeric($config['fontSize'])) {
            $fontSize = (float)$config['fontSize'];
        }

        if ($fontSize === $this->fontSize) {
            return $write();
        }

        $this->selectFont($fontSize);
        try {
            return $write();
        } finally {
            $this->selectFont($this->fontSize);
        }
    }

    private function selectFont(float $size): void
    {
        $family = strtolower($this->font);
        $style = strtoupper($this->fontStyle);

        try {
            $font = $this->pdf->font->insert($this->pdf->pon, $family, $style, $size, null, null, $this->findFontFile($family, $style));
        } catch (FontException $exception) {
            throw MissingFontException::forFont($family, $style, $this->fontPath, $exception);
        }

        $this->pdf->page->addContent($font['out']);
    }

    private function findFontFile(string $family, string $style): string
    {
        if ($this->fontPath === '') {
            return '';
        }

        $fontFile = rtrim($this->fontPath, '/') . '/' . $family . strtolower($style) . '.json';

        return is_readable($fontFile) ? $fontFile : '';
    }

    /**
     * tc-lib-pdf reads local files, e.g. images and fonts, only from allowed
     * paths, and no remote files at all.
     *
     * @param list<string> $resourcePaths
     * @return array{allowedPaths: list<string>, markupAllowedPaths: list<string>}
     */
    private function getFileOptions(array $resourcePaths): array
    {
        $paths = $resourcePaths;
        $paths[] = dirname((string)InstalledVersions::getInstallPath('tecnickcom/tc-lib-pdf'));
        if (defined('K_PATH_FONTS') && is_string(K_PATH_FONTS)) {
            $paths[] = K_PATH_FONTS;
        }
        if ($this->fontPath !== '') {
            $paths[] = $this->fontPath;
        }

        $allowedPaths = [];
        foreach ($paths as $path) {
            $realPath = realpath($path);
            if ($realPath !== false) {
                $allowedPaths[] = rtrim($realPath, '/') . '/';
            }
        }
        $allowedPaths = array_values(array_unique($allowedPaths));

        return [
            'allowedPaths' => [...$allowedPaths, rtrim(sys_get_temp_dir(), '/') . '/'],
            'markupAllowedPaths' => $allowedPaths,
        ];
    }

    private function setCellPadding(float $horizontal): void
    {
        $this->pdf->setDefaultCellPadding(0.0, $horizontal, 0.0, $horizontal);
    }
}
