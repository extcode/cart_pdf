<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class DocumentTypeConfiguration
{
    /**
     * @param string $documentType e.g. invoice or creditNote
     * @param array<mixed> $settings the site settings below extcode.cartPdf.<documentType>
     * @param array<mixed> $viewSettings the site settings below extcode.cartPdf.view
     */
    public function __construct(
        public Site $site,
        public string $documentType,
        public array $settings,
        public array $viewSettings,
    ) {}

    public function getTitle(): string
    {
        return sprintf('Site "%s": %s', $this->site->getIdentifier(), $this->documentType);
    }

    /**
     * @return string e.g. InvoicePdf
     */
    public function getTemplateFolder(): string
    {
        return ucfirst($this->documentType) . 'Pdf';
    }
}
