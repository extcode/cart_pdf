<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

final readonly class CheckResult
{
    /**
     * @param list<string> $problems
     */
    public function __construct(
        public string $title,
        public ContextualFeedbackSeverity $severity,
        public array $problems = [],
    ) {}

    /**
     * @param list<string> $problems
     */
    public static function fromProblems(string $title, array $problems): self
    {
        return new self(
            $title,
            $problems === [] ? ContextualFeedbackSeverity::OK : ContextualFeedbackSeverity::ERROR,
            $problems,
        );
    }
}
