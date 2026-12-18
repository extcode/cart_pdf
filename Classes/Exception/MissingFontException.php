<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Exception;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

final class MissingFontException extends \RuntimeException
{
    public static function forFont(string $family, string $style, string $fontPath, \Throwable $previous): self
    {
        $searchedPaths = $fontPath === '' ? '' : ' in "' . $fontPath . '" and';

        return new self(
            sprintf(
                'The font "%s" (style "%s") was not found%s in the fonts of tecnickcom/tc-lib-pdf-font. '
                . 'Generate the fonts or configure the fontPath, see '
                . 'https://docs.typo3.org/p/extcode/cart-pdf/main/en-us/Administrator/Fonts/Index.html',
                $family,
                $style,
                $searchedPaths,
            ),
            1797615931,
            $previous,
        );
    }
}
