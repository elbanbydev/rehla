<?php

declare(strict_types=1);

namespace Stepwise\Automation;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Config;
use Stepwise\Exceptions\AutomationException;
use Stepwise\Jobs\SendAutomatedFollowUp;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Services\ConsentManager;
use Stepwise\Services\WhatsAppLink;

/**
 * Queues one automatic WhatsApp message and records it in the same
 * follow-up log the manual flow uses. The job does the actual sending.
 */
final class FollowUpSender
{
    public function __construct(
        private readonly ProviderManager $providers,
        private readonly ConsentManager $consent,
    ) {}

    /**
     * @param  array{
     *     template_id?: int|null,
     *     template_title?: string|null,
     *     journey?: string|null,
     *     step?: string|null,
     *     rule_id?: int|null,
     *     idempotency_key?: string|null,
     *     provider_template?: array{name: string, language?: string|null, params?: list<string>}|null,
     * }  $options
     */
    public function queue(Model $user, string $message, array $options = []): StepwiseFollowUp
    {
        if (! (bool) Config::get('stepwise.automation.enabled', false)) {
            throw AutomationException::disabled();
        }

        if (! $this->consent->allows($user)) {
            throw AutomationException::noConsent();
        }

        $key = $options['idempotency_key'] ?? null;

        if ($key !== null) {
            $existing = StepwiseFollowUp::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $phoneAttribute = (string) Config::get('stepwise.phone_attribute', 'phone');
        $raw = $user->getAttribute($phoneAttribute);
        $phone = WhatsAppLink::normalizeNumber(
            is_string($raw) ? $raw : null,
            (string) Config::get('stepwise.whatsapp.default_country_code', ''),
        );

        if ($phone === null) {
            throw AutomationException::noPhone();
        }

        $providerTemplate = $options['provider_template'] ?? null;

        try {
            $followUp = StepwiseFollowUp::query()->create([
                'trackable_type' => $user->getMorphClass(),
                'trackable_id' => $user->getKey(),
                'sender_name' => 'Automation',
                'template_id' => $options['template_id'] ?? null,
                'template_title' => $options['template_title'] ?? null,
                'journey' => $options['journey'] ?? null,
                'step' => $options['step'] ?? null,
                'message' => $message,
                'channel' => 'whatsapp',
                'status' => StepwiseFollowUp::STATUS_QUEUED,
                'source' => StepwiseFollowUp::SOURCE_AUTOMATION,
                'rule_id' => $options['rule_id'] ?? null,
                'provider' => $this->providers->defaultName(),
                'idempotency_key' => $key,
                'payload' => [
                    'phone' => $phone,
                    'template_name' => $providerTemplate['name'] ?? null,
                    'template_language' => $providerTemplate['language'] ?? null,
                    'template_params' => $providerTemplate['params'] ?? [],
                ],
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Two runs raced on the same idempotency key: the other one won.
            $existing = $key !== null ? StepwiseFollowUp::query()->where('idempotency_key', $key)->first() : null;

            if ($existing === null) {
                throw $e;
            }

            return $existing;
        }

        $job = new SendAutomatedFollowUp((int) $followUp->getKey());
        $connection = Config::get('stepwise.automation.queue.connection');
        $queue = Config::get('stepwise.automation.queue.name');

        if (is_string($connection) && $connection !== '') {
            $job->onConnection($connection);
        }

        if (is_string($queue) && $queue !== '') {
            $job->onQueue($queue);
        }

        dispatch($job);

        return $followUp;
    }
}
