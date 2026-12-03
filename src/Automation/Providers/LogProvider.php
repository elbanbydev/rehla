<?php

declare(strict_types=1);

namespace Rehla\Automation\Providers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Rehla\Automation\OutboundMessage;
use Rehla\Automation\SendResult;
use Rehla\Contracts\WhatsAppProvider;

/**
 * Dry run: logs what would be sent and sends nothing. Rows it produces are
 * marked simulated and never count as a real follow-up.
 */
final class LogProvider implements WhatsAppProvider
{
    public function __construct(private readonly ?string $channel = null) {}

    public function name(): string
    {
        return 'log';
    }

    public function send(OutboundMessage $message): SendResult
    {
        Log::channel($this->channel)->info('Rehla dry run: WhatsApp message not sent', [
            'to' => $message->phone,
            'template' => $message->templateName,
            'body' => $message->body,
        ]);

        return SendResult::simulated('log-'.Str::uuid()->toString());
    }
}
