<?php

namespace App\Enums;

enum MarketingActivityType: string
{
    case PameranMall = 'pameran_mall';
    case PameranOutdoor = 'pameran_outdoor';
    case Movex = 'movex';

    public function label(): string
    {
        return match ($this) {
            self::PameranMall => 'Pameran Mall',
            self::PameranOutdoor => 'Pameran Outdoor',
            self::Movex => 'Movex',
        };
    }

    /**
     * @return array<int, string>
     */
    public function approverLabels(): array
    {
        return match ($this) {
            self::PameranMall => ['ADH HO', 'FINANCE HO', 'DIREKTUR'],
            self::PameranOutdoor => [
                'ADH CABANG',
                'KACAB',
                'SPV MARCOMM',
                'ADH HO',
                'FINANCE HO',
                'DIREKTUR',
            ],
            self::Movex => ['ADH CABANG', 'KACAB', 'SPV MARCOMM'],
        };
    }

    public static function labelFor(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? '-';
    }
}
