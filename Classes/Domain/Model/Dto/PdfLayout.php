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

final readonly class PdfLayout
{
    public const DEFAULT_LINE_HEIGHT = 1.25;
    public const DEFAULT_LINE_WIDTH = 0.2;
    public const DEFAULT_CELL_PADDING = 1.0;
    public const DEFAULT_DRAW_COLOR = 'rgb(0,0,0)';

    /**
     * @param float $lineHeight line height of the HTML parts as a factor of the font size
     * @param float $lineWidth width of lines without an own width, in mm
     * @param float $cellPadding left and right padding of the HTML parts, in mm
     * @param string $css stylesheet for all HTML parts
     * @param string $drawColor color of the lines as CSS color, e.g. rgb(0,0,0)
     */
    public function __construct(
        public float $lineHeight = self::DEFAULT_LINE_HEIGHT,
        public float $lineWidth = self::DEFAULT_LINE_WIDTH,
        public float $cellPadding = self::DEFAULT_CELL_PADDING,
        public string $css = '',
        public string $drawColor = self::DEFAULT_DRAW_COLOR,
    ) {}

    /**
     * @param array<string, mixed> $settings
     */
    public static function createFromSettings(array $settings): self
    {
        return new self(
            self::getFloat($settings, 'lineHeight', self::DEFAULT_LINE_HEIGHT),
            self::getFloat($settings, 'lineWidth', self::DEFAULT_LINE_WIDTH),
            self::getFloat($settings, 'cellPadding', self::DEFAULT_CELL_PADDING),
            self::readStylesheets($settings['stylesheets'] ?? []),
            self::getDrawColor($settings['drawColor'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $settings
     */
    private static function getFloat(array $settings, string $key, float $default): float
    {
        $value = $settings[$key] ?? null;

        return is_numeric($value) ? (float)$value : $default;
    }

    /**
     * TypoScript configures the color as "red,green,blue", e.g. "0,0,0".
     */
    private static function getDrawColor(mixed $drawColor): string
    {
        if (!is_string($drawColor) || !preg_match('/^\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*$/', $drawColor, $matches)) {
            return self::DEFAULT_DRAW_COLOR;
        }

        return sprintf('rgb(%d,%d,%d)', min(255, (int)$matches[1]), min(255, (int)$matches[2]), min(255, (int)$matches[3]));
    }

    /**
     * The stylesheets are concatenated in the order of their keys, so a
     * stylesheet with a higher key overrides the rules of the ones before.
     */
    private static function readStylesheets(mixed $stylesheets): string
    {
        if (!is_array($stylesheets)) {
            return '';
        }

        ksort($stylesheets, SORT_NATURAL);

        $css = [];
        foreach ($stylesheets as $stylesheet) {
            if (!is_string($stylesheet) || $stylesheet === '') {
                continue;
            }

            $file = GeneralUtility::getFileAbsFileName($stylesheet);
            if ($file === '' || !is_file($file)) {
                throw new \InvalidArgumentException(
                    sprintf('The stylesheet "%s" of the PDF does not exist.', $stylesheet),
                    1797625425
                );
            }

            // tc-lib-pdf does not remove comments which contain an asterisk, e.g. a
            // multi-line comment, and then ignores the following rule.
            $css[] = (string)preg_replace('#/\*.*?\*/#s', '', (string)file_get_contents($file));
        }

        return implode("\n", $css);
    }
}
