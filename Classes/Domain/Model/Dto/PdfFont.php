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

    /**
     * The styles tc-lib-pdf uses for HTML, e.g. for <b>, <i> or <th>, with
     * the suffix of their font file, e.g. helveticab.json.
     */
    public const STYLES = ['B' => 'b', 'I' => 'i', 'BI' => 'bi'];

    public string $family;

    /**
     * @param string $path directory with own fonts, which are preferred to the fonts of tc-lib-pdf-font
     */
    public function __construct(
        string $family = self::DEFAULT_FAMILY,
        public float $size = self::DEFAULT_SIZE,
        public string $path = '',
    ) {
        $this->family = strtolower($family);
    }

    /**
     * @param array<mixed> $settings
     */
    public static function createFromSettings(array $settings): self
    {
        $family = $settings['font'] ?? null;
        $size = $settings['fontSize'] ?? null;
        $path = $settings['fontPath'] ?? null;

        return new self(
            is_string($family) && $family !== '' ? $family : self::DEFAULT_FAMILY,
            is_numeric($size) && (float)$size > 0 ? (float)$size : self::DEFAULT_SIZE,
            is_string($path) && $path !== '' ? GeneralUtility::getFileAbsFileName($path) : '',
        );
    }

    /**
     * Returns the font file of the style in the path, or an empty string if
     * the path does not contain it.
     *
     * @param ''|value-of<self::STYLES> $styleSuffix
     */
    public function findFile(string $styleSuffix = ''): string
    {
        if ($this->path === '') {
            return '';
        }

        $file = rtrim($this->path, '/') . '/' . $this->family . $styleSuffix . '.json';

        return is_readable($file) ? $file : '';
    }
}
