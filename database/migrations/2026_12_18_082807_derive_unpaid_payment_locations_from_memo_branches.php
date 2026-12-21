<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $headOfficeBranchIds = DB::table('branches')
            ->select('id')
            ->whereIn(DB::raw('LOWER(TRIM(name))'), ['head office', 'kantor pusat']);

        DB::table('memos')
            ->whereNull('disbursed_at')
            ->where(function ($query) use ($headOfficeBranchIds): void {
                $query->whereNull('branch_id')
                    ->orWhereIn('branch_id', $headOfficeBranchIds);
            })
            ->update([
                'payment_location' => 'head_office',
                'payment_location_selected_by' => null,
                'payment_location_selected_at' => null,
            ]);

        DB::table('memos')
            ->whereNull('disbursed_at')
            ->whereNotNull('branch_id')
            ->whereNotIn('branch_id', $headOfficeBranchIds)
            ->update([
                'payment_location' => 'branch',
                'payment_location_selected_by' => null,
                'payment_location_selected_at' => null,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
