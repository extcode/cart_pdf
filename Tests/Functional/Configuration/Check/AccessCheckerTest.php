<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Tests\Functional\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\CartPdf\Command\CheckAccessCommand;
use Extcode\CartPdf\Configuration\Check\AccessChecker;
use Extcode\CartPdf\Configuration\Check\CheckResult;
use Extcode\CartPdf\Configuration\Check\DocumentTypeConfigurations;
use Extcode\CartPdf\Report\AccessStatus;
use Extcode\CartPdf\Tests\Functional\Fixtures\FakeWebServer;
use Extcode\CartPdf\Tests\Functional\TypedServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(AccessChecker::class)]
#[CoversClass(CheckAccessCommand::class)]
#[CoversClass(AccessStatus::class)]
final class AccessCheckerTest extends FunctionalTestCase
{
    use SiteWithDocumentFolders;
    use TestingFramework;
    use TypedServices;

    private const INVOICE = 'Site "main": invoicePdf';

    protected array $coreExtensionsToLoad = [
        'reports',
    ];

    protected array $testExtensionsToLoad = [
        'extcode/cart',
        'extcode/cart-pdf',
    ];

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['BE'] = ['lockRootPath' => [$this->getPrivateStoragePath()]];

        parent::setUp();

        $this->setUpSiteWithDocumentFolders();
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->getPrivateStoragePath(), true);

        parent::tearDown();
    }

    #[Test]
    public function documentsWhichCanBeDownloadedFromOutsideAreReported(): void
    {
        $webServer = FakeWebServer::serving($this->instancePath);

        $result = $this->check($webServer)[self::INVOICE];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('downloaded from outside at "https://localhost/fileadmin/tx_cart/invoice_pdf/"', $result->problems[0]);
    }

    #[Test]
    public function documentsAreOkIfTheWebServerDeniesTheAccess(): void
    {
        $result = $this->check(FakeWebServer::denyingAccess())[self::INVOICE];

        self::assertSame(ContextualFeedbackSeverity::OK, $result->severity);
    }

    #[Test]
    public function documentsAreReportedIfTheAccessCanNotBeChecked(): void
    {
        $result = $this->check(FakeWebServer::unreachable())[self::INVOICE];

        self::assertSame(ContextualFeedbackSeverity::WARNING, $result->severity);
        self::assertStringContainsString('could not be checked: Could not resolve host', $result->problems[0]);
        self::assertStringContainsString('"/fileadmin/tx_cart/invoice_pdf/", unless the web server denies the access', $result->problems[0]);
    }

    /**
     * The web server delivers the files of the public directory, whether the
     * storage of TYPO3 is public or not.
     */
    #[Test]
    public function documentsOfAStorageWhichIsNotPublicInThePublicDirectoryAreReported(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_file_storage')->update('sys_file_storage', ['is_public' => 0], ['uid' => 1]);
        $webServer = FakeWebServer::serving($this->instancePath);

        $result = $this->check($webServer)[self::INVOICE];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringStartsWith('https://localhost/fileadmin/tx_cart/invoice_pdf/cart-pdf-access-check-', $webServer->requestedUrls->urls[1]);
    }

    #[Test]
    public function documentsOfAStorageWhichIsNotPublicOutsideOfThePublicDirectoryAreOkWithoutRequest(): void
    {
        $this->setUpPrivateStorageForInvoices();
        $webServer = FakeWebServer::serving($this->instancePath);

        $result = $this->check($webServer)[self::INVOICE];

        self::assertSame(ContextualFeedbackSeverity::OK, $result->severity);
        self::assertNotContains(
            true,
            array_map(static fn(string $url): bool => str_contains($url, '/invoice_pdf/'), $webServer->requestedUrls->urls)
        );
    }

    #[Test]
    public function probeFileIsDeletedAfterTheRequest(): void
    {
        $this->check(FakeWebServer::serving($this->instancePath));

        foreach (self::DOCUMENT_TYPES as $documentType) {
            self::assertSame([], glob($this->instancePath . '/fileadmin/tx_cart/' . $documentType . '_pdf/*'));
        }
    }

    #[Test]
    public function documentsAreReportedIfTheBaseOfTheSiteHasNoDomain(): void
    {
        GeneralUtility::writeFile(
            $this->instancePath . '/typo3conf/sites/main/config.yaml',
            "rootPageId: 1\nbase: /\nlanguages:\n  - languageId: 0\n    title: English\n    locale: en_US.UTF-8\n    base: /\n"
        );

        $result = $this->check(FakeWebServer::serving($this->instancePath))[self::INVOICE];

        self::assertSame(ContextualFeedbackSeverity::WARNING, $result->severity);
        self::assertStringContainsString('the base of the site has no domain', $result->problems[0]);
    }

    #[Test]
    public function missingStorageFolderIsReported(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/tx_cart/invoice_pdf');

        $result = $this->check(FakeWebServer::serving($this->instancePath))[self::INVOICE];

        self::assertSame(ContextualFeedbackSeverity::WARNING, $result->severity);
        self::assertStringContainsString('cart_pdf:check', $result->problems[0]);
    }

    #[Test]
    public function commandIsRegistered(): void
    {
        self::assertTrue($this->getService(CommandRegistry::class)->has('cart_pdf:check-access'));
    }

    #[Test]
    public function commandFailsIfDocumentsCanBeDownloadedFromOutside(): void
    {
        $commandTester = new CommandTester(new CheckAccessCommand($this->createChecker(FakeWebServer::serving($this->instancePath))));
        $commandTester->execute([]);

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode());
    }

    #[Test]
    public function commandSucceedsIfTheWebServerDeniesTheAccess(): void
    {
        $commandTester = new CommandTester(new CheckAccessCommand($this->createChecker(FakeWebServer::denyingAccess())));
        $commandTester->execute([]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    #[Test]
    public function statusReportShowsTheDocumentTypes(): void
    {
        $statuses = (new AccessStatus($this->createChecker(FakeWebServer::denyingAccess())))->getStatus();

        self::assertSame(
            ['Site "main": orderPdf', 'Site "main": invoicePdf', 'Site "main": deliveryPdf', 'Site "main": creditNotePdf'],
            array_keys($statuses)
        );
    }

    /**
     * @return array<string, CheckResult>
     */
    private function check(FakeWebServer $webServer): array
    {
        $results = [];
        foreach ($this->createChecker($webServer)->check() as $result) {
            $results[$result->title] = $result;
        }

        return $results;
    }

    private function createChecker(FakeWebServer $webServer): AccessChecker
    {
        return new AccessChecker(
            $this->getService(DocumentTypeConfigurations::class),
            $this->getService(StorageRepository::class),
            $webServer,
        );
    }

    private function setUpPrivateStorageForInvoices(): void
    {
        GeneralUtility::mkdir_deep($this->getPrivateStoragePath() . 'invoice_pdf');
        $this->getConnectionPool()->getConnectionForTable('sys_file_storage')->insert('sys_file_storage', [
            'uid' => 2,
            'pid' => 0,
            'name' => 'private',
            'driver' => 'Local',
            'configuration' => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF">'
                . '<field index="basePath"><value index="vDEF">' . $this->getPrivateStoragePath() . '</value></field>'
                . '<field index="pathType"><value index="vDEF">absolute</value></field>'
                . '<field index="caseSensitive"><value index="vDEF">1</value></field>'
                . '</language></sheet></data></T3FlexForms>',
            'is_browsable' => 1,
            'is_public' => 0,
            'is_writable' => 1,
            'is_online' => 1,
        ]);
        $this->addTypoScript([
            'module.tx_cartpdf.invoicePdf.storageRepository = 2',
            'module.tx_cartpdf.invoicePdf.storageFolder = invoice_pdf',
        ]);
    }

    private function getPrivateStoragePath(): string
    {
        return dirname(__DIR__, 4) . '/.Build/cart_pdf_private_storage/';
    }
}
