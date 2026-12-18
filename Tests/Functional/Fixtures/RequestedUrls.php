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
 * The FakeWebServer has to be readonly like the RequestFactory it extends,
 * so it records the requested URLs in this object.
 */
final class RequestedUrls
{
    /**
     * @var list<string>
     */
    public array $urls = [];
}
