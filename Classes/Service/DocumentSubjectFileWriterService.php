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
use Extcode\Cart\Domain\Order\Document\DocumentSubject;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNotePdfRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use InvalidArgumentException;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/**
 * Stores the document of a subject, e.g. the credit note of a refund, and
 * attaches it to the subject instead of the order item.
 */
final readonly class DocumentSubjectFileWriterService implements DocumentSubjectFileWriterServiceInterface
{
    public function __construct(
        private ConfigurationManagerInterface $configurationManager,
        private FileServiceInterface $fileService,
        private CreditNotePdfRepository $creditNotePdfRepository,
    ) {}

    /**
     * @throws InvalidArgumentException
     */
    public function writeContentOfSubjectToFile(OrderItem $orderItem, DocumentSubject $documentSubject, string $fileContent): void
    {
        if (!$documentSubject instanceof Refund) {
            throw new InvalidArgumentException(
                'Documents of the type ' . $documentSubject->getDocumentType() . ' can not be attached.',
                1796800001
            );
        }

        $pdfType = $documentSubject->getDocumentType();
        $configuration = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
            'CartPdf'
        );
        $pdfSettings = $configuration[$pdfType . 'Pdf'] ?? [];

        $targetFolder = $this->fileService->getFolder(is_array($pdfSettings) ? $pdfSettings : [], $orderItem, $pdfType);
        if ($targetFolder === null) {
            return;
        }

        $file = $targetFolder->createFile(uniqid('PdfServiceTempFile_') . '.pdf');
        $file->setContents($fileContent);
        $file->rename($documentSubject->getDocumentNumber() . '.pdf');

        $this->creditNotePdfRepository->add($documentSubject, $file);
    }
}
