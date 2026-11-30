<?php

namespace App\Exceptions;

use RuntimeException;

class AiBudgetExceededException extends RuntimeException
{
    public function __construct(
        public readonly int $socialAccountId,
        public readonly float $currentSpendUsd,
        public readonly float $capUsd,
    ) {
        parent::__construct(sprintf(
            'Monthly AI spend cap ($%.2f) reached for social account #%d (current: $%.4f).',
            $capUsd,
            $socialAccountId,
            $currentSpendUsd,
        ));
    }
}
