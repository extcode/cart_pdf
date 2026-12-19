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
     * @param list<string> $warnings
     */
    public static function fromProblems(string $title, array $problems, array $warnings = []): self
    {
        return new self(
            $title,
            match (true) {
                $problems !== [] => ContextualFeedbackSeverity::ERROR,
                $warnings !== [] => ContextualFeedbackSeverity::WARNING,
                default => ContextualFeedbackSeverity::OK,
            },
            [...$problems, ...$warnings],
        );
    }
}
