<?php

declare(strict_types=1);

use Stepwise\Facades\Stepwise;
use Stepwise\Models\StepwiseFollowUp;

function signedPost(object $test, array $payload, ?string $secret = 'shh')
{
    $body = json_encode($payload);
    $sig = 'sha256='.hash_hmac('sha256', (string) $body, (string) $secret);

    return $test->call('POST', '/stepwise/webhooks/meta', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $sig,
    ], (string) $body);
}

function inbound(string $from, string $text): array
{
    return ['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'text' => ['body' => $text]]]]]]]]];
}

function statusPayload(string $id, string $status, array $extra = []): array
{
    return ['entry' => [['changes' => [['value' => ['statuses' => [['id' => $id, 'status' => $status] + $extra]]]]]]];
}

function sentRow(object $user, string $wamid): StepwiseFollowUp
{
    $row = StepwiseFollowUp::query()->create([
        'trackable_type' => $user::class, 'trackable_id' => $user->id, 'message' => 'hi',
        'status' => 'sent', 'source' => 'automation', 'provider_message_id' => $wamid,
    ]);

    return $row;
}

it('answers the subscription handshake only with the right token', function () {
    $this->get('/stepwise/webhooks/meta?hub_mode=subscribe&hub_verify_token=vt&hub_challenge=1234')
        ->assertOk()->assertSee('1234');

    $this->get('/stepwise/webhooks/meta?hub_mode=subscribe&hub_verify_token=bad&hub_challenge=1234')
        ->assertForbidden();
});

it('rejects an unsigned or wrongly signed post', function () {
    $this->postJson('/stepwise/webhooks/meta', inbound('201070645696', 'STOP'))->assertForbidden();
    signedPost($this, inbound('201070645696', 'STOP'), 'wrong')->assertForbidden();
});

it('opts a user out on an English STOP and an Arabic keyword', function (string $word) {
    $user = $this->makeUser(['phone' => '01070645696']);

    signedPost($this, inbound('201070645696', $word))->assertOk();

    expect(Stepwise::consent()->isOptedOut($user))->toBeTrue();
})->with(['STOP', ' Stop! ', 'إيقاف', 'ايقاف']);

it('ignores ordinary replies and unknown numbers', function () {
    $user = $this->makeUser(['phone' => '01070645696']);

    signedPost($this, inbound('201070645696', 'thanks, please stop by tomorrow'))->assertOk();
    signedPost($this, inbound('201999999999', 'STOP'))->assertOk();

    expect(Stepwise::consent()->status($user))->toBeNull();
});

it('opts back in on a configured start keyword', function () {
    config()->set('stepwise.webhooks.start_keywords', ['start']);
    $user = $this->makeUser(['phone' => '01070645696']);
    Stepwise::consent()->optOut($user);

    signedPost($this, inbound('201070645696', 'START'))->assertOk();

    expect(Stepwise::consent()->status($user))->toBe('opted_in');
});

it('moves delivery status forward and never backwards', function () {
    $row = sentRow($this->makeUser(['phone' => '01070645696']), 'wamid.1');

    signedPost($this, statusPayload('wamid.1', 'read'))->assertOk();
    expect($row->fresh()->delivery_status)->toBe('read');

    signedPost($this, statusPayload('wamid.1', 'delivered'))->assertOk();
    expect($row->fresh()->delivery_status)->toBe('read');
});

it('records a failed delivery with its error', function () {
    $row = sentRow($this->makeUser(['phone' => '01070645696']), 'wamid.2');

    signedPost($this, statusPayload('wamid.2', 'failed', ['errors' => [['code' => 131026, 'title' => 'Undeliverable']]]))->assertOk();

    $fresh = $row->fresh();
    expect($fresh->status)->toBe('failed')->and($fresh->error_code)->toBe('131026')->and($fresh->error_message)->toBe('Undeliverable');
});

it('does not turn a delivered message into a failure', function () {
    $row = sentRow($this->makeUser(['phone' => '01070645696']), 'wamid.3');
    signedPost($this, statusPayload('wamid.3', 'delivered'))->assertOk();
    signedPost($this, statusPayload('wamid.3', 'failed'))->assertOk();

    expect($row->fresh()->status)->toBe('sent')->and($row->fresh()->delivery_status)->toBe('delivered');
});
