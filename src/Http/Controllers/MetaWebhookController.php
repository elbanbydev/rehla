<?php

declare(strict_types=1);

namespace Stepwise\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stepwise\Automation\OutboundMessage;
use Stepwise\Automation\ProviderManager;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Services\ConsentManager;
use Stepwise\Services\WhatsAppLink;
use Throwable;

/**
 * Meta's webhook: subscription check (GET), delivery statuses and inbound
 * messages (POST). POST is only trusted with a valid X-Hub-Signature-256.
 */
final class MetaWebhookController
{
    private const RANK = ['sent' => 1, 'delivered' => 2, 'read' => 3];

    public function verify(Request $request): Response
    {
        $token = (string) config('stepwise.automation.providers.meta.verify_token', '');
        $given = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));
        $mode = $request->query('hub_mode', $request->query('hub.mode'));

        if ($mode === 'subscribe' && $token !== '' && is_string($given) && hash_equals($token, $given) && is_scalar($challenge)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    public function receive(Request $request, ConsentManager $consent, ProviderManager $providers): Response
    {
        $secret = (string) config('stepwise.automation.providers.meta.app_secret', '');
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        abort_if($secret === '' || ! hash_equals($expected, $signature), 403);

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response('', 200);
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) (is_array($entry) ? ($entry['changes'] ?? []) : []) as $change) {
                $value = is_array($change) ? ($change['value'] ?? null) : null;

                if (! is_array($value)) {
                    continue;
                }

                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    if (is_array($status)) {
                        $this->applyStatus($status);
                    }
                }

                foreach ((array) ($value['messages'] ?? []) as $message) {
                    if (is_array($message)) {
                        $this->applyInbound($message, $consent, $providers);
                    }
                }
            }
        }

        return response('', 200);
    }

    /** @param  array<mixed>  $status */
    private function applyStatus(array $status): void
    {
        $id = $status['id'] ?? null;
        $state = $status['status'] ?? null;

        if (! is_string($id) || ! is_string($state)) {
            return;
        }

        $followUp = StepwiseFollowUp::query()->where('provider_message_id', $id)->first();

        if ($followUp === null) {
            return;
        }

        $current = $followUp->delivery_status;

        if ($state === 'failed') {
            if (in_array($current, ['delivered', 'read'], true)) {
                return;
            }

            $error = is_array($status['errors'][0] ?? null) ? $status['errors'][0] : [];
            $followUp->forceFill([
                'status' => StepwiseFollowUp::STATUS_FAILED,
                'delivery_status' => 'failed',
                'error_code' => isset($error['code']) && is_scalar($error['code']) ? (string) $error['code'] : null,
                'error_message' => isset($error['title']) && is_string($error['title']) ? mb_substr($error['title'], 0, 1000) : null,
            ])->save();

            return;
        }

        if (! isset(self::RANK[$state])) {
            return;
        }

        // Webhooks can arrive out of order: never move backwards.
        if ($current !== null && (self::RANK[$current] ?? 0) >= self::RANK[$state]) {
            return;
        }

        $followUp->forceFill(['delivery_status' => $state])->save();
    }

    /** @param  array<mixed>  $message */
    private function applyInbound(array $message, ConsentManager $consent, ProviderManager $providers): void
    {
        $from = $message['from'] ?? null;
        $text = is_array($message['text'] ?? null) ? ($message['text']['body'] ?? null) : null;

        if (! is_string($from) || ! is_string($text)) {
            return;
        }

        $normalized = $this->normalizeKeyword($text);
        $stop = $this->keywords('stepwise.webhooks.stop_keywords');
        $start = $this->keywords('stepwise.webhooks.start_keywords');
        $isStop = in_array($normalized, $stop, true);
        $isStart = in_array($normalized, $start, true);

        if (! $isStop && ! $isStart) {
            return;
        }

        $user = $this->findUser($from);

        if ($user === null) {
            return;
        }

        if ($isStop) {
            $consent->optOut($user, 'whatsapp_reply', 'Inbound keyword: '.mb_substr($text, 0, 100));
            $this->reply($providers, $from, config('stepwise.webhooks.stop_reply'));

            return;
        }

        $consent->optIn($user, 'whatsapp_reply', 'Inbound keyword: '.mb_substr($text, 0, 100));
        $this->reply($providers, $from, config('stepwise.webhooks.start_reply'));
    }

    private function reply(ProviderManager $providers, string $to, mixed $text): void
    {
        if (! is_string($text) || trim($text) === '') {
            return;
        }

        // The user just wrote to us, so free text is allowed. Best effort.
        try {
            $providers->driver()->send(new OutboundMessage($to, $text));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return list<string> */
    private function keywords(string $key): array
    {
        $out = [];

        foreach ((array) config($key, []) as $word) {
            if (is_string($word) && trim($word) !== '') {
                $out[] = $this->normalizeKeyword($word);
            }
        }

        return $out;
    }

    private function normalizeKeyword(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[\p{P}\p{S}\s]+/u', ' ', $text) ?? $text;
        $text = str_replace(['أ', 'إ', 'آ'], 'ا', trim($text));

        return $text;
    }

    private function findUser(string $from): ?Model
    {
        /** @var class-string<Model> $userModel */
        $userModel = (string) config('stepwise.user_model', 'App\\Models\\User');

        if (! class_exists($userModel) || ! is_subclass_of($userModel, Model::class)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $from) ?? '';

        if (strlen($digits) < 8) {
            return null;
        }

        $attribute = (string) config('stepwise.phone_attribute', 'phone');
        $country = (string) config('stepwise.whatsapp.default_country_code', '');
        $tail = substr($digits, -8);

        // The stored number may be local (0107...) or international (2010...):
        // narrow by the last digits in SQL, confirm by normalising in PHP.
        $candidates = $userModel::query()->where($attribute, 'like', '%'.$tail.'%')->limit(20)->get();

        foreach ($candidates as $candidate) {
            $stored = $candidate->getAttribute($attribute);

            if (WhatsAppLink::normalizeNumber(is_string($stored) ? $stored : null, $country) === $digits) {
                return $candidate;
            }
        }

        return null;
    }
}
