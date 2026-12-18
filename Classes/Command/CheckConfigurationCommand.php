<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Command;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Configuration\Check\ConfigurationChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

#[AsCommand(
    name: 'cart_pdf:check',
    description: 'Checks the configuration of the documents of all sites, e.g. whether the fonts are available.',
)]
final class CheckConfigurationCommand extends Command
{
    public function __construct(
        private readonly ConfigurationChecker $configurationChecker,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'no-http',
            null,
            InputOption::VALUE_NONE,
            'Does not request a probe file to check whether the documents in a public storage can be accessed from outside.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $hasErrors = false;
        foreach ($this->configurationChecker->check(!$input->getOption('no-http')) as $result) {
            $hasErrors = $hasErrors || $result->severity === ContextualFeedbackSeverity::ERROR;
            $message = $result->title . ($result->problems === [] ? '' : ":\n - " . implode("\n - ", $result->problems));
            match ($result->severity) {
                ContextualFeedbackSeverity::ERROR => $io->error($message),
                ContextualFeedbackSeverity::WARNING => $io->warning($message),
                default => $io->writeln('<info>OK</info> ' . $message),
            };
        }

        return $hasErrors ? Command::FAILURE : Command::SUCCESS;
    }
}
