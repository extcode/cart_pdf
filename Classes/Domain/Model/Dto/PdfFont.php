<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Domain\Model\Dto;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class PdfFont
{
    public const DEFAULT_FAMILY = 'helvetica';
    public const DEFAULT_SIZE = 8.0;

    public string $family;

    public string $style;

    /**
     * @param string $path directory with own fonts, which are preferred to the fonts of tc-lib-pdf-font
     */
    public function __construct(
        string $family = self::DEFAULT_FAMILY,
        string $style = '',
        public float $size = self::DEFAULT_SIZE,
        public string $path = '',
    ) {
        $this->family = strtolower($family);
        $this->style = strtoupper($style);
    }

    /**
     * @param array<string, mixed> $settings
     */
    public static function createFromSettings(array $settings): self
    {
        $family = $settings['font'] ?? null;
        $style = $settings['fontStyle'] ?? null;
        $size = $settings['fontSize'] ?? null;
        $path = $settings['fontPath'] ?? null;

        return new self(
            is_string($family) && $family !== '' ? $family : self::DEFAULT_FAMILY,
            is_string($style) ? $style : '',
            is_numeric($size) && (float)$size > 0 ? (float)$size : self::DEFAULT_SIZE,
            is_string($path) && $path !== '' ? GeneralUtility::getFileAbsFileName($path) : '',
        );
    }
}
