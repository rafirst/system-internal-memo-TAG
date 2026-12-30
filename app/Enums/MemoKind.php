<?php

namespace App\Enums;

use App\Models\User;

enum MemoKind: string
{
    case Pengajuan = 'pengajuan perlengkapan kantor';
    case Pameran = 'pameran';
    case OperationalSales = 'operational_sales';
    case OperationalAfterSales = 'operational_after_sales';
    case GASales = 'ga_sales';
    case GAAfterSales = 'ga_after_sales';
    case Pembatalan = 'pembatalan';
    case HO = 'HO';
    case CR = 'CR';

    public function label(): string
    {
        return match ($this) {
            self::Pengajuan => 'Operasional Administrasi',
            self::Pameran => 'Activity Marketing',
            self::OperationalSales => 'Operational - Sales',
            self::OperationalAfterSales => 'Operational - After Sales',
            self::GASales => 'GA - Sales',
            self::GAAfterSales => 'GA - After Sales',
            self::Pembatalan => 'Pembatalan',
            self::HO => 'HO',
            self::CR => 'CR',
        };
    }

    public static function labelFor(string $value): string
    {
        return self::tryFrom($value)?->label() ?? ucfirst($value);
    }

    /**
     * @return array<int, string>
     */
    public function approverLabels(): array
    {
        return match ($this) {
            self::Pengajuan => ['ADH CABANG', 'ADH HO', 'FINANCE'],
            self::OperationalSales => ['ADH CABANG', 'KEPALA CABANG', 'FINANCE', 'ADH HO', 'DIREKTUR'],
            self::OperationalAfterSales => ['ADH CABANG', 'KEPALA BENGKEL', 'KEPALA CABANG', 'FINANCE', 'ADH HO', 'DIREKTUR'],
            self::GASales => ['ADH CABANG', 'KACAB', 'HRD HO', 'FINANCE', 'DIREKTUR'],
            self::GAAfterSales => ['ADH CABANG', 'KABENG', 'KACAB', 'HRD HO', 'FINANCE', 'DIREKTUR'],
            self::Pembatalan => ['STOCK HO', 'ADH', 'FINANCE'],
            self::HO => ['ADH', 'FINANCE', 'DIREKTUR', 'MARKOM'],
            self::Pameran => MarketingActivityType::PameranMall->approverLabels(),
            self::CR => ['ADH CABANG', 'KACAB', 'CONCIERGE', 'SPV MARCOMM', 'FINANCE', 'DIREKTUR'],
        };
    }

    /**
     * @return array<int, string>
     */
    public static function approverLabelsFor(string $value): array
    {
        return self::tryFrom($value)?->approverLabels() ?? [];
    }

    /**
     * @return array<int, string>
     */
    public static function approverLabelsForSubmitter(
        string $value,
        User $submitter,
        ?string $activityType = null,
    ): array {
        if ($value === self::Pameran->value) {
            $marketingActivityType = MarketingActivityType::tryFrom(
                $activityType ?? MarketingActivityType::PameranMall->value,
            );
            if (
                ! $marketingActivityType
                || ! in_array($marketingActivityType, self::availableMarketingActivityTypesForSubmitter($submitter), true)
            ) {
                return [];
            }

            $labels = $marketingActivityType->approverLabels();
            if (in_array('SPV MARCOMM', self::approverLabelsForUser($submitter), true)) {
                $labels = array_values(array_diff($labels, ['SPV MARCOMM']));
            }
        } else {
            $labels = self::approverLabelsFor($value);
        }

        if (self::isHeadOfficeUser($submitter)) {
            $labels = array_values(array_diff($labels, [
                'ADH CABANG',
                'KEPALA CABANG',
                'KEPALA BENGKEL',
                'KACAB',
                'KABENG',
            ]));
        }

        if (self::isAdhUser($submitter)) {
            $ownApproverLabel = $value === self::HO->value
                ? 'ADH'
                : (self::isHeadOfficeUser($submitter) ? 'ADH HO' : 'ADH CABANG');
            $labels = array_values(array_diff($labels, [$ownApproverLabel]));
        }

        return $labels;
    }

    public static function headOfficePengajuanSignaturePriority(string $approverRoleSlug): int
    {
        return match ($approverRoleSlug) {
            'adh', 'admin_finance' => 0,
            'admin_keuangan', 'finance', 'finance_ho' => 2,
            default => 1,
        };
    }

    public static function isBranchScopedApproverLabel(string $label): bool
    {
        return in_array($label, [
            'ADH',
            'ADH CABANG',
            'KEPALA CABANG',
            'KEPALA BENGKEL',
            'KACAB',
            'KABENG',
        ], true);
    }

    public function canBeSubmittedBy(User $user): bool
    {
        return match ($this) {
            self::Pengajuan, self::OperationalSales, self::OperationalAfterSales => self::isAdminSubmitter($user)
                || $user->hasRole('stock_ho')
                || self::isCrOrConciergeUser($user)
                || self::isMarcommUser($user)
                || $user->hasRole('adh'),
            self::GASales, self::GAAfterSales => self::isAdminSubmitter($user) || $user->hasRole('ga', 'hrd'),
            self::Pembatalan => $user->hasRole('stock_ho'),
            self::HO => self::isHeadOfficeUser($user),
            self::Pameran => self::isAdministrativeUser($user)
                || self::isMarcommUser($user)
                || self::isAdhUser($user),
            self::CR => self::isCrOrConciergeUser($user),
        };
    }

