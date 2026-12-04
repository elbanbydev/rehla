<?php

declare(strict_types=1);

namespace Stepwise\Automation;

final readonly class OutboundMessage
{
    /**
     * @param  string  $phone  digits only, international format, no "+"
     * @param  list<string>  $templateParams  ordered values for {{1}}, {{2}}, ...
     */
    public function __construct(
        public string $phone,
        public string $body,
        public ?string $templateName = null,
        public ?string $templateLanguage = null,
        public array $templateParams = [],
        public ?string $idempotencyKey = null,
    ) {}
}
