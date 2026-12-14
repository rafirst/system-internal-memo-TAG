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

    public function label(): string
    {
        return match ($this) {
            self::Pengajuan => 'Pengajuan Perlengkapan Kantor',
            self::Pameran => 'Pameran',
            self::OperationalSales => 'Operational - Sales',
            self::OperationalAfterSales => 'Operational - After Sales',
            self::GASales => 'GA - Sales',
            self::GAAfterSales => 'GA - After Sales',
            self::Pembatalan => 'Pembatalan',
            self::HO => 'HO',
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
            self::Pengajuan => ['ADMIN', 'ADH CABANG', 'FINANCE', 'ADH HO'],
            self::OperationalSales => ['ADH CABANG', 'KEPALA CABANG', 'FINANCE', 'ADH HO', 'DIREKTUR'],
            self::OperationalAfterSales => ['ADH CABANG', 'KEPALA BENGKEL', 'KEPALA CABANG', 'FINANCE', 'ADH HO', 'DIREKTUR'],
            self::GASales => ['ADH CABANG', 'KACAB', 'HRD HO', 'FINANCE', 'DIREKTUR'],
            self::GAAfterSales => ['ADH CABANG', 'KABENG', 'KACAB', 'HRD HO', 'FINANCE', 'DIREKTUR'],
            self::Pembatalan => ['STOCK HO', 'ADH', 'FINANCE'],
            self::HO => ['ADH', 'FINANCE', 'DIREKTUR', 'MARKOM'],
            self::Pameran => ['KEPALA CABANG'],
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
    public static function approverLabelsForUser(User $user): array
    {
        $roleSlug = strtolower((string) $user->role?->slug);
        $jabatan = self::normalizeLabel((string) $user->jabatan);
        $officeType = (string) $user->office_type;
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
        if (in_array($roleSlug, ['finance', 'admin_finance', 'admin_keuangan'], true) || str_contains($jabatan, 'finance') || str_contains($jabatan, 'keuangan')) {
            $labels[] = 'FINANCE';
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

        return array_values(array_unique($labels));
    }

    private static function normalizeLabel(string $value): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
    }
}
