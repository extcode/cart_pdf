<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Command;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Configuration\Check\CheckResult;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

final class CheckResultWriter
{
    /**
     * Writes the results and returns the exit code: only errors let the
     * command fail, e.g. to stop a deployment.
     *
     * @param list<CheckResult> $results
     */
    public static function write(SymfonyStyle $io, array $results): int
    {
        $hasErrors = false;
        foreach ($results as $result) {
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
