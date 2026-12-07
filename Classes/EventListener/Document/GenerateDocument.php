<?php

declare(strict_types=1);

namespace Extcode\CartPdf\EventListener\Document;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Event\Document\GenerateDocumentEvent;
use Extcode\CartPdf\Service\DocumentRenderServiceInterface;
use Extcode\CartPdf\Service\DocumentSubjectFileWriterServiceInterface;
use Extcode\CartPdf\Service\DocumentSubjectRenderServiceInterface;
use Extcode\CartPdf\Service\FileWriterServiceInterface;

/**
 * Generates the document requested in the order backend module of cart and
 * attaches it to the order item, or to its subject, e.g. the credit note to
 * the refund. Persisting the order item is left to cart.
 */
final readonly class GenerateDocument
{
    public function __construct(
        private DocumentRenderServiceInterface $documentRenderService,
        private FileWriterServiceInterface $fileWriterService,
        private DocumentSubjectRenderServiceInterface $documentSubjectRenderService,
        private DocumentSubjectFileWriterServiceInterface $documentSubjectFileWriterService,
    ) {}

    public function __invoke(GenerateDocumentEvent $event): void
    {
        $orderItem = $event->getOrderItem();
        $documentSubject = $event->getDocumentSubject();

        if ($documentSubject !== null) {
            $this->documentSubjectFileWriterService->writeContentOfSubjectToFile(
                $orderItem,
                $documentSubject,
                $this->documentSubjectRenderService->renderDocumentOfSubject($orderItem, $documentSubject)
            );
            return;
        }

        $documentType = $event->getType();

        $this->fileWriterService->writeContentToFile(
            $orderItem,
            $documentType,
            $this->documentRenderService->renderDocument($orderItem, $documentType)
        );
    }
}
