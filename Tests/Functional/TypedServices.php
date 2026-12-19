<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * @phpstan-require-extends FunctionalTestCase
 */
trait TypedServices
{
    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    private function getService(string $id): object
    {
        $service = $this->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
