<?php

declare(strict_types=1);

namespace Stepwise\Automation\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Stepwise\Automation\OutboundMessage;
use Stepwise\Automation\SendResult;
use Stepwise\Automation\UrlGuard;
use Stepwise\Contracts\WhatsAppProvider;

/**
 * Generic provider for any service that accepts an HTTP request. The body is
 * a config array whose string values may contain {phone}, {message},
 * {template}, {language} and {idempotency_key}. A value that is exactly
 * {params} becomes the list of template parameters.
 */
final class HttpProvider implements WhatsAppProvider
{
    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     */
    public function __construct(
        private readonly string $url,
        private readonly string $method = 'POST',
        private readonly array $headers = [],
        private readonly array $body = [],
        private readonly int $timeoutSeconds = 15,
        private readonly ?string $messageIdPath = null,
        private readonly bool $allowInsecure = false,
        private readonly bool $blockPrivateHosts = true,
    ) {}

    public function name(): string
    {
        return 'http';
    }

    public function send(OutboundMessage $message): SendResult
    {
        UrlGuard::assertSafe($this->url, $this->allowInsecure, $this->blockPrivateHosts);

        $payload = $this->render($this->body, $message);

        try {
            $response = Http::withHeaders($this->headers)
                ->acceptJson()
                ->timeout($this->timeoutSeconds)
                ->send(strtoupper($this->method), $this->url, ['json' => $payload]);
        } catch (ConnectionException $e) {
            return SendResult::failed('connection', $e->getMessage(), true);
        }

        if ($response->successful()) {
            $id = $this->messageIdPath !== null ? data_get($response->json(), $this->messageIdPath) : null;

            return SendResult::accepted(is_scalar($id) ? (string) $id : null);
        }

        $status = $response->status();

        return SendResult::failed((string) $status, 'HTTP '.$status, $status === 429 || $status >= 500);
    }

    /**
     * @param  array<string, mixed>  $template
     * @return array<string, mixed>
     */
    private function render(array $template, OutboundMessage $message): array
    {
        $out = [];

        foreach ($template as $key => $value) {
            if (is_array($value)) {
                /** @var array<string, mixed> $value */
                $out[$key] = $this->render($value, $message);
            } elseif ($value === '{params}') {
                $out[$key] = $message->templateParams;
            } elseif (is_string($value)) {
                $out[$key] = strtr($value, [
                    '{phone}' => $message->phone,
                    '{message}' => $message->body,
                    '{template}' => (string) $message->templateName,
                    '{language}' => (string) $message->templateLanguage,
                    '{idempotency_key}' => (string) $message->idempotencyKey,
                ]);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
