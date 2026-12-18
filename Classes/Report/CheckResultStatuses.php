<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Report;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Configuration\Check\CheckResult;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;

final class CheckResultStatuses
{
    /**
     * @param list<CheckResult> $results
     * @return array<string, Status>
     */
    public static function fromResults(array $results): array
    {
        $statuses = [];
        foreach ($results as $result) {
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
