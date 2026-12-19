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
use Extcode\CartPdf\Tests\Functional\TypedServices;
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
    use SiteWithDocumentFolders;
    use TestingFramework;
    use TypedServices;

    protected array $coreExtensionsToLoad = [
        'reports',
    ];

    protected array $testExtensionsToLoad = [
        'extcode/cart',
        'extcode/cart-pdf',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSiteWithDocumentFolders();
    }

    #[Test]
    public function documentTypesOfTheSitesAreOkWithTheDefaultConfiguration(): void
    {
        self::assertSame(
            [
                'Fonts of tecnickcom/tc-lib-pdf-font' => ContextualFeedbackSeverity::OK,
                'Site "main": order' => ContextualFeedbackSeverity::OK,
                'Site "main": invoice' => ContextualFeedbackSeverity::OK,
                'Site "main": delivery' => ContextualFeedbackSeverity::OK,
                'Site "main": creditNote' => ContextualFeedbackSeverity::OK,
            ],
            array_map(static fn(CheckResult $result): ContextualFeedbackSeverity => $result->severity, $this->check())
        );
    }

    #[Test]
    public function missingFontIsReported(): void
    {
        $this->writeDocumentSettings(['invoice.font' => 'missingfont']);

        $result = $this->check()['Site "main": invoice'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('"missingfont"', $result->problems[0]);
    }

    #[Test]
    public function missingFontPathIsReported(): void
    {
        $this->writeDocumentSettings(['invoice.fontPath' => 'EXT:cart_pdf/Resources/Private/Fonts/']);

        $result = $this->check()['Site "main": invoice'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertSame(['The fontPath "EXT:cart_pdf/Resources/Private/Fonts/" does not exist.'], $result->problems);
    }

    #[Test]
    public function missingStylesOfAFontInTheFontPathAreAWarning(): void
    {
        $fontPath = $this->instancePath . '/fonts/';
        GeneralUtility::mkdir_deep($fontPath);
        $dejaVuPath = dirname(__DIR__, 4) . '/.Build/vendor/tecnickcom/tc-lib-pdf-font/target/fonts/dejavu/';
        foreach (['dejavusans.json', 'dejavusansb.json', 'dejavusans.z', 'dejavusansb.z', 'dejavusans.ctg.z', 'dejavusansb.ctg.z'] as $file) {
            copy($dejaVuPath . $file, $fontPath . $file);
        }
        $this->writeDocumentSettings(['invoice.font' => 'dejavusans', 'invoice.fontPath' => $fontPath]);

        $result = $this->check()['Site "main": invoice'];

        self::assertSame(ContextualFeedbackSeverity::WARNING, $result->severity);
        self::assertSame(
            [
                'The fontPath "' . $fontPath . '" contains no file "dejavusansi.json", the text in this style is written with the regular font.',
                'The fontPath "' . $fontPath . '" contains no file "dejavusansbi.json", the text in this style is written with the regular font.',
            ],
            $result->problems
        );
    }

    #[Test]
    public function missingStylesheetIsReported(): void
    {
        $this->writeDocumentSettings(['invoice.stylesheets.20' => 'EXT:cart_pdf/Missing.css']);

        $result = $this->check()['Site "main": invoice'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('"EXT:cart_pdf/Missing.css"', $result->problems[0]);
    }

    #[Test]
    public function missingFileIsReported(): void
    {
        $this->writeDocumentSettings(['invoice.header.html.logo.file' => 'EXT:cart_pdf/Missing.png']);

        $result = $this->check()['Site "main": invoice'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertSame(['The file "EXT:cart_pdf/Missing.png" does not exist.'], $result->problems);
    }

    #[Test]
    public function missingStorageFolderIsReported(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/tx_cart/delivery_pdf');

        $result = $this->check()['Site "main": delivery'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $result->severity);
        self::assertStringContainsString('"tx_cart/delivery_pdf" does not exist', $result->problems[0]);
    }

    #[Test]
    public function commandIsRegistered(): void
    {
        self::assertTrue($this->getService(CommandRegistry::class)->has('cart_pdf:check'));
    }

    #[Test]
    public function commandFailsIfAProblemIsFound(): void
    {
        $this->writeDocumentSettings(['invoice.font' => 'missingfont']);

        $commandTester = new CommandTester(new CheckConfigurationCommand($this->getService(ConfigurationChecker::class)));
        $commandTester->execute([]);

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode());
        self::assertStringContainsString('Site "main": invoice', $commandTester->getDisplay());
    }

    #[Test]
    public function commandSucceedsWithoutProblems(): void
    {
        $commandTester = new CommandTester(new CheckConfigurationCommand($this->getService(ConfigurationChecker::class)));
        $commandTester->execute([]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    #[Test]
    public function statusReportShowsTheProblems(): void
    {
        $this->writeDocumentSettings(['invoice.header.html.logo.file' => 'EXT:cart_pdf/<Missing>.png']);

        $status = (new ConfigurationStatus($this->getService(ConfigurationChecker::class)))->getStatus()['Site "main": invoice'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        self::assertSame('The file &quot;EXT:cart_pdf/&lt;Missing&gt;.png&quot; does not exist.', $status->getMessage());
    }

    /**
     * @return array<string, CheckResult>
     */
    private function check(): array
    {
        $results = [];
        foreach ($this->getService(ConfigurationChecker::class)->check() as $result) {
            $results[$result->title] = $result;
        }

        return $results;
    }
}
