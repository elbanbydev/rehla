<?php

declare(strict_types=1);

namespace Stepwise\Data;

/**
 * Where one user stands in one journey: three ordered step lists.
 */
final class UserProgress
{
    /**
     * @param  list<string>  $completedSteps  Steps finished, in journey order.
     * @param  list<string>  $startedSteps  Steps started but not finished, in journey order.
     * @param  list<string>  $notStartedSteps  Steps never started, in journey order.
     */
    public function __construct(
        public readonly array $completedSteps,
        public readonly array $startedSteps,
        public readonly array $notStartedSteps,
    ) {}

    public function hasWorkInProgress(): bool
    {
        return $this->startedSteps !== [];
    }

    /**
     * The next step the user has never started, in journey order.
     */
    public function nextNotStartedStep(): ?string
    {
        return $this->notStartedSteps[0] ?? null;
    }
}
