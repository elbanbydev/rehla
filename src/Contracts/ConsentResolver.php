<?php

declare(strict_types=1);

namespace Rehla\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * For apps that already keep consent somewhere else. Name an invokable class
 * implementing this in rehla.consent.resolver and set rehla.consent.source
 * to "resolver".
 */
interface ConsentResolver
{
    public function hasConsent(Model $user): bool;
}
