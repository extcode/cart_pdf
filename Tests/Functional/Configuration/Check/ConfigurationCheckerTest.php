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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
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
                'Site "main": invoicePdf' => ContextualFeedbackSeverity::OK,
                'Site "main": deliveryPdf' => ContextualFeedbackSeverity::OK,
                'Site "main": creditNotePdf' => ContextualFeedbackSeverity::OK,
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
    public function commandIsRegistered(): void
    {
        self::assertTrue($this->get(CommandRegistry::class)->has('cart_pdf:check'));
    }

    #[Test]
    public function commandFailsIfAProblemIsFound(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.font = missingfont']);

        $commandTester = new CommandTester(new CheckConfigurationCommand($this->get(ConfigurationChecker::class)));
        $commandTester->execute([]);

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode());
        self::assertStringContainsString('Site "main": invoicePdf', $commandTester->getDisplay());
    }

    #[Test]
    public function commandSucceedsWithoutProblems(): void
    {
        $commandTester = new CommandTester(new CheckConfigurationCommand($this->get(ConfigurationChecker::class)));
        $commandTester->execute([]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    #[Test]
    public function statusReportShowsTheProblems(): void
    {
        $this->addTypoScript(['module.tx_cartpdf.invoicePdf.header.html.logo.file = EXT:cart_pdf/<Missing>.png']);

        $status = (new ConfigurationStatus($this->get(ConfigurationChecker::class)))->getStatus()['Site "main": invoicePdf'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        self::assertSame('The file &quot;EXT:cart_pdf/&lt;Missing&gt;.png&quot; does not exist.', $status->getMessage());
    }

    /**
     * @return array<string, CheckResult>
     */
    private function check(): array
    {
        $results = [];
        foreach ($this->get(ConfigurationChecker::class)->check() as $result) {
            $results[$result->title] = $result;
        }

        return $results;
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
