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
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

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

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return CheckResultWriter::write(new SymfonyStyle($input, $output), $this->configurationChecker->check());
    }
}
