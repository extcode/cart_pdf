<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Service;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\Cart\Domain\Repository\Order\ItemRepository as OrderItemRepository;
use Extcode\CartPdf\Configuration\DocumentTypeConfigurations;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;

readonly class FileWriterService implements FileWriterServiceInterface
{
    public function __construct(
        private OrderItemRepository $orderItemRepository,
        private PersistenceManager $persistenceManager,
        private ResourceFactory $resourceFactory,
        private FileServiceInterface $fileService,
        private DocumentTypeConfigurations $documentTypeConfigurations,
    ) {}

    public function writeContentToFile(OrderItem $orderItem, string $pdfType, string $fileContent): void
    {
        $settings = $this->documentTypeConfigurations->findForOrderItem($orderItem, $pdfType)->settings;
        $targetFolder = $this->fileService->getFolder($settings, $orderItem, $pdfType);
        if (is_null($targetFolder)) {
            return;
        }

        $file = $targetFolder->createFile(
            uniqid('PdfServiceTempFile_') . '.pdf'
        );
        $file->setContents($fileContent);
        $file->rename(
            $this->fileService->getFilename($settings, $orderItem, $pdfType)
        );

        $addPdfFunction = 'add' . ucfirst($pdfType) . 'Pdf';
        $orderItem->{$addPdfFunction}(
            $this->createFileReferenceFromFalFileObject($file)
        );

        $this->orderItemRepository->update($orderItem);
        $this->persistenceManager->persistAll();
    }

    private function createFileReferenceFromFalFileObject(File $file): FileReference
    {
        $falFileReference = $this->resourceFactory->createFileReferenceObject(
            [
                'uid_local' => $file->getUid(),
                'uid_foreign' => StringUtility::getUniqueId('NEW_'),
                'uid' => StringUtility::getUniqueId('NEW_'),
                'crop' => null,
            ]
        );

        $fileReference = GeneralUtility::makeInstance(
            FileReference::class
        );

        $fileReference->setOriginalResource($falFileReference);

        return $fileReference;
    }
}
