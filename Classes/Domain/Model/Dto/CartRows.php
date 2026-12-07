<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Domain\Model\Dto;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\Cart\Domain\Order\Document\DocumentSubject;

/**
 * The rows of the table of a document: the products of the order, or the
 * lines of the subject of the document, e.g. of the refund of a credit note.
 */
final readonly class CartRows
{
    /**
     * @param list<object> $items
     */
    public function __construct(
        public array $items,
        public string $template,
        public string $itemVariable,
        public string $itemsVariable,
    ) {}

    public static function ofOrderItem(OrderItem $orderItem): self
    {
        return new self(array_values($orderItem->getProducts()->toArray()), 'Product', 'product', 'products');
    }

    public static function ofDocumentSubject(DocumentSubject $documentSubject): self
    {
        return new self($documentSubject->getDocumentLines(), 'Line', 'line', 'lines');
    }
}
