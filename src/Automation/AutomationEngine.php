<?php

declare(strict_types=1);

namespace Stepwise\Automation;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Stepwise\Enums\StepStatus;
use Stepwise\Exceptions\AutomationException;
use Stepwise\Models\StepwiseActivity;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Models\StepwiseStepProgress;
use Stepwise\Models\StepwiseTemplate;
use Stepwise\Services\ConsentManager;
use Stepwise\Services\JourneyRegistry;
use Stepwise\Services\WhatsAppLink;

/**
 * Finds users who match an automation rule, runs the safety guards in
 * order, and queues one message per user that passes. Every skip is
 * recorded with its reason. A dry run decides everything and queues nothing.
 */
final class AutomationEngine
{
    public function __construct(
        private readonly RuleRepository $rules,
        private readonly FollowUpSender $sender,
        private readonly ConsentManager $consent,
        private readonly JourneyRegistry $journeys,
    ) {}

    public function run(bool $dryRun = false, ?string $onlyRule = null, ?CarbonInterface $now = null): RunReport
    {
        $report = new RunReport($dryRun);
        $now ??= Carbon::now();

        if (! (bool) Config::get('stepwise.automation.enabled', false)) {
            $report->skip('*', '*', 'automation_disabled');

            return $report;
        }

        if (! $dryRun) {
            $this->cancelStale($now);
        }

        /** @var class-string<Model> $userModel */
        $userModel = (string) Config::get('stepwise.user_model', 'App\\Models\\User');

        if (! class_exists($userModel) || ! is_subclass_of($userModel, Model::class)) {
            return $report;
        }

        $hourly = $this->limit('stepwise.automation.limits.per_hour');
        $daily = $this->limit('stepwise.automation.limits.per_day');
        $usedHour = $this->automaticSince($now->copy()->subHour());
        $usedDay = $this->automaticSince($now->copy()->subDay());
        $perRun = $this->limit('stepwise.automation.limits.per_run');
        $queuedThisRun = 0;

        foreach ($this->rules->all() as $rule) {
            if ($onlyRule !== null && $onlyRule !== $rule->key && $onlyRule !== $rule->name) {
                continue;
            }

            if (! $this->journeys->exists($rule->journey)) {
                $report->skip($rule->key, '*', 'unknown_journey');

                continue;
            }

            $userModel::query()->chunkById(200, function ($users) use (
                $rule, $report, $now, $dryRun, $hourly, $daily, $perRun, &$usedHour, &$usedDay, &$queuedThisRun,
            ): bool {
                $ids = $users->modelKeys();
                $progress = $this->progressFor($ids, $users->first(), $rule->journey);
                $activity = StepwiseActivity::query()
                    ->where('trackable_type', $users->first()?->getMorphClass())
                    ->whereIn('trackable_id', $ids)
                    ->pluck('last_seen_at', 'trackable_id');
                $followUps = StepwiseFollowUp::query()
                    ->where('trackable_type', $users->first()?->getMorphClass())
                    ->whereIn('trackable_id', $ids)
                    ->get()
                    ->groupBy('trackable_id');

                foreach ($users as $user) {
                    $id = $user->getKey();
                    $match = $this->match($rule, $user, $progress[$id] ?? [], $activity[$id] ?? null, $now);

                    if ($match === null) {
                        continue;
                    }

                    $reason = $this->guard($rule, $user, $followUps[$id] ?? collect(), $now);

                    if ($reason === null && $hourly !== null && $usedHour >= $hourly) {
                        $reason = 'rate_limit_hour';
                    }

                    if ($reason === null && $daily !== null && $usedDay >= $daily) {
                        $reason = 'rate_limit_day';
                    }

                    if ($reason === null && $perRun !== null && $queuedThisRun >= $perRun) {
                        $reason = 'rate_limit_run';
                    }

                    if ($reason !== null) {
                        $report->skip($rule->key, $id, $reason);

                        continue;
                    }

                    $message = $this->render($rule, $user, $match);
                    $sendNumber = $this->previousSends($rule, $followUps[$id] ?? collect()) + 1;

                    if (! $dryRun) {
                        try {
                            $this->sender->queue($user, $message, [
                                'template_id' => $rule->templateId,
                                'journey' => $rule->journey,
                                'step' => $match['step'],
                                'rule_id' => $rule->id,
                                'idempotency_key' => "{$rule->key}:user:{$id}:{$match['step']}:{$sendNumber}",
                                'provider_template' => $this->providerTemplate($rule, $user, $match),
                            ]);
                        } catch (UniqueConstraintViolationException) {
                            // Another run queued this exact send first.
                            $report->skip($rule->key, $id, 'duplicate');

                            continue;
                        } catch (AutomationException $e) {
                            $report->skip($rule->key, $id, 'send_refused');

                            continue;
                        }
                    }

                    $usedHour++;
                    $usedDay++;
                    $queuedThisRun++;
                    $report->send($rule->key, $id, $match['step'], $message);
                }

                return true;
            });
        }

        return $report;
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<int|string, list<StepwiseStepProgress>>
     */
    private function progressFor(array $ids, ?Model $sample, string $journey): array
    {
        if ($sample === null) {
            return [];
        }

        $out = [];

        foreach (StepwiseStepProgress::query()
            ->where('trackable_type', $sample->getMorphClass())
            ->whereIn('trackable_id', $ids)
            ->where('journey', $journey)
            ->get() as $row) {
            $out[$row->trackable_id][] = $row;
        }

        return $out;
    }

    /**
     * Does this user match the rule's condition? Returns the step they are
     * due on and the days figure for templates, or null.
     *
     * @param  list<StepwiseStepProgress>  $rows
     * @return array{step: string|null, days: int}|null
     */
    private function match(Rule $rule, Model $user, array $rows, mixed $lastSeen, CarbonInterface $now): ?array
    {
        $cutoff = $now->copy()->subHours($rule->afterHours);
        $status = [];
        $completedAt = null;

        foreach ($rows as $row) {
            $status[$row->step] = $row;

            if ($row->status === StepStatus::Completed && $row->completed_at !== null
                && ($completedAt === null || $row->completed_at->gt($completedAt))) {
                $completedAt = $row->completed_at;
            }
        }

        $started = [];
        $notStarted = [];

        foreach ($this->journeys->stepKeys($rule->journey) as $step) {
            $row = $status[$step] ?? null;

            if ($row?->status === StepStatus::Started) {
                $started[] = $step;
            } elseif ($row?->status !== StepStatus::Completed) {
                $notStarted[] = $step;
            }
        }

        $registered = $this->registeredAt($user);

        if ($rule->condition === Rule::INACTIVE_FOR) {
            $pending = $rule->step !== null
                ? (in_array($rule->step, $started, true) || in_array($rule->step, $notStarted, true) ? $rule->step : null)
                : ($started[0] ?? $notStarted[0] ?? null);

            if ($pending === null) {
                return null;
            }

            $seen = $lastSeen instanceof CarbonInterface ? $lastSeen : $registered;

            return $seen !== null && $seen->lte($cutoff)
                ? ['step' => $pending, 'days' => (int) $seen->diffInDays($now, true)]
                : null;
        }

        if ($rule->condition === Rule::STEP_NOT_STARTED_FOR) {
            $due = $rule->step ?? ($notStarted[0] ?? null);

            if ($due === null || ! in_array($due, $notStarted, true) || in_array($due, $started, true)) {
                return null;
            }

            $since = $completedAt ?? $registered;

            return $since !== null && $since->lte($cutoff)
                ? ['step' => $due, 'days' => (int) $since->diffInDays($now, true)]
                : null;
        }

        $step = $rule->step ?? ($started[0] ?? null);

        if ($step === null || ! in_array($step, $started, true)) {
            return null;
        }

        $startedAt = ($status[$step] ?? null)?->started_at;

        return $startedAt !== null && $startedAt->lte($cutoff)
            ? ['step' => $step, 'days' => (int) $startedAt->diffInDays($now, true)]
            : null;
    }

    private function registeredAt(Model $user): ?CarbonInterface
    {
        $value = $user->getAttribute((string) Config::get('stepwise.automation.registered_attribute', 'created_at'));

        return $value instanceof CarbonInterface ? $value : null;
    }

    /**
     * The guards, in order. Returns the skip reason, or null to send.
     *
     * @param  Collection<int, StepwiseFollowUp>  $history
     */
    private function guard(Rule $rule, Model $user, $history, CarbonInterface $now): ?string
    {
        $phone = $user->getAttribute((string) Config::get('stepwise.phone_attribute', 'phone'));

        if (WhatsAppLink::normalizeNumber(is_string($phone) ? $phone : null, (string) Config::get('stepwise.whatsapp.default_country_code', '')) === null) {
            return 'no_phone';
        }

        if (! $this->consent->allows($user)) {
            return $this->consent->isOptedOut($user) ? 'opted_out' : 'no_consent';
        }

        if ($this->inQuietHours($user, $now)) {
            return 'quiet_hours';
        }

        $cooldown = $rule->cooldownHours ?? (int) Config::get('stepwise.automation.cooldown_hours', 72);
        $lock = (int) Config::get('stepwise.automation.manual_lock_hours', 2);

        foreach ($history as $row) {
            if ($row->status === StepwiseFollowUp::STATUS_QUEUED && $row->source === StepwiseFollowUp::SOURCE_AUTOMATION) {
                return 'already_queued';
            }

            if ($row->status === StepwiseFollowUp::STATUS_SENT && $row->created_at->gt($now->copy()->subHours($cooldown))) {
                return 'cooldown';
            }

            if ($row->status === StepwiseFollowUp::STATUS_OPENED && $row->created_at->gt($now->copy()->subHours($lock))) {
                return 'manual_lock';
            }
        }

        if ($this->previousSends($rule, $history) >= $rule->maxSendsPerUser) {
            return 'max_sends';
        }

        return null;
    }

    /**
     * @param  Collection<int, StepwiseFollowUp>  $history
     */
    private function previousSends(Rule $rule, $history): int
    {
        return $history->filter(
            fn (StepwiseFollowUp $row): bool => $row->source === StepwiseFollowUp::SOURCE_AUTOMATION
                && str_starts_with((string) $row->idempotency_key, $rule->key.':')
                && ! in_array($row->status, [StepwiseFollowUp::STATUS_CANCELLED, StepwiseFollowUp::STATUS_FAILED], true),
        )->count();
    }

    private function inQuietHours(Model $user, CarbonInterface $now): bool
    {
        $start = Config::get('stepwise.automation.quiet_hours.start', '21:00');
        $end = Config::get('stepwise.automation.quiet_hours.end', '09:00');

        if (! is_string($start) || ! is_string($end) || $start === $end) {
            return false;
        }

        $configured = Config::get('stepwise.automation.quiet_hours.timezone');
        $timezone = is_string($configured) && $configured !== '' ? $configured : (string) Config::get('app.timezone', 'UTC');
        $attribute = Config::get('stepwise.automation.quiet_hours.user_timezone_attribute');

        if (is_string($attribute) && $attribute !== '') {
            $own = $user->getAttribute($attribute);

            if (is_string($own) && in_array($own, timezone_identifiers_list(), true)) {
                $timezone = $own;
            }
        }

        $local = $now->copy()->setTimezone($timezone)->format('H:i');

        return $start < $end
            ? $local >= $start && $local < $end
            : $local >= $start || $local < $end;
    }

    /**
     * @param  array{step: string|null, days: int}  $match
     * @return array<string, string>
     */
    private function values(Rule $rule, Model $user, array $match): array
    {
        $name = $user->getAttribute((string) Config::get('stepwise.name_attribute', 'name'));
        $step = $match['step'];

        return [
            'name' => is_string($name) ? $name : '',
            'step' => $step !== null ? $this->journeys->steps($rule->journey)[$step] ?? $step : '',
            'journey' => $this->journeys->label($rule->journey),
            'days_inactive' => (string) $match['days'],
        ];
    }

    /** @param  array{step: string|null, days: int}  $match */
    private function render(Rule $rule, Model $user, array $match): string
    {
        $text = $rule->message;

        if ($text === null && $rule->templateId !== null) {
            $text = StepwiseTemplate::query()->find($rule->templateId)?->content;
        }

        $text ??= '';

        $pairs = [];

        foreach ($this->values($rule, $user, $match) as $key => $value) {
            $pairs['{'.$key.'}'] = $value;
        }

        // One pass: a user's name that contains "{step}" is not expanded again.
        return strtr($text, $pairs);
    }

    /**
     * @param  array{step: string|null, days: int}  $match
     * @return array{name: string, language?: string|null, params?: list<string>}|null
     */
    private function providerTemplate(Rule $rule, Model $user, array $match): ?array
    {
        if ($rule->providerTemplate === null) {
            return null;
        }

        $values = $this->values($rule, $user, $match);
        $params = [];

        foreach ($rule->providerTemplate['params'] ?? [] as $placeholder) {
            // Meta rejects newlines, tabs and long runs of spaces in template parameters.
            $params[] = trim((string) preg_replace('/\s+/u', ' ', $values[trim($placeholder, '{}')] ?? ''));
        }

        return ['name' => $rule->providerTemplate['name'], 'language' => $rule->providerTemplate['language'] ?? null, 'params' => $params];
    }

    /** A queued row whose job never ran (lost queue, stopped worker) would block the user forever. */
    private function cancelStale(CarbonInterface $now): void
    {
        $hours = (int) Config::get('stepwise.automation.stale_queued_hours', 24);

        if ($hours < 1) {
            return;
        }

        StepwiseFollowUp::query()
            ->where('source', StepwiseFollowUp::SOURCE_AUTOMATION)
            ->where('status', StepwiseFollowUp::STATUS_QUEUED)
            ->where('created_at', '<', $now->copy()->subHours($hours))
            ->update(['status' => StepwiseFollowUp::STATUS_CANCELLED, 'skip_reason' => 'stale']);
    }

    private function limit(string $key): ?int
    {
        $value = Config::get($key);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function automaticSince(CarbonInterface $since): int
    {
        return StepwiseFollowUp::query()
            ->where('source', StepwiseFollowUp::SOURCE_AUTOMATION)
            ->whereNotIn('status', [StepwiseFollowUp::STATUS_CANCELLED])
            ->where('created_at', '>=', $since)
            ->count();
    }
}
