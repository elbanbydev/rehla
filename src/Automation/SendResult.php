<?php

declare(strict_types=1);

namespace Stepwise\Automation;

final readonly class SendResult
{
    private function __construct(
        public bool $accepted,
        public ?string $messageId,
        public bool $retryable,
        public ?string $errorCode,
        public ?string $errorMessage,
        public bool $simulated,
    ) {}

    public static function accepted(?string $messageId): self
    {
        return new self(true, $messageId, false, null, null, false);
    }

    public static function simulated(string $messageId): self
    {
        return new self(true, $messageId, false, null, null, true);
    }

    public static function failed(?string $code, string $message, bool $retryable): self
    {
        return new self(false, null, $retryable, $code, $message, false);
    }
}
