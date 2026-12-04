<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Stepwise\Automation\OutboundMessage;
use Stepwise\Automation\ProviderManager;
use Stepwise\Automation\Providers\HttpProvider;
use Stepwise\Automation\Providers\MetaCloudProvider;
use Stepwise\Automation\SendResult;
use Stepwise\Automation\UrlGuard;
use Stepwise\Contracts\WhatsAppProvider;
use Stepwise\Exceptions\AutomationException;

it('sends a template message through Meta with ordered parameters', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ABC']]], 200)]);

    $provider = new MetaCloudProvider('1234567890', 'secret-token', 'v21.0', 'ar');
    $result = $provider->send(new OutboundMessage('201070645696', 'ignored', 'nudge_profile', 'ar', ['Ahmed', 'Profile']));

    expect($result->accepted)->toBeTrue()->and($result->messageId)->toBe('wamid.ABC');

    Http::assertSent(function ($request) {
        $data = $request->data();

        return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
            && $request->hasHeader('Authorization', 'Bearer secret-token')
            && $data['to'] === '201070645696'
            && $data['type'] === 'template'
            && $data['template']['name'] === 'nudge_profile'
            && $data['template']['language']['code'] === 'ar'
            && $data['template']['components'][0]['parameters'][1]['text'] === 'Profile';
    });
});

it('sends free text through Meta when no template is given', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'x']]], 200)]);

    (new MetaCloudProvider('1', 't'))->send(new OutboundMessage('201070645696', 'مرحبا'));

    Http::assertSent(fn ($request) => $request->data()['type'] === 'text' && $request->data()['text']['body'] === 'مرحبا');
});

it('classifies Meta errors as retryable or permanent', function (int $status, bool $retryable) {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 131049, 'message' => 'nope']], $status)]);

    $result = (new MetaCloudProvider('1', 't'))->send(new OutboundMessage('201070645696', 'x'));

    expect($result->accepted)->toBeFalse()
        ->and($result->retryable)->toBe($retryable)
        ->and($result->errorCode)->toBe('131049')
        ->and($result->errorMessage)->toBe('nope');
})->with([
    'bad request' => [400, false],
    'unauthorized' => [401, false],
    'rate limited' => [429, true],
    'server error' => [503, true],
]);

it('treats a connection failure as retryable', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    $result = (new MetaCloudProvider('1', 't'))->send(new OutboundMessage('201070645696', 'x'));

    expect($result->retryable)->toBeTrue()->and($result->errorCode)->toBe('connection');
});

it('renders the generic HTTP body placeholders and reads the message id path', function () {
    Http::fake(['93.184.216.34/*' => Http::response(['data' => ['id' => 'abc-1']], 200)]);

    $provider = new HttpProvider(
        url: 'https://93.184.216.34/send',
        headers: ['X-Key' => 'k'],
        body: ['to' => '{phone}', 'text' => '{message}', 'tpl' => ['name' => '{template}', 'vars' => '{params}']],
        messageIdPath: 'data.id',
    );

    $result = $provider->send(new OutboundMessage('201070645696', 'hello', 'tpl_a', 'ar', ['A', 'B']));

    expect($result->accepted)->toBeTrue()->and($result->messageId)->toBe('abc-1');

    Http::assertSent(fn ($request) => $request->data() === [
        'to' => '201070645696', 'text' => 'hello', 'tpl' => ['name' => 'tpl_a', 'vars' => ['A', 'B']],
    ] && $request->hasHeader('X-Key', 'k'));
});

it('refuses unsafe provider URLs', function (string $url) {
    expect(fn () => UrlGuard::assertSafe($url, false, true))->toThrow(AutomationException::class);
})->with([
    'http' => ['http://93.184.216.34/x'],
    'loopback' => ['https://127.0.0.1/x'],
    'private 10' => ['https://10.0.0.5/x'],
    'private 192' => ['https://192.168.1.10/x'],
    'link local' => ['https://169.254.169.254/latest'],
    'no host' => ['https:///x'],
]);

it('accepts a public https URL and honours the explicit dev overrides', function () {
    UrlGuard::assertSafe('https://93.184.216.34/x', false, true);
    UrlGuard::assertSafe('http://127.0.0.1/x', true, false);

    expect(true)->toBeTrue();
});

it('builds providers from config and supports custom drivers', function () {
    config()->set('stepwise.automation.provider', 'meta');
    config()->set('stepwise.automation.providers.meta.phone_number_id', '1');
    config()->set('stepwise.automation.providers.meta.access_token', 't');
    $manager = app(ProviderManager::class);

    expect($manager->driver()->name())->toBe('meta')->and($manager->driver('log')->name())->toBe('log');

    $manager->extend('acme', fn (array $config): WhatsAppProvider => new class implements WhatsAppProvider
    {
        public function name(): string
        {
            return 'acme';
        }

        public function send(OutboundMessage $message): SendResult
        {
            return SendResult::accepted('id');
        }
    });
    config()->set('stepwise.automation.providers.acme', ['driver' => 'acme']);

    expect($manager->driver('acme')->name())->toBe('acme');
});

it('reports missing or unknown provider settings clearly', function () {
    config()->set('stepwise.automation.providers.meta.phone_number_id', null);

    expect(fn () => app(ProviderManager::class)->driver('meta'))->toThrow(AutomationException::class, 'phone_number_id')
        ->and(fn () => app(ProviderManager::class)->driver('nope'))->toThrow(AutomationException::class, 'nope');
});
