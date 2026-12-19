<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Reads the configuration of the documents from the site settings below
 * extcode.cartPdf, which the site sets of cart_pdf define.
 */
final readonly class DocumentTypeConfigurations
{
    public function __construct(
        private SiteFinder $siteFinder,
    ) {}

    /**
     * Document types without settings are left out.
     *
     * @return list<DocumentTypeConfiguration>
     */
    public function findAll(): array
    {
        $documentTypeConfigurations = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $settings = $this->getSettings($site);
            foreach (SettingsArray::getArrays($settings) as $documentType => $documentSettings) {
                if ($documentType !== 'view' && $documentSettings !== []) {
                    $documentTypeConfigurations[] = new DocumentTypeConfiguration(
                        $site,
                        $documentType,
                        $documentSettings,
                        SettingsArray::getArray($settings, 'view'),
                    );
                }
            }
        }

        return $documentTypeConfigurations;
    }

    /**
     * @param string $documentType e.g. invoice or creditNote
     * @throws \RuntimeException if the storage page of the order is in no site
     */
    public function findForOrderItem(OrderItem $orderItem, string $documentType): DocumentTypeConfiguration
    {
        $pageId = (int)$orderItem->getPid();
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException $exception) {
            throw new \RuntimeException(
                sprintf('The storage page %d of the order is in no site, so the documents have no configuration.', $pageId),
                1797710001,
                $exception
            );
        }

        $settings = $this->getSettings($site);

        return new DocumentTypeConfiguration(
            $site,
            $documentType,
            SettingsArray::getArray($settings, $documentType),
            SettingsArray::getArray($settings, 'view'),
        );
    }

    /**
     * @return array<mixed>
     */
    private function getSettings(Site $site): array
    {
        return SettingsArray::getArray($site->getSettings()->getAll(), 'extcode', 'cartPdf');
    }
}
