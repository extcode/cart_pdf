<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Report;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Configuration\Check\AccessChecker;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Shows the result of the AccessChecker in the status report of the
 * module System > Reports, which requires typo3/cms-reports.
 */
final readonly class AccessStatus implements StatusProviderInterface
{
    public function __construct(
        private AccessChecker $accessChecker,
    ) {}

    public function getLabel(): string
    {
        return 'Cart PDF: access to the documents';
    }

    /**
     * @return array<string, Status>
     */
    public function getStatus(): array
    {
        return CheckResultStatuses::fromResults($this->accessChecker->check());
    }
}
