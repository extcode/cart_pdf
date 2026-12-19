<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\Fixtures;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;

/**
 * Answers requests like a web server, which serves the files of the given
 * public directory, denies the access or is not reachable.
 */
final class FakeWebServer extends RequestFactory
{
    public readonly RequestedUrls $requestedUrls;

    private function __construct(
        private readonly string $publicPath,
        private readonly bool $deniesAccess,
        private readonly bool $isReachable,
    ) {
        $this->requestedUrls = new RequestedUrls();
    }

    public static function serving(string $publicPath): self
    {
        return new self($publicPath, false, true);
    }

    public static function denyingAccess(): self
    {
        return new self('', true, true);
    }

    public static function unreachable(): self
    {
        return new self('', false, false);
    }

    /**
     * @param array<mixed> $options
     */
    public function request(string $uri, string $method = 'GET', array $options = [], ?string $context = null): ResponseInterface
    {
        $this->requestedUrls->urls[] = $uri;

        if (!$this->isReachable) {
            throw new \RuntimeException('Could not resolve host', 1797700001);
        }

        if ($this->deniesAccess) {
            return new Response('php://temp', 403);
        }

        $file = $this->publicPath . parse_url($uri, PHP_URL_PATH);
        if (!is_file($file)) {
            return new Response('php://temp', 404);
        }

        $body = new Stream('php://temp', 'rw');
        $body->write((string)file_get_contents($file));

        return new Response($body, 200);
    }
}
