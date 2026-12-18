<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Report;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Configuration\Check\ConfigurationChecker;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Shows the result of the ConfigurationChecker in the status report of the
 * module System > Reports, which requires typo3/cms-reports.
 */
final readonly class ConfigurationStatus implements StatusProviderInterface
{
    public function __construct(
        private ConfigurationChecker $configurationChecker,
    ) {}

    public function getLabel(): string
    {
        return 'Cart PDF';
    }

    /**
     * @return array<string, Status>
     */
    public function getStatus(): array
    {
        $statuses = [];
        foreach ($this->configurationChecker->check() as $result) {
            $statuses[$result->title] = new Status(
                $result->title,
                $result->severity === ContextualFeedbackSeverity::OK ? 'OK' : sprintf('%d problem(s)', count($result->problems)),
                implode('<br>', array_map(htmlspecialchars(...), $result->problems)),
                $result->severity,
            );
        }

        return $statuses;
    }
}
