<?php

declare(strict_types=1);

namespace Rihla\Enums;

enum TemplateType: string
{
    case EncourageContinue = 'encourage_continue';
    case EncourageStart = 'encourage_start';

    public function label(): string
    {
        return match ($this) {
            self::EncourageContinue => __('rihla::rihla.types.encourage_continue'),
            self::EncourageStart => __('rihla::rihla.types.encourage_start'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (TemplateType $type): string => $type->value, self::cases());
    }
}
