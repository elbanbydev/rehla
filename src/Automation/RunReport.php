<?php

declare(strict_types=1);

namespace Stepwise\Automation;

/**
 * What one engine run decided. In a dry run nothing is queued.
 */
final class RunReport
{
    /** @var list<array{rule: string, user: int|string, step: string|null, message: string}> */
    public array $sends = [];

    /** @var array<string, int> reason => how many users */
    public array $skipped = [];

    /** @var list<array{rule: string, user: int|string, reason: string}> */
    public array $skips = [];

    public function __construct(public readonly bool $dryRun) {}

    public function send(string $rule, int|string $user, ?string $step, string $message): void
    {
        $this->sends[] = ['rule' => $rule, 'user' => $user, 'step' => $step, 'message' => $message];
    }

    public function skip(string $rule, int|string $user, string $reason): void
    {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;
        $this->skips[] = ['rule' => $rule, 'user' => $user, 'reason' => $reason];
    }
}
