<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

final readonly class DocumentTypeConfigurations
{
    public function __construct(
        private SiteFinder $siteFinder,
        private ConfigurationManagerInterface $configurationManager,
    ) {}

    /**
     * The documents are rendered in the backend with the configuration of the
     * page, so the configuration of the root page of each site is used.
     * Document types without configuration are left out.
     *
     * @return list<DocumentTypeConfiguration>
     */
    public function findAll(): array
    {
        $documentTypeConfigurations = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $this->configurationManager->setRequest(
                (new ServerRequest('https://localhost/typo3/'))
                    ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                    ->withQueryParams(['id' => $site->getRootPageId()])
            );
            $configuration = $this->configurationManager->getConfiguration(
                ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
                'CartPdf'
            );

            foreach ($configuration as $documentType => $settings) {
                if (is_string($documentType) && str_ends_with($documentType, 'Pdf') && is_array($settings) && $settings !== []) {
                    $documentTypeConfigurations[] = new DocumentTypeConfiguration($site, $documentType, $settings);
                }
            }
        }

        return $documentTypeConfigurations;
    }
}
