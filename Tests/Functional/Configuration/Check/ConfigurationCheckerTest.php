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
use Extcode\CartPdf\Command\CheckConfigurationCommand;
use Extcode\CartPdf\Configuration\Check\CheckResult;
use Extcode\CartPdf\Configuration\Check\ConfigurationChecker;
use Extcode\CartPdf\Report\ConfigurationStatus;
use Extcode\CartPdf\Tests\Functional\Fixtures\FakeWebServer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ConfigurationChecker::class)]
#[CoversClass(CheckConfigurationCommand::class)]
#[CoversClass(ConfigurationStatus::class)]
final class ConfigurationCheckerTest extends FunctionalTestCase
{
    use TestingFramework;

    protected array $coreExtensionsToLoad = [
        'reports',
    ];

    protected array $testExtensionsToLoad = [
        'extcode/cart',
        'extcode/cart-pdf',
    ];

    private const DOCUMENT_TYPES = ['order', 'invoice', 'delivery', 'credit_note'];

    protected function setUp(): void
    {
        parent::setUp();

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

    #[Test]
    public function documentTypesOfTheSitesAreOkWithTheDefaultConfiguration(): void
    {
        $results = $this->check();

        self::assertSame(
            [
                'Fonts of tecnickcom/tc-lib-pdf-font' => ContextualFeedbackSeverity::OK,
                'Site "main": orderPdf' => ContextualFeedbackSeverity::OK,
                'Site "main": orderPdf, access to the documents from outside' => ContextualFeedbackSeverity::OK,
                'Site "main": invoicePdf' => ContextualFeedbackSeverity::OK,
                'Site "main": invoicePdf, access to the documents from outside' => ContextualFeedbackSeverity::OK,
                'Site "main": deliveryPdf' => ContextualFeedbackSeverity::OK,
                'Site "main": deliveryPdf, access to the documents from outside' => ContextualFeedbackSeverity::OK,
                'Site "main": creditNotePdf' => ContextualFeedbackSeverity::OK,
                'Site "main": creditNotePdf, access to the documents from outside' => ContextualFeedbackSeverity::OK,
            ],
            array_map(static fn(CheckResult $result): ContextualFeedbackSeverity => $result->severity, $results)
        );
    }

    #[Test]
    public function missingFontIsReported(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.font = missingfont']);

        $result = $this->check()['Site "main": invoicePdf'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('"missingfont"', $result->problems[0]);
    }

    #[Test]
    public function missingFontPathIsReported(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.fontPath = EXT:cart_pdf/Resources/Private/Fonts/']);

        $result = $this->check()['Site "main": invoicePdf'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertSame(['The fontPath "EXT:cart_pdf/Resources/Private/Fonts/" does not exist.'], $result->problems);
    }

    #[Test]
    public function missingStylesheetIsReported(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.stylesheets.20 = EXT:cart_pdf/Missing.css']);

        $result = $this->check()['Site "main": invoicePdf'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('"EXT:cart_pdf/Missing.css"', $result->problems[0]);
    }

    #[Test]
    public function missingFileIsReported(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.header.html.logo.file = EXT:cart_pdf/Missing.png']);

        $result = $this->check()['Site "main": invoicePdf'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertSame(['The file "EXT:cart_pdf/Missing.png" does not exist.'], $result->problems);
    }

    #[Test]
    public function missingStorageFolderIsReported(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/tx_cart/delivery_pdf');

        $result = $this->check()['Site "main": deliveryPdf'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('"tx_cart/delivery_pdf" does not exist', $result->problems[0]);
    }

    #[Test]
    public function documentsWhichCanBeDownloadedFromOutsideAreReported(): void
    {
        $webServer = FakeWebServer::serving($this->instancePath);

        $result = $this->check($webServer)['Site "main": invoicePdf, access to the documents from outside'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('"/fileadmin/tx_cart/invoice_pdf/"', $result->problems[0]);
        self::assertStringContainsString('can be accessed from outside', $result->problems[0]);
        self::assertStringStartsWith('https://localhost/fileadmin/tx_cart/invoice_pdf/cart-pdf-access-check-', $webServer->requestedUrls->urls[1]);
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
    public function documentsInAPublicStorageAreReportedIfTheAccessCanNotBeChecked(): void
    {
        $result = $this->check(FakeWebServer::unreachable())['Site "main": invoicePdf, access to the documents from outside'];

        self::assertSame(ContextualFeedbackSeverity::WARNING, $result->severity);
        self::assertStringContainsString('could not be checked: Could not resolve host', $result->problems[0]);
    }

    #[Test]
    public function documentsInAPublicStorageAreReportedWithoutProbeFile(): void
    {
        $webServer = FakeWebServer::serving($this->instancePath);

        $result = $this->check($webServer, false)['Site "main": invoicePdf, access to the documents from outside'];

        self::assertSame(ContextualFeedbackSeverity::WARNING, $result->severity);
        self::assertStringContainsString('unless the web server denies the access', $result->problems[0]);
        self::assertSame([], $webServer->requestedUrls->urls);
    }

    #[Test]
    public function documentsInAStorageWhichIsNotPublicAreOkWithoutRequest(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_file_storage')->update('sys_file_storage', ['is_public' => 0], ['uid' => 1]);
        $webServer = FakeWebServer::serving($this->instancePath);

        $result = $this->check($webServer)['Site "main": invoicePdf, access to the documents from outside'];

        self::assertSame(ContextualFeedbackSeverity::OK, $result->severity);
        self::assertSame([], $webServer->requestedUrls->urls);
    }

    #[Test]
    public function commandWithoutHttpDoesNotRequestAProbeFile(): void
    {
        $webServer = FakeWebServer::serving($this->instancePath);

        $commandTester = new CommandTester(new CheckConfigurationCommand($this->createChecker($webServer)));
        $commandTester->execute(['--no-http' => true]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        self::assertSame([], $webServer->requestedUrls->urls);
    }

    #[Test]
    public function commandIsRegistered(): void
    {
        self::assertTrue($this->get(CommandRegistry::class)->has('cart_pdf:check'));
    }

    #[Test]
    public function commandFailsIfAProblemIsFound(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.font = missingfont']);

        $commandTester = new CommandTester(new CheckConfigurationCommand($this->createChecker(FakeWebServer::denyingAccess())));
        $commandTester->execute([]);

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode());
        self::assertStringContainsString('Site "main": invoicePdf', $commandTester->getDisplay());
    }

    #[Test]
    public function commandSucceedsWithoutProblems(): void
    {
        $commandTester = new CommandTester(new CheckConfigurationCommand($this->createChecker(FakeWebServer::denyingAccess())));
        $commandTester->execute([]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    #[Test]
    public function statusReportShowsTheProblems(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.header.html.logo.file = EXT:cart_pdf/<Missing>.png']);

        $status = (new ConfigurationStatus($this->createChecker(FakeWebServer::denyingAccess())))->getStatus()['Site "main": invoicePdf'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        self::assertSame('The file &quot;EXT:cart_pdf/&lt;Missing&gt;.png&quot; does not exist.', $status->getMessage());
    }

    /**
     * @return array<string, CheckResult>
     */
    private function check(?FakeWebServer $webServer = null, bool $requestProbeFile = true): array
    {
        $results = [];
        foreach ($this->createChecker($webServer ?? FakeWebServer::denyingAccess())->check($requestProbeFile) as $result) {
            $results[$result->title] = $result;
        }

        return $results;
    }

    private function createChecker(FakeWebServer $webServer): ConfigurationChecker
    {
        return new ConfigurationChecker(
            $this->get(SiteFinder::class),
            $this->get(ConfigurationManagerInterface::class),
            $this->get(StorageRepository::class),
            $webServer,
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
