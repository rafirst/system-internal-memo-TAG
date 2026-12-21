<?php

namespace App\Policies;

use App\Enums\ApprovalStatus;
use App\Enums\MemoKind;
use App\Enums\MemoStatus;
use App\Models\Memo;
use App\Models\User;

class MemoPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Memo $memo): bool
    {
        return Memo::visibleTo($user)->whereKey($memo->id)->exists();
    }

    public function create(User $user): bool
    {
        return MemoKind::availableForSubmitter($user) !== [];
    }

    public function update(User $user, Memo $memo): bool
    {
        if (
            $memo->status === MemoStatus::Denied
            && $memo->hasPaymentSelectionForApprovalRound($memo->round)
        ) {
            return false;
        }

        if ($memo->status === MemoStatus::Pending) {
            return ($memo->submitter_id === $user->id || $user->hasRole('administrator'))
                && ! $memo->currentApprovals()
                    ->where('status', ApprovalStatus::Approved->value)
                    ->exists();
        }

        return $memo->submitter_id === $user->id
            && in_array($memo->status, [MemoStatus::Draft, MemoStatus::Denied], true);
    }

    public function delete(User $user, Memo $memo): bool
    {
        if ($memo->submitter_id !== $user->id) {
            return false;
        }

        if ($memo->status === MemoStatus::Draft) {
            return true;
        }

        return $memo->status === MemoStatus::Pending
            && ! $memo->approvals()
                ->whereIn('status', [ApprovalStatus::Approved->value, ApprovalStatus::Denied->value])
                ->exists();
    }

    public function submit(User $user, Memo $memo): bool
    {
        return $memo->submitter_id === $user->id
            && (
                $memo->status === MemoStatus::Draft
                || (
                    $memo->status === MemoStatus::Denied
                    && ! $memo->hasPaymentSelectionForApprovalRound($memo->round)
                )
            );
    }

    /** Approve / Deny: hanya role yang sedang mendapat giliran. */
    public function act(User $user, Memo $memo): bool
    {
        return $memo->status === MemoStatus::Pending
            && $memo->approvals()
                ->where('round', $memo->round)
                ->where('step_order', $memo->current_step)
                ->where('status', ApprovalStatus::Pending->value)
                ->where(fn ($query) => $query
                    ->where('assigned_approver_id', $user->id)
                    ->orWhere(fn ($legacyQuery) => $legacyQuery
                        ->whereNull('assigned_approver_id')
                        ->where('approver_role_id', $user->role_id)
                        ->when($user->hasRole('spv'), fn ($supervisorQuery) => $supervisorQuery
                            ->whereHas('memo', fn ($memoQuery) => $memoQuery->where('on_behalf_of_id', $user->id)))))
                ->exists();
    }

    public function disburse(User $user, Memo $memo): bool
    {
        if (
            $memo->status !== MemoStatus::Approved
            || ! $memo->hasPaymentSelection()
            || $memo->payment_location_selected_by === null
        ) {
            return false;
        }

        if ($memo->payment_location === 'branch') {
            return $user->isAdh() && $user->branch_id === $memo->branch_id;
        }

        return $memo->payment_location === 'head_office' && $user->isFinance();
    }

    public function uploadRealization(User $user, Memo $memo): bool
    {
        return $memo->submitter_id === $user->id
            && $memo->status === MemoStatus::Disbursed
            && ! $memo->attachments()->where('type', 'realization')->exists();
    }

    public function viewPayment(User $user, Memo $memo): bool
    {
        if ($memo->status === MemoStatus::Approved) {
            return $memo->submitter_id === $user->id
                || $user->hasRole('administrator')
                || (
                    $user->isAdh()
                    && $user->branch_id === $memo->branch_id
                    && $memo->payment_location === 'branch'
                    && $memo->payment_location_selected_by !== null
                )
                || ($memo->hasPaymentSelection() && $user->isFinance());
        }

        if ($memo->status === MemoStatus::Denied) {
            return $memo->submitter_id === $user->id
                && $memo->hasPaymentSelectionForApprovalRound($memo->round);
        }

        return in_array($memo->status, [MemoStatus::Disbursed, MemoStatus::LegacyCompleted], true)
            && (
                $user->hasRole('administrator')
                || $user->isFinance()
                || ($user->isAdh() && $user->branch_id === $memo->branch_id)
                || $memo->submitter_id === $user->id
            );
    }

    public function selectPaymentItems(User $user, Memo $memo): bool
    {
        return $memo->submitter_id === $user->id
            && ! $memo->items()->whereHas('payments')->exists()
            && (
                ($memo->status === MemoStatus::Approved && ! $memo->hasPaymentSelection())
                || ($memo->status === MemoStatus::Denied && $memo->hasPaymentSelectionForApprovalRound($memo->round))
            );
    }

    public function uploadPaymentProof(User $user, Memo $memo): bool
    {
        if (
            $memo->status !== MemoStatus::Approved
            || ! $memo->hasPaymentSelection()
            || $memo->payment_location_selected_by === null
        ) {
            return false;
        }

        if ($memo->payment_location === 'branch') {
            return $user->isAdh() && $user->branch_id === $memo->branch_id;
        }

        return $memo->payment_location === 'head_office' && $user->isFinance();
    }

    public function createPaymentNote(User $user, Memo $memo): bool
    {
        return $user->isFinance()
            && $memo->status === MemoStatus::Approved
            && $memo->hasPaymentSelection();
    }

    public function selectPaymentLocation(User $user, Memo $memo): bool
    {
        return $user->isFinance()
            && $memo->status === MemoStatus::Approved
            && $memo->hasPaymentSelection();
    }
}
