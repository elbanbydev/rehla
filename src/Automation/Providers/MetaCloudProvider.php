<?php

declare(strict_types=1);

namespace Stepwise\Automation\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Stepwise\Automation\OutboundMessage;
use Stepwise\Automation\SendResult;
use Stepwise\Contracts\WhatsAppProvider;

/**
 * WhatsApp Business Cloud API (Meta). A template name sends a template
 * message, which is what you need outside the 24-hour customer service
 * window. Without one it sends free text, which Meta only accepts inside
 * that window.
 */
final class MetaCloudProvider implements WhatsAppProvider
{
    public function __construct(
        private readonly string $phoneNumberId,
        private readonly string $accessToken,
        private readonly string $apiVersion = 'v21.0',
        private readonly string $defaultLanguage = 'ar',
        private readonly int $timeoutSeconds = 15,
        private readonly string $baseUrl = 'https://graph.facebook.com',
    ) {}

    public function name(): string
    {
        return 'meta';
    }

    public function send(OutboundMessage $message): SendResult
    {
        $url = rtrim($this->baseUrl, '/').'/'.$this->apiVersion.'/'.$this->phoneNumberId.'/messages';

        try {
            $response = Http::withToken($this->accessToken)
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeoutSeconds)
                ->post($url, $this->payload($message));
        } catch (ConnectionException $e) {
            return SendResult::failed('connection', $e->getMessage(), true);
        }

        return $this->interpret($response);
    }

    /** @return array<string, mixed> */
    public function payload(OutboundMessage $message): array
    {
        $base = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $message->phone];

        if ($message->templateName === null) {
            return $base + ['type' => 'text', 'text' => ['preview_url' => false, 'body' => $message->body]];
        }

        $template = [
            'name' => $message->templateName,
            'language' => ['code' => $message->templateLanguage ?? $this->defaultLanguage],
        ];

        if ($message->templateParams !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(
                    static fn (string $value): array => ['type' => 'text', 'text' => $value],
                    $message->templateParams,
                ),
            ]];
        }

        return $base + ['type' => 'template', 'template' => $template];
    }

    private function interpret(Response $response): SendResult
    {
        if ($response->successful()) {
            $id = $response->json('messages.0.id');

            return SendResult::accepted(is_string($id) ? $id : null);
        }

        $code = $response->json('error.code');
        $text = $response->json('error.message');
        $status = $response->status();
        $retryable = $status === 429 || $status >= 500;

        return SendResult::failed(
            is_scalar($code) ? (string) $code : (string) $status,
            is_string($text) && $text !== '' ? $text : 'HTTP '.$status,
            $retryable,
        );
    }
}
