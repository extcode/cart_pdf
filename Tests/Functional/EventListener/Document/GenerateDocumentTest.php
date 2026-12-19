<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\EventListener\Document;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNotePdfRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Repository\Order\ItemRepository as OrderItemRepository;
use Extcode\Cart\Event\Document\GenerateDocumentEvent;
use Extcode\CartPdf\EventListener\Document\GenerateDocument;
use Extcode\CartPdf\Tests\Functional\SiteWithDocumentSets;
use Extcode\CartPdf\Tests\Functional\TypedServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Dispatches the GenerateDocumentEvent the way the order backend module of
 * cart does and checks that the documents are written to the storage and
 * attached to the order item.
 */
#[CoversClass(GenerateDocument::class)]
final class GenerateDocumentTest extends FunctionalTestCase
{
    use SiteWithDocumentSets;
    use TestingFramework;
    use TypedServices;

    protected array $testExtensionsToLoad = [
        'extcode/cart',
        'extcode/cart-pdf',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/BaseDatabase.php');
        $this->createSiteWithDocumentSets();
        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/OrderItem.php');
        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/BackendUserAndFileStorage.php');
        $this->setUpBackendUser(1);

        foreach (['order', 'invoice', 'delivery', 'credit_note'] as $pdfType) {
            GeneralUtility::mkdir_deep($this->instancePath . '/fileadmin/tx_cart/' . $pdfType . '_pdf');
        }

        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://localhost/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);

        parent::tearDown();
    }

    public static function pdfTypeDataProvider(): \Generator
    {
        yield 'order' => ['order', 'ORD-2026-0815.pdf'];
        yield 'invoice' => ['invoice', 'RE-2026-0042.pdf'];
        yield 'delivery' => ['delivery', 'LS-2026-0007.pdf'];
    }

    #[Test]
    #[DataProvider('pdfTypeDataProvider')]
    public function generatesDocumentAndAttachesItToOrderItem(string $pdfType, string $expectedFileName): void
    {
        $orderItem = $this->getService(OrderItemRepository::class)->findByUid(1);
        self::assertInstanceOf(OrderItem::class, $orderItem);

        $this->getService(EventDispatcherInterface::class)->dispatch(new GenerateDocumentEvent($orderItem, $pdfType));

        $getPdfs = 'get' . ucfirst($pdfType) . 'Pdfs';
        $pdfs = $orderItem->$getPdfs();
        self::assertInstanceOf(ObjectStorage::class, $pdfs);
        self::assertCount(1, $pdfs);

        $pdf = $pdfs->toArray()[0];
        self::assertInstanceOf(FileReference::class, $pdf);
        $file = $pdf->getOriginalResource();
        self::assertSame($expectedFileName, $file->getName());
        self::assertSame('/tx_cart/' . $pdfType . '_pdf/', $file->getParentFolder()->getIdentifier());
        self::assertStringStartsWith('%PDF-', $file->getContents());
    }

    #[Test]
    public function generatesTheCreditNoteAndAttachesItToTheRefund(): void
    {
        $this->importPHPDataSet(__DIR__ . '/../../Fixtures/Refund.php');
        $orderItem = $this->getService(OrderItemRepository::class)->findByUid(1);
        self::assertInstanceOf(OrderItem::class, $orderItem);
        $refund = $this->getService(RefundRepository::class)->findByUid(1);
        self::assertInstanceOf(Refund::class, $refund);

        $this->getService(EventDispatcherInterface::class)->dispatch(
            new GenerateDocumentEvent($orderItem, Refund::DOCUMENT_TYPE, $refund)
        );

        $pdfs = $this->getService(CreditNotePdfRepository::class)->findByRefund($refund);
        self::assertCount(1, $pdfs);
        $file = $pdfs[0]->getOriginalFile();
        self::assertSame('GS-2026-0003.pdf', $file->getName());
        self::assertSame('/tx_cart/credit_note_pdf/', $file->getParentFolder()->getIdentifier());
        self::assertStringStartsWith('%PDF-', $file->getContents());
    }
}
