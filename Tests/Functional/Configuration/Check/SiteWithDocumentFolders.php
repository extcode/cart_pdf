<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Tests\Functional\SiteWithDocumentSets;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A site on the root page of BaseDatabase with the storage of
 * BackendUserAndFileStorage and the folders of the documents.
 */
trait SiteWithDocumentFolders
{
    use SiteWithDocumentSets;

    private const DOCUMENT_TYPES = ['order', 'invoice', 'delivery', 'credit_note'];

    private function setUpSiteWithDocumentFolders(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/BackendUserAndFileStorage.php');
        $this->setUpBackendUser(1);

        foreach (self::DOCUMENT_TYPES as $documentType) {
            GeneralUtility::mkdir_deep($this->instancePath . '/fileadmin/tx_cart/' . $documentType . '_pdf');
        }

        $this->createSiteWithDocumentSets();
    }
}
