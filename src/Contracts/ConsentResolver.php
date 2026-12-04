<?php

declare(strict_types=1);

namespace Stepwise\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * For apps that already keep consent somewhere else. Name an invokable class
 * implementing this in stepwise.consent.resolver and set stepwise.consent.source
 * to "resolver".
 */
interface ConsentResolver
{
    public function hasConsent(Model $user): bool;
}
