<?php

namespace App\Http\Requests;

use App\Enums\MarketingActivityType;
use App\Enums\MemoKind;
use App\Enums\MemoStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class MemoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // otorisasi ditangani Gate di controller
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('memo_kind')) {
            $this->merge(['memo_kind' => '']);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $memo = $this->route('memo');
            $currentUser = $this->user();
            $submitter = $memo?->submitter ?? $currentUser;
            $memoKind = (string) $this->input('memo_kind');
            $activityType = (string) $this->input(
                'pameran.activity_type',
                data_get($memo?->pameran_details, 'activity_type', ''),
            );
            $selectedMemoKind = MemoKind::tryFrom($memoKind);
            $isExistingMemoKind = $memo && $memo->memo_kind === $memoKind;

            if (
                $selectedMemoKind
                && $submitter instanceof User
                && ! $selectedMemoKind->canBeSubmittedBy($submitter)
                && ! $isExistingMemoKind
            ) {
                $validator->errors()->add('memo_kind', 'Akun Anda tidak diizinkan mengajukan jenis memo ini.');
            }

            $isHeadOfficeUser = $submitter instanceof User && MemoKind::isHeadOfficeUser($submitter);
            $isExistingHoMemo = $memo && $memo->memo_kind === MemoKind::HO->value;

            if ($memoKind === MemoKind::HO->value && ! $isHeadOfficeUser && ! $isExistingHoMemo) {
                $validator->errors()->add('memo_kind', 'Kategori HO hanya tersedia untuk user cabang Head Office.');
            }

            $shouldValidateApprovers = $this->input('action') === 'submit'
                || ($memo && $memo->status === MemoStatus::Pending);

            if (! $shouldValidateApprovers) {
                return;
            }

            if ($memoKind === MemoKind::Pameran->value && ! MarketingActivityType::tryFrom($activityType)) {
                return;
            }

            $requiredLabels = $submitter instanceof User
                ? MemoKind::approverLabelsForSubmitter($memoKind, $submitter, $activityType)
                : MemoKind::approverLabelsFor($memoKind);
            $approverIds = array_map('intval', (array) $this->input('approver_ids', []));

            if ($requiredLabels === []) {
                $validator->errors()->add('memo_kind', 'Kategori memo belum memiliki aturan approver.');

                return;
            }

            $users = User::with(['role', 'division'])
                ->whereIn('id', $approverIds)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');
            $mustMatchBranch = $submitter?->branch_id !== null;

            $matchedLabels = [];
            foreach ($approverIds as $approverId) {
                $user = $users->get($approverId);
                if (! $user) {
                    $validator->errors()->add('approver_ids', 'Approver harus user aktif yang tersedia.');

                    return;
                }

                foreach (MemoKind::approverLabelsForUser($user) as $label) {
                    if (in_array($label, $requiredLabels, true) && ! in_array($label, $matchedLabels, true)) {
                        if (
                            $mustMatchBranch
                            && MemoKind::isBranchScopedApproverLabel($label)
                            && $user->branch_id !== $submitter->branch_id
                        ) {
                            $validator->errors()->add(
                                'approver_ids',
                                'Approver cabang harus berasal dari cabang akun Anda.',
                            );

                            return;
                        }

                        $matchedLabels[] = $label;
                        break;
                    }
                }
            }

            if ($memoKind !== MemoKind::Pameran->value) {
                sort($requiredLabels);
                sort($matchedLabels);
            }

            if (count($approverIds) !== count($requiredLabels) || $matchedLabels !== $requiredLabels) {
                $validator->errors()->add(
                    'approver_ids',
                    'Daftar approver harus sesuai dengan kategori memo: '.implode(', ', $requiredLabels).'.',
                );
            }
        });
    }

    public function rules(): array
    {
        $memo = $this->route('memo');
        $currentUser = $this->user();
        $submitter = $memo?->submitter ?? $currentUser;
        $allowedMemoKindValues = $submitter instanceof User
            ? array_map(
                fn (MemoKind $memoKind): string => $memoKind->value,
                MemoKind::availableForSubmitter($submitter),
            )
            : array_map(fn (MemoKind $memoKind): string => $memoKind->value, MemoKind::cases());

        if ($memo && ! in_array($memo->memo_kind, $allowedMemoKindValues, true)) {
            $allowedMemoKindValues[] = $memo->memo_kind;
        }

        $memoKindRules = [
            'required',
            'string',
            Rule::in($allowedMemoKindValues),
        ];
        $allowedMarketingActivityTypes = $submitter instanceof User
            ? MemoKind::availableMarketingActivityTypesForSubmitter($submitter)
            : MarketingActivityType::cases();
        $allowedMarketingActivityTypeValues = array_map(
            fn (MarketingActivityType $activityType): string => $activityType->value,
            $allowedMarketingActivityTypes,
        );
        $currentMarketingActivityType = data_get($memo?->pameran_details, 'activity_type');
        if (
            $memo?->memo_kind === MemoKind::Pameran->value
            && $currentMarketingActivityType
            && (
                ! ($submitter instanceof User && MemoKind::isAdhUser($submitter))
                || in_array($currentMarketingActivityType, $allowedMarketingActivityTypeValues, true)
            )
        ) {
            $allowedMarketingActivityTypeValues[] = $currentMarketingActivityType;
        }

        return [
            'memo_kind' => $memoKindRules,
            'ppn_enabled' => ['nullable', 'boolean'],
            'subject' => ['required', 'string', 'max:255'],
            'opening_paragraph' => ['required', 'string'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'account_holder' => ['nullable', 'string', 'max:150'],
            'items' => ['exclude_if:memo_kind,pameran', 'required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.qty' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'pameran' => ['exclude_unless:memo_kind,pameran', 'required', 'array'],
            'pameran.activity_type' => [
                'exclude_unless:memo_kind,pameran',
                'required',
                'string',
                Rule::in($allowedMarketingActivityTypeValues),
            ],
            'pameran.location' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:255'],
            'pameran.event_date' => ['exclude_unless:memo_kind,pameran', 'required', 'date'],
            'pameran.duration' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:100'],
            'pameran.display_unit' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:255'],
            'pameran.sp_tools' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:1000'],
            'pameran.display_pic' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:255'],
            'pameran.loading_in' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:255'],
            'pameran.loading_in_time' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:100'],
            'pameran.loading_out' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:255'],
            'pameran.loading_out_time' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:100'],
            'pameran.sp_tools_pic' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:255'],
            'pameran.cleaning_pic' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:255'],
            'pameran.marketing_programs' => ['exclude_unless:memo_kind,pameran', 'required', 'string', 'max:5000'],
            'pameran.budget_min' => ['exclude_unless:memo_kind,pameran', 'required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'pameran.budget_max' => ['exclude_unless:memo_kind,pameran', 'required', 'numeric', 'min:0.01', 'gte:pameran.budget_min', 'max:9999999999999.99'],
            'pameran.prospect_target' => ['exclude_unless:memo_kind,pameran', 'required', 'integer', 'min:0', 'max:999999'],
            'pameran.spk_target' => ['exclude_unless:memo_kind,pameran', 'required', 'integer', 'min:0', 'max:999999'],
            'pameran.note' => ['exclude_unless:memo_kind,pameran', 'nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg', 'max:5120'],
            'approver_ids' => [
                Rule::requiredIf(fn (): bool => $this->input('action') === 'submit'
                    || ($memo && $memo->status === MemoStatus::Pending)),
                'array',
                'min:1',
            ],
            'approver_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where(fn (Builder $query) => $query
                    ->where('is_active', true)
                    ->whereNotNull('role_id')
                    ->where('id', '!=', $this->user()?->id)
                    ->whereNotIn('role_id', Role::query()->select('id')->where('slug', 'staff'))),
            ],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
            'action' => ['nullable', 'in:draft,submit'],
        ];
    }

    public function attributes(): array
    {
        return [
            'subject' => 'Hal',
            'opening_paragraph' => 'Paragraf pembuka',
            'items.*.name' => 'Nama item',
            'items.*.description' => 'Keterangan item',
            'items.*.qty' => 'Jumlah',
            'items.*.unit_price' => 'Harga',
            'pameran.location' => 'Lokasi pameran',
            'pameran.event_date' => 'Tanggal pameran',
            'pameran.duration' => 'Durasi pameran',
            'pameran.display_unit' => 'Unit display',
            'pameran.sp_tools' => 'SP Tools',
            'pameran.display_pic' => 'PIC unit display',
            'pameran.loading_in' => 'PIC loading in',
            'pameran.loading_in_time' => 'Jadwal loading in',
            'pameran.loading_out' => 'PIC loading out',
            'pameran.loading_out_time' => 'Jadwal loading out',
            'pameran.sp_tools_pic' => 'PIC SP Tools',
            'pameran.cleaning_pic' => 'PIC kebersihan unit',
            'pameran.marketing_programs' => 'Program marketing',
            'pameran.budget_min' => 'Batas bawah biaya',
            'pameran.budget_max' => 'Batas atas biaya',
            'pameran.prospect_target' => 'Target prospek',
            'pameran.spk_target' => 'Target SPK',
            'pameran.note' => 'Catatan',
            'attachments.*' => 'Lampiran',
            'approver_ids' => 'Pemberi Persetujuan',
            'approver_ids.*' => 'Pemberi Persetujuan',
        ];
    }

    public function messages(): array
    {
        return [
            'approver_ids.required' => 'Pilih minimal satu Pemberi Persetujuan.',
            'approver_ids.min' => 'Pilih minimal satu Pemberi Persetujuan.',
            'approver_ids.*.exists' => 'Pemberi Persetujuan harus user aktif, bukan Staff, dan bukan pengaju.',
            'approver_ids.*.distinct' => 'Pemberi Persetujuan tidak boleh dipilih lebih dari sekali.',
        ];
    }
}
