<?php

declare(strict_types=1);

use Stepwise\Services\WhatsAppLink;

it('normalises local Egyptian numbers with the default country code', function () {
    expect(WhatsAppLink::normalizeNumber('01070645696', '20'))->toBe('201070645696');
});

it('keeps already-international numbers and strips formatting', function () {
    expect(WhatsAppLink::normalizeNumber('+20 107 064 5696', '20'))->toBe('201070645696')
        ->and(WhatsAppLink::normalizeNumber('00201070645696', '20'))->toBe('201070645696');
});

it('returns null when there is nothing dialable', function () {
    expect(WhatsAppLink::normalizeNumber(null, '20'))->toBeNull()
        ->and(WhatsAppLink::normalizeNumber('', '20'))->toBeNull()
        ->and(WhatsAppLink::normalizeNumber('n/a', '20'))->toBeNull();
});

it('builds a wa.me link with an encoded message', function () {
    $link = WhatsAppLink::to('01070645696', 'أهلاً أحمد، خطوتك التالية بانتظارك', '20');

    expect($link)->toStartWith('https://wa.me/201070645696?text=')
        ->and(urldecode((string) $link))->toContain('أهلاً أحمد، خطوتك التالية بانتظارك');
});

it('returns null link for a missing number', function () {
    expect(WhatsAppLink::to(null, 'hi', '20'))->toBeNull();
});

it('rejects numbers too short to be dialable', function () {
    expect(WhatsAppLink::normalizeNumber('0107', '20'))->toBeNull()
        ->and(WhatsAppLink::normalizeNumber('0', '20'))->toBeNull();
});
