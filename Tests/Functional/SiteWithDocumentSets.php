<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The site "main" on the root page 1 with the site sets of all documents.
 */
trait SiteWithDocumentSets
{
    private function createSiteWithDocumentSets(string $base = 'https://localhost/'): void
    {
        GeneralUtility::makeInstance(SiteWriter::class)->write('main', [
            'rootPageId' => 1,
            'base' => $base,
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
            ],
            'dependencies' => [
                'extcode/cart-pdf-order-pdf',
                'extcode/cart-pdf-invoice-pdf',
                'extcode/cart-pdf-delivery-pdf',
            ],
        ]);
        $this->reloadSites();
    }

    /**
     * @param array<string, mixed> $settings the settings below extcode.cartPdf, e.g. ['invoice.font' => 'times']
     */
    private function writeDocumentSettings(array $settings): void
    {
        $tree = [];
        foreach ($settings as $path => $value) {
            $tree = ArrayUtility::setValueByPath($tree, 'extcode.cartPdf.' . $path, $value, '.');
        }
        GeneralUtility::makeInstance(SiteWriter::class)->writeSettings('main', $tree);
        $this->reloadSites();
    }

    private function reloadSites(): void
    {
        // TYPO3 13 caches the site settings by the config.yaml only, so a
        // changed settings.yaml is read after flushing the cache.
        GeneralUtility::makeInstance(CacheManager::class)->getCache('core')->flush();
        GeneralUtility::makeInstance(SiteFinder::class)->getAllSites(false);
    }
}
