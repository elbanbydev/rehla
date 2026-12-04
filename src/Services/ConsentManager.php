<?php

declare(strict_types=1);

namespace Stepwise\Services;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Stepwise\Contracts\ConsentResolver;
use Stepwise\Models\StepwiseConsent;
use Stepwise\Models\StepwiseFollowUp;

/**
 * Whether a user may receive automatic WhatsApp messages. An opt-out (for
 * example a STOP reply) always wins, whatever the configured source says.
 */
final class ConsentManager
{
    private const CHANNEL = 'whatsapp';

    public function __construct(private readonly Application $app) {}

    public function optIn(Model $user, ?string $source = null, ?string $evidence = null): StepwiseConsent
    {
        return $this->record($user, StepwiseConsent::OPTED_IN, $source, $evidence);
    }

    /** Also cancels automatic messages still waiting in the queue. */
    public function optOut(Model $user, ?string $source = null, ?string $evidence = null): StepwiseConsent
    {
        $consent = $this->record($user, StepwiseConsent::OPTED_OUT, $source, $evidence);

        StepwiseFollowUp::query()
            ->whereMorphedTo('trackable', $user)
            ->where('source', StepwiseFollowUp::SOURCE_AUTOMATION)
            ->where('status', StepwiseFollowUp::STATUS_QUEUED)
            ->update(['status' => StepwiseFollowUp::STATUS_CANCELLED, 'skip_reason' => 'opted_out']);

        return $consent;
    }

    /** The latest recorded decision: "opted_in", "opted_out" or null. */
    public function status(Model $user): ?string
    {
        $latest = StepwiseConsent::query()
            ->whereMorphedTo('trackable', $user)
            ->where('channel', self::CHANNEL)
            ->latest('id')
            ->first();

        return $latest?->status;
    }

    public function isOptedOut(Model $user): bool
    {
        return $this->status($user) === StepwiseConsent::OPTED_OUT;
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<int|string, true> ids whose latest decision is an opt-out
     */
    public function optedOutAmong(Model $sample, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $latest = [];

        $rows = StepwiseConsent::query()
            ->where('trackable_type', $sample->getMorphClass())
            ->whereIn('trackable_id', $ids)
            ->where('channel', self::CHANNEL)
            ->orderBy('id')
            ->get(['trackable_id', 'status']);

        foreach ($rows as $row) {
            $latest[$row->trackable_id] = $row->status;
        }

        $out = [];

        foreach ($latest as $id => $status) {
            if ($status === StepwiseConsent::OPTED_OUT) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /** May this user get automatic messages, under the configured policy? */
    public function allows(Model $user): bool
    {
        $status = $this->status($user);

        if ($status === StepwiseConsent::OPTED_OUT) {
            return false;
        }

        if (! (bool) config('stepwise.consent.required', true)) {
            return true;
        }

        return match ((string) config('stepwise.consent.source', 'table')) {
            'attribute' => $this->fromAttribute($user),
            'resolver' => $this->fromResolver($user),
            default => $status === StepwiseConsent::OPTED_IN,
        };
    }

    private function fromAttribute(Model $user): bool
    {
        $attribute = config('stepwise.consent.attribute');

        return is_string($attribute) && $attribute !== '' && (bool) $user->getAttribute($attribute);
    }

    private function fromResolver(Model $user): bool
    {
        $class = config('stepwise.consent.resolver');

        if (! is_string($class) || ! class_exists($class)) {
            return false;
        }

        $resolver = $this->app->make($class);

        return $resolver instanceof ConsentResolver && $resolver->hasConsent($user);
    }

    private function record(Model $user, string $status, ?string $source, ?string $evidence): StepwiseConsent
    {
        return StepwiseConsent::query()->create([
            'trackable_type' => $user->getMorphClass(),
            'trackable_id' => $user->getKey(),
            'channel' => self::CHANNEL,
            'status' => $status,
            'source' => $source,
            'evidence' => $evidence,
        ]);
    }
}
