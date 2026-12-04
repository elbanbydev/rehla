<?php

declare(strict_types=1);

namespace Stepwise\Contracts;

use Stepwise\Automation\OutboundMessage;
use Stepwise\Automation\SendResult;

/**
 * A service that can deliver one WhatsApp message. Implementations must not
 * throw for delivery problems: return a SendResult so the caller can decide
 * between retrying and giving up.
 */
interface WhatsAppProvider
{
    public function name(): string;

    public function send(OutboundMessage $message): SendResult;
}
