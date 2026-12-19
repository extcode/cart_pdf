<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Unit\Configuration;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Configuration\SettingsArray;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SettingsArray::class)]
final class SettingsArrayTest extends UnitTestCase
{
    #[Test]
    public function getArrayReturnsTheArrayBelowThePath(): void
    {
        $settings = ['body' => ['order' => ['spacingY' => '5']]];

        self::assertSame(['spacingY' => '5'], SettingsArray::getArray($settings, 'body', 'order'));
    }

    #[Test]
    public function getArrayReturnsAnEmptyArrayForAMissingPathOrAValue(): void
    {
        $settings = ['body' => ['order' => '5']];

        self::assertSame([], SettingsArray::getArray($settings, 'header'));
        self::assertSame([], SettingsArray::getArray($settings, 'body', 'order'));
        self::assertSame([], SettingsArray::getArray($settings, 'body', 'order', 'spacingY'));
    }

    #[Test]
    public function getArraysReturnsTheArraysWithStringKeys(): void
    {
        $settings = ['line' => [10 => ['x1' => '15'], 'width' => '0.5', 20 => ['x1' => '20']]];

        $keys = [];
        $arrays = [];
        foreach (SettingsArray::getArrays($settings, 'line') as $key => $array) {
            $keys[] = $key;
            $arrays[] = $array;
        }

        self::assertSame(['10', '20'], $keys);
        self::assertSame([['x1' => '15'], ['x1' => '20']], $arrays);
    }

    public static function floatDataProvider(): \Generator
    {
        yield 'number' => ['12.5', 12.5];
        yield 'integer' => [12, 12.0];
        yield 'number with unit' => ['30mm', 30.0];
        yield 'negative number' => ['-1.5', -1.5];
        yield 'missing' => [null, 7.0];
        yield 'empty' => ['', 7.0];
        yield 'text' => ['large', 7.0];
        yield 'array' => [['30'], 7.0];
    }

    #[Test]
    #[DataProvider('floatDataProvider')]
    public function getFloatReadsTheLeadingNumber(mixed $value, float $expected): void
    {
        self::assertSame($expected, SettingsArray::getFloat(['value' => $value], 'value', 7.0));
    }

    #[Test]
    public function getIntReadsTheLeadingNumber(): void
    {
        self::assertSame(3, SettingsArray::getInt(['value' => '3'], 'value'));
        self::assertSame(30, SettingsArray::getInt(['value' => '30mm'], 'value'));
        self::assertSame(1, SettingsArray::getInt(['value' => 'one'], 'value', 1));
    }

    #[Test]
    public function getStringReturnsScalarValuesAsString(): void
    {
        self::assertSame('tx_cart/invoice_pdf', SettingsArray::getString(['value' => 'tx_cart/invoice_pdf'], 'value'));
        self::assertSame('2', SettingsArray::getString(['value' => 2], 'value'));
        self::assertSame('default', SettingsArray::getString(['value' => ['2']], 'value', 'default'));
        self::assertSame('default', SettingsArray::getString([], 'value', 'default'));
    }
}