    /**
     * @return array<int, self>
     */
    public static function availableForSubmitter(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $memoKind): bool => $memoKind->canBeSubmittedBy($user)));
    }

    /**
     * @return array<int, MarketingActivityType>
     */
    public static function availableMarketingActivityTypesForSubmitter(User $submitter): array
    {
        if (self::isAdhUser($submitter)) {
            return [MarketingActivityType::PameranOutdoor, MarketingActivityType::Movex];
        }

        if (self::isHeadOfficeUser($submitter) || $submitter->branch_id === null) {
            return [MarketingActivityType::PameranMall, MarketingActivityType::PameranOutdoor];
        }

        return MarketingActivityType::cases();
    }

    public static function isHeadOfficeUser(User $user): bool
    {
        return $user->office_type === 'head_office'
            || strtolower(trim((string) $user->branch?->name)) === 'head office';
    }

    public static function isAdhUser(User $user): bool
    {
        return strtolower(trim((string) $user->role?->slug)) === 'adh';
    }

    private static function isAdminSubmitter(User $user): bool
    {
        return self::isAdministrativeUser($user) || $user->hasRole('stock_ho');
    }

    private static function isAdministrativeUser(User $user): bool
    {
        return $user->hasRole(
            'administrator',
            'admin',
            'admin_keuangan',
            'admin_finance',
            'admin_kontrak',
        );
    }

    private static function isMarcommUser(User $user): bool
    {
        return $user->division?->code === 'MD'
            || strtolower(trim((string) $user->division?->name)) === 'marcomm';
    }

    private static function isCrOrConciergeUser(User $user): bool
    {
        return in_array(strtolower(trim((string) $user->role?->slug)), ['cr', 'concierge'], true);
    }

    /**
     * @return array<int, string>
     */
    public static function approverLabelsForUser(User $user): array
    {
        $roleSlug = strtolower((string) $user->role?->slug);
        $jabatan = self::normalizeLabel((string) $user->jabatan);
        $officeType = (string) $user->office_type;
        if ($officeType === '' && $user->branch_id !== null) {
            $officeType = strtolower(trim((string) $user->branch?->name)) === 'head office'
                ? 'head_office'
                : 'branch';
        }
        $labels = [];

        if (str_contains($jabatan, 'admin') || in_array($roleSlug, ['admin', 'administrator'], true)) {
            $labels[] = 'ADMIN';
        }
        if (str_contains($jabatan, 'adh cabang') || ($roleSlug === 'adh' && $officeType === 'branch')) {
            $labels[] = 'ADH CABANG';
        }
        if (
            str_contains($jabatan, 'adh ho')
            || ($roleSlug === 'adh' && in_array($officeType, ['', 'head_office'], true))
        ) {
            $labels[] = 'ADH HO';
        }
        if (($roleSlug === 'adh' || str_starts_with($jabatan, 'adh ')) && ! str_contains($jabatan, 'adh cabang') && ! str_contains($jabatan, 'adh ho')) {
            $labels[] = 'ADH';
        }
        $isFinance = in_array($roleSlug, ['finance', 'finance_ho', 'admin_finance', 'admin_keuangan'], true)
            || str_contains($jabatan, 'finance')
            || str_contains($jabatan, 'keuangan');
        if ($isFinance) {
            $labels[] = 'FINANCE';
            if (self::isHeadOfficeUser($user) || $roleSlug === 'finance_ho') {
                $labels[] = 'FINANCE HO';
            }
        }
        $isKacab = in_array($roleSlug, ['kepala_cabang', 'kacab'], true)
            || str_contains($jabatan, 'kepala cabang')
            || str_contains($jabatan, 'kacab');
        if ($isKacab) {
            $labels[] = 'KEPALA CABANG';
            $labels[] = 'KACAB';
        }

        $isKabeng = in_array($roleSlug, ['kepala_bengkel', 'kabeng'], true)
            || str_contains($jabatan, 'kepala bengkel')
            || str_contains($jabatan, 'kabeng');
        if ($isKabeng) {
            $labels[] = 'KEPALA BENGKEL';
            $labels[] = 'KABENG';
        }
        if (
            str_contains($jabatan, 'hrd ho')
            || (str_contains($jabatan, 'hr') && str_contains($jabatan, 'ga'))
            || ($roleSlug === 'hrd' && $officeType === 'head_office')
        ) {
            $labels[] = 'HRD HO';
        }
        if (in_array($roleSlug, ['direktur', 'direksi'], true) || str_contains($jabatan, 'direktur') || str_contains($jabatan, 'direksi')) {
            $labels[] = 'DIREKTUR';
        }
        if ($roleSlug === 'stock_ho' || str_contains($jabatan, 'stock ho') || str_contains($jabatan, 'stocky')) {
            $labels[] = 'STOCK HO';
        }
        if (str_contains($jabatan, 'markom') || str_contains($jabatan, 'marketing') || str_contains($jabatan, 'marketing communication')) {
            $labels[] = 'MARKOM';
        }
        if (
            $roleSlug === 'concierge'
            || str_contains($jabatan, 'concierge')
        ) {
            $labels[] = 'CONCIERGE';
        }
        if (
            ($roleSlug === 'spv' && self::isMarcommUser($user))
            || str_contains($jabatan, 'spv marcomm')
        ) {
            $labels[] = 'SPV MARCOMM';
        }

        return array_values(array_unique($labels));
    }

    private static function normalizeLabel(string $value): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
    }
}
