<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\Fixtures;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * Records the requested URLs of the FakeWebServer. With TYPO3 v14 the
 * FakeWebServer has to be readonly like the RequestFactory it extends.
 */
final class RequestedUrls
{
    /**
     * @var list<string>
     */
    public array $urls = [];
}
