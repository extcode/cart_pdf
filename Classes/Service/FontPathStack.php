<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Service;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Com\Tecnick\Pdf\Font\Stack;
use Extcode\CartPdf\Domain\Model\Dto\PdfFont;

/**
 * Loads the font of the document from its fontPath, in every style the HTML
 * uses, e.g. bold for <b> or <th>. tc-lib-pdf passes no font file for these
 * styles and searches only its own font directories.
 *
 * A style without font file in the fontPath is written with the regular font.
 * Each style is loaded only when it is used, as tc-lib-pdf embeds every
 * loaded font into the PDF.
 *
 * @internal
 */
final class FontPathStack extends Stack
{
    private PdfFont $pdfFont;

    public static function replace(Stack $stack, PdfFont $pdfFont): self
    {
        $fontPathStack = new self($stack->kunit, $stack->subset, $stack->unicode, $stack->pdfa, $stack->fileHelper);
        $fontPathStack->pdfFont = $pdfFont;

        return $fontPathStack;
    }

    public function insert(
        int &$objnum,
        string $font,
        string $style = '',
        ?float $size = null,
        ?float $spacing = null,
        ?float $stretching = null,
        string $ifile = '',
        ?bool $subset = null,
    ): array {
        if ($ifile === '' && strtolower($font) === $this->pdfFont->family) {
            $ifile = $this->findFile($style);
        }

        return parent::insert($objnum, $font, $style, $size, $spacing, $stretching, $ifile, $subset);
    }

    private function findFile(string $style): string
    {
        $style = strtoupper($style);
        $styleSuffix = (str_contains($style, 'B') ? 'b' : '') . (str_contains($style, 'I') ? 'i' : '');

        return $this->pdfFont->findFile($styleSuffix) ?: $this->pdfFont->findFile();
    }
}
