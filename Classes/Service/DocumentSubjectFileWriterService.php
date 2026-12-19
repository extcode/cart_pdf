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
use Extcode\CartPdf\Configuration\DocumentTypeConfigurations;
use InvalidArgumentException;

/**
 * Stores the document of a subject, e.g. the credit note of a refund, and
 * attaches it to the subject instead of the order item.
 */
final readonly class DocumentSubjectFileWriterService implements DocumentSubjectFileWriterServiceInterface
{
    public function __construct(
        private FileServiceInterface $fileService,
        private DocumentTypeConfigurations $documentTypeConfigurations,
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
        $pdfSettings = $this->documentTypeConfigurations->findForOrderItem($orderItem, $pdfType)->settings;
        $targetFolder = $this->fileService->getFolder($pdfSettings, $orderItem, $pdfType);
        if ($targetFolder === null) {
            return;
        }

        $file = $targetFolder->createFile(uniqid('PdfServiceTempFile_') . '.pdf');
        $file->setContents($fileContent);
        $file->rename($documentSubject->getDocumentNumber() . '.pdf');

        $this->creditNotePdfRepository->add($documentSubject, $file);
    }
}
