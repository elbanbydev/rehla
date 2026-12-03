<?php

declare(strict_types=1);

namespace Rehla\Services;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Rehla\Contracts\ConsentResolver;
use Rehla\Models\RehlaConsent;
use Rehla\Models\RehlaFollowUp;

/**
 * Whether a user may receive automatic WhatsApp messages. An opt-out (for
 * example a STOP reply) always wins, whatever the configured source says.
 */
final class ConsentManager
{
    private const CHANNEL = 'whatsapp';

    public function __construct(private readonly Application $app) {}

    public function optIn(Model $user, ?string $source = null, ?string $evidence = null): RehlaConsent
    {
        return $this->record($user, RehlaConsent::OPTED_IN, $source, $evidence);
    }

    /** Also cancels automatic messages still waiting in the queue. */
    public function optOut(Model $user, ?string $source = null, ?string $evidence = null): RehlaConsent
    {
        $consent = $this->record($user, RehlaConsent::OPTED_OUT, $source, $evidence);

        RehlaFollowUp::query()
            ->whereMorphedTo('trackable', $user)
            ->where('source', RehlaFollowUp::SOURCE_AUTOMATION)
            ->where('status', RehlaFollowUp::STATUS_QUEUED)
            ->update(['status' => RehlaFollowUp::STATUS_CANCELLED, 'skip_reason' => 'opted_out']);

        return $consent;
    }

    /** The latest recorded decision: "opted_in", "opted_out" or null. */
    public function status(Model $user): ?string
    {
        $latest = RehlaConsent::query()
            ->whereMorphedTo('trackable', $user)
            ->where('channel', self::CHANNEL)
            ->latest('id')
            ->first();

        return $latest?->status;
    }

    public function isOptedOut(Model $user): bool
    {
        return $this->status($user) === RehlaConsent::OPTED_OUT;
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

        $rows = RehlaConsent::query()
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
            if ($status === RehlaConsent::OPTED_OUT) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /** May this user get automatic messages, under the configured policy? */
    public function allows(Model $user): bool
    {
        $status = $this->status($user);

        if ($status === RehlaConsent::OPTED_OUT) {
            return false;
        }

        if (! (bool) config('rehla.consent.required', true)) {
            return true;
        }

        return match ((string) config('rehla.consent.source', 'table')) {
            'attribute' => $this->fromAttribute($user),
            'resolver' => $this->fromResolver($user),
            default => $status === RehlaConsent::OPTED_IN,
        };
    }

    private function fromAttribute(Model $user): bool
    {
        $attribute = config('rehla.consent.attribute');

        return is_string($attribute) && $attribute !== '' && (bool) $user->getAttribute($attribute);
    }

    private function fromResolver(Model $user): bool
    {
        $class = config('rehla.consent.resolver');

        if (! is_string($class) || ! class_exists($class)) {
            return false;
        }

        $resolver = $this->app->make($class);

        return $resolver instanceof ConsentResolver && $resolver->hasConsent($user);
    }

    private function record(Model $user, string $status, ?string $source, ?string $evidence): RehlaConsent
    {
        return RehlaConsent::query()->create([
            'trackable_type' => $user->getMorphClass(),
            'trackable_id' => $user->getKey(),
            'channel' => self::CHANNEL,
            'status' => $status,
            'source' => $source,
            'evidence' => $evidence,
        ]);
    }
}
