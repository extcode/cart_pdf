<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A site on the root page of BaseDatabase with the storage of
 * BackendUserAndFileStorage and the folders of the documents.
 */
trait SiteWithDocumentFolders
{
    private const DOCUMENT_TYPES = ['order', 'invoice', 'delivery', 'credit_note'];

    private function setUpSiteWithDocumentFolders(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/BackendUserAndFileStorage.php');
        $this->setUpBackendUser(1);

        foreach (self::DOCUMENT_TYPES as $documentType) {
            GeneralUtility::mkdir_deep($this->instancePath . '/fileadmin/tx_cart/' . $documentType . '_pdf');
        }

        GeneralUtility::mkdir_deep($this->instancePath . '/typo3conf/sites/main');
        GeneralUtility::writeFile(
            $this->instancePath . '/typo3conf/sites/main/config.yaml',
            implode("\n", [
                'rootPageId: 1',
                'base: \'https://localhost/\'',
                'languages:',
                '  - languageId: 0',
                '    title: English',
                '    locale: en_US.UTF-8',
                '    base: /',
                '',
            ])
        );
    }

    /**
     * @param list<string> $lines
     */
    private function addTypoScript(array $lines): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_template')->update(
            'sys_template',
            ['config' => implode(PHP_EOL, $lines)],
            ['uid' => 1]
        );
    }
}
