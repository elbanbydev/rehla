<?php

declare(strict_types=1);

namespace Stepwise\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Stepwise\Automation\OutboundMessage;
use Stepwise\Automation\ProviderManager;
use Stepwise\Exceptions\StepwiseException;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Services\ConsentManager;

final class SendAutomatedFollowUp implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Retries are counted on the follow-up row, not by the queue driver. */
    public int $tries = 1;

    public function __construct(public readonly int $followUpId) {}

    public function handle(ProviderManager $providers, ConsentManager $consent): void
    {
        $followUp = StepwiseFollowUp::query()->find($this->followUpId);

        if ($followUp === null || $followUp->status !== StepwiseFollowUp::STATUS_QUEUED) {
            return;
        }

        $user = $followUp->trackable;

        if ($user instanceof Model && ! $consent->allows($user)) {
            // Opted out (or consent withdrawn) while the message waited.
            $followUp->forceFill([
                'status' => StepwiseFollowUp::STATUS_CANCELLED,
                'skip_reason' => $consent->isOptedOut($user) ? 'opted_out' : 'no_consent',
            ])->save();

            return;
        }

        if ($followUp->source === StepwiseFollowUp::SOURCE_AUTOMATION && $followUp->rule_id !== null || str_contains((string) $followUp->idempotency_key, ':user:')) {
            // An admin may have messaged this user by hand while this waited.
            $manual = StepwiseFollowUp::query()
                ->where('trackable_type', $followUp->trackable_type)
                ->where('trackable_id', $followUp->trackable_id)
                ->where('source', '!=', StepwiseFollowUp::SOURCE_AUTOMATION)
                ->whereIn('status', [StepwiseFollowUp::STATUS_SENT, StepwiseFollowUp::STATUS_OPENED])
                ->where('created_at', '>=', $followUp->created_at)
                ->exists();

            if ($manual) {
                $followUp->forceFill(['status' => StepwiseFollowUp::STATUS_CANCELLED, 'skip_reason' => 'manual_sent'])->save();

                return;
            }
        }

        $payload = $followUp->payload ?? [];
        $phone = $payload['phone'] ?? null;

        if (! is_string($phone) || $phone === '') {
            $this->markFailed($followUp, 'no_phone', 'No phone number was stored for this send.');

            return;
        }

        $followUp->increment('attempts');

        try {
            $provider = $providers->driver($followUp->provider);
            /** @var list<string> $params */
            $params = array_values(array_map('strval', (array) ($payload['template_params'] ?? [])));
            $result = $provider->send(new OutboundMessage(
                phone: $phone,
                body: $followUp->message,
                templateName: is_string($payload['template_name'] ?? null) ? $payload['template_name'] : null,
                templateLanguage: is_string($payload['template_language'] ?? null) ? $payload['template_language'] : null,
                templateParams: $params,
                idempotencyKey: $followUp->idempotency_key,
            ));
        } catch (StepwiseException $e) {
            // Misconfiguration will not fix itself between retries.
            $this->markFailed($followUp, 'configuration', $e->getMessage());

            return;
        }

        if ($result->accepted) {
            $followUp->forceFill([
                'status' => $result->simulated ? StepwiseFollowUp::STATUS_SIMULATED : StepwiseFollowUp::STATUS_SENT,
                'sent_at' => $result->simulated ? null : now(),
                'delivery_status' => $result->simulated ? 'simulated' : 'sent',
                'provider_message_id' => $result->messageId,
                'error_code' => null,
                'error_message' => null,
            ])->save();

            return;
        }

        $max = max(1, (int) config('stepwise.automation.retry.max_attempts', 3));
        $followUp->refresh();

        if ($result->retryable && $followUp->attempts < $max) {
            $followUp->forceFill([
                'error_code' => $result->errorCode,
                'error_message' => $result->errorMessage,
            ])->save();

            $this->release($this->backoff($followUp->attempts));

            return;
        }

        $this->markFailed($followUp, $result->errorCode ?? 'failed', $result->errorMessage ?? 'The provider refused the message.');
    }

    private function backoff(int $attempt): int
    {
        /** @var list<int|string> $steps */
        $steps = array_values((array) config('stepwise.automation.retry.backoff_seconds', [60, 300, 900]));

        if ($steps === []) {
            return 60;
        }

        return max(1, (int) ($steps[min($attempt, count($steps)) - 1]));
    }

    private function markFailed(StepwiseFollowUp $followUp, string $code, string $message): void
    {
        $followUp->forceFill([
            'status' => StepwiseFollowUp::STATUS_FAILED,
            'delivery_status' => 'failed',
            'error_code' => $code,
            'error_message' => mb_substr($message, 0, 1000),
        ])->save();
    }
}
