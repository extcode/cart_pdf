<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The TypoScript settings of a document type, e.g. invoicePdf, of a site.
 */
final readonly class DocumentTypeConfiguration
{
    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(
        public Site $site,
        public string $documentType,
        public array $settings,
    ) {}

    public function getTitle(): string
    {
        return sprintf('Site "%s": %s', $this->site->getIdentifier(), $this->documentType);
    }
}
