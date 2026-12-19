<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\Configuration;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\CartPdf\Configuration\DocumentTypeConfiguration;
use Extcode\CartPdf\Configuration\DocumentTypeConfigurations;
use Extcode\CartPdf\Tests\Functional\SiteWithDocumentSets;
use Extcode\CartPdf\Tests\Functional\TypedServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(DocumentTypeConfigurations::class)]
#[CoversClass(DocumentTypeConfiguration::class)]
final class DocumentTypeConfigurationsTest extends FunctionalTestCase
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

        $this->importPHPDataSet(__DIR__ . '/../Fixtures/BaseDatabase.php');
        $this->createSiteWithDocumentSets();
    }

    #[Test]
    public function theSiteSetsProvideTheDefaults(): void
    {
        $configuration = $this->findForOrderItemOnPage(1, 'invoice');

        self::assertSame('main', $configuration->site->getIdentifier());
        self::assertSame('InvoicePdf', $configuration->getTemplateFolder());
        self::assertSame('tx_cart/invoice_pdf', $configuration->settings['storageFolder']);
        self::assertSame(30, self::getSetting($configuration->settings, 'header.margin'));
        self::assertTrue(self::getSetting($configuration->settings, 'body.order.summary.fields.total.gross'));
        self::assertSame(['EXT:cart_pdf/Resources/Private/Templates/'], $configuration->viewSettings['templateRootPaths']);
    }

    #[Test]
    public function theSettingsOfTheSiteOverrideTheDefaults(): void
    {
        $this->writeDocumentSettings([
            'invoice.header.margin' => 35,
            'invoice.letterhead.html.customerNumber.positionX' => 130,
        ]);

        $settings = $this->findForOrderItemOnPage(1, 'invoice')->settings;

        self::assertSame(35, self::getSetting($settings, 'header.margin'));
        self::assertSame(30, self::getSetting($this->findForOrderItemOnPage(1, 'order')->settings, 'header.margin'));
        self::assertSame(130, self::getSetting($settings, 'letterhead.html.customerNumber.positionX'), 'A part without definition is added.');
        self::assertSame(46, self::getSetting($settings, 'letterhead.html.envelopeAddress.positionY'));
    }

    #[Test]
    public function aValueOfTheWrongTypeIsRevertedToTheDefault(): void
    {
        $this->writeDocumentSettings(['invoice.header.margin' => '30mm']);

        self::assertSame(30, self::getSetting($this->findForOrderItemOnPage(1, 'invoice')->settings, 'header.margin'));
    }

    #[Test]
    public function findAllReturnsTheDocumentTypesOfTheSites(): void
    {
        self::assertSame(
            ['order', 'invoice', 'delivery', 'creditNote'],
            array_map(
                static fn(DocumentTypeConfiguration $configuration): string => $configuration->documentType,
                $this->getService(DocumentTypeConfigurations::class)->findAll()
            )
        );
    }

    #[Test]
    public function anOrderOutsideOfTheSitesHasNoConfiguration(): void
    {
        $this->expectExceptionObject(new \RuntimeException(
            'The storage page 99 of the order is in no site, so the documents have no configuration.',
            1797710001
        ));

        $this->findForOrderItemOnPage(99, 'invoice');
    }

    /**
     * @param int<0, max> $pageId
     */
    private function findForOrderItemOnPage(int $pageId, string $documentType): DocumentTypeConfiguration
    {
        $orderItem = new OrderItem();
        $orderItem->setPid($pageId);

        return $this->getService(DocumentTypeConfigurations::class)->findForOrderItem($orderItem, $documentType);
    }

    /**
     * @param array<mixed> $settings
     */
    private static function getSetting(array $settings, string $path): mixed
    {
        return ArrayUtility::getValueByPath($settings, $path, '.');
    }
}
